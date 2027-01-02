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

use Coretsia\Contracts\Module\ManifestReaderInterface;
use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Provider\FoundationServiceProvider;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGeneration;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationLocator;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\Provider\KernelServiceFactory;
use Coretsia\Kernel\Provider\KernelServiceProvider;
use Coretsia\Kernel\Tests\Fixtures\ContainerDefinitionProviderFixture;
use PHPUnit\Framework\TestCase;

final class KernelOpsCacheVerifyUsesSingleModuleResolutionSnapshotTest extends TestCase
{
    public static int $declarationReads = 0;
    public static int $bootstrapReads = 0;

    /** @var list<string> */
    public static array $projectTargets = ['web'];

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

        self::assertSame(
            1,
            \preg_match_all('/\$this->kernelArtifactOperation->verify\s*\(/', $verifyFacade),
        );
        self::assertStringContainsString('$this->kernelArtifactOperation->verify($input)', $verifyFacade);
        self::assertStringNotContainsString('moduleResolutionOrchestrator->resolve', $verifyFacade);

        self::assertSame(1, \substr_count($verifyOperation, '$this->prepare($input)'));
        self::assertSame(1, \preg_match_all('/\$this->bootstrapSourceResolver->resolve\s*\(/', $prepare));
        self::assertSame(1, \preg_match_all('/\$this->bootstrapConfigResolver->resolve\s*\(/', $prepare));
        self::assertSame(1, \preg_match_all('/\$this->moduleResolutionOrchestrator->resolve\s*\(/', $prepare));
        self::assertSame(
            1,
            \preg_match_all('/\$this->moduleResolutionOrchestrator->resolveForContainerComposition\s*\(/', $prepare),
        );
        self::assertSame(1, \preg_match_all('/\$this->configSourceLocationBuilder->build\s*\(/', $prepare));

        self::assertMatchesRegularExpression(
            '/\$snapshot\s*=\s*\$this->bootstrapSourceResolver->resolve\(\s*'
            . '\$input\s*,\s*\$this->kernelConfig\s*,?\s*\)\s*;/s',
            $prepare,
        );
        self::assertMatchesRegularExpression(
            '/\$bootstrapConfig\s*=\s*\$this->bootstrapConfigResolver->resolve\(\s*'
            . '\$input\s*,\s*\$this->kernelConfig\s*,\s*\$snapshot\s*,?\s*\)\s*;/s',
            $prepare,
        );
        self::assertMatchesRegularExpression(
            '/\$moduleResolution\s*=\s*\$bootstrapConfig->appTarget\(\)\s*===\s*AppTarget::Console\s*'
            . '\?\s*\$this->moduleResolutionOrchestrator->resolveForContainerComposition\(\s*'
            . 'bootstrapConfig:\s*\$bootstrapConfig\s*,\s*'
            . 'snapshot:\s*\$snapshot\s*,\s*'
            . 'bootstrapConfigResolver:\s*\$this->bootstrapConfigResolver\s*,\s*'
            . 'kernelConfig:\s*\$this->kernelConfig\s*,?\s*\)\s*'
            . ':\s*\$this->moduleResolutionOrchestrator->resolve\(\s*\$bootstrapConfig\s*,?\s*\)\s*;/s',
            $prepare,
        );
        self::assertMatchesRegularExpression(
            '/\$configSources\s*=\s*\$this->configSourceLocationBuilder->build\(\s*'
            . '\$bootstrapConfig\s*,\s*\$moduleResolution\s*,?\s*\)\s*;/s',
            $prepare,
        );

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
            \preg_match_all('/\$this->manifestReader->read\s*\(/', $orchestrator),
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

    public function testConsoleVerifyUsesOneSnapshotAndDetectsContributionProjectionDrift(): void
    {
        $root = ArtifactPipelineTestSupport::temporaryRoot('verify-console-composition-snapshot');
        self::$bootstrapReads = 0;
        self::$declarationReads = 0;
        self::$projectTargets = ['web'];

        try {
            ArtifactPipelineTestSupport::writePhpReturn(
                $root . '/config/logging.php',
                ['driver' => 'null'],
            );

            $configPath = $root . '/config/app.php';

            self::assertIsInt(
                \file_put_contents(
                    $configPath,
                    '<?php ++\\' . self::class . '::$bootstrapReads; return ['
                    . '"preset" => "micro", '
                    . '"activeTargets" => \\' . self::class . '::$projectTargets];',
                ),
            );

            self::assertTrue(\mkdir($root . '/apps', 0777, true));
            self::assertIsInt(
                \file_put_contents(
                    $root . '/apps/providers.php',
                    '<?php ++\\' . self::class . '::$declarationReads; return ["console" => []];',
                ),
            );

            $metadataReads = 0;
            $reader = $this->createMock(ManifestReaderInterface::class);
            $reader
                ->expects($this->exactly(3))
                ->method('read')
                ->willReturnCallback(
                    static function () use (&$metadataReads): ModuleManifest {
                        ++$metadataReads;

                        return KernelServiceFactory::composerManifestReader()->read();
                    },
                );

            $builder = new ContainerBuilder(config: [
                'foundation' => require \dirname(__DIR__, 3) . '/foundation/config/foundation.php',
                'kernel' => require \dirname(__DIR__, 2) . '/config/kernel.php',
            ]);
            $builder->registerProviders([
                new FoundationServiceProvider(),
                new KernelServiceProvider(),
            ]);
            $builder->instance(ManifestReaderInterface::class, $reader);

            $container = $builder->build();
            $operation = KernelServiceFactory::kernelArtifactOperation(
                container: $container,
                requireProjectTarget: true,
            );

            $input = new BootstrapInput($root, AppTarget::Console);
            $artifactRoot = $root . '/var/cache/console';

            $compiled = $operation->compile($input);

            self::assertSame(1, self::$bootstrapReads);
            self::assertSame(1, self::$declarationReads);
            self::assertSame(1, $metadataReads);
            self::assertSame('micro', $compiled['effectivePreset']);

            $locator = $container->get(ArtifactGenerationLocator::class);

            self::assertInstanceOf(ArtifactGenerationLocator::class, $locator);

            $generation = $locator->locate($artifactRoot);

            self::assertInstanceOf(ArtifactGeneration::class, $generation);
            self::assertSame($compiled['generationId'], $generation->generationId()->value());

            $paths = [
                $artifactRoot . '/current',
                $generation->moduleManifestPath(),
                $generation->configPath(),
                $generation->containerPath(),
                $generation->generationManifestPath(),
            ];

            $bytes = \array_map(\file_get_contents(...), $paths);

            foreach ($bytes as $content) {
                self::assertIsString($content);
            }

            $source = \file_get_contents($configPath);

            self::assertIsString($source);

            $clean = $operation->verify($input);

            self::assertSame(2, self::$bootstrapReads);
            self::assertSame(2, self::$declarationReads);
            self::assertSame(2, $metadataReads);
            self::assertSame('clean', $clean['outcome']);
            self::assertTrue($clean['clean']);
            self::assertFalse($clean['dirty']);
            self::assertFalse($clean['invalid']);
            self::assertSame($compiled['generationId'], $clean['expectedGenerationId']);
            self::assertSame($compiled['generationId'], $clean['currentGenerationId']);
            self::assertSame($bytes, \array_map(\file_get_contents(...), $paths));

            // Change effective foreign owner participation without changing source bytes.
            self::$projectTargets = ['api'];

            self::assertSame($source, \file_get_contents($configPath));

            $dirty = $operation->verify($input);

            self::assertSame(3, self::$bootstrapReads);
            self::assertSame(3, self::$declarationReads);
            self::assertSame(3, $metadataReads);
            self::assertSame('micro', $dirty['effectivePreset']);
            self::assertSame('dirty', $dirty['outcome']);
            self::assertFalse($dirty['clean']);
            self::assertTrue($dirty['dirty']);
            self::assertFalse($dirty['invalid']);
            self::assertNotSame($compiled['generationId'], $dirty['expectedGenerationId']);
            self::assertSame($compiled['generationId'], $dirty['currentGenerationId']);
            self::assertCount(4, $dirty['artifacts']);

            foreach ($dirty['artifacts'] as $artifact) {
                self::assertSame('dirty', $artifact['status']);
                self::assertSame('fingerprint_mismatch', $artifact['reason']);
            }

            $current = $locator->locate($artifactRoot);

            self::assertInstanceOf(ArtifactGeneration::class, $current);
            self::assertSame($compiled['generationId'], $current->generationId()->value());
            self::assertSame($bytes, \array_map(\file_get_contents(...), $paths));
            self::assertDirectoryDoesNotExist(
                $artifactRoot . '/generations/' . $dirty['expectedGenerationId'],
            );
            self::assertDirectoryDoesNotExist($root . '/var/cache/api');
            self::assertDirectoryDoesNotExist($root . '/var/cache/web');
        } finally {
            self::$bootstrapReads = 0;
            self::$declarationReads = 0;
            self::$projectTargets = ['web'];
            ArtifactPipelineTestSupport::removeTree($root);
        }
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
