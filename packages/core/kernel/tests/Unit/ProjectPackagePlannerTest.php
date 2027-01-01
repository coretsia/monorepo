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

use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\DependencySync\Catalog\ReleaseInstallationCatalogLoader;
use Coretsia\Kernel\DependencySync\Exception\DependencySyncErrorCodes;
use Coretsia\Kernel\DependencySync\Exception\DependencySyncException;
use Coretsia\Kernel\DependencySync\ProjectApplicationSet;
use Coretsia\Kernel\DependencySync\ProjectDependencySync;
use Coretsia\Kernel\DependencySync\ProjectInstallationIntent;
use Coretsia\Kernel\DependencySync\ProjectPackagePlan;
use Coretsia\Kernel\DependencySync\ProjectPackagePlanner;
use Coretsia\Kernel\DependencySync\Verification\DependencySyncVerificationCodec;
use Coretsia\Kernel\Module\ComposerInstalledMetadataProvider;
use Coretsia\Kernel\Module\ComposerManifestReader;
use Coretsia\Kernel\Module\Exception\InvalidModuleSelectionException;
use Coretsia\Kernel\Module\ModuleGraphResolver;
use Coretsia\Kernel\Module\ModuleIdSetNormalizer;
use Coretsia\Kernel\Module\TopologicalSorter;
use Coretsia\Kernel\Tests\Support\ModeInfrastructureTestSupport;
use PHPUnit\Framework\TestCase;

final class ProjectPackagePlannerTest extends TestCase
{
    public function testUnselectedApplicationDirectoryDoesNotJoinInstallationSet(): void
    {
        $root = self::projectRoot();

        try {
            \mkdir($root . '/apps/worker', 0777, true);
            self::writeAppConfig($root, [
                'preset' => 'hybrid',
                'presets' => [
                    'web' => 'micro',
                ],
            ]);

            $plan = self::planner()->plan(
                $root,
                new ProjectInstallationIntent(
                    new ProjectApplicationSet([AppTarget::Web]),
                ),
            );

            self::assertSame(['web'], $plan->applications());
            self::assertSame('micro', $plan->effectivePresetsByTarget()['web']);
            self::assertNotContains(
                'platform.worker',
                $plan->unionModuleIds(),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testPerTargetPresetsPreventAutomaticGlobalPresetUnion(): void
    {
        $root = self::projectRoot();

        try {
            self::writeAppConfig($root, [
                'preset' => 'hybrid',
                'presets' => [
                    'web' => 'micro',
                    'worker' => 'express',
                ],
            ]);

            $plan = self::planner()->plan(
                $root,
                new ProjectInstallationIntent(
                    new ProjectApplicationSet([
                        AppTarget::Web,
                        AppTarget::Worker,
                    ]),
                ),
            );

            self::assertSame(
                [
                    'web' => 'micro',
                    'worker' => 'express',
                ],
                $plan->effectivePresetsByTarget(),
            );
            self::assertPlanClosures(
                $plan,
                [
                    'web' => self::expectedCanonicalClosure('micro', AppTarget::Web),
                    'worker' => self::expectedCanonicalClosure('express', AppTarget::Worker),
                ],
            );

            $publicConstraint = new ReleaseInstallationCatalogLoader()->load()->publicConstraint();

            self::assertSame(
                [
                    'coretsia/core-foundation' => $publicConstraint,
                    'coretsia/core-kernel' => $publicConstraint,
                    'coretsia/platform-errors' => $publicConstraint,
                    'coretsia/platform-http' => $publicConstraint,
                    'coretsia/platform-http-app' => $publicConstraint,
                    'coretsia/platform-logging' => $publicConstraint,
                    'coretsia/platform-problem-details' => $publicConstraint,
                    'coretsia/platform-redaction' => $publicConstraint,
                    'coretsia/platform-routing' => $publicConstraint,
                ],
                $plan->desiredRootRequirements(),
            );
            self::assertArrayNotHasKey(
                'platform.cli',
                $plan->expectedModuleMetadataById(),
            );
            self::assertSame(
                [
                    'composerName' => 'coretsia/platform-errors',
                    'requires' => ['core.foundation', 'platform.redaction'],
                    'conflicts' => [],
                ],
                $plan->expectedModuleMetadataById()['platform.errors'],
            );
            self::assertSame(
                [
                    'composerName' => 'coretsia/platform-logging',
                    'requires' => ['core.foundation', 'core.kernel', 'platform.redaction'],
                    'conflicts' => [],
                ],
                $plan->expectedModuleMetadataById()['platform.logging'],
            );
            self::assertArrayNotHasKey(
                'coretsia/platform-worker',
                $plan->desiredRootRequirements(),
            );
            self::assertNotContains(
                'platform.worker',
                $plan->unionModuleIds(),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testUndeclaredRuntimePresetOverrideDoesNotChangeInstallationPlan(): void
    {
        $root = self::projectRoot();

        try {
            self::writeAppConfig($root, [
                'preset' => 'micro',
            ]);
            self::writeCustomPreset(
                $root,
                'runtime-only',
                ['core.foundation', 'core.kernel', 'platform.worker'],
            );

            $plan = self::planner()->plan(
                $root,
                new ProjectInstallationIntent(
                    new ProjectApplicationSet([AppTarget::Web]),
                ),
            );

            $kernelRoot = \dirname(__DIR__, 2);
            $kernelConfig = require $kernelRoot . '/config/kernel.php';
            $runtimeConfig = ModeInfrastructureTestSupport::bootstrapConfigResolver()->resolve(
                new BootstrapInput(
                    applicationRoot: $root,
                    appTarget: AppTarget::Web,
                    preset: 'runtime-only',
                ),
                $kernelConfig,
            );
            $runtimeSelection = ModeInfrastructureTestSupport::orchestrator(
                $kernelRoot,
                ModeInfrastructureTestSupport::manifest([]),
            )->resolveSelection($runtimeConfig);

            self::assertSame([], $plan->fixedPresetByTarget());
            self::assertSame('micro', $plan->effectivePresetsByTarget()['web']);
            self::assertNotContains(
                'platform.worker',
                $plan->unionModuleIds(),
            );
            self::assertContains(
                'platform.worker',
                ModeInfrastructureTestSupport::values($runtimeSelection->roots()),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testFixedPresetOverridesProjectPresetOnlyForDeclaredTarget(): void
    {
        $root = self::projectRoot();

        try {
            self::writeAppConfig($root, [
                'preset' => 'micro',
                'presets' => [
                    'worker' => 'micro',
                ],
            ]);

            $configBefore = \file_get_contents($root . '/config/app.php');

            self::assertIsString($configBefore);

            $plan = self::planner()->plan(
                $root,
                new ProjectInstallationIntent(
                    new ProjectApplicationSet([
                        AppTarget::Web,
                        AppTarget::Worker,
                    ]),
                    ['worker' => 'enterprise'],
                ),
            );

            self::assertSame(
                [
                    'web' => 'micro',
                    'worker' => 'enterprise',
                ],
                $plan->effectivePresetsByTarget(),
            );
            self::assertSame(
                ['worker' => 'enterprise'],
                $plan->fixedPresetByTarget(),
            );
            self::assertContains(
                'platform.worker',
                $plan->unionModuleIds(),
            );
            self::assertSame(
                $configBefore,
                \file_get_contents($root . '/config/app.php'),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testPerTargetExclusionDoesNotRemovePackageRequiredByAnotherTarget(): void
    {
        $root = self::projectRoot();

        try {
            self::writeCustomPreset(
                $root,
                'web-with-worker',
                ['core.foundation', 'core.kernel'],
                [
                    'api' => [],
                    'console' => [],
                    'web' => [
                        'platform.http',
                        'platform.http-app',
                        'platform.logging',
                        'platform.problem-details',
                        'platform.routing',
                        'platform.worker',
                    ],
                    'worker' => [],
                ],
            );

            self::writeAppConfig($root, [
                'presets' => [
                    'web' => 'web-with-worker',
                    'worker' => 'enterprise',
                ],
                'moduleOverrides' => [
                    'web' => [
                        'include' => [],
                        'exclude' => ['platform.worker'],
                    ],
                ],
            ]);

            $plan = self::planner()->plan(
                $root,
                new ProjectInstallationIntent(
                    new ProjectApplicationSet([
                        AppTarget::Web,
                        AppTarget::Worker,
                    ]),
                ),
            );

            self::assertSame(
                [
                    'web' => 'web-with-worker',
                    'worker' => 'enterprise',
                ],
                $plan->effectivePresetsByTarget(),
            );
            self::assertPlanClosures(
                $plan,
                [
                    'web' => self::expectedCanonicalClosure('micro', AppTarget::Web),
                    'worker' => self::expectedCanonicalClosure('enterprise', AppTarget::Worker),
                ],
                [
                    'web' => ['platform.worker'],
                    'worker' => [],
                ],
            );
        } finally {
            self::remove($root);
        }
    }

    public function testCanonicalPresetsHaveExactResolvedModuleClosures(): void
    {
        $root = self::projectRoot();

        try {
            $kernelRoot = \dirname(__DIR__, 2);
            $kernelConfig = require $kernelRoot . '/config/kernel.php';
            $configResolver = ModeInfrastructureTestSupport::bootstrapConfigResolver();
            $orchestrator = ModeInfrastructureTestSupport::orchestrator(
                $kernelRoot,
                self::runtimeManifest(),
            );
            $snapshot = $configResolver->sourceResolver()->resolveApplicationRoot(
                $root,
                $kernelConfig,
            );
            $planner = self::planner();

            foreach (['micro', 'express', 'hybrid', 'enterprise'] as $preset) {
                foreach (AppTarget::cases() as $target) {
                    $plan = $planner->plan(
                        $root,
                        new ProjectInstallationIntent(
                            new ProjectApplicationSet([$target]),
                            [$target->value => $preset],
                        ),
                        $snapshot,
                    );

                    $expected = self::expectedCanonicalClosure($preset, $target);

                    self::assertSame(
                        [$target->value => $preset],
                        $plan->effectivePresetsByTarget(),
                    );
                    self::assertSame(
                        [$target->value => $preset],
                        $plan->fixedPresetByTarget(),
                    );
                    self::assertPlanClosures(
                        $plan,
                        [$target->value => $expected],
                    );

                    $config = $configResolver->resolve(
                        new BootstrapInput(
                            applicationRoot: $root,
                            appTarget: $target,
                            preset: $preset,
                        ),
                        $kernelConfig,
                        $snapshot,
                    );
                    $runtimePlan = $orchestrator->resolve($config)->plan();

                    self::assertSame(
                        $expected,
                        ModeInfrastructureTestSupport::values($runtimePlan->enabled()),
                    );
                    self::assertSame(
                        $plan->enabledModuleIdsByTarget()[$target->value],
                        ModeInfrastructureTestSupport::values($runtimePlan->enabled()),
                    );
                    self::assertSame(
                        $plan->excludedModuleIdsByTarget()[$target->value],
                        ModeInfrastructureTestSupport::values($runtimePlan->excluded()),
                    );
                }
            }
        } finally {
            self::remove($root);
        }
    }

    public function testConfiguredInstallationPlansUseEffectiveProjectTargets(): void
    {
        $root = self::projectRoot();

        try {
            $memberships = [
                [null, ['console', 'web']],
                [['console'], ['console']],
                [['web'], ['console', 'web']],
                [['api'], ['api', 'console']],
                [['web', 'api'], ['api', 'console', 'web']],
                [['worker'], ['console', 'worker']],
                [['api', 'console', 'web'], ['api', 'console', 'web']],
            ];

            foreach (['micro', 'express', 'hybrid', 'enterprise'] as $preset) {
                foreach ($memberships as [$configuredTargets, $effectiveTargets]) {
                    $config = ['preset' => $preset];

                    if ($configuredTargets !== null) {
                        $config['activeTargets'] = $configuredTargets;
                    }

                    self::writeAppConfig($root, $config);

                    $plan = self::configuredPlan($root);
                    $expected = [];

                    foreach ($effectiveTargets as $target) {
                        $expected[$target] = self::expectedCanonicalClosure(
                            $preset,
                            AppTarget::fromString($target),
                        );
                    }

                    self::assertSame(
                        \array_fill_keys($effectiveTargets, $preset),
                        $plan->effectivePresetsByTarget(),
                    );
                    self::assertSame([], $plan->fixedPresetByTarget());
                    self::assertPlanClosures($plan, $expected);
                    self::assertSame(
                        [
                            'composerName' => 'coretsia/platform-cli',
                            'requires' => ['core.kernel', 'platform.errors', 'platform.redaction'],
                            'conflicts' => [],
                        ],
                        $plan->expectedModuleMetadataById()['platform.cli'],
                    );
                }
            }
        } finally {
            self::remove($root);
        }
    }

    public function testConfiguredMixedPresetsPreserveIndependentTargetClosures(): void
    {
        $root = self::projectRoot();

        try {
            self::writeAppConfig($root, [
                'activeTargets' => ['worker', 'web'],
                'preset' => 'hybrid',
                'presets' => [
                    'console' => 'express',
                    'web' => 'micro',
                    'worker' => 'enterprise',
                ],
            ]);

            $plan = self::configuredPlan($root);

            self::assertSame(
                [
                    'console' => 'express',
                    'web' => 'micro',
                    'worker' => 'enterprise',
                ],
                $plan->effectivePresetsByTarget(),
            );
            self::assertSame([], $plan->fixedPresetByTarget());
            self::assertPlanClosures(
                $plan,
                [
                    'console' => self::expectedCanonicalClosure('express', AppTarget::Console),
                    'web' => self::expectedCanonicalClosure('micro', AppTarget::Web),
                    'worker' => self::expectedCanonicalClosure('enterprise', AppTarget::Worker),
                ],
            );
        } finally {
            self::remove($root);
        }
    }

    public function testMicroAndExpressWorkerCanBeExplicitlyIncluded(): void
    {
        $root = self::projectRoot();

        try {
            foreach (['micro', 'express'] as $preset) {
                self::writeAppConfig($root, [
                    'activeTargets' => ['worker'],
                    'preset' => $preset,
                    'moduleOverrides' => [
                        'worker' => [
                            'include' => ['platform.worker'],
                            'exclude' => [],
                        ],
                    ],
                ]);

                $plan = self::configuredPlan($root);

                self::assertPlanClosures(
                    $plan,
                    [
                        'console' => self::expectedCanonicalClosure($preset, AppTarget::Console),
                        'worker' => [
                            'core.foundation',
                            'core.kernel',
                            'platform.logging',
                            'platform.redaction',
                            'platform.worker',
                        ],
                    ],
                );
            }
        } finally {
            self::remove($root);
        }
    }

    public function testCommandProviderDeclarationsDoNotChangeInstallationPlanningIdentity(): void
    {
        $root = self::projectRoot();

        try {
            self::writeAppConfig($root, [
                'activeTargets' => ['worker', 'web'],
                'preset' => 'hybrid',
            ]);

            $withoutContributions = self::runtimeManifest(false);
            $withContributions = self::runtimeManifest();

            $withoutWorker = $withoutContributions->get('platform.worker');
            $withWorker = $withContributions->get('platform.worker');

            self::assertNotNull($withoutWorker);
            self::assertNotNull($withWorker);
            self::assertArrayNotHasKey('consoleProviders', $withoutWorker->metadata());
            self::assertSame(
                ['enabled', 'installed-project'],
                \array_column($withWorker->metadata()['consoleProviders'], 'availability'),
            );

            $before = self::configuredPlan($root, $withoutContributions);
            $after = self::configuredPlan($root, $withContributions);

            self::assertTrue($before->equals($after));
            self::assertSame(
                $before->desiredRootRequirements(),
                $after->desiredRootRequirements(),
            );
            self::assertSame(
                $before->expectedModuleMetadataById(),
                $after->expectedModuleMetadataById(),
            );
            self::assertSame(
                $before->bootstrapInstallationIdentity(),
                $after->bootstrapInstallationIdentity(),
            );

            $identity = 'sha256:' . \str_repeat('1', 64);

            self::assertSame(
                DependencySyncVerificationCodec::encodeApprovedPlanningPayload(
                    $before,
                    $identity,
                ),
                DependencySyncVerificationCodec::encodeApprovedPlanningPayload(
                    $after,
                    $identity,
                ),
            );

            $kernelRoot = \dirname(__DIR__, 2);
            $beforeOrchestrator = ModeInfrastructureTestSupport::orchestrator(
                $kernelRoot,
                $withoutContributions,
            );
            $afterOrchestrator = ModeInfrastructureTestSupport::orchestrator(
                $kernelRoot,
                $withContributions,
            );

            foreach ([AppTarget::Console, AppTarget::Web, AppTarget::Worker] as $target) {
                $config = ModeInfrastructureTestSupport::bootstrap(
                    $root,
                    'hybrid',
                    appTarget: $target,
                );

                $beforeRuntime = $beforeOrchestrator->resolve($config)->plan();
                $afterRuntime = $afterOrchestrator->resolve($config)->plan();

                self::assertSame($beforeRuntime->toArray(), $afterRuntime->toArray());
                self::assertSame(
                    $after->enabledModuleIdsByTarget()[$target->value],
                    ModeInfrastructureTestSupport::values($afterRuntime->enabled()),
                );
                self::assertSame(
                    $after->excludedModuleIdsByTarget()[$target->value],
                    ModeInfrastructureTestSupport::values($afterRuntime->excluded()),
                );
            }

            self::writeAppConfig($root, [
                'activeTargets' => ['console'],
                'preset' => 'micro',
            ]);

            $beforeConsoleOnly = self::configuredPlan($root, $withoutContributions);
            $afterConsoleOnly = self::configuredPlan($root, $withContributions);

            self::assertPlanClosures(
                $afterConsoleOnly,
                [
                    'console' => self::expectedCanonicalClosure('micro', AppTarget::Console),
                ],
            );

            self::assertTrue($beforeConsoleOnly->equals($afterConsoleOnly));
            self::assertSame(
                DependencySyncVerificationCodec::encodeApprovedPlanningPayload(
                    $beforeConsoleOnly,
                    $identity,
                ),
                DependencySyncVerificationCodec::encodeApprovedPlanningPayload(
                    $afterConsoleOnly,
                    $identity,
                ),
            );

            $consoleConfig = ModeInfrastructureTestSupport::bootstrap(
                $root,
                'micro',
                appTarget: AppTarget::Console,
            );
            $beforeConsoleRuntime = $beforeOrchestrator->resolve($consoleConfig)->plan();
            $afterConsoleRuntime = $afterOrchestrator->resolve($consoleConfig)->plan();

            self::assertSame(
                $beforeConsoleRuntime->toArray(),
                $afterConsoleRuntime->toArray(),
            );
            self::assertSame(
                $afterConsoleOnly->enabledModuleIdsByTarget()['console'],
                ModeInfrastructureTestSupport::values($afterConsoleRuntime->enabled()),
            );
            self::assertSame(
                $afterConsoleOnly->excludedModuleIdsByTarget()['console'],
                ModeInfrastructureTestSupport::values($afterConsoleRuntime->excluded()),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testTargetLocalLoggingExclusionPreservesOtherTargetAndRedaction(): void
    {
        $root = self::projectRoot();

        try {
            self::writeAppConfig($root, [
                'presets' => [
                    'web' => 'micro',
                    'worker' => 'enterprise',
                ],
                'moduleOverrides' => [
                    'web' => [
                        'include' => [],
                        'exclude' => ['platform.logging'],
                    ],
                ],
            ]);

            $plan = self::planner()->plan(
                $root,
                new ProjectInstallationIntent(
                    new ProjectApplicationSet([AppTarget::Web, AppTarget::Worker]),
                ),
            );

            self::assertPlanClosures(
                $plan,
                [
                    'web' => [
                        'core.foundation',
                        'core.kernel',
                        'platform.errors',
                        'platform.http',
                        'platform.http-app',
                        'platform.problem-details',
                        'platform.redaction',
                        'platform.routing',
                    ],
                    'worker' => self::expectedCanonicalClosure('enterprise', AppTarget::Worker),
                ],
                [
                    'web' => ['platform.logging'],
                    'worker' => [],
                ],
            );
            self::assertArrayHasKey(
                'coretsia/platform-logging',
                $plan->desiredRootRequirements(),
            );
            self::assertContains('platform.redaction', $plan->enabledModuleIdsByTarget()['web']);
        } finally {
            self::remove($root);
        }
    }

    public function testTransitiveKernelBootstrapFloorIsAccepted(): void
    {
        $root = self::projectRoot();

        try {
            self::writeCustomPreset(
                $root,
                'worker-only',
                ['platform.worker'],
            );

            $plan = self::planner()->plan(
                $root,
                new ProjectInstallationIntent(
                    new ProjectApplicationSet([AppTarget::Worker]),
                    ['worker' => 'worker-only'],
                ),
            );

            self::assertSame(
                [
                    'core.foundation',
                    'core.kernel',
                    'platform.worker',
                ],
                $plan->unionModuleIds(),
            );
            self::assertNotContains('platform.logging', $plan->unionModuleIds());
        } finally {
            self::remove($root);
        }
    }

    public function testExcludedTransitiveKernelDependencyFailsBeforeComposerEffects(): void
    {
        $root = self::projectRoot();

        try {
            self::writeCustomPreset(
                $root,
                'worker-only',
                ['platform.worker'],
            );
            self::writeAppConfig($root, [
                'moduleOverrides' => [
                    'worker' => [
                        'include' => [],
                        'exclude' => ['core.kernel'],
                    ],
                ],
            ]);

            try {
                self::planner()->plan(
                    $root,
                    new ProjectInstallationIntent(
                        new ProjectApplicationSet([AppTarget::Worker]),
                        ['worker' => 'worker-only'],
                    ),
                );
                self::fail('Expected excluded required dependency failure.');
            } catch (DependencySyncException $exception) {
                self::assertSame(
                    DependencySyncErrorCodes::EXCLUDED_REQUIRED_DEPENDENCY,
                    $exception->errorCode(),
                );
            }
        } finally {
            self::remove($root);
        }
    }

    public function testCustomPresetWithUnknownModuleFailsClosed(): void
    {
        $root = self::projectRoot();

        try {
            self::writeCustomPreset(
                $root,
                'unknown-module',
                ['vendor.unknown'],
            );

            try {
                self::planner()->plan(
                    $root,
                    new ProjectInstallationIntent(
                        new ProjectApplicationSet([AppTarget::Web]),
                        ['web' => 'unknown-module'],
                    ),
                );
                self::fail('Expected unknown catalog module failure.');
            } catch (DependencySyncException $exception) {
                self::assertSame(
                    DependencySyncErrorCodes::CATALOG_MODULE_UNKNOWN,
                    $exception->errorCode(),
                );
            }
        } finally {
            self::remove($root);
        }
    }

    public function testMicroAndExpressCurrentlyProduceTheSameModuleUnion(): void
    {
        $root = self::projectRoot();

        try {
            $planner = self::planner();
            $micro = $planner->plan(
                $root,
                new ProjectInstallationIntent(
                    new ProjectApplicationSet([AppTarget::Web]),
                    ['web' => 'micro'],
                ),
            );
            $express = $planner->plan(
                $root,
                new ProjectInstallationIntent(
                    new ProjectApplicationSet([AppTarget::Web]),
                    ['web' => 'express'],
                ),
            );

            self::assertSame(
                $micro->unionModuleIds(),
                $express->unionModuleIds(),
            );
            self::assertSame(
                $micro->desiredRootRequirements(),
                $express->desiredRootRequirements(),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testNonConsoleCliModuleSelectionIsRejected(): void
    {
        $root = self::projectRoot();

        try {
            foreach ([AppTarget::Api, AppTarget::Web, AppTarget::Worker] as $target) {
                self::writeAppConfig($root, [
                    'moduleOverrides' => [
                        $target->value => [
                            'include' => ['platform.cli'],
                            'exclude' => [],
                        ],
                    ],
                ]);

                try {
                    self::planner()->plan(
                        $root,
                        new ProjectInstallationIntent(
                            new ProjectApplicationSet([$target]),
                        ),
                    );
                    self::fail('Expected non-Console CLI module selection failure.');
                } catch (DependencySyncException $exception) {
                    self::assertSame(
                        DependencySyncErrorCodes::PRESET_POLICY_INVALID,
                        $exception->errorCode(),
                    );
                    self::assertSame(
                        InvalidModuleSelectionException::REASON_ROOTS_INVALID,
                        $exception->context()['sourceReason'] ?? null,
                    );
                }
            }
        } finally {
            self::remove($root);
        }
    }

    public function testRequiredConsoleCliModuleCannotBeExcluded(): void
    {
        $root = self::projectRoot();

        try {
            self::writeAppConfig($root, [
                'activeTargets' => ['web'],
                'moduleOverrides' => [
                    'console' => [
                        'include' => [],
                        'exclude' => ['platform.cli'],
                    ],
                ],
            ]);

            try {
                self::configuredPlan($root);
                self::fail('Expected required Console CLI exclusion failure.');
            } catch (DependencySyncException $exception) {
                self::assertSame(
                    DependencySyncErrorCodes::PRESET_POLICY_INVALID,
                    $exception->errorCode(),
                );
                self::assertSame(
                    InvalidModuleSelectionException::REASON_REQUIRED_EXCLUDED,
                    $exception->context()['sourceReason'] ?? null,
                );
            }
        } finally {
            self::remove($root);
        }
    }

    public function testNonConsoleTransitiveCliClosureIsRejectedBySharedTargetRolePolicy(): void
    {
        $root = self::projectRoot();

        try {
            self::writeCustomPreset(
                $root,
                'worker-only',
                ['platform.worker'],
            );

            $manifest = ModeInfrastructureTestSupport::manifest([
                ModeInfrastructureTestSupport::descriptor('core.foundation'),
                ModeInfrastructureTestSupport::descriptor('core.kernel', ['core.foundation']),
                ModeInfrastructureTestSupport::descriptor('platform.cli', ['core.kernel']),
                ModeInfrastructureTestSupport::descriptor(
                    'platform.worker',
                    ['core.kernel', 'platform.cli'],
                ),
            ]);

            $orchestrator = ModeInfrastructureTestSupport::orchestrator(
                \dirname(__DIR__, 2),
                $manifest,
            );

            $config = ModeInfrastructureTestSupport::bootstrap(
                $root,
                'worker-only',
                appTarget: AppTarget::Worker,
            );

            $this->expectException(InvalidModuleSelectionException::class);
            $this->expectExceptionMessage(
                InvalidModuleSelectionException::REASON_ROOTS_INVALID,
            );

            $orchestrator->resolve($config);
        } finally {
            self::remove($root);
        }
    }

    public function testPlannerSourceContainsNoImplicitTargetDiscovery(): void
    {
        $path = new \ReflectionClass(ProjectPackagePlanner::class)->getFileName();

        self::assertIsString($path);

        $source = \file_get_contents($path);

        self::assertIsString($source);

        foreach (
            [
                "glob('apps/",
                'scandir(',
                'AppTarget::cases()',
            ] as $needle
        ) {
            self::assertStringNotContainsString($needle, $source);
        }
        self::assertMatchesRegularExpression(
            '/ModuleSelectionFactory::assertTargetModuleRole\(\s*\$target,\s*\$graph\[\'enabled\'],\s*\);/',
            $source,
        );
    }

    public function testTargetOrderDoesNotChangeCanonicalPlanningPayload(): void
    {
        $root = self::projectRoot();

        try {
            self::writeAppConfig($root, [
                'presets' => [
                    'web' => 'micro',
                    'worker' => 'enterprise',
                ],
            ]);

            $planner = self::planner();

            $left = $planner->plan(
                $root,
                new ProjectInstallationIntent(
                    new ProjectApplicationSet([
                        AppTarget::Worker,
                        AppTarget::Web,
                    ]),
                ),
            );
            $right = $planner->plan(
                $root,
                new ProjectInstallationIntent(
                    new ProjectApplicationSet([
                        AppTarget::Web,
                        AppTarget::Worker,
                    ]),
                ),
            );

            self::assertTrue($left->equals($right));

            self::assertPlanClosures(
                $left,
                [
                    'web' => self::expectedCanonicalClosure('micro', AppTarget::Web),
                    'worker' => self::expectedCanonicalClosure('enterprise', AppTarget::Worker),
                ],
            );

            $identity = 'sha256:' . \str_repeat('1', 64);

            self::assertSame(
                DependencySyncVerificationCodec::encodeApprovedPlanningPayload(
                    $left,
                    $identity,
                ),
                DependencySyncVerificationCodec::encodeApprovedPlanningPayload(
                    $right,
                    $identity,
                ),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testApplicationOverrideCanRestoreKernelBootstrapFloor(): void
    {
        $root = self::projectRoot();

        try {
            self::writeCustomPreset(
                $root,
                'foundation-only',
                ['core.foundation'],
            );
            self::writeAppConfig($root, [
                'moduleOverrides' => [
                    'web' => [
                        'include' => ['core.kernel'],
                        'exclude' => [],
                    ],
                ],
            ]);

            $plan = self::planner()->plan(
                $root,
                new ProjectInstallationIntent(
                    new ProjectApplicationSet([AppTarget::Web]),
                    ['web' => 'foundation-only'],
                ),
            );

            self::assertSame(
                ['core.foundation', 'core.kernel'],
                $plan->unionModuleIds(),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testPresetWithoutKernelInResolvedClosureFailsBootstrapFloor(): void
    {
        $root = self::projectRoot();

        try {
            self::writeCustomPreset(
                $root,
                'foundation-only',
                ['core.foundation'],
            );

            try {
                self::planner()->plan(
                    $root,
                    new ProjectInstallationIntent(
                        new ProjectApplicationSet([AppTarget::Web]),
                        ['web' => 'foundation-only'],
                    ),
                );
                self::fail('Expected Kernel bootstrap floor failure.');
            } catch (DependencySyncException $exception) {
                self::assertSame(
                    DependencySyncErrorCodes::PRESET_POLICY_INVALID,
                    $exception->errorCode(),
                );
            }
        } finally {
            self::remove($root);
        }
    }

    public function testPreResolvedSnapshotIsReusedForEveryTargetAndTemporaryPreset(): void
    {
        $root = self::projectRoot();

        try {
            self::writeAppConfig($root, [
                'activeTargets' => ['web', 'worker'],
                'presets' => ['web' => 'micro', 'worker' => 'enterprise'],
            ]);
            file_put_contents($root . '/.env', "CORETSIA_BOOT_PRESET=micro\n");

            $config = require dirname(__DIR__, 2) . '/config/kernel.php';
            $sourceResolver = ModeInfrastructureTestSupport::bootstrapSourceResolver();
            $snapshot = $sourceResolver->resolveApplicationRoot($root, $config);
            $intent = new ProjectInstallationIntent(
                new ProjectApplicationSet([AppTarget::Web, AppTarget::Worker]),
            );

            file_put_contents(
                $root . '/config/app.php',
                '<?php throw new RuntimeException("unexpected-source-reload");',
            );
            file_put_contents($root . '/.env', "CORETSIA_BOOT_PRESET=INVALID\n");

            $plan = self::planner()->plan($root, $intent, $snapshot);
            self::assertSame(['web', 'worker'], $plan->applications());
            self::assertSame(['web' => 'micro', 'worker' => 'enterprise'], $plan->effectivePresetsByTarget());
            self::assertContains('platform.worker', $plan->enabledModuleIdsByTarget()['worker']);
            self::assertNotContains('platform.worker', $plan->enabledModuleIdsByTarget()['web']);

            $preview = self::planner()->plan(
                $root,
                new ProjectInstallationIntent(
                    new ProjectApplicationSet([AppTarget::Web, AppTarget::Worker]),
                    ['worker' => 'micro'],
                ),
                $snapshot,
            );

            self::assertSame('micro', $preview->effectivePresetsByTarget()['web']);
            self::assertSame('micro', $preview->effectivePresetsByTarget()['worker']);
            self::assertSame($plan->enabledModuleIdsByTarget()['web'], $preview->enabledModuleIdsByTarget()['web']);
            self::assertNotContains('platform.worker', $preview->unionModuleIds());
            self::assertSame(['worker' => 'micro'], $preview->fixedPresetByTarget());
        } finally {
            self::remove($root);
        }
    }

    public function testCanonicalJsonMapKeyOrderCannotChangeInstallationIdentityOrUnion(): void
    {
        $root = self::projectRoot();

        try {
            self::writeAppConfig($root, ['activeTargets' => ['worker', 'web']]);
            $intent = new ProjectInstallationIntent(
                new ProjectApplicationSet([AppTarget::Web, AppTarget::Worker]),
            );
            $planner = self::planner();

            file_put_contents(
                $root . '/.env',
                "CORETSIA_BOOT_PRESETS={\"web\":\"micro\",\"worker\":\"enterprise\"}\n"
                . "CORETSIA_BOOT_MODULE_OVERRIDES_INCLUDE={\"web\":[],\"worker\":[\"platform.worker\"]}\n",
            );
            $first = $planner->plan($root, $intent);

            file_put_contents(
                $root . '/.env',
                "CORETSIA_BOOT_PRESETS={\"worker\":\"enterprise\",\"web\":\"micro\"}\n"
                . "CORETSIA_BOOT_MODULE_OVERRIDES_INCLUDE={\"worker\":[\"platform.worker\"],\"web\":[]}\n",
            );
            $second = $planner->plan($root, $intent);

            self::assertTrue($first->equals($second));
            self::assertSame($first->bootstrapInstallationIdentity(), $second->bootstrapInstallationIdentity());
            self::assertSame($first->desiredRootRequirements(), $second->desiredRootRequirements());
            self::assertSame($first->unionModuleIds(), $second->unionModuleIds());
            self::assertSame(
                ['worker' => ['include' => ['platform.worker'], 'exclude' => []]],
                $first->bootstrapInstallationIdentity()['moduleOverrides'],
            );
        } finally {
            self::remove($root);
        }
    }

    public function testConfigAppPhpIsReadOncePerMultiTargetPlanningAttempt(): void
    {
        $root = self::projectRoot();
        $counter = 'coretsia_project_package_planner_source_reads';
        unset($GLOBALS[$counter]);

        try {
            file_put_contents(
                $root . '/config/app.php',
                '<?php $GLOBALS["' . $counter . '"] = ($GLOBALS["' . $counter
                . '"] ?? 0) + 1; return ["presets" => ["web" => "micro", "worker" => "enterprise"]];',
            );
            $plan = self::planner()->plan(
                $root,
                new ProjectInstallationIntent(
                    new ProjectApplicationSet([AppTarget::Web, AppTarget::Worker]),
                ),
            );

            self::assertSame(1, $GLOBALS[$counter]);
            self::assertSame(['web', 'worker'], $plan->applications());
            self::assertSame(['web' => 'micro', 'worker' => 'enterprise'], $plan->effectivePresetsByTarget());
        } finally {
            unset($GLOBALS[$counter]);
            self::remove($root);
        }
    }

    public function testInactiveTargetAndNonInstallationBootstrapChangesDoNotAlterPlanIdentity(): void
    {
        $root = self::projectRoot();

        try {
            self::writeAppConfig($root, [
                'activeTargets' => ['web'],
                'preset' => 'micro',
                'presets' => ['worker' => 'enterprise'],
                'debug' => false,
                'artifactsCacheDir' => 'var/cache_first',
            ]);
            $intent = new ProjectInstallationIntent(
                new ProjectApplicationSet([AppTarget::Web]),
            );
            $planner = self::planner();
            $first = $planner->plan($root, $intent);

            self::writeAppConfig($root, [
                'activeTargets' => ['web'],
                'preset' => 'micro',
                'presets' => ['worker' => 'hybrid'],
                'debug' => true,
                'artifactsCacheDir' => 'var/cache_second',
            ]);
            $second = $planner->plan($root, $intent);

            self::assertTrue($first->equals($second));
            self::assertSame($first->bootstrapInstallationIdentity(), $second->bootstrapInstallationIdentity());
            self::assertSame(['web' => 'micro'], $second->bootstrapInstallationIdentity()['presets']);
            self::assertSame([], $second->bootstrapInstallationIdentity()['moduleOverrides']);
            self::assertSame($first->desiredRootRequirements(), $second->desiredRootRequirements());
        } finally {
            self::remove($root);
        }
    }

    /** @return list<string> */
    private static function expectedCanonicalClosure(string $preset, AppTarget $target): array
    {
        $modules = [
            'core.foundation',
            'core.kernel',
            'platform.logging',
            'platform.redaction',
        ];

        $targetModules = match ($target) {
            AppTarget::Api, AppTarget::Web => [
                'platform.errors',
                'platform.http',
                'platform.http-app',
                'platform.problem-details',
                'platform.routing',
            ],
            AppTarget::Console => [
                'platform.cli',
                'platform.errors',
            ],
            AppTarget::Worker => \in_array($preset, ['hybrid', 'enterprise'], true)
                ? ['platform.worker']
                : [],
        };

        $modules = [...$modules, ...$targetModules];

        if ($preset === 'enterprise') {
            $modules[] = 'platform.metrics';
            $modules[] = 'platform.tracing';
        }

        \sort($modules, \SORT_STRING);

        return $modules;
    }

    /**
     * @param array<string, list<string>> $expectedEnabled
     * @param array<string, list<string>> $expectedExcluded
     */
    private static function assertPlanClosures(
        ProjectPackagePlan $plan,
        array $expectedEnabled,
        array $expectedExcluded = [],
    ): void {
        $targets = \array_keys($expectedEnabled);
        $expectedExcluded = $expectedExcluded === []
            ? \array_fill_keys($targets, [])
            : $expectedExcluded;

        self::assertSame($targets, $plan->applications());
        self::assertSame($expectedEnabled, $plan->enabledModuleIdsByTarget());
        self::assertSame($expectedExcluded, $plan->excludedModuleIdsByTarget());

        $union = \array_values(
            \array_unique(
                \array_merge(...\array_values($expectedEnabled)),
            ),
        );
        \sort($union, \SORT_STRING);

        self::assertSame($union, $plan->unionModuleIds());

        $catalog = new ReleaseInstallationCatalogLoader()->load();
        $requirements = [];
        $metadata = [];

        foreach ($union as $moduleId) {
            $entry = $catalog->entry(ModuleId::fromString($moduleId));

            self::assertNotNull($entry);

            $requirements[$entry->composerName()] = $catalog->publicConstraint();
            $metadata[$moduleId] = [
                'composerName' => $entry->composerName(),
                'requires' => ModeInfrastructureTestSupport::values($entry->requires()),
                'conflicts' => ModeInfrastructureTestSupport::values($entry->conflicts()),
            ];
        }

        \ksort($requirements, \SORT_STRING);

        self::assertSame($requirements, $plan->desiredRootRequirements());
        self::assertSame($metadata, $plan->expectedModuleMetadataById());
    }

    private static function configuredPlan(
        string $root,
        ?ModuleManifest $manifest = null,
    ): ProjectPackagePlan {
        $reflection = new \ReflectionClass(ProjectDependencySync::class);
        $facade = $reflection->newInstanceWithoutConstructor();
        $kernelConfig = require \dirname(__DIR__, 2) . '/config/kernel.php';

        $reflection->getProperty('bootstrapSourceResolver')->setValue(
            $facade,
            ModeInfrastructureTestSupport::bootstrapSourceResolver(),
        );
        $reflection->getProperty('kernelConfig')->setValue($facade, $kernelConfig);

        [$snapshot, $intent] = $reflection->getMethod('configurationIntent')->invoke(
            $facade,
            $root,
        );

        return self::planner($manifest)->plan($root, $intent, $snapshot);
    }

    private static function runtimeManifest(bool $withConsoleProviders = true): ModuleManifest
    {
        $packagesRoot = \dirname(__DIR__, 4);
        $catalog = new ReleaseInstallationCatalogLoader()->load();
        $versions = [];

        foreach ($catalog->entries() as $entry) {
            $moduleId = $entry->moduleId();
            $path = $packagesRoot
                . '/' . $moduleId->layer()
                . '/' . $moduleId->slug()
                . '/composer.json';

            $contents = \file_get_contents($path);

            self::assertIsString($contents);

            $package = \json_decode($contents, true, 512, \JSON_THROW_ON_ERROR);

            self::assertIsArray($package);
            self::assertSame($entry->composerName(), $package['name']);

            if (!$withConsoleProviders) {
                unset($package['extra']['coretsia']['consoleProviders']);
            }

            $versions[$entry->composerName()] = $package;
        }

        return new ComposerManifestReader(
            new ComposerInstalledMetadataProvider([
                [
                    'root' => ['name' => 'coretsia/test-project'],
                    'versions' => $versions,
                ],
            ]),
        )->read();
    }

    private static function planner(?ModuleManifest $manifest = null): ProjectPackagePlanner
    {
        $kernelRoot = \dirname(__DIR__, 2);
        $kernelConfig = require $kernelRoot . '/config/kernel.php';
        $normalizer = new ModuleIdSetNormalizer();
        $bootstrapConfigResolver = ModeInfrastructureTestSupport::bootstrapConfigResolver();
        $graphResolver = new ModuleGraphResolver(new TopologicalSorter());
        $orchestrator = ModeInfrastructureTestSupport::orchestrator(
            $kernelRoot,
            $manifest ?? ModeInfrastructureTestSupport::manifest([]),
        );

        return new ProjectPackagePlanner(
            $bootstrapConfigResolver,
            $orchestrator,
            $graphResolver,
            $normalizer,
            new ReleaseInstallationCatalogLoader(),
            $kernelConfig,
            $bootstrapConfigResolver->sourceResolver(),
        );
    }

    private static function projectRoot(): string
    {
        $root = \sys_get_temp_dir()
            . '/coretsia-project-package-planner-'
            . \bin2hex(\random_bytes(8));

        \mkdir($root . '/config/modes', 0777, true);
        \mkdir($root . '/apps', 0777, true);

        return $root;
    }

    /** @param array<string, mixed> $config */
    private static function writeAppConfig(string $root, array $config): void
    {
        \file_put_contents(
            $root . '/config/app.php',
            '<?php return ' . \var_export($config, true) . ';',
        );
    }

    /**
     * @param list<string> $required
     * @param array{
     *     api: list<string>,
     *     console: list<string>,
     *     web: list<string>,
     *     worker: list<string>,
     * } $targetModules
     */
    private static function writeCustomPreset(
        string $root,
        string $name,
        array $required,
        array $targetModules = [
            'api' => [],
            'console' => [],
            'web' => [],
            'worker' => [],
        ],
    ): void {
        $payload = [
            'schemaVersion' => 1,
            'name' => $name,
            'description' => null,
            'required' => $required,
            'modules' => [],
            'targetModules' => $targetModules,
            'featureBundles' => [],
            'metadata' => [],
        ];

        \file_put_contents(
            $root . '/config/modes/' . $name . '.php',
            '<?php return ' . \var_export($payload, true) . ';',
        );
    }

    private static function remove(string $path): void
    {
        if (\is_link($path) || \is_file($path)) {
            @\unlink($path);
            return;
        }

        if (!\is_dir($path)) {
            return;
        }

        foreach (\scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::remove($path . '/' . $entry);
            }
        }

        @\rmdir($path);
    }
}
