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

namespace Coretsia\Platform\Http\Tests\Integration;

use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Context\ContextKeys;
use Coretsia\Contracts\Observability\CorrelationIdProviderInterface;
use Coretsia\Contracts\Observability\Errors\ErrorDescriptor;
use Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface;
use Coretsia\Contracts\Observability\Errors\ErrorSeverity;
use Coretsia\Contracts\Runtime\Hook\AfterUowHookInterface;
use Coretsia\Contracts\Runtime\KernelRuntimeInterface;
use Coretsia\Contracts\Runtime\ResetInterface;
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Foundation\Id\CorrelationIdGenerator;
use Coretsia\Foundation\Id\IdGeneratorInterface;
use Coretsia\Foundation\Id\UlidGenerator;
use Coretsia\Foundation\Logging\NoopLogger;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Observability\Tracing\NoopTracer;
use Coretsia\Foundation\Runtime\Reset\ResetOrchestrator;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Runtime\Hook\HookInvoker;
use Coretsia\Kernel\Runtime\KernelRuntime;
use Coretsia\Platform\Errors\ErrorHandler;
use Coretsia\Platform\Errors\Mapper\ExceptionMapperRegistry;
use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\Error\HttpExceptionMapper;
use Coretsia\Platform\Http\Exception\InvalidMethodOverrideException;
use Coretsia\Platform\Http\HttpKernel;
use Coretsia\Platform\Http\MethodOverride\MethodOverridePolicy;
use Coretsia\Platform\Http\Middleware\HttpMiddlewareStackBuilder;
use Coretsia\Platform\Http\Middleware\MethodOverrideMiddleware;
use Coretsia\Platform\Http\Middleware\Pipeline;
use Coretsia\Platform\Http\Observability\HttpAccessLogWriter;
use Coretsia\Platform\Http\Observability\HttpRequestMetricsRecorder;
use Coretsia\Platform\Http\Observability\HttpRequestSpanRecorder;
use Coretsia\Platform\Http\RequestId\RequestIdPolicy;
use Coretsia\Platform\Http\Response\HttpResponseFinalizer;
use Coretsia\Platform\Http\Tests\Support\SystemEndpointRecordingRouter;
use Coretsia\Platform\Http\Tests\Support\SystemEndpointRuntimeFixture;
use Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class InvalidMethodOverrideTriggersCanonicalErrorFlowTest extends TestCase
{
    private const string PATH = SystemEndpointRecordingRouter::PATH;
    private const string ORIGIN = 'https://client.example.test';
    private const string HEADER = 'X-Private-Override-Source';
    private const string PARAM = 'private_override_source';
    private const string PRIVATE_HEADER_VALUE = 'PRIVATE_REJECTED_HEADER_METHOD';
    private const string PRIVATE_QUERY_VALUE = 'PRIVATE_REJECTED_QUERY_METHOD';
    private const string PRIVATE_QUERY_FRAGMENT = 'private-unrelated-query-value';
    private const string PRIVATE_BODY = 'private-override-body';
    private const string PRIVATE_PARSED_BODY = 'private-override-parsed-body';
    private const string PRIVATE_FAILURE = 'private-override-infrastructure-failure';
    private const string CODE = 'CORETSIA_HTTP_METHOD_OVERRIDE_INVALID';
    private const string REASON = 'http-method-override-invalid';
    private const string MESSAGE = 'CORETSIA_HTTP_METHOD_OVERRIDE_INVALID: http-method-override-invalid';
    private const string SPAN = 'http.method_override';
    private const string APPLIED = 'http.method_override.applied_total';
    private const string INVALID = 'http.method_override.invalid_total';
    private const string WARNING = 'http.method_override.invalid';

    #[DataProvider('invalidSources')]
    public function testInvalidSourcesUseTheCanonicalSelectedOrFatalErrorFlow(
        string $mode,
        bool $selected,
        string $source,
    ): void {
        $fixture = $this->boot($mode, $selected);
        try {
            $this->assertCanonicalComposition($fixture, $selected);
            [$request, $query] = $this->invalidRequest($fixture, $source);
            $observed = null;
            $kernel = $selected
                ? $fixture->kernel()
                : $this->kernel($fixture, $fixture->runtime(), $this->observedFatalPipeline($fixture, $observed));
            $failure = null;
            $response = null;

            if ($selected) {
                $response = $kernel->handle($request);
                self::assertProblem($response, 400, 'Bad Request');
                self::assertSame([400], $fixture->factories()->statuses);
                self::assertSame([(string) $response->getBody()], $fixture->factories()->bodies);
                $descriptor = self::assertReported($fixture);
                self::assertNoApplicationDispatch($fixture);
            } else {
                try {
                    $kernel->handle($request);
                    self::fail('The original method override exception must escape without Problem Details.');
                } catch (InvalidMethodOverrideException $actual) {
                    $failure = $actual;
                    self::assertSame($observed, $failure);
                    self::assertCanonicalException($failure);
                }

                self::assertNotNull($failure);
                $mapper = $fixture->container->get(HttpExceptionMapper::class);
                $descriptor = $mapper->map($failure);
                self::assertInstanceOf(ErrorDescriptor::class, $descriptor);
                self::assertDescriptor($descriptor);
                $registered = $fixture->container->get(ExceptionMapperRegistry::class)->map($failure);
                self::assertInstanceOf(ErrorDescriptor::class, $registered);
                self::assertSame($descriptor->toArray(), $registered->toArray());
                self::assertNoNormalization($fixture);
                self::assertSame([], $fixture->factories()->statuses);
                self::assertSame([], $fixture->factories()->bodies);
            }
            self::assertSame('POST', $request->getMethod());
            self::assertSame([], $fixture->requestProbe->methodReplacements);
            self::assertOverrideObservations($fixture, 'invalid');
            self::assertCompletion(
                $fixture,
                $selected ? 400 : 'unknown',
                $selected ? 'handled_error' : 'fatal_error',
                $failure,
            );
            self::assertNoPrivateData($fixture, $query, $descriptor, $response, $failure);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, string}> */
    public static function invalidSources(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach ([true, false] as $selected) {
                foreach (['header', 'query', 'repeated-query', 'bracketed-query', 'malformed-name'] as $source) {
                    yield $mode . '-' . ($selected ? 'selected' : 'fatal') . '-' . $source => [
                        $mode,
                        $selected,
                        $source,
                    ];
                }
            }
        }
    }

    #[DataProvider('observationFailures')]
    public function testIndependentObservabilityFailuresCannotSuppressCanonicalInvalidDecision(
        string $mode,
        bool $selected,
        string $operation,
    ): void {
        $fixture = $this->boot($mode, $selected, [$operation => true]);
        try {
            [$request, $query] = $this->invalidRequest($fixture, 'header');
            $observed = null;
            $kernel = $selected
                ? $fixture->kernel()
                : $this->kernel($fixture, $fixture->runtime(), $this->observedFatalPipeline($fixture, $observed));
            $response = null;
            $failure = null;

            if ($selected) {
                $response = $kernel->handle($request);
                self::assertProblem($response, 400, 'Bad Request');
                self::assertSame([400], $fixture->factories()->statuses);
                $descriptor = self::assertReported($fixture, $operation);
                self::assertNoApplicationDispatch($fixture);
            } else {
                try {
                    $kernel->handle($request);
                    self::fail('An observability failure must not replace the original exception.');
                } catch (InvalidMethodOverrideException $actual) {
                    $failure = $actual;
                    self::assertSame($observed, $failure);
                    self::assertCanonicalException($failure);
                }

                self::assertNotNull($failure);
                $descriptor = $fixture->container->get(HttpExceptionMapper::class)->map($failure);
                self::assertInstanceOf(ErrorDescriptor::class, $descriptor);
                self::assertDescriptor($descriptor);
                self::assertNoNormalization($fixture);
                self::assertSame([], $fixture->factories()->statuses);
                self::assertSame([], $fixture->factories()->bodies);
            }

            self::assertSame([], $fixture->requestProbe->methodReplacements);
            self::assertOverrideObservations($fixture, 'invalid', $operation);
            self::assertCompletion(
                $fixture,
                $selected ? 400 : 'unknown',
                $selected ? 'handled_error' : 'fatal_error',
                $failure,
                $operation,
            );
            self::assertNoPrivateData($fixture, $query, $descriptor, $response, $failure);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, string}> */
    public static function observationFailures(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach ([true, false] as $selected) {
                foreach (
                    [
                        'throwSpanStart',
                        'throwSpanAttribute',
                        'throwSpanEnd',
                        'throwMeter',
                        'throwLogger',
                    ] as $operation
                ) {
                    yield $mode . '-' . ($selected ? 'selected' : 'fatal') . '-' . $operation => [
                        $mode,
                        $selected,
                        $operation,
                    ];
                }
            }
        }
    }

    #[DataProvider('infrastructureCases')]
    public function testUnexpectedPsr7FailuresRetainInfrastructureClassification(
        string $mode,
        bool $selected,
        string $stage,
    ): void {
        $fixture = $this->boot($mode, $selected);
        try {
            $primary = new \RuntimeException(self::PRIVATE_FAILURE);
            $uri = $this->createStub(UriInterface::class);
            $uri->method('getScheme')->willReturn('http');
            $uri->method('getPath')->willReturn(self::PATH);
            $uri->method('getHost')->willReturn('example.test');
            $uri->method('getAuthority')->willReturn('example.test');
            if ($stage === 'query') {
                $uri->method('getQuery')->willThrowException($primary);
            } else {
                $uri->method('getQuery')->willReturn('');
                $fixture->requestProbe->withMethodFailure = $primary;
            }
            $request = $fixture->request(
                'POST',
                self::PATH,
                headers: ['Origin' => [self::ORIGIN], self::HEADER => ['PATCH']],
                requestUri: $uri,
            );
            $observed = null;
            $kernel = $selected
                ? $fixture->kernel()
                : $this->kernel($fixture, $fixture->runtime(), $this->observedFatalPipeline($fixture, $observed));
            $response = null;
            $descriptor = null;

            self::assertNull($fixture->container->get(HttpExceptionMapper::class)->map($primary));
            self::assertNull($fixture->container->get(ExceptionMapperRegistry::class)->map($primary));
            if ($selected) {
                $response = $kernel->handle($request);
                self::assertProblem($response, 500, 'Internal Server Error');
                self::assertSame([500], $fixture->factories()->statuses);
                $reports = $fixture->reporter()->reports;
                self::assertCount(1, $reports);
                $descriptor = $reports[0][0];
                self::assertSame([
                    'code' => 'CORETSIA_UNHANDLED_EXCEPTION',
                    'extensions' => [],
                    'httpStatus' => null,
                    'message' => 'Unhandled exception.',
                    'schemaVersion' => 1,
                    'severity' => ErrorSeverity::Error->value,
                ], $descriptor->toArray());
                self::assertSame([
                    ['error.map_total', 1, ['operation' => 'map', 'outcome' => 'fallback']],
                ], $fixture->recordingMeter()->incrementsFor('error.map_total'));
                self::assertNoApplicationDispatch($fixture);
            } else {
                try {
                    $kernel->handle($request);
                    self::fail('Unexpected PSR-7 failure must propagate unchanged.');
                } catch (\RuntimeException $actual) {
                    self::assertSame($primary, $actual);
                    self::assertSame($observed, $actual);
                    self::assertSame(\RuntimeException::class, $actual::class);
                }
                self::assertNoNormalization($fixture);
                self::assertSame([], $fixture->factories()->statuses);
                self::assertSame([], $fixture->factories()->bodies);
            }

            self::assertSame(
                $stage === 'query' ? [] : [['POST', 'PATCH']],
                $fixture->requestProbe->methodReplacements,
            );
            self::assertSame('POST', $request->getMethod());
            self::assertOverrideObservations($fixture, 'failed');
            self::assertCompletion(
                $fixture,
                $selected ? 500 : 'unknown',
                $selected ? 'handled_error' : 'fatal_error',
                $selected ? null : $primary,
            );
            // The unexpected primary retains its identity and message; only
            // public diagnostics and observability must omit that message.
            self::assertNoPrivateData($fixture, '', $descriptor, $response);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, string}> */
    public static function infrastructureCases(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach ([true, false] as $selected) {
                foreach (['query', 'with-method'] as $stage) {
                    yield $mode . '-' . ($selected ? 'selected' : 'fatal') . '-' . $stage => [
                        $mode,
                        $selected,
                        $stage,
                    ];
                }
            }
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testRealKernelAfterHookAndResetRemainExactlyOnceForHandledAndFatalOverrideErrors(string $mode): void
    {
        foreach ([true, false] as $selected) {
            $fixture = $this->boot($mode, $selected);
            try {
                $context = $fixture->container->get(ContextStore::class);
                $events = [];
                $probe = new class ($context, static function (string $event) use (&$events): void {
                    $events[] = $event;
                }) implements ResetInterface, AfterUowHookInterface {
                    public function __construct(
                        private readonly ContextStore $context,
                        private readonly \Closure $record,
                    ) {
                    }

                    public function afterUow(array $context, array $result): void
                    {
                        TestCase::assertSame('http', $context['type']);
                        TestCase::assertSame($this->context->get(ContextKeys::UOW_ID), $context['uowId']);
                        TestCase::assertSame($context['uowId'], $result['uowId']);
                        TestCase::assertSame($context['correlationId'], $result['correlationId']);
                        TestCase::assertSame($context['type'], $result['type']);
                        ($this->record)($result['outcome']);
                    }

                    public function reset(): void
                    {
                        TestCase::assertTrue($this->context->has(ContextKeys::UOW_ID));
                        ($this->record)('reset');
                    }
                };
                $container = $this->createStub(ContainerInterface::class);
                $container->method('has')->willReturnCallback(
                    static fn (string $id): bool => \in_array(
                        $id,
                        ['App\\MethodOverrideLifecycleProbe', ContextStore::class],
                        true,
                    ),
                );
                $container->method('get')->willReturnCallback(static fn (string $id): object => match ($id) {
                    'App\\MethodOverrideLifecycleProbe' => $probe,
                    ContextStore::class => $context,
                    default => throw new \LogicException('unexpected-test-service'),
                });
                $tags = new TagRegistry();
                $tags->add(ReservedTags::KERNEL_HOOK_AFTER_UOW, 'App\\MethodOverrideLifecycleProbe');
                $tags->add(ReservedTags::KERNEL_RESET, 'App\\MethodOverrideLifecycleProbe', 100);
                $tags->add(ReservedTags::KERNEL_RESET, ContextStore::class);
                $ids = $this->createStub(IdGeneratorInterface::class);
                $ids->method('generate')->willReturnOnConsecutiveCalls(
                    SystemEndpointRuntimeFixture::CORRELATION_ID,
                    '01ARZ3NDEKTSV4RRFFQ69G5FAW',
                );
                $correlation = $this->createStub(CorrelationIdProviderInterface::class);
                $correlation->method('correlationId')->willReturn(SystemEndpointRuntimeFixture::CORRELATION_ID);
                $runtime = new KernelRuntime(
                    contextStore: $context,
                    resetOrchestrator: new ResetOrchestrator($container, $tags),
                    stopwatch: new Stopwatch(),
                    uowIds: $ids,
                    correlationIdProvider: $correlation,
                    correlationIds: new CorrelationIdGenerator(new UlidGenerator()),
                    hooks: new HookInvoker($container, $tags),
                    logger: new NoopLogger(),
                    tracer: new NoopTracer(),
                    meter: new NoopMeter(),
                    attributesMaxDepth: 10,
                    attributesMaxKeys: 200,
                );
                $observed = null;
                $pipeline = $selected
                    ? $fixture->container->get(Pipeline::class)
                    : $this->observedFatalPipeline($fixture, $observed, 2);
                $kernel = $this->kernel($fixture, $runtime, $pipeline);
                $outcome = $selected ? 'handled_error' : 'fatal_error';

                foreach (['header', 'query'] as $index => $source) {
                    $observed = null;
                    [$request] = $this->invalidRequest($fixture, $source);
                    if ($selected) {
                        self::assertProblem($kernel->handle($request), 400, 'Bad Request');
                    } else {
                        try {
                            $kernel->handle($request);
                            self::fail('The original invalid override exception must propagate.');
                        } catch (InvalidMethodOverrideException $failure) {
                            self::assertSame($observed, $failure);
                            self::assertCanonicalException($failure);
                        }
                    }
                    self::assertSame([], $context->all());
                    self::assertSame(
                        $index === 0 ? [$outcome, 'reset'] : [$outcome, 'reset', $outcome, 'reset'],
                        $events,
                    );
                }
                self::assertSame([], $fixture->runtime()->begins);
                self::assertSame([], $fixture->runtime()->completions);
                self::assertSame([], $fixture->requestProbe->methodReplacements);
                self::assertSame(
                    \array_fill(0, 2, [self::INVALID, 1, ['status' => 400, 'outcome' => 'invalid']]),
                    $fixture->recordingMeter()->incrementsFor(self::INVALID),
                );
                self::assertSame(
                    \array_fill(0, 2, ['warning', self::WARNING, ['status' => 400, 'outcome' => 'invalid']]),
                    $fixture->logger()->recordsFor(self::WARNING),
                );
                self::assertCount($selected ? 2 : 0, $fixture->reporter()->reports);
                if ($selected) {
                    self::assertNoApplicationDispatch($fixture);
                }
            } finally {
                $fixture->close();
            }
        }
    }

    private function boot(string $mode, bool $selected, array $options = []): SystemEndpointRuntimeFixture
    {
        return SystemEndpointRuntimeFixture::boot(
            $mode,
            fn (string $class): object => $this->createStub($class),
            [
                'problemDetails' => $selected,
                'httpApp' => $selected,
                'reporter' => true,
                'recordTracer' => true,
                'recordMeter' => true,
                ...$options,
                'http' => [
                    'method_override' => [
                        'enabled' => true,
                        'allow_from_query' => true,
                        'param_name' => self::PARAM,
                        'header_name' => self::HEADER,
                    ],
                    'cors' => [
                        'enabled' => true,
                        'allowed_origins' => [self::ORIGIN],
                        'allowed_methods' => ['POST', 'PATCH'],
                        'allow_credentials' => true,
                    ],
                    'tracing' => ['enabled' => true],
                    'metrics' => ['enabled' => true],
                    'access_log' => ['enabled' => true],
                ],
            ],
        );
    }

    /** @return array{ServerRequestInterface, string} */
    private function invalidRequest(SystemEndpointRuntimeFixture $fixture, string $source): array
    {
        [$header, $query] = match ($source) {
            'header' => [self::PRIVATE_HEADER_VALUE, ''],
            'query' => ['PATCH', self::PARAM . '=' . self::PRIVATE_QUERY_VALUE],
            'repeated-query' => ['PATCH', self::PARAM . '=PATCH&' . self::PARAM . '=PATCH'],
            'bracketed-query' => ['PATCH', self::PARAM . '%5Bprivate%5D=' . self::PRIVATE_QUERY_VALUE],
            'malformed-name' => ['PATCH', 'private-invalid-query-name%GG=' . self::PRIVATE_QUERY_VALUE],
        };
        $query .= ($query === '' ? '' : '&') . 'other=' . self::PRIVATE_QUERY_FRAGMENT;

        return [
            $fixture->request(
                'POST',
                self::PATH,
                $query,
                ['Origin' => [self::ORIGIN], self::HEADER => [$header]],
                body: $fixture->factories()->stream(self::PRIVATE_BODY),
                parsedBody: ['private' => self::PRIVATE_PARSED_BODY],
            ),
            $query,
        ];
    }

    private function assertCanonicalComposition(SystemEndpointRuntimeFixture $fixture, bool $selected): void
    {
        $services = $fixture->container;
        self::assertInstanceOf(ErrorHandler::class, $services->get(ErrorHandlerInterface::class));
        $tags = $services->get(TagRegistry::class);
        $mappers = \array_values(
            \array_filter(
                $tags->all(ReservedTags::ERROR_MAPPER),
                static fn ($entry): bool => $entry->id() === HttpExceptionMapper::class,
            ),
        );
        self::assertCount(1, $mappers);
        self::assertSame(HttpExceptionMapper::class, $mappers[0]->id());
        self::assertSame(100, $mappers[0]->priority());
        self::assertSame([], $mappers[0]->meta());
        self::assertInstanceOf(HttpExceptionMapper::class, $services->get($mappers[0]->id()));
        $stack = $services->get(HttpMiddlewareStackBuilder::class)->build(
            $services->get(ConfigRepositoryInterface::class)->get('http'),
        );
        self::assertContains(MethodOverrideMiddleware::class, $stack);
        self::assertSame($selected, \in_array(HttpErrorHandlingMiddleware::class, $stack, true));
        if ($selected) {
            self::assertSame(HttpErrorHandlingMiddleware::class, $stack[0]);
        }
        foreach (
            [
                ReservedTags::KERNEL_RESET,
                ReservedTags::KERNEL_STATEFUL,
                ReservedTags::KERNEL_HOOK_AFTER_UOW,
            ] as $tag
        ) {
            foreach ($tags->all($tag) as $entry) {
                self::assertNotContains($entry->id(), [MethodOverridePolicy::class, MethodOverrideMiddleware::class]);
            }
        }
    }

    private function observedFatalPipeline(
        SystemEndpointRuntimeFixture $fixture,
        ?\Throwable &$observed,
        int $calls = 1,
    ): Pipeline {
        $services = $fixture->container;
        $stack = $services->get(HttpMiddlewareStackBuilder::class)->build(
            $services->get(ConfigRepositoryInterface::class)->get('http'),
        );
        self::assertNotContains(HttpErrorHandlingMiddleware::class, $stack);
        $index = \array_search(MethodOverrideMiddleware::class, $stack, true);
        self::assertIsInt($index);
        $middleware = Pipeline::resolveServices($services, $stack);
        $observer = $this->createMock(MiddlewareInterface::class);
        $observer->expects(self::exactly($calls))->method('process')->willReturnCallback(
            static function (ServerRequestInterface $request, RequestHandlerInterface $handler) use (
                &$observed,
            ): ResponseInterface {
                try {
                    return $handler->handle($request);
                } catch (\Throwable $failure) {
                    $observed = $failure;

                    throw $failure;
                }
            },
        );
        $downstream = $this->createMock(MiddlewareInterface::class);
        $downstream->expects(self::never())->method('process');
        \array_splice($middleware, $index + 1, 0, [$downstream]);
        \array_splice($middleware, $index, 0, [$observer]);
        $terminal = $this->createMock(RequestHandlerInterface::class);
        $terminal->expects(self::never())->method('handle');

        return new Pipeline($middleware, $terminal, false, [], false);
    }

    private function kernel(
        SystemEndpointRuntimeFixture $fixture,
        KernelRuntimeInterface $runtime,
        Pipeline $pipeline,
    ): HttpKernel {
        $services = $fixture->container;

        return new HttpKernel(
            $runtime,
            $services->get(Stopwatch::class),
            $pipeline,
            $services->get(HttpResponseFinalizer::class),
            $services->get(HttpRequestMetricsRecorder::class),
            $services->get(HttpAccessLogWriter::class),
            $services->get(HttpRequestSpanRecorder::class),
            $services->get(RequestIdPolicy::class),
            $services->get(CorsPolicy::class),
        );
    }

    private static function assertCanonicalException(InvalidMethodOverrideException $failure): void
    {
        self::assertSame(InvalidMethodOverrideException::class, $failure::class);
        self::assertSame(self::CODE, $failure->errorCode());
        self::assertSame(self::REASON, $failure->reason());
        self::assertSame(self::MESSAGE, $failure->getMessage());
        self::assertSame(0, $failure->getCode());
        self::assertNull($failure->getPrevious());
    }

    private static function assertDescriptor(ErrorDescriptor $descriptor): void
    {
        self::assertSame(self::CODE, $descriptor->code());
        self::assertSame(self::REASON, $descriptor->message());
        self::assertSame(ErrorSeverity::Error, $descriptor->severity());
        self::assertSame(400, $descriptor->httpStatus());
        self::assertSame([], $descriptor->extensions());
        self::assertSame([
            'code' => self::CODE,
            'extensions' => [],
            'httpStatus' => 400,
            'message' => self::REASON,
            'schemaVersion' => 1,
            'severity' => ErrorSeverity::Error->value,
        ], $descriptor->toArray());
    }

    private static function assertReported(
        SystemEndpointRuntimeFixture $fixture,
        ?string $operation = null,
    ): ErrorDescriptor {
        $reports = $fixture->reporter()->reports;
        self::assertCount(1, $reports);
        [$descriptor, $context] = $reports[0];
        self::assertDescriptor($descriptor);
        self::assertNotNull($context);
        self::assertSame([
            'correlationId' => SystemEndpointRuntimeFixture::CORRELATION_ID,
            'metadata' => [],
            'operation' => 'map',
        ], $context->toArray());
        self::assertSame([
            ['error.map_total', 1, ['operation' => 'map', 'outcome' => 'ok']],
        ], $fixture->recordingMeter()->incrementsFor('error.map_total'));
        self::assertSame([['error.map', ['operation' => 'map']]], $fixture->recordingTracer()->startsFor('error.map'));
        $spans = $fixture->recordingTracer()->spansFor('error.map');
        if ($operation === 'throwSpanStart') {
            self::assertSame([], $spans);
        } else {
            self::assertCount(1, $spans);
            self::assertSame(1, $spans[0]->endCalls);
        }

        return $descriptor;
    }

    private static function assertNoNormalization(SystemEndpointRuntimeFixture $fixture): void
    {
        self::assertSame([], $fixture->reporter()->reports);
        self::assertSame([], $fixture->recordingMeter()->incrementsFor('error.map_total'));
        self::assertSame([], $fixture->recordingTracer()->startsFor('error.map'));
    }

    private static function assertProblem(ResponseInterface $response, int $status, string $title): void
    {
        self::assertSame($status, $response->getStatusCode());
        self::assertSame([
            'Content-Type' => ['application/problem+json'],
            'Cache-Control' => ['no-store'],
            'X-Correlation-Id' => [SystemEndpointRuntimeFixture::CORRELATION_ID],
            'Access-Control-Allow-Origin' => [self::ORIGIN],
            'Access-Control-Allow-Credentials' => ['true'],
            'Access-Control-Expose-Headers' => ['x-correlation-id, x-request-id'],
            'Vary' => ['Accept, Origin'],
            'X-Content-Type-Options' => ['nosniff'],
            'X-Frame-Options' => ['DENY'],
            'Referrer-Policy' => ['no-referrer'],
        ], $response->getHeaders());
        self::assertSame(
            \json_encode(['status' => $status, 'title' => $title, 'type' => 'about:blank'], JSON_THROW_ON_ERROR) . "\n",
            (string) $response->getBody(),
        );
    }

    private static function assertNoApplicationDispatch(SystemEndpointRuntimeFixture $fixture): void
    {
        self::assertSame([], $fixture->recordingRouter()->matches);
        self::assertSame([], $fixture->recordingRouter()->allowedMethodsCalls);
        self::assertSame([], $fixture->recordingAction()->requests);
    }

    private static function assertOverrideObservations(
        SystemEndpointRuntimeFixture $fixture,
        string $outcome,
        ?string $operation = null,
    ): void {
        $tracer = $fixture->recordingTracer();
        self::assertSame([[self::SPAN, []]], $tracer->startsFor(self::SPAN));
        $spans = $tracer->spansFor(self::SPAN);
        if ($operation === 'throwSpanStart') {
            self::assertSame([], $spans);
        } else {
            self::assertCount(1, $spans);
            self::assertSame([['outcome', $outcome]], $spans[0]->attributeUpdates);
            self::assertSame(
                $operation === 'throwSpanAttribute' ? [] : ['outcome' => $outcome],
                $spans[0]->attributes,
            );
            self::assertSame([], $spans[0]->events);
            self::assertSame(0, $spans[0]->exceptionCalls);
            self::assertSame(1, $spans[0]->endCalls);
        }
        self::assertSame([['http.cors', ['operation' => 'simple']]], $tracer->startsFor('http.cors'));
        $corsSpans = $tracer->spansFor('http.cors');
        if ($operation === 'throwSpanStart') {
            self::assertSame([], $corsSpans);
        } else {
            self::assertCount(1, $corsSpans);
            self::assertSame([['outcome', 'allowed']], $corsSpans[0]->attributeUpdates);
            self::assertSame(
                $operation === 'throwSpanAttribute' ? ['operation' => 'simple'] : [
                    'operation' => 'simple',
                    'outcome' => 'allowed',
                ],
                $corsSpans[0]->attributes,
            );
            self::assertSame(1, $corsSpans[0]->endCalls);
        }
        self::assertNull($tracer->currentSpan());
        self::assertSame([], $fixture->recordingMeter()->incrementsFor(self::APPLIED));
        self::assertSame(
            $outcome === 'invalid' ? [[self::INVALID, 1, ['status' => 400, 'outcome' => 'invalid']]] : [],
            $fixture->recordingMeter()->incrementsFor(self::INVALID),
        );
        self::assertSame(
            $outcome === 'invalid' ? [['warning', self::WARNING, ['status' => 400, 'outcome' => 'invalid']]] : [],
            $fixture->logger()->recordsFor(self::WARNING),
        );
    }

    private static function assertCompletion(
        SystemEndpointRuntimeFixture $fixture,
        int|string $status,
        string $outcome,
        ?\Throwable $failure,
        ?string $operation = null,
    ): void {
        $runtime = $fixture->runtime();
        self::assertCount(1, $runtime->begins);
        self::assertSame('http', $runtime->begins[0]->context()['type']);
        self::assertSame([[$runtime->begins[0], $outcome, $failure]], $runtime->completions);
        self::assertSame([], $fixture->container->get(ContextStore::class)->all());

        $labels = ['method' => 'POST', 'status' => $status, 'outcome' => $outcome];
        $meter = $fixture->recordingMeter();
        self::assertSame([['http.request_total', 1, $labels]], $meter->incrementsFor('http.request_total'));
        $duration = \array_values(
            \array_filter(
                $meter->observations,
                static fn (array $entry): bool => $entry[0] === 'http.request_duration_ms',
            ),
        );
        self::assertCount(1, $duration);
        self::assertIsInt($duration[0][1]);
        self::assertGreaterThanOrEqual(0, $duration[0][1]);
        self::assertSame($labels, $duration[0][2]);
        $logs = $fixture->logger()->recordsFor('http.request.completed');
        self::assertSame([
            [
                'info',
                'http.request.completed',
                [
                    ...$labels,
                    'duration_ms' => $duration[0][1],
                    'route_template' => 'unknown',
                    'correlation_id' => SystemEndpointRuntimeFixture::CORRELATION_ID,
                ],
            ],
        ], $logs);
        $tracer = $fixture->recordingTracer();
        self::assertSame([['http.request', ['method' => 'POST']]], $tracer->startsFor('http.request'));
        $spans = $tracer->spansFor('http.request');
        if ($operation === 'throwSpanStart') {
            self::assertSame([], $spans);
        } else {
            self::assertCount(1, $spans);
            self::assertSame(1, $spans[0]->endCalls);
            if ($operation !== 'throwSpanAttribute') {
                self::assertSame($labels, $spans[0]->attributes);
            }
        }
    }

    private static function assertNoPrivateData(
        SystemEndpointRuntimeFixture $fixture,
        string $query,
        ?ErrorDescriptor $descriptor,
        ?ResponseInterface $response,
        ?InvalidMethodOverrideException $failure = null,
    ): void {
        $tracer = $fixture->recordingTracer();
        $spans = [];
        foreach ($tracer->spans as $span) {
            self::assertSame(0, $span->exceptionCalls);
            $spans[] = [$span->name(), $span->attributes, $span->attributeUpdates, $span->events];
        }
        $reports = [];
        foreach ($fixture->reporter()->reports as [$reported, $context]) {
            $reports[] = [$reported->toArray(), $context?->toArray()];
        }
        $diagnostics = [
            $failure?->getMessage(),
            $descriptor?->toArray(),
            $response?->getHeaders(),
            $response === null ? null : (string) $response->getBody(),
            $reports,
            $fixture->logger()->records,
            $tracer->starts,
            $spans,
            $fixture->recordingMeter()->increments,
            $fixture->recordingMeter()->observations,
        ];
        \array_walk_recursive(
            $diagnostics,
            static function (mixed $value): void {
                self::assertTrue($value === null || \is_scalar($value));
            },
        );
        $exported = \json_encode($diagnostics, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        foreach (
            [
                self::HEADER,
                self::PARAM,
                self::PRIVATE_HEADER_VALUE,
                self::PRIVATE_QUERY_VALUE,
                self::PRIVATE_QUERY_FRAGMENT,
                self::PRIVATE_BODY,
                self::PRIVATE_PARSED_BODY,
                self::PRIVATE_FAILURE,
                'private-invalid-query-name',
                $query,
            ] as $fragment
        ) {
            if ($fragment === '') {
                continue;
            }
            foreach (
                [
                    $fragment,
                    \strtolower($fragment),
                    \hash('sha256', $fragment),
                    \sha1($fragment),
                    \md5($fragment),
                ] as $private
            ) {
                self::assertStringNotContainsString($private, $exported);
            }
        }
    }
}
