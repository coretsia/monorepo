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

use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Kernel\Config\ArrayConfigRepository;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanEntry;
use Coretsia\Kernel\Runtime\Driver\RuntimeDriverResolver;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorInterface;
use Coretsia\Platform\Worker\Provider\WorkerServiceFactory;
use Coretsia\Platform\Worker\Runtime\WorkerPoolSpec;
use Coretsia\Platform\Worker\Runtime\WorkerPoolState;
use Coretsia\Platform\Worker\Runtime\WorkerPoolStatus;
use Coretsia\Platform\Worker\Runtime\WorkerRuntimeEntrypointGuard;
use Coretsia\Platform\Worker\Tests\Support\RecordingCommandTargetResolver;
use Coretsia\Platform\Worker\Tests\Support\RecordingOutput;
use Coretsia\Platform\Worker\Tests\Support\RecordingSupervisorResolver;
use Coretsia\Platform\Worker\Tests\Support\TestInput;
use PHPUnit\Framework\TestCase;

final class WorkerStartCommandContractTest extends TestCase
{
    public function testForegroundCommandEmitsRunningSummaryAndReturnsSupervisorExitCode(): void
    {
        $supervisor = new class () implements WorkerSupervisorInterface {
            public ?WorkerPoolSpec $receivedSpec = null;

            public function run(
                WorkerPoolSpec $spec,
                \Closure $onReady,
            ): int {
                $this->receivedSpec = $spec;

                $onReady(
                    new WorkerPoolState(
                        pid: 123,
                        status: WorkerPoolStatus::RUNNING,
                        workerCount: 1,
                        readyWorkerCount: 1,
                        driverRequested: 'pcntl',
                        driver: 'pcntl',
                        controlTransportRequested: 'unix',
                        controlTransport: 'unix',
                        endpointHash: \str_repeat('a', 64),
                    ),
                );

                return 7;
            }
        };
        $resolver = new RecordingSupervisorResolver($supervisor);
        $targetResolver = new RecordingCommandTargetResolver(
            config: self::config(['max_requests' => 17]),
            modulePlan: self::plan(true),
            runtimeEntrypointGuard: new WorkerRuntimeEntrypointGuard(
                new RuntimeDriverResolver(),
            ),
            factory: new WorkerServiceFactory(),
            supervisorResolver: $resolver,
        );
        $command = new WorkerStartCommand($targetResolver);
        $output = new RecordingOutput();

        self::assertSame([], $targetResolver->events);
        self::assertSame(0, $resolver->calls);
        self::assertSame([], WorkerStartCommand::ARGUMENTS);
        self::assertSame([], WorkerStartCommand::OPTIONS);
        self::assertSame(
            ['kind' => 'target', 'targets' => [['app' => 'worker']], 'selector' => null],
            WorkerStartCommand::SCOPE,
        );

        self::assertSame(
            7,
            $command->run(
                new TestInput(WorkerStartCommand::NAME),
                $output,
            ),
        );
        self::assertSame(['resolve', 'factory', 'supervisor-resolver'], $targetResolver->events);
        self::assertSame(1, $targetResolver->calls);
        self::assertSame(1, $targetResolver->factoryCalls);
        self::assertSame(1, $targetResolver->supervisorResolverCalls);
        self::assertSame(1, $resolver->calls);
        self::assertInstanceOf(WorkerPoolSpec::class, $supervisor->receivedSpec);
        self::assertSame(1, $supervisor->receivedSpec->workers());
        self::assertSame(17, $supervisor->receivedSpec->maxRequests());
        self::assertSame('pcntl', $supervisor->receivedSpec->driver());
        self::assertSame('unix', $supervisor->receivedSpec->controlTransport());
        self::assertSame([], $output->errors);
        self::assertSame('running', $output->json[0]['status']);
        self::assertSame(1, $output->json[0]['ready_worker_count']);
    }

    public function testMissingWorkerModuleFailsBeforeLazySupervisorResolution(): void
    {
        self::assertRejectedBeforeSupervisor(
            plan: self::plan(false),
            config: self::config(['workers' => 0]),
            input: new TestInput(WorkerStartCommand::NAME),
            expectedCode: 'CORETSIA_WORKER_START_FAILED',
            expectedReason: 'worker-module-not-enabled',
            expectedEvents: ['resolve'],
        );
    }

    public function testWrongTargetFailsBeforeFactoryAccess(): void
    {
        foreach (['console', 'web', 'api'] as $app) {
            self::assertRejectedBeforeSupervisor(
                plan: self::plan(true, $app),
                config: self::config(['workers' => 0]),
                input: new TestInput(WorkerStartCommand::NAME),
                expectedCode: 'CORETSIA_WORKER_START_FAILED',
                expectedReason: 'worker-target-invalid',
                expectedEvents: ['resolve'],
            );
        }
    }

    public function testInvalidInputDoesNotResolveTargetHost(): void
    {
        foreach (
            [
                [new TestInput('worker:status'), 'worker-command-name-invalid'],
                [new TestInput(WorkerStartCommand::NAME, ['worker']), 'worker-start-arguments-not-supported'],
                [
                    new TestInput(WorkerStartCommand::NAME, options: ['target' => 'worker']),
                    'worker-start-options-not-supported',
                ],
            ] as [$input, $reason]
        ) {
            self::assertRejectedBeforeSupervisor(
                plan: self::plan(true),
                config: self::config(),
                input: $input,
                expectedCode: 'CORETSIA_WORKER_COMMAND_INVALID',
                expectedReason: $reason,
                expectedEvents: [],
            );
        }
    }

    public function testIncompatibleDriverFailsAfterPoolSpecBeforeSupervisorResolution(): void
    {
        self::assertRejectedBeforeSupervisor(
            plan: self::plan(true),
            config: self::config(['task_type' => 'http'], 'http.roadrunner'),
            input: new TestInput(WorkerStartCommand::NAME),
            expectedCode: 'CORETSIA_RUNTIME_DRIVER_MATRIX_CONFLICT',
            expectedReason: 'worker-http-conflicts-with-http-driver',
            expectedEvents: ['resolve', 'factory'],
        );
    }

    public function testInvalidPoolSpecPreservesWorkerLifecycleFailureBeforeSupervisorResolution(): void
    {
        foreach (
            [
                ['workers' => 0],
                ['socket_path' => 'var/private/collision', 'state_path' => 'var/private/collision'],
            ] as $overrides
        ) {
            self::assertRejectedBeforeSupervisor(
                plan: self::plan(true),
                config: self::config($overrides, 'invalid-http-driver'),
                input: new TestInput(WorkerStartCommand::NAME),
                expectedCode: 'CORETSIA_WORKER_LIFECYCLE_FAILED',
                expectedReason: 'worker-invalid-state',
                expectedEvents: ['resolve', 'factory'],
            );
        }
    }

    /** @param list<string> $expectedEvents */
    private static function assertRejectedBeforeSupervisor(
        ModulePlan $plan,
        ArrayConfigRepository $config,
        TestInput $input,
        string $expectedCode,
        string $expectedReason,
        array $expectedEvents,
    ): void {
        $supervisor = new class () implements WorkerSupervisorInterface {
            public function run(
                WorkerPoolSpec $spec,
                \Closure $onReady,
            ): int {
                throw new \LogicException('must-not-run');
            }
        };
        $resolver = new RecordingSupervisorResolver($supervisor);
        $targetResolver = new RecordingCommandTargetResolver(
            config: $config,
            modulePlan: $plan,
            runtimeEntrypointGuard: new WorkerRuntimeEntrypointGuard(
                new RuntimeDriverResolver(),
            ),
            factory: new WorkerServiceFactory(),
            supervisorResolver: $resolver,
        );
        $command = new WorkerStartCommand($targetResolver);
        $output = new RecordingOutput();

        self::assertSame([], $targetResolver->events);
        self::assertSame(1, $command->run($input, $output));
        self::assertSame($expectedEvents, $targetResolver->events);
        self::assertSame(0, $targetResolver->supervisorResolverCalls);
        self::assertSame(0, $resolver->calls);
        self::assertSame(
            [['code' => $expectedCode, 'message' => $expectedReason]],
            $output->errors,
        );
        self::assertSame([], $output->json);
        self::assertSame([], $output->texts);
    }

    /** @param array<string, mixed> $overrides */
    private static function config(array $overrides = [], string $httpDriver = 'http.classic'): ArrayConfigRepository
    {
        $worker = require \dirname(__DIR__, 2) . '/config/worker.php';
        $worker['workers'] = 1;
        $worker['driver'] = 'pcntl';
        $worker['control']['transport'] = 'unix';

        return new ArrayConfigRepository([
            'kernel' => [
                'runtime' => [
                    'http_driver' => $httpDriver,
                ],
            ],
            'worker' => \array_replace($worker, $overrides),
        ], []);
    }

    private static function plan(bool $withWorker, string $app = 'worker'): ModulePlan
    {
        $ids = $withWorker
            ? [ModuleId::fromString('platform.worker')]
            : [ModuleId::fromString('core.kernel')];

        return new ModulePlan(
            app: $app,
            enabled: $ids,
            excluded: [],
            topologicalOrder: $ids,
            modules: \array_map(
                static fn (ModuleId $id): ModulePlanEntry => new ModulePlanEntry(
                    moduleId: $id,
                    composerName: $id->value() === 'platform.worker'
                        ? 'coretsia/platform-worker'
                        : 'coretsia/core-kernel',
                ),
                $ids,
            ),
        );
    }
}
