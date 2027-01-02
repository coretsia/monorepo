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

use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Module\ComposerInstalledMetadataProvider;
use Coretsia\Kernel\Module\ComposerManifestReader;
use Coretsia\Kernel\Module\Exception\InvalidModuleSelectionException;
use Coretsia\Kernel\Module\Exception\ModePresetInvalidException;
use Coretsia\Kernel\Module\ModuleResolutionOrchestrator;
use Coretsia\Kernel\Module\ResolvedModuleOverrides;
use Coretsia\Kernel\Tests\Support\ModeInfrastructureTestSupport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TargetAwareCanonicalPresetSelectionTest extends TestCase
{
    private string $applicationRoot;
    private ModuleManifest $manifest;
    private ModuleResolutionOrchestrator $orchestrator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->applicationRoot = ModeInfrastructureTestSupport::root();
        try {
            $this->manifest = new ComposerManifestReader(
                new ComposerInstalledMetadataProvider(),
            )->read();
            $this->orchestrator = ModeInfrastructureTestSupport::orchestrator(
                \dirname(__DIR__, 2),
                $this->manifest,
            );
        } catch (\Throwable $exception) {
            ModeInfrastructureTestSupport::remove($this->applicationRoot);

            throw $exception;
        }
    }

    protected function tearDown(): void
    {
        ModeInfrastructureTestSupport::remove($this->applicationRoot);

        parent::tearDown();
    }

    /**
     * @param list<string> $expectedRoots
     * @param list<string> $expectedEnabled
     */
    #[DataProvider('canonicalPresetCases')]
    public function testCanonicalPresetSelectsAndResolvesOnlyItsTargetLocalModules(
        string $preset,
        AppTarget $target,
        array $expectedRoots,
        array $expectedEnabled,
    ): void {
        $bootstrap = ModeInfrastructureTestSupport::bootstrap(
            $this->applicationRoot,
            $preset,
            appTarget: $target,
        );

        $selection = $this->orchestrator->resolveSelection($bootstrap);
        self::assertSame($expectedRoots, ModeInfrastructureTestSupport::values($selection->roots()));
        self::assertSame([], $selection->excluded());

        $resolution = $this->orchestrator->resolve($bootstrap);
        $plan = $resolution->plan();

        self::assertSame($this->manifest, $resolution->manifest());
        self::assertSame($target->value, $plan->app());
        self::assertSame($expectedEnabled, ModeInfrastructureTestSupport::values($plan->enabled()));
        self::assertSame($expectedEnabled, \array_keys($plan->modules()));
        self::assertSame([], $plan->excluded());
        self::assertSame([], $resolution->projectTargets());
        self::assertSame([], $resolution->projectModulePlans());

        $order = ModeInfrastructureTestSupport::values($plan->topologicalOrder());
        $orderedSet = $order;
        \sort($orderedSet, \SORT_STRING);
        self::assertSame($expectedEnabled, $orderedSet);

        $positions = \array_flip($order);
        foreach ($plan->modules() as $moduleId => $entry) {
            foreach ($entry->requires() as $dependency) {
                self::assertLessThan($positions[$moduleId], $positions[$dependency->value()]);
            }
        }
    }

    /**
     * @return iterable<string, array{string, AppTarget, list<string>, list<string>}>
     */
    public static function canonicalPresetCases(): iterable
    {
        // Independent expectations: never load the preset or module metadata here.
        foreach (['micro', 'express', 'hybrid', 'enterprise'] as $preset) {
            foreach ([AppTarget::Api, AppTarget::Console, AppTarget::Web, AppTarget::Worker] as $target) {
                $roots = [
                    'core.foundation',
                    'core.kernel',
                    'platform.logging',
                ];
                $enabled = match ($target) {
                    AppTarget::Api, AppTarget::Web => [
                        'core.foundation',
                        'core.kernel',
                        'platform.errors',
                        'platform.http',
                        'platform.http-app',
                        'platform.logging',
                        'platform.problem-details',
                        'platform.redaction',
                        'platform.routing',
                    ],
                    AppTarget::Console => [
                        'core.foundation',
                        'core.kernel',
                        'platform.cli',
                        'platform.errors',
                        'platform.logging',
                        'platform.redaction',
                    ],
                    AppTarget::Worker => [
                        'core.foundation',
                        'core.kernel',
                        'platform.logging',
                        'platform.redaction',
                    ],
                };

                if ($target === AppTarget::Api || $target === AppTarget::Web) {
                    $roots = [
                        ...$roots,
                        'platform.http',
                        'platform.http-app',
                        'platform.problem-details',
                        'platform.routing',
                    ];
                }

                if ($target === AppTarget::Console) {
                    $roots[] = 'platform.cli';
                }

                if ($target === AppTarget::Worker && \in_array($preset, ['hybrid', 'enterprise'], true)) {
                    $roots[] = 'platform.worker';
                    $enabled[] = 'platform.worker';
                }

                if ($preset === 'enterprise') {
                    $roots = [...$roots, 'platform.metrics', 'platform.tracing'];
                    $enabled = [...$enabled, 'platform.metrics', 'platform.tracing'];
                }

                \sort($roots, \SORT_STRING);
                \sort($enabled, \SORT_STRING);

                yield $preset . ':' . $target->value => [$preset, $target, $roots, $enabled];
            }
        }
    }

    public function testConsoleRoleRequiredCliCannotBeExcludedForAnyCanonicalPreset(): void
    {
        foreach (['micro', 'express', 'hybrid', 'enterprise'] as $preset) {
            $bootstrap = ModeInfrastructureTestSupport::bootstrap(
                $this->applicationRoot,
                $preset,
                new ResolvedModuleOverrides([], ModeInfrastructureTestSupport::ids(['platform.cli'])),
                AppTarget::Console,
            );

            try {
                $this->orchestrator->resolve($bootstrap);
                self::fail('Console role-required CLI exclusion must fail.');
            } catch (InvalidModuleSelectionException $exception) {
                self::assertSame(InvalidModuleSelectionException::REASON_REQUIRED_EXCLUDED, $exception->reason());
                self::assertSame(['moduleId' => 'platform.cli'], $exception->context());
            }
        }
    }

    public function testExplicitCliInclusionFailsForEveryNonConsoleRole(): void
    {
        foreach ([AppTarget::Api, AppTarget::Web, AppTarget::Worker] as $target) {
            $bootstrap = ModeInfrastructureTestSupport::bootstrap(
                $this->applicationRoot,
                'micro',
                new ResolvedModuleOverrides(ModeInfrastructureTestSupport::ids(['platform.cli']), []),
                $target,
            );

            try {
                $this->orchestrator->resolveSelection($bootstrap);
                self::fail('CLI must not be selected as a non-Console root.');
            } catch (InvalidModuleSelectionException $exception) {
                self::assertSame(InvalidModuleSelectionException::REASON_ROOTS_INVALID, $exception->reason());
                self::assertSame(['moduleId' => 'platform.cli'], $exception->context());
            }
        }
    }

    public function testTransitiveCliDependencyFailsForEveryNonConsoleRole(): void
    {
        // A deliberately synthetic dependency is appended to the real discovered manifest.
        $manifest = new ModuleManifest([
            ...$this->manifest->modules(),
            ModeInfrastructureTestSupport::descriptor('platform.cli-dependent', ['platform.cli']),
        ]);
        $overrides = new ResolvedModuleOverrides(
            ModeInfrastructureTestSupport::ids(['platform.cli-dependent']),
            [],
        );

        $console = ModeInfrastructureTestSupport::bootstrap(
            $this->applicationRoot,
            'micro',
            $overrides,
            AppTarget::Console,
        );
        $consolePlan = $this->orchestrator->resolve($console, $manifest)->plan();
        self::assertTrue($consolePlan->hasEnabledModule('platform.cli-dependent'));
        self::assertTrue($consolePlan->hasEnabledModule('platform.cli'));

        foreach ([AppTarget::Api, AppTarget::Web, AppTarget::Worker] as $target) {
            $bootstrap = ModeInfrastructureTestSupport::bootstrap(
                $this->applicationRoot,
                'micro',
                $overrides,
                $target,
            );

            $roots = ModeInfrastructureTestSupport::values(
                $this->orchestrator->resolveSelection($bootstrap)->roots(),
            );
            self::assertContains('platform.cli-dependent', $roots);
            self::assertNotContains('platform.cli', $roots);

            try {
                $this->orchestrator->resolve($bootstrap, $manifest);
                self::fail('A transitive CLI dependency must not bypass non-Console role validation.');
            } catch (InvalidModuleSelectionException $exception) {
                self::assertSame(InvalidModuleSelectionException::REASON_ROOTS_INVALID, $exception->reason());
                self::assertSame(['moduleId' => 'platform.cli'], $exception->context());
            }
        }
    }

    public function testOrdinaryHttpAndWorkerModulesRemainExplicitlySelectableOutsideTheirDefaultRoles(): void
    {
        foreach (['micro', 'express'] as $preset) {
            $this->assertExplicitInclusion(
                $preset,
                AppTarget::Worker,
                'platform.worker',
                [
                    'core.foundation',
                    'core.kernel',
                    'platform.logging',
                    'platform.redaction',
                    'platform.worker',
                ],
            );
        }

        $this->assertExplicitInclusion(
            'micro',
            AppTarget::Worker,
            'platform.http',
            [
                'core.foundation',
                'core.kernel',
                'platform.http',
                'platform.logging',
                'platform.redaction',
            ],
        );

        foreach ([AppTarget::Api, AppTarget::Web] as $target) {
            $this->assertExplicitInclusion(
                'micro',
                $target,
                'platform.worker',
                [
                    'core.foundation',
                    'core.kernel',
                    'platform.errors',
                    'platform.http',
                    'platform.http-app',
                    'platform.logging',
                    'platform.problem-details',
                    'platform.redaction',
                    'platform.routing',
                    'platform.worker',
                ],
            );
        }
    }

    public function testCustomPresetUsesExactTargetLocalRootsWithoutRoleRestrictionsOnOrdinaryModules(): void
    {
        ModeInfrastructureTestSupport::writePreset(
            $this->applicationRoot . '/config/modes/custom-targets.php',
            'custom-targets',
            ['core.foundation', 'core.kernel'],
            ['platform.logging'],
            [
                'api' => ['platform.worker'],
                'console' => [],
                'web' => ['platform.worker'],
                'worker' => ['platform.http'],
            ],
        );

        foreach ([AppTarget::Api, AppTarget::Console, AppTarget::Web, AppTarget::Worker] as $target) {
            $bootstrap = ModeInfrastructureTestSupport::bootstrap(
                $this->applicationRoot,
                'custom-targets',
                appTarget: $target,
            );

            $targetRoot = match ($target) {
                AppTarget::Api, AppTarget::Web => 'platform.worker',
                AppTarget::Console => 'platform.cli',
                AppTarget::Worker => 'platform.http',
            };
            $expectedRoots = ['core.foundation', 'core.kernel', 'platform.logging', $targetRoot];
            \sort($expectedRoots, \SORT_STRING);

            $expectedEnabled = [...$expectedRoots, 'platform.redaction'];
            if ($target === AppTarget::Console) {
                $expectedEnabled[] = 'platform.errors';
            }
            \sort($expectedEnabled, \SORT_STRING);

            self::assertSame(
                $expectedRoots,
                ModeInfrastructureTestSupport::values($this->orchestrator->resolveSelection($bootstrap)->roots()),
            );
            self::assertSame(
                $expectedEnabled,
                ModeInfrastructureTestSupport::values($this->orchestrator->resolve($bootstrap)->plan()->enabled()),
            );
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('invalidCustomPresetCases')]
    public function testCustomPresetRejectsInvalidTargetModulesSchema(array $payload, string $reason): void
    {
        ModeInfrastructureTestSupport::write(
            $this->applicationRoot . '/config/modes/custom-targets.php',
            '<?php return ' . \var_export($payload, true) . ';',
        );
        $bootstrap = ModeInfrastructureTestSupport::bootstrap(
            $this->applicationRoot,
            'custom-targets',
            appTarget: AppTarget::Web,
        );

        try {
            $this->orchestrator->resolveSelection($bootstrap);
            self::fail('Invalid custom targetModules schema must be rejected by the preset loader.');
        } catch (ModePresetInvalidException $exception) {
            self::assertSame($reason, $exception->reason());
            self::assertSame(['preset' => 'custom-targets'], $exception->context());
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidCustomPresetCases(): iterable
    {
        $payload = ModeInfrastructureTestSupport::payload(
            'custom-targets',
            ['core.foundation', 'core.kernel'],
            ['platform.logging'],
        );
        $targets = $payload['targetModules'];

        $withoutTargetModules = $payload;
        unset($withoutTargetModules['targetModules']);
        yield 'missing-field' => [$withoutTargetModules, ModePresetInvalidException::REASON_PRESET_INVALID];

        $missingTarget = $targets;
        unset($missingTarget['worker']);

        foreach (
            [
                'missing-target' => [$missingTarget, ModePresetInvalidException::REASON_PRESET_INVALID],
                'unknown-target' => [
                    [...$targets, 'other' => []],
                    ModePresetInvalidException::REASON_PRESET_INVALID,
                ],
                'noncanonical-target' => [
                    [...$missingTarget, 'Worker' => []],
                    ModePresetInvalidException::REASON_PRESET_INVALID,
                ],
                'list-instead-of-map' => [
                    [[], [], [], []],
                    ModePresetInvalidException::REASON_PRESET_INVALID,
                ],
                'scalar-target-modules' => ['web', ModePresetInvalidException::REASON_PRESET_INVALID],
                'scalar-target-list' => [
                    [...$targets, 'worker' => 'platform.worker'],
                    ModePresetInvalidException::REASON_LIST_INVALID,
                ],
                'map-instead-of-list' => [
                    [...$targets, 'worker' => ['module' => 'platform.worker']],
                    ModePresetInvalidException::REASON_LIST_INVALID,
                ],
                'noncanonical-module' => [
                    [...$targets, 'worker' => ['Platform.worker']],
                    ModePresetInvalidException::REASON_MODULE_ID_INVALID,
                ],
                'duplicate-module' => [
                    [...$targets, 'worker' => ['platform.worker', 'platform.worker']],
                    ModePresetInvalidException::REASON_MODULE_IDS_DUPLICATE,
                ],
                'required-overlap' => [
                    [...$targets, 'worker' => ['core.kernel']],
                    ModePresetInvalidException::REASON_SETS_OVERLAP,
                ],
                'shared-overlap' => [
                    [...$targets, 'worker' => ['platform.logging']],
                    ModePresetInvalidException::REASON_SETS_OVERLAP,
                ],
            ] as $name => [$invalidTargets, $reason]
        ) {
            yield $name => [[...$payload, 'targetModules' => $invalidTargets], $reason];
        }
    }

    /**
     * @param list<string> $expectedEnabled
     */
    private function assertExplicitInclusion(
        string $preset,
        AppTarget $target,
        string $moduleId,
        array $expectedEnabled,
    ): void {
        $bootstrap = ModeInfrastructureTestSupport::bootstrap(
            $this->applicationRoot,
            $preset,
            new ResolvedModuleOverrides(ModeInfrastructureTestSupport::ids([$moduleId]), []),
            $target,
        );

        self::assertContains(
            $moduleId,
            ModeInfrastructureTestSupport::values($this->orchestrator->resolveSelection($bootstrap)->roots()),
        );
        self::assertSame(
            $expectedEnabled,
            ModeInfrastructureTestSupport::values($this->orchestrator->resolve($bootstrap)->plan()->enabled()),
        );
    }
}
