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

namespace Coretsia\Platform\Worker\Tests\Integration;

use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Contracts\Worker\WorkerTaskSourceInterface;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionKind;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionSet;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Container\ContainerGraphCompletenessValidator;
use Coretsia\Kernel\Ops\KernelOpsSourceDefinitionProviderAdapter;
use Coretsia\Platform\Worker\Communication\WorkerControlClient;
use Coretsia\Platform\Worker\Communication\WorkerControlServer;
use Coretsia\Platform\Worker\Console\WorkerHealthCommand;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Console\WorkerStatusCommand;
use Coretsia\Platform\Worker\Console\WorkerStopCommand;
use Coretsia\Platform\Worker\Internal\WorkerControlClientInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorResolverInterface;
use Coretsia\Platform\Worker\Provider\WorkerConsoleServiceProvider;
use Coretsia\Platform\Worker\Provider\WorkerLifecycleConsoleServiceProvider;
use Coretsia\Platform\Worker\Provider\WorkerServiceProvider;
use Coretsia\Platform\Worker\Runtime\WorkerPoolSpec;
use Coretsia\Platform\Worker\Supervisor\WorkerSupervisor;
use Coretsia\Platform\Worker\Tests\Support\PackageTestCase;
use Coretsia\Platform\Worker\Worker\ApplicationWorker;
use Psr\Log\LoggerInterface;

final class WorkerProviderSourceDefinitionsParityTest extends PackageTestCase
{
    public function testProviderContainsCanonicalSupervisorProcessAndControlDefinitions(): void
    {
        $provider = self::source('src/Provider/WorkerServiceProvider.php');
        foreach (
            [
                'WorkerSupervisor::class',
                'ContainerWorkerSupervisorResolver::class',
                'PcntlWorkerProcessDriver::class',
                'ContainerWorkerProcessDriverResolver::class',
                'WorkerProcessDriverResolverInterface::class',
                'WorkerChildCommandBuilder::class',
                'ProcWorkerProcessDriver::class',
                'WorkerProcessGuardianClient::class',
                'WorkerProcessGuardianInterface::class',
                'WorkerControlServer::class',
                'WorkerLifecycleLocatorStore::class',
                "'workerLifecycleLocatorStore'",
                'WorkerTaskSourceResolver::class',
                'WorkerTaskSourceInterface::class',
                'TagRegistry::class',
            ] as $required
        ) {
            self::assertStringContainsString($required, $provider);
        }

        foreach (
            [
                'WorkerControlClient::class',
                'WorkerControlClientInterface::class',
                'WorkerStartCommand::class',
                'WorkerStopCommand::class',
                'WorkerStatusCommand::class',
                'WorkerHealthCommand::class',
                'ReservedTags::CLI_COMMAND',
                'WorkerManager',
                'WorkerSocketServer',
                'worker.manager_driver',
                'worker.process_driver',
                'ReservedTags::WORKER_TASK_SOURCE',
            ] as $forbidden
        ) {
            self::assertStringNotContainsString($forbidden, $provider);
        }
    }

    public function testNativeSourceDefinitionsMatchCanonicalDefinitions(): void
    {
        $provider = new WorkerServiceProvider();
        $definitions = new ContainerDefinitionBuilder();
        $provider->define($definitions, new ContainerDefinitionContext([]));
        $definitionSet = $definitions->build();

        $builder = new ContainerBuilder();
        $builder->registerProviders(
            [$provider],
            static function (array $registrations) use ($definitionSet): void {
                self::assertCount(1, $registrations);
                self::assertSame([], $registrations[0]['imperativeOperations']);
                self::assertSame(
                    $definitionSet->toDescriptorStream(),
                    $registrations[0]['definitions']->toDescriptorStream(),
                );
                self::assertSame(
                    $definitionSet->requiredServiceIds(),
                    $registrations[0]['definitions']->requiredServiceIds(),
                );
            },
        );

        $expectedIds = [TagRegistry::class];

        foreach ($definitionSet->toDescriptorStream() as $operation) {
            $id = $operation['id'] ?? $operation['alias'] ?? null;

            if ($id !== null) {
                $expectedIds[] = $id;
            }
        }

        $expectedIds = \array_values(\array_unique($expectedIds));
        \sort($expectedIds, \SORT_STRING);

        self::assertSame($expectedIds, $builder->serviceIds());
        self::assertSame([], $builder->tagRegistry()->all(ReservedTags::CLI_COMMAND));

        foreach (
            [
                WorkerStartCommand::class,
                WorkerStopCommand::class,
                WorkerStatusCommand::class,
                WorkerHealthCommand::class,
                WorkerControlClient::class,
                WorkerControlClientInterface::class,
            ] as $id
        ) {
            self::assertNotContains($id, $builder->serviceIds());
        }

        foreach (
            [
                WorkerControlServer::class,
                WorkerSupervisor::class,
                WorkerSupervisorResolverInterface::class,
                WorkerPoolSpec::class,
                WorkerTaskSourceInterface::class,
                ApplicationWorker::class,
            ] as $id
        ) {
            self::assertContains($id, $builder->serviceIds());
        }
    }

    public function testSourceCliCommandTagsMatchCanonicalDefinitions(): void
    {
        $providers = [
            new WorkerConsoleServiceProvider(),
            new WorkerLifecycleConsoleServiceProvider(),
        ];

        $definitionSets = [];
        $adapters = [];
        $completenessValidator = new ContainerGraphCompletenessValidator();

        foreach ($providers as $provider) {
            $definitions = new ContainerDefinitionBuilder();
            $provider->define($definitions, new ContainerDefinitionContext([]));
            $definitionSets[] = $definitions->build();

            $adapters[] = new KernelOpsSourceDefinitionProviderAdapter(
                provider: $provider,
                applicationOwned: false,
                completenessValidator: $completenessValidator,
            );
        }

        $builder = new ContainerBuilder();
        $builder->registerProviders(
            $adapters,
            static function (array $registrations) use ($definitionSets): void {
                self::assertCount(\count($definitionSets), $registrations);

                foreach ($definitionSets as $index => $definitionSet) {
                    self::assertSame([], $registrations[$index]['imperativeOperations']);
                    self::assertSame(
                        $definitionSet->toDescriptorStream(),
                        $registrations[$index]['definitions']->toDescriptorStream(),
                    );
                    self::assertSame(
                        $definitionSet->requiredServiceIds(),
                        $registrations[$index]['definitions']->requiredServiceIds(),
                    );
                }
            },
        );

        $definitionSet = ContainerDefinitionSet::merge(...$definitionSets);

        foreach (
            [
                WorkerControlServer::class,
                WorkerSupervisor::class,
                WorkerSupervisorResolverInterface::class,
                WorkerPoolSpec::class,
                WorkerTaskSourceInterface::class,
                ApplicationWorker::class,
            ] as $id
        ) {
            self::assertNotContains($id, $builder->serviceIds());
            self::assertNotContains($id, $definitionSet->requiredServiceIds());
        }

        self::assertContains(WorkerControlClient::class, $builder->serviceIds());
        self::assertContains(WorkerControlClientInterface::class, $builder->serviceIds());

        $definitionMeta = [];
        foreach ($definitionSet->toDescriptorStream() as $operation) {
            if (
                ($operation['kind'] ?? null) !== ContainerDefinitionKind::TAG->value
                || ($operation['tag'] ?? null) !== ReservedTags::CLI_COMMAND
            ) {
                continue;
            }

            self::assertSame(0, $operation['priority']);
            self::assertArrayNotHasKey($operation['serviceId'], $definitionMeta);
            $definitionMeta[$operation['serviceId']] = $operation['meta'];
        }

        $sourceMeta = [];
        $tags = $builder->tagRegistry()->all(ReservedTags::CLI_COMMAND);
        self::assertCount(4, $tags);
        foreach ($tags as $tag) {
            self::assertSame(0, $tag->priority());
            $sourceMeta[$tag->id()] = $tag->meta();
        }

        self::assertCount(4, $definitionMeta);
        foreach (
            [
                WorkerStartCommand::class,
                WorkerStopCommand::class,
                WorkerStatusCommand::class,
                WorkerHealthCommand::class,
            ] as $command
        ) {
            $scope = $command::SCOPE;
            \ksort($scope);
            $expected = [
                'arguments' => $command::ARGUMENTS,
                'group' => $command::GROUP,
                'hidden' => $command::HIDDEN,
                'name' => $command::NAME,
                'options' => $command::OPTIONS,
                'scope' => $scope,
                'summary' => $command::SUMMARY,
            ];

            self::assertArrayHasKey($command, $sourceMeta);
            self::assertArrayHasKey($command, $definitionMeta);
            self::assertSame($expected, $sourceMeta[$command]);
            self::assertSame($expected, $definitionMeta[$command]);
        }

        \ksort($sourceMeta);
        \ksort($definitionMeta);
        self::assertSame($sourceMeta, $definitionMeta);
    }

    public function testLifecycleConsoleProviderOwnsCanonicalControlClientDefinition(): void
    {
        $providers = [
            new WorkerServiceProvider(),
            new WorkerConsoleServiceProvider(),
            new WorkerLifecycleConsoleServiceProvider(),
        ];

        foreach ($providers as $provider) {
            $definitions = new ContainerDefinitionBuilder();
            $provider->define($definitions, new ContainerDefinitionContext([]));

            $bindings = [];

            foreach ($definitions->build()->toDescriptorStream() as $operation) {
                $id = $operation['id'] ?? $operation['alias'] ?? null;

                if ($id !== null) {
                    $bindings[$id] = $operation;
                }
            }

            if (!$provider instanceof WorkerLifecycleConsoleServiceProvider) {
                self::assertArrayNotHasKey(WorkerControlClient::class, $bindings);
                self::assertArrayNotHasKey(WorkerControlClientInterface::class, $bindings);

                continue;
            }

            self::assertArrayHasKey(WorkerControlClient::class, $bindings);
            self::assertArrayHasKey(WorkerControlClientInterface::class, $bindings);
            self::assertSame(
                [
                    'arguments' => [
                        ContainerValueReference::service('platform.worker.console.control-transport')->toArray(),
                        ContainerValueReference::service('platform.worker.console.control-protocol')->toArray(),
                        ContainerValueReference::service('platform.worker.console.lifecycle-lock')->toArray(),
                        ContainerValueReference::service('platform.worker.console.lifecycle-locator-store')->toArray(),
                        ContainerValueReference::service(TracerPortInterface::class)->toArray(),
                        ContainerValueReference::service(MeterPortInterface::class)->toArray(),
                        ContainerValueReference::service(LoggerInterface::class)->toArray(),
                        ContainerValueReference::service(Stopwatch::class)->toArray(),
                    ],
                    'factoryServiceId' => 'platform.worker.console.service-factory',
                    'id' => WorkerControlClient::class,
                    'kind' => ContainerDefinitionKind::SERVICE_FACTORY_SERVICE_METHOD->value,
                    'method' => 'workerControlClient',
                    'shared' => true,
                ],
                $bindings[WorkerControlClient::class],
            );
            self::assertSame(
                [
                    'alias' => WorkerControlClientInterface::class,
                    'kind' => ContainerDefinitionKind::ALIAS->value,
                    'serviceId' => WorkerControlClient::class,
                ],
                $bindings[WorkerControlClientInterface::class],
            );
        }
    }
}
