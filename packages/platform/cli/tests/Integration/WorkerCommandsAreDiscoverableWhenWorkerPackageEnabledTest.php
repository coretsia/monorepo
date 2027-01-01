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

namespace Coretsia\Platform\Cli\Tests\Integration;

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsRequest;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Platform\Cli\Tests\Integration\Support\WorkerComposedTestCase;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Module\WorkerModule;
use Coretsia\Platform\Worker\Provider\WorkerConsoleServiceProvider;
use Coretsia\Platform\Worker\Provider\WorkerLifecycleConsoleServiceProvider;

final class WorkerCommandsAreDiscoverableWhenWorkerPackageEnabledTest extends WorkerComposedTestCase
{
    public function testEligibleWorkerTargetContributesStartupAndLifecycleCommandsWithoutConsoleRuntimeModule(): void
    {
        $root = self::workerConsumer();
        try {
            [$plan, $catalog, $registry, $host] = self::composedWorkerHost($root);
            self::assertFalse($plan->hasEnabledModule(WorkerModule::MODULE_ID));

            $availability = $host->get(CommandAvailabilityContextInterface::class);
            self::assertInstanceOf(CommandAvailabilityContextInterface::class, $availability);
            self::assertSame(['console', 'worker'], $availability->projectTargets());
            self::assertSame(
                [
                    'kind' => 'contribution',
                    'moduleId' => WorkerModule::MODULE_ID,
                    'providerClass' => WorkerConsoleServiceProvider::class,
                    'enabledTargets' => ['worker'],
                ],
                $availability->originForService(WorkerStartCommand::class),
            );
            self::assertSame(
                ['worker'],
                $catalog->require(WorkerStartCommand::NAME)->effectiveTargets(),
            );

            $operations = $host->get(KernelOpsInterface::class);
            self::assertInstanceOf(KernelOpsInterface::class, $operations);

            $modules = $operations->debugModules(new KernelOpsRequest('worker'));
            self::assertSame('success', $modules->outcome());
            self::assertContains(WorkerModule::MODULE_ID, $modules->data()['enabled']);

            self::assertLifecycleOrigins($availability, ['worker']);
            self::assertWorkerTags($catalog, $registry);
            self::assertNoWorkerImportsInCli();
            $result = self::execute($root . '/vendor/bin/coretsia', ['list', '--format=json']);
            self::assertSame(0, $result['exit'], $result['stderr']);
            $document = self::jsonRecord($result['stdout']);
            $groups = $document['data']['records'][0]['payload']['groups'];
            self::assertSame(
                [
                    'worker:health',
                    'worker:start',
                    'worker:status',
                    'worker:stop',
                ],
                \array_column($groups['worker'], 'name'),
            );

            foreach ($groups['worker'] as $command) {
                $startup = $command['name'] === WorkerStartCommand::NAME;

                self::assertSame($startup ? 'target' : 'project', $command['scope']);
                self::assertSame($startup ? ['worker'] : [], $command['targets']);
                self::assertNull($command['selector']);
                self::assertSame(WorkerModule::MODULE_ID, $command['owner']);
            }
            self::assertNoArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    public function testStartupRequiresEligibleWorkerMembershipAndContributionAdmission(): void
    {
        $scenarios = [
            'installed-only' => [
                ['web'],
                [],
                'hybrid',
                [],
                false,
            ],
            'worker-target-without-runtime-module' => [
                ['worker'],
                [],
                'micro',
                [],
                false,
            ],
            'worker-runtime-module-excluded' => [
                ['worker'],
                [
                    'worker' => ['exclude' => [WorkerModule::MODULE_ID]],
                ],
                'hybrid',
                [],
                false,
            ],
            'invalid-worker-plan' => [
                ['worker'],
                [
                    'worker' => [
                        'include' => ['test.missing'],
                        'exclude' => [],
                    ],
                ],
                'hybrid',
                [],
                false,
            ],
            'enabled-exclusively-in-web-and-api' => [
                ['api', 'web', 'worker'],
                [
                    'api' => ['include' => [WorkerModule::MODULE_ID]],
                    'web' => ['include' => [WorkerModule::MODULE_ID]],
                ],
                'micro',
                ['api', 'web'],
                true,
            ],
            'worker-target-not-a-project-member' => [
                ['api', 'web'],
                [
                    'api' => ['include' => [WorkerModule::MODULE_ID]],
                    'web' => ['include' => [WorkerModule::MODULE_ID]],
                ],
                'hybrid',
                ['api', 'web'],
                true,
            ],
            'console-owner-exclusion' => [
                ['worker'],
                [
                    'console' => ['exclude' => [WorkerModule::MODULE_ID]],
                ],
                'hybrid',
                ['worker'],
                false,
            ],
        ];

        foreach (
            $scenarios as $scenario => [$targets,
                $overrides,
                $workerPreset,
                $enabledTargets,
                $startupContributed,]
        ) {
            $root = self::workerConsumer($targets, $overrides, $workerPreset);

            try {
                [$plan, $catalog, $registry, $host] = self::composedWorkerHost($root);

                self::assertFalse($plan->hasEnabledModule(WorkerModule::MODULE_ID), $scenario);
                self::assertWorkerTags($catalog, $registry, startupAvailable: false);

                $availability = $host->get(CommandAvailabilityContextInterface::class);
                self::assertInstanceOf(CommandAvailabilityContextInterface::class, $availability);

                $projectTargets = ['console', ...$targets];
                \sort($projectTargets, \SORT_STRING);

                self::assertSame($projectTargets, $availability->projectTargets(), $scenario);
                self::assertSame(
                    $projectTargets,
                    $catalog->require('debug:modules')->effectiveTargets(),
                    $scenario,
                );

                $operations = $host->get(KernelOpsInterface::class);
                self::assertInstanceOf(KernelOpsInterface::class, $operations);

                foreach ($targets as $target) {
                    $modules = $operations->debugModules(new KernelOpsRequest($target));

                    if ($scenario === 'invalid-worker-plan') {
                        self::assertSame('handled_error', $modules->outcome(), $scenario);
                        self::assertSame('selected-root-module-missing', $modules->reason(), $scenario);
                        self::assertSame([], $modules->data(), $scenario);

                        continue;
                    }

                    self::assertSame('success', $modules->outcome(), $scenario);
                    self::assertSame(
                        \in_array($target, $enabledTargets, true),
                        \in_array(WorkerModule::MODULE_ID, $modules->data()['enabled'], true),
                        $scenario,
                    );
                }

                $startupOrigin = $startupContributed
                    ? [
                        'kind' => 'contribution',
                        'moduleId' => WorkerModule::MODULE_ID,
                        'providerClass' => WorkerConsoleServiceProvider::class,
                        'enabledTargets' => $enabledTargets,
                    ]
                    : null;

                self::assertSame(
                    $startupOrigin,
                    $availability->originForService(WorkerStartCommand::class),
                    $scenario,
                );

                $taggedIds = \array_map(
                    static fn ($service): string => $service->id(),
                    $registry->all(ReservedTags::CLI_COMMAND),
                );
                self::assertSame(
                    $startupContributed,
                    \in_array(WorkerStartCommand::class, $taggedIds, true),
                    $scenario,
                );
                self::assertNull($catalog->find(WorkerStartCommand::NAME), $scenario);

                self::assertLifecycleOrigins($availability, $enabledTargets);

                $result = self::execute($root . '/vendor/bin/coretsia', ['list', '--format=json']);

                self::assertSame(0, $result['exit'], $result['stderr']);

                $document = self::jsonRecord($result['stdout']);
                $groups = $document['data']['records'][0]['payload']['groups'];

                self::assertSame(
                    ['worker:health', 'worker:status', 'worker:stop'],
                    \array_column($groups['worker'], 'name'),
                    $scenario,
                );

                foreach ($groups['worker'] as $command) {
                    self::assertSame('project', $command['scope']);
                    self::assertSame([], $command['targets']);
                    self::assertNull($command['selector']);
                    self::assertSame(WorkerModule::MODULE_ID, $command['owner']);
                }

                self::assertNoArtifacts($root);
            } finally {
                self::removeTree($root);
            }
        }
    }

    /** @param list<string> $enabledTargets */
    private static function assertLifecycleOrigins(
        CommandAvailabilityContextInterface $availability,
        array $enabledTargets,
    ): void {
        foreach (self::workerCommands() as $command) {
            if ($command === WorkerStartCommand::class) {
                continue;
            }

            self::assertSame(
                [
                    'kind' => 'project-contribution',
                    'moduleId' => WorkerModule::MODULE_ID,
                    'providerClass' => WorkerLifecycleConsoleServiceProvider::class,
                    'enabledTargets' => $enabledTargets,
                ],
                $availability->originForService($command),
            );
        }
    }
}
