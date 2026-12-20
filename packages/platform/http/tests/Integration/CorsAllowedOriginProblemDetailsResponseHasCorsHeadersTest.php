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
use Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\SpanInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\Cors\CorsRequestState;
use Coretsia\Platform\Http\Exception\BadJsonException;
use Coretsia\Platform\Http\Exception\CorsBlockedException;
use Coretsia\Platform\Http\Exception\IntentionalErrorException;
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
use Coretsia\Platform\ProblemDetails\Adapter\ErrorDescriptorToProblemDetailsAdapter;
use Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsHtmlRenderer;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsJsonRenderer;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class CorsAllowedOriginProblemDetailsResponseHasCorsHeadersTest extends TestCase
{
    private const string ORIGIN = 'https://client.example.test';
    private const string OTHER = 'https://other.example.test';

    #[DataProvider('errorCases')]
    public function testOnlyCompletedAdmissionSurvivesCanonicalErrorBoundary(string $mode, int $errorStatus): void
    {
        $fixture = SystemEndpointRuntimeFixture::boot($mode, fn (string $class): object => $this->createStub($class), [
            'problemDetails' => true,
            'problem_details' => [
                'renderers' => ['enabled' => ['json' => true, 'html' => false]],
            ],
            'reporter' => true,
            'http' => [
                'cors' => [
                    'enabled' => true,
                    'allowed_origins' => [self::ORIGIN, self::OTHER],
                    'allowed_methods' => ['GET'],
                    'allow_credentials' => true,
                    'exposed_headers' => ['X-Request-Id', 'X-Correlation-Id'],
                ],
                'request_id' => ['enabled' => false],
            ],
        ]);
        try {
            $services = $fixture->container;
            $config = $services->get(ConfigRepositoryInterface::class)->get('http');
            $stack = $services->get(HttpMiddlewareStackBuilder::class)->build($config);
            self::assertSame(HttpErrorHandlingMiddleware::class, $stack[0]);
            $middleware = Pipeline::resolveServices($services, $stack);
            $corsIndex = \array_search(CorsMiddleware::class, $stack, true);
            self::assertIsInt($corsIndex);
            $failure = $errorStatus === 400 ? BadJsonException::invalid() : IntentionalErrorException::intentional();
            $title = $errorStatus === 400 ? 'Bad Request' : 'Internal Server Error';
            $scenario = '';
            $states = [];
            $atUnwind = [];
            $rawResponse = null;
            $reads = [];
            $spanEvents = [];
            $tracer = $this->createMock(TracerPortInterface::class);
            $tracer->expects(self::exactly(9))->method('startSpan')->willReturnCallback(
                function (string $name, array $attributes) use (&$spanEvents): SpanInterface {
                    $spanEvents[] = ['start', $name, $attributes];
                    /** @var SpanInterface&MockObject $span */
                    $span = $this->createMock(SpanInterface::class);
                    $span->expects(self::exactly($name === 'http.request' ? 3 : 1))->method(
                        'setAttribute',
                    )->willReturnCallback(
                        static function (string $key, mixed $value) use (&$spanEvents, $name): void {
                            $spanEvents[] = ['attribute', $name, $key, $value];
                        },
                    );
                    $span->expects(self::once())->method('end')->willReturnCallback(
                        static function () use (&$spanEvents, $name): void {
                            $spanEvents[] = ['end', $name];
                        },
                    );
                    foreach (['recordException', 'setAttributes', 'addEvent'] as $method) {
                        $span->expects(self::never())->method($method);
                    }

                    return $span;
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
            $admissionProbe = $this->createMock(MiddlewareInterface::class);
            $admissionProbe->expects(self::exactly(6))->method('process')->willReturnCallback(
                function (ServerRequestInterface $request, RequestHandlerInterface $next) use (
                    $fixture,
                    $failure,
                    &$scenario,
                    &$atUnwind,
                    &$reads,
                ): ResponseInterface {
                    $state = $request->getAttribute(CorsRequestState::ATTRIBUTE);
                    self::assertInstanceOf(CorsRequestState::class, $state);
                    self::assertNull($state->decision());
                    if ($scenario === 'before-error') {
                        throw $failure;
                    }
                    if ($scenario === 'earlier') {
                        return $fixture->factories()->createResponse(204);
                    }

                    // Instrument the actual admission reads. The downstream request
                    // remains the immutable fixture request with the handoff removed.
                    /** @var ServerRequestInterface&MockObject $probe */
                    $probe = $this->createMock(ServerRequestInterface::class);
                    $probe->method('getMethod')->willReturn($request->getMethod());
                    $probe->expects(self::once())->method('getAttribute')->with(CorsRequestState::ATTRIBUTE)
                        ->willReturn($state);
                    $probe->expects(self::exactly($scenario === 'originless' ? 1 : 3))->method(
                        'getHeader',
                    )->willReturnCallback(
                        static function (string $name) use ($request, &$reads): array {
                            $reads[] = $name;

                            return $request->getHeader($name);
                        },
                    );
                    $probe->expects($scenario === 'blocked' ? self::never() : self::once())->method('withoutAttribute')
                        ->with(CorsRequestState::ATTRIBUTE)
                        ->willReturn($request->withoutAttribute(CorsRequestState::ATTRIBUTE));
                    try {
                        return $next->handle($probe);
                    } catch (\Throwable $caught) {
                        $atUnwind[] = [$state->decision(), $caught];

                        throw $caught;
                    }
                },
            );
            \array_splice($middleware, $corsIndex, 0, [$admissionProbe]);
            $outer = $this->createMock(MiddlewareInterface::class);
            $outer->expects(self::exactly(6))->method('process')->willReturnCallback(
                static function (ServerRequestInterface $request, RequestHandlerInterface $next) use (
                    &$states,
                    &$rawResponse,
                ): ResponseInterface {
                    $state = $request->getAttribute(CorsRequestState::ATTRIBUTE);
                    self::assertInstanceOf(CorsRequestState::class, $state);
                    self::assertNull($state->decision());
                    foreach ($states as $previous) {
                        self::assertNotSame($previous, $state);
                    }
                    $states[] = $state;
                    // The real outermost error boundary has returned at this point;
                    // finalization must use the completed state, not re-admit input.
                    $rawResponse = $next->handle($request)
                        ->withHeader('X-Application', 'preserved')
                        ->withHeader('Vary', 'Accept-Encoding')
                        ->withHeader('access-control-allow-origin', 'forged');

                    return $rawResponse;
                },
            );
            $terminal = $this->createMock(RequestHandlerInterface::class);
            $terminal->expects(self::exactly(3))->method('handle')->willReturnCallback(
                static function (ServerRequestInterface $request) use (
                    &$scenario,
                    $failure,
                    $fixture,
                ): ResponseInterface {
                    self::assertNull($request->getAttribute(CorsRequestState::ATTRIBUTE));
                    if ($scenario === 'originless') {
                        return $fixture->factories()->createResponse(200)->withBody(
                            $fixture->factories()->stream('normal'),
                        );
                    }

                    throw $failure;
                },
            );
            $kernel = new HttpKernel(
                $fixture->runtime(),
                $services->get(Stopwatch::class),
                new Pipeline([$outer, ...$middleware], $terminal, false, [], false),
                $services->get(HttpResponseFinalizer::class),
                $services->get(HttpRequestMetricsRecorder::class),
                $services->get(HttpAccessLogWriter::class),
                new HttpRequestSpanRecorder($tracer, true),
                $services->get(RequestIdPolicy::class),
                $services->get(CorsPolicy::class),
            );
            $reportCount = 0;
            $decisions = [];
            foreach (
                [
                    'allowed-error',
                    'before-error',
                    'earlier',
                    'blocked',
                    'originless',
                    'next-allowed-error',
                ] as $index => $scenario
            ) {
                $allowed = \in_array($scenario, ['allowed-error', 'next-allowed-error'], true);
                $origin = $scenario === 'next-allowed-error' ? self::OTHER : self::ORIGIN;
                $method = $scenario === 'blocked' ? 'DELETE' : 'GET';
                $headers = $scenario === 'originless' ? [] : ['Origin' => [$origin]];
                $reads = [];
                $spanEvents = [];
                $atUnwind = [];
                $rawResponse = null;
                // The transport instance must not be used for independent policy
                // re-evaluation, even if its original Origin would be allowed.
                $request = $this->createMock(ServerRequestInterface::class);
                $request->method('getMethod')->willReturn($method);
                $request->expects(self::never())->method('getHeader');
                $request->expects(self::never())->method('getHeaderLine');
                $request->expects(self::never())->method('getHeaders');
                $request->expects(self::once())->method('withAttribute')->willReturnCallback(
                    function (string $name, mixed $value) use (
                        $fixture,
                        $method,
                        $headers,
                        $scenario,
                    ): ServerRequestInterface {
                        self::assertSame(CorsRequestState::ATTRIBUTE, $name);
                        self::assertInstanceOf(CorsRequestState::class, $value);

                        $fixtureRequest = $fixture->request(
                            $method,
                            '/resource',
                            headers: $headers,
                            attributes: [$name => $value],
                        );
                        /** @var ServerRequestInterface&MockObject $pipelineRequest */
                        $pipelineRequest = $this->createMock(ServerRequestInterface::class);
                        $pipelineRequest->method('getMethod')->willReturn($method);
                        $pipelineRequest->method('getAttribute')->willReturnCallback(
                            $fixtureRequest->getAttribute(...),
                        );
                        $pipelineRequest->method('withoutAttribute')->willReturnCallback(
                            $fixtureRequest->withoutAttribute(...),
                        );
                        $pipelineRequest->expects(
                            self::exactly(
                                match ($scenario) {
                                    'before-error', 'earlier' => 0,
                                    'originless' => 1,
                                    default => 3,
                                },
                            ),
                        )->method('getHeader')->with('Origin')->willReturn($headers['Origin'] ?? []);

                        return $pipelineRequest;
                    },
                );
                $response = $kernel->handle($request);
                $status = match ($scenario) {
                    'earlier' => 204,
                    'blocked' => 403,
                    'originless' => 200,
                    default => $errorStatus,
                };
                $outcome = $status < 400 ? 'success' : 'handled_error';
                $grants = $allowed ? [
                    'Access-Control-Allow-Origin' => $origin,
                    'Access-Control-Allow-Credentials' => 'true',
                    'Access-Control-Expose-Headers' => 'x-correlation-id, x-request-id',
                ] : [];
                $expectedDecision = $allowed || $scenario === 'blocked' ? [
                    'operation' => 'simple',
                    'headers' => $allowed ? $grants : null,
                ] : null;
                $decisions[] = $expectedDecision;
                self::assertCount($index + 1, $states);
                foreach ($states as $position => $state) {
                    self::assertSame($decisions[$position], $state->decision());
                }
                if ($allowed) {
                    self::assertSame([[$expectedDecision, $failure]], $atUnwind);
                } elseif ($scenario === 'blocked') {
                    self::assertCount(1, $atUnwind);
                    self::assertSame($expectedDecision, $atUnwind[0][0]);
                    self::assertInstanceOf(CorsBlockedException::class, $atUnwind[0][1]);
                } else {
                    self::assertSame([], $atUnwind);
                }
                self::assertSame(
                    $allowed || $scenario === 'blocked' ? ['Origin', 'Origin', 'Origin'] :
                        ($scenario === 'originless' ? ['Origin'] : []),
                    $reads,
                );
                self::assertInstanceOf(ResponseInterface::class, $rawResponse);
                self::assertSame($status, $rawResponse->getStatusCode());
                self::assertSame($status, $response->getStatusCode());
                self::assertSame($rawResponse->getBody(), $response->getBody());
                self::assertSame(['forged'], $rawResponse->getHeader('Access-Control-Allow-Origin'));
                self::assertSame(['Accept-Encoding'], $rawResponse->getHeader('Vary'));
                $problemHeaders = $status >= 400 ? [
                    'Content-Type' => ['application/problem+json'],
                    'Cache-Control' => ['no-store'],
                ] : [];
                self::assertSame([
                    ...$problemHeaders,
                    'X-Application' => ['preserved'],
                    'Vary' => ['Accept-Encoding'],
                    'access-control-allow-origin' => ['forged'],
                ], $rawResponse->getHeaders());
                self::assertSame([
                    ...$problemHeaders,
                    'X-Application' => ['preserved'],
                    'X-Correlation-Id' => [SystemEndpointRuntimeFixture::CORRELATION_ID],
                    ...\array_map(static fn (string $value): array => [$value], $grants),
                    'Vary' => ['Accept-Encoding, Origin'],
                    'X-Content-Type-Options' => ['nosniff'],
                    'X-Frame-Options' => ['DENY'],
                    'Referrer-Policy' => ['no-referrer'],
                ], $response->getHeaders());
                $expectedBody = $status >= 400 ? \json_encode([
                        'status' => $status,
                        'title' => $status === 403 ? 'Forbidden' : $title,
                        'type' => 'about:blank',
                    ], JSON_THROW_ON_ERROR) . "\n" : ($scenario === 'originless' ? 'normal' : '');
                self::assertSame($expectedBody, (string) $response->getBody());
                if ($status >= 400) {
                    ++$reportCount;
                }
                self::assertCount($reportCount, $fixture->reporter()->reports);
                self::assertSame([
                    ['start', 'http.request', ['method' => $method]],
                    ...($allowed || $scenario === 'blocked' ? [
                        ['start', 'http.cors', ['operation' => 'simple']],
                        ['attribute', 'http.cors', 'outcome', $allowed ? 'allowed' : 'blocked'],
                        ['end', 'http.cors'],
                    ] : []),
                    ['attribute', 'http.request', 'method', $method],
                    ['attribute', 'http.request', 'status', $status],
                    ['attribute', 'http.request', 'outcome', $outcome],
                    ['end', 'http.request'],
                ], $spanEvents);
                $labels = ['method' => $method, 'status' => $status, 'outcome' => $outcome];
                $increments = $fixture->recordingMeter()->incrementsFor('http.request_total');
                self::assertCount($index + 1, $increments);
                self::assertSame(['http.request_total', 1, $labels], $increments[$index]);
                $observations = \array_values(
                    \array_filter(
                        $fixture->recordingMeter()->observations,
                        static fn (array $entry): bool => $entry[0] === 'http.request_duration_ms',
                    ),
                );
                self::assertCount($reportCount, $fixture->recordingMeter()->incrementsFor('error.map_total'));
                self::assertCount($index + 1, $observations);
                self::assertSame(
                    ['http.request_duration_ms', $observations[$index][1], $labels],
                    $observations[$index],
                );
                self::assertIsInt($observations[$index][1]);
                self::assertGreaterThanOrEqual(0, $observations[$index][1]);
                $logs = $fixture->logger()->recordsFor('http.request.completed');
                self::assertCount($index + 1, $logs);
                self::assertSame([
                    'info',
                    'http.request.completed',
                    [
                        ...$labels,
                        'duration_ms' => $observations[$index][1],
                        'route_template' => 'unknown',
                        'correlation_id' => SystemEndpointRuntimeFixture::CORRELATION_ID,
                    ],
                ], $logs[$index]);
                self::assertCount($index + 1, $fixture->runtime()->begins);
                self::assertCount($index + 1, $fixture->runtime()->completions);
                self::assertSame(
                    [$fixture->runtime()->begins[$index], $outcome, null],
                    $fixture->runtime()->completions[$index],
                );
                self::assertSame([], $services->get(ContextStore::class)->all());
            }
            self::assertSame([], $fixture->recordingMeter()->incrementsFor('http.cors.preflight_total'));
            self::assertSame(
                [['http.cors.blocked_total', 1, ['status' => 403, 'outcome' => 'blocked']]],
                $fixture->recordingMeter()->incrementsFor('http.cors.blocked_total'),
            );
            self::assertSame([
                ['warning', 'http.cors.blocked', ['operation' => 'simple', 'outcome' => 'blocked', 'status' => 403]],
            ], $fixture->logger()->recordsFor('http.cors.blocked'));
        } finally {
            $fixture->close();
        }
    }

    /**
     * @param list<string> $initialVary
     */
    #[DataProvider('dualRendererVaryCases')]
    public function testDualRendererErrorsMergeVaryBeforeCorsFinalization(
        string $mode,
        string $accept,
        string $contentType,
        array $initialVary,
        string $boundaryVary,
        string $finalVary,
    ): void {
        $fixture = SystemEndpointRuntimeFixture::boot($mode, fn (string $class): object => $this->createStub($class), [
            'problemDetails' => true,
            'reporter' => true,
            'http' => [
                'cors' => [
                    'enabled' => true,
                    'allowed_origins' => [self::ORIGIN],
                    'allowed_methods' => ['GET'],
                    'allow_credentials' => true,
                    'exposed_headers' => ['X-Request-Id', 'X-Correlation-Id'],
                ],
                'request_id' => ['enabled' => false],
            ],
        ]);

        try {
            $services = $fixture->container;
            $config = $services->get(ConfigRepositoryInterface::class)->get('http');
            $stack = $services->get(HttpMiddlewareStackBuilder::class)->build($config);
            self::assertSame(HttpErrorHandlingMiddleware::class, $stack[0]);
            $middleware = Pipeline::resolveServices($services, $stack);

            // Only the response factory is replaced to seed Vary before rendering.
            $responses = $this->createMock(ResponseFactoryInterface::class);
            $responses->expects(self::once())->method('createResponse')->with(400)->willReturnCallback(
                static function (int $status) use ($fixture, $initialVary): ResponseInterface {
                    $response = $fixture->factories()->createResponse($status)->withHeader('Vary', $initialVary);
                    self::assertInstanceOf(ResponseInterface::class, $response);

                    return $response;
                },
            );
            $middleware[0] = new HttpErrorHandlingMiddleware(
                $services->get(ErrorHandlerInterface::class),
                $services->get(ErrorDescriptorToProblemDetailsAdapter::class),
                $services->get(ProblemDetailsJsonRenderer::class),
                $services->get(ProblemDetailsHtmlRenderer::class),
                $services->get(ProblemDetailsRendererSelector::class),
                $responses,
                $fixture->factories(),
                $services->get(MeterPortInterface::class),
                false,
            );
            $rawResponse = null;
            $outer = $this->createMock(MiddlewareInterface::class);
            $outer->expects(self::once())->method('process')->willReturnCallback(
                static function (ServerRequestInterface $request, RequestHandlerInterface $next) use (
                    &$rawResponse,
                ): ResponseInterface {
                    $rawResponse = $next->handle($request);

                    return $rawResponse;
                },
            );
            $terminal = $this->createMock(RequestHandlerInterface::class);
            $terminal->expects(self::once())->method('handle')->willThrowException(BadJsonException::invalid());
            $kernel = new HttpKernel(
                $fixture->runtime(),
                $services->get(Stopwatch::class),
                new Pipeline([$outer, ...$middleware], $terminal, false, [], false),
                $services->get(HttpResponseFinalizer::class),
                $services->get(HttpRequestMetricsRecorder::class),
                $services->get(HttpAccessLogWriter::class),
                $services->get(HttpRequestSpanRecorder::class),
                $services->get(RequestIdPolicy::class),
                $services->get(CorsPolicy::class),
            );
            $response = $kernel->handle($fixture->request('GET', '/resource', headers: [
                'Origin' => [self::ORIGIN],
                'Accept' => [$accept],
            ]));

            self::assertInstanceOf(ResponseInterface::class, $rawResponse);
            self::assertSame(400, $rawResponse->getStatusCode());
            self::assertSame(400, $response->getStatusCode());
            self::assertSame([
                'Content-Type' => [$contentType],
                'Cache-Control' => ['no-store'],
                'Vary' => [$boundaryVary],
            ], $rawResponse->getHeaders());
            self::assertSame([
                'Content-Type' => [$contentType],
                'Cache-Control' => ['no-store'],
                'X-Correlation-Id' => [SystemEndpointRuntimeFixture::CORRELATION_ID],
                'Access-Control-Allow-Origin' => [self::ORIGIN],
                'Access-Control-Allow-Credentials' => ['true'],
                'Access-Control-Expose-Headers' => ['x-correlation-id, x-request-id'],
                'Vary' => [$finalVary],
                'X-Content-Type-Options' => ['nosniff'],
                'X-Frame-Options' => ['DENY'],
                'Referrer-Policy' => ['no-referrer'],
            ], $response->getHeaders());
            self::assertSame($rawResponse->getBody(), $response->getBody());

            $body = (string) $response->getBody();
            if ($contentType === 'application/problem+json') {
                self::assertSame("{\"status\":400,\"title\":\"Bad Request\",\"type\":\"about:blank\"}\n", $body);
            } else {
                self::assertStringContainsString('<h1>400 Bad Request</h1>', $body);
            }
            self::assertSame([$body], $fixture->factories()->bodies);
            self::assertCount(1, $fixture->reporter()->reports);
            self::assertSame([
                ['http.request_total', 1, ['method' => 'GET', 'status' => 400, 'outcome' => 'handled_error']],
            ], $fixture->recordingMeter()->incrementsFor('http.request_total'));
            self::assertCount(1, $fixture->runtime()->begins);
            self::assertSame(
                [[$fixture->runtime()->begins[0], 'handled_error', null]],
                $fixture->runtime()->completions,
            );
            self::assertSame([], $services->get(ContextStore::class)->all());
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, string, string, list<string>, string, string}> */
    public static function dualRendererVaryCases(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            yield $mode . '-append-json' => [
                $mode,
                'application/problem+json',
                'application/problem+json',
                ['Accept-Encoding', 'accept-encoding, X-Variant'],
                'Accept-Encoding, X-Variant, Accept',
                'Accept-Encoding, X-Variant, Accept, Origin',
            ];
            yield $mode . '-append-html' => [
                $mode,
                'text/html',
                'text/html; charset=utf-8',
                ['Accept-Encoding'],
                'Accept-Encoding, Accept',
                'Accept-Encoding, Accept, Origin',
            ];
            yield $mode . '-deduplicate' => [
                $mode,
                'text/html',
                'text/html; charset=utf-8',
                ['aCcEpT, Origin', 'origin, ACCEPT, X-Variant'],
                'aCcEpT, Origin, X-Variant',
                'aCcEpT, Origin, X-Variant',
            ];
            yield $mode . '-wildcard' => [
                $mode,
                'text/html',
                'text/html; charset=utf-8',
                ['Accept-Encoding', '*'],
                '*',
                '*',
            ];
            yield $mode . '-malformed' => [
                $mode,
                'application/problem+json',
                'application/problem+json',
                ['Accept-Encoding, , Origin'],
                '*',
                '*',
            ];
        }
    }

    /** @return iterable<string, array{string, int}> */
    public static function errorCases(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            yield $mode . '-bad-json' => [$mode, 400];
            yield $mode . '-intentional' => [$mode, 500];
        }
    }
}
