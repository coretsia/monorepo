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

use Coretsia\Contracts\Context\ContextKeys;
use Coretsia\Contracts\Context\ContextWriterInterface;
use Coretsia\Contracts\Observability\CorrelationIdProviderInterface;
use Coretsia\Contracts\Observability\Errors\ErrorDescriptor;
use Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface;
use Coretsia\Contracts\Observability\Errors\ErrorSeverity;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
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
use Coretsia\Platform\Http\Exception\BadFormException;
use Coretsia\Platform\Http\Exception\BadJsonException;
use Coretsia\Platform\Http\Exception\NotAcceptableException;
use Coretsia\Platform\Http\HttpKernel;
use Coretsia\Platform\Http\Middleware\ContentNegotiationMiddleware;
use Coretsia\Platform\Http\Middleware\FormBodyParserMiddleware;
use Coretsia\Platform\Http\Middleware\JsonBodyParserMiddleware;
use Coretsia\Platform\Http\Middleware\Pipeline;
use Coretsia\Platform\Http\Middleware\RequestBodySizeLimitMiddleware;
use Coretsia\Platform\Http\Negotiation\ContentNegotiationPolicy;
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

final class StrictAcceptTriggersCanonicalErrorFlowTest extends TestCase
{
    private const string PATH = SystemEndpointRecordingRouter::PATH;
    private const string ORIGIN = 'https://client.example.test';
    private const string PARAM = 'private_negotiation_format';
    private const string PRIVATE_ACCEPT = 'private-rejected-accept-token';
    private const string PRIVATE_QUERY = 'private-rejected-query-token';
    private const string PRIVATE_BODY = 'private-invalid-request-body';
    private const string PRIVATE_FAILURE = 'private-negotiation-infrastructure-failure';
    private const string CODE = 'CORETSIA_HTTP_NOT_ACCEPTABLE';
    private const string REASON = 'http-not-acceptable';
    private const string MESSAGE = 'CORETSIA_HTTP_NOT_ACCEPTABLE: http-not-acceptable';
    private const string SPAN = 'http.negotiation';
    private const string SELECTED = 'http.negotiation.selected_total';
    private const string REJECTED = 'http.negotiation.not_acceptable_total';
    private const string WARNING = 'http.negotiation.not_acceptable';

    /** @var array<string, array{bool, bool, bool}> */
    private const array RENDERER_CASES = [
        'selected' => [true, true, true],
        'json-only' => [true, true, false],
        'html-only' => [true, false, true],
        'status-only' => [true, false, false],
        'fatal' => [false, true, true],
    ];

    #[DataProvider('rejectionCases')]
    public function testStrictRejectionUsesOnlyTheCanonicalSelectedOrFatalErrorFlow(
        string $mode,
        bool $selected,
        array $accept,
        string $parser,
        bool $jsonEnabled,
        bool $htmlEnabled,
    ): void {
        $fixture = $this->boot($mode, $selected, [
            'problem_details' => [
                'renderers' => [
                    'enabled' => [
                        'json' => $jsonEnabled,
                        'html' => $htmlEnabled,
                    ],
                ],
            ],
        ]);
        try {
            $this->assertCanonicalComposition($fixture, $selected);
            $request = $this->rejectedRequest($fixture, $accept, $parser);
            $observed = null;
            $pipeline = $this->observedPipeline($fixture, $observed);
            $kernel = $this->kernel($fixture, $fixture->runtime(), $pipeline);
            $response = null;
            $failure = null;

            if ($selected) {
                $response = $kernel->handle($request);
                self::assertProblem($response, 406, 'Not Acceptable', $jsonEnabled, $htmlEnabled);
                self::assertSame([406], $fixture->factories()->statuses);
                self::assertSame([(string) $response->getBody()], $fixture->factories()->bodies);
                $descriptor = self::assertReported($fixture);
            } else {
                try {
                    $kernel->handle($request);
                    self::fail('Strict rejection must escape without the selected Problem Details boundary.');
                } catch (NotAcceptableException $actual) {
                    $failure = $actual;
                    self::assertSame($observed, $actual);
                }
                self::assertNotNull($failure);
                $descriptor = $fixture->container->get(HttpExceptionMapper::class)->map($failure);
                self::assertInstanceOf(ErrorDescriptor::class, $descriptor);
                self::assertNoNormalization($fixture);
                self::assertSame([], $fixture->factories()->statuses);
                self::assertSame([], $fixture->factories()->bodies);
            }

            self::assertInstanceOf(NotAcceptableException::class, $observed);
            self::assertCanonicalException($observed);
            self::assertDescriptor($descriptor);
            $mapped = $fixture->container->get(HttpExceptionMapper::class)->map($observed);
            self::assertInstanceOf(ErrorDescriptor::class, $mapped);
            self::assertSame($descriptor->toArray(), $mapped->toArray());
            $registered = $fixture->container->get(ExceptionMapperRegistry::class)->map($observed);
            self::assertInstanceOf(ErrorDescriptor::class, $registered);
            self::assertSame($descriptor->toArray(), $registered->toArray());
            self::assertSame('POST', $request->getMethod());
            self::assertSame(['existing' => 'parsed'], $request->getParsedBody());
            self::assertNoDispatch($fixture, $selected);
            self::assertDecision($fixture, 'not_acceptable');
            self::assertCompletion(
                $fixture,
                $selected ? 406 : 'unknown',
                $selected ? 'handled_error' : 'fatal_error',
                $failure,
            );
            self::assertNoPrivateData($fixture, $descriptor, $response, $observed, $accept);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, list<string>, string, bool, bool}> */
    public static function rejectionCases(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach (self::RENDERER_CASES as $configuration => [$selected, $jsonEnabled, $htmlEnabled]) {
                foreach (
                    [
                        'unsupported' => ['application/' . self::PRIVATE_ACCEPT],
                        'malformed' => ['application/json, text/html;q=' . self::PRIVATE_ACCEPT],
                        'quoted-cross-field' => ['image/png;note="' . self::PRIVATE_ACCEPT, '", application/json'],
                        'excluded' => ['application/json;q=0, text/html;q=0, */*;q=1'],
                        'empty' => [''],
                    ] as $name => $accept
                ) {
                    foreach (['json', 'form'] as $parser) {
                        yield $mode . '-' . $configuration . '-' . $name . '-' . $parser => [
                            $mode,
                            $selected,
                            $accept,
                            $parser,
                            $jsonEnabled,
                            $htmlEnabled,
                        ];
                    }
                }
            }
        }
    }

    #[DataProvider('parserCases')]
    public function testSameMalformedBodyFailsInTheParserWhenNegotiationSucceeds(
        string $mode,
        string $parser,
        string $expectedCode,
    ): void {
        $fixture = $this->boot($mode, true);
        try {
            // Use the unmodified canonical pipeline for both requests. Only
            // Accept changes; the same malformed body is admitted by the size
            // limit but may reach its parser only after successful negotiation.
            $kernel = $fixture->kernel();
            $rejected = $kernel->handle(
                $this->rejectedRequest(
                    $fixture,
                    ['application/' . self::PRIVATE_ACCEPT],
                    $parser,
                ),
            );
            self::assertProblem($rejected, 406, 'Not Acceptable');
            self::assertCount(1, $fixture->reporter()->reports);
            self::assertDescriptor($fixture->reporter()->reports[0][0]);
            self::assertSame([], $fixture->container->get(ContextStore::class)->all());
            self::assertDecision($fixture, 'not_acceptable');
            self::assertCompletion($fixture, 406, 'handled_error', null);

            $response = $kernel->handle($this->rejectedRequest($fixture, ['application/json'], $parser));
            self::assertProblem($response, 400, 'Bad Request');
            self::assertCount(2, $fixture->reporter()->reports);
            self::assertSame($expectedCode, $fixture->reporter()->reports[1][0]->code());
            self::assertSame(
                [[self::SELECTED, 1, ['outcome' => 'json']]],
                $fixture->recordingMeter()->incrementsFor(self::SELECTED),
            );
            self::assertSame(
                [[self::REJECTED, 1, ['status' => 406, 'outcome' => 'not_acceptable']]],
                $fixture->recordingMeter()->incrementsFor(self::REJECTED),
            );
            self::assertSame(
                [['warning', self::WARNING, ['status' => 406, 'outcome' => 'not_acceptable']]],
                $fixture->logger()->recordsFor(self::WARNING),
            );
            self::assertNoDispatch($fixture, true);
            $runtime = $fixture->runtime();
            self::assertCount(2, $runtime->begins);
            self::assertSame([
                [$runtime->begins[0], 'handled_error', null],
                [$runtime->begins[1], 'handled_error', null],
            ], $runtime->completions);
            self::assertSame([], $fixture->container->get(ContextStore::class)->all());
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function parserCases(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            yield $mode . '-json' => [$mode, 'json', BadJsonException::ERROR_CODE];
            yield $mode . '-form' => [$mode, 'form', BadFormException::ERROR_CODE];
        }
    }

    #[DataProvider('observationFailures')]
    public function testIndependentObservabilityFailuresCannotSuppressStrictRejection(
        string $mode,
        bool $selected,
        string $operation,
    ): void {
        $fixture = $this->boot($mode, $selected, [$operation => true]);
        try {
            $request = $this->rejectedRequest($fixture, ['application/' . self::PRIVATE_ACCEPT], 'json');
            $observed = null;
            $kernel = $this->kernel($fixture, $fixture->runtime(), $this->observedPipeline($fixture, $observed));
            $response = null;
            $failure = null;
            if ($selected) {
                $response = $kernel->handle($request);
                self::assertProblem($response, 406, 'Not Acceptable');
                $descriptor = self::assertReported($fixture);
                self::assertSame([406], $fixture->factories()->statuses);
            } else {
                try {
                    $kernel->handle($request);
                    self::fail('Observability failures must not replace strict rejection.');
                } catch (NotAcceptableException $actual) {
                    self::assertSame($observed, $actual);
                    $failure = $actual;
                }
                self::assertNotNull($failure);
                $descriptor = $fixture->container->get(HttpExceptionMapper::class)->map($failure);
                self::assertInstanceOf(ErrorDescriptor::class, $descriptor);
                self::assertDescriptor($descriptor);
                self::assertNoNormalization($fixture);
                self::assertSame([], $fixture->factories()->statuses);
            }
            self::assertInstanceOf(NotAcceptableException::class, $observed);
            self::assertCanonicalException($observed);
            self::assertNoDispatch($fixture, $selected);
            self::assertDecision($fixture, 'not_acceptable', $operation);
            self::assertCompletion(
                $fixture,
                $selected ? 406 : 'unknown',
                $selected ? 'handled_error' : 'fatal_error',
                $failure,
                $operation,
            );
            self::assertNoPrivateData($fixture, $descriptor, $response, $observed);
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

    /** @return iterable<string, array{string, bool, bool, bool}> */
    public static function boundaryReadCases(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach (self::RENDERER_CASES as $name => [$selected, $jsonEnabled, $htmlEnabled]) {
                yield $mode . '-' . $name => [$mode, $selected, $jsonEnabled, $htmlEnabled];
            }
        }
    }

    #[DataProvider('boundaryReadCases')]
    public function testStrictRejectionNeverCallsWriterOrDownstreamAndNeverMutatesRequest(
        string $mode,
        bool $selected,
        bool $jsonEnabled,
        bool $htmlEnabled,
    ): void {
        $fixture = $this->boot($mode, $selected, [
            'problem_details' => [
                'renderers' => [
                    'enabled' => [
                        'json' => $jsonEnabled,
                        'html' => $htmlEnabled,
                    ],
                ],
            ],
        ]);
        try {
            $writer = $this->createMock(ContextWriterInterface::class);
            $writer->expects(self::never())->method('set');
            $writer->expects(self::never())->method('remove');
            $middleware = $this->middlewareWithWriter($fixture, $writer);
            $uri = $this->createMock(UriInterface::class);
            $uri->expects(self::once())->method('getQuery')->willReturn(self::PARAM . '=' . self::PRIVATE_QUERY);
            $request = $this->createMock(ServerRequestInterface::class);
            $request->expects(self::once())->method('getUri')->willReturn($uri);
            $request->expects(self::once())->method('hasHeader')->with('Accept')->willReturn(true);
            $request->expects(self::once())->method('getHeader')->with('Accept')->willReturn(
                ['application/' . self::PRIVATE_ACCEPT],
            );
            foreach (new \ReflectionClass(ServerRequestInterface::class)->getMethods() as $method) {
                if (!\in_array($method->getName(), ['getUri', 'hasHeader', 'getHeader'], true)) {
                    $request->expects(self::never())->method($method->getName());
                }
            }
            $handler = $this->createMock(RequestHandlerInterface::class);
            $handler->expects(self::never())->method('handle');
            if ($selected) {
                $boundary = $fixture->container->get(HttpErrorHandlingMiddleware::class);
                self::assertInstanceOf(HttpErrorHandlingMiddleware::class, $boundary);

                $next = $this->createMock(RequestHandlerInterface::class);
                $next->expects(self::once())->method('handle')->with(self::identicalTo($request))
                    ->willReturnCallback(
                        static fn (ServerRequestInterface $request): ResponseInterface => $middleware->process(
                            $request,
                            $handler,
                        ),
                    );

                $response = $boundary->process($request, $next);

                self::assertSame(406, $response->getStatusCode());
                self::assertSame([406], $fixture->factories()->statuses);
                self::assertSame(
                    match (true) {
                        $jsonEnabled => 'application/problem+json',
                        $htmlEnabled => 'text/html; charset=utf-8',
                        default => '',
                    },
                    $response->getHeaderLine('Content-Type'),
                );
                self::assertSame(
                    $jsonEnabled && $htmlEnabled ? 'Accept' : '',
                    $response->getHeaderLine('Vary'),
                );
                self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));

                if (!$jsonEnabled && !$htmlEnabled) {
                    self::assertSame('', (string) $response->getBody());
                    self::assertSame('0', $response->getHeaderLine('Content-Length'));
                } else {
                    self::assertNotSame('', (string) $response->getBody());
                }

                self::assertCount(1, $fixture->reporter()->reports);
                self::assertDescriptor($fixture->reporter()->reports[0][0]);
            } else {
                try {
                    $middleware->process($request, $handler);
                    self::fail('Strict rejection must not delegate.');
                } catch (NotAcceptableException $failure) {
                    self::assertCanonicalException($failure);
                }

                self::assertSame([], $fixture->reporter()->reports);
                self::assertSame([], $fixture->factories()->statuses);
            }

            self::assertDecision($fixture, 'not_acceptable');
            self::assertSame([], $fixture->container->get(ContextStore::class)->all());
            self::assertSame([], $fixture->runtime()->begins);
            self::assertSame([], $fixture->runtime()->completions);
        } finally {
            $fixture->close();
        }
    }

    #[DataProvider('infrastructureCases')]
    public function testUnexpectedReadAndContextWriterFailuresRetainInfrastructureClassification(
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
            $replacement = null;
            if ($stage === 'query') {
                $uri->method('getQuery')->willThrowException($primary);
            } else {
                $uri->method('getQuery')->willReturn(self::PARAM . '=html');
                $writer = $this->createMock(ContextWriterInterface::class);
                $writer->expects(self::once())->method('set')->with(
                    ContextKeys::HTTP_RESPONSE_FORMAT,
                    'html',
                )->willThrowException($primary);
                $writer->expects(self::never())->method('remove');
                $replacement = $this->middlewareWithWriter($fixture, $writer);
            }
            $request = $fixture->request(
                'POST',
                self::PATH,
                headers: ['Origin' => [self::ORIGIN], 'Accept' => ['application/json']],
                requestUri: $uri,
            );
            $observed = null;
            $kernel = $this->kernel(
                $fixture,
                $fixture->runtime(),
                $this->observedPipeline($fixture, $observed, $replacement),
            );
            $response = null;
            $descriptor = null;

            self::assertNull($fixture->container->get(HttpExceptionMapper::class)->map($primary));
            self::assertNull($fixture->container->get(ExceptionMapperRegistry::class)->map($primary));
            if ($selected) {
                $response = $kernel->handle($request);
                self::assertSame([500], $fixture->factories()->statuses);
                self::assertProblem($response, 500, 'Internal Server Error');
                self::assertCount(1, $fixture->reporter()->reports);
                $descriptor = $fixture->reporter()->reports[0][0];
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
            } else {
                try {
                    $kernel->handle($request);
                    self::fail('The original infrastructure failure must escape.');
                } catch (\RuntimeException $actual) {
                    self::assertSame($primary, $actual);
                }
                self::assertNoNormalization($fixture);
                self::assertSame([], $fixture->factories()->statuses);
                self::assertSame([], $fixture->factories()->bodies);
            }
            self::assertSame($primary, $observed);
            self::assertNoDispatch($fixture, $selected);
            self::assertDecision($fixture, 'failed');
            self::assertCompletion(
                $fixture,
                $selected ? 500 : 'unknown',
                $selected ? 'handled_error' : 'fatal_error',
                $selected ? null : $primary,
            );
            // The original infrastructure Throwable retains its identity and
            // message, but public exports must not contain that message.
            self::assertNoPrivateData($fixture, $descriptor, $response);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, string}> */
    public static function infrastructureCases(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach ([true, false] as $selected) {
                foreach (['query', 'writer'] as $stage) {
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
    public function testUnexpectedAcceptReadFailureAndWriterThrowableAreNotPolicyRejections(string $mode): void
    {
        foreach (['has-header', 'get-header', 'writer'] as $stage) {
            $fixture = $this->boot($mode, false);
            try {
                // A writer throwing even this exact class must be outside the
                // policy-rejection catch scope. It is a failed decision.
                $primary = $stage === 'writer' ? NotAcceptableException::notAcceptable() : new \RuntimeException(
                    self::PRIVATE_FAILURE,
                );
                $writer = $this->createMock(ContextWriterInterface::class);
                if ($stage === 'writer') {
                    $writer->expects(self::once())->method('set')->with(
                        ContextKeys::HTTP_RESPONSE_FORMAT,
                        'html',
                    )->willThrowException($primary);
                } else {
                    $writer->expects(self::never())->method('set');
                }
                $writer->expects(self::never())->method('remove');
                $middleware = $this->middlewareWithWriter($fixture, $writer);
                $uri = $this->createStub(UriInterface::class);
                $uri->method('getQuery')->willReturn('');
                $request = $this->createMock(ServerRequestInterface::class);
                $request->expects(self::once())->method('getUri')->willReturn($uri);
                if ($stage === 'has-header') {
                    $request->expects(self::once())->method('hasHeader')->with('Accept')->willThrowException($primary);
                    $request->expects(self::never())->method('getHeader');
                } else {
                    $request->expects(self::once())->method('hasHeader')->with('Accept')->willReturn(true);
                    if ($stage === 'get-header') {
                        $request->expects(self::once())->method('getHeader')->with('Accept')->willThrowException(
                            $primary,
                        );
                    } else {
                        $request->expects(self::once())->method('getHeader')->with('Accept')->willReturn(['text/html']);
                    }
                }
                $handler = $this->createMock(RequestHandlerInterface::class);
                $handler->expects(self::never())->method('handle');

                try {
                    $middleware->process($request, $handler);
                    self::fail('The primary failure must propagate unchanged.');
                } catch (\RuntimeException $actual) {
                    self::assertSame($primary, $actual);
                }
                self::assertDecision($fixture, 'failed');
                self::assertSame([], $fixture->container->get(ContextStore::class)->all());
                self::assertSame([], $fixture->runtime()->begins);
                self::assertSame([], $fixture->runtime()->completions);
            } finally {
                $fixture->close();
            }
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testRealKernelAfterHookAndResetRemainExactlyOnceForHandledAndFatalRejections(string $mode): void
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
                        TestCase::assertSame($context['uowId'], $this->context->get(ContextKeys::UOW_ID));
                        TestCase::assertSame($context['uowId'], $result['uowId']);
                        TestCase::assertSame($context['correlationId'], $result['correlationId']);
                        TestCase::assertFalse($this->context->has(ContextKeys::HTTP_RESPONSE_FORMAT));
                        ($this->record)($result['outcome']);
                    }

                    public function reset(): void
                    {
                        TestCase::assertTrue($this->context->has(ContextKeys::UOW_ID));
                        TestCase::assertFalse($this->context->has(ContextKeys::HTTP_RESPONSE_FORMAT));
                        ($this->record)('reset');
                    }
                };
                $container = $this->createStub(ContainerInterface::class);
                $container->method('has')->willReturnCallback(
                    static fn (string $id): bool => \in_array(
                        $id,
                        ['App\\NegotiationErrorLifecycleProbe', ContextStore::class],
                        true,
                    ),
                );
                $container->method('get')->willReturnCallback(static fn (string $id): object => match ($id) {
                    'App\\NegotiationErrorLifecycleProbe' => $probe,
                    ContextStore::class => $context,
                    default => throw new \LogicException('unexpected-test-service'),
                });
                $tags = new TagRegistry();
                $tags->add(ReservedTags::KERNEL_HOOK_AFTER_UOW, 'App\\NegotiationErrorLifecycleProbe');
                $tags->add(ReservedTags::KERNEL_RESET, 'App\\NegotiationErrorLifecycleProbe', 100);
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
                $pipeline = $this->observedPipeline($fixture, $observed, calls: 2);
                $kernel = $this->kernel($fixture, $runtime, $pipeline);
                $expectedEvents = [];
                foreach (['json', 'form'] as $parser) {
                    $observed = null;
                    $request = $this->rejectedRequest($fixture, ['application/' . self::PRIVATE_ACCEPT], $parser);
                    if ($selected) {
                        self::assertProblem($kernel->handle($request), 406, 'Not Acceptable');
                    } else {
                        try {
                            $kernel->handle($request);
                            self::fail('Strict rejection must escape unchanged.');
                        } catch (NotAcceptableException $failure) {
                            self::assertSame($observed, $failure);
                        }
                    }
                    self::assertInstanceOf(NotAcceptableException::class, $observed);
                    self::assertCanonicalException($observed);
                    self::assertSame([], $context->all());
                    $expectedEvents[] = $selected ? 'handled_error' : 'fatal_error';
                    $expectedEvents[] = 'reset';
                    self::assertSame($expectedEvents, $events);
                }
                self::assertSame([], $fixture->runtime()->begins);
                self::assertSame([], $fixture->runtime()->completions);
                self::assertNoDispatch($fixture, $selected);
                self::assertSame(
                    \array_fill(0, 2, [self::REJECTED, 1, ['status' => 406, 'outcome' => 'not_acceptable']]),
                    $fixture->recordingMeter()->incrementsFor(self::REJECTED),
                );
                self::assertSame([], $fixture->recordingMeter()->incrementsFor(self::SELECTED));
                self::assertSame(
                    \array_fill(0, 2, ['warning', self::WARNING, ['status' => 406, 'outcome' => 'not_acceptable']]),
                    $fixture->logger()->recordsFor(self::WARNING),
                );
                self::assertCount($selected ? 2 : 0, $fixture->reporter()->reports);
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
                    'negotiation' => [
                        'enabled' => true,
                        'strict_accept' => true,
                        'query_param_name' => self::PARAM,
                    ],
                    'request' => ['json' => ['enabled' => true], 'form' => ['enabled' => true]],
                    'cors' => [
                        'enabled' => true,
                        'allowed_origins' => [self::ORIGIN],
                        'allowed_methods' => ['POST'],
                        'allow_credentials' => true,
                    ],
                    'tracing' => ['enabled' => true],
                    'metrics' => ['enabled' => true],
                    'access_log' => ['enabled' => true],
                ],
            ],
        );
    }

    /** @param list<string> $accept */
    private function rejectedRequest(
        SystemEndpointRuntimeFixture $fixture,
        array $accept,
        string $parser,
    ): ServerRequestInterface {
        [$contentType, $body] = match ($parser) {
            'json' => ['application/json', '{"private":"' . self::PRIVATE_BODY],
            'form' => ['application/x-www-form-urlencoded', 'private=' . self::PRIVATE_BODY . '%GG'],
        };

        return $fixture->request(
            'POST',
            self::PATH,
            self::PARAM . '=' . self::PRIVATE_QUERY,
            ['Origin' => [self::ORIGIN], 'Accept' => $accept, 'Content-Type' => [$contentType]],
            body: $fixture->factories()->stream($body),
            parsedBody: ['existing' => 'parsed'],
        );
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
        self::assertSame(100, $mappers[0]->priority());
        self::assertSame([], $mappers[0]->meta());
        foreach (
            [
                ReservedTags::KERNEL_RESET,
                ReservedTags::KERNEL_STATEFUL,
                ReservedTags::KERNEL_HOOK_AFTER_UOW,
            ] as $tag
        ) {
            foreach ($tags->all($tag) as $entry) {
                self::assertNotContains(
                    $entry->id(),
                    [ContentNegotiationPolicy::class, ContentNegotiationMiddleware::class],
                );
            }
        }
        $middleware = new \ReflectionProperty(Pipeline::class, 'middleware')->getValue($services->get(Pipeline::class));
        $ids = \array_map(static fn (object $entry): string => $entry::class, $middleware);
        self::assertSame($selected, \in_array(HttpErrorHandlingMiddleware::class, $ids, true));
        if ($selected) {
            self::assertSame(HttpErrorHandlingMiddleware::class, $ids[0]);
        }
        $previous = -1;
        foreach (
            [
                RequestBodySizeLimitMiddleware::class,
                ContentNegotiationMiddleware::class,
                JsonBodyParserMiddleware::class,
                FormBodyParserMiddleware::class,
            ] as $id
        ) {
            $index = \array_search($id, $ids, true);
            self::assertIsInt($index);
            self::assertGreaterThan($previous, $index);
            $previous = $index;
        }
    }

    private function observedPipeline(
        SystemEndpointRuntimeFixture $fixture,
        ?\Throwable &$observed,
        ?ContentNegotiationMiddleware $replacement = null,
        int $calls = 1,
    ): Pipeline {
        $pipeline = $fixture->container->get(Pipeline::class);
        $middleware = new \ReflectionProperty(Pipeline::class, 'middleware')->getValue($pipeline);
        $ids = \array_map(static fn (object $entry): string => $entry::class, $middleware);
        $index = \array_search(ContentNegotiationMiddleware::class, $ids, true);
        self::assertIsInt($index);
        if ($replacement !== null) {
            $middleware[$index] = $replacement;
        }
        $context = $fixture->container->get(ContextStore::class);
        $observer = $this->createMock(MiddlewareInterface::class);
        $observer->expects(self::exactly($calls))->method('process')->willReturnCallback(
            static function (ServerRequestInterface $request, RequestHandlerInterface $handler) use (
                &$observed,
                $context,
            ): ResponseInterface {
                self::assertFalse($context->has(ContextKeys::HTTP_RESPONSE_FORMAT));
                try {
                    return $handler->handle($request);
                } catch (\Throwable $failure) {
                    $observed = $failure;
                    self::assertFalse($context->has(ContextKeys::HTTP_RESPONSE_FORMAT));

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

        // Keep the canonical resolved sequence and continuation protection.
        return new Pipeline(
            $middleware,
            $terminal,
            new \ReflectionProperty(Pipeline::class, 'guardedContinuation')->getValue($pipeline),
            new \ReflectionProperty(Pipeline::class, 'protectedRequestAttributes')->getValue($pipeline),
            new \ReflectionProperty(Pipeline::class, 'protectRoutingInputs')->getValue($pipeline),
        );
    }

    private function middlewareWithWriter(
        SystemEndpointRuntimeFixture $fixture,
        ContextWriterInterface $writer,
    ): ContentNegotiationMiddleware {
        $services = $fixture->container;

        return new ContentNegotiationMiddleware(
            $services->get(ContentNegotiationPolicy::class),
            $writer,
            $services->get(TracerPortInterface::class),
            $services->get(MeterPortInterface::class),
            $fixture->logger(),
            true,
            true,
            true,
        );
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

    private static function assertCanonicalException(NotAcceptableException $failure): void
    {
        self::assertSame(NotAcceptableException::class, $failure::class);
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
        self::assertSame(406, $descriptor->httpStatus());
        self::assertSame([], $descriptor->extensions());
        self::assertSame([
            'code' => self::CODE,
            'extensions' => [],
            'httpStatus' => 406,
            'message' => self::REASON,
            'schemaVersion' => 1,
            'severity' => ErrorSeverity::Error->value,
        ], $descriptor->toArray());
    }

    private static function assertReported(SystemEndpointRuntimeFixture $fixture): ErrorDescriptor
    {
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

        return $descriptor;
    }

    private static function assertNoNormalization(SystemEndpointRuntimeFixture $fixture): void
    {
        self::assertSame([], $fixture->reporter()->reports);
        self::assertSame([], $fixture->recordingMeter()->incrementsFor('error.map_total'));
        self::assertSame([], $fixture->recordingTracer()->startsFor('error.map'));
    }

    private static function assertProblem(
        ResponseInterface $response,
        int $status,
        string $title,
        bool $jsonEnabled = true,
        bool $htmlEnabled = true,
    ): void {
        $representationHeaders = match (true) {
            $jsonEnabled => ['Content-Type' => ['application/problem+json']],
            $htmlEnabled => ['Content-Type' => ['text/html; charset=utf-8']],
            default => ['Content-Length' => ['0']],
        };

        self::assertSame($status, $response->getStatusCode());
        self::assertSame([
            ...$representationHeaders,
            'Cache-Control' => ['no-store'],
            'X-Correlation-Id' => [SystemEndpointRuntimeFixture::CORRELATION_ID],
            'Access-Control-Allow-Origin' => [self::ORIGIN],
            'Access-Control-Allow-Credentials' => ['true'],
            'Access-Control-Expose-Headers' => ['x-correlation-id, x-request-id'],
            'Vary' => [$jsonEnabled && $htmlEnabled ? 'Accept, Origin' : 'Origin'],
            'X-Content-Type-Options' => ['nosniff'],
            'X-Frame-Options' => ['DENY'],
            'Referrer-Policy' => ['no-referrer'],
        ], $response->getHeaders());

        $expected = match (true) {
            $jsonEnabled => \json_encode(
                ['status' => $status, 'title' => $title, 'type' => 'about:blank'],
                JSON_THROW_ON_ERROR,
            ) . "\n",
            $htmlEnabled => <<<HTML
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
                HTML . "\n",
            default => '',
        };

        self::assertSame($expected, (string) $response->getBody());
    }

    private static function assertNoDispatch(SystemEndpointRuntimeFixture $fixture, bool $selected): void
    {
        self::assertSame([], $fixture->requestProbe->methodReplacements);
        if ($selected) {
            self::assertSame([], $fixture->recordingRouter()->matches);
            self::assertSame([], $fixture->recordingRouter()->allowedMethodsCalls);
            self::assertSame([], $fixture->recordingAction()->requests);
            self::assertSame([], $fixture->recordingAction()->responseFormats);
        }
    }

    private static function assertDecision(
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
            self::assertSame($operation === 'throwSpanAttribute' ? [] : ['outcome' => $outcome], $spans[0]->attributes);
            self::assertSame([], $spans[0]->events);
            self::assertSame(0, $spans[0]->exceptionCalls);
            self::assertSame(1, $spans[0]->endCalls);
        }
        self::assertNull($tracer->currentSpan());
        self::assertSame([], $fixture->recordingMeter()->incrementsFor(self::SELECTED));
        self::assertSame(
            $outcome === 'not_acceptable' ? [
                [
                    self::REJECTED,
                    1,
                    ['status' => 406, 'outcome' => 'not_acceptable'],
                ],
            ] : [],
            $fixture->recordingMeter()->incrementsFor(self::REJECTED),
        );
        self::assertSame(
            $outcome === 'not_acceptable' ? [
                [
                    'warning',
                    self::WARNING,
                    ['status' => 406, 'outcome' => 'not_acceptable'],
                ],
            ] : [],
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
        ], $fixture->logger()->recordsFor('http.request.completed'));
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

    /** @param list<string> $accept */
    private static function assertNoPrivateData(
        SystemEndpointRuntimeFixture $fixture,
        ?ErrorDescriptor $descriptor,
        ?ResponseInterface $response,
        ?NotAcceptableException $failure = null,
        array $accept = [],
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
        \array_walk_recursive($diagnostics, static function (mixed $value): void {
            self::assertTrue($value === null || \is_scalar($value));
        });
        $exported = \json_encode($diagnostics, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        foreach (
            [
                self::PARAM,
                self::PRIVATE_ACCEPT,
                'application/' . self::PRIVATE_ACCEPT,
                self::PRIVATE_QUERY,
                self::PARAM . '=' . self::PRIVATE_QUERY,
                self::PRIVATE_BODY,
                self::PRIVATE_FAILURE,
                ...$accept,
            ] as $fragment
        ) {
            if ($fragment === '') {
                continue;
            }
            foreach (
                [
                    $fragment,
                    \strtoupper($fragment),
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
