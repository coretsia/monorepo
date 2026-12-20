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
use Coretsia\Contracts\Observability\Tracing\SpanInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\Cors\CorsRequestState;
use Coretsia\Platform\Http\HttpKernel;
use Coretsia\Platform\Http\Middleware\CorsMiddleware;
use Coretsia\Platform\Http\Middleware\FormBodyParserMiddleware;
use Coretsia\Platform\Http\Middleware\HttpMiddlewareStackBuilder;
use Coretsia\Platform\Http\Middleware\JsonBodyParserMiddleware;
use Coretsia\Platform\Http\Middleware\Pipeline;
use Coretsia\Platform\Http\Middleware\RequestBodySizeLimitMiddleware;
use Coretsia\Platform\Http\Observability\HttpAccessLogWriter;
use Coretsia\Platform\Http\Observability\HttpRequestMetricsRecorder;
use Coretsia\Platform\Http\Observability\HttpRequestSpanRecorder;
use Coretsia\Platform\Http\RequestId\RequestIdPolicy;
use Coretsia\Platform\Http\Response\HttpResponseFinalizer;
use Coretsia\Platform\Http\Tests\Support\SystemEndpointRuntimeFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class CorsPreflightReturns204WithDeterministicHeadersTest extends TestCase
{
    private const string ORIGIN = 'https://client.example.test';
    private const string OTHER = 'https://other.example.test';
    private const string VARY = 'Origin, Access-Control-Request-Method, Access-Control-Request-Headers';
    private const string REQUEST_ID = 'fixture-request-id';

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testCanonicalPreflightUsesSelectedFactoriesAndSkipsAllDownstreamProcessing(string $mode): void
    {
        $fixture = $this->boot($mode);
        try {
            $services = $fixture->container;
            $registrations = \array_values(
                \array_filter(
                    $services->get(TagRegistry::class)->all(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE),
                    static fn ($entry): bool => $entry->id() === CorsMiddleware::class,
                ),
            );
            self::assertCount(1, $registrations);
            self::assertSame(850, $registrations[0]->priority());
            self::assertSame(['toggle' => 'http.cors.enabled'], $registrations[0]->meta());
            $stack = self::stack($fixture);
            $corsIndex = \array_search(CorsMiddleware::class, $stack, true);
            self::assertIsInt($corsIndex);
            foreach (
                [
                    RequestBodySizeLimitMiddleware::class,
                    JsonBodyParserMiddleware::class,
                    FormBodyParserMiddleware::class,
                ] as $class
            ) {
                $index = \array_search($class, $stack, true);
                self::assertIsInt($index);
                self::assertTrue($corsIndex < $index);
            }
            $kernel = $fixture->kernel();
            foreach (
                [
                    [self::ORIGIN, 'POST', ['X-Zeta, content-type', 'X-ALPHA, x-zeta']],
                    [self::OTHER, 'GET', []],
                ] as $index => [$origin, $method, $headers]
            ) {
                $request = $this->preflight($fixture, $origin, $method, $headers);
                $response = $kernel->handle($request);
                self::assertSame(204, $response->getStatusCode());
                self::assertSame('', (string) $response->getBody());
                self::assertSame(0, $response->getBody()->getSize());
                self::assertGrants($response, self::grants($origin, $method, $headers !== []));
                self::assertSame([self::VARY], $response->getHeader('Vary'));
                self::assertSame(
                    [SystemEndpointRuntimeFixture::CORRELATION_ID],
                    $response->getHeader('X-Correlation-Id')
                );
                self::assertSame([self::REQUEST_ID], $response->getHeader('X-Request-Id'));
                self::assertSame(['nosniff'], $response->getHeader('X-Content-Type-Options'));
                self::assertSame(['DENY'], $response->getHeader('X-Frame-Options'));
                self::assertSame(['no-referrer'], $response->getHeader('Referrer-Policy'));
                foreach (['Content-Length', 'Transfer-Encoding', 'Content-Type'] as $name) {
                    self::assertFalse($response->hasHeader($name));
                }
                self::assertSame([], $request->getAttributes());
                self::assertSame(\array_fill(0, $index + 1, 204), $fixture->factories()->statuses);
                self::assertSame(\array_fill(0, $index + 1, ''), $fixture->factories()->bodies);
                self::assertCompletion($fixture, $index, 204, 'success');
            }
            self::assertSame(
                \array_fill(0, 2, ['http.cors.preflight_total', 1, ['outcome' => 'ok']]),
                $fixture->recordingMeter()->incrementsFor('http.cors.preflight_total')
            );
            self::assertSame([], $fixture->recordingMeter()->incrementsFor('http.cors.blocked_total'));
            self::assertSame([], $fixture->logger()->recordsFor('http.cors.blocked'));
        } finally {
            $fixture->close();
        }
    }

    #[DataProvider('decoratorCases')]
    public function testOuterDecoratorsAndEarlier204DoNotInventOrRetainPreflightGrants(
        string $mode,
        string $scenario,
    ): void {
        $fixture = $this->boot($mode);
        try {
            $events = [];
            $state = null;
            $outer = $this->createMock(MiddlewareInterface::class);
            $outer->expects(self::once())->method('process')->willReturnCallback(
                static function (ServerRequestInterface $request, RequestHandlerInterface $next) use (
                    $fixture,
                    $scenario,
                    &$events,
                    &$state,
                ): ResponseInterface {
                    $events[] = 'system-post:enter';
                    $state = $request->getAttribute(CorsRequestState::ATTRIBUTE);
                    self::assertInstanceOf(CorsRequestState::class, $state);
                    self::assertNull($state->decision());
                    $response = $next->handle($request);
                    $events[] = 'system-post:leave';
                    if ($scenario === 'earlier') {
                        self::assertNull($state->decision());
                    } else {
                        self::assertSame([
                            'operation' => 'preflight',
                            'headers' => self::grants(self::ORIGIN, 'POST', true),
                        ], $state->decision());
                    }
                    self::assertSame(204, $response->getStatusCode());
                    self::assertGrants($response, []);
                    foreach (['Content-Length', 'Transfer-Encoding', 'Content-Type', 'Vary'] as $name) {
                        self::assertFalse($response->hasHeader($name));
                    }
                    if ($scenario === 'replace') {
                        $response = $fixture->factories()->createResponse(202)->withBody(
                            $fixture->factories()->stream('replacement'),
                        );
                    }

                    return $response->withHeader('X-Decorator', 'kept')->withHeader(
                        'access-control-allow-origin',
                        'forged',
                    );
                },
            );
            $tags = clone $fixture->container->get(TagRegistry::class);
            $probes = ['App\\CorsSystemPostProbe' => $outer];
            $tags->add(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_POST, 'App\\CorsSystemPostProbe');
            foreach (
                [
                    ReservedTags::HTTP_MIDDLEWARE_APP_POST => 'app-post',
                    ReservedTags::HTTP_MIDDLEWARE_ROUTE_POST => 'route-post',
                ] as $tag => $name
            ) {
                $id = $name === 'app-post' ? 'App\\CorsAppPostProbe' : 'App\\CorsRoutePostProbe';
                $probe = $this->createMock(MiddlewareInterface::class);
                $probe->expects(self::once())->method('process')->willReturnCallback(
                    static function (ServerRequestInterface $request, RequestHandlerInterface $next) use (
                        $name,
                        &$events,
                    ): ResponseInterface {
                        $events[] = $name . ':enter';
                        $response = $next->handle($request);
                        $events[] = $name . ':leave';

                        return $response->withHeader('X-' . $name, 'kept');
                    },
                );
                $probes[$id] = $probe;
                $tags->add($tag, $id);
            }
            if ($scenario === 'earlier') {
                $earlier = $this->createMock(MiddlewareInterface::class);
                $earlier->expects(self::once())->method('process')->willReturnCallback(
                    static fn (): ResponseInterface => $fixture->factories()->createResponse(204),
                );
                $probes['App\\CorsEarlierProbe'] = $earlier;
                $tags->add(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE, 'App\\CorsEarlierProbe', 855);
            }
            $tracer = $this->createMock(TracerPortInterface::class);
            if ($scenario === 'earlier') {
                $tracer->expects(self::never())->method('startSpan');
            } else {
                $span = $this->createMock(SpanInterface::class);
                $span->expects(self::once())->method('setAttribute')->with('outcome', 'allowed');
                $span->expects(self::once())->method('end');
                $tracer->expects(self::once())->method('startSpan')
                    ->with('http.cors', self::identicalTo(['operation' => 'preflight']))->willReturn($span);
            }
            $probes[CorsMiddleware::class] = new CorsMiddleware(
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
            $config = $fixture->container->get(ConfigRepositoryInterface::class)->get('http');
            $stack = new HttpMiddlewareStackBuilder($tags)->build($config);
            $middleware = [];
            foreach ($stack as $id) {
                $middleware[] = $probes[$id] ?? $fixture->container->get($id);
            }
            // Probe after admission represents the application/routing boundary.
            $routing = $this->createMock(MiddlewareInterface::class);
            $routing->expects(self::never())->method('process');
            $middleware[] = $routing;
            $terminal = $this->createMock(RequestHandlerInterface::class);
            $terminal->expects(self::never())->method('handle');
            $kernel = self::kernel($fixture, new Pipeline($middleware, $terminal, false, [], false));
            $response = $kernel->handle($this->preflight($fixture));
            self::assertSame([
                'system-post:enter',
                'app-post:enter',
                'route-post:enter',
                'route-post:leave',
                'app-post:leave',
                'system-post:leave',
            ], $events);
            self::assertSame($scenario === 'replace' ? 202 : 204, $response->getStatusCode());
            self::assertSame($scenario === 'replace' ? 'replacement' : '', (string) $response->getBody());
            self::assertSame(['kept'], $response->getHeader('X-Decorator'));
            foreach (['X-app-post', 'X-route-post'] as $name) {
                self::assertSame($scenario === 'replace' ? [] : ['kept'], $response->getHeader($name));
            }
            self::assertSame([], $fixture->recordingMeter()->incrementsFor('http.cors.blocked_total'));
            self::assertSame([], $fixture->logger()->recordsFor('http.cors.blocked'));
            self::assertSame([self::VARY], $response->getHeader('Vary'));
            self::assertGrants($response, $scenario === 'decorate' ? self::grants(self::ORIGIN, 'POST', true) : []);
            self::assertSame($scenario === 'replace' ? [204, 202] : [204], $fixture->factories()->statuses);
            self::assertSame(
                $scenario === 'earlier' ? [] : [['http.cors.preflight_total', 1, ['outcome' => 'ok']]],
                $fixture->recordingMeter()->incrementsFor('http.cors.preflight_total'),
            );
            self::assertCompletion($fixture, 0, $response->getStatusCode(), 'success');
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function decoratorCases(): iterable
    {
        foreach (['source', 'compiled'] as $mode) {
            foreach (['decorate', 'replace', 'earlier'] as $scenario) {
                yield $mode . '-' . $scenario => [$mode, $scenario];
            }
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testOrdinaryOptionsDelegatesWithoutPreflightResponse(string $mode): void
    {
        $fixture = $this->boot($mode);
        try {
            $terminal = $this->createMock(RequestHandlerInterface::class);
            $terminal->expects(self::once())->method('handle')->willReturnCallback(
                static function (ServerRequestInterface $request) use ($fixture): ResponseInterface {
                    self::assertSame('OPTIONS', $request->getMethod());
                    self::assertFalse(\array_key_exists(CorsRequestState::ATTRIBUTE, $request->getAttributes()));

                    return $fixture->factories()->createResponse(202);
                },
            );
            $pipeline = new Pipeline(
                Pipeline::resolveServices($fixture->container, self::stack($fixture)),
                $terminal,
                false,
                [],
                false,
            );
            $request = $fixture->request('OPTIONS', '/resource', headers: ['Origin' => [self::ORIGIN]]);
            $response = self::kernel($fixture, $pipeline)->handle($request);
            self::assertSame(202, $response->getStatusCode());
            self::assertSame([202], $fixture->factories()->statuses);
            self::assertGrants($response, [
                'Access-Control-Allow-Origin' => self::ORIGIN,
                'Access-Control-Allow-Credentials' => 'true',
                'Access-Control-Expose-Headers' => 'x-correlation-id, x-request-id',
            ]);
            self::assertSame(['Origin'], $response->getHeader('Vary'));
            self::assertSame([], $fixture->recordingMeter()->incrementsFor('http.cors.preflight_total'));
            self::assertCompletion($fixture, 0, 202, 'success');
        } finally {
            $fixture->close();
        }
    }

    #[DataProvider('preemptions')]
    public function testHigherPriorityShortCircuitsLeaveAdmissionUndecided(
        string $mode,
        string $scenario,
        int $status,
    ): void {
        $overrides = match ($scenario) {
            'maintenance' => ['maintenance' => ['enabled' => true]],
            'host' => ['hosts' => ['enabled' => true, 'allowed' => ['allowed.example.test']]],
            'redirect' => [
                'https_redirect' => [
                    'enabled' => true,
                    'allow_methods' => ['OPTIONS', 'HEAD'],
                    'target_authority' => 'secure.example.test',
                ],
            ],
        };
        $fixture = $this->boot($mode, $overrides, true);
        try {
            if ($scenario === 'maintenance') {
                $fixture->maintenance()->enable(null);
            }
            $state = null;
            $observer = $this->createMock(MiddlewareInterface::class);
            $observer->expects(self::once())->method('process')->willReturnCallback(
                static function (ServerRequestInterface $request, RequestHandlerInterface $next) use (
                    &$state,
                ): ResponseInterface {
                    $state = $request->getAttribute(CorsRequestState::ATTRIBUTE);
                    self::assertInstanceOf(CorsRequestState::class, $state);
                    $response = $next->handle($request);
                    self::assertNull($state->decision());

                    return $response->withHeader('access-control-allow-origin', 'forged');
                },
            );
            $tracer = $this->createMock(TracerPortInterface::class);
            $tracer->expects(self::never())->method('startSpan');
            $tracer->expects(self::never())->method('inSpan');
            $tracer->expects(self::never())->method('currentSpan');
            $stack = self::stack($fixture);
            $middleware = Pipeline::resolveServices($fixture->container, $stack);
            $corsIndex = \array_search(CorsMiddleware::class, $stack, true);
            self::assertIsInt($corsIndex);
            $middleware[$corsIndex] = new CorsMiddleware(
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
            $terminal->expects(self::never())->method('handle');
            $response = self::kernel($fixture, new Pipeline([$observer, ...$middleware], $terminal, false, [], false))
                ->handle($this->preflight($fixture));
            self::assertSame($status, $response->getStatusCode());
            self::assertGrants($response, []);
            $vary = $scenario === 'host' ? 'Accept, ' . self::VARY : self::VARY;
            self::assertSame([$vary], $response->getHeader('Vary'));
            self::assertFalse(\in_array(204, $fixture->factories()->statuses, true));
            if ($scenario === 'redirect') {
                self::assertSame(['https://secure.example.test/resource'], $response->getHeader('Location'));
            }
            self::assertSame([], $fixture->recordingMeter()->incrementsFor('http.cors.preflight_total'));
            self::assertSame([], $fixture->recordingMeter()->incrementsFor('http.cors.blocked_total'));
            self::assertSame([], $fixture->logger()->recordsFor('http.cors.blocked'));
            self::assertCompletion($fixture, 0, $status, $status < 400 ? 'success' : 'handled_error');
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function preemptions(): iterable
    {
        foreach (['source', 'compiled'] as $mode) {
            foreach (['maintenance' => 503, 'host' => 400, 'redirect' => 308] as $scenario => $status) {
                yield $mode . '-' . $scenario => [$mode, $scenario, $status];
            }
        }
    }

    #[DataProvider('factoryFailures')]
    public function testFactoryFailureIsFatalNotBlockedAndNextPreflightSucceeds(string $mode, string $factory): void
    {
        $fixture = $this->boot($mode);
        try {
            $failure = new \RuntimeException('private-factory-failure');
            if ($factory === 'response') {
                $fixture->factories()->responseFailure = $failure;
            } else {
                $fixture->factories()->streamFailure = $failure;
            }
            $states = [];
            $observer = $this->createMock(MiddlewareInterface::class);
            $observer->expects(self::exactly(2))->method('process')->willReturnCallback(
                static function (ServerRequestInterface $request, RequestHandlerInterface $next) use (
                    &$states,
                ): ResponseInterface {
                    $state = $request->getAttribute(CorsRequestState::ATTRIBUTE);
                    self::assertInstanceOf(CorsRequestState::class, $state);
                    self::assertNull($state->decision());
                    $states[] = $state;

                    return $next->handle($request);
                },
            );
            $pipeline = new Pipeline(
                [$observer, ...Pipeline::resolveServices($fixture->container, self::stack($fixture))],
                $fixture->container->get(RequestHandlerInterface::class),
                false,
                [],
                false,
            );
            $kernel = self::kernel($fixture, $pipeline);
            try {
                $kernel->handle($this->preflight($fixture));
                self::fail('Preflight factory failure must propagate.');
            } catch (\RuntimeException $actual) {
                self::assertSame(\RuntimeException::class, $actual::class);
                self::assertSame('http-cors-preflight-response-invalid', $actual->getMessage());
                self::assertNull($actual->getPrevious());
                self::assertCompletion($fixture, 0, 'unknown', 'fatal_error', $actual);
            }
            self::assertCount(1, $states);
            self::assertNull($states[0]->decision());
            self::assertSame([204], $fixture->factories()->statuses);
            self::assertSame($factory === 'response' ? [] : [''], $fixture->factories()->bodies);
            self::assertSame([], $fixture->recordingMeter()->incrementsFor('http.cors.preflight_total'));
            self::assertSame([], $fixture->recordingMeter()->incrementsFor('http.cors.blocked_total'));
            self::assertSame([], $fixture->logger()->recordsFor('http.cors.blocked'));
            $response = $kernel->handle($this->preflight($fixture, self::OTHER, 'GET', []));
            self::assertSame(204, $response->getStatusCode());
            self::assertGrants($response, self::grants(self::OTHER, 'GET', false));
            self::assertCount(2, $states);
            self::assertNotSame($states[0], $states[1]);
            self::assertNull($states[0]->decision());
            self::assertSame([
                'operation' => 'preflight',
                'headers' => self::grants(self::OTHER, 'GET', false),
            ], $states[1]->decision());
            self::assertCompletion($fixture, 1, 204, 'success');
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function factoryFailures(): iterable
    {
        foreach (['source', 'compiled'] as $mode) {
            foreach (['response', 'stream'] as $factory) {
                yield $mode . '-' . $factory => [$mode, $factory];
            }
        }
    }

    private function boot(
        string $mode,
        array $overrides = [],
        bool $problemDetails = false,
    ): SystemEndpointRuntimeFixture {
        return SystemEndpointRuntimeFixture::boot($mode, fn (string $class): object => $this->createStub($class), [
            'problemDetails' => $problemDetails,
            'http' => \array_replace_recursive([
                'cors' => [
                    'enabled' => true,
                    'allowed_origins' => [self::ORIGIN, self::OTHER],
                    'allowed_headers' => ['X-Zeta', 'Content-Type', 'X-Alpha'],
                    'allow_credentials' => true,
                ],
                'request_id' => ['enabled' => true, 'accept_from_upstream' => true],
                'request' => ['max_body_bytes' => 16, 'json' => ['enabled' => true], 'form' => ['enabled' => true]],
            ], $overrides),
        ]);
    }

    /** @param list<string> $headers */
    private function preflight(
        SystemEndpointRuntimeFixture $fixture,
        string $origin = self::ORIGIN,
        string $method = 'POST',
        array $headers = ['X-Zeta, content-type', 'X-ALPHA, x-zeta'],
    ): ServerRequestInterface {
        $body = $this->createMock(StreamInterface::class);
        foreach (
            [
                'getSize',
                'read',
                'tell',
                'eof',
                'isReadable',
                'isSeekable',
                'getContents',
                'rewind',
                'seek',
            ] as $operation
        ) {
            $body->expects(self::never())->method($operation);
        }
        $requestHeaders = [
            'Origin' => [$origin],
            'Access-Control-Request-Method' => [$method],
            'Content-Type' => ['application/x-www-form-urlencoded; charset=invalid'],
            'Content-Length' => ['1000'],
            'X-Request-Id' => [self::REQUEST_ID],
        ];
        if ($headers !== []) {
            $requestHeaders['Access-Control-Request-Headers'] = $headers;
        }

        return $fixture->request('OPTIONS', '/resource', headers: $requestHeaders, body: $body);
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
    private static function grants(string $origin, string $method, bool $headers): array
    {
        return [
            'Access-Control-Allow-Origin' => $origin,
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Allow-Methods' => $method,
            ...($headers ? ['Access-Control-Allow-Headers' => 'content-type, x-alpha, x-zeta'] : []),
            'Access-Control-Max-Age' => '600',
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

    private static function assertCompletion(
        SystemEndpointRuntimeFixture $fixture,
        int $index,
        int|string $status,
        string $outcome,
        ?\Throwable $failure = null,
    ): void {
        self::assertCount($index + 1, $fixture->runtime()->begins);
        self::assertCount($index + 1, $fixture->runtime()->completions);
        self::assertSame(
            [$fixture->runtime()->begins[$index], $outcome, $failure],
            $fixture->runtime()->completions[$index]
        );
        self::assertSame('http', $fixture->runtime()->begins[$index]->context()['type']);
        $labels = ['method' => 'OPTIONS', 'status' => $status, 'outcome' => $outcome];
        $increments = $fixture->recordingMeter()->incrementsFor('http.request_total');
        self::assertCount($index + 1, $increments);
        self::assertSame(['http.request_total', 1, $labels], $increments[$index]);
        $logs = $fixture->logger()->recordsFor('http.request.completed');
        self::assertCount($index + 1, $logs);
        self::assertSame($status, $logs[$index][2]['status']);
        self::assertSame($outcome, $logs[$index][2]['outcome']);
        self::assertSame([], $fixture->container->get(ContextStore::class)->all());
    }
}
