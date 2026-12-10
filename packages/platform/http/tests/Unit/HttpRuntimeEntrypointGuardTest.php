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

namespace Coretsia\Platform\Http\Tests\Unit;

use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Contracts\Routing\RoutingArtifactReadinessInterface;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Exception\ContainerException;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanEntry;
use Coretsia\Kernel\Runtime\Driver\HttpDriver;
use Coretsia\Kernel\Runtime\Driver\RuntimeDriverContributions;
use Coretsia\Kernel\Runtime\Driver\RuntimeDriverResolver;
use Coretsia\Kernel\Runtime\Exception\RuntimeDriverConflictException;
use Coretsia\Kernel\Runtime\Exception\RuntimeDriverInvalidConfigException;
use Coretsia\Platform\Http\Exception\HttpFactoryReadinessException;
use Coretsia\Platform\Http\Exception\HttpRuntimeReadinessException;
use Coretsia\Platform\Http\Module\HttpModule;
use Coretsia\Platform\Http\Runtime\HttpRuntimeEntrypointGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;

final class HttpRuntimeEntrypointGuardTest extends TestCase
{
    public function testMissingHttpModuleFailsBeforeDriverResolutionOrContainerProbing(): void
    {
        $config = $this->createMock(ConfigRepositoryInterface::class);
        $config->expects(self::never())->method('has');
        $config->expects(self::never())->method('get');
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('has');
        $container->expects(self::never())->method('get');

        try {
            self::guard()->assertEntrypointAllowed(
                $config,
                self::modulePlan(false),
                RuntimeDriverContributions::fromDrivers([], []),
                $container,
            );
        } catch (HttpRuntimeReadinessException $exception) {
            self::assertSame(HttpRuntimeReadinessException::REASON_MODULE_NOT_ENABLED, $exception->reason());
            self::assertSame('http-runtime-module-not-enabled', $exception->getMessage());
            self::assertNull($exception->getPrevious());

            return;
        }

        self::fail('HTTP module selection must precede driver and factory checks.');
    }

    public function testExplicitEmptyContributionsAreAcceptedForClassicHttp(): void
    {
        $config = $this->config('http.classic', 'external');
        $container = $this->compatibleExternalContainer();

        self::guard()->assertEntrypointAllowed(
            $config,
            self::modulePlan(true),
            RuntimeDriverContributions::fromDrivers([], []),
            $container,
        );
    }

    public function testExactCallerSuppliedWorkerHttpContributionIsPreserved(): void
    {
        $config = $this->config('http.classic', 'external');
        $container = $this->compatibleExternalContainer();

        self::guard()->assertEntrypointAllowed(
            $config,
            self::modulePlan(true),
            RuntimeDriverContributions::fromDrivers([HttpDriver::WORKER], []),
            $container,
        );
    }

    public function testModuleNamesDoNotManufactureWorkerDriverContributions(): void
    {
        $plan = self::modulePlan(true, true);
        self::assertTrue($plan->hasEnabledModule('platform.worker'));

        self::guard()->assertEntrypointAllowed(
            $this->config('http.classic', 'external'),
            $plan,
            RuntimeDriverContributions::fromDrivers([], []),
            $this->compatibleExternalContainer(),
        );
    }

    #[DataProvider('conflictingKernelDrivers')]
    public function testIncompatibleWorkerContributionsPreserveCanonicalConflict(
        string $kernelDriver,
        string $expectedReason,
    ): void {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('has');
        $container->expects(self::never())->method('get');

        try {
            self::guard()->assertEntrypointAllowed(
                $this->config($kernelDriver, 'external'),
                self::modulePlan(true),
                RuntimeDriverContributions::fromDrivers([HttpDriver::WORKER], []),
                $container,
            );
        } catch (RuntimeDriverConflictException $exception) {
            self::assertSame(RuntimeDriverConflictException::ERROR_CODE, $exception->errorCode());
            self::assertSame($expectedReason, $exception->reason());
            self::assertContains('http.worker', $exception->activeDriverIds());
            self::assertContains($kernelDriver, $exception->activeDriverIds());

            return;
        }

        self::fail('Kernel driver matrix conflicts must propagate unchanged.');
    }

    /** @return iterable<string, array{string, string}> */
    public static function conflictingKernelDrivers(): iterable
    {
        yield 'swoole' => [
            'http.swoole',
            RuntimeDriverConflictException::REASON_WORKER_HTTP_CONFLICTS_WITH_HTTP_DRIVER,
        ];
        yield 'roadrunner' => [
            'http.roadrunner',
            RuntimeDriverConflictException::REASON_WORKER_HTTP_CONFLICTS_WITH_HTTP_DRIVER,
        ];
        yield 'frankenphp' => [
            'http.frankenphp',
            RuntimeDriverConflictException::REASON_WORKER_HTTP_CONFLICTS_WITH_HTTP_DRIVER,
        ];
    }

    #[DataProvider('invalidKernelDriverConfigurations')]
    public function testCanonicalKernelConfigFailuresAreNotReinterpreted(
        ?string $driver,
        string $reason,
    ): void {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('has');
        $container->expects(self::never())->method('get');

        try {
            self::guard()->assertEntrypointAllowed(
                $this->config($driver, 'external'),
                self::modulePlan(true),
                RuntimeDriverContributions::fromDrivers([], []),
                $container,
            );
        } catch (RuntimeDriverInvalidConfigException $exception) {
            self::assertSame(RuntimeDriverInvalidConfigException::ERROR_CODE, $exception->errorCode());
            self::assertSame($reason, $exception->reason());

            return;
        }

        self::fail('Invalid Kernel HTTP driver must preserve canonical exception taxonomy.');
    }

    /** @return iterable<string, array{?string, string}> */
    public static function invalidKernelDriverConfigurations(): iterable
    {
        yield 'missing' => [null, RuntimeDriverInvalidConfigException::REASON_CONFIG_KEY_MISSING];
        yield 'unknown' => ['http.unknown', RuntimeDriverInvalidConfigException::REASON_CONFIG_KEY_INVALID];
    }

    public function testExternalFactoriesAreCheckedThroughCanonicalInterfaceBindings(): void
    {
        self::guard()->assertEntrypointAllowed(
            $this->config('http.classic', 'external'),
            self::modulePlan(true),
            RuntimeDriverContributions::fromDrivers([], []),
            $this->compatibleExternalContainer(),
        );
    }

    public function testExistingIncompatibleFactoryValuesFailClosed(): void
    {
        $cases = [
            [
                new \stdClass(),
                $this->createStub(StreamFactoryInterface::class),
                [ResponseFactoryInterface::class],
            ],
            [
                $this->createStub(ResponseFactoryInterface::class),
                new \stdClass(),
                [ResponseFactoryInterface::class, StreamFactoryInterface::class],
            ],
        ];

        foreach ($cases as [$response, $stream, $expectedLookups]) {
            $seen = [];
            $container = $this->createMock(ContainerInterface::class);
            $container->expects(self::exactly(2))->method('has')->willReturnCallback(
                static fn (string $id): bool => \in_array(
                    $id,
                    [ResponseFactoryInterface::class, StreamFactoryInterface::class],
                    true,
                ),
            );
            $container->expects(self::exactly(\count($expectedLookups)))->method('get')->willReturnCallback(
                static function (string $id) use ($response, $stream, $expectedLookups, &$seen): object {
                    self::assertSame($expectedLookups[\count($seen)], $id);
                    $seen[] = $id;

                    return match ($id) {
                        ResponseFactoryInterface::class => $response,
                        StreamFactoryInterface::class => $stream,
                        default => throw new \LogicException('unexpected-factory-service'),
                    };
                },
            );

            $this->assertFactoryFailure($container, HttpFactoryReadinessException::REASON_CONTRACT_INVALID);
        }
    }

    public function testAbsentFactoryBindingFailsBeforeAnyGet(): void
    {
        foreach (
            [
                [ResponseFactoryInterface::class, [ResponseFactoryInterface::class]],
                [StreamFactoryInterface::class, [ResponseFactoryInterface::class, StreamFactoryInterface::class]],
            ] as [$missing, $probes]
        ) {
            $seen = [];
            $container = $this->createMock(ContainerInterface::class);
            $container->expects(self::exactly(\count($probes)))->method('has')->willReturnCallback(
                static function (string $id) use ($probes, $missing, &$seen): bool {
                    self::assertSame($probes[\count($seen)], $id);
                    $seen[] = $id;

                    return $id !== $missing;
                },
            );
            $container->expects(self::never())->method('get');

            $this->assertFactoryFailure($container, HttpFactoryReadinessException::REASON_CONTRACT_INVALID);
        }
    }

    public function testInvalidHttpFactorySelectionFailsWithoutFactoryResolution(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('has');
        $container->expects(self::never())->method('get');

        try {
            self::guard()->assertEntrypointAllowed(
                $this->config('http.classic', 'auto'),
                self::modulePlan(true),
                RuntimeDriverContributions::fromDrivers([], []),
                $container,
            );
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('http-factory-selection-invalid', $exception->getMessage());

            return;
        }

        self::fail('HTTP factory selection must be explicit.');
    }

    public function testBuiltInFactoryReadinessNeverSilentlyAcceptsAnOverridingBinding(): void
    {
        $expected = HttpRuntimeEntrypointGuard::BUILTIN_FACTORY_CLASSES['nyholm'];
        $available = \class_exists($expected['response']) && \class_exists($expected['stream']);
        $container = $this->createMock(ContainerInterface::class);

        if ($available) {
            $container->expects(self::exactly(2))->method('has')->willReturnCallback(
                static fn (string $id): bool => \in_array(
                    $id,
                    [ResponseFactoryInterface::class, StreamFactoryInterface::class],
                    true,
                ),
            );
            $container->expects(self::once())->method('get')->willReturn(new \stdClass());
        } else {
            $container->expects(self::never())->method('has');
            $container->expects(self::never())->method('get');
        }

        try {
            self::guard()->assertEntrypointAllowed(
                $this->config('http.classic', 'nyholm'),
                self::modulePlan(true),
                RuntimeDriverContributions::fromDrivers([], []),
                $container,
            );
        } catch (HttpFactoryReadinessException $exception) {
            self::assertSame(
                $available
                    ? HttpFactoryReadinessException::REASON_CONTRACT_INVALID
                    : HttpFactoryReadinessException::REASON_IMPLEMENTATION_UNAVAILABLE,
                $exception->reason(),
            );
            self::assertSame('nyholm', $exception->selection());
            self::assertSame($exception->reason(), $exception->getMessage());
            self::assertNull($exception->getPrevious());

            return;
        }

        self::fail('A wrong or unavailable built-in PSR-17 implementation cannot pass readiness.');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testCompatibleButIncorrectBuiltInBindingFailsAtReadiness(): void
    {
        $expected = HttpRuntimeEntrypointGuard::BUILTIN_FACTORY_CLASSES['nyholm'];
        if (!\class_exists($expected['response'])) {
            \class_alias(HttpFactoryAvailabilityFixture::class, $expected['response']);
        }

        $response = $this->createStub(ResponseFactoryInterface::class);
        $stream = $this->createStub(StreamFactoryInterface::class);
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::exactly(2))->method('has')->willReturnCallback(
            static fn (string $id): bool => \in_array(
                $id,
                [ResponseFactoryInterface::class, StreamFactoryInterface::class],
                true,
            ),
        );
        $container->expects(self::exactly(2))->method('get')->willReturnCallback(
            static fn (string $id): object => match ($id) {
                ResponseFactoryInterface::class => $response,
                StreamFactoryInterface::class => $stream,
                default => throw new \LogicException('Unexpected service lookup.'),
            },
        );

        try {
            self::guard()->assertEntrypointAllowed(
                $this->config('http.classic', 'nyholm'),
                self::modulePlan(true),
                RuntimeDriverContributions::fromDrivers([], []),
                $container,
            );
        } catch (HttpFactoryReadinessException $exception) {
            self::assertSame(HttpFactoryReadinessException::REASON_SELECTION_MISMATCH, $exception->reason());
            self::assertSame('nyholm', $exception->selection());
            self::assertSame('http-factory-selection-mismatch', $exception->getMessage());
            self::assertNull($exception->getPrevious());

            return;
        }

        self::fail('Later compatible but incorrect factory bindings must fail readiness.');
    }

    public function testRequestConstructionFactoriesUseOnlyTheDedicatedReadinessBoundary(): void
    {
        $ordinary = $this->containerWithBindings(
            [
                ResponseFactoryInterface::class => $this->createStub(ResponseFactoryInterface::class),
                StreamFactoryInterface::class => $this->createStub(StreamFactoryInterface::class),
            ],
            [ResponseFactoryInterface::class, StreamFactoryInterface::class],
        );
        self::guard()->assertEntrypointAllowed(
            $this->config('http.classic', 'external'),
            self::modulePlan(true),
            RuntimeDriverContributions::fromDrivers([], []),
            $ordinary,
        );

        $requestFactories = $this->containerWithBindings(
            [
                ServerRequestFactoryInterface::class => $this->createStub(ServerRequestFactoryInterface::class),
                UriFactoryInterface::class => $this->createStub(UriFactoryInterface::class),
            ],
            [ServerRequestFactoryInterface::class, UriFactoryInterface::class],
        );
        self::guard()->assertServerRequestFactoriesAllowed(
            $this->config('http.classic', 'external'),
            $requestFactories,
        );
    }

    public function testMissingExternalRequestFactoryBindingsFailBeforeAnyGet(): void
    {
        foreach (
            [
                [ServerRequestFactoryInterface::class, [ServerRequestFactoryInterface::class]],
                [UriFactoryInterface::class, [ServerRequestFactoryInterface::class, UriFactoryInterface::class]],
            ] as [$missing, $probes]
        ) {
            $seen = [];
            $container = $this->createMock(ContainerInterface::class);
            $container->expects(self::exactly(\count($probes)))->method('has')->willReturnCallback(
                static function (string $id) use ($probes, $missing, &$seen): bool {
                    self::assertSame($probes[\count($seen)], $id);
                    $seen[] = $id;

                    return $id !== $missing;
                },
            );
            $container->expects(self::never())->method('get');

            try {
                self::guard()->assertServerRequestFactoriesAllowed(
                    $this->config('http.classic', 'external'),
                    $container,
                );
                self::fail('Missing external request factory bindings must be rejected.');
            } catch (HttpFactoryReadinessException $exception) {
                self::assertSame(HttpFactoryReadinessException::REASON_CONTRACT_INVALID, $exception->reason());
                self::assertSame('external', $exception->selection());
                self::assertSame('http-factory-contract-invalid', $exception->getMessage());
                self::assertNull($exception->getPrevious());
            }
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSelectedBuiltInRequestFactoriesRejectIncompatibleAndMismatchedBindings(): void
    {
        $selected = HttpRuntimeEntrypointGuard::BUILTIN_FACTORY_CLASSES['nyholm']['serverRequest'];
        if (!\class_exists($selected)) {
            \class_alias(HttpFactoryAvailabilityFixture::class, $selected);
        }

        $incompatible = $this->createMock(ContainerInterface::class);
        $incompatible->expects(self::exactly(2))->method('has')->willReturnCallback(
            static fn (string $id): bool => \in_array(
                $id,
                [ServerRequestFactoryInterface::class, UriFactoryInterface::class],
                true,
            ),
        );
        $incompatible->expects(self::once())->method('get')
            ->with(ServerRequestFactoryInterface::class)
            ->willReturn(new \stdClass());

        try {
            self::guard()->assertServerRequestFactoriesAllowed(
                $this->config('http.classic', 'nyholm'),
                $incompatible,
            );
            self::fail('An incompatible selected server-request factory must be rejected.');
        } catch (HttpFactoryReadinessException $exception) {
            self::assertSame(HttpFactoryReadinessException::REASON_CONTRACT_INVALID, $exception->reason());
            self::assertSame('nyholm', $exception->selection());
        }

        $serverRequests = $this->createStub(ServerRequestFactoryInterface::class);
        $uris = $this->createStub(UriFactoryInterface::class);
        $mismatched = $this->createMock(ContainerInterface::class);
        $mismatched->expects(self::exactly(2))->method('has')->willReturnCallback(
            static fn (string $id): bool => \in_array(
                $id,
                [ServerRequestFactoryInterface::class, UriFactoryInterface::class],
                true,
            ),
        );
        $mismatched->expects(self::exactly(2))->method('get')->willReturnCallback(
            static fn (string $id): object => match ($id) {
                ServerRequestFactoryInterface::class => $serverRequests,
                UriFactoryInterface::class => $uris,
                default => throw new \LogicException('unexpected-request-factory-service'),
            },
        );

        try {
            self::guard()->assertServerRequestFactoriesAllowed(
                $this->config('http.classic', 'nyholm'),
                $mismatched,
            );
            self::fail('Compatible but differently selected request factories must be rejected.');
        } catch (HttpFactoryReadinessException $exception) {
            self::assertSame(HttpFactoryReadinessException::REASON_SELECTION_MISMATCH, $exception->reason());
            self::assertSame('nyholm', $exception->selection());
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMissingSelectedBuiltInRequestImplementationDoesNotFallBackToAnotherFactory(): void
    {
        $restoreAutoload = self::hideSelectedFactory('nyholm');
        $unselected = HttpRuntimeEntrypointGuard::BUILTIN_FACTORY_CLASSES['guzzlehttp'];
        foreach (\array_unique(\array_values($unselected)) as $class) {
            if (!\class_exists($class, false)) {
                \class_alias(HttpFactoryAvailabilityFixture::class, $class);
            }
        }

        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('has');
        $container->expects(self::never())->method('get');

        try {
            self::guard()->assertServerRequestFactoriesAllowed(
                $this->config('http.classic', 'nyholm'),
                $container,
            );
            self::fail('An installed unselected factory must not replace the selected implementation.');
        } catch (HttpFactoryReadinessException $exception) {
            self::assertSame(HttpFactoryReadinessException::REASON_IMPLEMENTATION_UNAVAILABLE, $exception->reason());
            self::assertSame('nyholm', $exception->selection());
            self::assertSame('http-factory-implementation-unavailable', $exception->getMessage());
        } finally {
            $restoreAutoload();
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNestedFactoryDependencyFailurePreservesTheContainerInfrastructureBoundary(): void
    {
        $selected = HttpRuntimeEntrypointGuard::BUILTIN_FACTORY_CLASSES['nyholm']['response'];
        if (!\class_exists($selected)) {
            \class_alias(HttpFactoryAvailabilityFixture::class, $selected);
        }

        $failure = new \RuntimeException('nested-factory-dependency-failed');
        $builder = new ContainerBuilder();
        $builder
            ->factory(
                'test.http.factory.dependency',
                static function ($container) use ($failure): never {
                    throw $failure;
                },
            )
            ->factory(
                ResponseFactoryInterface::class,
                static fn ($container): mixed => $container->get('test.http.factory.dependency'),
            )
            ->instance(StreamFactoryInterface::class, $this->createStub(StreamFactoryInterface::class));
        $container = $builder->build();

        try {
            self::guard()->assertEntrypointAllowed(
                $this->config('http.classic', 'nyholm'),
                self::modulePlan(true, false, true),
                RuntimeDriverContributions::fromDrivers([], []),
                $container,
            );
            self::fail('A nested factory dependency failure must remain an infrastructure failure.');
        } catch (ContainerException $exception) {
            self::assertSame('container-factory-failed', $exception->getMessage());
            self::assertSame($failure, $exception->getPrevious());
            self::assertNotInstanceOf(HttpFactoryReadinessException::class, $exception);
            self::assertNotInstanceOf(HttpRuntimeReadinessException::class, $exception);
        }
    }

    public function testSelectedRoutingReadinessRejectsMissingAndIncompatibleBindings(): void
    {
        foreach (['missing', 'incompatible'] as $case) {
            $responses = $this->createStub(ResponseFactoryInterface::class);
            $streams = $this->createStub(StreamFactoryInterface::class);
            $container = $this->createMock(ContainerInterface::class);
            $container->expects(self::exactly(2))->method('has')->willReturnCallback(
                static fn (string $id): bool => \in_array(
                    $id,
                    [ResponseFactoryInterface::class, StreamFactoryInterface::class],
                    true,
                ),
            );
            $container->expects(self::exactly(3))->method('get')->willReturnCallback(
                static function (string $id) use ($responses, $streams, $case): object {
                    return match ($id) {
                        ResponseFactoryInterface::class => $responses,
                        StreamFactoryInterface::class => $streams,
                        RoutingArtifactReadinessInterface::class => $case === 'missing'
                            ? throw new \RuntimeException('routing-readiness-binding-missing')
                            : new \stdClass(),
                        default => throw new \LogicException('unexpected-runtime-service'),
                    };
                },
            );

            try {
                self::guard()->assertEntrypointAllowed(
                    $this->config('http.classic', 'external'),
                    self::modulePlan(true, false, true),
                    RuntimeDriverContributions::fromDrivers([], []),
                    $container,
                );
                self::fail('Selected Routing readiness must require an explicit compatible binding.');
            } catch (HttpRuntimeReadinessException $exception) {
                self::assertSame(
                    $case === 'missing'
                        ? HttpRuntimeReadinessException::REASON_ROUTING_READINESS_UNAVAILABLE
                        : HttpRuntimeReadinessException::REASON_ROUTING_READINESS_INVALID,
                    $exception->reason(),
                );
                self::assertSame($exception->reason(), $exception->getMessage());
                self::assertNull($exception->getPrevious());
            }
        }
    }

    public function testSelectedRoutingResolutionAndAssertionFailuresUseThePublicUnavailableClassification(): void
    {
        $responses = $this->createStub(ResponseFactoryInterface::class);
        $streams = $this->createStub(StreamFactoryInterface::class);
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::exactly(2))->method('has')->willReturnCallback(
            static fn (string $id): bool => \in_array(
                $id,
                [ResponseFactoryInterface::class, StreamFactoryInterface::class],
                true,
            ),
        );
        $container->expects(self::exactly(3))->method('get')->willReturnCallback(
            static function (string $id) use ($responses, $streams): object {
                return match ($id) {
                    ResponseFactoryInterface::class => $responses,
                    StreamFactoryInterface::class => $streams,
                    RoutingArtifactReadinessInterface::class => throw new \RuntimeException(
                        'routing-resolution-failed',
                    ),
                    default => throw new \LogicException('unexpected-runtime-service'),
                };
            },
        );

        try {
            self::guard()->assertEntrypointAllowed(
                $this->config('http.classic', 'external'),
                self::modulePlan(true, false, true),
                RuntimeDriverContributions::fromDrivers([], []),
                $container,
            );
            self::fail('Routing service resolution failures must be classified as unavailable.');
        } catch (HttpRuntimeReadinessException $exception) {
            self::assertSame(HttpRuntimeReadinessException::REASON_ROUTING_READINESS_UNAVAILABLE, $exception->reason());
        }

        $readiness = $this->createMock(RoutingArtifactReadinessInterface::class);
        $readiness->expects(self::once())->method('assertReady')
            ->willThrowException(new \LogicException('routing-assertion-failed'));
        $container = $this->containerWithBindings(
            [
                ResponseFactoryInterface::class => $responses,
                StreamFactoryInterface::class => $streams,
                RoutingArtifactReadinessInterface::class => $readiness,
            ],
            [ResponseFactoryInterface::class, StreamFactoryInterface::class],
        );

        try {
            self::guard()->assertEntrypointAllowed(
                $this->config('http.classic', 'external'),
                self::modulePlan(true, false, true),
                RuntimeDriverContributions::fromDrivers([], []),
                $container,
            );
            self::fail('Routing assertion failures must be classified as unavailable.');
        } catch (HttpRuntimeReadinessException $exception) {
            self::assertSame(HttpRuntimeReadinessException::REASON_ROUTING_READINESS_UNAVAILABLE, $exception->reason());
            self::assertNull($exception->getPrevious());
        }
    }

    public function testUnselectedRoutingNeverResolvesItsReadinessService(): void
    {
        $container = $this->containerWithBindings(
            [
                ResponseFactoryInterface::class => $this->createStub(ResponseFactoryInterface::class),
                StreamFactoryInterface::class => $this->createStub(StreamFactoryInterface::class),
            ],
            [ResponseFactoryInterface::class, StreamFactoryInterface::class],
        );

        self::guard()->assertEntrypointAllowed(
            $this->config('http.classic', 'external'),
            self::modulePlan(true),
            RuntimeDriverContributions::fromDrivers([], []),
            $container,
        );
    }

    public function testReadinessExceptionsExposeOnlyExactAdmittedReasonAndSelectionTokens(): void
    {
        $factoryFailures = [
            [
                HttpFactoryReadinessException::implementationUnavailable('nyholm'),
                HttpFactoryReadinessException::REASON_IMPLEMENTATION_UNAVAILABLE,
                'http-factory-implementation-unavailable',
                'nyholm',
            ],
            [
                HttpFactoryReadinessException::contractInvalid('external'),
                HttpFactoryReadinessException::REASON_CONTRACT_INVALID,
                'http-factory-contract-invalid',
                'external',
            ],
            [
                HttpFactoryReadinessException::selectionMismatch('slim'),
                HttpFactoryReadinessException::REASON_SELECTION_MISMATCH,
                'http-factory-selection-mismatch',
                'slim',
            ],
        ];

        foreach ($factoryFailures as [$exception, $reason, $message, $selection]) {
            self::assertSame($message, $reason);
            self::assertSame($reason, $exception->reason());
            self::assertSame($message, $exception->getMessage());
            self::assertSame($selection, $exception->selection());
            self::assertNull($exception->getPrevious());
        }

        $runtimeFailures = [
            [
                HttpRuntimeReadinessException::moduleNotEnabled(),
                HttpRuntimeReadinessException::REASON_MODULE_NOT_ENABLED,
                'http-runtime-module-not-enabled',
            ],
            [
                HttpRuntimeReadinessException::routingInvalid(),
                HttpRuntimeReadinessException::REASON_ROUTING_READINESS_INVALID,
                'http-routing-artifact-readiness-invalid',
            ],
            [
                HttpRuntimeReadinessException::routingUnavailable(),
                HttpRuntimeReadinessException::REASON_ROUTING_READINESS_UNAVAILABLE,
                'http-routing-artifact-readiness-unavailable',
            ],
        ];

        foreach ($runtimeFailures as [$exception, $reason, $message]) {
            self::assertSame($message, $reason);
            self::assertSame($reason, $exception->reason());
            self::assertSame($message, $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }

    private function assertFactoryFailure(ContainerInterface $container, string $expected): void
    {
        try {
            self::guard()->assertEntrypointAllowed(
                $this->config('http.classic', 'external'),
                self::modulePlan(true),
                RuntimeDriverContributions::fromDrivers([], []),
                $container,
            );
        } catch (HttpFactoryReadinessException $exception) {
            self::assertSame($expected, $exception->reason());
            self::assertSame('external', $exception->selection());
            self::assertSame($expected, $exception->getMessage());
            self::assertNull($exception->getPrevious());

            return;
        }

        self::fail('Incompatible PSR-17 services must be rejected.');
    }

    /**
     * @param array<string, object> $services
     * @param list<class-string> $factoryContracts
     */
    private function containerWithBindings(array $services, array $factoryContracts): ContainerInterface
    {
        $container = $this->createMock(ContainerInterface::class);
        $factoryIndex = 0;
        $container->expects(self::exactly(\count($factoryContracts)))->method('has')
            ->willReturnCallback(
                static function (string $id) use ($factoryContracts, $services, &$factoryIndex): bool {
                    self::assertSame($factoryContracts[$factoryIndex++], $id);

                    return \array_key_exists($id, $services);
                },
            );

        $serviceIds = \array_keys($services);
        $serviceIndex = 0;
        $container->expects(self::exactly(\count($serviceIds)))->method('get')
            ->willReturnCallback(
                static function (string $id) use ($serviceIds, $services, &$serviceIndex): mixed {
                    self::assertSame($serviceIds[$serviceIndex++], $id);

                    return $services[$id];
                },
            );

        return $container;
    }

    private function compatibleExternalContainer(): ContainerInterface
    {
        $response = $this->createStub(ResponseFactoryInterface::class);
        $stream = $this->createStub(StreamFactoryInterface::class);
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::exactly(2))->method('has')->willReturnCallback(
            static fn (string $id): bool => \in_array(
                $id,
                [ResponseFactoryInterface::class, StreamFactoryInterface::class],
                true,
            ),
        );
        $container->expects(self::exactly(2))->method('get')->willReturnCallback(
            static fn (string $id): object => match ($id) {
                ResponseFactoryInterface::class => $response,
                StreamFactoryInterface::class => $stream,
                default => throw new \LogicException('Unexpected container service lookup.'),
            },
        );

        return $container;
    }

    private function config(?string $kernelDriver, string $factory): ConfigRepositoryInterface
    {
        $config = $this->createStub(ConfigRepositoryInterface::class);
        $config->method('has')->willReturnCallback(
            static fn (string $key): bool => $key === 'kernel.runtime.http_driver' && $kernelDriver !== null,
        );
        $config->method('get')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => match ($key) {
                'kernel.runtime.http_driver' => $kernelDriver,
                'http.factory' => $factory,
                default => $default,
            },
        );

        return $config;
    }

    private static function guard(): HttpRuntimeEntrypointGuard
    {
        return new HttpRuntimeEntrypointGuard(new RuntimeDriverResolver());
    }

    private static function modulePlan(
        bool $withHttp,
        bool $withWorker = false,
        bool $withRouting = false,
    ): ModulePlan {
        $names = $withHttp ? [HttpModule::MODULE_ID] : ['core.kernel'];
        if ($withWorker) {
            $names[] = 'platform.worker';
        }
        if ($withRouting) {
            $names[] = 'platform.routing';
        }
        $ids = \array_map(static fn (string $name): ModuleId => ModuleId::fromString($name), $names);

        return new ModulePlan(
            app: 'web',
            enabled: $ids,
            excluded: [],
            topologicalOrder: $ids,
            modules: \array_map(
                static fn (ModuleId $id): ModulePlanEntry => new ModulePlanEntry(
                    moduleId: $id,
                    composerName: match ($id->value()) {
                        HttpModule::MODULE_ID => 'coretsia/platform-http',
                        'platform.worker' => 'coretsia/platform-worker',
                        'platform.routing' => 'coretsia/platform-routing',
                        default => 'coretsia/core-kernel',
                    },
                ),
                $ids,
            ),
        );
    }

    /** @return \Closure(): void */
    private static function hideSelectedFactory(string $selection): \Closure
    {
        $blocked = \array_values(\array_unique(HttpRuntimeEntrypointGuard::BUILTIN_FACTORY_CLASSES[$selection]));
        foreach ($blocked as $class) {
            self::assertFalse(\class_exists($class, false));
        }

        $autoloaders = \spl_autoload_functions();
        foreach ($autoloaders as $loader) {
            \spl_autoload_unregister($loader);
        }

        $filtered = static function (string $class) use ($blocked, $autoloaders): void {
            if (\in_array($class, $blocked, true)) {
                return;
            }

            foreach ($autoloaders as $loader) {
                $loader($class);
                if (
                    \class_exists($class, false)
                    || \interface_exists($class, false)
                    || \trait_exists($class, false)
                    || \enum_exists($class, false)
                ) {
                    return;
                }
            }
        };
        \spl_autoload_register($filtered);

        return static function () use ($filtered, $autoloaders): void {
            \spl_autoload_unregister($filtered);
            foreach ($autoloaders as $loader) {
                \spl_autoload_register($loader);
            }
        };
    }
}

/** Test-only class identity for the missing-vendor readiness branch. */
final class HttpFactoryAvailabilityFixture
{
}
