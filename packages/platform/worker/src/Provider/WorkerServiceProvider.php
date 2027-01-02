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

use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Contracts\Runtime\KernelRuntimeInterface;
use Coretsia\Contracts\Worker\WorkerTaskSourceInterface;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Container\ServiceProviderInterface;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Runtime\Driver\RuntimeDriverResolver;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Worker\Communication\WorkerChildReadinessChannel;
use Coretsia\Platform\Worker\Communication\WorkerControlProtocol;
use Coretsia\Platform\Worker\Communication\WorkerControlServer;
use Coretsia\Platform\Worker\Communication\WorkerControlTransport;
use Coretsia\Platform\Worker\Internal\WorkerProcessDriverResolverInterface;
use Coretsia\Platform\Worker\Internal\WorkerProcessGuardianInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorResolverInterface;
use Coretsia\Platform\Worker\Process\ContainerWorkerProcessDriverResolver;
use Coretsia\Platform\Worker\Process\Driver\PcntlWorkerProcessDriver;
use Coretsia\Platform\Worker\Process\Driver\ProcWorkerProcessDriver;
use Coretsia\Platform\Worker\Process\Guardian\WorkerProcessGuardianClient;
use Coretsia\Platform\Worker\Process\Guardian\WorkerProcessGuardianProtocol;
use Coretsia\Platform\Worker\Process\WorkerChildCommandBuilder;
use Coretsia\Platform\Worker\Runtime\WorkerLifecycleLocatorStore;
use Coretsia\Platform\Worker\Runtime\WorkerLifecycleLock;
use Coretsia\Platform\Worker\Runtime\WorkerPoolSpec;
use Coretsia\Platform\Worker\Runtime\WorkerRuntimeEntrypointGuard;
use Coretsia\Platform\Worker\Runtime\WorkerStateStore;
use Coretsia\Platform\Worker\Runtime\WorkerStopSignal;
use Coretsia\Platform\Worker\Supervisor\ContainerWorkerSupervisorResolver;
use Coretsia\Platform\Worker\Supervisor\WorkerChildTable;
use Coretsia\Platform\Worker\Supervisor\WorkerSignalController;
use Coretsia\Platform\Worker\Supervisor\WorkerSupervisor;
use Coretsia\Platform\Worker\Task\WorkerTaskSourceResolver;
use Coretsia\Platform\Worker\Worker\ApplicationWorker;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Platform worker runtime DI wiring entrypoint.
 *
 * Runtime wiring is produced through one canonical declarative contribution.
 * Source registration delegates that contribution to ContainerBuilder, while
 * compile-mode orchestration may invoke define() directly.
 *
 * Wiring decisions:
 *
 * - WorkerServiceFactory is a shared stateless service;
 * - WorkerPoolSpec remains lazy and reads only the active config repository;
 * - WorkerTaskSourceInterface resolves lazily through the canonical reserved
 *   task-source tag after the WorkerPoolSpec task type is known;
 * - path-owning process services consume RuntimePathContext instead of
 *   BootstrapConfig or raw provider-owned path closures;
 * - WorkerSupervisorResolverInterface resolves the foreground supervisor
 *   lazily after Worker runtime entrypoint validation;
 * - WorkerProcessGuardianInterface owns the generation fence and child process
 *   containment independently of foreground-supervisor survival;
 * - WorkerProcessDriverResolverInterface resolves only the selected concrete
 *   process adapter after WorkerSupervisor is resolved.
 *
 * Definition production must not resolve services, execute worker lifecycle,
 * inspect environment or filesystem state, start processes, open sockets, write
 * runtime files, invoke KernelRuntimeInterface, or emit stdout/stderr.
 */
final class WorkerServiceProvider implements ServiceProviderInterface, ContainerDefinitionProviderInterface
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->assertDefinitionProviderRegistrationAllowed();
        $builder->registerDefinitionProvider($this);
    }

    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        $definitions
            ->requireService(ConfigRepositoryInterface::class)
            ->requireService(ModulePlan::class)
            ->requireService(RuntimePathContext::class)
            ->requireService(WorkerPoolSpec::class)
            ->requireService(WorkerRuntimeEntrypointGuard::class)
            ->requireService(WorkerTaskSourceResolver::class)
            ->requireService(WorkerTaskSourceInterface::class)
            ->requireService(WorkerProcessDriverResolverInterface::class)
            ->requireService(ApplicationWorker::class)
            ->requireService(WorkerSupervisorInterface::class)
            ->requireService(TagRegistry::class)
            ->classService(WorkerServiceFactory::class, WorkerServiceFactory::class)
            ->serviceMethodFactory(
                WorkerPoolSpec::class,
                WorkerServiceFactory::class,
                'workerPoolSpec',
                [
                    ContainerValueReference::service(ConfigRepositoryInterface::class),
                ],
            )
            ->serviceMethodFactory(
                WorkerRuntimeEntrypointGuard::class,
                WorkerServiceFactory::class,
                'workerRuntimeEntrypointGuard',
                [
                    ContainerValueReference::service(RuntimeDriverResolver::class),
                ],
            )
            ->serviceMethodFactory(
                WorkerStateStore::class,
                WorkerServiceFactory::class,
                'workerStateStore',
                [
                    ContainerValueReference::service(RuntimePathContext::class),
                ],
            )
            ->serviceMethodFactory(
                WorkerLifecycleLocatorStore::class,
                WorkerServiceFactory::class,
                'workerLifecycleLocatorStore',
                [
                    ContainerValueReference::service(RuntimePathContext::class),
                ],
            )
            ->serviceMethodFactory(
                WorkerLifecycleLock::class,
                WorkerServiceFactory::class,
                'workerLifecycleLock',
                [
                    ContainerValueReference::service(RuntimePathContext::class),
                ],
            )
            ->serviceMethodFactory(
                WorkerStopSignal::class,
                WorkerServiceFactory::class,
                'workerStopSignal',
                [
                    ContainerValueReference::service(RuntimePathContext::class),
                ],
            )
            ->serviceMethodFactory(
                WorkerControlTransport::class,
                WorkerServiceFactory::class,
                'workerControlTransport',
                [
                    ContainerValueReference::service(RuntimePathContext::class),
                ],
            )
            ->serviceMethodFactory(
                WorkerControlProtocol::class,
                WorkerServiceFactory::class,
                'workerControlProtocol',
                [
                ],
            )
            ->serviceMethodFactory(
                WorkerControlServer::class,
                WorkerServiceFactory::class,
                'workerControlServer',
                [
                    ContainerValueReference::service(WorkerControlTransport::class),
                    ContainerValueReference::service(WorkerControlProtocol::class),
                ],
            )
            ->serviceMethodFactory(
                WorkerChildReadinessChannel::class,
                WorkerServiceFactory::class,
                'workerChildReadinessChannel',
            )
            ->serviceMethodFactory(
                WorkerChildTable::class,
                WorkerServiceFactory::class,
                'workerChildTable',
            )
            ->serviceMethodFactory(
                WorkerSignalController::class,
                WorkerServiceFactory::class,
                'workerSignalController',
            )
            ->serviceMethodFactory(
                WorkerTaskSourceResolver::class,
                WorkerServiceFactory::class,
                'workerTaskSourceResolver',
                [
                    ContainerValueReference::service(ContainerInterface::class),
                    ContainerValueReference::service(TagRegistry::class),
                ],
            )
            ->serviceMethodFactory(
                WorkerTaskSourceInterface::class,
                WorkerServiceFactory::class,
                'workerTaskSource',
                [
                    ContainerValueReference::service(WorkerPoolSpec::class),
                    ContainerValueReference::service(WorkerTaskSourceResolver::class),
                ],
            )
            ->serviceMethodFactory(
                ApplicationWorker::class,
                WorkerServiceFactory::class,
                'applicationWorker',
                [
                    ContainerValueReference::service(WorkerStopSignal::class),
                    ContainerValueReference::service(KernelRuntimeInterface::class),
                    ContainerValueReference::service(WorkerTaskSourceInterface::class),
                    ContainerValueReference::service(Stopwatch::class),
                    ContainerValueReference::service(TracerPortInterface::class),
                    ContainerValueReference::service(MeterPortInterface::class),
                ],
            )
            ->serviceMethodFactory(
                WorkerChildCommandBuilder::class,
                WorkerServiceFactory::class,
                'workerChildCommandBuilder',
                [
                    ContainerValueReference::service(RuntimePathContext::class),
                ],
            )
            ->serviceMethodFactory(
                WorkerProcessGuardianProtocol::class,
                WorkerServiceFactory::class,
                'workerProcessGuardianProtocol',
                [
                ],
            )
            ->serviceMethodFactory(
                WorkerProcessGuardianClient::class,
                WorkerServiceFactory::class,
                'workerProcessGuardianClient',
                [
                    ContainerValueReference::service(RuntimePathContext::class),
                    ContainerValueReference::service(WorkerProcessGuardianProtocol::class),
                ],
            )
            ->alias(
                WorkerProcessGuardianInterface::class,
                WorkerProcessGuardianClient::class,
            )
            ->serviceMethodFactory(
                PcntlWorkerProcessDriver::class,
                WorkerServiceFactory::class,
                'pcntlWorkerProcessDriver',
                [
                    ContainerValueReference::service(RuntimePathContext::class),
                    ContainerValueReference::service(WorkerChildCommandBuilder::class),
                    ContainerValueReference::service(WorkerChildReadinessChannel::class),
                    ContainerValueReference::service(WorkerProcessGuardianInterface::class),
                ],
            )
            ->serviceMethodFactory(
                ProcWorkerProcessDriver::class,
                WorkerServiceFactory::class,
                'procWorkerProcessDriver',
                [
                    ContainerValueReference::service(RuntimePathContext::class),
                    ContainerValueReference::service(ConfigRepositoryInterface::class),
                    ContainerValueReference::service(WorkerChildCommandBuilder::class),
                    ContainerValueReference::service(WorkerChildReadinessChannel::class),
                    ContainerValueReference::service(WorkerProcessGuardianInterface::class),
                ],
            )
            ->serviceMethodFactory(
                ContainerWorkerProcessDriverResolver::class,
                WorkerServiceFactory::class,
                'workerProcessDriverResolver',
                [
                    ContainerValueReference::service(ContainerInterface::class),
                ],
            )
            ->alias(
                WorkerProcessDriverResolverInterface::class,
                ContainerWorkerProcessDriverResolver::class,
            )
            ->serviceMethodFactory(
                WorkerSupervisor::class,
                WorkerServiceFactory::class,
                'workerSupervisor',
                [
                    ContainerValueReference::service(WorkerProcessDriverResolverInterface::class),
                    ContainerValueReference::service(WorkerProcessGuardianInterface::class),
                    ContainerValueReference::service(WorkerLifecycleLocatorStore::class),
                    ContainerValueReference::service(WorkerControlServer::class),
                    ContainerValueReference::service(WorkerChildReadinessChannel::class),
                    ContainerValueReference::service(WorkerChildTable::class),
                    ContainerValueReference::service(WorkerSignalController::class),
                    ContainerValueReference::service(WorkerStateStore::class),
                    ContainerValueReference::service(WorkerStopSignal::class),
                    ContainerValueReference::service(TracerPortInterface::class),
                    ContainerValueReference::service(MeterPortInterface::class),
                    ContainerValueReference::service(LoggerInterface::class),
                    ContainerValueReference::service(Stopwatch::class),
                ],
            )
            ->alias(WorkerSupervisorInterface::class, WorkerSupervisor::class)
            ->classService(
                ContainerWorkerSupervisorResolver::class,
                ContainerWorkerSupervisorResolver::class,
                [
                    ContainerValueReference::service(ContainerInterface::class),
                ],
            )
            ->alias(WorkerSupervisorResolverInterface::class, ContainerWorkerSupervisorResolver::class);
    }
}
