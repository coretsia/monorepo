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
use Coretsia\Contracts\Worker\WorkerTaskSourceInterface;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionSet;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Logging\NoopLogger;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Observability\Tracing\NoopTracer;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Worker\Communication\WorkerControlClient;
use Coretsia\Platform\Worker\Communication\WorkerControlProtocol;
use Coretsia\Platform\Worker\Communication\WorkerControlServer;
use Coretsia\Platform\Worker\Communication\WorkerControlTransport;
use Coretsia\Platform\Worker\Console\WorkerCommandTargetResolver;
use Coretsia\Platform\Worker\Console\WorkerHealthCommand;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Console\WorkerStatusCommand;
use Coretsia\Platform\Worker\Console\WorkerStopCommand;
use Coretsia\Platform\Worker\Internal\WorkerCommandTargetResolverInterface;
use Coretsia\Platform\Worker\Internal\WorkerControlClientInterface;
use Coretsia\Platform\Worker\Internal\WorkerProcessDriverResolverInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorResolverInterface;
use Coretsia\Platform\Worker\Provider\WorkerConsoleServiceProvider;
use Coretsia\Platform\Worker\Provider\WorkerLifecycleConsoleServiceProvider;
use Coretsia\Platform\Worker\Provider\WorkerServiceFactory;
use Coretsia\Platform\Worker\Provider\WorkerServiceProvider;
use Coretsia\Platform\Worker\Runtime\WorkerLifecycleLocatorStore;
use Coretsia\Platform\Worker\Runtime\WorkerLifecycleLock;
use Coretsia\Platform\Worker\Runtime\WorkerPoolSpec;
use Coretsia\Platform\Worker\Task\WorkerTaskSourceResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class WorkerConsoleServiceProviderContractTest extends TestCase
{
    private const string FACTORY_ID = 'platform.worker.console.service-factory';

    /** @var list<class-string<WorkerStopCommand|WorkerStatusCommand|WorkerHealthCommand>> */
    private const array LIFECYCLE_COMMANDS = [
        WorkerStopCommand::class,
        WorkerStatusCommand::class,
        WorkerHealthCommand::class,
    ];

    private const array LIFECYCLE_SERVICES = [
        WorkerControlTransport::class => [
            'platform.worker.console.control-transport',
            'workerControlTransport',
            [RuntimePathContext::class],
            'transport',
        ],
        WorkerControlProtocol::class => [
            'platform.worker.console.control-protocol',
            'workerControlProtocol',
            [],
            'protocol',
        ],
        WorkerLifecycleLock::class => [
            'platform.worker.console.lifecycle-lock',
            'workerLifecycleLock',
            [RuntimePathContext::class],
            'lifecycleLock',
        ],
        WorkerLifecycleLocatorStore::class => [
            'platform.worker.console.lifecycle-locator-store',
            'workerLifecycleLocatorStore',
            [RuntimePathContext::class],
            'locatorStore',
        ],
    ];

    public function testCanonicalCommandRegistrationsAndExclusiveClientOwnership(): void
    {
        $native = self::definitions(new WorkerServiceProvider());
        $startup = self::definitions(new WorkerConsoleServiceProvider());
        $lifecycle = self::definitions(new WorkerLifecycleConsoleServiceProvider());

        self::assertSame([], self::commandTags($native));
        self::assertSame(
            [
                WorkerStartCommand::class => self::metadata(
                    WorkerStartCommand::class,
                    ['kind' => 'target', 'targets' => [['app' => 'worker']], 'selector' => null],
                ),
            ],
            self::commandTags($startup),
        );
        $expected = [];
        foreach (self::LIFECYCLE_COMMANDS as $class) {
            $expected[$class] = self::metadata($class, ['kind' => 'project', 'targets' => [], 'selector' => null]);
        }
        self::assertSame($expected, self::commandTags($lifecycle));
        self::assertSame(['worker:start'], \array_column(self::commandTags($startup), 'name'));
        self::assertSame(['worker:stop', 'worker:status', 'worker:health'], \array_column($expected, 'name'));

        $startupBindings = self::bindings($startup);
        $nativeBindings = self::bindings($native);
        $lifecycleBindings = self::bindings($lifecycle);
        self::assertSame(
            [
                WorkerCommandTargetResolver::class,
                WorkerCommandTargetResolverInterface::class,
                WorkerStartCommand::class,
            ],
            \array_keys($startupBindings),
        );
        self::assertSame([RuntimePathContext::class], $startup->requiredServiceIds());
        self::assertSame([
            'arguments' => [ContainerValueReference::service(RuntimePathContext::class)->toArray()],
            'factoryClass' => WorkerServiceFactory::class,
            'id' => WorkerCommandTargetResolver::class,
            'kind' => 'service.factory.class-method',
            'method' => 'workerCommandTargetResolver',
            'shared' => true,
        ], $startupBindings[WorkerCommandTargetResolver::class]);
        self::assertSame([
            'alias' => WorkerCommandTargetResolverInterface::class,
            'kind' => 'alias',
            'serviceId' => WorkerCommandTargetResolver::class,
        ], $startupBindings[WorkerCommandTargetResolverInterface::class]);
        self::assertSame(
            [ContainerValueReference::service(WorkerCommandTargetResolverInterface::class)->toArray()],
            $startupBindings[WorkerStartCommand::class]['arguments'],
        );

        $required = [
            RuntimePathContext::class,
            TracerPortInterface::class,
            MeterPortInterface::class,
            LoggerInterface::class,
            Stopwatch::class,
            WorkerControlClientInterface::class,
        ];
        \sort($required, \SORT_STRING);
        self::assertSame($required, $lifecycle->requiredServiceIds());
        self::assertSame(WorkerServiceFactory::class, $lifecycleBindings[self::FACTORY_ID]['class']);
        self::assertSame([], $lifecycleBindings[self::FACTORY_ID]['arguments']);
        foreach ([$native, $startup] as $set) {
            self::assertNotContains(WorkerControlClientInterface::class, $set->requiredServiceIds());
            self::assertNotContains(WorkerControlClient::class, $set->requiredServiceIds());
            self::assertArrayNotHasKey(WorkerControlClientInterface::class, self::bindings($set));
            self::assertArrayNotHasKey(WorkerControlClient::class, self::bindings($set));
        }

        $clientDependencies = [];
        foreach (self::LIFECYCLE_SERVICES as $nativeId => [$commandId, $method, $arguments]) {
            self::assertSame(
                self::factory($nativeId, WorkerServiceFactory::class, $method, $arguments),
                $nativeBindings[$nativeId],
            );
            self::assertSame(
                self::factory($commandId, self::FACTORY_ID, $method, $arguments),
                $lifecycleBindings[$commandId],
            );
            $clientDependencies[] = $commandId;
        }
        self::assertSame(
            self::factory(
                WorkerControlClient::class,
                self::FACTORY_ID,
                'workerControlClient',
                [
                    ...$clientDependencies,
                    TracerPortInterface::class,
                    MeterPortInterface::class,
                    LoggerInterface::class,
                    Stopwatch::class,
                ],
            ),
            $lifecycleBindings[WorkerControlClient::class],
        );
        self::assertSame([
            'alias' => WorkerControlClientInterface::class,
            'kind' => 'alias',
            'serviceId' => WorkerControlClient::class,
        ], $lifecycleBindings[WorkerControlClientInterface::class]);

        foreach (self::LIFECYCLE_COMMANDS as $class) {
            self::assertSame($class, $lifecycleBindings[$class]['class']);
            self::assertSame(
                [ContainerValueReference::service(WorkerControlClientInterface::class)->toArray()],
                $lifecycleBindings[$class]['arguments'],
            );
        }
        self::assertSame([
            self::FACTORY_ID,
            ...$clientDependencies,
            WorkerControlClient::class,
            WorkerControlClientInterface::class,
            ...self::LIFECYCLE_COMMANDS,
        ], \array_keys($lifecycleBindings));
    }

    public function testLifecycleProviderResolvesWithoutStartupOrWorkerRuntime(): void
    {
        $root = self::unusedRoot();
        $container = self::container($root, self::definitions(new WorkerLifecycleConsoleServiceProvider()));
        $client = self::assertLifecycleServices($container);
        self::assertSame($client, $container->get(WorkerControlClientInterface::class));
        self::assertSame([], $container->config());
        self::assertNoStartupResourceResolution($container);

        foreach (
            [
                WorkerServiceFactory::class,
                ModulePlan::class,
                ConfigRepositoryInterface::class,
                WorkerCommandTargetResolver::class,
                WorkerCommandTargetResolverInterface::class,
                WorkerStartCommand::class,
                WorkerControlServer::class,
                ...\array_keys(self::LIFECYCLE_SERVICES),
                WorkerPoolSpec::class,
                WorkerSupervisorInterface::class,
                WorkerSupervisorResolverInterface::class,
                WorkerProcessDriverResolverInterface::class,
                WorkerTaskSourceInterface::class,
                WorkerTaskSourceResolver::class,
            ] as $id
        ) {
            self::assertNotContains($id, $container->serviceIds());
        }
        self::assertDirectoryDoesNotExist($root);
    }

    public function testBothConsoleProvidersResolveWithoutWorkerStartupResources(): void
    {
        $root = self::unusedRoot();
        $set = self::definitions(new WorkerConsoleServiceProvider(), new WorkerLifecycleConsoleServiceProvider());
        $container = self::container($root, $set);
        $resolver = $container->get(WorkerCommandTargetResolverInterface::class);
        self::assertInstanceOf(WorkerCommandTargetResolver::class, $resolver);
        self::assertSame($resolver, $container->get(WorkerCommandTargetResolver::class));
        $command = $container->get(WorkerStartCommand::class);
        self::assertInstanceOf(WorkerStartCommand::class, $command);
        self::assertSame(
            $resolver,
            new \ReflectionProperty(WorkerStartCommand::class, 'targetResolver')->getValue($command),
        );
        self::assertLifecycleServices($container);
        self::assertSame([], $container->config());
        self::assertNoStartupResourceResolution($container);
        foreach (
            [
                WorkerServiceFactory::class,
                WorkerPoolSpec::class,
                ModulePlan::class,
                WorkerSupervisorInterface::class,
            ] as $id
        ) {
            self::assertNotContains($id, $container->serviceIds());
        }
        self::assertDirectoryDoesNotExist($root);
    }

    public function testNativeAndConsoleProvidersPreserveIndependentServiceIdentities(): void
    {
        $nativeProvider = new WorkerServiceProvider();
        $startupProvider = new WorkerConsoleServiceProvider();
        $lifecycleProvider = new WorkerLifecycleConsoleServiceProvider();

        $nativeBindings = self::bindings(self::definitions($nativeProvider));
        $startupBindings = self::bindings(self::definitions($startupProvider));
        $lifecycleBindings = self::bindings(self::definitions($lifecycleProvider));
        self::assertSame([], \array_intersect_key($nativeBindings, $startupBindings));
        self::assertSame([], \array_intersect_key($nativeBindings, $lifecycleBindings));
        self::assertSame([], \array_intersect_key($startupBindings, $lifecycleBindings));

        foreach ([false, true] as $withStartup) {
            $providers = [$nativeProvider, $lifecycleProvider];
            $expected = $nativeBindings + $lifecycleBindings;
            if ($withStartup) {
                $providers[] = $startupProvider;
                $expected += $startupBindings;
            }

            $set = self::definitions(...$providers);
            $bindings = self::bindings($set);
            self::assertSame($expected, $bindings);
            self::assertCount(
                1,
                \array_filter(
                    $set->toDescriptorStream(),
                    static fn (array $operation): bool => ($operation['id'] ?? null) === WorkerControlClient::class,
                ),
            );
            self::assertCount(
                1,
                \array_filter(
                    $set->toDescriptorStream(),
                    static fn (
                        array $operation,
                    ): bool => ($operation['alias'] ?? null) === WorkerControlClientInterface::class,
                ),
            );

            $root = self::unusedRoot();
            $container = self::container($root, $set);
            $client = self::assertLifecycleServices($container);
            self::assertSame($client, $container->get(WorkerControlClientInterface::class));
            self::assertNoStartupResourceResolution($container);

            $nativeFactory = $container->get(WorkerServiceFactory::class);
            self::assertInstanceOf(WorkerServiceFactory::class, $nativeFactory);
            self::assertNotSame($nativeFactory, $container->get(self::FACTORY_ID));

            foreach (self::LIFECYCLE_SERVICES as $nativeId => [$commandId]) {
                $nativeService = $container->get($nativeId);
                self::assertInstanceOf($nativeId, $nativeService);
                self::assertNotSame($nativeService, $container->get($commandId));
                self::assertSame($nativeService, $container->get($nativeId));
            }

            $server = $container->get(WorkerControlServer::class);
            self::assertInstanceOf(WorkerControlServer::class, $server);
            self::assertSame(
                $container->get(WorkerControlTransport::class),
                new \ReflectionProperty(WorkerControlServer::class, 'transport')->getValue($server),
            );
            self::assertSame(
                $container->get(WorkerControlProtocol::class),
                new \ReflectionProperty(WorkerControlServer::class, 'protocol')->getValue($server),
            );
            self::assertSame($nativeBindings[WorkerControlServer::class], $bindings[WorkerControlServer::class]);
            if ($withStartup) {
                self::assertInstanceOf(WorkerStartCommand::class, $container->get(WorkerStartCommand::class));
            }
            self::assertNoStartupResourceResolution($container, [
                WorkerServiceFactory::class,
                WorkerControlServer::class,
                ...\array_keys(self::LIFECYCLE_SERVICES),
            ]);
            self::assertDirectoryDoesNotExist($root);
        }
    }

    public function testConsoleProvidersDoNotRequireConcreteCliImplementation(): void
    {
        foreach ([WorkerConsoleServiceProvider::class, WorkerLifecycleConsoleServiceProvider::class] as $class) {
            $path = new \ReflectionClass($class)->getFileName();
            self::assertIsString($path);
            $source = \file_get_contents($path);
            self::assertIsString($source);
            self::assertStringNotContainsString('Coretsia\\Platform\\Cli\\', $source);
        }
        $source = \file_get_contents(__DIR__ . '/../../composer.json');
        self::assertIsString($source);
        $manifest = \json_decode($source, true, flags: \JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('coretsia/platform-cli', $manifest['require']);
        self::assertSame([
            ['providerClass' => WorkerConsoleServiceProvider::class, 'availability' => 'enabled'],
            ['providerClass' => WorkerLifecycleConsoleServiceProvider::class, 'availability' => 'installed-project'],
        ], $manifest['extra']['coretsia']['consoleProviders']);
    }

    private static function assertLifecycleServices(Container $container): WorkerControlClient
    {
        self::assertInstanceOf(WorkerServiceFactory::class, $container->get(self::FACTORY_ID));
        $client = $container->get(WorkerControlClient::class);
        self::assertInstanceOf(WorkerControlClient::class, $client);
        self::assertSame($client, $container->get(WorkerControlClientInterface::class));

        foreach (self::LIFECYCLE_SERVICES as $class => [$id, , , $property]) {
            $service = $container->get($id);
            self::assertInstanceOf($class, $service);
            self::assertSame(
                $service,
                new \ReflectionProperty(WorkerControlClient::class, $property)->getValue($client),
            );
        }
        foreach (self::LIFECYCLE_COMMANDS as $class) {
            $command = $container->get($class);
            self::assertInstanceOf($class, $command);
            self::assertSame($class::NAME, $command->name());
            self::assertSame($client, new \ReflectionProperty($class, 'client')->getValue($command));
        }

        return $client;
    }

    /** @param list<string> $allowedNativeServices */
    private static function assertNoStartupResourceResolution(
        Container $container,
        array $allowedNativeServices = [],
    ): void {
        $nativeBindings = self::bindings(self::definitions(new WorkerServiceProvider()));
        $resolved = new \ReflectionProperty(Container::class, 'resolved')->getValue($container);
        $nativeResolved = \array_keys(\array_intersect_key($resolved, $nativeBindings));

        \sort($nativeResolved, \SORT_STRING);
        \sort($allowedNativeServices, \SORT_STRING);
        self::assertSame($allowedNativeServices, $nativeResolved);
    }

    private static function unusedRoot(): string
    {
        $base = \realpath(\sys_get_temp_dir());
        self::assertIsString($base);
        $root = $base . '/coretsia-worker-console-provider-' . \bin2hex(\random_bytes(8));
        self::assertDirectoryDoesNotExist($root);

        return $root;
    }

    private static function container(string $root, ContainerDefinitionSet $definitions): Container
    {
        return new ContainerBuilder()
            ->instance(RuntimePathContext::class, new RuntimePathContext($root, $root . '/var/cache/console'))
            ->instance(TracerPortInterface::class, new NoopTracer())
            ->instance(MeterPortInterface::class, new NoopMeter())
            ->instance(LoggerInterface::class, new NoopLogger())
            ->instance(Stopwatch::class, new Stopwatch())
            ->applyDefinitions($definitions)
            ->build();
    }

    private static function definitions(ContainerDefinitionProviderInterface ...$providers): ContainerDefinitionSet
    {
        $definitions = new ContainerDefinitionBuilder();
        $context = new ContainerDefinitionContext([]);
        foreach ($providers as $provider) {
            $provider->define($definitions, $context);
        }

        return $definitions->build();
    }

    /**
     * @param class-string<WorkerStartCommand|WorkerStopCommand|WorkerStatusCommand|WorkerHealthCommand> $class
     * @param array<string, mixed> $scope
     *
     * @return array<string, mixed>
     */
    private static function metadata(string $class, array $scope): array
    {
        self::assertSame($scope, $class::SCOPE);
        $constant = new \ReflectionClassConstant($class, 'SCOPE');
        self::assertTrue($constant->isPublic());
        self::assertSame('array', (string) $constant->getType());
        self::assertSame([], $class::ARGUMENTS);
        self::assertSame([], $class::OPTIONS);
        \ksort($scope, \SORT_STRING);

        return [
            'arguments' => $class::ARGUMENTS,
            'group' => $class::GROUP,
            'hidden' => $class::HIDDEN,
            'name' => $class::NAME,
            'options' => [],
            'scope' => $scope,
            'summary' => $class::SUMMARY,
        ];
    }

    /**
     * @param list<string> $arguments
     *
     * @return array<string, mixed>
     */
    private static function factory(string $id, string $factory, string $method, array $arguments): array
    {
        return [
            'arguments' => \array_map(
                static fn (string $serviceId): array => ContainerValueReference::service($serviceId)->toArray(),
                $arguments,
            ),
            'factoryServiceId' => $factory,
            'id' => $id,
            'kind' => 'service.factory.service-method',
            'method' => $method,
            'shared' => true,
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function bindings(ContainerDefinitionSet $set): array
    {
        $bindings = [];
        foreach ($set->toDescriptorStream() as $operation) {
            $id = $operation['id'] ?? $operation['alias'] ?? null;
            if ($id !== null) {
                self::assertArrayNotHasKey($id, $bindings);
                $bindings[$id] = $operation;
            }
        }

        return $bindings;
    }

    /** @return array<string, array<string, mixed>> */
    private static function commandTags(ContainerDefinitionSet $set): array
    {
        $tags = [];
        foreach ($set->toDescriptorStream() as $operation) {
            if ($operation['kind'] !== 'tag' || $operation['tag'] !== ReservedTags::CLI_COMMAND) {
                continue;
            }
            self::assertSame(0, $operation['priority']);
            self::assertArrayNotHasKey($operation['serviceId'], $tags);
            $tags[$operation['serviceId']] = $operation['meta'];
        }

        return $tags;
    }
}
