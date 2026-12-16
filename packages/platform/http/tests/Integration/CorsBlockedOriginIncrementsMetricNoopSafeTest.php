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
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\SpanInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Foundation\Logging\NoopLogger;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Observability\Tracing\NoopTracer;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\Cors\CorsRequestState;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

final class CorsBlockedOriginIncrementsMetricNoopSafeTest extends TestCase
{
    private const string ORIGIN = 'https://private-client.example.test';
    private const string REJECTED = 'https://private-rejected.example.test';
    private const string HEADER = 'X-Private-Requested';

    #[DataProvider('observationCases')]
    public function testDecisionObservationsAreExactAndFailuresAreIsolated(
        string $scenario,
        bool $tracing,
        bool $metrics,
        bool $logging,
        string $fault,
    ): void {
        $fixture = SystemEndpointRuntimeFixture::boot(
            'source',
            fn (string $class): object => $this->createStub($class),
        );
        try {
            $responseFailure = \str_starts_with($scenario, 'response-');
            $preflight = $responseFailure || \in_array(
                $scenario,
                ['allowed-preflight', 'blocked-preflight', 'stream-failure'],
                true,
            );
            $blocked = \str_starts_with($scenario, 'blocked-');
            $bypass = \in_array($scenario, ['disabled', 'originless'], true);
            $failed = $responseFailure || \in_array($scenario, ['policy-failure', 'stream-failure'], true);
            $operation = $preflight ? 'preflight' : 'simple';
            $outcome = $failed ? 'failed' : ($blocked ? 'blocked' : 'allowed');
            $state = new CorsRequestState($preflight);
            $failure = new \RuntimeException('private-primary-failure');
            $sinkFailure = new \Error('private-sink-failure');
            $events = [];
            $span = $this->createMock(SpanInterface::class);
            $started = $tracing && !$bypass && $fault !== 'start';
            $span->expects($started ? self::once() : self::never())->method('setAttribute')->willReturnCallback(
                static function (string $key, mixed $value) use (&$events, $fault, $sinkFailure): void {
                    $events[] = ['attribute', $key, $value];
                    if ($fault === 'attribute' || $fault === 'all') {
                        throw $sinkFailure;
                    }
                },
            );
            $span->expects($started ? self::once() : self::never())->method('end')->willReturnCallback(
                static function () use (&$events, $fault, $sinkFailure): void {
                    $events[] = ['end'];
                    if ($fault === 'end' || $fault === 'all') {
                        throw $sinkFailure;
                    }
                },
            );
            foreach (['setAttributes', 'addEvent', 'recordException', 'name'] as $method) {
                $span->expects(self::never())->method($method);
            }
            $tracer = $this->createMock(TracerPortInterface::class);
            $tracer->expects($tracing && !$bypass ? self::once() : self::never())->method(
                'startSpan',
            )->willReturnCallback(
                static function (string $name, array $attributes) use (
                    &$events,
                    $span,
                    $fault,
                    $sinkFailure,
                ): SpanInterface {
                    $events[] = ['start', $name, $attributes];
                    if ($fault === 'start') {
                        throw $sinkFailure;
                    }

                    return $span;
                },
            );
            $tracer->expects(self::never())->method('inSpan');
            $tracer->expects(self::never())->method('currentSpan');

            $increments = [];
            if ($metrics && !$bypass && !$failed) {
                if ($preflight) {
                    $increments[] = ['http.cors.preflight_total', 1, ['outcome' => $blocked ? 'blocked' : 'ok']];
                }
                if ($blocked) {
                    $increments[] = ['http.cors.blocked_total', 1, ['status' => 403, 'outcome' => 'blocked']];
                }
            }
            $meter = $this->createMock(MeterPortInterface::class);
            $meter->expects(self::exactly(\count($increments)))->method('increment')->willReturnCallback(
                static function (string $name, int $delta, array $labels) use (&$events, $fault, $sinkFailure): void {
                    $events[] = ['increment', $name, $delta, $labels];
                    if ($fault === $name || $fault === 'all') {
                        throw $sinkFailure;
                    }
                },
            );
            $meter->expects(self::never())->method('observe');
            $warning = $logging && $blocked;
            $logger = $this->createMock(LoggerInterface::class);
            $logger->expects($warning ? self::once() : self::never())->method('warning')->willReturnCallback(
                static function (string|\Stringable $message, array $context) use (
                    &$events,
                    $fault,
                    $sinkFailure,
                ): void {
                    $events[] = ['warning', $message, $context];
                    if ($fault === 'warning' || $fault === 'all') {
                        throw $sinkFailure;
                    }
                },
            );
            foreach (['emergency', 'alert', 'critical', 'error', 'notice', 'info', 'debug', 'log'] as $method) {
                $logger->expects(self::never())->method($method);
            }

            $headers = [
                'X-Request-Id' => ['private-request-identity'],
                'X-Correlation-Id' => ['private-correlation-identity'],
                self::HEADER => ['private-header-value'],
            ];
            if ($scenario !== 'originless') {
                $headers['Origin'] = [$scenario === 'blocked-simple' ? self::REJECTED : self::ORIGIN];
            }
            if ($preflight) {
                $headers['Access-Control-Request-Method'] = ['POST'];
                $headers['Access-Control-Request-Headers'] = [$blocked ? 'X-Private-Rejected' : self::HEADER];
            }
            $request = $fixture->request(
                $preflight ? 'OPTIONS' : 'GET',
                '/private-resource',
                headers: $headers,
                attributes: $scenario === 'disabled' ? [] : [CorsRequestState::ATTRIBUTE => $state],
            );
            if ($scenario === 'policy-failure') {
                // Classification succeeds; a later PSR-7 read fails inside evaluate().
                $request = $this->createMock(ServerRequestInterface::class);
                $request->expects(self::once())->method('getAttribute')->with(CorsRequestState::ATTRIBUTE)
                    ->willReturn($state);
                $originReads = 0;
                $request->expects(self::exactly(2))->method('getHeader')->with('Origin')->willReturnCallback(
                    static function () use ($failure, &$originReads): array {
                        if (++$originReads === 2) {
                            throw $failure;
                        }

                        return [self::ORIGIN];
                    },
                );
                $request->method('getMethod')->willReturn('GET');
            }
            $responses = $fixture->factories();
            if ($scenario === 'response-failure') {
                $fixture->factories()->responseFailure = $failure;
            } elseif ($scenario === 'stream-failure') {
                $fixture->factories()->streamFailure = $failure;
            } elseif ($responseFailure) {
                $initial = $this->createMock(ResponseInterface::class);
                $initial->method('getStatusCode')->willReturn($scenario === 'response-status' ? 202 : 204);
                if ($scenario === 'response-status') {
                    $initial->expects(self::never())->method('withBody');
                } else {
                    $mutation = $initial->expects(self::once())->method('withBody');
                    if ($scenario === 'response-mutation') {
                        $mutation->willThrowException($failure);
                    } elseif ($scenario === 'response-type') {
                        $mutation->willReturn($this->createStub(MessageInterface::class));
                    } else {
                        /** @var ResponseInterface&Stub $finalized */
                        $finalized = $this->createStub(ResponseInterface::class);
                        $finalized->method('getStatusCode')->willReturn(
                            $scenario === 'response-final-status' ? 202 : 204,
                        );
                        $mutation->willReturnCallback(
                            static function (StreamInterface $body) use (
                                $finalized,
                                $scenario,
                                $fixture,
                            ): ResponseInterface {
                                $finalized->method('getBody')->willReturn(
                                    $scenario === 'response-body' ? $fixture->factories()->stream('') : $body,
                                );

                                return $finalized;
                            },
                        );
                    }
                }
                /** @var ResponseFactoryInterface&MockObject $responses */
                $responses = $this->createMock(ResponseFactoryInterface::class);
                $responses->expects(self::once())->method('createResponse')->with(204)->willReturn($initial);
            }
            $response = $this->createStub(ResponseInterface::class);
            $delegates = !$preflight && !$blocked && !$failed;
            $terminal = $this->createMock(RequestHandlerInterface::class);
            $terminal->expects($delegates ? self::once() : self::never())->method('handle')->willReturnCallback(
                static function (ServerRequestInterface $accepted) use (
                    &$events,
                    $scenario,
                    $request,
                    $response,
                    $failure,
                ): ResponseInterface {
                    $events[] = ['delegate'];
                    if ($scenario === 'disabled') {
                        self::assertSame($request, $accepted);
                    } else {
                        self::assertNull($accepted->getAttribute(CorsRequestState::ATTRIBUTE));
                    }
                    if ($scenario === 'downstream-failure') {
                        throw $failure;
                    }

                    return $response;
                },
            );
            $middleware = new CorsMiddleware(
                new CorsPolicy(
                    $scenario !== 'disabled',
                    [self::ORIGIN],
                    ['GET', 'POST'],
                    [self::HEADER],
                    [],
                    false,
                    600,
                ),
                $responses,
                $fixture->factories(),
                $tracer,
                $meter,
                $logger,
                $tracing,
                $metrics,
                $logging,
            );
            $actual = null;
            $caught = null;
            try {
                $actual = $middleware->process($request, $terminal);
            } catch (\Throwable $throwable) {
                $caught = $throwable;
            }
            if ($blocked) {
                self::assertInstanceOf(CorsBlockedException::class, $caught);
                self::assertSame('CORETSIA_HTTP_CORS_BLOCKED: http-cors-blocked', $caught->getMessage());
                self::assertNull($caught->getPrevious());
                self::assertSame(['operation' => $operation, 'headers' => null], $state->decision());
            } elseif (\in_array($scenario, ['policy-failure', 'downstream-failure'], true)) {
                self::assertSame($failure, $caught);
            } elseif ($failed) {
                self::assertInstanceOf(\RuntimeException::class, $caught);
                self::assertSame(\RuntimeException::class, $caught::class);
                self::assertSame('http-cors-preflight-response-invalid', $caught->getMessage());
                self::assertNull($caught->getPrevious());
            } else {
                self::assertNull($caught);
                if ($preflight) {
                    self::assertInstanceOf(ResponseInterface::class, $actual);
                    self::assertSame(204, $actual->getStatusCode());
                    self::assertSame('', (string) $actual->getBody());
                } else {
                    self::assertSame($response, $actual);
                }
            }
            if ($failed || $bypass) {
                self::assertNull($state->decision());
            } elseif (!$blocked) {
                self::assertSame([
                    'operation' => $operation,
                    'headers' => [
                        'Access-Control-Allow-Origin' => self::ORIGIN,
                        ...($preflight ? [
                            'Access-Control-Allow-Methods' => 'POST',
                            'Access-Control-Allow-Headers' => \strtolower(self::HEADER),
                            'Access-Control-Max-Age' => '600',
                        ] : []),
                    ],
                ], $state->decision());
            }
            // Exact full sink arguments exclude any extra identifiers, raw values, hashes,
            // lengths or Throwable data, even when a sink throws after recording its attempt.
            $expected = [];
            if ($tracing && !$bypass) {
                $expected[] = ['start', 'http.cors', ['operation' => $operation]];
            }
            if ($started) {
                $expected[] = ['attribute', 'outcome', $outcome];
                $expected[] = ['end'];
            }
            foreach ($increments as $increment) {
                $expected[] = ['increment', ...$increment];
            }
            if ($warning) {
                $expected[] = [
                    'warning',
                    'http.cors.blocked',
                    ['operation' => $operation, 'outcome' => 'blocked', 'status' => 403],
                ];
            }
            if ($delegates) {
                $expected[] = ['delegate'];
            }
            self::assertSame($expected, $events);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, bool, bool, string}> */
    public static function observationCases(): iterable
    {
        foreach (
            [
                'allowed-preflight',
                'blocked-preflight',
                'allowed-simple',
                'blocked-simple',
                'disabled',
                'originless',
            ] as $scenario
        ) {
            foreach ([false, true] as $tracing) {
                foreach ([false, true] as $metrics) {
                    foreach ([false, true] as $logging) {
                        yield $scenario . '-' . (int) $tracing . (int) $metrics . (int) $logging => [
                            $scenario,
                            $tracing,
                            $metrics,
                            $logging,
                            'none',
                        ];
                    }
                }
            }
        }
        foreach (
            [
                'allowed-preflight',
                'blocked-preflight',
                'allowed-simple',
                'blocked-simple',
                'downstream-failure',
                'policy-failure',
                'response-failure',
                'stream-failure',
            ] as $scenario
        ) {
            foreach (
                [
                    'start',
                    'attribute',
                    'end',
                    'http.cors.preflight_total',
                    'http.cors.blocked_total',
                    'warning',
                    'all',
                ] as $fault
            ) {
                yield $scenario . '-' . $fault => [$scenario, true, true, true, $fault];
            }
        }
        foreach (
            [
                'response-status',
                'response-mutation',
                'response-type',
                'response-final-status',
                'response-body',
            ] as $scenario
        ) {
            foreach (['none', 'start', 'attribute', 'end', 'all'] as $fault) {
                yield $scenario . '-' . $fault => [$scenario, true, true, true, $fault];
            }
        }
    }

    #[DataProvider('noopCases')]
    public function testFoundationNoopBindingsPreserveDecision(bool $preflight, bool $blocked): void
    {
        $fixture = SystemEndpointRuntimeFixture::boot(
            'source',
            fn (string $class): object => $this->createStub($class),
            ['recordMeter' => false],
        );
        try {
            $state = new CorsRequestState($preflight);
            $headers = ['Origin' => [$blocked ? self::REJECTED : self::ORIGIN]];
            if ($preflight) {
                $headers['Access-Control-Request-Method'] = ['GET'];
            }
            $request = $fixture->request(
                $preflight ? 'OPTIONS' : 'GET',
                '/resource',
                headers: $headers,
                attributes: [CorsRequestState::ATTRIBUTE => $state],
            );
            $response = $this->createStub(ResponseInterface::class);
            $terminal = $this->createMock(RequestHandlerInterface::class);
            $terminal->expects(!$preflight && !$blocked ? self::once() : self::never())->method('handle')
                ->willReturn($response);
            $tracer = $fixture->container->get(TracerPortInterface::class);
            $meter = $fixture->container->get(MeterPortInterface::class);
            self::assertInstanceOf(NoopTracer::class, $tracer);
            self::assertInstanceOf(NoopMeter::class, $meter);
            $middleware = new CorsMiddleware(
                new CorsPolicy(true, [self::ORIGIN], ['GET'], [], [], false, 0),
                $fixture->factories(),
                $fixture->factories(),
                $tracer,
                $meter,
                new NoopLogger(),
                true,
                true,
                true,
            );
            try {
                $actual = $middleware->process($request, $terminal);
                self::assertFalse($blocked);
                if ($preflight) {
                    self::assertSame(204, $actual->getStatusCode());
                } else {
                    self::assertSame($response, $actual);
                }
            } catch (CorsBlockedException $failure) {
                self::assertTrue($blocked);
                self::assertSame('CORETSIA_HTTP_CORS_BLOCKED: http-cors-blocked', $failure->getMessage());
            }
            self::assertNotNull($state->decision());
            self::assertSame($blocked, $state->decision()['headers'] === null);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function noopCases(): iterable
    {
        foreach ([false, true] as $preflight) {
            foreach ([false, true] as $blocked) {
                yield (int) $preflight . '-' . (int) $blocked => [$preflight, $blocked];
            }
        }
    }

    #[DataProvider('kernelCases')]
    public function testCanonicalCompletionObservationsAreNotDuplicated(
        string $mode,
        bool $maintenance,
        bool $blocked,
    ): void {
        $fixture = SystemEndpointRuntimeFixture::boot($mode, fn (string $class): object => $this->createStub($class), [
            'problemDetails' => true,
            'http' => [
                'cors' => ['enabled' => true, 'allowed_origins' => [self::ORIGIN]],
                'maintenance' => ['enabled' => $maintenance],
            ],
        ]);
        try {
            if ($maintenance) {
                $fixture->maintenance()->enable(null);
            }
            $services = $fixture->container;
            $config = $services->get(ConfigRepositoryInterface::class)->get('http');
            $stack = $services->get(HttpMiddlewareStackBuilder::class)->build($config);
            $middleware = Pipeline::resolveServices($services, $stack);
            $corsIndex = \array_search(CorsMiddleware::class, $stack, true);
            self::assertIsInt($corsIndex);
            $starts = [];
            $attributes = [];
            $ends = [];
            $spans = [];
            foreach ($maintenance ? ['http.request'] : ['http.request', 'http.cors'] as $name) {
                $span = $this->createMock(SpanInterface::class);
                $span->expects(self::exactly($name === 'http.request' ? 3 : 1))->method(
                    'setAttribute',
                )->willReturnCallback(
                    static function (string $key, mixed $value) use (&$attributes, $name): void {
                        $attributes[] = [$name, $key, $value];
                    },
                );
                $span->expects(self::once())->method('end')->willReturnCallback(
                    static function () use (&$ends, $name): void {
                        $ends[] = $name;
                    },
                );
                foreach (['recordException', 'setAttributes', 'addEvent'] as $method) {
                    $span->expects(self::never())->method($method);
                }
                $spans[$name] = $span;
            }
            $tracer = $this->createMock(TracerPortInterface::class);
            $tracer->expects(self::exactly(\count($spans)))->method('startSpan')->willReturnCallback(
                static function (string $name, array $data) use (&$starts, $spans): SpanInterface {
                    $starts[] = [$name, $data];

                    return $spans[$name] ?? throw new \LogicException('unexpected-span');
                },
            );
            $tracer->expects(self::never())->method('inSpan');
            $tracer->expects(self::never())->method('currentSpan');
            $middleware[$corsIndex] = new CorsMiddleware(
                $services->get(CorsPolicy::class),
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
            $kernel = new HttpKernel(
                $fixture->runtime(),
                $services->get(Stopwatch::class),
                new Pipeline($middleware, $terminal, false, [], false),
                $services->get(HttpResponseFinalizer::class),
                $services->get(HttpRequestMetricsRecorder::class),
                $services->get(HttpAccessLogWriter::class),
                new HttpRequestSpanRecorder($tracer, true),
                $services->get(RequestIdPolicy::class),
                $services->get(CorsPolicy::class),
            );
            $response = $kernel->handle($fixture->request('OPTIONS', '/resource', headers: [
                'Origin' => [$blocked ? self::REJECTED : self::ORIGIN],
                'Access-Control-Request-Method' => ['GET'],
            ]));
            $status = $maintenance ? 503 : ($blocked ? 403 : 204);
            $outcome = $status === 204 ? 'success' : 'handled_error';
            $labels = ['method' => 'OPTIONS', 'status' => $status, 'outcome' => $outcome];
            self::assertSame($status, $response->getStatusCode());
            self::assertSame([
                ['http.request', ['method' => 'OPTIONS']],
                ...($maintenance ? [] : [['http.cors', ['operation' => 'preflight']]]),
            ], $starts);
            self::assertSame([
                ...($maintenance ? [] : [['http.cors', 'outcome', $blocked ? 'blocked' : 'allowed']]),
                ['http.request', 'method', 'OPTIONS'],
                ['http.request', 'status', $status],
                ['http.request', 'outcome', $outcome],
            ], $attributes);
            self::assertSame($maintenance ? ['http.request'] : ['http.cors', 'http.request'], $ends);
            self::assertSame([
                ...($maintenance ? [['http.maintenance_total', 1, ['outcome' => 'served']]] : []),
                ...($maintenance ? [] : [['http.cors.preflight_total', 1, ['outcome' => $blocked ? 'blocked' : 'ok']]]),
                ...(!$maintenance && $blocked ? [
                    [
                        'http.cors.blocked_total',
                        1,
                        ['status' => 403, 'outcome' => 'blocked'],
                    ],
                ] : []),
                ['http.request_total', 1, $labels],
            ], $fixture->recordingMeter()->increments);
            $observations = $fixture->recordingMeter()->observations;
            self::assertCount(1, $observations);
            self::assertSame(['http.request_duration_ms', $observations[0][1], $labels], $observations[0]);
            self::assertIsInt($observations[0][1]);
            self::assertGreaterThanOrEqual(0, $observations[0][1]);
            self::assertSame(
                !$maintenance && $blocked ? [
                    [
                        'warning',
                        'http.cors.blocked',
                        ['operation' => 'preflight', 'outcome' => 'blocked', 'status' => 403],
                    ],
                ] : [],
                $fixture->logger()->recordsFor('http.cors.blocked'),
            );
            self::assertSame([
                [
                    'info',
                    'http.request.completed',
                    [
                        ...$labels,
                        'duration_ms' => $observations[0][1],
                        'route_template' => 'unknown',
                        'correlation_id' => SystemEndpointRuntimeFixture::CORRELATION_ID,
                    ],
                ],
            ], $fixture->logger()->recordsFor('http.request.completed'));
            self::assertCount(1, $fixture->runtime()->begins);
            self::assertSame([[$fixture->runtime()->begins[0], $outcome, null]], $fixture->runtime()->completions);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, bool}> */
    public static function kernelCases(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            yield $mode . '-allowed' => [$mode, false, false];
            yield $mode . '-blocked' => [$mode, false, true];
            yield $mode . '-bypassed' => [$mode, true, false];
        }
    }
}
