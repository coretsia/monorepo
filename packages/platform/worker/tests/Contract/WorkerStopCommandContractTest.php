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

use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Worker\Communication\WorkerControlClient;
use Coretsia\Platform\Worker\Console\WorkerHealthCommand;
use Coretsia\Platform\Worker\Console\WorkerStatusCommand;
use Coretsia\Platform\Worker\Console\WorkerStopCommand;
use Coretsia\Platform\Worker\Internal\WorkerCommandTargetResolverInterface;
use Coretsia\Platform\Worker\Internal\WorkerControlClientInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorResolverInterface;
use Coretsia\Platform\Worker\Provider\WorkerLifecycleConsoleServiceProvider;
use Coretsia\Platform\Worker\Runtime\WorkerPoolSpec;
use Coretsia\Platform\Worker\Runtime\WorkerPoolState;
use Coretsia\Platform\Worker\Runtime\WorkerPoolStatus;
use Coretsia\Platform\Worker\Tests\Support\RecordingControlClient;
use Coretsia\Platform\Worker\Tests\Support\RecordingLogger;
use Coretsia\Platform\Worker\Tests\Support\RecordingMeter;
use Coretsia\Platform\Worker\Tests\Support\RecordingOutput;
use Coretsia\Platform\Worker\Tests\Support\RecordingTracer;
use Coretsia\Platform\Worker\Tests\Support\SupervisorIntegrationTestCase;
use Coretsia\Platform\Worker\Tests\Support\TestInput;
use Psr\Log\LoggerInterface;

final class WorkerStopCommandContractTest extends SupervisorIntegrationTestCase
{
    public function testStopDelegatesToClientAndReturnsOnlyAfterTerminalState(): void
    {
        $client = new RecordingControlClient();
        $client->stopState = self::state(
            WorkerPoolStatus::STOPPING,
            0,
        );
        $output = new RecordingOutput();
        $command = new WorkerStopCommand(
            client: $client,
        );

        self::assertSame(
            0,
            $command->run(
                new TestInput(WorkerStopCommand::NAME),
                $output,
            ),
        );
        self::assertSame(1, $client->stopCalls);
        self::assertSame('stopped', $output->json[0]['status']);
        self::assertSame(1234, $output->json[0]['pid']);
        self::assertSame([], $output->errors);
        self::assertSame(0, $client->statusCalls);
        self::assertSame(0, $client->healthCalls);
        self::assertSame([], WorkerStopCommand::ARGUMENTS);
        self::assertSame([], WorkerStopCommand::OPTIONS);
        self::assertSame(
            ['kind' => 'project', 'targets' => [], 'selector' => null],
            WorkerStopCommand::SCOPE,
        );

        $source = \file_get_contents(
            \dirname(__DIR__, 2) . '/src/Console/WorkerStopCommand.php',
        );
        self::assertIsString($source);
        $codeOnly = \preg_replace(
            '/\/\*.*?\*\/|\/\/[^\n]*/s',
            '',
            $source,
        ) ?? $source;

        foreach (
            [
                'ConfigRepositoryInterface',
                'WorkerServiceFactory',
                'WorkerPoolSpec',
                'ModulePlan',
                'RuntimePathContext',
                'RuntimeDiagnosticsInput',
                'WorkerCommandTargetResolver',
                'WorkerRuntimeEntrypointGuard',
                'WorkerSupervisor',
                'WorkerLifecycleLocatorStore',
            ] as $forbidden
        ) {
            self::assertStringNotContainsString($forbidden, $codeOnly);
        }
    }

    public function testActiveWorkerLifecycleUsesSharedControlWithoutStartupResources(): void
    {
        ['root' => $root, 'harness' => $harness] = $this->newHarness();
        $start = $harness->startAndWaitForSummary();

        $harness->replaceWorkerConfig([
            'workers' => 0,
            'driver' => 'invalid',
        ]);

        self::assertFileExists($harness->locatorPath());
        self::assertDirectoryDoesNotExist($root . '/var/cache');

        $definitions = new ContainerDefinitionBuilder();
        new WorkerLifecycleConsoleServiceProvider()->define(
            $definitions,
            new ContainerDefinitionContext([]),
        );
        $definitionSet = $definitions->build();

        $required = [
            RuntimePathContext::class,
            TracerPortInterface::class,
            MeterPortInterface::class,
            LoggerInterface::class,
            Stopwatch::class,
            WorkerControlClientInterface::class,
        ];
        \sort($required, \SORT_STRING);
        self::assertSame($required, $definitionSet->requiredServiceIds());

        $builder = new ContainerBuilder();
        $builder
            ->instance(
                RuntimePathContext::class,
                new RuntimePathContext($root, $root . '/var/cache/console'),
            )
            ->instance(TracerPortInterface::class, new RecordingTracer())
            ->instance(MeterPortInterface::class, new RecordingMeter())
            ->instance(LoggerInterface::class, new RecordingLogger())
            ->instance(Stopwatch::class, new Stopwatch())
            ->applyDefinitions($definitionSet);

        $container = $builder->build();

        $startupServices = [
            ConfigRepositoryInterface::class,
            ModulePlan::class,
            RuntimeDiagnosticsInput::class,
            WorkerPoolSpec::class,
            WorkerCommandTargetResolverInterface::class,
            WorkerSupervisorInterface::class,
            WorkerSupervisorResolverInterface::class,
        ];

        foreach ($startupServices as $id) {
            self::assertNotContains($id, $container->serviceIds());
        }

        $client = $container->get(WorkerControlClientInterface::class);
        self::assertInstanceOf(WorkerControlClient::class, $client);
        self::assertSame($client, $container->get(WorkerControlClient::class));

        foreach (
            [
                WorkerStatusCommand::class => 'running',
                WorkerHealthCommand::class => 'healthy',
                WorkerStopCommand::class => 'stopped',
            ] as $class => $status
        ) {
            self::assertContains($class, $container->serviceIds());
            $command = $container->get($class);
            self::assertInstanceOf($class, $command);
            self::assertSame(
                $client,
                new \ReflectionProperty($class, 'client')->getValue($command),
            );

            $output = new RecordingOutput();
            self::assertSame(
                0,
                $command->run(new TestInput($class::NAME), $output),
            );
            self::assertSame([], $output->errors);
            self::assertCount(1, $output->json);
            self::assertSame($status, $output->json[0]['status']);
            self::assertSame($start['pid'], $output->json[0]['pid']);
            self::assertSame(
                $start['endpoint_hash'],
                $output->json[0]['endpoint_hash'],
            );
            self::assertSame(
                $start['worker_count'],
                $output->json[0]['worker_count'],
            );

            foreach ($startupServices as $id) {
                self::assertNotContains($id, $container->serviceIds());
            }
        }

        $finished = $harness->finishStart();
        self::assertSame(0, $finished['exit_code'], $finished['stderr']);
        self::assertLoggedChildrenExited($harness);
        self::assertRuntimeArtifactsCleaned($harness);
        self::assertDirectoryDoesNotExist($root . '/var/cache');
    }

    private static function state(
        WorkerPoolStatus $status = WorkerPoolStatus::RUNNING,
        int $ready = 2,
    ): WorkerPoolState {
        return new WorkerPoolState(
            pid: 1234,
            status: $status,
            workerCount: 2,
            readyWorkerCount: $ready,
            driverRequested: 'auto',
            driver: 'pcntl',
            controlTransportRequested: 'auto',
            controlTransport: 'unix',
            endpointHash: \str_repeat('a', 64),
        );
    }
}
