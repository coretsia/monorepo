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

namespace Coretsia\Kernel\Tests\Support;

use Coretsia\Contracts\Module\ManifestReaderInterface;
use Coretsia\Contracts\Module\ModuleDescriptor;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Foundation\Observability\Tracing\NoopTracer;
use Coretsia\Foundation\Provider\FoundationServiceProvider;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\ArtifactRuntimeBooter;
use Coretsia\Kernel\Boot\ArtifactRuntimeInput;
use Coretsia\Kernel\Boot\BootstrapConfig;
use Coretsia\Kernel\Boot\BootstrapEnvSourcePolicy;
use Coretsia\Kernel\Config\Source\ComposerPackageInstallPathResolver;
use Coretsia\Kernel\Config\Source\ConfigSourceLocationBuilder;
use Coretsia\Kernel\Module\ModePresetLoaderFactory;
use Coretsia\Kernel\Module\ModePresetSchemaValidator;
use Coretsia\Kernel\Module\ModuleGraphResolver;
use Coretsia\Kernel\Module\ModuleIdSetNormalizer;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanResolver;
use Coretsia\Kernel\Module\ModuleResolution;
use Coretsia\Kernel\Module\ModuleResolutionOrchestrator;
use Coretsia\Kernel\Module\ModuleSelectionFactory;
use Coretsia\Kernel\Module\Preset\PresetNamespaceResolver;
use Coretsia\Kernel\Module\ResolvedModuleOverrides;
use Coretsia\Kernel\Module\TopologicalSorter;
use Coretsia\Kernel\Provider\KernelServiceProvider;
use Coretsia\Kernel\Tests\Integration\ArtifactPipelineTestSupport;
use Coretsia\Platform\Cli\Provider\CliServiceProvider;
use Coretsia\Platform\Errors\Provider\ErrorsServiceProvider;
use Coretsia\Platform\Logging\Provider\LoggingServiceProvider;
use Coretsia\Platform\Redaction\Provider\RedactionServiceProvider;
use Coretsia\Platform\Routing\Provider\RoutingServiceProvider;
use Coretsia\Platform\Worker\Module\WorkerModule;
use Coretsia\Platform\Worker\Provider\WorkerConsoleServiceProvider;
use Coretsia\Platform\Worker\Provider\WorkerLifecycleConsoleServiceProvider;
use Coretsia\Platform\Worker\Provider\WorkerServiceProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

final class AppBuilder
{
    private const string PRESET_MICRO = 'micro';
    private const string PRESET_EXPRESS = 'express';
    private const string PRESET_WORKER_ONLY = 'worker-only';

    private const string MODULE_CORE_FOUNDATION = 'core.foundation';
    private const string MODULE_CORE_KERNEL = 'core.kernel';
    private const string MODULE_PLATFORM_CLI = 'platform.cli';
    private const string MODULE_PLATFORM_ERRORS = 'platform.errors';
    private const string MODULE_PLATFORM_LOGGING = 'platform.logging';
    private const string MODULE_PLATFORM_HTTP = 'platform.http';
    private const string MODULE_PLATFORM_HTTP_APP = 'platform.http-app';
    private const string MODULE_PLATFORM_PROBLEM_DETAILS = 'platform.problem-details';
    private const string MODULE_PLATFORM_REDACTION = 'platform.redaction';
    private const string MODULE_PLATFORM_ROUTING = 'platform.routing';
    private const string MODULE_PLATFORM_WORKER = 'platform.worker';

    private function __construct()
    {
    }

    public static function bootMicro(TestCase $testCase): AppBuilderBootResult
    {
        $applicationRoot = self::temporaryApplicationRoot(
            'boot-micro',
            ['api', 'console', 'web', 'worker'],
        );

        self::assertCanonicalApplicationModeOverrideAbsent($applicationRoot, self::PRESET_MICRO);
        self::assertKernelDefaultPresetFileExists(self::PRESET_MICRO);

        $bootstrapConfig = self::bootstrapConfig(
            applicationRoot: $applicationRoot,
            preset: self::PRESET_MICRO,
            appTarget: AppTarget::Web,
        );

        $modePresetLoaderFactory = self::modePresetLoaderFactory();
        $moduleResolution = self::moduleResolutionOrchestrator(
            manifest: self::microFixtureManifest(),
            modePresetLoaderFactory: $modePresetLoaderFactory,
        )->resolve($bootstrapConfig);
        $modulePlan = $moduleResolution->plan();

        self::compileRuntimeArtifacts(
            testCase: $testCase,
            applicationRoot: $applicationRoot,
            bootstrapConfig: $bootstrapConfig,
            moduleResolution: $moduleResolution,
            modePresetLoaderFactory: $modePresetLoaderFactory,
        );

        $artifactPaths = ArtifactPipelineTestSupport::currentArtifactPaths($applicationRoot);

        self::assertRuntimeArtifactsExist($artifactPaths);

        $container = new ArtifactRuntimeBooter()->boot(
            input: new ArtifactRuntimeInput(
                applicationRoot: $applicationRoot,
                artifactRoot: ArtifactPipelineTestSupport::artifactRoot($applicationRoot),
            ),
        );

        return new AppBuilderBootResult(
            applicationRoot: $applicationRoot,
            modulePlan: $modulePlan,
            container: $container,
            artifactPaths: $artifactPaths,
        );
    }

    public static function bootExpress(TestCase $testCase): AppBuilderBootResult
    {
        $applicationRoot = self::temporaryApplicationRoot(
            'boot-express',
            ['api', 'console', 'web', 'worker'],
        );

        self::assertCanonicalApplicationModeOverrideAbsent($applicationRoot, self::PRESET_EXPRESS);
        self::assertKernelDefaultPresetFileExists(self::PRESET_EXPRESS);

        $bootstrapConfig = self::bootstrapConfig(
            applicationRoot: $applicationRoot,
            preset: self::PRESET_EXPRESS,
            appTarget: AppTarget::Web,
        );

        $modePresetLoaderFactory = self::modePresetLoaderFactory();
        $moduleResolution = self::moduleResolutionOrchestrator(
            manifest: self::microFixtureManifest(),
            modePresetLoaderFactory: $modePresetLoaderFactory,
        )->resolve($bootstrapConfig);
        $modulePlan = $moduleResolution->plan();

        self::compileRuntimeArtifacts(
            testCase: $testCase,
            applicationRoot: $applicationRoot,
            bootstrapConfig: $bootstrapConfig,
            moduleResolution: $moduleResolution,
            modePresetLoaderFactory: $modePresetLoaderFactory,
        );

        $artifactPaths = ArtifactPipelineTestSupport::currentArtifactPaths($applicationRoot);

        self::assertRuntimeArtifactsExist($artifactPaths);

        $container = new ArtifactRuntimeBooter()->boot(
            input: new ArtifactRuntimeInput(
                applicationRoot: $applicationRoot,
                artifactRoot: ArtifactPipelineTestSupport::artifactRoot($applicationRoot),
            ),
        );

        return new AppBuilderBootResult(
            applicationRoot: $applicationRoot,
            modulePlan: $modulePlan,
            container: $container,
            artifactPaths: $artifactPaths,
        );
    }

    public static function resolveApplicationOnlyPreset(
        TestCase $_testCase,
        string $presetName = self::PRESET_WORKER_ONLY,
    ): AppBuilderModulePlanResult {
        $applicationRoot = self::temporaryApplicationRoot(
            'application-only-preset',
            ['worker'],
        );

        if (\is_file(self::kernelModeFile($presetName))) {
            throw new \LogicException('app-builder-kernel-custom-preset-unexpectedly-present');
        }

        ArtifactPipelineTestSupport::writePhpReturn(
            $applicationRoot . '/config/modes/' . $presetName . '.php',
            [
                'schemaVersion' => 1,
                'name' => $presetName,
                'description' => 'Worker-only test mode.',
                'required' => [
                    self::MODULE_CORE_FOUNDATION,
                    self::MODULE_CORE_KERNEL,
                ],
                'modules' => [],
                'targetModules' => [
                    'api' => [],
                    'console' => [],
                    'web' => [],
                    'worker' => [
                        self::MODULE_PLATFORM_WORKER,
                    ],
                ],
                'featureBundles' => [
                    'observability' => 'minimal',
                ],
                'metadata' => [],
            ],
        );

        return new AppBuilderModulePlanResult(
            applicationRoot: $applicationRoot,
            modulePlan: self::resolvePresetPlan(
                applicationRoot: $applicationRoot,
                preset: $presetName,
                appTarget: AppTarget::Worker,
            ),
        );
    }

    public static function resolvePresetPlan(
        string $applicationRoot,
        string $preset,
        AppTarget $appTarget,
    ): ModulePlan {
        return self::moduleResolutionOrchestrator(
            manifest: self::microFixtureManifest(),
        )->resolve(
            self::bootstrapConfig(
                applicationRoot: $applicationRoot,
                preset: $preset,
                appTarget: $appTarget,
            ),
        )->plan();
    }

    public static function removeTree(string $path): void
    {
        ArtifactPipelineTestSupport::removeTree($path);
    }

    /**
     * @return array<string,string>
     */
    public static function artifactPaths(string $applicationRoot): array
    {
        return ArtifactPipelineTestSupport::currentArtifactPaths($applicationRoot);
    }

    /**
     * @param non-empty-list<string> $activeTargets
     */
    private static function temporaryApplicationRoot(string $name, array $activeTargets): string
    {
        $applicationRoot = ArtifactPipelineTestSupport::temporaryRoot($name);

        ArtifactPipelineTestSupport::writePhpReturn(
            $applicationRoot . '/config/app.php',
            ['activeTargets' => $activeTargets],
        );

        return $applicationRoot;
    }

    private static function bootstrapConfig(
        string $applicationRoot,
        string $preset,
        AppTarget $appTarget,
    ): BootstrapConfig {
        return new BootstrapConfig(
            appEnv: 'prod',
            preset: $preset,
            debug: false,
            artifactsCacheDir: 'var/cache',
            envSourcePolicy: BootstrapEnvSourcePolicy::StrictDotenv,
            appTarget: $appTarget,
            applicationRoot: $applicationRoot,
            moduleOverrides: new ResolvedModuleOverrides([], []),
        );
    }

    private static function moduleResolutionOrchestrator(
        ModuleManifest $manifest,
        ?ModePresetLoaderFactory $modePresetLoaderFactory = null,
    ): ModuleResolutionOrchestrator {
        $modePresetLoaderFactory ??= self::modePresetLoaderFactory();

        return new ModuleResolutionOrchestrator(
            presetLoaderFactory: $modePresetLoaderFactory,
            presetNamespaceResolver: new PresetNamespaceResolver(),
            moduleSelectionFactory: new ModuleSelectionFactory(new ModuleIdSetNormalizer()),
            manifestReader: self::manifestReader($manifest),
            modulePlanResolver: new ModulePlanResolver(graphResolver: new ModuleGraphResolver(new TopologicalSorter())),
            tracer: new NoopTracer(),
            meter: self::meter(),
            stopwatch: new Stopwatch(),
            logger: new NullLogger(),
            modulesConfig: self::modulesConfig(),
        );
    }

    private static function compileRuntimeArtifacts(
        TestCase $testCase,
        string $applicationRoot,
        BootstrapConfig $bootstrapConfig,
        ModuleResolution $moduleResolution,
        ModePresetLoaderFactory $modePresetLoaderFactory,
    ): void {
        ArtifactPipelineTestSupport::writeRootConfig(
            applicationRoot: $applicationRoot,
            config: ArtifactPipelineTestSupport::defaultConfig(),
        );

        $sourceBuilder = new ConfigSourceLocationBuilder(
            installPathResolver: new ComposerPackageInstallPathResolver([
                'coretsia/core-foundation' => self::foundationPackageRoot(),
                'coretsia/core-kernel' => self::packageRoot(),
                'coretsia/platform-cli' => self::cliPackageRoot(),
                'coretsia/platform-errors' => self::errorsPackageRoot(),
                'coretsia/platform-http' => self::httpPackageRoot(),
                'coretsia/platform-http-app' => self::httpAppPackageRoot(),
                'coretsia/platform-logging' => self::loggingPackageRoot(),
                'coretsia/platform-problem-details' => self::problemDetailsPackageRoot(),
                'coretsia/platform-redaction' => self::redactionPackageRoot(),
                'coretsia/platform-routing' => self::routingPackageRoot(),
            ]),
            modePresetLoaderFactory: $modePresetLoaderFactory,
            presetNamespaceResolver: new PresetNamespaceResolver(),
        );
        $configSources = $sourceBuilder->build(
            $bootstrapConfig,
            $moduleResolution,
        );

        ArtifactPipelineTestSupport::artifactCompiler($testCase)->compile(
            bootstrapConfig: $bootstrapConfig,
            moduleResolution: $moduleResolution,
            env: ArtifactPipelineTestSupport::envRepository(),
            kernelConfig: self::kernelConfig(),
            configSources: $configSources,
        );
    }

    /**
     * @param array<string, string> $artifactPaths
     */
    private static function assertRuntimeArtifactsExist(
        array $artifactPaths,
    ): void {
        foreach (
            [
                'module-manifest.php',
                'config.php',
                'container.php',
                'generation-manifest.php',
            ] as $basename
        ) {
            $path = $artifactPaths[$basename] ?? null;

            if (
                !\is_string($path)
                || !\is_file($path)
            ) {
                throw new \LogicException('app-builder-runtime-artifact-missing');
            }
        }
    }

    private static function assertCanonicalApplicationModeOverrideAbsent(
        string $applicationRoot,
        string $presetName,
    ): void {
        if (\is_file($applicationRoot . '/config/modes/' . $presetName . '.php')) {
            throw new \LogicException('app-builder-canonical-application-mode-override-present');
        }
    }

    private static function assertKernelDefaultPresetFileExists(string $presetName): void
    {
        if (!\is_file(self::kernelModeFile($presetName))) {
            throw new \LogicException('app-builder-kernel-default-preset-missing');
        }
    }

    private static function kernelModeFile(string $presetName): string
    {
        return self::packageRoot() . '/resources/modes/' . $presetName . '.php';
    }

    /**
     * @return array<string,mixed>
     */
    private static function kernelConfig(): array
    {
        $kernelConfig = ArtifactPipelineTestSupport::kernelConfig();

        $kernelConfig['modes'] = self::modesConfig();
        $kernelConfig['modules'] = self::modulesConfig();

        return $kernelConfig;
    }

    private static function modePresetLoaderFactory(): ModePresetLoaderFactory
    {
        return new ModePresetLoaderFactory(
            packageRoot: self::packageRoot(),
            modesConfig: self::modesConfig(),
            schemaValidator: new ModePresetSchemaValidator(),
        );
    }

    /**
     * @return array<string,mixed>
     */
    private static function modesConfig(): array
    {
        return [
            'schema_version' => 1,
            'defaults_path' => 'resources/modes',
            'overrides_path' => 'config/modes',
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function modulesConfig(): array
    {
        return [
            'discovery' => [
                'source' => 'composer',
                'allowed_sources' => [
                    'composer',
                ],
            ],
        ];
    }

    private static function microFixtureManifest(): ModuleManifest
    {
        return self::manifest(
            [
                self::MODULE_CORE_FOUNDATION,
                self::MODULE_CORE_KERNEL,
                self::MODULE_PLATFORM_CLI,
                self::MODULE_PLATFORM_ERRORS,
                self::MODULE_PLATFORM_HTTP,
                self::MODULE_PLATFORM_HTTP_APP,
                self::MODULE_PLATFORM_LOGGING,
                self::MODULE_PLATFORM_PROBLEM_DETAILS,
                self::MODULE_PLATFORM_REDACTION,
                self::MODULE_PLATFORM_ROUTING,
                self::MODULE_PLATFORM_WORKER,
            ],
        );
    }

    /**
     * @param list<string> $moduleIds
     */
    private static function manifest(array $moduleIds): ModuleManifest
    {
        $descriptors = [];

        foreach (self::sortModuleIds($moduleIds) as $moduleId) {
            $descriptors[] = self::descriptor($moduleId);
        }

        return new ModuleManifest($descriptors);
    }

    private static function descriptor(string $moduleId): ModuleDescriptor
    {
        $metadata = [
            'providers' => self::providers($moduleId),
            'requires' => self::requires($moduleId),
            'conflicts' => [],
        ];
        $defaultsConfigPath = self::defaultsConfigPath($moduleId);

        if ($defaultsConfigPath !== null) {
            $metadata['defaultsConfigPath'] = $defaultsConfigPath;
        }

        if ($moduleId === self::MODULE_PLATFORM_WORKER) {
            $metadata['consoleProviders'] = [
                [
                    'providerClass' => WorkerConsoleServiceProvider::class,
                    'availability' => 'enabled',
                ],
                [
                    'providerClass' => WorkerLifecycleConsoleServiceProvider::class,
                    'availability' => 'installed-project',
                ],
            ];
        }

        return new ModuleDescriptor(
            id: ModuleId::fromString($moduleId),
            composerName: self::composerName($moduleId),
            packageKind: 'runtime',
            moduleClass: $moduleId === self::MODULE_PLATFORM_WORKER ? WorkerModule::class : null,
            capabilities: [],
            metadata: $metadata,
        );
    }

    private static function defaultsConfigPath(string $moduleId): ?string
    {
        return match ($moduleId) {
            self::MODULE_CORE_FOUNDATION => 'config/foundation.php',
            self::MODULE_CORE_KERNEL => 'config/kernel.php',
            self::MODULE_PLATFORM_CLI => 'config/cli.php',
            self::MODULE_PLATFORM_ERRORS => 'config/errors.php',
            self::MODULE_PLATFORM_HTTP => 'config/http.php',
            self::MODULE_PLATFORM_HTTP_APP => 'config/http_app.php',
            self::MODULE_PLATFORM_LOGGING => 'config/logging.php',
            self::MODULE_PLATFORM_PROBLEM_DETAILS => 'config/problem_details.php',
            self::MODULE_PLATFORM_REDACTION => null,
            self::MODULE_PLATFORM_ROUTING => 'config/routing.php',
            self::MODULE_PLATFORM_WORKER => 'config/worker.php',
            default => throw new \LogicException('app-builder-fixture-module-unknown'),
        };
    }

    private static function composerName(string $moduleId): string
    {
        return match ($moduleId) {
            self::MODULE_CORE_FOUNDATION => 'coretsia/core-foundation',
            self::MODULE_CORE_KERNEL => 'coretsia/core-kernel',
            self::MODULE_PLATFORM_CLI => 'coretsia/platform-cli',
            self::MODULE_PLATFORM_ERRORS => 'coretsia/platform-errors',
            self::MODULE_PLATFORM_HTTP => 'coretsia/platform-http',
            self::MODULE_PLATFORM_HTTP_APP => 'coretsia/platform-http-app',
            self::MODULE_PLATFORM_LOGGING => 'coretsia/platform-logging',
            self::MODULE_PLATFORM_PROBLEM_DETAILS => 'coretsia/platform-problem-details',
            self::MODULE_PLATFORM_REDACTION => 'coretsia/platform-redaction',
            self::MODULE_PLATFORM_ROUTING => 'coretsia/platform-routing',
            self::MODULE_PLATFORM_WORKER => 'coretsia/platform-worker',
            default => throw new \LogicException('app-builder-fixture-module-unknown'),
        };
    }

    /**
     * @return list<class-string>
     */
    private static function providers(string $moduleId): array
    {
        return match ($moduleId) {
            self::MODULE_CORE_FOUNDATION => [
                FoundationServiceProvider::class,
            ],
            self::MODULE_CORE_KERNEL => [
                KernelServiceProvider::class,
            ],
            self::MODULE_PLATFORM_CLI => [
                CliServiceProvider::class,
            ],
            self::MODULE_PLATFORM_ERRORS => [
                ErrorsServiceProvider::class,
            ],
            self::MODULE_PLATFORM_LOGGING => [
                LoggingServiceProvider::class,
            ],
            self::MODULE_PLATFORM_REDACTION => [
                RedactionServiceProvider::class,
            ],
            self::MODULE_PLATFORM_ROUTING => [
                RoutingServiceProvider::class,
            ],
            self::MODULE_PLATFORM_WORKER => [
                WorkerServiceProvider::class,
            ],
            self::MODULE_PLATFORM_HTTP,
            self::MODULE_PLATFORM_HTTP_APP,
            self::MODULE_PLATFORM_PROBLEM_DETAILS => [],
            default => throw new \LogicException('app-builder-fixture-module-unknown'),
        };
    }

    /**
     * @return list<string>
     */
    private static function requires(string $moduleId): array
    {
        return match ($moduleId) {
            self::MODULE_CORE_FOUNDATION => [],
            self::MODULE_CORE_KERNEL => [
                self::MODULE_CORE_FOUNDATION,
            ],
            self::MODULE_PLATFORM_CLI => [
                self::MODULE_CORE_KERNEL,
                self::MODULE_PLATFORM_ERRORS,
                self::MODULE_PLATFORM_REDACTION,
            ],
            self::MODULE_PLATFORM_ERRORS => [
                self::MODULE_CORE_FOUNDATION,
                self::MODULE_PLATFORM_REDACTION,
            ],
            self::MODULE_PLATFORM_LOGGING => [
                self::MODULE_CORE_FOUNDATION,
                self::MODULE_CORE_KERNEL,
                self::MODULE_PLATFORM_REDACTION,
            ],
            self::MODULE_PLATFORM_REDACTION => [
                self::MODULE_CORE_FOUNDATION,
            ],
            self::MODULE_PLATFORM_HTTP => [
                self::MODULE_CORE_FOUNDATION,
                self::MODULE_CORE_KERNEL,
                self::MODULE_PLATFORM_REDACTION,
            ],
            self::MODULE_PLATFORM_HTTP_APP => [
                self::MODULE_CORE_FOUNDATION,
                self::MODULE_PLATFORM_ERRORS,
                self::MODULE_PLATFORM_HTTP,
                self::MODULE_PLATFORM_PROBLEM_DETAILS,
                self::MODULE_PLATFORM_ROUTING,
            ],
            self::MODULE_PLATFORM_PROBLEM_DETAILS => [
                self::MODULE_CORE_FOUNDATION,
                self::MODULE_PLATFORM_ERRORS,
            ],
            self::MODULE_PLATFORM_ROUTING => [
                self::MODULE_CORE_FOUNDATION,
                self::MODULE_CORE_KERNEL,
                self::MODULE_PLATFORM_REDACTION,
            ],
            self::MODULE_PLATFORM_WORKER => [
                self::MODULE_CORE_KERNEL,
            ],
            default => throw new \LogicException('app-builder-fixture-module-unknown'),
        };
    }

    private static function manifestReader(ModuleManifest $manifest): ManifestReaderInterface
    {
        return new class ($manifest) implements ManifestReaderInterface {
            public function __construct(
                private readonly ModuleManifest $manifest,
            ) {
            }

            public function read(): ModuleManifest
            {
                return $this->manifest;
            }
        };
    }

    private static function meter(): MeterPortInterface
    {
        return new class () implements MeterPortInterface {
            public function increment(string $name, int $delta = 1, array $labels = []): void
            {
            }

            public function observe(string $name, int $value, array $labels = []): void
            {
            }
        };
    }

    /**
     * @param list<string> $moduleIds
     *
     * @return list<string>
     */
    private static function sortModuleIds(array $moduleIds): array
    {
        $moduleIds = \array_values(\array_unique($moduleIds));

        \usort(
            $moduleIds,
            static fn (string $a, string $b): int => \strcmp($a, $b),
        );

        return $moduleIds;
    }

    private static function foundationPackageRoot(): string
    {
        return \dirname(self::packageRoot()) . '/foundation';
    }

    private static function packageRoot(): string
    {
        return \dirname(__DIR__, 2);
    }

    private static function cliPackageRoot(): string
    {
        return \dirname(self::packageRoot(), 2) . '/platform/cli';
    }

    private static function errorsPackageRoot(): string
    {
        return \dirname(self::packageRoot(), 2) . '/platform/errors';
    }

    private static function httpAppPackageRoot(): string
    {
        return \dirname(self::packageRoot(), 2) . '/platform/http-app';
    }

    private static function httpPackageRoot(): string
    {
        return \dirname(self::packageRoot(), 2) . '/platform/http';
    }

    private static function loggingPackageRoot(): string
    {
        return \dirname(self::packageRoot(), 2) . '/platform/logging';
    }

    private static function problemDetailsPackageRoot(): string
    {
        return \dirname(self::packageRoot(), 2) . '/platform/problem-details';
    }

    private static function redactionPackageRoot(): string
    {
        return \dirname(self::packageRoot(), 2) . '/platform/redaction';
    }

    private static function routingPackageRoot(): string
    {
        return \dirname(self::packageRoot(), 2) . '/platform/routing';
    }
}

final readonly class AppBuilderBootResult
{
    /**
     * @param array<string,string> $artifactPaths
     */
    public function __construct(
        private string $applicationRoot,
        private ModulePlan $modulePlan,
        private ContainerInterface $container,
        private array $artifactPaths,
    ) {
    }

    public function applicationRoot(): string
    {
        return $this->applicationRoot;
    }

    public function modulePlan(): ModulePlan
    {
        return $this->modulePlan;
    }

    public function container(): ContainerInterface
    {
        return $this->container;
    }

    /**
     * @return array<string,string>
     */
    public function artifactPaths(): array
    {
        return $this->artifactPaths;
    }
}

final readonly class AppBuilderModulePlanResult
{
    public function __construct(
        private string $applicationRoot,
        private ModulePlan $modulePlan,
    ) {
    }

    public function applicationRoot(): string
    {
        return $this->applicationRoot;
    }

    public function modulePlan(): ModulePlan
    {
        return $this->modulePlan;
    }
}
