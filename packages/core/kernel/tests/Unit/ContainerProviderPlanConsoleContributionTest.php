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

namespace Coretsia\Kernel\Tests\Unit;

use Coretsia\Contracts\Module\ModuleDescriptor;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\BootstrapConfig;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\Config\Source\ComposerPackageInstallPathResolver;
use Coretsia\Kernel\Config\Source\ConfigSourceLocationBuilder;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlan;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlanResolver;
use Coretsia\Kernel\Module\ModuleResolution;
use Coretsia\Kernel\Module\Preset\PresetNamespaceResolver;
use Coretsia\Kernel\Tests\Support\ModeInfrastructureTestSupport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContainerProviderPlanConsoleContributionTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = ModeInfrastructureTestSupport::root();
        ConsoleContributionPlanProbeProvider::$constructions = 0;
        ConsoleContributionPlanProbeProvider::$definitions = 0;

        ModeInfrastructureTestSupport::writePreset(
            $this->root . '/config/modes/contribution-test.php',
            'contribution-test',
            targetModules: [
                'api' => ['platform.api-root'],
                'console' => [],
                'web' => ['platform.web-root', 'platform.excluded'],
                'worker' => ['platform.inactive'],
            ],
        );

        ModeInfrastructureTestSupport::write(
            $this->root . '/apps/providers.php',
            '<?php return ' . \var_export([
                'console' => [
                    ConsoleContributionPlanApplicationZProvider::class,
                    ConsoleContributionPlanApplicationAProvider::class,
                ],
                'web' => [ConsoleContributionPlanWebApplicationProvider::class],
            ], true) . ';',
        );
    }

    protected function tearDown(): void
    {
        ModeInfrastructureTestSupport::remove($this->root);
    }

    public function testConsoleAdmitsOnlyEligibleDeclarationsInCanonicalOwnerAndDeclarationOrder(): void
    {
        [$bootstrap, $resolution] = $this->resolution();
        $modulePlan = $resolution->plan();

        self::assertSame(['api', 'console', 'web'], $resolution->projectTargets());
        self::assertSame(['api', 'console', 'web'], \array_keys($resolution->projectModulePlans()));
        self::assertSame($modulePlan, $resolution->projectModulePlans()['console']);
        self::assertSame([
            'core.foundation',
            'core.kernel',
            'platform.cli',
        ], ModeInfrastructureTestSupport::values($modulePlan->enabled()));
        self::assertSame(['platform.excluded'], ModeInfrastructureTestSupport::values($modulePlan->excluded()));
        self::assertSame([
            'core.foundation',
            'core.kernel',
            'platform.api-root',
            'platform.shared',
        ], ModeInfrastructureTestSupport::values($resolution->projectModulePlans()['api']->enabled()));
        self::assertSame([
            'core.foundation',
            'core.kernel',
            'platform.excluded',
            'platform.shared',
            'platform.web-root',
        ], ModeInfrastructureTestSupport::values($resolution->projectModulePlans()['web']->enabled()));
        self::assertSame(
            ['platform.shared'],
            ModeInfrastructureTestSupport::values(
                $resolution->projectModulePlans()['api']->modules()['platform.api-root']->requires(),
            )
        );
        self::assertSame(
            ['platform.shared'],
            ModeInfrastructureTestSupport::values(
                $resolution->projectModulePlans()['web']->modules()['platform.web-root']->requires(),
            )
        );

        $original = $modulePlan->toArray();
        $resolver = new ContainerProviderPlanResolver();
        $plan = $resolver->resolve($resolution, $this->root);

        $expected = self::expectedEntries();
        self::assertSame($expected, $plan->entries());
        self::assertSame(\array_column($expected, 'providerClass'), $plan->providerClasses());

        foreach (
            [
                ConsoleContributionPlanExcludedEnabledProvider::class,
                ConsoleContributionPlanInstalledEnabledProvider::class,
                ConsoleContributionPlanInactiveProvider::class,
                ConsoleContributionPlanSharedNativeProvider::class,
                ConsoleContributionPlanLocalNativeProvider::class,
                ConsoleContributionPlanLocalEnabledProvider::class,
                ConsoleContributionPlanWebApplicationProvider::class,
            ] as $unavailable
        ) {
            self::assertNotContains($unavailable, $plan->providerClasses());
        }

        // No foreign contributor acquires runtime entries or config ownership.
        self::assertSame($original, $modulePlan->toArray());
        $this->assertConfigSources($bootstrap, $resolution, ['cli', 'kernel'], ['core.kernel', 'platform.cli']);
        $this->assertNoProviderExecution();

        // The manifest and the project projection are independently canonicalized.
        $permuted = new ModuleResolution(
            manifest: new ModuleManifest(\array_reverse($resolution->manifest()->modules())),
            plan: $modulePlan,
            projectTargets: \array_reverse($resolution->projectTargets()),
            projectModulePlans: \array_reverse($resolution->projectModulePlans(), true),
        );
        self::assertSame($expected, $resolver->resolve($permuted, $this->root)->entries());

        // Also rerun actual selection and closure resolution from reordered inputs.
        [, $reordered] = $this->resolution(
            targets: ['api', 'web'],
            reverseManifest: true,
        );
        self::assertSame($original, $reordered->plan()->toArray());
        self::assertSame($expected, $resolver->resolve($reordered, $this->root)->entries());
        $this->assertNoProviderExecution();
    }

    public function testConsoleExplicitIncludeEnablesNativeRuntimeAndItsContributionWithoutMergingForeignPlans(): void
    {
        [$bootstrap, $resolution] = $this->resolution(include: ['platform.local']);
        $modulePlan = $resolution->plan();
        self::assertSame([
            'core.foundation',
            'core.kernel',
            'platform.cli',
            'platform.local',
        ], ModeInfrastructureTestSupport::values($modulePlan->enabled()));
        self::assertTrue($modulePlan->hasExcludedModule('platform.excluded'));
        self::assertFalse($modulePlan->hasEnabledModule('platform.shared'));
        self::assertFalse($modulePlan->hasEnabledModule('platform.installed'));

        $expected = [
            self::entry(
                'core.kernel',
                ConsoleContributionPlanKernelZProvider::class,
                1,
                0,
                'native',
                ['api', 'console', 'web'],
            ),
            self::entry(
                'core.kernel',
                ConsoleContributionPlanKernelAProvider::class,
                1,
                1,
                'native',
                ['api', 'console', 'web'],
            ),
            self::entry('platform.cli', ConsoleContributionPlanCliProvider::class, 2, 0, 'native', ['console']),
            self::entry(
                'platform.local',
                ConsoleContributionPlanLocalNativeProvider::class,
                3,
                0,
                'native',
                ['console'],
            ),
            self::entry(
                'platform.excluded',
                ConsoleContributionPlanExcludedProjectProvider::class,
                4,
                0,
                'project-contribution',
                ['web'],
            ),
            self::entry(
                'platform.installed',
                ConsoleContributionPlanInstalledProjectProvider::class,
                5,
                0,
                'project-contribution',
                [],
            ),
            self::entry(
                'platform.local',
                ConsoleContributionPlanLocalEnabledProvider::class,
                6,
                0,
                'contribution',
                ['console'],
            ),
            self::entry(
                'platform.shared',
                ConsoleContributionPlanSharedZProvider::class,
                7,
                0,
                'contribution',
                ['api', 'web'],
            ),
            self::entry(
                'platform.shared',
                ConsoleContributionPlanSharedProjectProvider::class,
                7,
                1,
                'project-contribution',
                ['api', 'web'],
            ),
            self::entry(
                'platform.shared',
                ConsoleContributionPlanSharedAProvider::class,
                7,
                2,
                'contribution',
                ['api', 'web'],
            ),
            self::entry(null, ConsoleContributionPlanApplicationZProvider::class, 8, 0, 'application', ['console']),
            self::entry(null, ConsoleContributionPlanApplicationAProvider::class, 8, 1, 'application', ['console']),
        ];
        $before = $modulePlan->toArray();
        $plan = new ContainerProviderPlanResolver()->resolve($resolution, $this->root);

        self::assertSame($expected, $plan->entries());
        self::assertSame($before, $modulePlan->toArray());
        $this->assertConfigSources(
            $bootstrap,
            $resolution,
            ['cli', 'kernel', 'local'],
            ['core.kernel', 'platform.cli', 'platform.local'],
        );
        $this->assertNoProviderExecution();
    }

    public function testInstalledProjectDeclarationsRemainAdmittedWithoutSuccessfulForeignPlans(): void
    {
        [$bootstrap, $resolution] = $this->resolution(
            targets: ['web'],
            webInclude: ['platform.missing'],
        );
        self::assertSame(['console', 'web'], $resolution->projectTargets());
        self::assertSame(['console'], \array_keys($resolution->projectModulePlans()));

        $expected = [
            self::entry('core.kernel', ConsoleContributionPlanKernelZProvider::class, 1, 0, 'native', ['console']),
            self::entry('core.kernel', ConsoleContributionPlanKernelAProvider::class, 1, 1, 'native', ['console']),
            self::entry('platform.cli', ConsoleContributionPlanCliProvider::class, 2, 0, 'native', ['console']),
            self::entry(
                'platform.excluded',
                ConsoleContributionPlanExcludedProjectProvider::class,
                3,
                0,
                'project-contribution',
                [],
            ),
            self::entry(
                'platform.installed',
                ConsoleContributionPlanInstalledProjectProvider::class,
                4,
                0,
                'project-contribution',
                [],
            ),
            self::entry(
                'platform.shared',
                ConsoleContributionPlanSharedProjectProvider::class,
                5,
                0,
                'project-contribution',
                [],
            ),
            self::entry(null, ConsoleContributionPlanApplicationZProvider::class, 6, 0, 'application', ['console']),
            self::entry(null, ConsoleContributionPlanApplicationAProvider::class, 6, 1, 'application', ['console']),
        ];
        $before = $resolution->plan()->toArray();
        $plan = new ContainerProviderPlanResolver()->resolve($resolution, $this->root);

        self::assertSame($expected, $plan->entries());
        self::assertSame($before, $resolution->plan()->toArray());
        self::assertSame([
            'core.foundation',
            'core.kernel',
            'platform.cli',
        ], ModeInfrastructureTestSupport::values($resolution->plan()->enabled()));
        $this->assertConfigSources($bootstrap, $resolution, ['cli', 'kernel'], ['core.kernel', 'platform.cli']);
        $this->assertNoProviderExecution();
    }

    public function testConsoleExclusionBlocksEnabledContributionButNotInstalledProjectDeclaration(): void
    {
        [, $admitted] = $this->resolution(exclude: []);
        $providerResolver = new ContainerProviderPlanResolver();
        $expected = [
            self::entry(
                'platform.excluded',
                ConsoleContributionPlanExcludedEnabledProvider::class,
                3,
                0,
                'contribution',
                ['web'],
            ),
            self::entry(
                'platform.excluded',
                ConsoleContributionPlanExcludedProjectProvider::class,
                3,
                1,
                'project-contribution',
                ['web'],
            ),
        ];

        self::assertFalse($admitted->plan()->hasEnabledModule('platform.excluded'));
        self::assertFalse($admitted->plan()->hasExcludedModule('platform.excluded'));
        self::assertSame($expected, \array_slice($providerResolver->resolve($admitted, $this->root)->entries(), 3, 2));

        [, $excluded] = $this->resolution();
        self::assertTrue($excluded->plan()->hasExcludedModule('platform.excluded'));
        self::assertTrue($excluded->projectModulePlans()['web']->hasEnabledModule('platform.excluded'));
        self::assertSame(self::expectedEntries(), $providerResolver->resolve($excluded, $this->root)->entries());
        $this->assertNoProviderExecution();
    }

    public function testConsoleProviderPlanningRejectsOrdinaryTargetLocalResolution(): void
    {
        $manifest = self::manifest();
        $bootstrap = ModeInfrastructureTestSupport::bootstrap(
            $this->root,
            'contribution-test',
            appTarget: AppTarget::Console,
        );
        $resolution = ModeInfrastructureTestSupport::orchestrator(\dirname(__DIR__, 2), $manifest)->resolve($bootstrap);

        self::assertSame([], $resolution->projectTargets());
        self::assertSame([], $resolution->projectModulePlans());

        try {
            new ContainerProviderPlanResolver()->resolve($resolution, $this->root);
            self::fail('Console planning requires the actual project projection.');
        } catch (ContainerDefinitionInvalidException $exception) {
            self::assertSame(ContainerDefinitionInvalidException::REASON_PROVIDER_INVALID, $exception->reason());
        }

        $this->assertNoProviderExecution();
    }

    public function testNonConsolePlanningAcceptsExplicitlyEmptyProjectionAndOnlyNativeProviders(): void
    {
        $bootstrap = ModeInfrastructureTestSupport::bootstrap(
            $this->root,
            'contribution-test',
            appTarget: AppTarget::Web,
        );
        $resolution = ModeInfrastructureTestSupport::orchestrator(
            \dirname(__DIR__, 2),
            self::manifest(),
        )->resolve($bootstrap);

        self::assertSame([], $resolution->projectTargets());
        self::assertSame([], $resolution->projectModulePlans());
        self::assertSame([
            'core.foundation',
            'core.kernel',
            'platform.excluded',
            'platform.shared',
            'platform.web-root',
        ], ModeInfrastructureTestSupport::values($resolution->plan()->topologicalOrder()));

        $plan = new ContainerProviderPlanResolver()->resolve($resolution, $this->root);

        self::assertSame([
            self::entry('core.kernel', ConsoleContributionPlanKernelZProvider::class, 1, 0, 'native', ['web']),
            self::entry('core.kernel', ConsoleContributionPlanKernelAProvider::class, 1, 1, 'native', ['web']),
            self::entry('platform.shared', ConsoleContributionPlanSharedNativeProvider::class, 3, 0, 'native', ['web']),
            self::entry(null, ConsoleContributionPlanWebApplicationProvider::class, 5, 0, 'application', ['web']),
        ], $plan->entries());
        $this->assertNoProviderExecution();
    }

    #[DataProvider('invalidEntries')]
    public function testProviderPlanRejectsInvalidEntryShapesAndOrdering(array $entries, string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        new ContainerProviderPlan($entries);
    }

    public static function invalidEntries(): iterable
    {
        $native = self::entry(
            'core.kernel',
            ConsoleContributionPlanKernelZProvider::class,
            1,
            0,
            'native',
            ['console'],
        );
        $contribution = self::entry(
            'platform.shared',
            ConsoleContributionPlanSharedZProvider::class,
            3,
            0,
            'contribution',
            ['web'],
        );
        $project = self::entry(
            'platform.shared',
            ConsoleContributionPlanSharedProjectProvider::class,
            3,
            1,
            'project-contribution',
            ['web'],
        );
        $application = self::entry(
            null,
            ConsoleContributionPlanApplicationZProvider::class,
            4,
            0,
            'application',
            ['console'],
        );

        yield 'not a list' => [['entry' => $native], 'container-provider-plan-entries-invalid'];
        $missing = $native;
        unset($missing['enabledTargets']);
        yield 'missing sixth key' => [[$missing], 'container-provider-plan-entry-invalid'];
        yield 'extra key' => [[['unexpected' => true, ...$native]], 'container-provider-plan-entry-invalid'];
        yield 'reordered keys' => [[\array_reverse($native, true)], 'container-provider-plan-entry-invalid'];
        yield 'invalid kind' => [
            [\array_replace($native, ['kind' => 'installed-project'])],
            'container-provider-plan-kind-invalid',
        ];
        yield 'native without module' => [
            [\array_replace($native, ['moduleId' => null])],
            'container-provider-plan-module-id-invalid',
        ];
        yield 'application with module' => [
            [\array_replace($application, ['moduleId' => 'platform.shared'])],
            'container-provider-plan-module-id-invalid',
        ];
        yield 'empty enabled contribution' => [
            [\array_replace($contribution, ['enabledTargets' => []])],
            'container-provider-plan-enabled-targets-invalid',
        ];
        yield 'empty native targets' => [
            [\array_replace($native, ['enabledTargets' => []])],
            'container-provider-plan-enabled-targets-invalid',
        ];
        yield 'unknown project target' => [
            [
                \array_replace(
                    $project,
                    ['providerOrder' => 0, 'enabledTargets' => ['unknown']],
                ),
            ],
            'container-provider-plan-enabled-targets-invalid',
        ];
        yield 'native after contribution' => [
            [
                $contribution,
                \array_replace($native, ['moduleOrder' => 4]),
            ],
            'container-provider-plan-order-invalid',
        ];
        yield 'contribution after application' => [
            [
                $application,
                \array_replace($contribution, ['moduleOrder' => 5]),
            ],
            'container-provider-plan-order-invalid',
        ];
        yield 'native and contribution in same group' => [
            [
                $native,
                \array_replace($contribution, ['moduleOrder' => 1, 'providerOrder' => 1]),
            ],
            'container-provider-plan-order-invalid',
        ];
        yield 'provider order gap across mixed contribution kinds' => [
            [
                $contribution,
                \array_replace($project, ['providerOrder' => 2]),
            ],
            'container-provider-plan-order-invalid',
        ];
        yield 'different owners in same group' => [
            [
                $contribution,
                \array_replace($project, ['moduleId' => 'platform.other']),
            ],
            'container-provider-plan-order-invalid',
        ];
        yield 'fabricated targets in same owner group' => [
            [
                $contribution,
                \array_replace($project, ['enabledTargets' => ['console', 'web']]),
            ],
            'container-provider-plan-order-invalid',
        ];
        yield 'noncanonical owner group ordering' => [
            [
                $contribution,
                self::entry(
                    'platform.excluded',
                    ConsoleContributionPlanExcludedProjectProvider::class,
                    4,
                    0,
                    'project-contribution',
                    [],
                ),
            ],
            'container-provider-plan-order-invalid',
        ];
        yield 'contribution group order gap' => [
            [
                $contribution,
                self::entry(
                    'platform.zeta',
                    ConsoleContributionPlanInstalledProjectProvider::class,
                    5,
                    0,
                    'project-contribution',
                    [],
                ),
            ],
            'container-provider-plan-order-invalid',
        ];
        yield 'negative module order' => [
            [\array_replace($native, ['moduleOrder' => -1])],
            'container-provider-plan-module-order-invalid',
        ];
        yield 'negative provider order' => [
            [\array_replace($native, ['providerOrder' => -1])],
            'container-provider-plan-provider-order-invalid',
        ];
        yield 'nonzero first provider order' => [[$project], 'container-provider-plan-order-invalid'];
        yield 'inconsistent native and contribution owner targets' => [
            [
                $native,
                self::entry(
                    'core.kernel',
                    ConsoleContributionPlanSharedZProvider::class,
                    3,
                    0,
                    'contribution',
                    ['web'],
                ),
            ],
            'container-provider-plan-enabled-targets-invalid',
        ];
    }

    /**
     * @param list<string> $targets
     * @param list<string> $include
     * @param list<string> $exclude
     * @param list<string> $webInclude
     * @return array{BootstrapConfig, ModuleResolution}
     */
    private function resolution(
        array $targets = ['web', 'api'],
        array $include = [],
        array $exclude = ['platform.excluded'],
        array $webInclude = [],
        bool $reverseManifest = false,
    ): array {
        ModeInfrastructureTestSupport::write(
            $this->root . '/config/app.php',
            '<?php return ' . \var_export([
                'appEnv' => 'local',
                'preset' => 'contribution-test',
                'activeTargets' => $targets,
                'moduleOverrides' => [
                    'console' => ['include' => $include, 'exclude' => $exclude],
                    'web' => ['include' => $webInclude],
                ],
            ], true) . ';',
        );

        $config = require \dirname(__DIR__, 2) . '/config/kernel.php';
        $bootstrapResolver = ModeInfrastructureTestSupport::bootstrapConfigResolver();
        $input = new BootstrapInput($this->root, AppTarget::Console);
        $snapshot = $bootstrapResolver->sourceResolver()->resolve($input, $config);
        $bootstrap = $bootstrapResolver->resolve($input, $config, $snapshot);
        $manifest = self::manifest();

        if ($reverseManifest) {
            $manifest = new ModuleManifest(\array_reverse($manifest->modules()));
        }

        $resolution = ModeInfrastructureTestSupport::orchestrator(\dirname(__DIR__, 2), $manifest)
            ->resolveForContainerComposition($bootstrap, $snapshot, $bootstrapResolver, $config);

        return [$bootstrap, $resolution];
    }

    private static function manifest(): ModuleManifest
    {
        return new ModuleManifest([
            self::descriptor('platform.shared', ['core.kernel'], [ConsoleContributionPlanSharedNativeProvider::class], [
                ['providerClass' => ConsoleContributionPlanSharedZProvider::class, 'availability' => 'enabled'],
                [
                    'providerClass' => ConsoleContributionPlanSharedProjectProvider::class,
                    'availability' => 'installed-project',
                ],
                ['providerClass' => ConsoleContributionPlanSharedAProvider::class, 'availability' => 'enabled'],
            ], 'shared'),
            self::descriptor('platform.web-root', ['platform.shared']),
            self::descriptor('platform.inactive', ['core.kernel'], [], [
                ['providerClass' => ConsoleContributionPlanInactiveProvider::class, 'availability' => 'enabled'],
            ], 'inactive'),
            self::descriptor('platform.excluded', ['core.kernel'], [], [
                ['providerClass' => ConsoleContributionPlanExcludedEnabledProvider::class, 'availability' => 'enabled'],
                [
                    'providerClass' => ConsoleContributionPlanExcludedProjectProvider::class,
                    'availability' => 'installed-project',
                ],
            ], 'excluded'),
            self::descriptor('platform.installed', ['core.kernel'], [], [
                [
                    'providerClass' => ConsoleContributionPlanInstalledEnabledProvider::class,
                    'availability' => 'enabled',
                ],
                [
                    'providerClass' => ConsoleContributionPlanInstalledProjectProvider::class,
                    'availability' => 'installed-project',
                ],
            ], 'installed'),
            self::descriptor('platform.local', ['core.kernel'], [ConsoleContributionPlanLocalNativeProvider::class], [
                ['providerClass' => ConsoleContributionPlanLocalEnabledProvider::class, 'availability' => 'enabled'],
            ], 'local'),
            self::descriptor('platform.cli', ['core.kernel'], [ConsoleContributionPlanCliProvider::class], [], 'cli'),
            self::descriptor('core.kernel', ['core.foundation'], [
                ConsoleContributionPlanKernelZProvider::class,
                ConsoleContributionPlanKernelAProvider::class,
            ], [], 'kernel'),
            self::descriptor('platform.api-root', ['platform.shared']),
            self::descriptor('core.foundation'),
        ]);
    }

    /**
     * @param list<string> $requires
     * @param list<class-string<ContainerDefinitionProviderInterface>> $providers
     * @param list<array{providerClass: class-string<ContainerDefinitionProviderInterface>, availability: string}> $consoleProviders
     */
    private static function descriptor(
        string $id,
        array $requires = [],
        array $providers = [],
        array $consoleProviders = [],
        ?string $configRoot = null,
    ): ModuleDescriptor {
        $metadata = [
            'requires' => $requires,
            'conflicts' => [],
            'providers' => $providers,
            'consoleProviders' => $consoleProviders,
        ];

        if ($configRoot !== null) {
            $metadata['defaultsConfigPath'] = 'config/' . $configRoot . '.php';
        }

        return new ModuleDescriptor(
            id: ModuleId::fromString($id),
            composerName: 'coretsia/' . \str_replace('.', '-', $id),
            packageKind: 'runtime',
            moduleClass: null,
            capabilities: [],
            metadata: $metadata,
        );
    }

    /** @return list<array<string, mixed>> */
    private static function expectedEntries(): array
    {
        return [
            self::entry(
                'core.kernel',
                ConsoleContributionPlanKernelZProvider::class,
                1,
                0,
                'native',
                ['api', 'console', 'web'],
            ),
            self::entry(
                'core.kernel',
                ConsoleContributionPlanKernelAProvider::class,
                1,
                1,
                'native',
                ['api', 'console', 'web'],
            ),
            self::entry('platform.cli', ConsoleContributionPlanCliProvider::class, 2, 0, 'native', ['console']),
            self::entry(
                'platform.excluded',
                ConsoleContributionPlanExcludedProjectProvider::class,
                3,
                0,
                'project-contribution',
                ['web'],
            ),
            self::entry(
                'platform.installed',
                ConsoleContributionPlanInstalledProjectProvider::class,
                4,
                0,
                'project-contribution',
                [],
            ),
            self::entry(
                'platform.shared',
                ConsoleContributionPlanSharedZProvider::class,
                5,
                0,
                'contribution',
                ['api', 'web'],
            ),
            self::entry(
                'platform.shared',
                ConsoleContributionPlanSharedProjectProvider::class,
                5,
                1,
                'project-contribution',
                ['api', 'web'],
            ),
            self::entry(
                'platform.shared',
                ConsoleContributionPlanSharedAProvider::class,
                5,
                2,
                'contribution',
                ['api', 'web'],
            ),
            self::entry(null, ConsoleContributionPlanApplicationZProvider::class, 6, 0, 'application', ['console']),
            self::entry(null, ConsoleContributionPlanApplicationAProvider::class, 6, 1, 'application', ['console']),
        ];
    }

    /**
     * @param list<string> $enabledTargets
     * @return array{
     *     moduleId: string|null,
     *     providerClass: string,
     *     moduleOrder: int,
     *     providerOrder: int,
     *     kind: string,
     *     enabledTargets: list<string>
     * }
     */
    private static function entry(
        ?string $moduleId,
        string $providerClass,
        int $moduleOrder,
        int $providerOrder,
        string $kind,
        array $enabledTargets,
    ): array {
        return [
            'moduleId' => $moduleId,
            'providerClass' => $providerClass,
            'moduleOrder' => $moduleOrder,
            'providerOrder' => $providerOrder,
            'kind' => $kind,
            'enabledTargets' => $enabledTargets,
        ];
    }

    /**
     * @param list<string> $roots
     * @param list<string> $moduleIds
     */
    private function assertConfigSources(
        BootstrapConfig $bootstrap,
        ModuleResolution $resolution,
        array $roots,
        array $moduleIds,
    ): void {
        $installRoots = [];

        foreach ($resolution->manifest()->modules() as $descriptor) {
            $path = $descriptor->metadata()['defaultsConfigPath'] ?? null;

            if (\is_string($path)) {
                $packageRoot = $this->root . '/packages/' . $descriptor->moduleId();
                $installRoots[$descriptor->composerName()] = $packageRoot;
                ModeInfrastructureTestSupport::write($packageRoot . '/' . $path, '<?php return [];');
                ModeInfrastructureTestSupport::write($packageRoot . '/config/rules.php', '<?php return [];');
            }
        }

        $sources = new ConfigSourceLocationBuilder(
            new ComposerPackageInstallPathResolver($installRoots),
            ModeInfrastructureTestSupport::factory(\dirname(__DIR__, 2)),
            new PresetNamespaceResolver(),
        )->build($bootstrap, $resolution);

        self::assertSame($roots, $sources->splitRoots());
        self::assertSame($moduleIds, \array_column($sources->packageDefaultSources(), 'moduleId'));
        self::assertSame($moduleIds, \array_column($sources->packageRuleSources(), 'moduleId'));
    }

    private function assertNoProviderExecution(): void
    {
        self::assertSame(0, ConsoleContributionPlanProbeProvider::$constructions);
        self::assertSame(0, ConsoleContributionPlanProbeProvider::$definitions);
        self::assertDirectoryDoesNotExist($this->root . '/var/cache');
    }
}

/** @internal */
abstract class ConsoleContributionPlanProbeProvider implements ContainerDefinitionProviderInterface
{
    public static int $constructions = 0;
    public static int $definitions = 0;

    final public function __construct()
    {
        ++self::$constructions;
    }

    final public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        ++self::$definitions;
    }
}

final class ConsoleContributionPlanKernelZProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanKernelAProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanCliProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanExcludedEnabledProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanExcludedProjectProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanInstalledEnabledProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanInstalledProjectProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanInactiveProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanLocalNativeProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanLocalEnabledProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanSharedNativeProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanSharedZProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanSharedProjectProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanSharedAProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanApplicationZProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanApplicationAProvider extends ConsoleContributionPlanProbeProvider
{
}

final class ConsoleContributionPlanWebApplicationProvider extends ConsoleContributionPlanProbeProvider
{
}
