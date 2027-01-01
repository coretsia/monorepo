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

namespace Coretsia\Platform\Worker\Tests\Contract;

use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionKind;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Worker\Console\WorkerCommandTargetResolver;
use Coretsia\Platform\Worker\Console\WorkerHealthCommand;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Console\WorkerStatusCommand;
use Coretsia\Platform\Worker\Console\WorkerStopCommand;
use Coretsia\Platform\Worker\Internal\WorkerCommandTargetResolverInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorResolverInterface;
use Coretsia\Platform\Worker\Provider\WorkerConsoleServiceProvider;
use Coretsia\Platform\Worker\Provider\WorkerLifecycleConsoleServiceProvider;
use Coretsia\Platform\Worker\Provider\WorkerServiceFactory;
use Coretsia\Platform\Worker\Provider\WorkerServiceProvider;
use Coretsia\Platform\Worker\Supervisor\ContainerWorkerSupervisorResolver;
use Coretsia\Platform\Worker\Tests\Support\PackageTestCase;

final class WorkerServiceProviderCliCommandTaggingTest extends PackageTestCase
{
    public function testCommandsAreDefinedAndTaggedOnlyByDeclaredConsoleProviders(): void
    {
        $manifest = \json_decode(
            self::source('composer.json'),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        self::assertSame(
            [WorkerServiceProvider::class],
            $manifest['extra']['coretsia']['providers'],
        );
        self::assertSame(
            [
                [
                    'providerClass' => WorkerConsoleServiceProvider::class,
                    'availability' => 'enabled',
                ],
                [
                    'providerClass' => WorkerLifecycleConsoleServiceProvider::class,
                    'availability' => 'installed-project',
                ],
            ],
            $manifest['extra']['coretsia']['consoleProviders'],
        );

        $providers = [
            WorkerServiceProvider::class => [],
            WorkerConsoleServiceProvider::class => [
                WorkerStartCommand::class,
            ],
            WorkerLifecycleConsoleServiceProvider::class => [
                WorkerStopCommand::class,
                WorkerStatusCommand::class,
                WorkerHealthCommand::class,
            ],
        ];

        $commands = [
            WorkerStartCommand::class,
            WorkerStopCommand::class,
            WorkerStatusCommand::class,
            WorkerHealthCommand::class,
        ];

        foreach ($providers as $providerClass => $expectedCommands) {
            $definitions = new ContainerDefinitionBuilder();
            $provider = new $providerClass();
            $provider->define($definitions, new ContainerDefinitionContext([]));

            $expected = [];
            foreach ($expectedCommands as $command) {
                $scope = $command::SCOPE;
                \ksort($scope);

                $expected[$command] = [
                    'arguments' => $command::ARGUMENTS,
                    'group' => $command::GROUP,
                    'hidden' => $command::HIDDEN,
                    'name' => $command::NAME,
                    'options' => $command::OPTIONS,
                    'scope' => $scope,
                    'summary' => $command::SUMMARY,
                ];
            }

            $actual = [];
            $bindings = [];

            foreach ($definitions->build()->toDescriptorStream() as $operation) {
                $id = $operation['id'] ?? $operation['alias'] ?? null;

                if ($id !== null) {
                    $bindings[$id] = $operation;
                }

                if (
                    $operation['kind'] !== ContainerDefinitionKind::TAG->value
                    || $operation['tag'] !== ReservedTags::CLI_COMMAND
                ) {
                    continue;
                }

                self::assertSame(0, $operation['priority']);
                self::assertArrayNotHasKey($operation['serviceId'], $actual);
                self::assertSame(
                    ['arguments', 'group', 'hidden', 'name', 'options', 'scope', 'summary'],
                    \array_keys($operation['meta']),
                );

                $actual[$operation['serviceId']] = $operation['meta'];
            }

            foreach ($commands as $command) {
                if (\in_array($command, $expectedCommands, true)) {
                    self::assertArrayHasKey($command, $bindings);
                } else {
                    self::assertArrayNotHasKey($command, $bindings);
                }
            }

            \ksort($expected);
            \ksort($actual);
            self::assertSame($expected, $actual);
        }
    }

    public function testCommandTargetAndNativeSupervisorResolverBindingsRemainSeparated(): void
    {
        $bindings = [];

        foreach (
            [
                WorkerServiceProvider::class,
                WorkerConsoleServiceProvider::class,
                WorkerLifecycleConsoleServiceProvider::class,
            ] as $providerClass
        ) {
            $definitions = new ContainerDefinitionBuilder();
            $provider = new $providerClass();
            $provider->define($definitions, new ContainerDefinitionContext([]));

            $bindings[$providerClass] = [];

            foreach ($definitions->build()->toDescriptorStream() as $operation) {
                $id = $operation['id'] ?? $operation['alias'] ?? null;

                if ($id !== null) {
                    self::assertArrayNotHasKey($id, $bindings[$providerClass]);
                    $bindings[$providerClass][$id] = $operation;
                }
            }
        }

        $startup = $bindings[WorkerConsoleServiceProvider::class];

        self::assertSame(
            [
                'arguments' => [
                    ContainerValueReference::service(RuntimePathContext::class)->toArray(),
                ],
                'factoryClass' => WorkerServiceFactory::class,
                'id' => WorkerCommandTargetResolver::class,
                'kind' => ContainerDefinitionKind::SERVICE_FACTORY_CLASS_METHOD->value,
                'method' => 'workerCommandTargetResolver',
                'shared' => true,
            ],
            $startup[WorkerCommandTargetResolver::class],
        );
        self::assertSame(
            [
                'alias' => WorkerCommandTargetResolverInterface::class,
                'kind' => ContainerDefinitionKind::ALIAS->value,
                'serviceId' => WorkerCommandTargetResolver::class,
            ],
            $startup[WorkerCommandTargetResolverInterface::class],
        );
        self::assertSame(
            [
                'arguments' => [
                    ContainerValueReference::service(WorkerCommandTargetResolverInterface::class)->toArray(),
                ],
                'class' => WorkerStartCommand::class,
                'id' => WorkerStartCommand::class,
                'kind' => ContainerDefinitionKind::SERVICE_CLASS->value,
                'shared' => true,
            ],
            $startup[WorkerStartCommand::class],
        );

        foreach (
            [
                WorkerServiceProvider::class,
                WorkerLifecycleConsoleServiceProvider::class,
            ] as $providerClass
        ) {
            self::assertArrayNotHasKey(
                WorkerCommandTargetResolver::class,
                $bindings[$providerClass],
            );
            self::assertArrayNotHasKey(
                WorkerCommandTargetResolverInterface::class,
                $bindings[$providerClass],
            );
        }

        $native = $bindings[WorkerServiceProvider::class];

        self::assertArrayHasKey(ContainerWorkerSupervisorResolver::class, $native);
        self::assertSame(
            [
                'alias' => WorkerSupervisorResolverInterface::class,
                'kind' => ContainerDefinitionKind::ALIAS->value,
                'serviceId' => ContainerWorkerSupervisorResolver::class,
            ],
            $native[WorkerSupervisorResolverInterface::class],
        );

        foreach (
            [
                WorkerConsoleServiceProvider::class,
                WorkerLifecycleConsoleServiceProvider::class,
            ] as $providerClass
        ) {
            self::assertArrayNotHasKey(
                WorkerSupervisorResolverInterface::class,
                $bindings[$providerClass],
            );
            self::assertArrayNotHasKey(
                ContainerWorkerSupervisorResolver::class,
                $bindings[$providerClass],
            );
        }
    }
}
