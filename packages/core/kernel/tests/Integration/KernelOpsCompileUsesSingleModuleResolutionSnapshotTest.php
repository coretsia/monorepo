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
use Coretsia\Kernel\Config\Source\ConfigSourceSet;
use Coretsia\Kernel\Container\ContainerGraphCompletenessValidator;
use Coretsia\Kernel\Provider\KernelServiceFactory;
use Coretsia\Kernel\Provider\KernelServiceProvider;
use Coretsia\Kernel\Tests\Fixtures\ContainerDefinitionProviderFixture;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Coretsia\Platform\Routing\Provider\RoutingConsoleServiceProvider;
use PHPUnit\Framework\TestCase;

final class KernelOpsCompileUsesSingleModuleResolutionSnapshotTest extends TestCase
{
    public static int $declarationReads = 0;
    public static int $configurationReads = 0;
    public static int $bootstrapReads = 0;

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

        self::assertSame(
            1,
            \preg_match_all('/\$this->kernelArtifactOperation->compile\s*\(/', $compileFacade),
        );
        self::assertStringContainsString('$this->kernelArtifactOperation->compile($input)', $compileFacade);
        self::assertStringNotContainsString('moduleResolutionOrchestrator->resolve', $compileFacade);

        self::assertSame(1, \substr_count($compileOperation, '$this->prepare($input)'));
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
            \preg_match_all('/\$this->manifestReader->read\s*\(/', $orchestrator),
        );
        self::assertStringNotContainsString('providerPlanResolver', $compiler);
        self::assertStringNotContainsString('ManifestReaderInterface', $graphCompiler);
    }

    public function testConsoleCompileUsesOneSourceAndManifestSnapshotForContributionGraph(): void
    {
        $root = ArtifactPipelineTestSupport::temporaryRoot('compile-console-composition-snapshot');
        self::$bootstrapReads = 0;
        self::$declarationReads = 0;

        try {
            ArtifactPipelineTestSupport::writePhpReturn(
                $root . '/config/logging.php',
                ['driver' => 'null'],
            );
            self::assertIsInt(
                \file_put_contents(
                    $root . '/config/app.php',
                    '<?php ++\\' . self::class . '::$bootstrapReads; return '
                    . \var_export([
                        'preset' => 'micro',
                        'activeTargets' => ['web'],
                    ], true) . ';',
                ),
            );

            self::assertTrue(\mkdir($root . '/apps', 0777, true));
            self::assertIsInt(
                \file_put_contents(
                    $root . '/apps/providers.php',
                    '<?php ++\\' . self::class . '::$declarationReads; return ["console" => []];',
                ),
            );

            $reader = $this->createMock(ManifestReaderInterface::class);
            $reader
                ->expects($this->once())
                ->method('read')
                ->willReturnCallback(
                    static fn (): ModuleManifest => KernelServiceFactory::composerManifestReader()->read(),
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

            self::assertDirectoryDoesNotExist($root . '/var/cache/console');

            $compiled = $operation->compile(new BootstrapInput($root, AppTarget::Console));

            self::assertSame(1, self::$bootstrapReads);
            self::assertSame(1, self::$declarationReads);
            self::assertSame('micro', $compiled['effectivePreset']);
            self::assertCount(4, $compiled['artifacts']);
            self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $compiled['generationId']);

            $locator = $container->get(ArtifactGenerationLocator::class);

            self::assertInstanceOf(ArtifactGenerationLocator::class, $locator);

            $generation = $locator->locate($root . '/var/cache/console');

            self::assertInstanceOf(ArtifactGeneration::class, $generation);
            self::assertSame($compiled['generationId'], $generation->generationId()->value());

            foreach (
                [
                    $generation->moduleManifestPath(),
                    $generation->configPath(),
                    $generation->containerPath(),
                    $generation->generationManifestPath(),
                ] as $path
            ) {
                $envelope = ArtifactPipelineTestSupport::readArtifactEnvelope($path);

                self::assertSame($compiled['generationId'], $envelope['_meta']['fingerprint']);
            }

            $manifest = ArtifactPipelineTestSupport::readArtifactEnvelope(
                $generation->moduleManifestPath(),
            );

            self::assertSame('console', $manifest['payload']['app']);
            self::assertSame(
                [
                    'core.foundation',
                    'core.kernel',
                    'platform.cli',
                    'platform.errors',
                    'platform.logging',
                    'platform.redaction',
                ],
                $manifest['payload']['enabled'],
            );
            self::assertSame([], $manifest['payload']['excluded']);

            $graph = ArtifactPipelineTestSupport::readArtifactEnvelope(
                $generation->containerPath(),
            );
            $parameters = $graph['payload']['parameters'];

            self::assertSame(
                [
                    ['app' => 'console'],
                    ['app' => 'web'],
                ],
                $parameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROJECT_TARGETS],
            );

            $origins = \array_column(
                $parameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_SERVICE_ORIGINS],
                null,
                'serviceId',
            );

            self::assertArrayHasKey(RoutesCompileCommand::class, $origins);

            $origin = $origins[RoutesCompileCommand::class];

            self::assertSame('contribution', $origin['kind']);
            self::assertSame('platform.routing', $origin['moduleId']);
            self::assertSame(RoutingConsoleServiceProvider::class, $origin['providerClass']);
            self::assertSame([['app' => 'web']], $origin['enabledTargets']);
            self::assertArrayHasKey(RoutesCompileCommand::class, $graph['payload']['services']);

            self::assertDirectoryDoesNotExist($root . '/var/cache/web');
        } finally {
            self::$bootstrapReads = 0;
            self::$declarationReads = 0;
            ArtifactPipelineTestSupport::removeTree($root);
        }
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
