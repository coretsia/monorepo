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

namespace Coretsia\Platform\Worker\Provider;

use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Worker\Communication\WorkerControlClient;
use Coretsia\Platform\Worker\Console\WorkerHealthCommand;
use Coretsia\Platform\Worker\Console\WorkerStatusCommand;
use Coretsia\Platform\Worker\Console\WorkerStopCommand;
use Coretsia\Platform\Worker\Internal\WorkerControlClientInterface;
use Psr\Log\LoggerInterface;

/**
 * Declarative project-wide Worker lifecycle command contribution.
 *
 * Kernel owns installed-project admission. Dedicated command-side service
 * identities preserve the native runtime bindings while reusing the same
 * application-root lifecycle paths, lock, locator and control protocol.
 *
 * @internal
 */
final class WorkerLifecycleConsoleServiceProvider implements ContainerDefinitionProviderInterface
{
    private const string SERVICE_FACTORY_ID = 'platform.worker.console.service-factory';
    private const string CONTROL_TRANSPORT_ID = 'platform.worker.console.control-transport';
    private const string CONTROL_PROTOCOL_ID = 'platform.worker.console.control-protocol';
    private const string LIFECYCLE_LOCK_ID = 'platform.worker.console.lifecycle-lock';
    private const string LIFECYCLE_LOCATOR_STORE_ID = 'platform.worker.console.lifecycle-locator-store';

    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        $definitions
            ->requireService(RuntimePathContext::class)
            ->requireService(TracerPortInterface::class)
            ->requireService(MeterPortInterface::class)
            ->requireService(LoggerInterface::class)
            ->requireService(Stopwatch::class)
            ->requireService(WorkerControlClientInterface::class)
            ->classService(
                self::SERVICE_FACTORY_ID,
                WorkerServiceFactory::class,
            )
            ->serviceMethodFactory(
                self::CONTROL_TRANSPORT_ID,
                self::SERVICE_FACTORY_ID,
                'workerControlTransport',
                [ContainerValueReference::service(RuntimePathContext::class)],
            )
            ->serviceMethodFactory(
                self::CONTROL_PROTOCOL_ID,
                self::SERVICE_FACTORY_ID,
                'workerControlProtocol',
            )
            ->serviceMethodFactory(
                self::LIFECYCLE_LOCK_ID,
                self::SERVICE_FACTORY_ID,
                'workerLifecycleLock',
                [ContainerValueReference::service(RuntimePathContext::class)],
            )
            ->serviceMethodFactory(
                self::LIFECYCLE_LOCATOR_STORE_ID,
                self::SERVICE_FACTORY_ID,
                'workerLifecycleLocatorStore',
                [ContainerValueReference::service(RuntimePathContext::class)],
            )
            ->serviceMethodFactory(
                WorkerControlClient::class,
                self::SERVICE_FACTORY_ID,
                'workerControlClient',
                [
                    ContainerValueReference::service(self::CONTROL_TRANSPORT_ID),
                    ContainerValueReference::service(self::CONTROL_PROTOCOL_ID),
                    ContainerValueReference::service(self::LIFECYCLE_LOCK_ID),
                    ContainerValueReference::service(self::LIFECYCLE_LOCATOR_STORE_ID),
                    ContainerValueReference::service(TracerPortInterface::class),
                    ContainerValueReference::service(MeterPortInterface::class),
                    ContainerValueReference::service(LoggerInterface::class),
                    ContainerValueReference::service(Stopwatch::class),
                ],
            )
            ->alias(WorkerControlClientInterface::class, WorkerControlClient::class);

        foreach (
            [
                WorkerStopCommand::class,
                WorkerStatusCommand::class,
                WorkerHealthCommand::class,
            ] as $commandClass
        ) {
            $definitions
                ->classService(
                    $commandClass,
                    $commandClass,
                    [ContainerValueReference::service(WorkerControlClientInterface::class)],
                )
                ->tag(
                    ReservedTags::CLI_COMMAND,
                    $commandClass,
                    priority: 0,
                    meta: self::commandMeta($commandClass),
                );
        }
    }

    /**
     * @param class-string<WorkerHealthCommand|WorkerStatusCommand|WorkerStopCommand> $class
     * @return array{
     *     name: string,
     *     summary: string,
     *     group: string,
     *     hidden: bool,
     *     arguments: list<array<string, mixed>>,
     *     options: list<array<string, mixed>>,
     *     scope: array{
     *         kind: 'project'|'target'|'console',
     *         targets: list<array{app: string}>,
     *         selector: string|null,
     *     },
     * }
     */
    private static function commandMeta(string $class): array
    {
        return [
            'name' => $class::NAME,
            'summary' => $class::SUMMARY,
            'group' => $class::GROUP,
            'hidden' => $class::HIDDEN,
            'arguments' => $class::ARGUMENTS,
            'options' => $class::OPTIONS,
            'scope' => $class::SCOPE,
        ];
    }
}
