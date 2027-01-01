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

use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsRequest;
use Coretsia\Contracts\Worker\WorkerTaskType;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Boot\ArtifactRuntimeBooter;
use Coretsia\Kernel\Boot\ArtifactRuntimeInput;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Worker\Communication\WorkerChildReadinessChannel;
use Coretsia\Platform\Worker\Process\WorkerChildCommandBuilder;
use Coretsia\Platform\Worker\Runtime\WorkerPoolSpec;
use Coretsia\Platform\Worker\Tests\Support\PackageTestCase;
use Coretsia\Platform\Worker\Tests\Support\RecordingWorkerTask;
use Coretsia\Platform\Worker\Tests\Support\RecordingWorkerTaskSource;
use Coretsia\Platform\Worker\Tests\Support\WorkerArtifactPipelineTestSupport;

final class CoretsiaWorkerChildBootsCurrentGenerationTest extends PackageTestCase
{
    public function testLauncherBootsGeneratedArtifactsBeforePublishingReadiness(): void
    {
        $source = self::source('bin/coretsia-worker');
        $main = \strstr(
            $source,
            'try {' . "\n" . '    $cwd',
        );
        self::assertIsString($main);

        $previous = -1;

        foreach (
            [
                '$artifactRoot = coretsia_worker_child_resolve_relative_path($applicationRoot, $args[\'artifact_root\']);',
                '$container = coretsia_worker_child_boot_container($applicationRoot, $artifactRoot);',
                'coretsia_worker_child_service($container, ModulePlan::class)',
                'coretsia_worker_child_service($container, WorkerRuntimeEntrypointGuard::class)',
                '$guard->assertWorkerTargetAllowed($modulePlan);',
                'coretsia_worker_child_service($container, WorkerPoolSpec::class)',
                'coretsia_worker_child_assert_args_match_spec($args, $spec);',
                '$guard->assertEntrypointAllowed($config, $modulePlan, $spec);',
                'coretsia_worker_child_service($container, ApplicationWorker::class)',
                '$worker->assertReady',
                'coretsia_worker_child_signal_ready',
                '$worker->run',
            ] as $operation
        ) {
            $position = \strpos($main, $operation);

            self::assertIsInt($position);
            self::assertGreaterThan($previous, $position, $operation);

            $previous = $position;
        }

        self::assertSame(
            2,
            \substr_count(
                $main,
                'coretsia_worker_child_assert_runtime_entrypoint_allowed(',
            ),
        );
        self::assertStringContainsString(
            "\$args['index']",
            $main,
        );
    }

    public function testChildAcceptsWorkerGenerationAndRejectsConsoleGenerationWithWorkerModule(): void
    {
        $applicationRoot = $this->temporaryDirectory('worker-child-generation-e2e');
        $preset = 'worker-child-generation-e2e';
        $artifactCacheDir = 'var/child-cache';

        WorkerArtifactPipelineTestSupport::writePhpReturn(
            $applicationRoot . '/config/app.php',
            [
                'appEnv' => 'test',
                'activeTargets' => ['console', 'worker'],
                'preset' => $preset,
                'artifactsCacheDir' => $artifactCacheDir,
                'moduleOverrides' => [
                    'console' => [
                        'include' => ['platform.worker'],
                    ],
                ],
            ],
        );

        WorkerArtifactPipelineTestSupport::writePhpReturn(
            $applicationRoot . '/config/modes/' . $preset . '.php',
            [
                'schemaVersion' => 1,
                'name' => $preset,
                'description' => 'Worker child target admission acceptance mode.',
                'required' => [
                    'core.foundation',
                    'core.kernel',
                ],
                'modules' => [],
                'targetModules' => [
                    'api' => [],
                    'console' => [],
                    'web' => [],
                    'worker' => ['platform.worker'],
                ],
                'featureBundles' => [],
                'metadata' => [],
            ],
        );

        WorkerArtifactPipelineTestSupport::writePhpReturn(
            $applicationRoot . '/config/worker.php',
            [
                'workers' => 1,
                'max_requests' => 1,
                'driver' => 'proc',
                'control' => [
                    'transport' => 'tcp',
                ],
            ],
        );

        WorkerArtifactPipelineTestSupport::writePhpReturn(
            $applicationRoot . '/apps/providers.php',
            [
                'console' => [CoretsiaWorkerChildQueueFixtureProvider::class],
                'worker' => [CoretsiaWorkerChildQueueFixtureProvider::class],
            ],
        );

        self::assertTrue(\mkdir($applicationRoot . '/vendor'));

        $autoload = "<?php\n\ndeclare(strict_types=1);\n\n";

        foreach (
            [
                self::repoRoot() . '/vendor/autoload.php',
                self::packageRoot() . '/tests/Support/PackageTestCase.php',
                self::packageRoot() . '/tests/Support/RecordingWorkerTask.php',
                self::packageRoot() . '/tests/Support/RecordingWorkerTaskSource.php',
                __FILE__,
            ] as $file
        ) {
            self::assertFileExists($file);

            $autoload .= 'require_once ' . \var_export($file, true) . ";\n";
        }

        self::assertSame(
            \strlen($autoload),
            \file_put_contents(
                $applicationRoot . '/vendor/autoload.php',
                $autoload,
            ),
        );

        $host = new KernelOpsHostBooter()->boot(
            new KernelOpsHostInput($applicationRoot),
        );
        $ops = $host->get(KernelOpsInterface::class);

        self::assertInstanceOf(KernelOpsInterface::class, $ops);

        foreach (['worker', 'console'] as $app) {
            $request = new KernelOpsRequest($app);
            $compiled = $ops->compileConfig($request);

            self::assertSame('success', $compiled->outcome());
            self::assertSame($app, $compiled->appTarget());

            $verified = $ops->verifyCache($request);

            self::assertSame('success', $verified->outcome());
            self::assertSame('clean', $verified->data()['state'] ?? null);
            self::assertSame(
                $compiled->data()['generation_id'] ?? null,
                $verified->data()['current_generation_id'] ?? null,
            );
        }

        foreach (['worker', 'console'] as $app) {
            $artifactRoot = $applicationRoot . '/' . $artifactCacheDir . '/' . $app;
            $container = new ArtifactRuntimeBooter()->boot(
                new ArtifactRuntimeInput($applicationRoot, $artifactRoot),
            );

            $plan = $container->get(ModulePlan::class);
            $spec = $container->get(WorkerPoolSpec::class);
            $builder = $container->get(WorkerChildCommandBuilder::class);

            self::assertInstanceOf(ModulePlan::class, $plan);
            self::assertSame($app, $plan->app());
            self::assertTrue($plan->hasEnabledModule('platform.worker'));

            self::assertInstanceOf(WorkerPoolSpec::class, $spec);
            self::assertInstanceOf(WorkerChildCommandBuilder::class, $builder);

            $endpoint = new WorkerChildReadinessChannel()->createProcessEndpoint();

            try {
                $command = $builder->build(
                    baseCommand: [
                        \PHP_BINARY,
                        self::packageRoot() . '/bin/coretsia-worker',
                    ],
                    spec: $spec,
                    workerIndex: 0,
                    readinessEndpoint: $endpoint,
                );

                self::assertContains(
                    '--coretsia-worker-artifact-root=' . $artifactCacheDir . '/' . $app,
                    $command,
                );

                $started = self::startProcess(
                    command: $command,
                    workingDirectory: $applicationRoot,
                );
                $finished = self::finishProcess(
                    $started['process'],
                    $started['pipes'],
                );

                self::assertSame('', $finished['stdout']);
                self::assertSame('', $finished['stderr']);

                $connection = @\stream_socket_accept(
                    $endpoint->streamResource(),
                    0,
                );

                if ($app === 'console') {
                    if (\is_resource($connection)) {
                        \fclose($connection);
                    }

                    self::assertSame(1, $finished['exit_code']);
                    self::assertFalse($connection);

                    continue;
                }

                self::assertSame(0, $finished['exit_code']);
                self::assertIsResource($connection);

                try {
                    self::assertTrue(\stream_set_timeout($connection, 5));
                    self::assertSame(
                        $endpoint->expectedFrame(),
                        \stream_get_contents($connection),
                    );
                } finally {
                    \fclose($connection);
                }
            } finally {
                $endpoint->close();
            }
        }
    }
}

final class CoretsiaWorkerChildQueueFixtureProvider implements ContainerDefinitionProviderInterface
{
    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        $definitions
            ->classMethodFactory(
                RecordingWorkerTaskSource::class,
                self::class,
                'queueTaskSource',
            )
            ->tag(
                ReservedTags::WORKER_TASK_SOURCE,
                RecordingWorkerTaskSource::class,
                priority: 0,
                meta: [
                    'task_type' => WorkerTaskType::Queue->value,
                ],
            );
    }

    public static function queueTaskSource(): RecordingWorkerTaskSource
    {
        $source = new RecordingWorkerTaskSource();
        $source->tasks = [new RecordingWorkerTask('completed')];

        return $source;
    }
}
