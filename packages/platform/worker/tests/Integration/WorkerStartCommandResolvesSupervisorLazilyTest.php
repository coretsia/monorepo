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

use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Contracts\Worker\WorkerTaskSourceInterface;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Kernel\Config\ArrayConfigRepository;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanEntry;
use Coretsia\Kernel\Runtime\Driver\RuntimeDriverResolver;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Internal\WorkerCommandTargetResolverInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorResolverInterface;
use Coretsia\Platform\Worker\Provider\WorkerServiceFactory;
use Coretsia\Platform\Worker\Runtime\WorkerPoolSpec;
use Coretsia\Platform\Worker\Runtime\WorkerRuntimeEntrypointGuard;
use Coretsia\Platform\Worker\Supervisor\ContainerWorkerSupervisorResolver;
use Coretsia\Platform\Worker\Tests\Support\PackageTestCase;
use Coretsia\Platform\Worker\Tests\Support\RecordingOutput;
use Coretsia\Platform\Worker\Tests\Support\TestInput;
use Coretsia\Platform\Worker\Worker\ApplicationWorker;
use Psr\Container\ContainerInterface;

final class WorkerStartCommandResolvesSupervisorLazilyTest extends PackageTestCase
{
    public function testSourceRunsEntrypointGuardBeforeResolvingSupervisor(): void
    {
        $source = self::source('src/Console/WorkerStartCommand.php');
        $previous = -1;

        self::assertStringContainsString(
            'private WorkerCommandTargetResolverInterface $targetResolver',
            $source,
        );

        foreach (
            [
                '$this->targetResolver->resolve()',
                '$container->get(ModulePlan::class)',
                '$container->get(WorkerRuntimeEntrypointGuard::class)',
                '$runtimeEntrypointGuard->assertWorkerTargetAllowed($modulePlan)',
                '$container->get(ConfigRepositoryInterface::class)',
                '$container->get(WorkerServiceFactory::class)',
                '$factory->workerPoolSpec($config)',
                '$runtimeEntrypointGuard->assertEntrypointAllowed(',
                '$container->get(WorkerSupervisorResolverInterface::class)',
                '$supervisorResolver->resolve()->run(',
            ] as $operation
        ) {
            $position = \strpos($source, $operation);

            self::assertNotFalse($position, $operation);
            self::assertGreaterThan($previous, $position, $operation);
            $previous = $position;
        }

        foreach (
            [
                'private WorkerSupervisorResolverInterface $supervisorResolver',
                '->get(WorkerPoolSpec::class)',
                '->get(WorkerSupervisorInterface::class)',
                '->get(WorkerTaskSourceInterface::class)',
                '->get(ApplicationWorker::class)',
                'new WorkerServiceFactory(',
            ] as $forbidden
        ) {
            self::assertStringNotContainsString($forbidden, $source);
        }

        self::assertStringContainsString(WorkerStartCommand::NAME, $source);
    }

    public function testDeniedTargetAndDriverConflictLeaveStartupResourcesUnresolved(): void
    {
        foreach (
            [
                ['console', 'CORETSIA_WORKER_START_FAILED', 'worker-target-invalid', 0],
                ['worker', 'CORETSIA_RUNTIME_DRIVER_MATRIX_CONFLICT', 'worker-http-conflicts-with-http-driver', 1],
            ] as [$app, $expectedCode, $expectedReason, $expectedFactoryCalls]
        ) {
            $worker = require self::packageRoot() . '/config/worker.php';
            $worker['driver'] = 'proc';
            $worker['control']['transport'] = 'tcp';
            $worker['task_type'] = 'http';
            $config = new ArrayConfigRepository([
                'kernel' => ['runtime' => ['http_driver' => 'http.roadrunner']],
                'worker' => $worker,
            ], []);
            $id = ModuleId::fromString('platform.worker');
            $plan = new ModulePlan(
                app: $app,
                enabled: [$id],
                excluded: [],
                topologicalOrder: [$id],
                modules: [
                    new ModulePlanEntry(
                        moduleId: $id,
                        composerName: 'coretsia/platform-worker',
                    ),
                ],
            );
            $factoryCalls = 0;
            $startupCalls = 0;
            $forbiddenFactory = static function () use (&$startupCalls): never {
                ++$startupCalls;

                throw new \LogicException('startup-resource-resolved');
            };

            $host = new ContainerBuilder()
                ->instance(ConfigRepositoryInterface::class, $config)
                ->instance(ModulePlan::class, $plan)
                ->instance(
                    WorkerRuntimeEntrypointGuard::class,
                    new WorkerRuntimeEntrypointGuard(new RuntimeDriverResolver()),
                )
                ->factory(
                    WorkerServiceFactory::class,
                    static function () use (&$factoryCalls): WorkerServiceFactory {
                        ++$factoryCalls;

                        return new WorkerServiceFactory();
                    },
                )
                ->factory(
                    WorkerSupervisorResolverInterface::class,
                    static function (ContainerInterface $container) use (
                        &$startupCalls,
                    ): WorkerSupervisorResolverInterface {
                        ++$startupCalls;

                        return new ContainerWorkerSupervisorResolver($container);
                    },
                )
                ->factory(WorkerSupervisorInterface::class, $forbiddenFactory)
                ->factory(WorkerTaskSourceInterface::class, $forbiddenFactory)
                ->factory(ApplicationWorker::class, $forbiddenFactory)
                ->factory(WorkerPoolSpec::class, $forbiddenFactory)
                ->build();

            $resolver = $this->createMock(WorkerCommandTargetResolverInterface::class);
            $resolver->expects(self::once())->method('resolve')->willReturn($host);
            $command = new WorkerStartCommand($resolver);
            $output = new RecordingOutput();

            self::assertSame(0, $factoryCalls);
            self::assertSame(0, $startupCalls);
            self::assertSame(1, $command->run(new TestInput(WorkerStartCommand::NAME), $output));
            self::assertSame($expectedFactoryCalls, $factoryCalls);
            self::assertSame(0, $startupCalls);
            self::assertSame(
                [['code' => $expectedCode, 'message' => $expectedReason]],
                $output->errors,
            );
            self::assertSame([], $output->json);
        }
    }
}
