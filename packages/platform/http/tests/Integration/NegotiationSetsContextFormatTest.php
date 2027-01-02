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

use Coretsia\Contracts\Context\ContextAccessorInterface;
use Coretsia\Contracts\Context\ContextKeys;
use Coretsia\Contracts\Context\ContextWriterInterface;
use Coretsia\Contracts\Observability\CorrelationIdProviderInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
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
use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\HttpKernel;
use Coretsia\Platform\Http\Middleware\ContentNegotiationMiddleware;
use Coretsia\Platform\Http\Middleware\FormBodyParserMiddleware;
use Coretsia\Platform\Http\Middleware\JsonBodyParserMiddleware;
use Coretsia\Platform\Http\Middleware\MethodOverrideMiddleware;
use Coretsia\Platform\Http\Middleware\Pipeline;
use Coretsia\Platform\Http\Middleware\RequestBodySizeLimitMiddleware;
use Coretsia\Platform\Http\Middleware\RequestContextMiddleware;
use Coretsia\Platform\Http\Negotiation\ContentNegotiationPolicy;
use Coretsia\Platform\Http\Observability\HttpAccessLogWriter;
use Coretsia\Platform\Http\Observability\HttpRequestMetricsRecorder;
use Coretsia\Platform\Http\Observability\HttpRequestSpanRecorder;
use Coretsia\Platform\Http\RequestId\RequestIdPolicy;
use Coretsia\Platform\Http\Response\HttpResponseFinalizer;
use Coretsia\Platform\Http\Tests\Support\SystemEndpointRecordingRouter;
use Coretsia\Platform\Http\Tests\Support\SystemEndpointRuntimeFixture;
use Coretsia\Platform\HttpApp\Middleware\ActionDispatchMiddleware;
use Coretsia\Platform\HttpApp\Middleware\RouterMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class NegotiationSetsContextFormatTest extends TestCase
{
    private const string PATH = SystemEndpointRecordingRouter::PATH;
    private const string ORIGIN = 'https://client.example.test';
    private const string SPAN = 'http.negotiation';
    private const string SELECTED = 'http.negotiation.selected_total';
    private const string REJECTED = 'http.negotiation.not_acceptable_total';
    private const string WARNING = 'http.negotiation.not_acceptable';

    #[DataProvider('participationCases')]
    public function testDisabledParticipationAndEnabledSameSlotAppendDeduplication(
        string $mode,
        bool $enabled,
        bool $manual,
    ): void {
        $fixture = $this->boot($mode, [
            'negotiation' => ['enabled' => $enabled, 'strict_accept' => true],
            'middleware' => ['system_pre' => $manual ? [ContentNegotiationMiddleware::class] : []],
        ]);
        try {
            $ids = self::middlewareIds($fixture);
            self::assertSame(
                $enabled || $manual ? 1 : 0,
                \count(\array_keys($ids, ContentNegotiationMiddleware::class, true)),
            );
            $request = $fixture->request(
                'GET',
                self::PATH,
                $enabled ? '_format=html' : '_format=json&_format=html',
                ['Accept' => [$enabled ? 'application/json' : 'unsupported/private']],
            );
            self::assertSame(200, $fixture->kernel()->handle($request)->getStatusCode());
            self::assertAction($fixture, 'GET', $enabled ? 'html' : null);
            self::assertSame([], $fixture->requestProbe->methodReplacements);
            self::assertObservations($fixture, $enabled ? ['html'] : []);
            self::assertLifecycle($fixture, 1);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, bool}> */
    public static function participationCases(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach ([[false, false], [false, true], [true, false], [true, true]] as [$enabled, $manual]) {
                yield \sprintf('%s-enabled-%d-manual-%d', $mode, $enabled, $manual) => [$mode, $enabled, $manual];
            }
        }
    }

    /** @param list<string>|null $accept */
    #[DataProvider('selectionCases')]
    public function testSelectedFormatIsVisibleAtActualActionWithoutChangingResponseMapping(
        string $mode,
        string $query,
        ?array $accept,
        bool $strict,
        string $expected,
    ): void {
        $fixture = $this->boot($mode, [
            'negotiation' => [
                'enabled' => true,
                'strict_accept' => $strict,
                'supported' => ['html', 'json'],
                'default' => 'json',
            ],
            'context' => ['enrich' => ['enabled' => false]],
            'method_override' => ['enabled' => true],
            'request' => ['json' => ['enabled' => true], 'form' => ['enabled' => true]],
        ]);
        try {
            $context = $fixture->container->get(ContextStore::class);
            self::assertSame($context, $fixture->container->get(ContextWriterInterface::class));
            self::assertSame($context, $fixture->container->get(ContextAccessorInterface::class));
            self::assertFalse($context->has(ContextKeys::HTTP_RESPONSE_FORMAT));

            $ids = self::middlewareIds($fixture);
            self::assertNotContains(RequestContextMiddleware::class, $ids);
            self::assertOrdered($ids, [
                RequestBodySizeLimitMiddleware::class,
                MethodOverrideMiddleware::class,
                ContentNegotiationMiddleware::class,
                JsonBodyParserMiddleware::class,
                FormBodyParserMiddleware::class,
                RouterMiddleware::class,
                ActionDispatchMiddleware::class,
            ]);

            $headers = [
                'X-Http-Method-Override' => ['PATCH'],
                'Content-Type' => ['application/json'],
            ];
            if ($accept !== null) {
                $headers['Accept'] = $accept;
            }
            $body = $fixture->factories()->stream('{"name":"value"}');
            $request = $fixture->request('POST', self::PATH, $query, $headers, body: $body);
            $response = $fixture->kernel()->handle($request);

            self::assertSame(200, $response->getStatusCode());
            self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
            self::assertSame(
                ['method' => 'PATCH'],
                \json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR),
            );
            self::assertSame('POST', $request->getMethod());
            self::assertSame([['POST', 'PATCH']], $fixture->requestProbe->methodReplacements);
            self::assertAction($fixture, 'PATCH', $expected);
            self::assertSame(['name' => 'value'], $fixture->recordingAction()->requests[0]->getParsedBody());
            self::assertSame($body, $fixture->recordingAction()->requests[0]->getBody());
            self::assertObservations($fixture, [$expected]);
            self::assertLifecycle($fixture, 1);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, string, list<string>|null, bool, string}> */
    public static function selectionCases(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            yield $mode . '-query' => [$mode, '%5Fformat=html', ['application/json'], true, 'html'];
            yield $mode . '-accept' => [$mode, '', ['application/json;q=0.1', 'text/html;q=0.8'], true, 'html'];
            yield $mode . '-query-falls-through' => [
                $mode,
                '_format=html&_format=json',
                ['application/json'],
                true,
                'json',
            ];
            yield $mode . '-absent-accept-default' => [$mode, '', null, true, 'json'];
            yield $mode . '-lenient-fallback' => [$mode, '_format=xml', ['application/xml'], false, 'json'];
            yield $mode . '-empty-present-accept' => [$mode, '', [''], false, 'json'];
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testOneAuthorizedWritePrecedesSingleUnchangedDelegation(string $mode): void
    {
        $fixture = $this->boot($mode);
        try {
            $services = $fixture->container;
            $context = $services->get(ContextStore::class);
            self::assertSame('http_response_format', ContextKeys::HTTP_RESPONSE_FORMAT);
            self::assertSame($context, $services->get(ContextWriterInterface::class));
            self::assertSame($context, $services->get(ContextAccessorInterface::class));

            $writer = $this->createMock(ContextWriterInterface::class);
            $writer->expects(self::never())->method('remove');
            $writer->expects(self::once())->method('set')->with(ContextKeys::HTTP_RESPONSE_FORMAT, 'html')
                ->willReturnCallback(static function (string $key, mixed $value) use ($context, $fixture): void {
                    self::assertSame([], $fixture->recordingMeter()->incrementsFor(self::SELECTED));
                    self::assertSame(0, $fixture->recordingTracer()->spansFor(self::SPAN)[0]->endCalls);
                    $context->set($key, $value);
                });
            // Substitute only the writer port to count calls; resolve every other
            // mandatory dependency from the actual source or compiled container.
            $middleware = new ContentNegotiationMiddleware(
                $services->get(ContentNegotiationPolicy::class),
                $writer,
                $services->get(TracerPortInterface::class),
                $services->get(MeterPortInterface::class),
                $fixture->logger(),
                true,
                true,
                true,
            );
            $request = $fixture->request('GET', self::PATH, '_format=html');
            $response = $fixture->factories()->createResponse(202)
                ->withHeader('Content-Type', 'text/plain')
                ->withHeader('Vary', 'Origin')
                ->withBody($fixture->factories()->stream('unchanged response'));
            $headers = $response->getHeaders();
            $body = $response->getBody();
            $mutations = $fixture->factories()->mutations;
            $handler = $this->createMock(RequestHandlerInterface::class);
            $handler->expects(self::once())->method('handle')->with(self::identicalTo($request))
                ->willReturnCallback(static function () use ($fixture, $context, $response): ResponseInterface {
                    self::assertSame([ContextKeys::HTTP_RESPONSE_FORMAT => 'html'], $context->all());
                    self::assertObservations($fixture, ['html']);

                    return $response;
                });
            self::assertSame($response, $middleware->process($request, $handler));
            self::assertSame($headers, $response->getHeaders());
            self::assertSame('text/plain', $response->getHeaderLine('Content-Type'));
            self::assertSame('Origin', $response->getHeaderLine('Vary'));
            self::assertSame(202, $response->getStatusCode());
            self::assertSame($body, $response->getBody());
            self::assertSame('unchanged response', (string) $body);
            self::assertSame($mutations, $fixture->factories()->mutations);
            self::assertSame([], $fixture->requestProbe->methodReplacements);
            self::assertObservations($fixture, ['html']);
            self::assertSame([ContextKeys::HTTP_RESPONSE_FORMAT => 'html'], $context->all());
            self::assertSame([], $fixture->runtime()->begins);
            self::assertSame([], $fixture->runtime()->completions);
        } finally {
            $fixture->container->get(ContextStore::class)->reset();
            $fixture->close();
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testDisabledResolvedMiddlewareNeverWritesOrInspectsRequest(string $mode): void
    {
        $fixture = $this->boot($mode, ['negotiation' => ['enabled' => false, 'strict_accept' => true]]);
        try {
            $services = $fixture->container;
            $writer = $this->createMock(ContextWriterInterface::class);
            $writer->expects(self::never())->method('set');
            $writer->expects(self::never())->method('remove');
            $middleware = new ContentNegotiationMiddleware(
                $services->get(ContentNegotiationPolicy::class),
                $writer,
                $services->get(TracerPortInterface::class),
                $services->get(MeterPortInterface::class),
                $fixture->logger(),
                true,
                true,
                true,
            );
            $request = $this->createMock(ServerRequestInterface::class);
            foreach (new \ReflectionClass(ServerRequestInterface::class)->getMethods() as $method) {
                $request->expects(self::never())->method($method->getName());
            }
            $response = $this->createStub(ResponseInterface::class);
            foreach ([$services->get(ContentNegotiationMiddleware::class), $middleware] as $resolved) {
                $handler = $this->createMock(RequestHandlerInterface::class);
                $handler->expects(self::once())->method('handle')->with(self::identicalTo($request))->willReturn(
                    $response,
                );
                self::assertSame($response, $resolved->process($request, $handler));
            }
            self::assertObservations($fixture, []);
            self::assertLifecycle($fixture, 0);
        } finally {
            $fixture->close();
        }
    }

    #[DataProvider('admissionCases')]
    public function testEarlierAdmissionPreventsNegotiationExecution(string $mode, string $scenario, int $status): void
    {
        $overrides = match ($scenario) {
            'preflight', 'cors-blocked' => [
                'cors' => [
                    'enabled' => true,
                    'allowed_origins' => [self::ORIGIN],
                    'allowed_methods' => ['POST', 'PATCH'],
                ],
            ],
            'maintenance' => ['maintenance' => ['enabled' => true]],
            'host' => ['hosts' => ['enabled' => true, 'allowed' => ['allowed.example.test']]],
            'redirect' => [
                'https_redirect' => [
                    'enabled' => true,
                    'allow_methods' => ['POST'],
                    'target_authority' => 'secure.example.test',
                ],
            ],
            'oversized' => ['request' => ['max_body_bytes' => 4]],
            'invalid-override' => ['method_override' => ['enabled' => true]],
        };
        $fixture = $this->boot($mode, [
            'negotiation' => ['enabled' => true, 'strict_accept' => true],
            ...$overrides,
        ]);
        try {
            if ($scenario === 'maintenance') {
                $fixture->maintenance()->enable(null);
            }
            $headers = ['Accept' => ['application/xml']];
            if ($scenario === 'preflight') {
                $headers['Origin'] = [self::ORIGIN];
                $headers['Access-Control-Request-Method'] = ['POST'];
            } elseif ($scenario === 'cors-blocked') {
                $headers['Origin'] = ['https://blocked.example.test'];
            } elseif ($scenario === 'oversized') {
                $headers['Content-Length'] = ['6'];
            } elseif ($scenario === 'invalid-override') {
                $headers['X-Http-Method-Override'] = ['GET'];
            }
            $request = $fixture->request(
                $scenario === 'preflight' ? 'OPTIONS' : 'POST',
                self::PATH,
                '_format=unsupported',
                $headers,
                body: $fixture->factories()->stream($scenario === 'oversized' ? 'abcdef' : ''),
            );
            $response = $fixture->kernel()->handle($request);
            self::assertSame($status, $response->getStatusCode());
            if ($scenario === 'preflight') {
                self::assertSame(self::ORIGIN, $response->getHeaderLine('Access-Control-Allow-Origin'));
            } elseif ($scenario === 'redirect') {
                self::assertSame(
                    'https://secure.example.test' . self::PATH . '?_format=unsupported',
                    $response->getHeaderLine('Location'),
                );
            }
            self::assertSame([], $fixture->recordingRouter()->matches);
            self::assertSame([], $fixture->recordingRouter()->allowedMethodsCalls);
            self::assertSame([], $fixture->recordingAction()->requests);
            self::assertSame([], $fixture->recordingAction()->responseFormats);
            self::assertSame([], $fixture->requestProbe->methodReplacements);
            self::assertObservations($fixture, []);
            self::assertLifecycle($fixture, 1);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function admissionCases(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach (
                [
                    'maintenance' => 503,
                    'host' => 400,
                    'redirect' => 308,
                    'preflight' => 204,
                    'cors-blocked' => 403,
                    'oversized' => 413,
                    'invalid-override' => 400,
                ] as $scenario => $status
            ) {
                yield $mode . '-' . $scenario => [$mode, $scenario, $status];
            }
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testDownstreamThrowableDoesNotChangeCompletedSelection(string $mode): void
    {
        $fixture = $this->boot($mode);
        try {
            $request = $fixture->request('GET', self::PATH, '_format=html');
            $middleware = $fixture->container->get(ContentNegotiationMiddleware::class);
            $primary = new \RuntimeException('private-downstream-failure');
            $handler = $this->createMock(RequestHandlerInterface::class);
            $handler->expects(self::once())->method('handle')->with(self::identicalTo($request))
                ->willReturnCallback(static function () use ($fixture, $primary): never {
                    self::assertObservations($fixture, ['html']);
                    self::assertSame(
                        'html',
                        $fixture->container->get(ContextAccessorInterface::class)->get(
                            ContextKeys::HTTP_RESPONSE_FORMAT,
                        ),
                    );

                    throw $primary;
                });
            try {
                $middleware->process($request, $handler);
                self::fail('The downstream Throwable must escape unchanged.');
            } catch (\RuntimeException $actual) {
                self::assertSame($primary, $actual);
            }
            self::assertObservations($fixture, ['html']);
            self::assertSame([], $fixture->runtime()->begins);
            self::assertSame([], $fixture->runtime()->completions);
        } finally {
            $fixture->container->get(ContextStore::class)->reset();
            $fixture->close();
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testFixedTerminalResponseDoesNotBecomeNegotiatedRepresentation(string $mode): void
    {
        $fixture = $this->boot($mode, options: ['httpApp' => false]);
        try {
            $response = $fixture->kernel()->handle($fixture->request('GET', '/_alive', '_format=html'));
            self::assertSame(200, $response->getStatusCode());
            self::assertSame('text/plain; charset=utf-8', $response->getHeaderLine('Content-Type'));
            self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
            self::assertSame('ALIVE', (string) $response->getBody());
            self::assertSame([
                ['http.system_endpoint_total', 1, ['operation' => 'alive', 'status' => 200, 'outcome' => 'served']],
            ], $fixture->recordingMeter()->incrementsFor('http.system_endpoint_total'));
            self::assertObservations($fixture, ['html']);
            self::assertLifecycle($fixture, 1);
        } finally {
            $fixture->close();
        }
    }

    #[DataProvider('observationToggles')]
    public function testObservabilityTogglesAreIndependent(
        string $mode,
        bool $tracing,
        bool $metrics,
        bool $logging,
    ): void {
        $fixture = $this->boot($mode, [
            'negotiation' => ['enabled' => true, 'strict_accept' => true],
            'tracing' => ['enabled' => $tracing],
            'metrics' => ['enabled' => $metrics],
            'access_log' => ['enabled' => $logging],
        ]);
        try {
            $kernel = $fixture->kernel();
            self::assertSame(
                200,
                $kernel->handle($fixture->request('GET', self::PATH, '_format=html'))->getStatusCode(),
            );
            self::assertAction($fixture, 'GET', 'html');
            self::assertSame(
                406,
                $kernel->handle(
                    $fixture->request('GET', self::PATH, headers: ['Accept' => ['application/xml']]),
                )->getStatusCode(),
            );
            self::assertAction($fixture, 'GET', 'html');
            self::assertSpans($fixture, $tracing ? ['html', 'not_acceptable'] : []);
            self::assertSame(
                $metrics ? [[self::SELECTED, 1, ['outcome' => 'html']]] : [],
                $fixture->recordingMeter()->incrementsFor(self::SELECTED),
            );
            self::assertSame(
                $metrics ? [[self::REJECTED, 1, ['status' => 406, 'outcome' => 'not_acceptable']]] : [],
                $fixture->recordingMeter()->incrementsFor(self::REJECTED),
            );
            self::assertSame(
                $logging ? [['warning', self::WARNING, ['status' => 406, 'outcome' => 'not_acceptable']]] : [],
                $fixture->logger()->recordsFor(self::WARNING),
            );
            self::assertLifecycle($fixture, 2);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, bool, bool}> */
    public static function observationToggles(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach ([false, true] as $tracing) {
                foreach ([false, true] as $metrics) {
                    foreach ([false, true] as $logging) {
                        yield \sprintf('%s-tracing-%d-metrics-%d-logging-%d', $mode, $tracing, $metrics, $logging) => [
                            $mode,
                            $tracing,
                            $metrics,
                            $logging,
                        ];
                    }
                }
            }
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testCanonicalNoopBindingsDoNotChangeSuccessfulSelection(string $mode): void
    {
        $fixture = $this->boot($mode, options: ['recordTracer' => false, 'recordMeter' => false]);
        try {
            self::assertInstanceOf(NoopTracer::class, $fixture->container->get(TracerPortInterface::class));
            self::assertInstanceOf(NoopMeter::class, $fixture->meter());
            self::assertSame(
                200,
                $fixture->kernel()->handle($fixture->request('GET', self::PATH, '_format=html'))->getStatusCode(),
            );
            self::assertAction($fixture, 'GET', 'html');
            self::assertSame([], $fixture->logger()->recordsFor(self::WARNING));
            self::assertLifecycle($fixture, 1);

            // The fixture records logger calls by design. Exercise the
            // canonical no-op logger as well, without changing those bindings.
            $context = $fixture->container->get(ContextStore::class);
            $middleware = new ContentNegotiationMiddleware(
                $fixture->container->get(ContentNegotiationPolicy::class),
                $fixture->container->get(ContextWriterInterface::class),
                $fixture->container->get(TracerPortInterface::class),
                $fixture->meter(),
                new NoopLogger(),
                true,
                true,
                true,
            );
            $request = $fixture->request('GET', self::PATH, '_format=html');
            $response = $this->createStub(ResponseInterface::class);
            $handler = $this->createMock(RequestHandlerInterface::class);
            $handler->expects(self::once())->method('handle')->with(self::identicalTo($request))
                ->willReturnCallback(static function () use ($context, $response): ResponseInterface {
                    self::assertSame('html', $context->get(ContextKeys::HTTP_RESPONSE_FORMAT));

                    return $response;
                });
            self::assertSame($response, $middleware->process($request, $handler));
            self::assertSame('html', $context->get(ContextKeys::HTTP_RESPONSE_FORMAT));
            self::assertCount(1, $fixture->runtime()->begins);
            self::assertCount(1, $fixture->runtime()->completions);
        } finally {
            $fixture->container->get(ContextStore::class)->reset();
            $fixture->close();
        }
    }

    #[DataProvider('observationFailures')]
    public function testIndependentObservabilityFailuresDoNotReplaceSelection(string $mode, string $failure): void
    {
        $fixture = $this->boot($mode, options: [$failure => true]);
        try {
            self::assertSame(
                200,
                $fixture->kernel()->handle($fixture->request('GET', self::PATH, '_format=html'))->getStatusCode(),
            );
            self::assertAction($fixture, 'GET', 'html');
            self::assertSpans($fixture, ['html'], $failure);
            self::assertSame(
                [[self::SELECTED, 1, ['outcome' => 'html']]],
                $fixture->recordingMeter()->incrementsFor(self::SELECTED),
            );
            self::assertSame([], $fixture->recordingMeter()->incrementsFor(self::REJECTED));
            self::assertSame([], $fixture->logger()->recordsFor(self::WARNING));
            self::assertLifecycle($fixture, 1);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function observationFailures(): iterable
    {
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach (
                [
                    'throwSpanStart',
                    'throwSpanAttribute',
                    'throwSpanEnd',
                    'throwMeter',
                    'throwLogger',
                ] as $failure
            ) {
                yield $mode . '-' . $failure => [$mode, $failure];
            }
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testRealKernelResetClearsSelectedFormatBetweenConsecutiveUnitOfWorkExecutions(string $mode): void
    {
        $fixture = $this->boot($mode);
        try {
            $services = $fixture->container;
            $context = $services->get(ContextStore::class);
            $productionTags = $services->get(TagRegistry::class);
            self::assertContains(
                ContextStore::class,
                \array_map(
                    static fn ($entry): string => $entry->id(),
                    $productionTags->all(ReservedTags::KERNEL_RESET),
                ),
            );
            foreach (
                [
                    ReservedTags::KERNEL_RESET,
                    ReservedTags::KERNEL_STATEFUL,
                    ReservedTags::KERNEL_HOOK_AFTER_UOW,
                ] as $tag
            ) {
                foreach ($productionTags->all($tag) as $entry) {
                    self::assertNotContains(
                        $entry->id(),
                        [ContentNegotiationPolicy::class, ContentNegotiationMiddleware::class],
                    );
                }
            }

            $events = [];
            $probe = new class ($context, static function (array $event) use (&$events): void {
                $events[] = $event;
            }) implements AfterUowHookInterface, ResetInterface {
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
                    TestCase::assertTrue($this->context->has(ContextKeys::HTTP_RESPONSE_FORMAT));
                    ($this->record)([$result['outcome'], $this->context->get(ContextKeys::HTTP_RESPONSE_FORMAT)]);
                }

                public function reset(): void
                {
                    TestCase::assertTrue($this->context->has(ContextKeys::UOW_ID));
                    ($this->record)(['reset', $this->context->get(ContextKeys::HTTP_RESPONSE_FORMAT)]);
                }
            };
            $container = $this->createStub(ContainerInterface::class);
            $container->method('has')->willReturnCallback(
                static fn (string $id): bool => \in_array(
                    $id,
                    ['App\\NegotiationLifecycleProbe', ContextStore::class],
                    true,
                ),
            );
            $container->method('get')->willReturnCallback(static fn (string $id): object => match ($id) {
                'App\\NegotiationLifecycleProbe' => $probe,
                ContextStore::class => $context,
                default => throw new \LogicException('unexpected-test-service'),
            });
            $tags = new TagRegistry();
            $tags->add(ReservedTags::KERNEL_HOOK_AFTER_UOW, 'App\\NegotiationLifecycleProbe');
            $tags->add(ReservedTags::KERNEL_RESET, 'App\\NegotiationLifecycleProbe', 100);
            $tags->add(ReservedTags::KERNEL_RESET, ContextStore::class);
            $ids = $this->createStub(IdGeneratorInterface::class);
            $ids->method('generate')->willReturnOnConsecutiveCalls(
                SystemEndpointRuntimeFixture::CORRELATION_ID,
                '01ARZ3NDEKTSV4RRFFQ69G5FAW',
                '01ARZ3NDEKTSV4RRFFQ69G5FAX',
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
            $kernel = new HttpKernel(
                $runtime,
                $services->get(Stopwatch::class),
                $services->get(Pipeline::class),
                $services->get(HttpResponseFinalizer::class),
                $services->get(HttpRequestMetricsRecorder::class),
                $services->get(HttpAccessLogWriter::class),
                $services->get(HttpRequestSpanRecorder::class),
                $services->get(RequestIdPolicy::class),
                $services->get(CorsPolicy::class),
            );
            $expectedEvents = [];
            foreach (['html', 'json', 'html'] as $format) {
                self::assertSame([], $context->all());
                self::assertSame(
                    200,
                    $kernel->handle($fixture->request('GET', self::PATH, '_format=' . $format))->getStatusCode(),
                );
                self::assertSame([], $context->all());
                $expectedEvents[] = ['success', $format];
                $expectedEvents[] = ['reset', $format];
                self::assertSame($expectedEvents, $events);
            }
            self::assertSame([
                ['present' => true, 'value' => 'html'],
                ['present' => true, 'value' => 'json'],
                ['present' => true, 'value' => 'html'],
            ], $fixture->recordingAction()->responseFormats);
            self::assertCount(3, $fixture->recordingRouter()->matches);
            self::assertObservations($fixture, ['html', 'json', 'html']);
            self::assertSame([], $fixture->runtime()->begins);
            self::assertSame([], $fixture->runtime()->completions);
        } finally {
            $fixture->close();
        }
    }

    private function boot(string $mode, array $http = [], array $options = []): SystemEndpointRuntimeFixture
    {
        return SystemEndpointRuntimeFixture::boot($mode, fn (string $class): object => $this->createStub($class), [
            'httpApp' => true,
            'recordTracer' => true,
            'recordMeter' => true,
            ...$options,
            'http' => [
                'negotiation' => ['enabled' => true],
                'tracing' => ['enabled' => true],
                'metrics' => ['enabled' => true],
                'access_log' => ['enabled' => true],
                ...$http,
            ],
        ]);
    }

    /** @return list<class-string> */
    private static function middlewareIds(SystemEndpointRuntimeFixture $fixture): array
    {
        $middleware = new \ReflectionProperty(Pipeline::class, 'middleware')->getValue(
            $fixture->container->get(Pipeline::class),
        );

        return \array_map(static fn (object $entry): string => $entry::class, $middleware);
    }

    private static function assertOrdered(array $ids, array $ordered): void
    {
        $previous = -1;
        foreach ($ordered as $id) {
            $index = \array_search($id, $ids, true);
            self::assertIsInt($index);
            self::assertGreaterThan($previous, $index);
            $previous = $index;
        }
    }

    private static function assertAction(SystemEndpointRuntimeFixture $fixture, string $method, ?string $format): void
    {
        self::assertSame([[$method, self::PATH, 'example.test']], $fixture->recordingRouter()->matches);
        self::assertSame([], $fixture->recordingRouter()->allowedMethodsCalls);
        self::assertCount(1, $fixture->recordingAction()->requests);
        self::assertSame($method, $fixture->recordingAction()->requests[0]->getMethod());
        self::assertSame(
            [['present' => $format !== null, 'value' => $format]],
            $fixture->recordingAction()->responseFormats,
        );
    }

    /** @param list<string> $outcomes */
    private static function assertSpans(
        SystemEndpointRuntimeFixture $fixture,
        array $outcomes,
        ?string $failure = null,
    ): void {
        $tracer = $fixture->recordingTracer();
        self::assertSame(\array_fill(0, \count($outcomes), [self::SPAN, []]), $tracer->startsFor(self::SPAN));
        $spans = $tracer->spansFor(self::SPAN);
        if ($failure === 'throwSpanStart') {
            self::assertSame([], $spans);
        } else {
            self::assertCount(\count($outcomes), $spans);
            foreach ($spans as $index => $span) {
                self::assertSame([['outcome', $outcomes[$index]]], $span->attributeUpdates);
                self::assertSame(
                    $failure === 'throwSpanAttribute' ? [] : ['outcome' => $outcomes[$index]],
                    $span->attributes,
                );
                self::assertSame([], $span->events);
                self::assertSame(0, $span->exceptionCalls);
                self::assertSame(1, $span->endCalls);
            }
        }
        self::assertNull($tracer->currentSpan());
    }

    /** @param list<string> $formats */
    private static function assertObservations(SystemEndpointRuntimeFixture $fixture, array $formats): void
    {
        self::assertSpans($fixture, $formats);
        self::assertSame(
            \array_map(static fn (string $format): array => [self::SELECTED, 1, ['outcome' => $format]], $formats),
            $fixture->recordingMeter()->incrementsFor(self::SELECTED),
        );
        self::assertSame([], $fixture->recordingMeter()->incrementsFor(self::REJECTED));
        self::assertSame([], $fixture->logger()->recordsFor(self::WARNING));
    }

    private static function assertLifecycle(SystemEndpointRuntimeFixture $fixture, int $count): void
    {
        self::assertCount($count, $fixture->runtime()->begins);
        self::assertCount($count, $fixture->runtime()->completions);
        self::assertSame([], $fixture->container->get(ContextStore::class)->all());
    }
}
