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
use Coretsia\Contracts\Context\ContextAccessorInterface;
use Coretsia\Contracts\Context\ContextKeys;
use Coretsia\Contracts\Observability\CorrelationIdProviderInterface;
use Coretsia\Contracts\Observability\Errors\ErrorDescriptor;
use Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface;
use Coretsia\Contracts\Observability\Errors\ErrorHandlingContext;
use Coretsia\Contracts\Observability\Errors\ErrorReporterPortInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Contracts\Routing\RouterInterface;
use Coretsia\Contracts\Runtime\KernelRuntimeInterface;
use Coretsia\Contracts\Security\RedactionContext;
use Coretsia\Contracts\Security\RedactionMode;
use Coretsia\Contracts\Security\SensitiveDataRedactorInterface;
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Foundation\Observability\Errors\NoopErrorReporter;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Runtime\KernelRuntime;
use Coretsia\Platform\Errors\ErrorHandler;
use Coretsia\Platform\Errors\Mapper\DefaultExceptionMapper;
use Coretsia\Platform\Errors\Mapper\ExceptionMapperRegistry;
use Coretsia\Platform\Errors\Provider\ErrorsServiceFactory;
use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\HttpKernel;
use Coretsia\Platform\Http\Middleware\Pipeline;
use Coretsia\Platform\Http\Observability\HttpAccessLogWriter;
use Coretsia\Platform\Http\Observability\HttpRequestMetricsRecorder;
use Coretsia\Platform\Http\Observability\HttpRequestSpanRecorder;
use Coretsia\Platform\Http\RequestId\RequestIdPolicy;
use Coretsia\Platform\Http\Response\HttpResponseFinalizer;
use Coretsia\Platform\Http\Tests\Support\SystemEndpointRuntimeFixture;
use Coretsia\Platform\HttpApp\Exception\HttpMethodNotAllowedException;
use Coretsia\Platform\HttpApp\Exception\HttpNotFoundException;
use Coretsia\Platform\HttpApp\Middleware\RouterMiddleware;
use Coretsia\Platform\ProblemDetails\Adapter\ErrorDescriptorToProblemDetailsAdapter;
use Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsHtmlRenderer;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsJsonRenderer;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;

final class ProblemDetailsHtmlRuntimeIntegrationTest extends TestCase
{
    private const string ORIGIN = 'https://client.example.test';
    private const string REQUEST_ID = 'problem-details-runtime-test';
    private const string EMERGENCY_BODY = "{\"status\":500,\"title\":\"Internal Server Error\",\"type\":\"about:blank\"}\n";

    #[DataProvider('rendererModes')]
    public function testSelectedRuntimeResolvesEveryRendererCombinationAndFinalizesOrdinaryErrors(
        string $mode,
        ?array $enabled,
        string $htmlPreference,
        string $jsonPreference,
    ): void {
        $fixture = $this->boot(
            $mode,
            false,
            $enabled === null ? [] : [
                'renderers' => ['enabled' => $enabled],
                'metrics' => ['enabled' => true],
            ],
        );
        try {
            $services = $fixture->container;
            $config = $services->get(ConfigRepositoryInterface::class);
            $effective = $enabled ?? ['json' => true, 'html' => true];
            if ($enabled !== null) {
                \ksort($effective, \SORT_STRING);
            }

            self::assertSame($effective, $config->get('problem_details.renderers.enabled'));
            self::assertSame($enabled !== null, $config->get('problem_details.metrics.enabled'));
            self::assertInstanceOf(ErrorHandler::class, $services->get(ErrorHandlerInterface::class));
            $selector = $services->get(ProblemDetailsRendererSelector::class);
            self::assertSame($effective['json'] && $effective['html'], $selector->canVaryByAccept());
            $pipeline = $services->get(Pipeline::class);
            self::assertSame(
                $services->get(HttpErrorHandlingMiddleware::class),
                new \ReflectionProperty(Pipeline::class, 'middleware')->getValue($pipeline)[0],
            );

            $kernel = $fixture->kernel();
            $expectedMetrics = [];
            $expectedBodies = [];
            foreach (
                [
                    ['text/html', $htmlPreference],
                    ['application/problem+json', $jsonPreference],
                ] as $index => [$accept, $format]
            ) {
                $response = $kernel->handle($fixture->request('GET', '/missing', headers: self::headers($accept)));
                self::assertResponse($response, 404, $format, $selector->canVaryByAccept(), true);
                $expectedBodies[] = self::body(404, $format);
                if ($enabled !== null && $format !== 'status-only') {
                    $expectedMetrics[] = ['http.error_render_total', 1, ['status' => 404, 'outcome' => $format]];
                }

                self::assertSame($expectedBodies, $fixture->factories()->bodies);
                self::assertSame(\array_fill(0, $index + 1, 404), $fixture->factories()->statuses);
                self::assertSame(
                    $expectedMetrics,
                    $fixture->recordingMeter()->incrementsFor('http.error_render_total'),
                );
                self::assertCount($index + 1, $fixture->reporter()->reports);
                self::assertSame('CORETSIA_HTTP_404', $fixture->reporter()->reports[$index][0]->code());
                self::assertSame(404, $fixture->reporter()->reports[$index][0]->httpStatus());
                self::assertSame([], $fixture->reporter()->reports[$index][0]->extensions());
                self::assertSame(
                    \array_fill(0, $index + 1, ['error.map_total', 1, ['operation' => 'map', 'outcome' => 'ok']]),
                    $fixture->recordingMeter()->incrementsFor('error.map_total'),
                );
                self::assertSame([], $services->get(ContextStore::class)->all());
                self::assertSame([], $fixture->recordingMeter()->incrementsFor('http.negotiation.selected_total'));
            }

            self::assertCount(2, $fixture->runtime()->begins);
            self::assertSame([
                [$fixture->runtime()->begins[0], 'handled_error', null],
                [$fixture->runtime()->begins[1], 'handled_error', null],
            ], $fixture->runtime()->completions);
            self::assertSame([], $fixture->recordingAction()->requests);
            self::assertSame(
                [['GET', '/missing', 'example.test'], ['GET', '/missing', 'example.test']],
                $fixture->recordingRouter()->matches,
            );
            self::assertCompletionObservations($fixture, [['GET', 404], ['GET', 404]]);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, ?array<string, bool>, string, string}> */
    public static function rendererModes(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            yield $mode . '-defaults' => [$mode, null, 'html', 'json'];
            yield $mode . '-both' => [$mode, ['json' => true, 'html' => true], 'html', 'json'];
            yield $mode . '-json-only' => [$mode, ['json' => true, 'html' => false], 'json', 'json'];
            yield $mode . '-html-only' => [$mode, ['json' => false, 'html' => true], 'html', 'html'];
            yield $mode . '-status-only' => [$mode, ['json' => false, 'html' => false], 'status-only', 'status-only'];
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testPublishedNegotiationPreferenceAndRealUnitOfWorkResetAcrossSequentialRequests(string $mode): void
    {
        $fixture = $this->boot($mode, true, ['metrics' => ['enabled' => true]]);
        try {
            $services = $fixture->container;
            $context = $services->get(ContextStore::class);
            self::assertSame($context, $services->get(ContextAccessorInterface::class));
            $pipeline = $services->get(Pipeline::class);
            // The fixture observes the low-level UoW boundary by default. Use the
            // actual selected Kernel runtime for this reset-specific contract.
            $runtime = $services->get(KernelRuntime::class);
            $kernel = self::kernel($fixture, $runtime, $pipeline);
            $selector = $services->get(ProblemDetailsRendererSelector::class);

            $cases = [
                ['text/html', '', self::ORIGIN, 404, 'html'],
                ['application/json', '', self::ORIGIN, 404, 'json'],
                ['application/json', '_format=html', self::ORIGIN, 404, 'html'],
                ['text/html', '_format=json', self::ORIGIN, 404, 'json'],
                ['text/html', '', 'https://blocked.example.test', 403, 'html'],
                ['application/problem+json', '', 'https://blocked.example.test', 403, 'json'],
            ];
            $expectedMetrics = [];
            $decisions = [];
            $completions = [];
            foreach ($cases as $index => [$accept, $query, $origin, $status, $format]) {
                $admitted = $origin === self::ORIGIN;
                $uri = $this->createMock(UriInterface::class);
                $uri->method('getPath')->willReturn('/missing');
                $uri->method('getHost')->willReturn('example.test');
                $uri->method('getAuthority')->willReturn('example.test');
                $uri->method('getScheme')->willReturn('http');
                // Enabled negotiation consumes the encoded query once. CORS
                // rejection occurs before negotiation and must not read it.
                $uri->expects($admitted ? self::once() : self::never())->method('getQuery')->willReturn($query);
                self::assertFalse($context->has(ContextKeys::HTTP_RESPONSE_FORMAT));
                $response = $kernel->handle(
                    $fixture->request(
                        'GET',
                        '/missing',
                        headers: self::headers($accept, $origin),
                        requestUri: $uri,
                    ),
                );
                self::assertResponse($response, $status, $format, true, $admitted, false);
                self::assertSame([], $context->all());
                self::assertSame($selector, $services->get(ProblemDetailsRendererSelector::class));
                self::assertTrue($selector->canVaryByAccept());
                $expectedMetrics[] = ['http.error_render_total', 1, ['status' => $status, 'outcome' => $format]];
                if ($admitted) {
                    $decisions[] = ['http.negotiation.selected_total', 1, ['outcome' => $format]];
                }
                $completions[] = ['GET', $status];
                self::assertSame(
                    $expectedMetrics,
                    $fixture->recordingMeter()->incrementsFor('http.error_render_total'),
                );
                self::assertSame(
                    $decisions,
                    $fixture->recordingMeter()->incrementsFor('http.negotiation.selected_total'),
                );
                self::assertSame(
                    [],
                    $fixture->recordingMeter()->incrementsFor('http.negotiation.not_acceptable_total'),
                );
                self::assertCount($index + 1, $fixture->reporter()->reports);
                self::assertSame($status, $fixture->reporter()->reports[$index][0]->httpStatus());
                self::assertSame(
                    $response->getHeaderLine('X-Correlation-Id'),
                    $fixture->logger()->recordsFor('http.request.completed')[$index][2]['correlation_id'],
                );
            }

            self::assertSame(
                \array_fill(0, \count($cases), ['error.map_total', 1, ['operation' => 'map', 'outcome' => 'ok']]),
                $fixture->recordingMeter()->incrementsFor('error.map_total'),
            );
            self::assertCount(4, $fixture->recordingRouter()->matches);
            self::assertSame([], $fixture->recordingAction()->requests);
            self::assertSame([], $fixture->runtime()->begins);
            self::assertSame([], $fixture->runtime()->completions);
            self::assertCompletionObservations($fixture, $completions, false);
        } finally {
            $fixture->close();
        }
    }

    #[DataProvider('observedRoutingMissCases')]
    public function testCanonicalRoutingMissNormalizationAndRedactionAreNeverRepeated(
        string $mode,
        bool $jsonEnabled,
        bool $htmlEnabled,
        bool $invalidAllow,
        string $format,
        int $adaptedStatus,
    ): void {
        $fixture = $this->boot($mode, false, [
            'renderers' => ['enabled' => ['json' => $jsonEnabled, 'html' => $htmlEnabled]],
            'metrics' => ['enabled' => true],
        ]);
        try {
            $services = $fixture->container;
            $canonical = $services->get(ErrorHandlerInterface::class);
            self::assertInstanceOf(ErrorHandler::class, $canonical);
            $raw = [];
            $redactionContexts = [];
            $normalized = [];
            $primary = [];
            $realRedactor = $services->get(SensitiveDataRedactorInterface::class);
            $redactor = $this->createMock(SensitiveDataRedactorInterface::class);
            $redactor->expects(self::once())->method('redactJsonLike')->willReturnCallback(
                static function (mixed $value, RedactionContext $context) use (
                    $realRedactor,
                    &$raw,
                    &$redactionContexts,
                    $invalidAllow,
                ): mixed {
                    $raw[] = $value;
                    $redactionContexts[] = [$context->scope(), $context->mode()];
                    $redacted = $realRedactor->redactJsonLike($value, $context);
                    if ($invalidAllow) {
                        // Fault injection after real mandatory redaction, before public adaptation.
                        $redacted['extensions']['allowed_methods'] = ['GET', 'GET'];
                    }

                    return $redacted;
                },
            );
            $handler = ErrorsServiceFactory::errorHandler(
                $services->get(ExceptionMapperRegistry::class),
                $services->get(DefaultExceptionMapper::class),
                $redactor,
                $services->get(ErrorReporterPortInterface::class),
                $services->get(CorrelationIdProviderInterface::class),
                $services->get(TracerPortInterface::class),
                $services->get(MeterPortInterface::class),
                $services->get(Stopwatch::class),
                $services->get(ConfigRepositoryInterface::class),
            );
            $probe = $this->createMock(ErrorHandlerInterface::class);
            $probe->expects(self::once())->method('handle')->willReturnCallback(
                static function (\Throwable $failure, ?ErrorHandlingContext $context = null) use (
                    $handler,
                    &$primary,
                    &$normalized,
                ): ErrorDescriptor {
                    $primary[] = $failure;
                    $descriptor = $handler->handle($failure, $context);
                    $normalized[] = $descriptor;

                    return $descriptor;
                },
            );

            $resolved = $services->get(Pipeline::class);
            $middleware = new \ReflectionProperty(Pipeline::class, 'middleware')->getValue($resolved);
            self::assertSame($services->get(HttpErrorHandlingMiddleware::class), $middleware[0]);
            $middleware[0] = new HttpErrorHandlingMiddleware(
                $probe,
                $services->get(ErrorDescriptorToProblemDetailsAdapter::class),
                $services->get(ProblemDetailsJsonRenderer::class),
                $services->get(ProblemDetailsHtmlRenderer::class),
                $services->get(ProblemDetailsRendererSelector::class),
                $fixture->factories(),
                $fixture->factories(),
                $services->get(MeterPortInterface::class),
                true,
            );

            if ($adaptedStatus === 405) {
                // Supply canonical route metadata through the existing routing
                // port, while retaining the production router middleware.
                $router = $this->createMock(RouterInterface::class);
                $router->expects(self::once())->method('match')->with('GET', '/post-only', 'example.test')->willReturn(
                    null,
                );
                $router->expects(self::once())->method('allowedMethods')->with(
                    '/post-only',
                    'example.test',
                )->willReturn(['POST']);
                $routerIndex = \array_search(
                    RouterMiddleware::class,
                    \array_map(
                        static fn (object $entry): string => $entry::class,
                        $middleware,
                    ),
                    true,
                );
                self::assertIsInt($routerIndex);
                $middleware[$routerIndex] = new RouterMiddleware($router);
            }
            $pipeline = new Pipeline(
                $middleware,
                new \ReflectionProperty(Pipeline::class, 'terminal')->getValue($resolved),
                new \ReflectionProperty(Pipeline::class, 'guardedContinuation')->getValue($resolved),
                new \ReflectionProperty(Pipeline::class, 'protectedRequestAttributes')->getValue($resolved),
                new \ReflectionProperty(Pipeline::class, 'protectRoutingInputs')->getValue($resolved),
            );
            $kernel = self::kernel($fixture, $fixture->runtime(), $pipeline);
            $path = $adaptedStatus === 405 ? '/post-only' : '/missing';
            $response = $kernel->handle($fixture->request('GET', $path, headers: self::headers('text/html')));
            $status = $invalidAllow ? 500 : $adaptedStatus;
            self::assertResponse($response, $status, $format, $jsonEnabled && $htmlEnabled && !$invalidAllow, true);
            self::assertSame($status === 405 ? 'POST' : '', $response->getHeaderLine('Allow'));
            self::assertCount(1, $primary);
            self::assertInstanceOf(
                $adaptedStatus === 405 ? HttpMethodNotAllowedException::class : HttpNotFoundException::class,
                $primary[0],
            );
            self::assertCount(1, $raw);
            self::assertSame($adaptedStatus === 405 ? ['allowed_methods' => ['POST']] : [], $raw[0]['extensions']);
            self::assertSame([['errors.descriptor', RedactionMode::Placeholder]], $redactionContexts);
            self::assertCount(1, $normalized);
            self::assertSame(
                $adaptedStatus === 405 ? 'CORETSIA_HTTP_405' : 'CORETSIA_HTTP_404',
                $normalized[0]->code(),
            );
            self::assertSame($adaptedStatus, $normalized[0]->httpStatus());
            self::assertSame(
                $adaptedStatus === 405 ? ['allowed_methods' => $invalidAllow ? ['GET', 'GET'] : ['POST']] : [],
                $normalized[0]->extensions(),
            );
            self::assertCount(1, $fixture->reporter()->reports);
            self::assertSame($normalized[0], $fixture->reporter()->reports[0][0]);
            self::assertSame(
                [['error.map_total', 1, ['operation' => 'map', 'outcome' => 'ok']]],
                $fixture->recordingMeter()->incrementsFor('error.map_total'),
            );
            self::assertSame(
                \in_array($format, ['json', 'html'], true)
                    ? [['http.error_render_total', 1, ['status' => $status, 'outcome' => $format]]]
                    : [],
                $fixture->recordingMeter()->incrementsFor('http.error_render_total'),
            );
            self::assertSame([$status], $fixture->factories()->statuses);
            self::assertSame([self::body($status, $format)], $fixture->factories()->bodies);
            self::assertSame([], $fixture->recordingAction()->requests);
            self::assertSame([], $services->get(ContextStore::class)->all());
            self::assertCompletionObservations($fixture, [['GET', $status]]);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, bool, bool, string, int}> */
    public static function observedRoutingMissCases(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach (
                [
                    'both-enabled' => [true, true, 'html'],
                    'json-only' => [true, false, 'json'],
                    'html-only' => [false, true, 'html'],
                    'both-disabled' => [false, false, 'status-only'],
                ] as $name => [$json, $html, $format]
            ) {
                yield $mode . '-' . $name . '-404' => [$mode, $json, $html, false, $format, 404];
                yield $mode . '-' . $name . '-405' => [$mode, $json, $html, false, $format, 405];
                yield $mode . '-' . $name . '-emergency' => [$mode, $json, $html, true, 'emergency', 405];
            }
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testDisabledReportingDoesNotDisableNormalizationOrOrdinaryRendering(string $mode): void
    {
        $fixture = $this->boot($mode, false, ['metrics' => ['enabled' => true]], false);
        try {
            $services = $fixture->container;
            self::assertFalse($services->get(ConfigRepositoryInterface::class)->get('errors.reporting.enabled'));
            self::assertInstanceOf(NoopErrorReporter::class, $services->get(ErrorReporterPortInterface::class));
            self::assertInstanceOf(ErrorHandler::class, $services->get(ErrorHandlerInterface::class));
            $response = $fixture->kernel()->handle(
                $fixture->request(
                    'GET',
                    '/missing',
                    headers: self::headers('text/html'),
                ),
            );
            self::assertResponse($response, 404, 'html', true, true);
            self::assertSame([], $fixture->recordingMeter()->incrementsFor('error.map_total'));
            self::assertSame([
                ['http.error_render_total', 1, ['status' => 404, 'outcome' => 'html']],
            ], $fixture->recordingMeter()->incrementsFor('http.error_render_total'));
            self::assertCompletionObservations($fixture, [['GET', 404]]);
            self::assertSame([], $services->get(ContextStore::class)->all());
        } finally {
            $fixture->close();
        }
    }

    /** @param array<string, mixed> $problemDetails */
    private function boot(
        string $mode,
        bool $negotiation,
        array $problemDetails,
        bool $reporter = true,
    ): SystemEndpointRuntimeFixture {
        return SystemEndpointRuntimeFixture::boot(
            $mode,
            fn (string $class): object => $this->createStub($class),
            [
                'httpApp' => true,
                'problemDetails' => true,
                'problem_details' => $problemDetails,
                'reporter' => $reporter,
                'recordMeter' => true,
                'recordTracer' => true,
                'http' => [
                    'negotiation' => ['enabled' => $negotiation],
                    'cors' => [
                        'enabled' => true,
                        'allowed_origins' => [self::ORIGIN],
                        'allowed_methods' => ['GET'],
                        'allow_credentials' => true,
                    ],
                    'request_id' => ['enabled' => true, 'accept_from_upstream' => true],
                    'tracing' => ['enabled' => true],
                    'metrics' => ['enabled' => true],
                    'access_log' => ['enabled' => true],
                ],
            ],
        );
    }

    private static function kernel(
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

    /** @return array<string, list<string>> */
    private static function headers(string $accept, string $origin = self::ORIGIN): array
    {
        return [
            'Accept' => [$accept],
            'Origin' => [$origin],
            'X-Request-Id' => [self::REQUEST_ID],
        ];
    }

    private static function assertResponse(
        ResponseInterface $response,
        int $status,
        string $format,
        bool $varyAccept,
        bool $corsAdmitted,
        bool $fixedCorrelation = true,
    ): void {
        self::assertSame($status, $response->getStatusCode());
        self::assertSame(self::body($status, $format), (string) $response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        if ($status !== 405) {
            self::assertFalse($response->hasHeader('Allow'));
        }
        if ($format === 'status-only') {
            self::assertFalse($response->hasHeader('Content-Type'));
            self::assertFalse($response->hasHeader('Content-Encoding'));
            self::assertSame('0', $response->getHeaderLine('Content-Length'));
        } else {
            self::assertSame(
                $format === 'html' ? 'text/html; charset=utf-8' : 'application/problem+json',
                $response->getHeaderLine('Content-Type'),
            );
        }
        self::assertSame($varyAccept ? 'Accept, Origin' : 'Origin', $response->getHeaderLine('Vary'));
        if ($corsAdmitted) {
            self::assertSame(self::ORIGIN, $response->getHeaderLine('Access-Control-Allow-Origin'));
            self::assertSame('true', $response->getHeaderLine('Access-Control-Allow-Credentials'));
            self::assertSame(
                'x-correlation-id, x-request-id',
                $response->getHeaderLine('Access-Control-Expose-Headers'),
            );
        } else {
            self::assertFalse($response->hasHeader('Access-Control-Allow-Origin'));
            self::assertFalse($response->hasHeader('Access-Control-Allow-Credentials'));
            self::assertFalse($response->hasHeader('Access-Control-Expose-Headers'));
        }
        self::assertSame(self::REQUEST_ID, $response->getHeaderLine('X-Request-Id'));
        if ($fixedCorrelation) {
            self::assertSame(
                SystemEndpointRuntimeFixture::CORRELATION_ID,
                $response->getHeaderLine('X-Correlation-Id'),
            );
        } else {
            self::assertMatchesRegularExpression(
                '/\A[0-7][0-9A-HJKMNP-TV-Z]{25}\z/D',
                $response->getHeaderLine('X-Correlation-Id'),
            );
        }
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertSame('DENY', $response->getHeaderLine('X-Frame-Options'));
        self::assertSame('no-referrer', $response->getHeaderLine('Referrer-Policy'));
    }

    /** @param list<array{string, int}> $expected */
    private static function assertCompletionObservations(
        SystemEndpointRuntimeFixture $fixture,
        array $expected,
        bool $fixedCorrelation = true,
    ): void {
        $metrics = $fixture->recordingMeter()->incrementsFor('http.request_total');
        $durations = \array_values(
            \array_filter(
                $fixture->recordingMeter()->observations,
                static fn (array $entry): bool => $entry[0] === 'http.request_duration_ms',
            ),
        );
        $logs = $fixture->logger()->recordsFor('http.request.completed');
        $spans = $fixture->recordingTracer()->spansFor('http.request');
        foreach ([$metrics, $durations, $logs, $spans] as $observations) {
            self::assertCount(\count($expected), $observations);
        }

        foreach ($expected as $index => [$method, $status]) {
            $labels = ['method' => $method, 'status' => $status, 'outcome' => 'handled_error'];
            self::assertSame(['http.request_total', 1, $labels], $metrics[$index]);
            self::assertIsInt($durations[$index][1]);
            self::assertGreaterThanOrEqual(0, $durations[$index][1]);
            self::assertSame($labels, $durations[$index][2]);
            $correlation = $logs[$index][2]['correlation_id'];
            if ($fixedCorrelation) {
                self::assertSame(SystemEndpointRuntimeFixture::CORRELATION_ID, $correlation);
            } else {
                self::assertMatchesRegularExpression('/\A[0-7][0-9A-HJKMNP-TV-Z]{25}\z/D', $correlation);
            }
            self::assertSame([
                'info',
                'http.request.completed',
                [
                    ...$labels,
                    'duration_ms' => $durations[$index][1],
                    'route_template' => 'unknown',
                    'correlation_id' => $correlation,
                ],
            ], $logs[$index]);
            self::assertSame($labels, $spans[$index]->attributes);
            self::assertSame(1, $spans[$index]->endCalls);
        }
    }

    private static function body(int $status, string $format): string
    {
        if ($format === 'emergency') {
            return self::EMERGENCY_BODY;
        }
        if ($format === 'status-only') {
            return '';
        }
        $title = match ($status) {
            403 => 'Forbidden',
            404 => 'Not Found',
            405 => 'Method Not Allowed',
        };

        return $format === 'json'
            ? "{\"status\":{$status},\"title\":\"{$title}\",\"type\":\"about:blank\"}\n"
            : <<<HTML
                <!doctype html>
                <html lang="en">
                <head>
                    <meta charset="utf-8">
                    <title>Error {$status} - {$title}</title>
                </head>
                <body>
                    <main>
                        <h1>{$status} {$title}</h1>
                    </main>
                </body>
                </html>
                HTML . "\n";
    }
}
