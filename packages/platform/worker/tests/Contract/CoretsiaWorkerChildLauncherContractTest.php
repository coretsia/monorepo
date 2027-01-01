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

use Coretsia\Platform\Worker\Tests\Support\PackageTestCase;

final class CoretsiaWorkerChildLauncherContractTest extends PackageTestCase
{
    public function testLauncherUsesTokenizedTcpReadinessAfterPreflightAndNoDirectOutput(): void
    {
        $source = self::source('bin/coretsia-worker');
        foreach (
            [
                'readiness_port',
                'readiness_token',
                'assertReady',
                "\$args['index']",
                'coretsia_worker_child_signal_ready',
                "\$driver !== 'pcntl' && \$driver !== 'proc'",
                "\$args['driver'] !== \$spec->driver()",
                "\$artifactRoot = coretsia_worker_child_resolve_relative_path(\$applicationRoot, \$args['artifact_root']);",
                '$container = coretsia_worker_child_boot_container($applicationRoot, $artifactRoot);',
                'new ArtifactRuntimeInput($applicationRoot, $artifactRoot)',
            ] as $required
        ) {
            self::assertStringContainsString($required, $source);
        }
        foreach (
            [
                'readiness_fd',
                'STDOUT',
                'STDERR',
                'fwrite(STDERR',
                'echo ',
                'print ',
            ] as $forbidden
        ) {
            self::assertStringNotContainsString($forbidden, $source);
        }
    }

    public function testLauncherUsesWorkerOwnedEntrypointGuardBeforeApplicationWorkerResolution(): void
    {
        $source = self::source('bin/coretsia-worker');

        self::assertStringContainsString(
            'WorkerRuntimeEntrypointGuard::class',
            $source,
        );
        self::assertStringNotContainsString(
            'Runtime\\Entrypoint\\RuntimeEntrypointGuard',
            $source,
        );
        self::assertStringNotContainsString(
            'platform.http',
            $source,
        );

        $previous = -1;

        foreach (
            [
                'coretsia_worker_child_service($container, ModulePlan::class)',
                'coretsia_worker_child_service($container, WorkerRuntimeEntrypointGuard::class)',
                '$guard->assertWorkerTargetAllowed($modulePlan);',
                'coretsia_worker_child_service($container, WorkerPoolSpec::class)',
                'coretsia_worker_child_assert_args_match_spec($args, $spec);',
                'coretsia_worker_child_service($container, ConfigRepositoryInterface::class)',
                '$guard->assertEntrypointAllowed($config, $modulePlan, $spec);',
                'coretsia_worker_child_service($container, ApplicationWorker::class)',
            ] as $operation
        ) {
            $position = \strpos($source, $operation);

            self::assertIsInt($position);
            self::assertGreaterThan($previous, $position, $operation);

            $previous = $position;
        }

        self::assertStringContainsString(
            <<<'PHP'
    coretsia_worker_child_assert_runtime_entrypoint_allowed(
        static function () use ($guard, $modulePlan): void {
            $guard->assertWorkerTargetAllowed($modulePlan);
        },
    );
PHP,
            $source,
        );

        self::assertStringContainsString(
            <<<'PHP'
    coretsia_worker_child_assert_runtime_entrypoint_allowed(
        static function () use ($guard, $config, $modulePlan, $spec): void {
            $guard->assertEntrypointAllowed($config, $modulePlan, $spec);
        },
    );
PHP,
            $source,
        );

        self::assertStringNotContainsString(
            'WorkerRuntimeDriverContributions',
            $source,
        );
        self::assertStringNotContainsString(
            'RuntimeDriverResolver',
            $source,
        );
    }

    public function testLauncherKeepsKernelMatrixAndWorkerEntrypointFailureReasonsDistinct(): void
    {
        $source = self::source('bin/coretsia-worker');

        foreach (
            [
                'RuntimeDriverConflictException|RuntimeDriverInvalidConfigException',
                "coretsia_worker_child_throw('runtime-driver-incompatible')",
                'catch (WorkerStartFailedException $exception)',
                'WorkerStartFailedException::REASON_TARGET_INVALID',
                'WorkerStartFailedException::REASON_MODULE_NOT_ENABLED',
                "coretsia_worker_child_throw('runtime-entrypoint-incompatible')",
                "coretsia_worker_child_throw('runtime-entrypoint-guard-failed')",
            ] as $required
        ) {
            self::assertStringContainsString($required, $source);
        }

        self::assertStringContainsString(
            <<<'PHP'
    } catch (RuntimeDriverConflictException|RuntimeDriverInvalidConfigException) {
        coretsia_worker_child_throw('runtime-driver-incompatible');
    } catch (WorkerStartFailedException $exception) {
        if (
            \in_array(
                $exception->reason(),
                [
                    WorkerStartFailedException::REASON_TARGET_INVALID,
                    WorkerStartFailedException::REASON_MODULE_NOT_ENABLED,
                ],
                true,
            )
        ) {
            coretsia_worker_child_throw('runtime-entrypoint-incompatible');
        }

        coretsia_worker_child_throw('runtime-entrypoint-guard-failed');
    } catch (CoretsiaWorkerChildBootFailure $exception) {
        throw $exception;
    } catch (\Throwable) {
        coretsia_worker_child_throw('runtime-entrypoint-guard-failed');
    }
PHP,
            $source,
        );

        $matrixCatch = \strpos(
            $source,
            'catch (RuntimeDriverConflictException|RuntimeDriverInvalidConfigException)',
        );
        $workerCatch = \strpos(
            $source,
            'catch (WorkerStartFailedException $exception)',
        );

        self::assertIsInt($matrixCatch);
        self::assertIsInt($workerCatch);
        self::assertLessThan(
            $workerCatch,
            $matrixCatch,
            'Kernel matrix failures must be mapped before Worker-owned entrypoint failures.',
        );
    }
}
