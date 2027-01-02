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
use Coretsia\Platform\Http\Error\HttpExceptionMapper;
use Coretsia\Platform\Http\Exception\BadFormException;
use Coretsia\Platform\Http\HttpKernel;
use Coretsia\Platform\Http\Middleware\FormBodyParserMiddleware;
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
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class BadFormTriggersCanonicalErrorFlowTest extends TestCase
{
    private const string FORM = 'application/x-www-form-urlencoded';
    private const string ORIGIN = 'https://client.example.test';

    #[DataProvider('invalidForms')]
    public function testSelectedBoundaryReportsExactDescriptorAndSafe400(
        string $mode,
        string $payload,
        array $types,
        int $fields,
        int $depth,
        bool $json,
    ): void {
        $fixture = $this->boot($mode, true, [
            'request' => [
                'form' => ['max_fields' => $fields, 'max_depth' => $depth],
                'json' => ['enabled' => $json],
            ],
        ]);

        try {
            $this->assertCanonicalComposition($fixture, true);
            $response = $fixture->kernel()->handle(
                $fixture->request(
                    'POST',
                    '/form',
                    headers: ['Content-Type' => $types],
                    body: $fixture->factories()->stream($payload),
                ),
            );
            self::assertProblem($response, 400, 'Bad Request');
            self::assertSame([400], $fixture->factories()->statuses);
            self::assertSame([(string) $response->getBody()], $fixture->factories()->bodies);
            $this->assertReported($fixture, 'CORETSIA_HTTP_BAD_FORM', 'http-bad-form', 400, $payload, $types);
            self::assertCompletion($fixture, 'POST', 400, 'handled_error');
        } finally {
            $fixture->close();
        }
    }

    #[DataProvider('invalidForms')]
    public function testUnselectedBoundaryPropagatesOriginalBadFormThroughFatalCompletion(
        string $mode,
        string $payload,
        array $types,
        int $fields,
        int $depth,
        bool $json,
    ): void {
        $fixture = $this->boot($mode, false, [
            'request' => [
                'form' => ['max_fields' => $fields, 'max_depth' => $depth],
                'json' => ['enabled' => $json],
            ],
        ]);

        try {
            $this->assertCanonicalComposition($fixture, false);
            try {
                $fixture->kernel()->handle(
                    $fixture->request(
                        'POST',
                        '/form',
                        headers: ['Content-Type' => $types],
                        body: $fixture->factories()->stream($payload),
                    ),
                );
                self::fail('The original BadFormException must escape an unselected HTTP boundary.');
            } catch (BadFormException $failure) {
                self::assertSame(BadFormException::class, $failure::class);
                self::assertSame('CORETSIA_HTTP_BAD_FORM: http-bad-form', $failure->getMessage());
                self::assertSame('CORETSIA_HTTP_BAD_FORM', $failure->errorCode());
                self::assertSame('http-bad-form', $failure->reason());
                self::assertNull($failure->getPrevious());
                $descriptor = $fixture->container->get(ExceptionMapperRegistry::class)->map($failure);
                self::assertInstanceOf(ErrorDescriptor::class, $descriptor);
                self::assertDescriptor($descriptor, 'CORETSIA_HTTP_BAD_FORM', 'http-bad-form', 400);
                self::assertCompletion($fixture, 'POST', 'unknown', 'fatal_error', $failure);
            }
            self::assertSame([], $fixture->reporter()->reports);
            self::assertSame([], $fixture->factories()->statuses);
            self::assertSame([], $fixture->factories()->bodies);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, string, list<string>, int, int, bool}> */
    public static function invalidForms(): iterable
    {
        $cases = [
            'malformed-percent' => ['private-field=private-value%GG', [self::FORM], 1024, 16, true],
            'ambiguous-scalar-first' => [
                'private-field=private-value&private-field[name]=private-other',
                [self::FORM],
                1024,
                16,
                true,
            ],
            'ambiguous-container-first' => [
                'private-field[name]=private-value&private-field=private-other',
                [self::FORM],
                1024,
                16,
                true,
            ],
            'duplicate' => ['private-field=private-value&private%2Dfield=private-other', [self::FORM], 1024, 16, true],
            'field-limit' => ['private-field=private-value&private-other=private-second', [self::FORM], 1, 16, true],
            'depth-limit' => ['private-field[a][b]=private-value', [self::FORM], 1024, 1, true],
            'name-limit' => [\str_repeat('private-field', 24) . '=private-value', [self::FORM], 1024, 16, true],
            'index-limit' => ['private-field[4096]=private-value', [self::FORM], 1024, 16, true],
            'invalid-media' => ['private-field=private-value', ['private-media'], 1024, 16, false],
            'empty-envelope' => ['private-field=private-value', [''], 1024, 16, false],
            'present-without-values' => ['private-field=private-value', [], 1024, 16, false],
            'multiple-content-types' => ['private-field=private-value', [self::FORM, self::FORM], 1024, 16, false],
            'overlong-content-type' => [
                'private-field=private-value',
                [self::FORM . ';' . \str_repeat('x', 512)],
                1024,
                16,
                false,
            ],
            'malformed-parameter' => ['private-field=private-value', [self::FORM . '; charset="utf-8'], 1024, 16, true],
            'duplicate-charset' => [
                'private-field=private-value',
                [self::FORM . '; charset=utf-8; charset=utf-8'],
                1024,
                16,
                true,
            ],
            'unsupported-charset' => [
                'private-field=private-value',
                [self::FORM . '; charset=private-charset'],
                1024,
                16,
                true,
            ],
            'empty-parameter' => ['private-field=private-value', [self::FORM . ';'], 1024, 16, true],
            'unknown-parameter' => [
                'private-field=private-value',
                [self::FORM . '; private-parameter=private-value'],
                1024,
                16,
                true,
            ],
        ];
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach ($cases as $name => $case) {
                yield $mode . '-' . $name => [$mode, ...$case];
            }
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testOversizedFormRetainsCanonical413(string $mode): void
    {
        $fixture = $this->boot($mode, true, ['request' => ['max_body_bytes' => 8]]);
        $payload = 'private-field=private-value';

        try {
            $response = $fixture->kernel()->handle(
                $fixture->request(
                    'POST',
                    '/form',
                    headers: ['Content-Type' => [self::FORM], 'Content-Length' => ['1']],
                    body: $fixture->factories()->stream($payload),
                ),
            );
            self::assertProblem($response, 413, 'Content Too Large');
            self::assertSame([413], $fixture->factories()->statuses);
            $this->assertReported(
                $fixture,
                'CORETSIA_HTTP_PAYLOAD_TOO_LARGE',
                'http-payload-too-large',
                413,
                $payload,
                [self::FORM],
            );
            self::assertCompletion($fixture, 'POST', 413, 'handled_error');
        } finally {
            $fixture->close();
        }
    }

    #[DataProvider('infrastructureCases')]
    public function testStreamAndFactoryFailuresRetainInfrastructureClassification(
        string $mode,
        string $stage,
        bool $selected,
    ): void {
        $fixture = $this->boot($mode, $selected);
        $payload = 'private-field=private-value';
        $original = new \RuntimeException('private-infrastructure-failure');
        $body = $this->createMock(StreamInterface::class);

        try {
            if ($stage === 'factory') {
                $body->method('isSeekable')->willReturn(false);
                $body->expects(self::once())->method('tell')->willReturn(0);
                $body->method('isReadable')->willReturn(true);
                $body->method('eof')->willReturnOnConsecutiveCalls(false, true);
                $body->expects(self::once())->method('read')->willReturn($payload);
                $fixture->factories()->streamFailure = $original;
            } elseif ($stage === 'tell') {
                $body->method('isSeekable')->willReturn(false);
                $body->expects(self::once())->method('tell')->willThrowException($original);
                $body->expects(self::never())->method('read');
            } else {
                // Let the shared body limiter complete; fail only during the form parser's own reader call.
                $body->method('isSeekable')->willReturn(true);
                $calls = 0;
                $body->expects(self::exactly(2))->method('tell')->willReturnCallback(
                    static function () use (&$calls, $original): int {
                        if (++$calls === 2) {
                            throw $original;
                        }

                        return 0;
                    },
                );
                $body->method('isReadable')->willReturn(true);
                $body->method('eof')->willReturnOnConsecutiveCalls(false, true);
                $body->expects(self::once())->method('read')->willReturn($payload);
                $body->expects(self::once())->method('rewind');
                $body->expects(self::once())->method('seek')->with(0);
            }
            $request = $fixture->request('POST', '/form', headers: ['Content-Type' => [self::FORM]], body: $body);
            if ($selected) {
                $response = $fixture->kernel()->handle($request);
                self::assertProblem($response, 500, 'Internal Server Error');
                self::assertSame([500], $fixture->factories()->statuses);
                $this->assertReported(
                    $fixture,
                    'CORETSIA_UNHANDLED_EXCEPTION',
                    'Unhandled exception.',
                    null,
                    $payload,
                    [self::FORM],
                );
                self::assertStringNotContainsString($original->getMessage(), (string) $response->getBody());
                self::assertCompletion($fixture, 'POST', 500, 'handled_error');
            } else {
                try {
                    $fixture->kernel()->handle($request);
                    self::fail('Infrastructure failure must propagate without an HTTP error boundary.');
                } catch (\RuntimeException $failure) {
                    self::assertSame(\RuntimeException::class, $failure::class);
                    self::assertSame('http-request-body-stream-invalid', $failure->getMessage());
                    self::assertNotSame($original, $failure);
                    self::assertNull($failure->getPrevious());
                    self::assertNull($fixture->container->get(ExceptionMapperRegistry::class)->map($failure));
                    self::assertCompletion($fixture, 'POST', 'unknown', 'fatal_error', $failure);
                }
                self::assertSame([], $fixture->reporter()->reports);
                self::assertSame([], $fixture->factories()->statuses);
            }
            $expectedBodies = $stage === 'factory' ? [$payload] : [];
            if ($selected) {
                $expectedBodies[] = (string) $response->getBody();
            }
            self::assertSame($expectedBodies, $fixture->factories()->bodies);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function infrastructureCases(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach (['tell', 'parser-tell', 'factory'] as $stage) {
                foreach ([false, true] as $selected) {
                    yield $mode . '-' . $stage . '-' . (int) $selected => [$mode, $stage, $selected];
                }
            }
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testAdmittedCorsRetainsHeadersOnCanonicalFormValidationError(string $mode): void
    {
        $fixture = $this->boot($mode, true, self::corsConfiguration());
        $payload = 'private-field=private-value%GG';

        try {
            $response = $fixture->kernel()->handle(
                $fixture->request(
                    'POST',
                    '/form',
                    headers: ['Origin' => [self::ORIGIN], 'Content-Type' => [self::FORM]],
                    body: $fixture->factories()->stream($payload),
                ),
            );
            self::assertProblem($response, 400, 'Bad Request', true);
            self::assertSame([400], $fixture->factories()->statuses);
            self::assertSame(
                [
                    'Access-Control-Allow-Origin' => [self::ORIGIN],
                    'Access-Control-Allow-Credentials' => ['true'],
                    'Access-Control-Expose-Headers' => ['x-correlation-id, x-request-id'],
                ],
                \array_intersect_key(
                    $response->getHeaders(),
                    \array_fill_keys(CorsPolicy::RESPONSE_HEADER_NAMES, true),
                ),
            );
            self::assertSame('Accept, Origin', $response->getHeaderLine('Vary'));
            $this->assertReported($fixture, 'CORETSIA_HTTP_BAD_FORM', 'http-bad-form', 400, $payload, [self::FORM]);
            self::assertCompletion($fixture, 'POST', 400, 'handled_error');
        } finally {
            $fixture->close();
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testAdmittedCorsPreflightNeverReadsOrParsesFormBody(string $mode): void
    {
        $fixture = $this->boot($mode, true, self::corsConfiguration());
        try {
            $body = $this->createMock(StreamInterface::class);
            foreach (
                [
                    'isSeekable',
                    'tell',
                    'isReadable',
                    'eof',
                    'read',
                    'getContents',
                    '__toString',
                    'rewind',
                    'seek',
                ] as $method
            ) {
                $body->expects(self::never())->method($method);
            }
            $response = $fixture->kernel()->handle(
                $fixture->request(
                    'OPTIONS',
                    '/form',
                    headers: [
                        'Origin' => [self::ORIGIN],
                        'Access-Control-Request-Method' => ['POST'],
                        'Access-Control-Request-Headers' => ['Content-Type'],
                        'Content-Type' => [self::FORM . '; charset=unsupported'],
                    ],
                    body: $body,
                ),
            );
            self::assertSame(204, $response->getStatusCode());
            self::assertSame('', (string) $response->getBody());
            self::assertSame([204], $fixture->factories()->statuses);
            self::assertSame([''], $fixture->factories()->bodies);
            self::assertSame(
                [
                    'Access-Control-Allow-Origin' => [self::ORIGIN],
                    'Access-Control-Allow-Credentials' => ['true'],
                    'Access-Control-Allow-Methods' => ['POST'],
                    'Access-Control-Allow-Headers' => ['content-type'],
                    'Access-Control-Max-Age' => ['600'],
                ],
                \array_intersect_key(
                    $response->getHeaders(),
                    \array_fill_keys(CorsPolicy::RESPONSE_HEADER_NAMES, true),
                ),
            );
            self::assertSame(
                'Origin, Access-Control-Request-Method, Access-Control-Request-Headers',
                $response->getHeaderLine('Vary'),
            );
            self::assertSame([], $fixture->reporter()->reports);
            self::assertCompletion($fixture, 'OPTIONS', 204, 'success');
        } finally {
            $fixture->close();
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testRealKernelAfterHookAndResetRemainExactlyOnceForHandledAndFatalFormErrors(string $mode): void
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
                        ['App\\FormLifecycleProbe', ContextStore::class],
                        true,
                    ),
                );
                $container->method('get')->willReturnCallback(static fn (string $id): object => match ($id) {
                    'App\\FormLifecycleProbe' => $probe,
                    ContextStore::class => $context,
                    default => throw new \LogicException('unexpected-test-service'),
                });
                $tags = new TagRegistry();
                $tags->add(ReservedTags::KERNEL_HOOK_AFTER_UOW, 'App\\FormLifecycleProbe');
                $tags->add(ReservedTags::KERNEL_RESET, 'App\\FormLifecycleProbe', 100);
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
                    $parserIndex = \array_search(FormBodyParserMiddleware::class, $stack, true);
                    self::assertIsInt($parserIndex);
                    $middleware = Pipeline::resolveServices($services, $stack);
                    $observer = $this->createMock(MiddlewareInterface::class);
                    $observer->expects(self::exactly(2))->method('process')->willReturnCallback(
                        static function (
                            ServerRequestInterface $request,
                            RequestHandlerInterface $handler,
                        ) use (&$observedFailure): ResponseInterface {
                            try {
                                return $handler->handle($request);
                            } catch (BadFormException $failure) {
                                $observedFailure = $failure;

                                throw $failure;
                            }
                        },
                    );
                    \array_splice($middleware, $parserIndex, 0, [$observer]);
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
                        'POST',
                        '/form',
                        headers: ['Content-Type' => [self::FORM]],
                        body: $fixture->factories()->stream('private-field=%GG'),
                    );
                    if ($selected) {
                        self::assertProblem($kernel->handle($request), 400, 'Bad Request');
                    } else {
                        try {
                            $kernel->handle($request);
                            self::fail('Bad form must propagate without the selected boundary.');
                        } catch (BadFormException $failure) {
                            self::assertSame($observedFailure, $failure);
                            self::assertSame('CORETSIA_HTTP_BAD_FORM: http-bad-form', $failure->getMessage());
                        }
                    }
                    self::assertSame([], $context->all());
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

    /** @param array<string, mixed> $http */
    private function boot(string $mode, bool $selected, array $http = []): SystemEndpointRuntimeFixture
    {
        return SystemEndpointRuntimeFixture::boot(
            $mode,
            fn (string $class): object => $this->createStub($class),
            [
                'problemDetails' => $selected,
                'reporter' => true,
                'http' => \array_replace_recursive([
                    'request' => ['form' => ['enabled' => true], 'json' => ['enabled' => true]],
                ], $http),
            ],
        );
    }

    /** @return array<string, mixed> */
    private static function corsConfiguration(): array
    {
        return [
            'cors' => [
                'enabled' => true,
                'allowed_origins' => [self::ORIGIN],
                'allowed_headers' => ['Content-Type'],
                'allow_credentials' => true,
            ],
        ];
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
        self::assertContains(FormBodyParserMiddleware::class, $stack);
        self::assertSame($selected, \in_array(HttpErrorHandlingMiddleware::class, $stack, true));
        if ($selected) {
            self::assertSame(HttpErrorHandlingMiddleware::class, $stack[0]);
        }
        $parser = $container->get(FormBodyParserMiddleware::class);
        self::assertInstanceOf(FormBodyParserMiddleware::class, $parser);
        self::assertNotInstanceOf(ResetInterface::class, $parser);
        foreach ([ReservedTags::KERNEL_RESET, ReservedTags::KERNEL_STATEFUL] as $tag) {
            foreach ($tags->all($tag) as $entry) {
                self::assertNotSame(FormBodyParserMiddleware::class, $entry->id());
            }
        }
    }

    private static function assertProblem(
        ResponseInterface $response,
        int $status,
        string $title,
        bool $cors = false,
    ): void {
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame([
            'Content-Type' => ['application/problem+json'],
            'Cache-Control' => ['no-store'],
            ...($cors ? [] : ['Vary' => ['Accept']]),
            'X-Correlation-Id' => [SystemEndpointRuntimeFixture::CORRELATION_ID],
            ...($cors ? [
                'Access-Control-Allow-Origin' => [self::ORIGIN],
                'Access-Control-Allow-Credentials' => ['true'],
                'Access-Control-Expose-Headers' => ['x-correlation-id, x-request-id'],
                'Vary' => ['Accept, Origin'],
            ] : []),
            'X-Content-Type-Options' => ['nosniff'],
            'X-Frame-Options' => ['DENY'],
            'Referrer-Policy' => ['no-referrer'],
        ], $response->getHeaders());
        self::assertSame(
            \json_encode(['status' => $status, 'title' => $title, 'type' => 'about:blank'], JSON_THROW_ON_ERROR) . "\n",
            (string) $response->getBody(),
        );
    }

    /** @param list<string> $types */
    private function assertReported(
        SystemEndpointRuntimeFixture $fixture,
        string $code,
        string $reason,
        ?int $status,
        string $payload,
        array $types,
    ): void {
        $reports = $fixture->reporter()->reports;
        self::assertCount(1, $reports);
        [$descriptor, $context] = $reports[0];
        self::assertDescriptor($descriptor, $code, $reason, $status);
        self::assertNotNull($context);
        self::assertSame([
            'correlationId' => SystemEndpointRuntimeFixture::CORRELATION_ID,
            'metadata' => [],
            'operation' => 'map',
        ], $context->toArray());
        $exported = \json_encode([$descriptor->toArray(), $context->toArray()], JSON_THROW_ON_ERROR);
        foreach (
            [
                $payload,
                'private-field',
                'private-value',
                'private-other',
                '%GG',
                'private-infrastructure-failure',
                \hash('sha256', $payload),
                \sha1($payload),
                \md5($payload),
            ] as $fragment
        ) {
            self::assertStringNotContainsString($fragment, $exported);
        }
        foreach ($types as $type) {
            if ($type !== '') {
                self::assertStringNotContainsString($type, $exported);
            }
        }
    }

    private static function assertDescriptor(
        ErrorDescriptor $descriptor,
        string $code,
        string $reason,
        ?int $status,
    ): void {
        self::assertSame($code, $descriptor->code());
        self::assertSame($reason, $descriptor->message());
        self::assertSame(ErrorSeverity::Error, $descriptor->severity());
        self::assertSame($status, $descriptor->httpStatus());
        self::assertSame([], $descriptor->extensions());
        self::assertSame([
            'code' => $code,
            'extensions' => [],
            'httpStatus' => $status,
            'message' => $reason,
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
