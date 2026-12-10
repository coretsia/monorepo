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

use Coretsia\Kernel\Tests\Fixtures\ContainerDefinitionProviderFixture;
use PHPUnit\Framework\TestCase;

final class KernelOpsCacheVerifyUsesSingleModuleResolutionSnapshotTest extends TestCase
{
    public static int $declarationReads = 0;

    public function testVerifyUsesExactlyOnePreparedModuleResolutionSnapshot(): void
    {
        $facade = self::source('../../src/Ops/KernelOpsFacade.php');
        $operation = self::source('../../src/Artifacts/Operation/KernelArtifactOperation.php');
        $verifier = self::source('../../src/Artifacts/Verifier/CacheVerifier.php');
        $graphCompiler = self::source('../../src/Container/RuntimeContainerGraphCompiler.php');
        $providerPlanResolver = self::source('../../src/Container/Provider/ContainerProviderPlanResolver.php');
        $compiler = self::source('../../src/Artifacts/Compiler/ArtifactCompiler.php');

        $verifyFacade = self::between($facade, 'public function verifyCache', 'public function debugModules');
        $verifyOperation = self::between($operation, 'public function verify', 'private function prepare');
        $prepare = self::between($operation, 'private function prepare', "\n}");

        self::assertStringContainsString('$this->kernelArtifactOperation->verify($input)', $verifyFacade);
        self::assertStringNotContainsString('moduleResolutionOrchestrator->resolve', $verifyFacade);

        self::assertSame(1, \substr_count($verifyOperation, '$this->prepare($input)'));
        self::assertSame(1, \substr_count($prepare, '$this->moduleResolutionOrchestrator->resolve('));
        self::assertSame(1, \substr_count($prepare, '$this->bootstrapConfigResolver->resolve('));

        self::assertStringContainsString(
            "bootstrapConfig: \$prepared['bootstrapConfig']",
            $verifyOperation,
        );
        self::assertStringContainsString(
            "moduleResolution: \$prepared['moduleResolution']",
            $verifyOperation,
        );
        self::assertStringContainsString(
            "\$result['effectivePreset'] = \$prepared['bootstrapConfig']->preset();",
            $verifyOperation,
        );

        self::assertStringContainsString('$modulePlan = $moduleResolution->plan();', $verifier);
        self::assertStringContainsString('moduleResolution: $moduleResolution', $verifier);
        self::assertStringContainsString('modulePlan: $modulePlan', $verifier);
        self::assertStringNotContainsString('ModuleResolutionOrchestrator', $verifier);
        self::assertStringNotContainsString('ManifestReaderInterface', $verifier);

        self::assertSame(1, \substr_count($graphCompiler, '$this->providerPlanResolver->resolve('));
        self::assertSame(1, \substr_count($verifier, '$this->configKernel->compile('));
        self::assertSame(1, \substr_count($verifier, '$this->runtimeContainerGraphCompiler->compile('));
        self::assertMatchesRegularExpression(
            '/\$compiledConfig\s*=\s*\$this->configKernel->compile\(.*?' .
            '\$containerGraph\s*=\s*\$this->runtimeContainerGraphCompiler->compile\(\s*' .
            'moduleResolution:\s*\$moduleResolution,\s*compiledConfig:\s*\$compiledConfig\[\'config\'],\s*' .
            'applicationRoot:\s*\$bootstrapConfig->applicationRoot\(\),\s*\);/s',
            $verifier,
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

        $orchestrator = self::source('../../src/Module/ModuleResolutionOrchestrator.php');

        self::assertSame(
            1,
            \substr_count($orchestrator, '$this->manifestReader->read()'),
        );
        self::assertStringNotContainsString('ManifestReaderInterface', $graphCompiler);
        self::assertStringNotContainsString('providerPlanResolver', $verifier);
        self::assertSame(1, \substr_count($verifier, '$this->expectedGeneration('));
        self::assertMatchesRegularExpression(
            '/\$expected\s*=\s*\$this->expectedGeneration\(\s*bootstrapConfig:\s*\$bootstrapConfig,\s*' .
            'modulePlan:\s*\$modulePlan,\s*compiledConfig:\s*\$compiledConfig,\s*' .
            'fingerprint:\s*\$fingerprint,\s*containerGraph:\s*\$containerGraph,\s*\);.*?' .
            '\$this->generationLocator->locate\(/s',
            $verifier,
        );
        self::assertStringNotContainsString('ArtifactCompiler', $verifier);
        self::assertStringNotContainsString('ArtifactGenerationPublisher', $verifier);
    }

    public function testVerifyReadsSelectedApplicationDeclarationOnceAndDoesNotPublish(): void
    {
        $root = ArtifactPipelineTestSupport::temporaryRoot('verify-application-provider-snapshot');
        self::$declarationReads = 0;

        try {
            $resolution = ArtifactPipelineTestSupport::moduleResolution([]);
            \mkdir($root . '/apps', 0777, true);
            $declarationPath = $root . '/apps/providers.php';
            self::assertIsInt(
                \file_put_contents(
                    $declarationPath,
                    '<?php ++\\' . self::class . '::$declarationReads; return '
                    . \var_export([
                        'web' => [ContainerDefinitionProviderFixture::class],
                        'api' => [__NAMESPACE__ . '\\UnselectedVerifyProviderProbe'],
                    ], true) . ';',
                ),
            );
            $compiled = ArtifactPipelineTestSupport::compileArtifacts(
                testCase: $this,
                applicationRoot: $root,
                config: ArtifactPipelineTestSupport::defaultConfig(),
                moduleResolution: $resolution,
            );
            $bytes = ArtifactPipelineTestSupport::artifactBytes($root);
            self::$declarationReads = 0;

            $clean = ArtifactPipelineTestSupport::verifyArtifacts($this, $root, $resolution);

            self::assertSame(1, self::$declarationReads);
            self::assertSame('clean', $clean['outcome']);
            self::assertSame($compiled['generationId'], $clean['expectedGenerationId']);
            self::assertSame($compiled['generationId'], $clean['currentGenerationId']);
            self::assertSame($bytes, ArtifactPipelineTestSupport::artifactBytes($root));

            // Change the selected provider contribution without publishing a generation.
            self::assertIsInt(
                \file_put_contents(
                    $declarationPath,
                    '<?php ++\\' . self::class . '::$declarationReads; return ["web" => []];',
                ),
            );
            self::$declarationReads = 0;
            $dirty = ArtifactPipelineTestSupport::verifyArtifacts($this, $root, $resolution);

            self::assertSame(1, self::$declarationReads);
            self::assertSame('dirty', $dirty['outcome']);
            self::assertNotSame($compiled['generationId'], $dirty['expectedGenerationId']);
            self::assertSame($compiled['generationId'], $dirty['currentGenerationId']);
            self::assertSame(
                $compiled['generationId'],
                ArtifactPipelineTestSupport::currentGeneration($root)->generationId()->value(),
            );
            self::assertSame($bytes, ArtifactPipelineTestSupport::artifactBytes($root));
        } finally {
            self::$declarationReads = 0;
            ArtifactPipelineTestSupport::removeTree($root);
        }
    }

    private static function source(string $relative): string
    {
        $source = \file_get_contents(__DIR__ . '/' . $relative);
        self::assertIsString($source);

        return $source;
    }

    private static function between(string $source, string $start, string $end): string
    {
        $from = \strpos($source, $start);
        self::assertIsInt($from);
        $to = \strpos($source, $end, $from + \strlen($start));

        return $to === false ? \substr($source, $from) : \substr($source, $from, $to - $from);
    }
}
