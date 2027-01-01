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
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Contracts\Runtime\Hook\AfterUowHookInterface;
use Coretsia\Contracts\Runtime\ResetInterface;
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Foundation\Id\CorrelationIdGenerator;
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
use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\Cors\CorsRequestState;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class CorsSimpleRequestAddsDeterministicHeadersTest extends TestCase
{
    private const string ORIGIN = 'https://client.example.test';
    private const string OTHER = 'https://other.example.test';
    private const string PREFLIGHT_VARY = 'Origin, Access-Control-Request-Method, Access-Control-Request-Headers';
    private const array APPLICATION_HEADERS = [
        'Set-Cookie' => ['fixture=one; Path=/', 'fixture2=two; Path=/'],
        'Location' => ['/resource/next'],
        'Allow' => ['GET, OPTIONS'],
        'X-Application' => ['retained'],
        'Content-Type' => ['text/plain'],
    ];

    #[DataProvider('simpleCases')]
    public function testAllowedAndOriginlessRequestsPreserveApplicationResponse(
        string $mode,
        bool $enabled,
        bool $manual,
        bool $wildcard,
        string $method,
        ?string $origin,
    ): void {
        $fixture = $this->boot($mode, $enabled, $manual, $wildcard);
        try {
            $stack = self::stack($fixture);
            self::assertSame($enabled || $manual, \in_array(CorsMiddleware::class, $stack, true));
            $headers = ['X-Private' => ['retained']];
            if ($origin !== null) {
                $headers['Origin'] = [$origin];
            }
            $request = $fixture->request(
                $method,
                '/resource',
                headers: $headers,
                attributes: ['application' => 'retained'],
            );
            $application = self::applicationResponse($fixture);
            $originalHeaders = $application->getHeaders();
            $mutationOffset = \count($fixture->factories()->mutations);
            $originalRequestHeaders = $request->getHeaders();
            $originalRequestAttributes = $request->getAttributes();
            $context = $fixture->container->get(ContextStore::class);
            $beforeCors = null;
            $middleware = Pipeline::resolveServices($fixture->container, $stack);
            $observer = $this->createMock(MiddlewareInterface::class);
            $observer->expects(self::once())->method('process')->willReturnCallback(
                static function (ServerRequestInterface $incoming, RequestHandlerInterface $next) use (
                    $context,
                    &$beforeCors,
                    $enabled,
                    $origin,
                    $wildcard,
                ): ResponseInterface {
                    $beforeCors = $context->all();
                    $state = $incoming->getAttribute(CorsRequestState::ATTRIBUTE);
                    if ($enabled) {
                        self::assertInstanceOf(CorsRequestState::class, $state);
                        self::assertNull($state->decision());
                    } else {
                        self::assertNull($state);
                    }
                    $response = $next->handle($incoming);
                    if ($enabled) {
                        self::assertSame(
                            $origin === null ? null : [
                                'operation' => 'simple',
                                'headers' => self::simpleGrants($origin, $wildcard),
                            ],
                            $state->decision(),
                        );
                    }
                    self::assertSame($beforeCors, $context->all());

                    return $response;
                },
            );
            \array_unshift($middleware, $observer);
            $terminal = $this->createMock(RequestHandlerInterface::class);
            $terminal->expects(self::once())->method('handle')->willReturnCallback(
                static function (ServerRequestInterface $accepted) use (
                    $request,
                    $enabled,
                    $context,
                    &$beforeCors,
                    $application,
                ): ResponseInterface {
                    self::assertSame($request->getHeaders(), $accepted->getHeaders());
                    self::assertSame($request->getAttributes(), $accepted->getAttributes());
                    self::assertSame($request->getMethod(), $accepted->getMethod());
                    self::assertSame($request->getUri(), $accepted->getUri());
                    self::assertSame($request->getBody(), $accepted->getBody());
                    self::assertFalse(\array_key_exists(CorsRequestState::ATTRIBUTE, $accepted->getAttributes()));
                    self::assertSame($beforeCors, $context->all());
                    if (!$enabled) {
                        self::assertSame($request, $accepted);
                    }

                    return $application;
                },
            );
            $pipeline = new Pipeline($middleware, $terminal, false, [], false);
            $response = self::kernel($fixture, $pipeline)->handle($request);
            self::assertSame(302, $response->getStatusCode());
            self::assertSame($application->getBody(), $response->getBody());
            self::assertSame('application-response', (string) $response->getBody());
            foreach (self::APPLICATION_HEADERS as $name => $values) {
                self::assertSame($values, $response->getHeader($name));
            }
            self::assertSame($originalHeaders, $application->getHeaders());
            self::assertSame($originalRequestHeaders, $request->getHeaders());
            self::assertSame($originalRequestAttributes, $request->getAttributes());
            if ($enabled) {
                self::assertGrants($response, $origin === null ? [] : self::simpleGrants($origin, $wildcard));
                self::assertSame(['Accept-Encoding, X-Mode, Origin'], $response->getHeader('Vary'));
                self::assertSame(CorsPolicy::RESPONSE_HEADER_NAMES, $fixture->factories()->headerRemovals);
            } else {
                foreach (CorsPolicy::RESPONSE_HEADER_NAMES as $name) {
                    self::assertSame(['forged', 'second'], $response->getHeader($name));
                }
                self::assertSame(['Accept-Encoding', 'X-Mode, accept-encoding'], $response->getHeader('Vary'));
                self::assertSame([], $fixture->factories()->headerRemovals);
                self::assertSame([
                    ['header', 'X-Correlation-Id', [SystemEndpointRuntimeFixture::CORRELATION_ID]],
                    ['header', 'X-Content-Type-Options', ['nosniff']],
                    ['header', 'X-Frame-Options', ['DENY']],
                    ['header', 'Referrer-Policy', ['no-referrer']],
                ], \array_slice($fixture->factories()->mutations, $mutationOffset));
            }
            self::assertSame([], $fixture->recordingMeter()->incrementsFor('http.cors.preflight_total'));
            self::assertSame([], $fixture->recordingMeter()->incrementsFor('http.cors.blocked_total'));
            self::assertSame([], $fixture->logger()->recordsFor('http.cors.blocked'));
            self::assertCount(1, $fixture->runtime()->begins);
            self::assertSame([[$fixture->runtime()->begins[0], 'success', null]], $fixture->runtime()->completions);
            self::assertSame([], $context->all());
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, bool, bool, string, ?string}> */
    public static function simpleCases(): iterable
    {
        foreach (['source', 'compiled'] as $mode) {
            yield $mode . '-exact' => [$mode, true, false, false, 'GET', self::ORIGIN];
            yield $mode . '-wildcard' => [$mode, true, false, true, 'POST', self::OTHER];
            yield $mode . '-ordinary-options' => [$mode, true, false, false, 'OPTIONS', self::ORIGIN];
            yield $mode . '-originless' => [$mode, true, false, false, 'GET', null];
            yield $mode . '-disabled' => [$mode, false, false, false, 'GET', self::ORIGIN];
            yield $mode . '-disabled-manual' => [$mode, false, true, false, 'GET', self::ORIGIN];
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testDisabledManuallyAppendedMiddlewareDoesNotInspectRequest(string $mode): void
    {
        $fixture = $this->boot($mode, false, true);
        try {
            self::assertContains(CorsMiddleware::class, self::stack($fixture));
            $request = $this->createMock(ServerRequestInterface::class);
            foreach (
                [
                    'getMethod',
                    'getHeader',
                    'hasHeader',
                    'getAttribute',
                    'getAttributes',
                    'withAttribute',
                    'withoutAttribute',
                    'getBody',
                ] as $method
            ) {
                $request->expects(self::never())->method($method);
            }
            $response = $this->createStub(ResponseInterface::class);
            $terminal = $this->createMock(RequestHandlerInterface::class);
            $terminal->expects(self::once())->method('handle')->with(self::identicalTo($request))->willReturn(
                $response,
            );
            self::assertSame($response, $fixture->container->get(CorsMiddleware::class)->process($request, $terminal));

            $tracer = $this->createMock(TracerPortInterface::class);
            foreach (['startSpan', 'inSpan', 'currentSpan'] as $method) {
                $tracer->expects(self::never())->method($method);
            }
            $middleware = new CorsMiddleware(
                $fixture->container->get(CorsPolicy::class),
                $fixture->factories(),
                $fixture->factories(),
                $tracer,
                $fixture->recordingMeter(),
                $fixture->logger(),
                true,
                true,
                true,
            );
            $terminal = $this->createMock(RequestHandlerInterface::class);
            $terminal->expects(self::once())->method('handle')->with(self::identicalTo($request))->willReturn(
                $response,
            );
            self::assertSame($response, $middleware->process($request, $terminal));
            self::assertSame([], $fixture->factories()->statuses);
            self::assertSame([], $fixture->factories()->bodies);
            self::assertSame([], $fixture->recordingMeter()->increments);
            self::assertSame([], $fixture->recordingMeter()->observations);
            self::assertSame([], $fixture->logger()->records);
            self::assertSame([], $fixture->container->get(ContextStore::class)->all());
        } finally {
            $fixture->close();
        }
    }

    #[DataProvider('invalidStates')]
    public function testMissingOrIncompatibleStateIsInfrastructureFailure(string $mode, mixed $state): void
    {
        $fixture = $this->boot($mode);
        try {
            $request = $this->createMock(ServerRequestInterface::class);
            $request->expects(self::once())->method('getAttribute')->with(CorsRequestState::ATTRIBUTE)->willReturn(
                $state,
            );
            $request->expects(self::never())->method('getHeader');
            $request->expects(self::never())->method('getMethod');
            $terminal = $this->createMock(RequestHandlerInterface::class);
            $terminal->expects(self::never())->method('handle');
            try {
                $fixture->container->get(CorsMiddleware::class)->process($request, $terminal);
                self::fail('Missing invocation-local state must fail.');
            } catch (\LogicException $failure) {
                self::assertSame(\LogicException::class, $failure::class);
                self::assertSame('http-cors-request-state-invalid', $failure->getMessage());
            }
            self::assertSame([], $fixture->factories()->statuses);
            self::assertSame([], $fixture->recordingMeter()->increments);
            self::assertSame([], $fixture->logger()->records);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function invalidStates(): iterable
    {
        foreach (['source', 'compiled'] as $mode) {
            yield $mode . '-missing' => [$mode, null];
            yield $mode . '-incompatible' => [$mode, ['operation' => 'simple', 'headers' => []]];
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testAlternatingDecisionsRemainInvocationLocalWithRealKernelReset(string $mode): void
    {
        $fixture = $this->boot($mode, problemDetails: true);
        try {
            $context = $fixture->container->get(ContextStore::class);
            $events = [];
            $probe = new class ($context, static function (string $event) use (&$events): void {
                $events[] = $event;
            }) implements AfterUowHookInterface, ResetInterface {
                public function __construct(private readonly ContextStore $context, private readonly \Closure $record)
                {
                }

                public function afterUow(array $context, array $result): void
                {
                    TestCase::assertSame('http', $context['type']);
                    TestCase::assertSame($context['uowId'], $this->context->get(ContextKeys::UOW_ID));
                    TestCase::assertSame($context['uowId'], $result['uowId']);
                    TestCase::assertSame($context['correlationId'], $result['correlationId']);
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
                static fn (string $id): bool => \in_array($id, ['App\\CorsLifecycleProbe', ContextStore::class], true),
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
            $correlations = $this->createStub(CorrelationIdProviderInterface::class);
            $correlations->method('correlationId')->willReturn(SystemEndpointRuntimeFixture::CORRELATION_ID);
            $runtime = new KernelRuntime(
                contextStore: $context,
                resetOrchestrator: new ResetOrchestrator($container, $tags),
                stopwatch: new Stopwatch(),
                uowIds: new UlidGenerator(),
                correlationIdProvider: $correlations,
                correlationIds: new CorrelationIdGenerator(new UlidGenerator()),
                hooks: new HookInvoker($container, $tags),
                logger: new NoopLogger(),
                tracer: new NoopTracer(),
                meter: new NoopMeter(),
                attributesMaxDepth: 10,
                attributesMaxKeys: 200,
            );
            $application = self::applicationResponse($fixture);
            $applicationHeaders = $application->getHeaders();
            $states = [];
            $before = null;
            $observer = $this->createMock(MiddlewareInterface::class);
            $observer->expects(self::exactly(6))->method('process')->willReturnCallback(
                static function (ServerRequestInterface $request, RequestHandlerInterface $handler) use (
                    &$states,
                    &$before,
                    $context,
                ): ResponseInterface {
                    $state = $request->getAttribute(CorsRequestState::ATTRIBUTE);
                    self::assertInstanceOf(CorsRequestState::class, $state);
                    self::assertNull($state->decision());
                    foreach ($states as $previous) {
                        self::assertNotSame($previous, $state);
                    }
                    $states[] = $state;
                    $before = $context->all();
                    try {
                        return $handler->handle($request);
                    } finally {
                        self::assertSame($before, $context->all());
                    }
                },
            );
            $terminal = $this->createMock(RequestHandlerInterface::class);
            $terminal->expects(self::exactly(4))->method('handle')->willReturnCallback(
                static function (ServerRequestInterface $request) use (
                    $application,
                    $context,
                    &$before,
                ): ResponseInterface {
                    self::assertFalse(\array_key_exists(CorsRequestState::ATTRIBUTE, $request->getAttributes()));
                    self::assertSame(['application' => 'retained'], $request->getAttributes());
                    self::assertSame($before, $context->all());

                    return $application;
                },
            );
            $pipeline = new Pipeline(
                [$observer, ...Pipeline::resolveServices($fixture->container, self::stack($fixture))],
                $terminal,
                false,
                [],
                false,
            );
            $services = $fixture->container;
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
            $preflight = [
                'Access-Control-Allow-Origin' => self::ORIGIN,
                'Access-Control-Allow-Credentials' => 'true',
                'Access-Control-Allow-Methods' => 'POST',
                'Access-Control-Max-Age' => '600',
            ];
            $expectedEvents = [];
            $decisions = [];
            foreach (
                [
                    [
                        'GET',
                        ['Origin' => [self::ORIGIN]],
                        302,
                        self::simpleGrants(self::ORIGIN, false),
                        'simple',
                        'Accept-Encoding, X-Mode, Origin',
                    ],
                    ['GET', ['Origin' => ['https://blocked.example.test']], 403, [], 'simple', 'Accept, Origin'],
                    [
                        'OPTIONS',
                        ['Origin' => [self::ORIGIN], 'Access-Control-Request-Method' => ['POST']],
                        204,
                        $preflight,
                        'preflight',
                        self::PREFLIGHT_VARY,
                    ],
                    ['GET', [], 302, [], null, 'Accept-Encoding, X-Mode, Origin'],
                    [
                        'POST',
                        ['Origin' => [self::OTHER]],
                        302,
                        self::simpleGrants(self::OTHER, false),
                        'simple',
                        'Accept-Encoding, X-Mode, Origin',
                    ],
                    ['OPTIONS', [], 302, [], null, 'Accept-Encoding, X-Mode, ' . self::PREFLIGHT_VARY],
                ] as $index => [$method, $headers, $status, $grants, $operation, $vary]
            ) {
                $request = $fixture->request(
                    $method,
                    '/resource',
                    headers: $headers,
                    attributes: ['application' => 'retained'],
                );
                $response = $kernel->handle($request);
                self::assertSame($status, $response->getStatusCode());
                self::assertGrants($response, $grants);
                self::assertSame([$vary], $response->getHeader('Vary'));
                self::assertSame(['application' => 'retained'], $request->getAttributes());
                self::assertSame($headers, $request->getHeaders());
                $decisions[] = $operation === null ? null : [
                    'operation' => $operation,
                    'headers' => $status === 403 ? null : $grants,
                ];
                foreach ($states as $stateIndex => $state) {
                    self::assertSame($decisions[$stateIndex], $state->decision());
                }
                self::assertSame($method === 'OPTIONS', $states[$index]->optionsRequest());
                $expectedEvents[] = $status < 400 ? 'success' : 'handled_error';
                $expectedEvents[] = 'reset';
                self::assertSame($expectedEvents, $events);
                self::assertSame([], $context->all());
                self::assertSame($applicationHeaders, $application->getHeaders());
            }
            self::assertSame([], $fixture->runtime()->begins);
            self::assertSame([], $fixture->runtime()->completions);
            self::assertSame(
                [['http.cors.preflight_total', 1, ['outcome' => 'ok']]],
                $fixture->recordingMeter()->incrementsFor('http.cors.preflight_total'),
            );
            self::assertSame(
                [['http.cors.blocked_total', 1, ['status' => 403, 'outcome' => 'blocked']]],
                $fixture->recordingMeter()->incrementsFor('http.cors.blocked_total'),
            );
        } finally {
            $fixture->close();
        }
    }

    private function boot(
        string $mode,
        bool $enabled = true,
        bool $manual = false,
        bool $wildcard = false,
        bool $problemDetails = false,
    ): SystemEndpointRuntimeFixture {
        return SystemEndpointRuntimeFixture::boot($mode, fn (string $class): object => $this->createStub($class), [
            'problemDetails' => $problemDetails,
            'http' => [
                'cors' => [
                    'enabled' => $enabled,
                    'allowed_origins' => $wildcard ? ['*'] : [self::ORIGIN, self::OTHER],
                    'allow_credentials' => !$wildcard,
                    'exposed_headers' => ['X-Zeta', 'X-Alpha'],
                ],
                ...($manual ? ['middleware' => ['system_pre' => [CorsMiddleware::class]]] : []),
            ],
        ]);
    }

    private static function applicationResponse(SystemEndpointRuntimeFixture $fixture): ResponseInterface
    {
        $factories = $fixture->factories();
        $response = $factories->createResponse(302)->withBody($factories->stream('application-response'));
        foreach (self::APPLICATION_HEADERS as $name => $values) {
            $response = $response->withHeader($name, $values);
        }
        $response = $response->withHeader('Vary', ['Accept-Encoding', 'X-Mode, accept-encoding']);
        foreach (CorsPolicy::RESPONSE_HEADER_NAMES as $name) {
            $response = $response->withHeader(\strtolower($name), ['forged', 'second']);
        }

        return $response;
    }

    /** @return list<string> */
    private static function stack(SystemEndpointRuntimeFixture $fixture): array
    {
        $services = $fixture->container;

        return $services->get(HttpMiddlewareStackBuilder::class)->build(
            $services->get(ConfigRepositoryInterface::class)->get('http'),
        );
    }

    private static function kernel(SystemEndpointRuntimeFixture $fixture, Pipeline $pipeline): HttpKernel
    {
        $services = $fixture->container;

        return new HttpKernel(
            $fixture->runtime(),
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

    /** @return array<string, string> */
    private static function simpleGrants(string $origin, bool $wildcard): array
    {
        return [
            'Access-Control-Allow-Origin' => $wildcard ? '*' : $origin,
            ...($wildcard ? [] : ['Access-Control-Allow-Credentials' => 'true']),
            'Access-Control-Expose-Headers' => 'x-alpha, x-zeta',
        ];
    }

    private static function assertGrants(ResponseInterface $response, array $expected): void
    {
        $actual = \array_filter(
            $response->getHeaders(),
            static fn (string $name): bool => \str_starts_with(\strtolower($name), 'access-control-'),
            ARRAY_FILTER_USE_KEY,
        );
        self::assertSame(\array_map(static fn (string $value): array => [$value], $expected), $actual);
    }
}
