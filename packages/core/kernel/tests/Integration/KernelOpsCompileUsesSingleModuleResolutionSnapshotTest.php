<?php

declare(strict_types=1);

/*
 * Coretsia Framework (Monorepo)
 *
 * Project: Coretsia Framework (Monorepo)
 * Authors: Vladyslav Mudrichenko and contributors
 * Copyright (c) 2026 Vladyslav Mudrichenko
 *
 * SPDX-FileCopyrightText: 2026 Vladyslav Mudrichenko
 * SPDX-License-Identifier: Apache-2.0
 *
 * For contributors list, see git history.
 * See LICENSE and NOTICE in the project root for full license information.
 */

namespace Coretsia\Kernel\Tests\Integration;

use Coretsia\Kernel\Config\Source\ConfigSourceSet;
use Coretsia\Kernel\Tests\Fixtures\ContainerDefinitionProviderFixture;
use PHPUnit\Framework\TestCase;

final class KernelOpsCompileUsesSingleModuleResolutionSnapshotTest extends TestCase
{
    public static int $declarationReads = 0;
    public static int $configurationReads = 0;

    public function testCompileUsesExactlyOnePreparedModuleResolutionSnapshot(): void
    {
        $facade = self::source('../../src/Ops/KernelOpsFacade.php');
        $operation = self::source('../../src/Artifacts/Operation/KernelArtifactOperation.php');
        $compiler = self::source('../../src/Artifacts/Compiler/ArtifactCompiler.php');
        $graphCompiler = self::source('../../src/Container/RuntimeContainerGraphCompiler.php');
        $providerPlanResolver = self::source('../../src/Container/Provider/ContainerProviderPlanResolver.php');
        $verifier = self::source('../../src/Artifacts/Verifier/CacheVerifier.php');

        $compileFacade = self::between($facade, 'public function compileConfig', 'public function hashConfig');
        $compileOperation = self::between($operation, 'public function compile', 'public function verify');
        $prepare = self::between($operation, 'private function prepare', "\n}");

        self::assertStringContainsString('$this->kernelArtifactOperation->compile($input)', $compileFacade);
        self::assertStringNotContainsString('moduleResolutionOrchestrator->resolve', $compileFacade);

        self::assertSame(1, \substr_count($compileOperation, '$this->prepare($input)'));
        self::assertSame(1, \substr_count($prepare, '$this->moduleResolutionOrchestrator->resolve('));
        self::assertSame(1, \substr_count($prepare, '$this->bootstrapConfigResolver->resolve('));

        self::assertStringContainsString(
            "bootstrapConfig: \$prepared['bootstrapConfig']",
            $compileOperation,
        );
        self::assertStringContainsString(
            "moduleResolution: \$prepared['moduleResolution']",
            $compileOperation,
        );
        self::assertStringContainsString(
            "\$result['effectivePreset'] = \$prepared['bootstrapConfig']->preset();",
            $compileOperation,
        );

        self::assertStringContainsString('$modulePlan = $moduleResolution->plan();', $compiler);
        self::assertStringContainsString('moduleResolution: $moduleResolution', $compiler);
        self::assertStringContainsString('modulePlan: $modulePlan', $compiler);
        self::assertStringNotContainsString('ModuleResolutionOrchestrator', $compiler);
        self::assertStringNotContainsString('ManifestReaderInterface', $compiler);

        self::assertSame(1, \substr_count($graphCompiler, '$this->providerPlanResolver->resolve('));
        self::assertSame(1, \substr_count($compiler, '$this->configKernel->compile('));
        self::assertSame(1, \substr_count($compiler, '$this->runtimeContainerGraphCompiler->compile('));
        self::assertMatchesRegularExpression(
            '/\$compiledConfig\s*=\s*\$this->configKernel->compile\(.*?' .
            '\$containerGraph\s*=\s*\$this->runtimeContainerGraphCompiler->compile\(\s*' .
            'moduleResolution:\s*\$moduleResolution,\s*compiledConfig:\s*\$compiledConfig\[\'config\'],\s*' .
            'applicationRoot:\s*\$bootstrapConfig->applicationRoot\(\),\s*\);/s',
            $compiler,
        );
        self::assertMatchesRegularExpression(
            '/\$context\s*=\s*new ContainerDefinitionContext\(\$compiledConfig\);\s*' .
            '\$providerPlan\s*=\s*\$this->providerPlanResolver->resolve\(\s*' .
            '\$moduleResolution,\s*\$applicationRoot,\s*\);/s',
            $graphCompiler,
        );
        self::assertSame(1, \substr_count($providerPlanResolver, 'self::applicationProviderClasses('));
        self::assertMatchesRegularExpression(
            '/self::applicationProviderClasses\(\s*' .
            '\$applicationRoot,\s*\$resolution->plan\(\)->app\(\)\s*,?\s*\)/',
            $providerPlanResolver,
        );

        foreach ([$graphCompiler, $providerPlanResolver] as $planningSource) {
            foreach (
                [
                    'ConfigKernel',
                    'ApplicationConfigLoader',
                    'BootstrapSourceResolver',
                    'ManifestReaderInterface',
                    'ComposerManifestReader',
                    'ComposerInstalledMetadataProvider',
                    'InstalledVersions',
                    'ModuleResolutionOrchestrator',
                ] as $forbidden
            ) {
                self::assertStringNotContainsString($forbidden, $planningSource);
            }
        }

        foreach ([$compiler, $verifier] as $artifactSource) {
            self::assertStringNotContainsString('providerPlanResolver', $artifactSource);
            self::assertStringNotContainsString('providers.php', $artifactSource);
            self::assertStringNotContainsString('applicationProviderClasses', $artifactSource);

            $tokens = \array_filter(
                \token_get_all($artifactSource),
                static fn (mixed $token): bool => \is_array($token)
                    && \in_array($token[0], [\T_INCLUDE, \T_INCLUDE_ONCE, \T_REQUIRE, \T_REQUIRE_ONCE], true),
            );
            self::assertSame([], $tokens);
        }
        self::assertStringNotContainsString('ManifestReaderInterface', $graphCompiler);

        $orchestrator = self::source('../../src/Module/ModuleResolutionOrchestrator.php');

        self::assertSame(
            1,
            \substr_count($orchestrator, '$this->manifestReader->read()'),
        );
        self::assertStringNotContainsString('providerPlanResolver', $compiler);
        self::assertStringNotContainsString('ManifestReaderInterface', $graphCompiler);
    }

    public function testCompileReadsApplicationDeclarationAndConfigurationExactlyOnce(): void
    {
        $root = ArtifactPipelineTestSupport::temporaryRoot('compile-application-provider-snapshot');
        self::$declarationReads = 0;
        self::$configurationReads = 0;

        try {
            $resolution = ArtifactPipelineTestSupport::moduleResolution([]);
            $config = ArtifactPipelineTestSupport::defaultConfig();
            \mkdir($root . '/apps', 0777, true);
            \mkdir($root . '/config', 0777, true);
            self::assertIsInt(
                \file_put_contents(
                    $root . '/apps/providers.php',
                    '<?php ++\\' . self::class . '::$declarationReads; return '
                    . \var_export([
                        'web' => [ContainerDefinitionProviderFixture::class],
                        'api' => [__NAMESPACE__ . '\\UnselectedCompileProviderProbe'],
                    ], true) . ';',
                ),
            );
            self::assertIsInt(
                \file_put_contents(
                    $root . '/config/roots.php',
                    '<?php ++\\' . self::class . '::$configurationReads; return ' . \var_export($config, true) . ';',
                ),
            );

            ArtifactPipelineTestSupport::artifactCompiler($this)->compile(
                bootstrapConfig: ArtifactPipelineTestSupport::bootstrapConfig($root),
                moduleResolution: $resolution,
                env: ArtifactPipelineTestSupport::envRepository(),
                kernelConfig: ArtifactPipelineTestSupport::kernelConfig(),
                configSources: ConfigSourceSet::empty(),
            );

            self::assertSame(1, self::$declarationReads);
            self::assertSame(1, self::$configurationReads);
            $envelope = ArtifactPipelineTestSupport::artifactEnvelope($root, 'container.php');
            self::assertSame(
                ContainerDefinitionProviderFixture::PARAMETER_VALUE,
                $envelope['payload']['parameters'][ContainerDefinitionProviderFixture::PARAMETER_NAME],
            );
        } finally {
            self::$declarationReads = 0;
            self::$configurationReads = 0;
            ArtifactPipelineTestSupport::removeTree($root);
        }
    }

    private static function source(string $relative): string
    {
        $path = \str_starts_with($relative, '../../')
            ? __DIR__ . '/' . $relative
            : __DIR__ . '/' . $relative;
        $source = \file_get_contents($path);
        self::assertIsString($source);

        return $source;
    }

    private static function between(string $source, string $start, string $end): string
    {
        $from = \strpos($source, $start);
        self::assertIsInt($from);
        $to = \strpos($source, $end, $from + \strlen($start));

        return $to === false
            ? \substr($source, $from)
            : \substr($source, $from, $to - $from);
    }
}
