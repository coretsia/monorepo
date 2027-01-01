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

use Composer\InstalledVersions;
use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Kernel\Ops\Exception\KernelOpsFailedException;
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsRequest;
use Coretsia\Contracts\Worker\WorkerTaskSourceInterface;
use Coretsia\Contracts\Worker\WorkerTaskType;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Exception\ContainerException;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Module\Exception\ModuleRequiredMissingException;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Worker\Communication\WorkerChildReadinessChannel;
use Coretsia\Platform\Worker\Communication\WorkerControlServer;
use Coretsia\Platform\Worker\Console\WorkerCommandTargetResolver;
use Coretsia\Platform\Worker\Console\WorkerHealthCommand;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Console\WorkerStatusCommand;
use Coretsia\Platform\Worker\Console\WorkerStopCommand;
use Coretsia\Platform\Worker\Exception\WorkerLifecycleFailedException;
use Coretsia\Platform\Worker\Exception\WorkerStartFailedException;
use Coretsia\Platform\Worker\Internal\WorkerCommandTargetResolverInterface;
use Coretsia\Platform\Worker\Internal\WorkerProcessDriverResolverInterface;
use Coretsia\Platform\Worker\Internal\WorkerProcessGuardianInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorResolverInterface;
use Coretsia\Platform\Worker\Process\ContainerWorkerProcessDriverResolver;
use Coretsia\Platform\Worker\Process\Driver\PcntlWorkerProcessDriver;
use Coretsia\Platform\Worker\Process\Driver\ProcWorkerProcessDriver;
use Coretsia\Platform\Worker\Process\Guardian\WorkerProcessGuardianClient;
use Coretsia\Platform\Worker\Process\WorkerChildCommandBuilder;
use Coretsia\Platform\Worker\Provider\WorkerServiceFactory;
use Coretsia\Platform\Worker\Runtime\WorkerLifecycleLocatorStore;
use Coretsia\Platform\Worker\Runtime\WorkerLifecycleLock;
use Coretsia\Platform\Worker\Runtime\WorkerPoolSpec;
use Coretsia\Platform\Worker\Runtime\WorkerPoolState;
use Coretsia\Platform\Worker\Runtime\WorkerPoolStatus;
use Coretsia\Platform\Worker\Runtime\WorkerRuntimeEntrypointGuard;
use Coretsia\Platform\Worker\Supervisor\ContainerWorkerSupervisorResolver;
use Coretsia\Platform\Worker\Supervisor\WorkerSupervisor;
use Coretsia\Platform\Worker\Task\WorkerTaskSourceResolver;
use Coretsia\Platform\Worker\Tests\Fake\FakeWorkerProcessGuardian;
use Coretsia\Platform\Worker\Tests\Support\RecordingOutput;
use Coretsia\Platform\Worker\Tests\Support\RecordingSupervisorResolver;
use Coretsia\Platform\Worker\Tests\Support\RecordingWorkerTaskSource;
use Coretsia\Platform\Worker\Tests\Support\SupervisorIntegrationTestCase;
use Coretsia\Platform\Worker\Tests\Support\TestInput;
use Coretsia\Platform\Worker\Tests\Support\WorkerArtifactPipelineTestSupport;
use Coretsia\Platform\Worker\Worker\ApplicationWorker;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Container\ContainerInterface;

final class WorkerCommandUsesWorkerTargetHostTest extends SupervisorIntegrationTestCase
{
    private const array WORKER_MODULES = [
        'core.foundation',
        'core.kernel',
        'platform.logging',
        'platform.redaction',
        'platform.worker',
    ];

    private const array CONSOLE_MODULES = [
        'core.foundation',
        'core.kernel',
        'platform.cli',
        'platform.errors',
        'platform.logging',
        'platform.redaction',
    ];

    private const array LIFECYCLE_COMMANDS = [
        WorkerStatusCommand::class,
        WorkerHealthCommand::class,
        WorkerStopCommand::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        WorkerTargetHostQueueProvider::$definitions = 0;
        WorkerTargetHostQueueProvider::$sourceConstructions = 0;
    }

    #[DataProvider('consoleCompositionCases')]
    public function testStartupUsesActualWorkerConfigurationProviderPlanAndChildRoot(bool $localWorker): void
    {
        $root = $this->temporaryDirectory('worker-target-start');
        $this->writeProject(
            $root,
            ['worker'],
            $localWorker ? [
                'console' => ['include' => ['platform.worker']],
            ] : [],
        );
        $this->writeWorkerConfig($root, self::startupConfig());
        if ($localWorker) {
            WorkerArtifactPipelineTestSupport::writePhpReturn(
                $root . '/apps/console/config/worker.php',
                ['workers' => 4, 'driver' => 'proc', 'control' => ['transport' => 'tcp']],
            );
        }

        $console = self::console($root);
        $consolePlan = self::plan($console);
        $consoleConfig = self::config($console);
        $consolePaths = self::paths($console);
        self::assertSame('console', $consolePlan->app());
        self::assertSame($localWorker, $consolePlan->hasEnabledModule('platform.worker'));
        self::assertSame(
            $localWorker ? [...self::CONSOLE_MODULES, 'platform.worker'] : self::CONSOLE_MODULES,
            $consolePlan->toArray()['enabled'],
        );
        if ($localWorker) {
            self::assertSame(4, $consoleConfig->get('worker.workers'));
        } else {
            self::assertFalse($consoleConfig->has('worker'));
        }
        self::assertContains(WorkerTargetConsoleMarker::class, $console->serviceIds());
        self::assertNotContains(RecordingWorkerTaskSource::class, $console->serviceIds());
        self::assertSame(self::normalizedRoot($root) . '/var/cache/console', $consolePaths->artifactRoot());
        self::assertFileDoesNotExist($root . '/worker-config-reads');
        self::assertSame(0, WorkerTargetHostQueueProvider::$definitions);
        self::assertSame(0, WorkerTargetHostQueueProvider::$sourceConstructions);

        $catalog = self::catalog($console);
        $descriptor = $catalog->require(WorkerStartCommand::NAME);
        self::assertSame('platform.worker', $descriptor->owner());
        self::assertSame(['worker'], $descriptor->effectiveTargets());
        self::assertSame(WorkerStartCommand::class, $descriptor->serviceId());
        $canonical = self::targetResolver($console);
        self::assertFileDoesNotExist($root . '/worker-config-reads');

        // Substitute only foreground execution. Every target boot, config,
        // guard, spec and child command builder comes from the actual graph.
        $supervisor = $this->createMock(WorkerSupervisorInterface::class);
        $supervisorResolver = new RecordingSupervisorResolver($supervisor);
        $target = new WorkerTargetHostObserver($canonical, $supervisorResolver);
        $output = new RecordingOutput();
        $argv = [];
        $events = [];
        $supervisor->expects(self::once())->method('run')->willReturnCallback(
            static function (WorkerPoolSpec $spec, \Closure $onReady) use (
                $target,
                $output,
                &$argv,
                &$events,
            ): int {
                $worker = $target->host;
                self::assertInstanceOf(Container::class, $worker);
                self::assertSame(1, WorkerTargetHostQueueProvider::$definitions);
                self::assertSame(7, $spec->workers());
                self::assertSame(17, $spec->maxRequests());
                self::assertSame('queue', $spec->taskType());
                self::assertSame('proc', $spec->driver());
                self::assertSame('tcp', $spec->controlTransport());
                self::assertStartupResourcesUnresolved($worker);
                self::assertSame([], $output->json);
                $events[] = 'foreground-enter';

                $builder = $worker->get(WorkerChildCommandBuilder::class);
                $factory = $worker->get(WorkerServiceFactory::class);
                $readiness = $worker->get(WorkerChildReadinessChannel::class);
                self::assertInstanceOf(WorkerChildCommandBuilder::class, $builder);
                self::assertInstanceOf(WorkerServiceFactory::class, $factory);
                self::assertInstanceOf(WorkerChildReadinessChannel::class, $readiness);

                // Capture the actual proc driver's shell-free spawn vector at
                // the guardian boundary, without launching a real child.
                $guardian = new FakeWorkerProcessGuardian();
                $driver = $factory->procWorkerProcessDriver(
                    runtimePaths: self::paths($worker),
                    config: self::config($worker),
                    commandBuilder: $builder,
                    readinessChannel: $readiness,
                    guardian: $guardian,
                    driverAvailable: true,
                );
                self::assertSame('proc', $driver->name());
                self::assertTrue($driver->supports($spec));
                $guardian->claim($spec, $driver->name());
                $child = $driver->spawn($spec, 6);
                try {
                    self::assertCount(1, $guardian->spawns);
                    $spawn = $guardian->spawns[0];
                    self::assertSame(self::paths($worker)->applicationRoot(), $spawn['working_directory']);
                    self::assertSame($spec->startTimeoutMs(), $spawn['timeout_ms']);
                    $argv = $spawn['command'];
                    self::assertSame(
                        $factory->procWorkerCommand(self::config($worker)),
                        \array_slice($argv, 0, 2),
                    );
                } finally {
                    $driver->close($child, 1000);
                    $guardian->release(1000);
                }

                $onReady(
                    new WorkerPoolState(
                        pid: 4242,
                        status: WorkerPoolStatus::RUNNING,
                        workerCount: $spec->workers(),
                        readyWorkerCount: $spec->workers(),
                        driverRequested: $spec->driverRequested(),
                        driver: $spec->driver(),
                        controlTransportRequested: $spec->controlTransportRequested(),
                        controlTransport: $spec->controlTransport(),
                        endpointHash: \hash('sha256', $spec->endpointIdentifier()),
                    ),
                );
                self::assertCount(1, $output->json);
                $events[] = 'ready';
                $events[] = 'foreground-return';

                return 7;
            },
        );

        self::assertSame(7, new WorkerStartCommand($target)->run(new TestInput(WorkerStartCommand::NAME), $output));
        self::assertSame(1, $target->calls);
        self::assertSame(1, $supervisorResolver->calls);
        self::assertSame([
            ModulePlan::class,
            WorkerRuntimeEntrypointGuard::class,
            ConfigRepositoryInterface::class,
            WorkerServiceFactory::class,
            WorkerSupervisorResolverInterface::class,
        ], $target->reads);
        self::assertSame(['foreground-enter', 'ready', 'foreground-return'], $events);
        self::assertSame(\PHP_BINARY, $argv[0]);
        self::assertSame('vendor/coretsia/platform-worker/bin/coretsia-worker', $argv[1]);
        self::assertContains('--coretsia-worker-count=7', $argv);
        self::assertContains('--coretsia-worker-index=6', $argv);
        self::assertContains('--coretsia-worker-driver=proc', $argv);
        self::assertContains('--coretsia-worker-max-requests=17', $argv);
        self::assertContains('--coretsia-worker-task-type=queue', $argv);
        self::assertContains('--coretsia-worker-artifact-root=var/cache/worker', $argv);
        self::assertNotContains('--coretsia-worker-artifact-root=var/cache/console', $argv);
        self::assertSame([], $output->errors);
        self::assertCount(1, $output->json);
        self::assertSame(7, $output->json[0]['worker_count']);
        self::assertSame(7, $output->json[0]['ready_worker_count']);
        self::assertSame('proc', $output->json[0]['driver']);
        self::assertSame('running', $output->json[0]['status']);

        $worker = $target->host;
        self::assertInstanceOf(Container::class, $worker);
        $workerPlan = self::plan($worker);
        $config = self::config($worker);
        self::assertNotSame($consolePlan, $workerPlan);
        self::assertNotSame($consoleConfig, $config);
        self::assertSame('worker', $workerPlan->app());
        self::assertSame(self::WORKER_MODULES, $workerPlan->toArray()['enabled']);
        self::assertSame([], $workerPlan->toArray()['excluded']);
        self::assertSame(7, $config->get('worker.workers'));
        self::assertFalse($config->has('http'));
        self::assertFalse($config->has('cli'));
        self::assertSame(self::normalizedRoot($root), self::paths($worker)->applicationRoot());
        self::assertSame(self::normalizedRoot($root) . '/var/cache/worker', self::paths($worker)->artifactRoot());
        self::assertNotContains(WorkerTargetConsoleMarker::class, $worker->serviceIds());
        self::assertContains(RecordingWorkerTaskSource::class, $worker->serviceIds());
        self::assertSame('1', \file_get_contents($root . '/worker-config-reads'));
        self::assertSame('11', \file_get_contents($root . '/bootstrap-reads'));
        self::assertSame(0, WorkerTargetHostQueueProvider::$sourceConstructions);
        self::assertStartupResourcesUnresolved($console);

        // The canonical Worker runtime prerequisites are also executable;
        // resolve them only after the command has completed its guard path.
        $spec = self::assertAdmittedWorker($worker);
        $source = $worker->get(WorkerTaskSourceInterface::class);
        self::assertInstanceOf(RecordingWorkerTaskSource::class, $source);
        self::assertSame(WorkerTaskType::Queue, $source->taskType());
        $applicationWorker = $worker->get(ApplicationWorker::class);
        self::assertInstanceOf(ApplicationWorker::class, $applicationWorker);
        $applicationWorker->assertReady($spec, 0);
        self::assertSame(1, $source->assertReadyCalls);
        self::assertSame(0, $source->receiveCalls);
        self::assertSame(7, $source->contexts[0]['worker_count']);
        self::assertSame(1, WorkerTargetHostQueueProvider::$sourceConstructions);
        $nativeSupervisorResolver = $worker->get(WorkerSupervisorResolverInterface::class);
        self::assertInstanceOf(ContainerWorkerSupervisorResolver::class, $nativeSupervisorResolver);

        $nativeSupervisor = $nativeSupervisorResolver->resolve();
        self::assertInstanceOf(WorkerSupervisor::class, $nativeSupervisor);
        self::assertSame($nativeSupervisor, $worker->get(WorkerSupervisorInterface::class));

        $nativeDriverResolver = $worker->get(WorkerProcessDriverResolverInterface::class);
        self::assertInstanceOf(ContainerWorkerProcessDriverResolver::class, $nativeDriverResolver);

        $nativeDriver = $nativeDriverResolver->resolve($spec);
        self::assertInstanceOf(ProcWorkerProcessDriver::class, $nativeDriver);
        self::assertSame($nativeDriver, $worker->get(ProcWorkerProcessDriver::class));
        self::assertSame('proc', $nativeDriver->name());
        self::assertTrue($nativeDriver->supports($spec));
        self::assertArrayNotHasKey(PcntlWorkerProcessDriver::class, self::resolved($worker));

        self::assertDirectoryDoesNotExist($root . '/var/cache');
    }

    public static function consoleCompositionCases(): iterable
    {
        yield 'canonical-hybrid' => [false];
        yield 'explicit-console-worker' => [true];
    }

    public function testWrongTargetAndDriverConflictFailBeforeStartupResources(): void
    {
        $root = $this->temporaryDirectory('worker-target-guard');
        $this->writeProject($root, ['worker'], ['console' => ['include' => ['platform.worker']]]);
        $this->writeWorkerConfig($root, self::startupConfig());
        $console = self::console($root);
        self::assertTrue(self::plan($console)->hasEnabledModule('platform.worker'));

        // The guard must reject an actual Console runtime plan even when that
        // plan legitimately enables the Worker module.
        $wrong = $this->createMock(WorkerCommandTargetResolverInterface::class);
        $wrong->expects(self::once())->method('resolve')->willReturn($console);
        self::assertCommandFailure(
            new WorkerStartCommand($wrong),
            'CORETSIA_WORKER_START_FAILED',
            'worker-target-invalid',
        );
        self::assertStartupResourcesUnresolved($console);
        self::assertFileDoesNotExist($root . '/worker-config-reads');

        $this->writeWorkerConfig($root, \array_replace(self::startupConfig(), ['task_type' => 'http']));
        WorkerArtifactPipelineTestSupport::writePhpReturn(
            $root . '/apps/worker/config/kernel.php',
            ['runtime' => ['http_driver' => 'http.roadrunner']],
        );
        $observer = new WorkerTargetHostObserver(self::targetResolver($console));
        self::assertCommandFailure(
            new WorkerStartCommand($observer),
            'CORETSIA_RUNTIME_DRIVER_MATRIX_CONFLICT',
            'worker-http-conflicts-with-http-driver',
        );
        $workerHost = $observer->host;
        self::assertInstanceOf(Container::class, $workerHost);
        self::assertSame(['worker'], self::catalog($console)->require(WorkerStartCommand::NAME)->effectiveTargets());
        self::assertStartupResourcesUnresolved($workerHost);
        self::assertSame(0, WorkerTargetHostQueueProvider::$sourceConstructions);
        self::assertDirectoryDoesNotExist($root . '/var/cache');
    }

    #[DataProvider('lifecycleDriftCases')]
    public function testLifecycleCommandsUseActiveLocatorDespiteStartupDrift(string $drift): void
    {
        // Reuse the bounded supervisor harness to simulate a previously
        // admitted generation. It owns real lock/locator/control protocol and
        // foreground shutdown; its fixture children do not require artifacts.
        ['root' => $root, 'harness' => $harness] = $this->newHarness([
            'driver' => 'proc',
            'control' => ['transport' => 'tcp'],
            'tcp' => ['host' => '127.0.0.1', 'port' => self::unusedTcpPort()],
            'stop_timeout_ms' => 5_000,
            'force_kill_timeout_ms' => 2_000,
        ]);
        $this->writeProject($root, ['worker']);
        $originalConfig = $harness->workerConfig();
        $this->writeWorkerConfig($root, $originalConfig);
        $originalConsole = self::console($root);
        $originalResolver = self::targetResolver($originalConsole);
        $admitted = $originalResolver->resolve();
        self::assertInstanceOf(Container::class, $admitted);
        $spec = self::assertAdmittedWorker($admitted);
        self::assertSame($originalConfig['workers'], $spec->workers());
        self::assertSame($originalConfig['tcp']['port'], $spec->tcpPort());

        $start = $harness->startAndWaitForSummary();
        self::assertSame('running', $start['status']);
        self::assertSame($spec->workers(), $start['worker_count']);
        self::assertSame($harness->startPid(), $start['pid']);
        $locatorStore = new WorkerLifecycleLocatorStore($root);
        $locator = $locatorStore->read();
        self::assertNotNull($locator);
        self::assertSame($start['endpoint_hash'], $locator->endpointHash());
        self::assertTrue(new WorkerLifecycleLock($root)->isHeld());
        $activeChildren = $harness->pidLog();
        self::assertCount($spec->workers(), $activeChildren);
        $locatorHash = \hash_file('sha256', $harness->locatorPath());
        self::assertIsString($locatorHash);
        self::assertDirectoryDoesNotExist($root . '/var/cache');

        $startupAvailable = \in_array($drift, ['invalid-config', 'overlapping-paths'], true);
        switch ($drift) {
            case 'invalid-config':
                $this->writeWorkerConfig($root, ['workers' => 0, 'driver' => 'invalid']);
                break;
            case 'overlapping-paths':
                $this->writeWorkerConfig($root, \array_replace($originalConfig, [
                    'state_path' => 'var/tmp/overlapping-state',
                    'stop_flag_path' => 'var/tmp/overlapping-state',
                ]));
                break;
            case 'inactive-worker':
                $this->writeProject($root, ['console']);
                break;
            case 'worker-excluded':
                $this->writeProject($root, ['worker'], ['worker' => ['exclude' => ['platform.worker']]]);
                break;
            case 'console-excluded':
                $this->writeProject($root, ['worker'], ['console' => ['exclude' => ['platform.worker']]]);
                break;
            case 'invalid-worker-plan':
                $this->writeProject($root, ['worker'], ['worker' => ['include' => ['fixture.missing-module']]]);
                break;
            default:
                self::fail('Unexpected lifecycle drift scenario.');
        }

        $phaseBReads = self::readProbe($root, 'worker-config-reads');
        $providerDefinitions = WorkerTargetHostQueueProvider::$definitions;
        $console = self::console($root);
        self::assertSame($phaseBReads, self::readProbe($root, 'worker-config-reads'));
        self::assertSame($providerDefinitions, WorkerTargetHostQueueProvider::$definitions);
        self::assertFalse(self::plan($console)->hasEnabledModule('platform.worker'));
        self::assertSame($drift === 'console-excluded', self::plan($console)->hasExcludedModule('platform.worker'));
        self::assertFalse(self::config($console)->has('worker'));
        $catalog = self::catalog($console);
        self::assertSame($startupAvailable, $catalog->find(WorkerStartCommand::NAME) !== null);
        self::assertTrue(InstalledVersions::isInstalled('coretsia/platform-worker'));
        $context = $console->get(CommandAvailabilityContextInterface::class);
        self::assertInstanceOf(CommandAvailabilityContextInterface::class, $context);
        self::assertSame(
            $drift === 'inactive-worker' ? ['console'] : ['console', 'worker'],
            $context->projectTargets(),
        );

        if ($drift === 'invalid-worker-plan') {
            $ops = $console->get(KernelOpsInterface::class);
            self::assertInstanceOf(KernelOpsInterface::class, $ops);
            $result = $ops->debugModules(new KernelOpsRequest('worker'));
            self::assertSame('handled_error', $result->outcome());
            self::assertSame(ModuleRequiredMissingException::REASON_SELECTED_ROOT_MODULE_MISSING, $result->reason());
        }

        if ($drift === 'overlapping-paths') {
            $this->assertOverlappingPathsFailAtSpecBoundary($console, $root);
        } elseif ($drift === 'invalid-config') {
            $command = $console->get(WorkerStartCommand::class);
            self::assertInstanceOf(WorkerStartCommand::class, $command);
            self::assertCommandFailure($command, 'CORETSIA_KERNEL_OPS_FAILED', 'host-boot-failed');
            self::assertGreaterThan($phaseBReads, self::readProbe($root, 'worker-config-reads'));
            self::assertSame($providerDefinitions, WorkerTargetHostQueueProvider::$definitions);
        } else {
            // A discovery host captured before the change must also fail
            // authoritative execution admission, not just catalog filtering.
            $command = $originalConsole->get(WorkerStartCommand::class);
            self::assertInstanceOf(WorkerStartCommand::class, $command);
            [$code, $reason] = self::admissionFailure($drift);
            self::assertCommandFailure($command, $code, $reason);
            self::assertSame($phaseBReads, self::readProbe($root, 'worker-config-reads'));
            self::assertSame($providerDefinitions, WorkerTargetHostQueueProvider::$definitions);
        }

        self::assertSame($activeChildren, $harness->pidLog());
        $phaseAReads = self::readProbe($root, 'bootstrap-reads');
        $phaseBReads = self::readProbe($root, 'worker-config-reads');
        $providerDefinitions = WorkerTargetHostQueueProvider::$definitions;
        self::assertStartupResourcesUnresolved($console);
        foreach (self::LIFECYCLE_COMMANDS as $class) {
            $descriptor = $catalog->require($class::NAME);
            self::assertSame($class, $descriptor->serviceId());
            self::assertSame('platform.worker', $descriptor->owner());
            self::assertSame('project', $descriptor->scope()->kind());
            self::assertSame([], $descriptor->effectiveTargets());
            $origin = $context->originForService($class);
            self::assertIsArray($origin);
            self::assertSame('project-contribution', $origin['kind']);
            self::assertSame('platform.worker', $origin['moduleId']);
            self::assertSame(
                \in_array($drift, ['inactive-worker', 'worker-excluded', 'invalid-worker-plan'], true)
                    ? []
                    : ['worker'],
                $origin['enabledTargets'],
            );
            $command = $console->get($class);
            self::assertInstanceOf($class, $command);
            self::assertInstanceOf(CommandInterface::class, $command);

            $output = new RecordingOutput();
            self::assertSame(
                0,
                $command->run(new TestInput($class::NAME), $output),
                \json_encode($output->errors, \JSON_THROW_ON_ERROR),
            );
            self::assertSame([], $output->errors);
            self::assertCount(1, $output->json);
            $payload = $output->json[0];
            self::assertSame($start['pid'], $payload['pid']);
            self::assertSame($start['endpoint_hash'], $payload['endpoint_hash']);
            self::assertSame($start['worker_count'], $payload['worker_count']);
            self::assertSame($start['driver'], $payload['driver']);
            self::assertSame($start['control_transport'], $payload['control_transport']);
            self::assertSame(
                $class === WorkerStopCommand::class ? 0 : $start['ready_worker_count'],
                $payload['ready_worker_count'],
            );
            if ($class === WorkerHealthCommand::class) {
                self::assertTrue($payload['healthy']);
                self::assertSame('healthy', $payload['reason']);
                self::assertSame('running', $payload['pool_status']);
            }
            self::assertSame(
                match ($class) {
                    WorkerStatusCommand::class => 'running',
                    WorkerHealthCommand::class => 'healthy',
                    WorkerStopCommand::class => 'stopped',
                },
                $payload['status'],
            );
            if ($class !== WorkerStopCommand::class) {
                self::assertTrue(new WorkerLifecycleLock($root)->isHeld());
                self::assertSame($locatorHash, \hash_file('sha256', $harness->locatorPath()));
                self::assertSame($activeChildren, $harness->pidLog());
            }

            self::assertSame($phaseAReads, self::readProbe($root, 'bootstrap-reads'));
            self::assertSame($phaseBReads, self::readProbe($root, 'worker-config-reads'));
            self::assertSame($providerDefinitions, WorkerTargetHostQueueProvider::$definitions);
            self::assertSame(0, WorkerTargetHostQueueProvider::$sourceConstructions);
            self::assertStartupResourcesUnresolved($console);
            self::assertDirectoryDoesNotExist($root . '/var/cache');
        }

        $finished = $harness->finishStart();
        self::assertSame(0, $finished['exit_code'], $finished['stderr']);
        self::assertLoggedChildrenExited($harness);
        self::assertRuntimeArtifactsCleaned($harness);
        self::assertNull($locatorStore->read());
        self::assertFalse(new WorkerLifecycleLock($root)->isHeld());
    }

    public static function lifecycleDriftCases(): iterable
    {
        foreach (
            [
                'invalid-config',
                'overlapping-paths',
                'inactive-worker',
                'worker-excluded',
                'console-excluded',
                'invalid-worker-plan',
            ] as $drift
        ) {
            yield $drift => [$drift];
        }
    }

    public function testInstalledProjectLifecycleCommandsDisappearWhenWorkerPackageIsRemoved(): void
    {
        $root = $this->temporaryDirectory('worker-target-uninstalled');
        WorkerArtifactPipelineTestSupport::writePhpReturn($root . '/config/app.php', [
            'appEnv' => 'test',
            'preset' => 'hybrid',
            'activeTargets' => ['console'],
        ]);
        WorkerArtifactPipelineTestSupport::writePhpReturn($root . '/config/logging.php', ['driver' => 'null']);

        $composerRuntime = $root . '/vendor/composer';
        self::assertTrue(\mkdir($composerRuntime, 0777, true));
        $installedVersionsFile = new \ReflectionClass(InstalledVersions::class)->getFileName();
        self::assertIsString($installedVersionsFile);
        self::assertTrue(\copy($installedVersionsFile, $composerRuntime . '/InstalledVersions.php'));

        $packages = [];
        $versions = [];
        foreach (
            [
                'core/contracts',
                'core/foundation',
                'core/kernel',
                'platform/cli',
                'platform/errors',
                'platform/logging',
                'platform/redaction',
                'platform/worker',
            ] as $package
        ) {
            $source = self::repoRoot() . '/packages/' . $package;
            $bytes = \file_get_contents($source . '/composer.json');
            self::assertIsString($bytes);
            $composer = \json_decode($bytes, true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($composer);
            $name = $composer['name'];
            $installRoot = $root . '/vendor/' . $name;
            WorkerArtifactPipelineTestSupport::copyPackageInputs($source, $installRoot, $composer);
            $packages[$name] = $composer;
            $versions[$name] = [
                'type' => $composer['type'],
                'extra' => $composer['extra'],
                'install_path' => $installRoot,
                'version' => '0.16.0.0',
                'pretty_version' => '0.16.0',
                'reference' => null,
                'aliases' => [],
                'dev_requirement' => false,
            ];
        }
        self::writeInstalledFixture($root, $packages, $versions);
        self::assertNotFalse(\file_put_contents($root . '/catalog-probe.php', self::catalogProbeSource()));
        $installed = self::probeCatalog($root);
        self::assertTrue($installed['installed']);
        self::assertTrue($installed['commandClassAutoloadable']);
        self::assertSame(self::CONSOLE_MODULES, $installed['plan']['enabled']);
        self::assertArrayNotHasKey(WorkerStartCommand::NAME, $installed['catalog']);
        foreach (self::LIFECYCLE_COMMANDS as $class) {
            self::assertSame($class, $installed['catalog'][$class::NAME]);
            self::assertContains($class, $installed['serviceIds']);
        }

        // Simulate explicit package removal at the installed-package boundary.
        // Keep both Composer metadata files consistent, and use a fresh PHP
        // process so neither InstalledVersions nor the catalog can be stale.
        $installRoot = $versions['coretsia/platform-worker']['install_path'];
        self::assertFileExists($installRoot . '/composer.json');
        self::removePath($installRoot);
        unset($packages['coretsia/platform-worker'], $versions['coretsia/platform-worker']);
        self::writeInstalledFixture($root, $packages, $versions);
        self::assertDirectoryDoesNotExist($installRoot);

        $uninstalled = self::probeCatalog($root);
        self::assertFalse($uninstalled['installed']);
        self::assertTrue($uninstalled['commandClassAutoloadable']);
        self::assertSame($installed['plan'], $uninstalled['plan']);
        foreach ([WorkerStartCommand::class, ...self::LIFECYCLE_COMMANDS] as $class) {
            self::assertArrayNotHasKey($class::NAME, $uninstalled['catalog']);
            self::assertNotContains($class, $uninstalled['serviceIds']);
        }
        self::assertDirectoryDoesNotExist($root . '/var/cache');
    }

    /**
     * @param array<string, array<string, mixed>> $packages
     * @param array<string, array<string, mixed>> $versions
     */
    private static function writeInstalledFixture(string $root, array $packages, array $versions): void
    {
        $rootVersion = [
            'name' => 'coretsia/worker-target-host-fixture',
            'type' => 'project',
            'install_path' => $root,
            'version' => 'dev-main',
            'pretty_version' => 'dev-main',
            'reference' => null,
            'aliases' => [],
            'dev' => false,
        ];
        WorkerArtifactPipelineTestSupport::writePhpReturn($root . '/vendor/composer/installed.php', [
            'root' => $rootVersion,
            'versions' => $versions + [$rootVersion['name'] => $rootVersion + ['dev_requirement' => false]],
        ]);
        self::assertNotFalse(
            \file_put_contents(
                $root . '/vendor/composer/installed.json',
                \json_encode([
                    'packages' => \array_values($packages),
                    'dev' => false,
                    'dev-package-names' => [],
                ], \JSON_THROW_ON_ERROR),
            ),
        );
    }

    /** @return array<string, mixed> */
    private static function probeCatalog(string $root): array
    {
        $process = self::startProcess([
            \PHP_BINARY,
            $root . '/catalog-probe.php',
            self::repoRoot() . '/vendor/autoload.php',
        ], $root);
        $result = self::finishProcess($process['process'], $process['pipes'], 15_000);
        self::assertSame(0, $result['exit_code'], $result['stderr']);
        self::assertSame('', $result['stderr']);
        $data = \json_decode($result['stdout'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private static function catalogProbeSource(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use Coretsia\Foundation\Container\Container;
use Coretsia\Kernel\Module\ComposerInstalledMetadataProvider;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;

// The real Composer class must originate beside the fixture installed.json.
// Use the monorepo loader for code only, never as an installation metadata
// source. The fixture's package install paths own all module config inputs.
require __DIR__ . '/vendor/composer/InstalledVersions.php';
require $argv[1];
foreach (ClassLoader::getRegisteredLoaders() as $loader) {
    $loader->unregister();
    spl_autoload_register([$loader, 'loadClass']);
}
if (
    realpath(ComposerInstalledMetadataProvider::activeComposerRuntimeDirectory())
        !== realpath(__DIR__ . '/vendor/composer')
    || count(InstalledVersions::getAllRawData()) !== 1
) {
    throw new LogicException('worker-target-installation-not-isolated');
}

$host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput(__DIR__));
if (!$host instanceof Container) {
    throw new LogicException('worker-target-source-host-invalid');
}
$catalog = [];
foreach ($host->get(CommandCatalog::class)->descriptors() as $name => $descriptor) {
    $catalog[$name] = $descriptor->serviceId();
}
echo json_encode([
    'installed' => InstalledVersions::isInstalled('coretsia/platform-worker'),
    'commandClassAutoloadable' => class_exists(\Coretsia\Platform\Worker\Console\WorkerStartCommand::class),
    'plan' => $host->get(ModulePlan::class)->toArray(),
    'catalog' => $catalog,
    'serviceIds' => $host->serviceIds(),
], JSON_THROW_ON_ERROR);
PHP;
    }

    #[DataProvider('admissionCases')]
    public function testCanonicalResolverPreservesAdmissionAndUnrelatedKernelFailures(string $drift): void
    {
        $root = $this->temporaryDirectory('worker-target-admission');
        $targets = $drift === 'inactive-worker' ? ['console'] : ['worker'];
        $overrides = match ($drift) {
            'worker-excluded' => ['worker' => ['exclude' => ['platform.worker']]],
            'console-excluded' => ['console' => ['exclude' => ['platform.worker']]],
            'invalid-worker-plan' => ['worker' => ['include' => ['fixture.missing-module']]],
            default => [],
        };
        $this->writeProject($root, $targets, $overrides);
        $this->writeWorkerConfig($root, self::startupConfig());
        if ($drift === 'invalid-provider') {
            WorkerArtifactPipelineTestSupport::writePhpReturn(
                $root . '/apps/providers.php',
                ['worker' => [WorkerTargetConsoleMarker::class]],
            );
        }
        $booter = new KernelOpsHostBooter();
        $resolver = new WorkerCommandTargetResolver(
            new RuntimePathContext($root, $root . '/var/cache/console'),
            $booter,
        );

        [$code, $reason] = self::admissionFailure($drift);
        $kernelFailure = null;
        try {
            $booter->bootForCommandTarget(new KernelOpsHostInput($root), AppTarget::Worker, 'platform.worker');
            self::fail('Expected canonical Kernel target admission failure.');
        } catch (KernelOpsFailedException $exception) {
            $kernelFailure = $exception;
        }
        self::assertInstanceOf(KernelOpsFailedException::class, $kernelFailure);
        self::assertSame('CORETSIA_KERNEL_OPS_FAILED', $kernelFailure->errorCode());
        self::assertSame(
            match ($drift) {
                'inactive-worker', 'console-excluded' => 'command-target-ineligible',
                'worker-excluded' => 'command-owner-not-enabled',
                default => $reason,
            },
            $kernelFailure->reason(),
        );

        try {
            $resolver->resolve();
            self::fail('Expected Worker target resolution failure.');
        } catch (WorkerStartFailedException|KernelOpsFailedException $exception) {
            self::assertSame(
                $code === 'CORETSIA_KERNEL_OPS_FAILED' ? $kernelFailure::class : WorkerStartFailedException::class,
                $exception::class,
            );
            self::assertSame($code, $exception->errorCode());
            self::assertSame($reason, $exception->reason());
        }
        if ($drift !== 'invalid-provider') {
            self::assertFileDoesNotExist($root . '/worker-config-reads');
        }
        self::assertSame(0, WorkerTargetHostQueueProvider::$sourceConstructions);
    }

    public static function admissionCases(): iterable
    {
        foreach (
            [
                'inactive-worker',
                'console-excluded',
                'worker-excluded',
                'invalid-worker-plan',
                'invalid-provider',
            ] as $drift
        ) {
            yield $drift => [$drift];
        }
    }

    private function assertOverlappingPathsFailAtSpecBoundary(Container $console, string $root): void
    {
        $canonical = self::targetResolver($console);
        $host = $canonical->resolve();
        self::assertInstanceOf(Container::class, $host);
        self::assertSame(self::WORKER_MODULES, self::plan($host)->toArray()['enabled']);
        self::assertSame('var/tmp/overlapping-state', self::config($host)->get('worker.state_path'));
        self::assertSame('var/tmp/overlapping-state', self::config($host)->get('worker.stop_flag_path'));
        self::assertStartupResourcesUnresolved($host);

        try {
            $host->get(WorkerPoolSpec::class);
            self::fail('Overlapping runtime paths were accepted by WorkerPoolSpec.');
        } catch (ContainerException $exception) {
            self::assertSame('CORETSIA_CONTAINER_ERROR', $exception->errorCode());
            self::assertSame('container-definition-factory-failed', $exception->reason());
            $domain = $exception->getPrevious();
            self::assertInstanceOf(WorkerLifecycleFailedException::class, $domain);
            self::assertSame('CORETSIA_WORKER_LIFECYCLE_FAILED', $domain->errorCode());
            self::assertSame('worker-invalid-state', $domain->reason());
        }
        self::assertStartupResourcesUnresolved($host);

        // Exercise the actual registered command and then observe a second
        // invocation through the same canonical resolver. The observer returns
        // the real container unchanged; no synthetic spec or factory is used.
        $command = $console->get(WorkerStartCommand::class);
        self::assertInstanceOf(WorkerStartCommand::class, $command);
        self::assertCommandFailure($command, 'CORETSIA_WORKER_LIFECYCLE_FAILED', 'worker-invalid-state');
        $observer = new WorkerTargetHostObserver($canonical);
        self::assertCommandFailure(
            new WorkerStartCommand($observer),
            'CORETSIA_WORKER_LIFECYCLE_FAILED',
            'worker-invalid-state',
        );
        self::assertSame(1, $observer->calls);
        $workerHost = $observer->host;
        self::assertInstanceOf(Container::class, $workerHost);
        self::assertNotSame($host, $workerHost);
        self::assertStartupResourcesUnresolved($workerHost);
        self::assertSame(0, WorkerTargetHostQueueProvider::$sourceConstructions);
        self::assertDirectoryDoesNotExist($root . '/var/cache');
    }

    /** @return array{string, string} */
    private static function admissionFailure(string $drift): array
    {
        return match ($drift) {
            'inactive-worker', 'console-excluded' => ['CORETSIA_WORKER_START_FAILED', 'worker-target-invalid'],
            'worker-excluded' => ['CORETSIA_WORKER_START_FAILED', 'worker-module-not-enabled'],
            'invalid-worker-plan' => ['CORETSIA_KERNEL_OPS_FAILED', 'host-boot-failed'],
            'invalid-provider' => ['CORETSIA_KERNEL_OPS_FAILED', 'provider-invalid'],
            default => throw new \LogicException('Unexpected Worker admission case.'),
        };
    }

    private static function assertCommandFailure(CommandInterface $command, string $code, string $reason): void
    {
        $output = new RecordingOutput();
        self::assertSame(1, $command->run(new TestInput($command->name()), $output));
        self::assertSame([['code' => $code, 'message' => $reason]], $output->errors);
        self::assertSame([], $output->json);
    }

    private static function assertAdmittedWorker(Container $host): WorkerPoolSpec
    {
        $plan = self::plan($host);
        self::assertSame('worker', $plan->app());
        self::assertSame(self::WORKER_MODULES, $plan->toArray()['enabled']);
        self::assertSame([], $plan->toArray()['excluded']);
        $guard = $host->get(WorkerRuntimeEntrypointGuard::class);
        $spec = $host->get(WorkerPoolSpec::class);
        self::assertInstanceOf(WorkerRuntimeEntrypointGuard::class, $guard);
        self::assertInstanceOf(WorkerPoolSpec::class, $spec);
        $guard->assertEntrypointAllowed(self::config($host), $plan, $spec);

        return $spec;
    }

    /** @return array<string, mixed> */
    private static function resolved(Container $host): array
    {
        return new \ReflectionProperty(Container::class, 'resolved')->getValue($host);
    }

    private static function assertStartupResourcesUnresolved(Container $host): void
    {
        $resolved = self::resolved($host);
        foreach (
            [
                WorkerPoolSpec::class,
                WorkerSupervisorResolverInterface::class,
                ContainerWorkerSupervisorResolver::class,
                WorkerSupervisorInterface::class,
                WorkerSupervisor::class,
                WorkerTaskSourceResolver::class,
                WorkerTaskSourceInterface::class,
                RecordingWorkerTaskSource::class,
                ApplicationWorker::class,
                WorkerProcessDriverResolverInterface::class,
                ContainerWorkerProcessDriverResolver::class,
                WorkerProcessGuardianInterface::class,
                WorkerProcessGuardianClient::class,
                PcntlWorkerProcessDriver::class,
                ProcWorkerProcessDriver::class,
                WorkerControlServer::class,
                WorkerChildReadinessChannel::class,
                WorkerChildCommandBuilder::class,
            ] as $id
        ) {
            self::assertArrayNotHasKey($id, $resolved);
        }
    }

    private static function console(string $root): Container
    {
        $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
        self::assertInstanceOf(Container::class, $host);

        return $host;
    }

    private static function plan(Container $host): ModulePlan
    {
        $plan = $host->get(ModulePlan::class);
        self::assertInstanceOf(ModulePlan::class, $plan);

        return $plan;
    }

    private static function config(Container $host): ConfigRepositoryInterface
    {
        $config = $host->get(ConfigRepositoryInterface::class);
        self::assertInstanceOf(ConfigRepositoryInterface::class, $config);

        return $config;
    }

    private static function paths(Container $host): RuntimePathContext
    {
        $paths = $host->get(RuntimePathContext::class);
        self::assertInstanceOf(RuntimePathContext::class, $paths);

        return $paths;
    }

    private static function catalog(Container $host): CommandCatalog
    {
        $catalog = $host->get(CommandCatalog::class);
        self::assertInstanceOf(CommandCatalog::class, $catalog);

        return $catalog;
    }

    private static function targetResolver(Container $console): WorkerCommandTargetResolver
    {
        $resolver = $console->get(WorkerCommandTargetResolverInterface::class);
        self::assertInstanceOf(WorkerCommandTargetResolver::class, $resolver);
        $command = $console->get(WorkerStartCommand::class);
        self::assertInstanceOf(WorkerStartCommand::class, $command);
        self::assertSame(
            $resolver,
            new \ReflectionProperty(WorkerStartCommand::class, 'targetResolver')->getValue($command),
        );

        return $resolver;
    }

    /** @return array<string, mixed> */
    private static function startupConfig(): array
    {
        return [
            'workers' => 7,
            'max_requests' => 17,
            'driver' => 'proc',
            'control' => ['transport' => 'tcp'],
        ];
    }

    /**
     * @param list<string> $targets
     * @param array<string, array<string, list<string>>> $overrides
     */
    private function writeProject(string $root, array $targets, array $overrides = []): void
    {
        self::writeProbedConfig($root . '/config/app.php', $root . '/bootstrap-reads', [
            'appEnv' => 'test',
            'preset' => 'hybrid',
            'activeTargets' => $targets,
            'moduleOverrides' => $overrides,
            'artifactsCacheDir' => 'var/cache',
        ]);
        WorkerArtifactPipelineTestSupport::writePhpReturn($root . '/config/logging.php', ['driver' => 'null']);
        WorkerArtifactPipelineTestSupport::writePhpReturn($root . '/apps/providers.php', [
            'console' => [WorkerTargetHostConsoleProvider::class],
            'worker' => [WorkerTargetHostQueueProvider::class],
        ]);
    }

    /** @param array<string, mixed> $config */
    private function writeWorkerConfig(string $root, array $config): void
    {
        self::writeProbedConfig($root . '/apps/worker/config/worker.php', $root . '/worker-config-reads', $config);
    }

    /** @param array<string, mixed> $config */
    private static function writeProbedConfig(string $path, string $probe, array $config): void
    {
        WorkerArtifactPipelineTestSupport::writePhpReturn($path, $config);
        self::assertNotFalse(
            \file_put_contents(
                $path,
                '<?php file_put_contents(' . \var_export($probe, true) . ', "1", FILE_APPEND); return '
                . \var_export($config, true) . ';' . "\n",
            ),
        );
    }

    private static function normalizedRoot(string $root): string
    {
        $real = \realpath($root);
        self::assertIsString($real);

        return \rtrim(\str_replace('\\', '/', $real), '/');
    }

    private static function readProbe(string $root, string $name): int
    {
        $path = $root . '/' . $name;
        if (!\is_file($path)) {
            return 0;
        }
        $bytes = \file_get_contents($path);
        self::assertIsString($bytes);

        return \strlen($bytes);
    }
}

/**
 * Observes the actual canonical destination host; only positive startup tests
 * replace the foreground supervisor resolver. Failure tests return the actual
 * source container, with its original service-resolution behavior.
 */
final class WorkerTargetHostObserver implements WorkerCommandTargetResolverInterface
{
    public int $calls = 0;
    public ?ContainerInterface $host = null;

    /** @var list<string> */
    public array $reads = [];

    public function __construct(
        private readonly WorkerCommandTargetResolver $resolver,
        private readonly ?WorkerSupervisorResolverInterface $supervisorResolver = null,
    ) {
    }

    public function resolve(): ContainerInterface
    {
        ++$this->calls;
        $this->host = $this->resolver->resolve();
        if ($this->supervisorResolver === null) {
            return $this->host;
        }

        return new class ($this, $this->host, $this->supervisorResolver) implements ContainerInterface {
            public function __construct(
                private readonly WorkerTargetHostObserver $observer,
                private readonly ContainerInterface $host,
                private readonly WorkerSupervisorResolverInterface $supervisorResolver,
            ) {
            }

            public function get(string $id): mixed
            {
                $this->observer->reads[] = $id;

                return $id === WorkerSupervisorResolverInterface::class
                    ? $this->supervisorResolver
                    : $this->host->get($id);
            }

            public function has(string $id): bool
            {
                return $this->host->has($id);
            }
        };
    }
}

final class WorkerTargetConsoleMarker
{
}

final class WorkerTargetHostConsoleProvider implements ContainerDefinitionProviderInterface
{
    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        $definitions->classService(WorkerTargetConsoleMarker::class, WorkerTargetConsoleMarker::class);
    }
}

final class WorkerTargetHostQueueProvider implements ContainerDefinitionProviderInterface
{
    public static int $definitions = 0;
    public static int $sourceConstructions = 0;

    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        ++self::$definitions;
        $definitions
            ->classMethodFactory(RecordingWorkerTaskSource::class, self::class, 'source')
            ->tag(
                ReservedTags::WORKER_TASK_SOURCE,
                RecordingWorkerTaskSource::class,
                priority: 0,
                meta: ['task_type' => WorkerTaskType::Queue->value],
            );
    }

    public static function source(): RecordingWorkerTaskSource
    {
        ++self::$sourceConstructions;

        return new RecordingWorkerTaskSource();
    }
}
