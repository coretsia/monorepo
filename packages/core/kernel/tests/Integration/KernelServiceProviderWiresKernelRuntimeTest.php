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

namespace Coretsia\Kernel\Tests\Integration;

use Coretsia\Contracts\Context\ContextAccessorInterface;
use Coretsia\Contracts\Context\ContextKeys;
use Coretsia\Contracts\Context\ContextWriterInterface;
use Coretsia\Contracts\Observability\CorrelationIdProviderInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Contracts\Runtime\KernelRuntimeInterface;
use Coretsia\Contracts\Runtime\ResetInterface;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Exception\ContainerException;
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Foundation\Id\CorrelationIdGenerator;
use Coretsia\Foundation\Id\IdGeneratorInterface;
use Coretsia\Foundation\Logging\NoopLogger;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Observability\Tracing\NoopTracer;
use Coretsia\Foundation\Provider\FoundationServiceProvider;
use Coretsia\Foundation\Runtime\Reset\ResetOrchestrator;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Module\ModulePlanResolver;
use Coretsia\Kernel\Module\ModuleResolutionOrchestrator;
use Coretsia\Kernel\Module\ModuleSelectionFactory;
use Coretsia\Kernel\Module\Preset\PresetNamespaceResolver;
use Coretsia\Kernel\Provider\KernelServiceProvider;
use Coretsia\Kernel\Runtime\Driver\RuntimeDriverResolver;
use Coretsia\Kernel\Runtime\Exception\KernelRuntimeException;
use Coretsia\Kernel\Runtime\Exception\UnitOfWorkContextInvalidException;
use Coretsia\Kernel\Runtime\Hook\HookInvoker;
use Coretsia\Kernel\Runtime\KernelRuntime;
use Coretsia\Kernel\Runtime\UnitOfWorkType;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class KernelServiceProviderWiresKernelRuntimeTest extends TestCase
{
    public function testProviderRegistersKernelRuntimeServicesAndInterfaceBinding(): void
    {
        $resetSpy = new KernelServiceProviderWiresKernelRuntimeResetSpy();
        $container = self::container($resetSpy, self::validConfig());

        self::assertTrue($container->has(KernelRuntime::class));
        self::assertTrue($container->has(HookInvoker::class));
        self::assertTrue($container->has(KernelRuntimeInterface::class));
        self::assertTrue($container->has(RuntimeDriverResolver::class));

        $runtime = $container->get(KernelRuntime::class);
        $hooks = $container->get(HookInvoker::class);
        $runtimePort = $container->get(KernelRuntimeInterface::class);
        $runtimeDriverResolver = $container->get(RuntimeDriverResolver::class);

        self::assertInstanceOf(KernelRuntime::class, $runtime);
        self::assertInstanceOf(HookInvoker::class, $hooks);
        self::assertInstanceOf(KernelRuntime::class, $runtimePort);
        self::assertInstanceOf(KernelRuntimeInterface::class, $runtimePort);
        self::assertSame($runtime, $runtimePort);
        self::assertInstanceOf(RuntimeDriverResolver::class, $runtimeDriverResolver);
    }

    public function testRuntimeDriverResolverIsStatelessAndDoesNotResolveDuringContainerBuild(): void
    {
        $config = self::validConfig();
        $config['kernel']['runtime']['http_driver'] = 'http.invalid-for-resolution';

        $builder = self::builder($config);
        $builder->register(
            new FoundationServiceProvider(),
            new KernelServiceProvider(),
        );

        $container = $builder->build();
        $resolver = $container->get(RuntimeDriverResolver::class);

        self::assertInstanceOf(RuntimeDriverResolver::class, $resolver);

        $reflection = new \ReflectionClass(RuntimeDriverResolver::class);
        $constructor = $reflection->getConstructor();

        self::assertTrue(
            $constructor === null || $constructor->getNumberOfRequiredParameters() === 0,
        );
        self::assertSame([], $reflection->getProperties());
    }

    public function testKernelRuntimeReceivesRequiredDependenciesThroughDi(): void
    {
        $resetSpy = new KernelServiceProviderWiresKernelRuntimeResetSpy();
        $container = self::container($resetSpy, self::validConfig());

        $runtime = $container->get(KernelRuntime::class);

        self::assertInstanceOf(KernelRuntime::class, $runtime);

        self::assertPrivatePropertyInstanceOf(
            runtime: $runtime,
            property: 'resetOrchestrator',
            expectedType: ResetOrchestrator::class,
        );
        $contextWriter = self::service($container, ContextWriterInterface::class);

        self::assertInstanceOf(ContextWriterInterface::class, $contextWriter);
        self::assertSame(self::service($container, ContextStore::class), $contextWriter);
        self::assertSame(self::service($container, ContextAccessorInterface::class), $contextWriter);
        self::assertPrivatePropertySame(
            runtime: $runtime,
            property: 'contextStore',
            expected: $contextWriter,
        );
        self::assertPrivatePropertySame(
            runtime: $runtime,
            property: 'stopwatch',
            expected: self::service($container, Stopwatch::class),
        );
        self::assertPrivatePropertySame(
            runtime: $runtime,
            property: 'uowIds',
            expected: self::service($container, IdGeneratorInterface::class),
        );
        self::assertPrivatePropertySame(
            runtime: $runtime,
            property: 'correlationIdProvider',
            expected: self::service($container, CorrelationIdProviderInterface::class),
        );
        self::assertPrivatePropertySame(
            runtime: $runtime,
            property: 'correlationIds',
            expected: self::service($container, CorrelationIdGenerator::class),
        );
        self::assertPrivatePropertyInstanceOf(
            runtime: $runtime,
            property: 'hooks',
            expectedType: HookInvoker::class,
        );
        self::assertPrivatePropertySame(
            runtime: $runtime,
            property: 'logger',
            expected: self::service($container, LoggerInterface::class),
        );
        self::assertPrivatePropertySame(
            runtime: $runtime,
            property: 'tracer',
            expected: self::service($container, TracerPortInterface::class),
        );
        self::assertPrivatePropertySame(
            runtime: $runtime,
            property: 'meter',
            expected: self::service($container, MeterPortInterface::class),
        );
    }

    public function testKernelRuntimeWritesBaseContextThroughCanonicalBindingAndResetsIt(): void
    {
        $resetSpy = new KernelServiceProviderWiresKernelRuntimeResetSpy();
        $container = self::container($resetSpy, self::validConfig());
        $runtime = $container->get(KernelRuntime::class);
        $accessor = $container->get(ContextAccessorInterface::class);

        self::assertInstanceOf(KernelRuntime::class, $runtime);
        self::assertInstanceOf(ContextAccessorInterface::class, $accessor);

        $result = $runtime->runUnitOfWork(
            type: UnitOfWorkType::HTTP,
            body: static function () use ($accessor, $resetSpy): string {
                self::assertSame(0, $resetSpy->resetCount());
                self::assertSame(UnitOfWorkType::HTTP, $accessor->get(ContextKeys::UOW_TYPE));

                foreach ([ContextKeys::CORRELATION_ID, ContextKeys::UOW_ID] as $key) {
                    $value = $accessor->get($key);
                    self::assertIsString($value);
                    self::assertMatchesRegularExpression('/\A[0-9A-HJKMNP-TV-Z]{26}\z/', $value);
                }

                return 'body-result';
            },
        );

        self::assertSame('body-result', $result);
        self::assertSame(1, $resetSpy->resetCount());
        self::assertBaseContextKeysAreAbsent($accessor);
    }

    public function testKernelRuntimeDoesNotRequireConcreteContextAccessor(): void
    {
        $config = self::validConfig();
        $config['foundation']['container']['autowire_concrete'] = false;
        $config['foundation']['container']['allow_reflection_for_concrete'] = false;
        $builder = self::builder($config);

        $builder->register(
            new FoundationServiceProvider(),
            new KernelServiceProvider(),
        );

        $accessor = new class () implements ContextAccessorInterface {
            public function has(string $key): bool
            {
                return false;
            }

            public function get(string $key): mixed
            {
                return null;
            }
        };
        $builder->instance(ContextAccessorInterface::class, $accessor);

        $writer = new class () implements ContextWriterInterface {
            public function set(string $key, mixed $value): void
            {
            }

            public function remove(string $key): void
            {
            }
        };
        $builder->instance(ContextWriterInterface::class, $writer);

        $container = $builder->build();
        $runtime = $container->get(KernelRuntime::class);

        self::assertInstanceOf(KernelRuntime::class, $runtime);
        self::assertSame($accessor, $container->get(ContextAccessorInterface::class));
        self::assertSame($writer, $container->get(ContextWriterInterface::class));
        self::assertNotSame($container->get(ContextStore::class), $writer);
        self::assertNotSame($accessor, $writer);
        self::assertPrivatePropertySame($runtime, 'contextStore', $writer);
    }

    public function testFoundationNoopObservabilityBindingsAreResolvableForKernelRuntime(): void
    {
        $resetSpy = new KernelServiceProviderWiresKernelRuntimeResetSpy();
        $container = self::container($resetSpy, self::validConfig());

        self::assertInstanceOf(NoopLogger::class, $container->get(LoggerInterface::class));
        self::assertInstanceOf(NoopTracer::class, $container->get(TracerPortInterface::class));
        self::assertInstanceOf(NoopMeter::class, $container->get(MeterPortInterface::class));

        self::assertInstanceOf(KernelRuntime::class, $container->get(KernelRuntime::class));
    }

    public function testModuleResolutionOrchestratorOwnsObservabilityAndSelectedDependenciesThroughFactory(): void
    {
        $container = self::container(
            new KernelServiceProviderWiresKernelRuntimeResetSpy(),
            self::validModulePlanConfig(),
        );
        $orchestrator = $container->get(ModuleResolutionOrchestrator::class);
        self::assertInstanceOf(ModuleResolutionOrchestrator::class, $orchestrator);
        self::assertSame(
            $container->get(TracerPortInterface::class),
            new \ReflectionProperty(
                ModuleResolutionOrchestrator::class,
                'tracer',
            )->getValue($orchestrator),
        );
        self::assertInstanceOf(
            ModulePlanResolver::class,
            new \ReflectionProperty(
                ModuleResolutionOrchestrator::class,
                'modulePlanResolver',
            )->getValue($orchestrator),
        );
        self::assertInstanceOf(
            ModuleSelectionFactory::class,
            new \ReflectionProperty(
                ModuleResolutionOrchestrator::class,
                'moduleSelectionFactory',
            )->getValue($orchestrator),
        );
        self::assertInstanceOf(
            PresetNamespaceResolver::class,
            new \ReflectionProperty(
                ModuleResolutionOrchestrator::class,
                'presetNamespaceResolver',
            )->getValue($orchestrator),
        );
    }

    public function testProviderDoesNotStartUnitOfWorkOrTriggerResetDuringRegistrationBuildOrResolution(): void
    {
        $resetSpy = new KernelServiceProviderWiresKernelRuntimeResetSpy();
        $builder = self::builder(self::validConfig());

        $builder->register(
            new FoundationServiceProvider(),
            new KernelServiceProvider(),
        );

        $builder->instance(
            KernelServiceProviderWiresKernelRuntimeResetSpy::class,
            $resetSpy,
        );
        $builder->tag(
            ReservedTags::KERNEL_RESET,
            KernelServiceProviderWiresKernelRuntimeResetSpy::class,
        );

        self::assertSame(0, $resetSpy->resetCount());

        $container = $builder->build();

        self::assertSame(0, $resetSpy->resetCount());

        $contextStore = $container->get(ContextStore::class);

        self::assertInstanceOf(ContextStore::class, $contextStore);
        self::assertBaseContextKeysAreAbsent($contextStore);

        self::assertInstanceOf(HookInvoker::class, $container->get(HookInvoker::class));
        self::assertInstanceOf(KernelRuntime::class, $container->get(KernelRuntime::class));
        self::assertInstanceOf(KernelRuntime::class, $container->get(KernelRuntimeInterface::class));

        self::assertSame(0, $resetSpy->resetCount());
        self::assertBaseContextKeysAreAbsent($contextStore);
    }

    public function testKernelRuntimeReportsMissingFoundationDependencyDeterministically(): void
    {
        $config = self::validConfig();
        $config['foundation']['container']['autowire_concrete'] = false;
        $config['foundation']['container']['allow_reflection_for_concrete'] = false;

        $builder = self::builder($config);
        $builder->register(new KernelServiceProvider());

        $container = $builder->build();

        try {
            $container->get(KernelRuntime::class);
        } catch (ContainerException $exception) {
            self::assertSame(
                'kernel-runtime-dependency-not-found',
                $exception->getMessage(),
            );

            return;
        }

        self::fail('Expected Kernel runtime dependency resolution to fail deterministically.');
    }

    public function testKernelRuntimeRejectsInvalidRuntimeDependencyTypeDeterministically(): void
    {
        $builder = self::builder(self::validConfig());

        $builder->register(
            new FoundationServiceProvider(),
            new KernelServiceProvider(),
        );
        $builder->instance(
            Stopwatch::class,
            new \stdClass(),
        );

        $container = $builder->build();

        try {
            $container->get(KernelRuntime::class);
        } catch (ContainerException $exception) {
            self::assertSame(
                'kernel-runtime-dependency-invalid',
                $exception->getMessage(),
            );

            return;
        }

        self::fail('Expected Kernel runtime dependency type validation to fail deterministically.');
    }

    public function testKernelRuntimePreservesResetConfigFailurePrecedence(): void
    {
        $config = self::validConfig();
        $config['foundation']['reset']['priority']['enabled'] = 'invalid';

        $builder = self::builder($config);

        $builder->register(
            new FoundationServiceProvider(),
            new KernelServiceProvider(),
        );
        $builder->instance(
            Stopwatch::class,
            new \stdClass(),
        );

        $container = $builder->build();

        try {
            $container->get(KernelRuntime::class);
        } catch (ContainerException $exception) {
            self::assertSame(
                'foundation-reset-priority-enabled-invalid',
                $exception->getMessage(),
            );

            return;
        }

        self::fail('Expected reset configuration validation to fail before later Kernel dependency validation.');
    }

    public function testKernelRuntimeUsesConfiguredUnitOfWorkAttributeMaxDepthThroughDi(): void
    {
        $resetSpy = new KernelServiceProviderWiresKernelRuntimeResetSpy();

        $config = self::validConfig();
        $config['kernel']['uow']['attributes']['max_depth'] = 1;
        $config['kernel']['uow']['attributes']['max_keys'] = 200;

        $container = self::container($resetSpy, $config);

        $runtime = $container->get(KernelRuntime::class);

        self::assertInstanceOf(KernelRuntime::class, $runtime);

        self::assertSame(1, self::privateProperty($runtime, 'attributesMaxDepth'));
        self::assertSame(200, self::privateProperty($runtime, 'attributesMaxKeys'));

        try {
            $runtime->runUnitOfWork(
                type: UnitOfWorkType::HTTP,
                body: static fn (): string => 'unreachable',
                attributes: [
                    'outer' => [
                        'inner' => true,
                    ],
                ],
            );

            self::fail('Expected KernelRuntimeException was not thrown.');
        } catch (KernelRuntimeException $exception) {
            self::assertSame(
                KernelRuntimeException::REASON_INVALID_CONTEXT,
                $exception->reason(),
            );

            self::assertInstanceOf(
                UnitOfWorkContextInvalidException::class,
                $exception->getPrevious(),
            );

            self::assertSame(
                UnitOfWorkContextInvalidException::REASON_ATTRIBUTES_MAX_DEPTH_EXCEEDED,
                $exception->getPrevious()->reason(),
            );
        }
    }

    public function testKernelRuntimeUsesConfiguredUnitOfWorkAttributeMaxKeysThroughDi(): void
    {
        $resetSpy = new KernelServiceProviderWiresKernelRuntimeResetSpy();

        $config = self::validConfig();
        $config['kernel']['uow']['attributes']['max_depth'] = 10;
        $config['kernel']['uow']['attributes']['max_keys'] = 1;

        $container = self::container($resetSpy, $config);

        $runtime = $container->get(KernelRuntime::class);

        self::assertInstanceOf(KernelRuntime::class, $runtime);

        self::assertSame(10, self::privateProperty($runtime, 'attributesMaxDepth'));
        self::assertSame(1, self::privateProperty($runtime, 'attributesMaxKeys'));

        try {
            $runtime->runUnitOfWork(
                type: UnitOfWorkType::HTTP,
                body: static fn (): string => 'unreachable',
                attributes: [
                    'first' => 1,
                    'second' => 2,
                ],
            );

            self::fail('Expected KernelRuntimeException was not thrown.');
        } catch (KernelRuntimeException $exception) {
            self::assertSame(
                KernelRuntimeException::REASON_INVALID_CONTEXT,
                $exception->reason(),
            );

            self::assertInstanceOf(
                UnitOfWorkContextInvalidException::class,
                $exception->getPrevious(),
            );

            self::assertSame(
                UnitOfWorkContextInvalidException::REASON_ATTRIBUTES_MAX_KEYS_EXCEEDED,
                $exception->getPrevious()->reason(),
            );
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function container(
        KernelServiceProviderWiresKernelRuntimeResetSpy $resetSpy,
        array $config,
    ): Container {
        $builder = self::builder($config);

        $builder->register(
            new FoundationServiceProvider(),
            new KernelServiceProvider(),
        );

        $builder->instance(
            KernelServiceProviderWiresKernelRuntimeResetSpy::class,
            $resetSpy,
        );
        $builder->tag(
            ReservedTags::KERNEL_RESET,
            KernelServiceProviderWiresKernelRuntimeResetSpy::class,
        );

        return $builder->build();
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function builder(
        array $config,
    ): ContainerBuilder {
        return new ContainerBuilder(config: $config);
    }

    /**
     * @return array<string, mixed>
     */
    private static function validConfig(): array
    {
        return [
            'foundation' => [
                'container' => [
                    'autowire_concrete' => true,
                    'allow_reflection_for_concrete' => true,
                ],
                'ids' => [
                    'default' => 'ulid',
                ],
                'reset' => [
                    'tag' => ReservedTags::KERNEL_RESET,
                    'priority' => [
                        'enabled' => false,
                    ],
                ],
            ],
            'kernel' => [
                'uow' => [
                    'attributes' => [
                        'max_depth' => 10,
                        'max_keys' => 200,
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function validModulePlanConfig(): array
    {
        $config = self::validConfig();

        $kernelConfig = require \dirname(__DIR__, 2)
            . \DIRECTORY_SEPARATOR
            . 'config'
            . \DIRECTORY_SEPARATOR
            . 'kernel.php';

        self::assertIsArray($kernelConfig);

        $config['kernel'] = $kernelConfig;

        return $config;
    }

    private static function service(Container $container, string $id): object
    {
        self::assertTrue($container->has($id));

        $service = $container->get($id);

        self::assertIsObject($service);

        return $service;
    }

    private static function assertPrivatePropertySame(
        KernelRuntime $runtime,
        string $property,
        object $expected,
    ): void {
        self::assertSame(
            $expected,
            self::privateProperty($runtime, $property),
        );
    }

    private static function assertPrivatePropertyInstanceOf(
        KernelRuntime $runtime,
        string $property,
        string $expectedType,
    ): void {
        self::assertInstanceOf(
            $expectedType,
            self::privateProperty($runtime, $property),
        );
    }

    private static function privateProperty(KernelRuntime $runtime, string $property): mixed
    {
        $reflection = new \ReflectionProperty($runtime, $property);

        return $reflection->getValue($runtime);
    }

    private static function assertBaseContextKeysAreAbsent(ContextAccessorInterface $contextStore): void
    {
        self::assertFalse($contextStore->has(ContextKeys::CORRELATION_ID));
        self::assertFalse($contextStore->has(ContextKeys::UOW_ID));
        self::assertFalse($contextStore->has(ContextKeys::UOW_TYPE));
    }
}

final class KernelServiceProviderWiresKernelRuntimeResetSpy implements ResetInterface
{
    private int $resetCount = 0;

    public function reset(): void
    {
        ++$this->resetCount;
    }

    public function resetCount(): int
    {
        return $this->resetCount;
    }
}
