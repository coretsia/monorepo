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

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Module\ModuleDescriptor;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TaggedService;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\BootstrapConfig;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\Config\Source\ComposerPackageInstallPathResolver;
use Coretsia\Kernel\Config\Source\ConfigSourceLocationBuilder;
use Coretsia\Kernel\Container\ContainerGraphCompletenessValidator;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlan;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlanResolver;
use Coretsia\Kernel\Module\ModuleResolution;
use Coretsia\Kernel\Module\Preset\PresetNamespaceResolver;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Ops\KernelOpsSourceDefinitionProviderAdapter;
use Coretsia\Kernel\Tests\Support\ModeInfrastructureTestSupport;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Fixture\ConsoleContributionComposition\ApplicationACommand;
use Fixture\ConsoleContributionComposition\ApplicationZCommand;
use Fixture\ConsoleContributionComposition\CompositionCommand;
use Fixture\ConsoleContributionComposition\ExcludedCommand;
use Fixture\ConsoleContributionComposition\InactiveCommand;
use Fixture\ConsoleContributionComposition\InstalledCommand;
use Fixture\ConsoleContributionComposition\InstalledEnabledCommand;
use Fixture\ConsoleContributionComposition\LocalCommand;
use Fixture\ConsoleContributionComposition\SharedACommand;
use Fixture\ConsoleContributionComposition\SharedZCommand;
use PHPUnit\Framework\TestCase;

final class ConsoleContributionProviderCompositionTest extends TestCase
{
    private string $root;

    /** @var array<string, string> */
    private array $installRoots;

    protected function setUp(): void
    {
        $this->root = ModeInfrastructureTestSupport::root();
        $this->installRoots = [];
        CompositionProviderProbe::reset();
        CompositionCommand::$constructed = 0;

        ModeInfrastructureTestSupport::writePreset(
            $this->root . '/config/modes/composition-probe.php',
            'composition-probe',
            targetModules: [
                'api' => ['platform.api-runtime'],
                'console' => ['platform.zz-no-provider'],
                'web' => ['platform.web-runtime', 'platform.excluded'],
                'worker' => ['platform.inactive'],
            ],
        );
        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/config/app.php', [
            'appEnv' => 'local',
            'preset' => 'composition-probe',
            'activeTargets' => ['web', 'api'],
            'moduleOverrides' => [
                'console' => [
                    'include' => ['platform.local'],
                    'exclude' => ['platform.excluded'],
                ],
            ],
        ]);
        $this->writeApplicationProviders(
            [CompositionApplicationZProvider::class, CompositionApplicationAProvider::class],
        );

        foreach (['api', 'web', 'worker'] as $target) {
            ModeInfrastructureTestSupport::write(
                $this->root . '/apps/' . $target . '/config/roots.php',
                '<?php file_put_contents(' . \var_export($this->root . '/foreign-phase-b-read', true)
                . ', "phase-b"); throw new \LogicException("unexpected-foreign-phase-b-read");',
            );
        }
    }

    protected function tearDown(): void
    {
        ModeInfrastructureTestSupport::remove($this->root);
    }

    public function testConsoleCompositionKeepsActualTargetClosuresAndProviderTiersSeparate(): void
    {
        [$bootstrap, $resolution] = $this->resolve(AppTarget::Console);
        $originalPlan = $resolution->plan()->toArray();

        self::assertSame(['api', 'console', 'web'], $resolution->projectTargets());
        self::assertSame(['api', 'console', 'web'], \array_keys($resolution->projectModulePlans()));
        self::assertSame($resolution->plan(), $resolution->projectModulePlans()['console']);
        self::assertSame([
            'core.foundation',
            'core.kernel',
            'platform.cli',
            'platform.local',
            'platform.zz-no-provider',
        ], ModeInfrastructureTestSupport::values($resolution->plan()->topologicalOrder()));
        self::assertSame([
            'core.foundation',
            'core.kernel',
            'platform.api-runtime',
            'platform.shared',
        ], ModeInfrastructureTestSupport::values($resolution->projectModulePlans()['api']->enabled()));
        self::assertSame([
            'core.foundation',
            'core.kernel',
            'platform.excluded',
            'platform.shared',
            'platform.web-runtime',
        ], ModeInfrastructureTestSupport::values($resolution->projectModulePlans()['web']->enabled()));
        self::assertTrue($resolution->plan()->hasExcludedModule('platform.excluded'));
        self::assertFalse($resolution->plan()->hasEnabledModule('platform.shared'));

        $expected = self::consoleEntries();
        $plan = new ContainerProviderPlanResolver()->resolve($resolution, $this->root);
        self::assertSame($expected, $plan->entries());
        self::assertSame(\array_column($expected, 'providerClass'), $plan->providerClasses());
        self::assertSame([], CompositionProviderProbe::$constructed);
        self::assertSame([], CompositionProviderProbe::$defined);

        $sourceSet = new ConfigSourceLocationBuilder(
            installPathResolver: new ComposerPackageInstallPathResolver($this->installRoots),
            modePresetLoaderFactory: ModeInfrastructureTestSupport::factory(\dirname(__DIR__, 2)),
            presetNamespaceResolver: new PresetNamespaceResolver(),
        )->build($bootstrap, $resolution);
        self::assertSame(['kernel', 'local'], $sourceSet->splitRoots());
        self::assertSame(
            ['core.kernel', 'platform.local'],
            \array_column($sourceSet->packageDefaultSources(), 'moduleId')
        );
        self::assertSame(
            ['core.kernel', 'platform.local'],
            \array_column($sourceSet->packageRuleSources(), 'moduleId'),
        );

        [$source, $origins] = $this->sourceComposition($plan);
        self::assertSame($plan->providerClasses(), CompositionProviderProbe::$constructed);
        self::assertSame($plan->providerClasses(), CompositionProviderProbe::$defined);
        $sourceContext = new ConsoleCommandAvailabilityContext(
            [['app' => 'api'], ['app' => 'console'], ['app' => 'web']],
            $origins,
        );

        CompositionProviderProbe::reset();
        $graph = ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
            moduleResolution: $resolution,
            compiledConfig: [],
            applicationRoot: $this->root,
        )->toArray();
        self::assertSame($plan->providerClasses(), CompositionProviderProbe::$constructed);
        self::assertSame($plan->providerClasses(), CompositionProviderProbe::$defined);
        $parameters = $graph['parameters'];
        $projection = $parameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROVIDER_PLAN];
        $expectedProjection = [];
        foreach ($expected as $entry) {
            $entry['enabledTargets'] = \array_map(
                static fn (string $target): array => ['app' => $target],
                $entry['enabledTargets']
            );
            \ksort($entry, \SORT_STRING);
            $expectedProjection[] = $entry;
        }
        self::assertSame($expectedProjection, $projection);
        self::assertSame(
            [['app' => 'api'], ['app' => 'console'], ['app' => 'web']],
            $parameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROJECT_TARGETS]
        );
        self::assertSame(
            ConsoleCommandAvailabilityContext::class,
            $graph['aliases'][CommandAvailabilityContextInterface::class],
        );

        $compiledContext = new ConsoleCommandAvailabilityContext(
            $parameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROJECT_TARGETS],
            $parameters[ContainerGraphCompletenessValidator::PARAM_CONSOLE_SERVICE_ORIGINS],
        );
        $this->assertCommands($source, $graph, $sourceContext, $compiledContext);

        foreach (
            [
                CompositionKernelZProvider::SERVICE_ID,
                CompositionKernelAProvider::SERVICE_ID,
                CompositionLocalNativeProvider::SERVICE_ID,
            ] as $id
        ) {
            self::assertContains($id, $source->serviceIds());
            self::assertArrayHasKey($id, $graph['services']);
        }
        foreach (
            [
                CompositionSharedRuntimeProvider::SERVICE_ID,
                CompositionWebRuntimeProvider::SERVICE_ID,
                CompositionApiRuntimeProvider::SERVICE_ID,
                CompositionWebApplicationProvider::SERVICE_ID,
                CompositionApiApplicationProvider::SERVICE_ID,
                CompositionWorkerApplicationProvider::SERVICE_ID,
                ExcludedCommand::class,
                InactiveCommand::class,
                InstalledEnabledCommand::class,
            ] as $id
        ) {
            self::assertNotContains($id, $source->serviceIds());
            self::assertArrayNotHasKey($id, $graph['services']);
            self::assertNull($sourceContext->originForService($id));
            self::assertNull($compiledContext->originForService($id));
        }
        self::assertSame($originalPlan, $resolution->plan()->toArray());
        self::assertSame(0, CompositionCommand::$constructed);
        self::assertSame(0, CompositionProviderProbe::$servicesConstructed);
        self::assertFileDoesNotExist($this->root . '/foreign-phase-b-read');
        self::assertDirectoryDoesNotExist($this->root . '/var/cache');
    }

    public function testActualConsoleCommandDiscoveryDoesNotBootForeignTargetContainers(): void
    {
        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/config/app.php', [
            'appEnv' => 'local',
            'preset' => 'micro',
            'activeTargets' => ['web', 'worker', 'api'],
        ]);
        ArtifactPipelineTestSupport::writePhpReturn(
            $this->root . '/config/logging.php',
            ['driver' => 'null'],
        );

        $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($this->root));

        self::assertInstanceOf(Container::class, $host);

        $availability = $host->get(CommandAvailabilityContextInterface::class);

        self::assertInstanceOf(ConsoleCommandAvailabilityContext::class, $availability);
        self::assertSame(['api', 'console', 'web', 'worker'], $availability->projectTargets());

        $catalog = $host->get(CommandCatalog::class);

        self::assertInstanceOf(CommandCatalog::class, $catalog);

        $routes = $catalog->require(RoutesCompileCommand::NAME);

        self::assertSame(RoutesCompileCommand::class, $routes->serviceId());
        self::assertSame(['api', 'web'], $routes->effectiveTargets());
        self::assertSame(ApplicationZCommand::class, $catalog->require(ApplicationZCommand::NAME)->serviceId());
        self::assertSame(ApplicationACommand::class, $catalog->require(ApplicationACommand::NAME)->serviceId());

        $expected = [
            CompositionApplicationZProvider::class,
            CompositionApplicationAProvider::class,
        ];
        self::assertSame($expected, CompositionProviderProbe::$constructed);
        self::assertSame($expected, CompositionProviderProbe::$defined);

        foreach (
            [
                CompositionApiApplicationProvider::SERVICE_ID,
                CompositionWebApplicationProvider::SERVICE_ID,
                CompositionWorkerApplicationProvider::SERVICE_ID,
            ] as $id
        ) {
            self::assertNotContains($id, $host->serviceIds());
        }

        self::assertSame(0, CompositionProviderProbe::$servicesConstructed);
        self::assertSame(0, CompositionCommand::$constructed);
        self::assertFileDoesNotExist($this->root . '/foreign-phase-b-read');
        self::assertDirectoryDoesNotExist($this->root . '/var/cache');
    }

    public function testNonConsoleCompositionContainsOnlyTargetLocalRuntimeAndApplicationProviders(): void
    {
        [, $resolution] = $this->resolve(AppTarget::Web);
        self::assertSame([], $resolution->projectTargets());
        self::assertSame([], $resolution->projectModulePlans());
        $plan = new ContainerProviderPlanResolver()->resolve($resolution, $this->root);
        self::assertSame([
            self::entry('core.kernel', CompositionKernelZProvider::class, 1, 0, 'native', ['web']),
            self::entry('core.kernel', CompositionKernelAProvider::class, 1, 1, 'native', ['web']),
            self::entry('platform.shared', CompositionSharedRuntimeProvider::class, 3, 0, 'native', ['web']),
            self::entry('platform.web-runtime', CompositionWebRuntimeProvider::class, 4, 0, 'native', ['web']),
            self::entry(null, CompositionWebApplicationProvider::class, 5, 0, 'application', ['web']),
        ], $plan->entries());
        self::assertSame([], CompositionProviderProbe::$constructed);
        self::assertSame([], CompositionProviderProbe::$defined);
        [$source, $origins] = $this->sourceComposition($plan, console: false);
        self::assertSame([], $origins);
        self::assertSame($plan->providerClasses(), CompositionProviderProbe::$constructed);
        self::assertSame($plan->providerClasses(), CompositionProviderProbe::$defined);
        self::assertSame([], $source->get(TagRegistry::class)->all(ReservedTags::CLI_COMMAND));
        self::assertContains(CompositionWebRuntimeProvider::SERVICE_ID, $source->serviceIds());
        self::assertContains(CompositionWebApplicationProvider::SERVICE_ID, $source->serviceIds());
        self::assertNotContains(CommandAvailabilityContextInterface::class, $source->serviceIds());

        CompositionProviderProbe::reset();
        $graph = ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
            $resolution,
            [],
            $this->root,
        )->toArray();

        self::assertSame($plan->providerClasses(), CompositionProviderProbe::$constructed);
        self::assertSame($plan->providerClasses(), CompositionProviderProbe::$defined);
        self::assertArrayHasKey(CompositionWebRuntimeProvider::SERVICE_ID, $graph['services']);
        self::assertArrayHasKey(CompositionSharedRuntimeProvider::SERVICE_ID, $graph['services']);
        self::assertArrayHasKey(CompositionWebApplicationProvider::SERVICE_ID, $graph['services']);
        self::assertArrayNotHasKey(CompositionApiRuntimeProvider::SERVICE_ID, $graph['services']);
        self::assertArrayNotHasKey(CompositionLocalNativeProvider::SERVICE_ID, $graph['services']);
        self::assertArrayNotHasKey(CompositionApiApplicationProvider::SERVICE_ID, $graph['services']);
        foreach (
            [
                InstalledCommand::class,
                InstalledEnabledCommand::class,
                ExcludedCommand::class,
                InactiveCommand::class,
                LocalCommand::class,
                SharedZCommand::class,
                SharedACommand::class,
                ApplicationZCommand::class,
                ApplicationACommand::class,
            ] as $id
        ) {
            self::assertNotContains($id, $source->serviceIds());
            self::assertArrayNotHasKey($id, $graph['services']);
        }
        self::assertArrayNotHasKey(ReservedTags::CLI_COMMAND, $graph['tags']);
        self::assertArrayNotHasKey(CommandAvailabilityContextInterface::class, $graph['aliases']);
        self::assertArrayNotHasKey(ConsoleCommandAvailabilityContext::class, $graph['services']);
        self::assertArrayNotHasKey(
            ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROVIDER_PLAN,
            $graph['parameters'],
        );
        self::assertSame(0, CompositionCommand::$constructed);
        self::assertSame(0, CompositionProviderProbe::$servicesConstructed);
        self::assertFileDoesNotExist($this->root . '/foreign-phase-b-read');
    }

    public function testDuplicateProviderClassAcrossContributionAndApplicationTiersFailsBeforeConstruction(): void
    {
        $this->writeApplicationProviders([CompositionSharedZProvider::class]);
        [, $resolution] = $this->resolve(AppTarget::Console);

        $this->assertRejected(
            fn () => new ContainerProviderPlanResolver()->resolve($resolution, $this->root),
            ContainerDefinitionInvalidException::REASON_PROVIDER_INVALID,
        );
        $this->assertRejected(
            fn () => ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
                $resolution,
                [],
                $this->root,
            ),
            ContainerDefinitionInvalidException::REASON_PROVIDER_INVALID,
        );
        self::assertSame([], CompositionProviderProbe::$constructed);
        self::assertSame([], CompositionProviderProbe::$defined);
        self::assertSame(0, CompositionCommand::$constructed);
        self::assertSame(0, CompositionProviderProbe::$servicesConstructed);
    }

    public function testCrossOriginCommandClaimFailsInSourceAndCompiledComposition(): void
    {
        $this->writeApplicationProviders([CompositionConflictingApplicationProvider::class]);
        [, $resolution] = $this->resolve(AppTarget::Console);
        $plan = new ContainerProviderPlanResolver()->resolve($resolution, $this->root);
        self::assertSame(
            CompositionConflictingApplicationProvider::class,
            $plan->providerClasses()[\count($plan->entries()) - 1],
        );

        $this->assertRejected(
            fn () => $this->sourceComposition($plan),
            ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID,
        );
        self::assertSame($plan->providerClasses(), CompositionProviderProbe::$defined);
        CompositionProviderProbe::reset();
        $this->assertRejected(
            fn () => ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
                $resolution,
                [],
                $this->root,
            ),
            ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID,
        );
        self::assertSame($plan->providerClasses(), CompositionProviderProbe::$defined);
        self::assertSame(0, CompositionCommand::$constructed);
        self::assertSame(0, CompositionProviderProbe::$servicesConstructed);
        self::assertFileDoesNotExist($this->root . '/foreign-phase-b-read');
    }

    /** @param list<class-string<ContainerDefinitionProviderInterface>> $consoleProviders */
    private function writeApplicationProviders(array $consoleProviders): void
    {
        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/apps/providers.php', [
            'web' => [CompositionWebApplicationProvider::class],
            'console' => $consoleProviders,
            'api' => [CompositionApiApplicationProvider::class],
            'worker' => [CompositionWorkerApplicationProvider::class],
        ]);
    }

    /** @return array{BootstrapConfig, ModuleResolution} */
    private function resolve(AppTarget $target): array
    {
        $kernelRoot = \dirname(__DIR__, 2);
        $kernelConfig = require $kernelRoot . '/config/kernel.php';
        $resolver = ModeInfrastructureTestSupport::bootstrapConfigResolver();
        $snapshot = $resolver->sourceResolver()->resolveApplicationRoot($this->root, $kernelConfig);
        $bootstrap = $resolver->resolve(new BootstrapInput($this->root, $target), $kernelConfig, $snapshot);
        $orchestrator = ModeInfrastructureTestSupport::orchestrator($kernelRoot, $this->manifest());

        return [
            $bootstrap,
            $orchestrator->resolveForContainerComposition($bootstrap, $snapshot, $resolver, $kernelConfig),
        ];
    }

    private function manifest(): ModuleManifest
    {
        $descriptors = [];
        // Start with non-canonical ordering; the real manifest and plan own ordering.
        foreach (
            [
                'platform.web-runtime' => [
                    'requires' => ['platform.shared'],
                    'conflicts' => ['platform.api-runtime'],
                    'providers' => [CompositionWebRuntimeProvider::class],
                    'defaultsConfigPath' => 'config/web_runtime.php',
                ],
                'platform.zz-no-provider' => ['requires' => ['core.kernel']],
                'platform.shared' => [
                    'requires' => ['core.kernel'],
                    'providers' => [CompositionSharedRuntimeProvider::class],
                    'consoleProviders' => [
                        self::declaration(CompositionSharedZProvider::class),
                        self::declaration(CompositionSharedAProvider::class),
                    ],
                    'defaultsConfigPath' => 'config/shared.php',
                ],
                'platform.local' => [
                    'requires' => ['core.kernel'],
                    'providers' => [CompositionLocalNativeProvider::class],
                    'consoleProviders' => [self::declaration(CompositionLocalConsoleProvider::class)],
                    'defaultsConfigPath' => 'config/local.php',
                ],
                'platform.installed' => [
                    'requires' => ['core.kernel'],
                    'consoleProviders' => [
                        self::declaration(CompositionInstalledEnabledProvider::class),
                        self::declaration(CompositionInstalledProjectProvider::class, 'installed-project'),
                    ],
                    'defaultsConfigPath' => 'config/installed.php',
                ],
                'platform.inactive' => [
                    'requires' => ['core.kernel'],
                    'consoleProviders' => [self::declaration(CompositionInactiveProvider::class)],
                ],
                'platform.excluded' => [
                    'requires' => ['core.kernel'],
                    'consoleProviders' => [self::declaration(CompositionExcludedProvider::class)],
                    'defaultsConfigPath' => 'config/excluded.php',
                ],
                'platform.cli' => ['requires' => ['core.kernel']],
                'platform.api-runtime' => [
                    'requires' => ['platform.shared'],
                    'conflicts' => ['platform.web-runtime'],
                    'providers' => [CompositionApiRuntimeProvider::class],
                    'defaultsConfigPath' => 'config/api_runtime.php',
                ],
                'core.kernel' => [
                    'requires' => ['core.foundation'],
                    'providers' => [CompositionKernelZProvider::class, CompositionKernelAProvider::class],
                    'defaultsConfigPath' => 'config/kernel.php',
                ],
                'core.foundation' => [],
            ] as $id => $metadata
        ) {
            $composerName = 'coretsia/' . \str_replace('.', '-', $id);
            $descriptors[] = new ModuleDescriptor(
                id: ModuleId::fromString($id),
                composerName: $composerName,
                packageKind: 'runtime',
                moduleClass: null,
                capabilities: [],
                metadata: $metadata,
            );
            if (isset($metadata['defaultsConfigPath'])) {
                $installRoot = $this->root . '/packages/' . $id;
                $this->installRoots[$composerName] = $installRoot;
                ArtifactPipelineTestSupport::writePhpReturn($installRoot . '/' . $metadata['defaultsConfigPath'], []);
                ArtifactPipelineTestSupport::writePhpReturn($installRoot . '/config/rules.php', []);
            }
        }

        return new ModuleManifest($descriptors);
    }

    /** @return array{Container, list<array<string, mixed>>} */
    private function sourceComposition(ContainerProviderPlan $plan, bool $console = true): array
    {
        $validator = new ContainerGraphCompletenessValidator();
        $providers = [];
        foreach ($plan->entries() as $entry) {
            $class = $entry['providerClass'];
            $providers[] = new KernelOpsSourceDefinitionProviderAdapter(
                new $class(),
                $entry['kind'] === 'application',
                $validator,
            );
        }
        $builder = new ContainerBuilder();
        $origins = [];
        $builder->registerProviders(
            $providers,
            static function (array $registrations) use ($validator, $plan, $console, &$origins): void {
                $origins = $validator->validateProviderRegistrations($plan, $registrations, console: $console);
            },
        );

        return [$builder->build(), $origins];
    }

    private function assertCommands(
        Container $source,
        array $graph,
        ConsoleCommandAvailabilityContext $sourceContext,
        ConsoleCommandAvailabilityContext $compiledContext,
    ): void {
        $expected = [
            InstalledCommand::class => [
                'project-contribution',
                'platform.installed',
                CompositionInstalledProjectProvider::class,
                [],
            ],
            LocalCommand::class => [
                'contribution',
                'platform.local',
                CompositionLocalConsoleProvider::class,
                ['console'],
            ],
            SharedZCommand::class => [
                'contribution',
                'platform.shared',
                CompositionSharedZProvider::class,
                ['api', 'web'],
            ],
            SharedACommand::class => [
                'contribution',
                'platform.shared',
                CompositionSharedAProvider::class,
                ['api', 'web'],
            ],
            ApplicationZCommand::class => ['application', null, CompositionApplicationZProvider::class, ['console']],
            ApplicationACommand::class => ['application', null, CompositionApplicationAProvider::class, ['console']],
        ];
        $ids = \array_keys($expected);
        \sort($ids, \SORT_STRING);
        $registry = $source->get(TagRegistry::class);
        self::assertInstanceOf(TagRegistry::class, $registry);
        self::assertSame(
            $ids,
            \array_map(static fn (TaggedService $tag): string => $tag->id(), $registry->all(ReservedTags::CLI_COMMAND)),
        );
        self::assertSame($ids, \array_column($graph['tags'][ReservedTags::CLI_COMMAND], 'id'));
        self::assertSame(['api', 'console', 'web'], $sourceContext->projectTargets());
        self::assertSame($sourceContext->projectTargets(), $compiledContext->projectTargets());

        foreach ($expected as $id => [$kind, $owner, $provider, $targets]) {
            $origin = [
                'kind' => $kind,
                'moduleId' => $owner,
                'providerClass' => $provider,
                'enabledTargets' => $targets,
            ];
            self::assertContains($id, $source->serviceIds());
            self::assertArrayHasKey($id, $graph['services']);
            self::assertSame($origin, $sourceContext->originForService($id));
            self::assertSame($origin, $compiledContext->originForService($id));
        }
        self::assertNull($sourceContext->originForService(CompositionSharedRuntimeProvider::SERVICE_ID));
        self::assertNull($compiledContext->originForService(CompositionSharedRuntimeProvider::SERVICE_ID));
    }

    private function assertRejected(\Closure $operation, string $reason): void
    {
        try {
            $operation();
            self::fail('Invalid provider composition must fail closed.');
        } catch (ContainerDefinitionInvalidException $exception) {
            self::assertSame($reason, $exception->reason());
        }
    }

    /** @return list<array<string, mixed>> */
    private static function consoleEntries(): array
    {
        return [
            self::entry('core.kernel', CompositionKernelZProvider::class, 1, 0, 'native', ['api', 'console', 'web']),
            self::entry('core.kernel', CompositionKernelAProvider::class, 1, 1, 'native', ['api', 'console', 'web']),
            self::entry('platform.local', CompositionLocalNativeProvider::class, 3, 0, 'native', ['console']),
            self::entry(
                'platform.installed',
                CompositionInstalledProjectProvider::class,
                5,
                0,
                'project-contribution',
                [],
            ),
            self::entry('platform.local', CompositionLocalConsoleProvider::class, 6, 0, 'contribution', ['console']),
            self::entry('platform.shared', CompositionSharedZProvider::class, 7, 0, 'contribution', ['api', 'web']),
            self::entry('platform.shared', CompositionSharedAProvider::class, 7, 1, 'contribution', ['api', 'web']),
            self::entry(null, CompositionApplicationZProvider::class, 8, 0, 'application', ['console']),
            self::entry(null, CompositionApplicationAProvider::class, 8, 1, 'application', ['console']),
        ];
    }

    /** @param list<string> $targets */
    private static function entry(
        ?string $module,
        string $provider,
        int $moduleOrder,
        int $providerOrder,
        string $kind,
        array $targets,
    ): array {
        return [
            'moduleId' => $module,
            'providerClass' => $provider,
            'moduleOrder' => $moduleOrder,
            'providerOrder' => $providerOrder,
            'kind' => $kind,
            'enabledTargets' => $targets,
        ];
    }

    private static function declaration(string $provider, string $availability = 'enabled'): array
    {
        return ['providerClass' => $provider, 'availability' => $availability];
    }
}

abstract class CompositionProviderProbe implements ContainerDefinitionProviderInterface
{
    public const string SERVICE_ID = 'fixture.composition.base';
    public const ?string COMMAND = null;

    /** @var list<class-string> */
    public static array $constructed = [];

    /** @var list<class-string> */
    public static array $defined = [];

    public static int $servicesConstructed = 0;

    public function __construct()
    {
        self::$constructed[] = static::class;
    }

    public static function reset(): void
    {
        self::$constructed = [];
        self::$defined = [];
        self::$servicesConstructed = 0;
    }

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        self::$defined[] = static::class;
        /** @var class-string<CompositionCommand>|null $command */
        $command = static::COMMAND;
        if ($command !== null) {
            $command::define($definitions);

            return;
        }
        $definitions->classService(static::SERVICE_ID, CompositionValue::class, [static::SERVICE_ID]);
    }
}

final readonly class CompositionValue
{
    public function __construct(public string $value)
    {
        ++CompositionProviderProbe::$servicesConstructed;
    }
}

final class CompositionKernelZProvider extends CompositionProviderProbe
{
    public const string SERVICE_ID = 'fixture.composition.kernel-z';
}

final class CompositionKernelAProvider extends CompositionProviderProbe
{
    public const string SERVICE_ID = 'fixture.composition.kernel-a';
}

final class CompositionLocalNativeProvider extends CompositionProviderProbe
{
    public const string SERVICE_ID = 'fixture.composition.local-native';
}

final class CompositionSharedRuntimeProvider extends CompositionProviderProbe
{
    public const string SERVICE_ID = 'fixture.composition.shared-runtime';
}

final class CompositionWebRuntimeProvider extends CompositionProviderProbe
{
    public const string SERVICE_ID = 'fixture.composition.web-runtime';
}

final class CompositionApiRuntimeProvider extends CompositionProviderProbe
{
    public const string SERVICE_ID = 'fixture.composition.api-runtime';
}

final class CompositionWebApplicationProvider extends CompositionProviderProbe
{
    public const string SERVICE_ID = 'fixture.composition.web-application';
}

final class CompositionApiApplicationProvider extends CompositionProviderProbe
{
    public const string SERVICE_ID = 'fixture.composition.api-application';
}

final class CompositionWorkerApplicationProvider extends CompositionProviderProbe
{
    public const string SERVICE_ID = 'fixture.composition.worker-application';
}

final class CompositionExcludedProvider extends CompositionProviderProbe
{
    public const ?string COMMAND = ExcludedCommand::class;
}

final class CompositionInactiveProvider extends CompositionProviderProbe
{
    public const ?string COMMAND = InactiveCommand::class;
}

final class CompositionInstalledEnabledProvider extends CompositionProviderProbe
{
    public const ?string COMMAND = InstalledEnabledCommand::class;
}

final class CompositionInstalledProjectProvider extends CompositionProviderProbe
{
    public const ?string COMMAND = InstalledCommand::class;
}

final class CompositionLocalConsoleProvider extends CompositionProviderProbe
{
    public const ?string COMMAND = LocalCommand::class;
}

final class CompositionSharedZProvider extends CompositionProviderProbe
{
    public const ?string COMMAND = SharedZCommand::class;
}

final class CompositionSharedAProvider extends CompositionProviderProbe
{
    public const ?string COMMAND = SharedACommand::class;
}

final class CompositionApplicationZProvider extends CompositionProviderProbe
{
    public const ?string COMMAND = ApplicationZCommand::class;
}

final class CompositionApplicationAProvider extends CompositionProviderProbe
{
    public const ?string COMMAND = ApplicationACommand::class;
}

final class CompositionConflictingApplicationProvider extends CompositionProviderProbe
{
    public const ?string COMMAND = SharedZCommand::class;
}

namespace Fixture\ConsoleContributionComposition;

use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Contracts\Cli\Output\OutputInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Tag\ReservedTags;

abstract class CompositionCommand implements CommandInterface
{
    public const string NAME = 'composition:base';
    public const string SUMMARY = 'Execute a composition fixture command.';
    public const string GROUP = 'composition';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [];
    public const array SCOPE = ['kind' => 'project', 'targets' => [], 'selector' => null];

    public static int $constructed = 0;

    public function __construct()
    {
        ++self::$constructed;
    }

    public function name(): string
    {
        return static::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        return 0;
    }

    public static function define(ContainerDefinitionBuilder $definitions): void
    {
        $definitions
            ->classService(static::class, static::class)
            ->tag(ReservedTags::CLI_COMMAND, static::class, meta: [
                'name' => static::NAME,
                'summary' => static::SUMMARY,
                'group' => static::GROUP,
                'hidden' => static::HIDDEN,
                'arguments' => static::ARGUMENTS,
                'options' => static::OPTIONS,
                'scope' => static::SCOPE,
            ]);
    }
}

final class InstalledCommand extends CompositionCommand
{
    public const string NAME = 'composition:installed';
}

final class LocalCommand extends CompositionCommand
{
    public const string NAME = 'composition:local';
    public const array SCOPE = ['kind' => 'console', 'targets' => [['app' => 'console']], 'selector' => null];
}

final class SharedZCommand extends CompositionCommand
{
    public const string NAME = 'composition:shared-z';
    public const array OPTIONS = [
        [
            'name' => 'app',
            'summary' => 'Application target (web or api).',
            'value' => 'required',
            'repeatable' => false,
        ],
    ];
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [['app' => 'api'], ['app' => 'web']],
        'selector' => 'app',
    ];
}

final class SharedACommand extends CompositionCommand
{
    public const string NAME = 'composition:shared-a';
    public const array OPTIONS = [
        [
            'name' => 'app',
            'summary' => 'Application target (web or api).',
            'value' => 'required',
            'repeatable' => false,
        ],
    ];
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [['app' => 'api'], ['app' => 'web']],
        'selector' => 'app',
    ];
}

final class ApplicationZCommand extends CompositionCommand
{
    public const string NAME = 'composition:application-z';
    public const array SCOPE = ['kind' => 'console', 'targets' => [['app' => 'console']], 'selector' => null];
}

final class ApplicationACommand extends CompositionCommand
{
    public const string NAME = 'composition:application-a';
    public const array SCOPE = ['kind' => 'console', 'targets' => [['app' => 'console']], 'selector' => null];
}

final class ExcludedCommand extends CompositionCommand
{
    public const string NAME = 'composition:excluded';
    public const array SCOPE = ['kind' => 'target', 'targets' => [['app' => 'web']], 'selector' => null];
}

final class InactiveCommand extends CompositionCommand
{
    public const string NAME = 'composition:inactive';
    public const array SCOPE = ['kind' => 'target', 'targets' => [['app' => 'worker']], 'selector' => null];
}

final class InstalledEnabledCommand extends CompositionCommand
{
    public const string NAME = 'composition:installed-enabled';
    public const array SCOPE = ['kind' => 'target', 'targets' => [['app' => 'web']], 'selector' => null];
}
