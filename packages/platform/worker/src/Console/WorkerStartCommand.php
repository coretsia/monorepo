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

namespace Coretsia\Platform\Worker\Console;

use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Contracts\Cli\Output\OutputInterface;
use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Kernel\Ops\Exception\KernelOpsFailedException;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Runtime\Exception\RuntimeDriverConflictException;
use Coretsia\Kernel\Runtime\Exception\RuntimeDriverInvalidConfigException;
use Coretsia\Platform\Worker\Exception\WorkerException;
use Coretsia\Platform\Worker\Exception\WorkerStartFailedException;
use Coretsia\Platform\Worker\Internal\WorkerCommandTargetResolverInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorResolverInterface;
use Coretsia\Platform\Worker\Provider\WorkerServiceFactory;
use Coretsia\Platform\Worker\Runtime\WorkerPoolState;
use Coretsia\Platform\Worker\Runtime\WorkerRuntimeEntrypointGuard;

/**
 * Starts the configured worker pool.
 *
 * This command is package-local and contracts-only:
 *
 * - it implements the core/contracts CLI command port;
 * - it consumes parsed InputInterface accessors;
 * - it writes only through OutputInterface;
 * - it does not depend on platform/cli;
 * - it does not require full binary/catalog dispatch.
 *
 * The Worker source host is resolved only after command input validation.
 * Target and module participation are checked before WorkerPoolSpec construction.
 * Runtime entrypoint compatibility is checked before the foreground
 * WorkerSupervisor is resolved. The supervisor remains lazy so resolving this
 * command from the container cannot construct process drivers, ApplicationWorker,
 * WorkerTaskSourceInterface, or lifecycle resources before the command run
 * path has enforced the required ordering.
 *
 * Kernel source-host and runtime-driver matrix failures preserve their
 * Kernel-owned error code and reason token.
 *
 * Worker-owned entrypoint precondition failures preserve their Worker-owned
 * error code and reason token.
 *
 * The command does not translate either failure domain into the other.
 *
 * This class must not:
 *
 * - resolve or instantiate task-source services directly;
 * - fork;
 * - call proc_open();
 * - open sockets;
 * - write pid/state/socket/stop files;
 * - write ContextStore values;
 * - write stdout/stderr directly;
 * - expose raw config values, raw endpoints, absolute paths, env values,
 *   payloads, headers, tokens, or throwable messages.
 */
final readonly class WorkerStartCommand implements CommandInterface
{
    public const string NAME = 'worker:start';
    public const string SUMMARY = 'Start the configured worker pool.';
    public const string GROUP = 'worker';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [];
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [['app' => 'worker']],
        'selector' => null,
    ];

    private const string ERROR_CODE_INVALID = 'CORETSIA_WORKER_COMMAND_INVALID';
    private const string ERROR_CODE_FAILED = 'CORETSIA_WORKER_START_FAILED';

    public function __construct(
        private WorkerCommandTargetResolverInterface $targetResolver,
    ) {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function run(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        if (!$this->validInput($input, $output)) {
            return 1;
        }
        try {
            $container = $this->targetResolver->resolve();

            $modulePlan = $container->get(ModulePlan::class);
            $runtimeEntrypointGuard = $container->get(WorkerRuntimeEntrypointGuard::class);

            if (
                !$modulePlan instanceof ModulePlan
                || !$runtimeEntrypointGuard instanceof WorkerRuntimeEntrypointGuard
            ) {
                throw WorkerStartFailedException::startFailed();
            }

            $runtimeEntrypointGuard->assertWorkerTargetAllowed($modulePlan);

            $config = $container->get(ConfigRepositoryInterface::class);
            $factory = $container->get(WorkerServiceFactory::class);

            if (
                !$config instanceof ConfigRepositoryInterface
                || !$factory instanceof WorkerServiceFactory
            ) {
                throw WorkerStartFailedException::startFailed();
            }

            $spec = $factory->workerPoolSpec($config);
            $runtimeEntrypointGuard->assertEntrypointAllowed(
                config: $config,
                modulePlan: $modulePlan,
                spec: $spec,
            );

            $supervisorResolver = $container->get(WorkerSupervisorResolverInterface::class);
            if (!$supervisorResolver instanceof WorkerSupervisorResolverInterface) {
                throw WorkerStartFailedException::startFailed();
            }

            return $supervisorResolver->resolve()->run(
                $spec,
                static function (WorkerPoolState $state) use ($output): void {
                    $output->json(self::summary($state));
                },
            );
        } catch (
            KernelOpsFailedException
            |RuntimeDriverConflictException
            |RuntimeDriverInvalidConfigException $exception
        ) {
            $output->error($exception->errorCode(), $exception->reason());
        } catch (WorkerException $exception) {
            $output->error($exception->errorCode(), $exception->reason());
        } catch (\Throwable) {
            $output->error(self::ERROR_CODE_FAILED, 'worker-start-failed');
        }
        return 1;
    }

    private function validInput(
        InputInterface $input,
        OutputInterface $output,
    ): bool {
        if ($input->commandName() !== self::NAME) {
            $output->error(self::ERROR_CODE_INVALID, 'worker-command-name-invalid');
            return false;
        }
        if ($input->arguments() !== []) {
            $output->error(self::ERROR_CODE_INVALID, 'worker-start-arguments-not-supported');
            return false;
        }
        if ($input->options() !== []) {
            $output->error(self::ERROR_CODE_INVALID, 'worker-start-options-not-supported');
            return false;
        }
        return true;
    }

    /** @return array<string, int|string> */
    private static function summary(WorkerPoolState $state): array
    {
        return [
            'status' => $state->status()->value,
            'pid' => $state->pid(),
            'worker_count' => $state->workerCount(),
            'ready_worker_count' => $state->readyWorkerCount(),
            'driver' => $state->driver(),
            'control_transport' => $state->controlTransport(),
            'endpoint_hash' => $state->endpointHash(),
        ];
    }
}
