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
use Coretsia\Platform\Http\Cors\CorsRequestState;
use Coretsia\Platform\Http\Error\HttpExceptionMapper;
use Coretsia\Platform\Http\Exception\CorsBlockedException;
use Coretsia\Platform\Http\HttpKernel;
use Coretsia\Platform\Http\Middleware\CorsMiddleware;
use Coretsia\Platform\Http\Middleware\HttpMiddlewareStackBuilder;
use Coretsia\Platform\Http\Middleware\Pipeline;
use Coretsia\Platform\Http\Observability\HttpAccessLogWriter;
use Coretsia\Platform\Http\Observability\HttpRequestMetricsRecorder;
use Coretsia\Platform\Http\Observability\HttpRequestSpanRecorder;
use Coretsia\Platform\Http\RequestId\RequestIdPolicy;
use Coretsia\Platform\Http\Response\HttpResponseFinalizer;
use Coretsia\Platform\Http\Tests\Support\SystemEndpointRuntimeFixture;
use Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class CorsBlockedOriginTriggersCanonicalErrorFlowTest extends TestCase
{
    private const string ORIGIN = 'https://client.example.test';
    private const string REJECTED = 'https://private-rejected.example.test';
    private const string PRIVATE_HEADER = 'X-Private-Rejected';

    #[DataProvider('blockedCases')]
    public function testCanonicalBlockedAdmission(string $mode, bool $selected, string $method, array $headers): void
    {
        $fixture = $this->boot($mode, $selected);
        try {
            $this->assertCanonicalComposition($fixture, $selected);
            $services = $fixture->container;
            $stack = $services->get(HttpMiddlewareStackBuilder::class)->build(
                $services->get(ConfigRepositoryInterface::class)->get('http'),
            );
            $middleware = Pipeline::resolveServices($services, $stack);
            $index = \array_search(CorsMiddleware::class, $stack, true);
            self::assertIsInt($index);
            $observed = null;
            $state = null;
            $observer = $this->createMock(MiddlewareInterface::class);
            $observer->expects(self::once())->method('process')->willReturnCallback(
                static function (ServerRequestInterface $request, RequestHandlerInterface $next) use (
                    &$observed,
                    &$state,
                ): ResponseInterface {
                    $state = $request->getAttribute(CorsRequestState::ATTRIBUTE);
                    self::assertInstanceOf(CorsRequestState::class, $state);
                    self::assertNull($state->decision());
                    try {
                        return $next->handle($request);
                    } catch (CorsBlockedException $failure) {
                        $observed = $failure;

                        throw $failure;
                    }
                },
            );
            \array_splice($middleware, $index, 0, [$observer]);
            $terminal = $this->createMock(RequestHandlerInterface::class);
            $terminal->expects(self::never())->method('handle');
            $kernel = new HttpKernel(
                $fixture->runtime(),
                $services->get(Stopwatch::class),
                new Pipeline($middleware, $terminal, false, [], false),
                $services->get(HttpResponseFinalizer::class),
                $services->get(HttpRequestMetricsRecorder::class),
                $services->get(HttpAccessLogWriter::class),
                $services->get(HttpRequestSpanRecorder::class),
                $services->get(RequestIdPolicy::class),
                $services->get(CorsPolicy::class),
            );
            $request = $fixture->request($method, '/resource', headers: $headers);
            $preflight = $method === 'OPTIONS';
            if ($selected) {
                $response = $kernel->handle($request);
                self::assertProblem($response, $preflight);
                self::assertSame([403], $fixture->factories()->statuses);
                self::assertSame([(string) $response->getBody()], $fixture->factories()->bodies);
                $reports = $fixture->reporter()->reports;
                self::assertCount(1, $reports);
                self::assertSame(
                    [['error.map_total', 1, ['operation' => 'map', 'outcome' => 'ok']]],
                    $fixture->recordingMeter()->incrementsFor('error.map_total'),
                );
                [$descriptor, $context] = $reports[0];
                self::assertDescriptor($descriptor);
                self::assertNotNull($context);
                self::assertSame([
                    'correlationId' => SystemEndpointRuntimeFixture::CORRELATION_ID,
                    'metadata' => [],
                    'operation' => 'map',
                ], $context->toArray());
                // Full equality above and below excludes extra fields, hashes and lengths,
                // not only the raw rejected inputs. Also check literal private fragments.
                $export = \json_encode(
                    [$descriptor->toArray(), $context->toArray(), $response->getHeaders()],
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
                ) . (string) $response->getBody();
                foreach (
                    [
                        self::REJECTED,
                        self::PRIVATE_HEADER,
                        'private-header-value',
                        'private-origin',
                    ] as $fragment
                ) {
                    foreach (
                        [
                            $fragment,
                            \strtolower($fragment),
                            \hash('sha256', $fragment),
                            \sha1($fragment),
                            \md5($fragment),
                        ] as $private
                    ) {
                        self::assertStringNotContainsString($private, $export);
                    }
                }
                self::assertCompletion($fixture, $method, 403, 'handled_error');
            } else {
                try {
                    $kernel->handle($request);
                    self::fail('Blocked admission must propagate without the selected boundary.');
                } catch (CorsBlockedException $failure) {
                    self::assertSame($observed, $failure);
                    self::assertCompletion($fixture, $method, 'unknown', 'fatal_error', $failure);
                }
                self::assertSame([], $fixture->reporter()->reports);
                self::assertSame([], $fixture->factories()->statuses);
                self::assertSame([], $fixture->factories()->bodies);
                self::assertInstanceOf(CorsBlockedException::class, $observed);
                $descriptor = $services->get(ExceptionMapperRegistry::class)->map($observed);
                self::assertInstanceOf(ErrorDescriptor::class, $descriptor);
                self::assertDescriptor($descriptor);
            }
            self::assertInstanceOf(CorsBlockedException::class, $observed);
            self::assertSame(CorsBlockedException::class, $observed::class);
            self::assertSame('CORETSIA_HTTP_CORS_BLOCKED: http-cors-blocked', $observed->getMessage());
            self::assertSame('CORETSIA_HTTP_CORS_BLOCKED', $observed->errorCode());
            self::assertSame('http-cors-blocked', $observed->reason());
            self::assertNull($observed->getPrevious());
            self::assertInstanceOf(CorsRequestState::class, $state);
            self::assertSame(
                ['operation' => $preflight ? 'preflight' : 'simple', 'headers' => null],
                $state->decision(),
            );
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, string, array<string, list<string>>}> */
    public static function blockedCases(): iterable
    {
        $cases = [
            'origin' => ['GET', ['Origin' => [self::REJECTED]]],
            'malformed-origin' => ['GET', ['Origin' => ['https://private-origin.example.test/path']]],
            'multiple-origin' => ['GET', ['Origin' => [self::ORIGIN, self::REJECTED]]],
            'preflight-origin' => [
                'OPTIONS',
                ['Origin' => [self::REJECTED], 'Access-Control-Request-Method' => ['GET']],
            ],
            'method' => ['OPTIONS', ['Origin' => [self::ORIGIN], 'Access-Control-Request-Method' => ['DELETE']]],
            'malformed-method' => ['OPTIONS', ['Origin' => [self::ORIGIN], 'Access-Control-Request-Method' => ['get']]],
            'actual-method' => ['DELETE', ['Origin' => [self::ORIGIN]]],
            'header' => [
                'OPTIONS',
                [
                    'Origin' => [self::ORIGIN],
                    'Access-Control-Request-Method' => ['GET'],
                    'Access-Control-Request-Headers' => [self::PRIVATE_HEADER],
                ],
            ],
            'malformed-headers' => [
                'OPTIONS',
                [
                    'Origin' => [self::ORIGIN],
                    'Access-Control-Request-Method' => ['GET'],
                    'Access-Control-Request-Headers' => ['Content-Type, , ' . self::PRIVATE_HEADER],
                ],
            ],
        ];
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach ([false, true] as $selected) {
                foreach ($cases as $name => [$method, $headers]) {
                    yield $mode . '-' . (int) $selected . '-' . $name => [
                        $mode,
                        $selected,
                        $method,
                        $headers + [self::PRIVATE_HEADER => ['private-header-value']],
                    ];
                }
            }
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testRealKernelAfterHookAndResetRemainExactlyOnceForHandledAndFatalCorsErrors(string $mode): void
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
                        ['App\\CorsLifecycleProbe', ContextStore::class],
                        true,
                    ),
                );
                $container->method('get')->willReturnCallback(static fn (string $id): object => match ($id) {
                    'App\\CorsLifecycleProbe' => $probe,
                    ContextStore::class => $context,
                    default => throw new \LogicException('unexpected-test-service'),
                });
                $tags = new TagRegistry();
                $tags->add(ReservedTags::KERNEL_HOOK_AFTER_UOW, 'App\\CorsLifecycleProbe');
                $tags->add(ReservedTags::KERNEL_RESET, 'App\\CorsLifecycleProbe', 100);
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
                $services = $fixture->container;
                $pipeline = $services->get(Pipeline::class);
                $observedFailure = null;
                if (!$selected) {
                    $config = $services->get(ConfigRepositoryInterface::class)->get('http');
                    $stack = $services->get(HttpMiddlewareStackBuilder::class)->build($config);
                    $corsIndex = \array_search(CorsMiddleware::class, $stack, true);
                    self::assertIsInt($corsIndex);
                    $middleware = Pipeline::resolveServices($services, $stack);
                    $observer = $this->createMock(MiddlewareInterface::class);
                    $observer->expects(self::exactly(2))->method('process')->willReturnCallback(
                        static function (
                            ServerRequestInterface $request,
                            RequestHandlerInterface $handler,
                        ) use (&$observedFailure): ResponseInterface {
                            try {
                                return $handler->handle($request);
                            } catch (CorsBlockedException $failure) {
                                $observedFailure = $failure;

                                throw $failure;
                            }
                        },
                    );
                    \array_splice($middleware, $corsIndex, 0, [$observer]);
                    $pipeline = new Pipeline(
                        $middleware,
                        $services->get(RequestHandlerInterface::class),
                        false,
                        [],
                        false,
                    );
                }
                $kernel = new HttpKernel(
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
                for ($index = 0; $index < 2; ++$index) {
                    $observedFailure = null;
                    $request = $fixture->request(
                        'GET',
                        '/resource',
                        headers: ['Origin' => [self::REJECTED]],
                    );
                    if ($selected) {
                        self::assertProblem($kernel->handle($request), false);
                    } else {
                        try {
                            $kernel->handle($request);
                            self::fail('Blocked CORS must propagate without the selected boundary.');
                        } catch (CorsBlockedException $failure) {
                            self::assertSame($observedFailure, $failure);
                            self::assertSame('CORETSIA_HTTP_CORS_BLOCKED: http-cors-blocked', $failure->getMessage());
                        }
                    }
                    self::assertSame([], $context->all());
                    $outcome = $selected ? 'handled_error' : 'fatal_error';
                    self::assertSame(
                        $index === 0 ? [$outcome, 'reset'] : [$outcome, 'reset', $outcome, 'reset'],
                        $events,
                    );
                }
                $outcome = $selected ? 'handled_error' : 'fatal_error';
                self::assertSame([$outcome, 'reset', $outcome, 'reset'], $events);
                self::assertSame([], $fixture->runtime()->begins);
                self::assertSame([], $fixture->runtime()->completions);
            } finally {
                $fixture->close();
            }
        }
    }

    private function boot(string $mode, bool $selected): SystemEndpointRuntimeFixture
    {
        return SystemEndpointRuntimeFixture::boot($mode, fn (string $class): object => $this->createStub($class), [
            'problemDetails' => $selected,
            'reporter' => true,
            'http' => [
                'cors' => [
                    'enabled' => true,
                    'allowed_origins' => [self::ORIGIN],
                    'allowed_methods' => ['GET', 'POST'],
                    'allowed_headers' => ['Content-Type'],
                    'allow_credentials' => true,
                ],
            ],
        ]);
    }

    private function assertCanonicalComposition(SystemEndpointRuntimeFixture $fixture, bool $selected): void
    {
        $container = $fixture->container;
        self::assertInstanceOf(ErrorHandler::class, $container->get(ErrorHandlerInterface::class));
        $tags = $container->get(TagRegistry::class);
        $mappers = $tags->all(ReservedTags::ERROR_MAPPER);
        self::assertCount(1, $mappers);
        self::assertSame(HttpExceptionMapper::class, $mappers[0]->id());
        self::assertSame(100, $mappers[0]->priority());
        self::assertSame([], $mappers[0]->meta());
        self::assertInstanceOf(HttpExceptionMapper::class, $container->get($mappers[0]->id()));
        $config = $container->get(ConfigRepositoryInterface::class)->get('http');
        $stack = $container->get(HttpMiddlewareStackBuilder::class)->build($config);
        self::assertContains(CorsMiddleware::class, $stack);
        self::assertSame($selected, \in_array(HttpErrorHandlingMiddleware::class, $stack, true));
        if ($selected) {
            self::assertSame(HttpErrorHandlingMiddleware::class, $stack[0]);
        }
        $middleware = $container->get(CorsMiddleware::class);
        self::assertInstanceOf(CorsMiddleware::class, $middleware);
        self::assertNotInstanceOf(ResetInterface::class, $middleware);
        foreach ([ReservedTags::KERNEL_RESET, ReservedTags::KERNEL_STATEFUL] as $tag) {
            foreach ($tags->all($tag) as $entry) {
                self::assertNotSame(CorsMiddleware::class, $entry->id());
            }
        }
    }

    private static function assertProblem(ResponseInterface $response, bool $preflight): void
    {
        self::assertSame(403, $response->getStatusCode());
        self::assertSame([
            'Content-Type' => ['application/problem+json'],
            'Cache-Control' => ['no-store'],
            'X-Correlation-Id' => [SystemEndpointRuntimeFixture::CORRELATION_ID],
            'Vary' => [
                $preflight
                    ? 'Accept, Origin, Access-Control-Request-Method, Access-Control-Request-Headers'
                    : 'Accept, Origin',
            ],
            'X-Content-Type-Options' => ['nosniff'],
            'X-Frame-Options' => ['DENY'],
            'Referrer-Policy' => ['no-referrer'],
        ], $response->getHeaders());
        self::assertSame(
            "{\"status\":403,\"title\":\"Forbidden\",\"type\":\"about:blank\"}\n",
            (string) $response->getBody(),
        );
    }

    private static function assertDescriptor(ErrorDescriptor $descriptor): void
    {
        self::assertSame('CORETSIA_HTTP_CORS_BLOCKED', $descriptor->code());
        self::assertSame('http-cors-blocked', $descriptor->message());
        self::assertSame(ErrorSeverity::Error, $descriptor->severity());
        self::assertSame(403, $descriptor->httpStatus());
        self::assertSame([], $descriptor->extensions());
        self::assertSame([
            'code' => 'CORETSIA_HTTP_CORS_BLOCKED',
            'extensions' => [],
            'httpStatus' => 403,
            'message' => 'http-cors-blocked',
            'schemaVersion' => 1,
            'severity' => ErrorSeverity::Error->value,
        ], $descriptor->toArray());
    }

    private static function assertCompletion(
        SystemEndpointRuntimeFixture $fixture,
        string $method,
        int|string $status,
        string $outcome,
        ?\Throwable $failure = null,
    ): void {
        self::assertCount(1, $fixture->runtime()->begins);
        self::assertSame('http', $fixture->runtime()->begins[0]->context()['type']);
        self::assertSame([[$fixture->runtime()->begins[0], $outcome, $failure]], $fixture->runtime()->completions);
        self::assertSame([], $fixture->container->get(ContextStore::class)->all());
        $labels = ['method' => $method, 'status' => $status, 'outcome' => $outcome];
        self::assertSame(
            [['http.request_total', 1, $labels]],
            $fixture->recordingMeter()->incrementsFor('http.request_total'),
        );
        $observations = \array_values(
            \array_filter(
                $fixture->recordingMeter()->observations,
                static fn (array $entry): bool => $entry[0] === 'http.request_duration_ms',
            ),
        );
        self::assertCount(1, $observations);
        self::assertIsInt($observations[0][1]);
        self::assertGreaterThanOrEqual(0, $observations[0][1]);
        self::assertSame($labels, $observations[0][2]);
        $logs = $fixture->logger()->recordsFor('http.request.completed');
        self::assertCount(1, $logs);
        self::assertSame('info', $logs[0][0]);
        self::assertSame([
            ...$labels,
            'duration_ms' => $observations[0][1],
            'route_template' => 'unknown',
            'correlation_id' => SystemEndpointRuntimeFixture::CORRELATION_ID,
        ], $logs[0][2]);
    }
}
