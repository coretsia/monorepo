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

use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Observability\Tracing\NoopTracer;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Platform\Http\MethodOverride\MethodOverridePolicy;
use Coretsia\Platform\Http\Middleware\FormBodyParserMiddleware;
use Coretsia\Platform\Http\Middleware\JsonBodyParserMiddleware;
use Coretsia\Platform\Http\Middleware\MethodOverrideMiddleware;
use Coretsia\Platform\Http\Middleware\Pipeline;
use Coretsia\Platform\Http\Middleware\RequestBodySizeLimitMiddleware;
use Coretsia\Platform\Http\Tests\Support\SystemEndpointRecordingRouter;
use Coretsia\Platform\Http\Tests\Support\SystemEndpointRuntimeFixture;
use Coretsia\Platform\HttpApp\Middleware\ActionDispatchMiddleware;
use Coretsia\Platform\HttpApp\Middleware\RouterMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Message\UriInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class MethodOverrideAppliesBeforeRoutingTest extends TestCase
{
    private const string PATH = SystemEndpointRecordingRouter::PATH;
    private const string ORIGIN = 'https://client.example.test';
    private const string SPAN = 'http.method_override';
    private const string APPLIED = 'http.method_override.applied_total';
    private const string INVALID = 'http.method_override.invalid_total';
    private const string WARNING = 'http.method_override.invalid';

    #[DataProvider('disabledParticipation')]
    public function testDisabledTaggedAndManuallyAppendedParticipation(string $mode, bool $manual): void
    {
        $fixture = $this->boot($mode, [
            'method_override' => ['enabled' => false, 'allow_from_query' => true],
            'middleware' => ['system_pre' => $manual ? [MethodOverrideMiddleware::class] : []],
        ]);

        try {
            $ids = self::middlewareIds($fixture);
            self::assertSame($manual ? 1 : 0, \count(\array_keys($ids, MethodOverrideMiddleware::class, true)));
            $request = $fixture->request(
                'POST',
                self::PATH,
                '_method=PUT&_method=DELETE',
                ['X-Http-Method-Override' => ['GET', 'PATCH']],
            );
            $response = $fixture->kernel()->handle($request);

            self::assertSame(200, $response->getStatusCode());
            self::assertSame('POST', $request->getMethod());
            self::assertSame([], $fixture->requestProbe->methodReplacements);
            self::assertMatched($fixture, ['POST']);
            self::assertNoDecisionObservations($fixture);
            self::assertLifecycle($fixture, 1);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool}> */
    public static function disabledParticipation(): iterable
    {
        foreach (['source', 'compiled'] as $mode) {
            yield $mode . '-tagged-disabled' => [$mode, false];
            yield $mode . '-manual-disabled' => [$mode, true];
        }
    }

    #[DataProvider('successfulOverrides')]
    public function testOverrideReachesActualRouterAndActionWithImmutableRequestFields(
        string $mode,
        string $source,
        string $parser,
    ): void {
        $fixture = $this->boot($mode, [
            'method_override' => [
                'enabled' => true,
                'allow_from_headers' => $source === 'header',
                'allow_from_query' => $source === 'query',
            ],
            'request' => [
                'json' => ['enabled' => $parser !== 'none'],
                'form' => ['enabled' => $parser !== 'none'],
            ],
        ]);

        try {
            $ids = self::middlewareIds($fixture);
            self::assertBefore($ids, RequestBodySizeLimitMiddleware::class, MethodOverrideMiddleware::class);
            self::assertBefore($ids, MethodOverrideMiddleware::class, RouterMiddleware::class);
            self::assertBefore($ids, RouterMiddleware::class, ActionDispatchMiddleware::class);
            if ($parser !== 'none') {
                self::assertBefore($ids, MethodOverrideMiddleware::class, JsonBodyParserMiddleware::class);
                self::assertBefore($ids, JsonBodyParserMiddleware::class, FormBodyParserMiddleware::class);
                self::assertBefore($ids, FormBodyParserMiddleware::class, RouterMiddleware::class);
            }

            $originalParsed = ['existing' => 'parsed', '_method' => 'DELETE'];
            [$contentType, $content, $expectedParsed] = match ($parser) {
                'none' => ['application/octet-stream', "raw\0body", $originalParsed],
                'json' => [
                    'application/json',
                    '{"name":"value","_method":"DELETE"}',
                    ['name' => 'value', '_method' => 'DELETE'],
                ],
                'form' => [
                    'application/x-www-form-urlencoded',
                    'name=hello+world&_method=DELETE',
                    ['name' => 'hello world', '_method' => 'DELETE'],
                ],
            };
            $query = $source === 'query' ? '%5Fmethod=pAtCh&other=%2F' : '_method=GET&_method=DELETE';
            $headers = [
                'X-Http-Method-Override' => $source === 'header' ? ['pAtCh'] : ['GET', 'DELETE'],
                'Content-Type' => [$contentType],
                'Content-Length' => [(string) \strlen($content)],
                'X-Test' => ['kept'],
                'Cookie' => ['session=test'],
            ];
            $requestTarget = self::PATH . '?' . $query;
            $queryParams = ['_method' => 'DELETE', 'other' => '/'];
            $cookies = ['session' => 'test'];
            $uploads = ['file' => $this->createStub(UploadedFileInterface::class)];
            $serverParams = ['REMOTE_ADDR' => '192.0.2.10', 'SERVER_NAME' => 'example.test'];
            $attribute = new \stdClass();
            $body = $fixture->factories()->stream($content);
            $body->seek(1);
            $request = $fixture->request(
                'POST',
                self::PATH,
                $query,
                $headers,
                serverParams: $serverParams,
                attributes: ['test.attribute' => $attribute],
                body: $body,
                parsedBody: $originalParsed,
                requestTarget: $requestTarget,
                queryParams: $queryParams,
                cookieParams: $cookies,
                uploadedFiles: $uploads,
            );
            $uri = $request->getUri();

            $response = $fixture->kernel()->handle($request);

            self::assertSame(200, $response->getStatusCode());
            self::assertSame(
                ['method' => 'PATCH'],
                \json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR),
            );
            self::assertSame([['POST', 'PATCH']], $fixture->requestProbe->methodReplacements);
            self::assertMatched($fixture, ['PATCH']);
            $effective = $fixture->recordingAction()->requests[0];
            self::assertNotSame($request, $effective);
            self::assertSame('POST', $request->getMethod());
            self::assertSame($originalParsed, $request->getParsedBody());
            self::assertSame(['test.attribute' => $attribute], $request->getAttributes());

            foreach ([$request, $effective] as $snapshot) {
                self::assertSame($uri, $snapshot->getUri());
                self::assertSame($query, $snapshot->getUri()->getQuery());
                self::assertSame($requestTarget, $snapshot->getRequestTarget());
                self::assertSame($queryParams, $snapshot->getQueryParams());
                self::assertSame($request->getHeaders(), $snapshot->getHeaders());
                self::assertSame($headers['X-Http-Method-Override'], $snapshot->getHeader('X-Http-Method-Override'));
                self::assertSame($cookies, $snapshot->getCookieParams());
                self::assertSame($uploads, $snapshot->getUploadedFiles());
                self::assertSame($serverParams, $snapshot->getServerParams());
                self::assertSame($attribute, $snapshot->getAttribute('test.attribute'));
                self::assertSame($body, $snapshot->getBody());
                self::assertSame($content, (string) $snapshot->getBody());
            }
            self::assertSame(1, $body->tell());
            self::assertSame($expectedParsed, $effective->getParsedBody());
            self::assertDecisionSpans($fixture, ['applied']);
            self::assertAppliedCounters($fixture, 1);
            self::assertTransportCompletion($fixture, 1);
            self::assertLifecycle($fixture, 1);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function successfulOverrides(): iterable
    {
        foreach (['source', 'compiled'] as $mode) {
            foreach (['header', 'query'] as $source) {
                foreach (['none', 'json', 'form'] as $parser) {
                    yield $mode . '-' . $source . '-' . $parser => [$mode, $source, $parser];
                }
            }
        }
    }

    #[DataProvider('earlierAdmissions')]
    public function testEarlierAdmissionPreventsMethodOverrideExecution(
        string $mode,
        string $scenario,
        int $status,
    ): void {
        $overrides = match ($scenario) {
            'preflight', 'cors-blocked' => [
                'cors' => [
                    'enabled' => true,
                    'allowed_origins' => [self::ORIGIN],
                    'allowed_methods' => ['POST', 'PATCH'],
                ],
            ],
            'maintenance' => ['maintenance' => ['enabled' => true]],
            'redirect' => [
                'https_redirect' => [
                    'enabled' => true,
                    'allow_methods' => ['POST'],
                    'target_authority' => 'secure.example.test',
                ],
            ],
            'oversized' => ['request' => ['max_body_bytes' => 4]],
        };
        $fixture = $this->boot($mode, [
            'method_override' => ['enabled' => true, 'allow_from_query' => true],
            ...$overrides,
        ]);

        try {
            if ($scenario === 'maintenance') {
                $fixture->maintenance()->enable(null);
            }
            $headers = ['X-Http-Method-Override' => ['GET', 'DELETE']];
            if ($scenario === 'preflight') {
                $headers['Origin'] = [self::ORIGIN];
                $headers['Access-Control-Request-Method'] = ['POST'];
            } elseif ($scenario === 'cors-blocked') {
                $headers['Origin'] = ['https://blocked.example.test'];
            } elseif ($scenario === 'oversized') {
                $headers['Content-Length'] = ['6'];
            }
            $request = $fixture->request(
                $scenario === 'preflight' ? 'OPTIONS' : 'POST',
                self::PATH,
                '_method=GET',
                $headers,
                body: $fixture->factories()->stream($scenario === 'oversized' ? 'abcdef' : ''),
            );

            $response = $fixture->kernel()->handle($request);

            self::assertSame($status, $response->getStatusCode());
            if ($scenario === 'redirect') {
                self::assertSame(
                    ['https://secure.example.test' . self::PATH . '?_method=GET'],
                    $response->getHeader('Location')
                );
            }
            if ($scenario === 'preflight') {
                self::assertSame([self::ORIGIN], $response->getHeader('Access-Control-Allow-Origin'));
            }
            self::assertSame([], $fixture->requestProbe->methodReplacements);
            self::assertMatched($fixture, []);
            self::assertNoDecisionObservations($fixture);
            self::assertLifecycle($fixture, 1);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function earlierAdmissions(): iterable
    {
        foreach (['source', 'compiled'] as $mode) {
            foreach (
                [
                    'preflight' => 204,
                    'cors-blocked' => 403,
                    'maintenance' => 503,
                    'redirect' => 308,
                    'oversized' => 413,
                ] as $scenario => $status
            ) {
                yield $mode . '-' . $scenario => [$mode, $scenario, $status];
            }
        }
    }

    #[DataProvider('corsAdmissionCases')]
    public function testOverridePreservesSharedCorsTargetAdmission(
        string $mode,
        bool $originPresent,
        bool $targetAdmitted,
    ): void {
        $fixture = $this->boot($mode, [
            'method_override' => ['enabled' => true],
            'cors' => [
                'enabled' => true,
                'allowed_origins' => [self::ORIGIN],
                'allowed_methods' => $targetAdmitted ? ['POST', 'PATCH'] : ['POST'],
            ],
        ]);

        try {
            $headers = ['X-Http-Method-Override' => ['PATCH']];
            if ($originPresent) {
                $headers['Origin'] = [self::ORIGIN];
            }
            $request = $fixture->request('POST', self::PATH, headers: $headers);
            $accepted = !$originPresent || $targetAdmitted;

            $response = $fixture->kernel()->handle($request);

            self::assertAdmissionResult($fixture, $response, $accepted);
            if ($originPresent) {
                self::assertSame([self::ORIGIN], $response->getHeader('Access-Control-Allow-Origin'));
            }
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, bool}> */
    public static function corsAdmissionCases(): iterable
    {
        foreach (['source', 'compiled'] as $mode) {
            yield $mode . '-target-admitted' => [$mode, true, true];
            yield $mode . '-target-blocked' => [$mode, true, false];
            yield $mode . '-no-origin' => [$mode, false, false];
        }
    }

    #[DataProvider('redirectAdmissionCases')]
    public function testOverridePreservesHttpsRedirectPolicyUsingEffectiveScheme(
        string $mode,
        string $directScheme,
        bool $proxyEnabled,
        string $peer,
        ?string $forwardedScheme,
        bool $redirectsTarget,
        bool $accepted,
    ): void {
        $fixture = $this->boot($mode, [
            'method_override' => ['enabled' => true],
            'proxy' => ['enabled' => $proxyEnabled, 'trusted_proxies' => ['10.0.0.1']],
            'https_redirect' => [
                'enabled' => true,
                'allow_methods' => $redirectsTarget ? ['PATCH'] : ['GET', 'HEAD'],
                'target_authority' => 'secure.example.test',
            ],
        ]);

        try {
            $headers = ['X-Http-Method-Override' => ['PATCH']];
            if ($forwardedScheme !== null) {
                $headers['X-Forwarded-For'] = ['192.0.2.7'];
                $headers['X-Forwarded-Proto'] = [$forwardedScheme];
            }
            $uri = $this->createStub(UriInterface::class);
            $uri->method('getScheme')->willReturn($directScheme);
            $uri->method('getPath')->willReturn(self::PATH);
            $uri->method('getHost')->willReturn('example.test');
            $uri->method('getAuthority')->willReturn('example.test');
            $uri->method('getQuery')->willReturn('');
            $request = $fixture->request(
                'POST',
                self::PATH,
                headers: $headers,
                serverParams: ['REMOTE_ADDR' => $peer],
                requestUri: $uri,
            );

            $response = $fixture->kernel()->handle($request);

            self::assertAdmissionResult($fixture, $response, $accepted);
            self::assertSame([], $response->getHeader('Location'));
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, string, bool, string, ?string, bool, bool}> */
    public static function redirectAdmissionCases(): iterable
    {
        foreach (['source', 'compiled'] as $mode) {
            yield $mode . '-direct-http' => [$mode, 'http', false, '10.0.0.1', null, true, false];
            yield $mode . '-direct-https' => [$mode, 'https', false, '10.0.0.1', null, true, true];
            yield $mode . '-trusted-https' => [$mode, 'http', true, '10.0.0.1', 'https', true, true];
            yield $mode . '-trusted-http' => [$mode, 'https', true, '10.0.0.1', 'http', true, false];
            yield $mode . '-untrusted-https' => [$mode, 'http', true, '10.0.0.2', 'https', true, false];
            yield $mode . '-proxy-disabled' => [$mode, 'http', false, '10.0.0.1', 'https', true, false];
            yield $mode . '-target-not-redirectable' => [$mode, 'http', true, '10.0.0.1', 'http', false, true];
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testSharedMiddlewareKeepsNoDecisionStateAcrossConsecutiveRequests(string $mode): void
    {
        $fixture = $this->boot($mode, ['method_override' => ['enabled' => true]]);

        try {
            $kernel = $fixture->kernel();
            $first = $fixture->request('POST', self::PATH, headers: ['X-Http-Method-Override' => ['DELETE']]);
            $second = $fixture->request('POST', self::PATH);
            self::assertSame(200, $kernel->handle($first)->getStatusCode());
            self::assertSame([], $fixture->container->get(ContextStore::class)->all());
            self::assertSame(200, $kernel->handle($second)->getStatusCode());

            self::assertSame('POST', $first->getMethod());
            self::assertSame('POST', $second->getMethod());
            self::assertSame([['POST', 'DELETE']], $fixture->requestProbe->methodReplacements);
            self::assertMatched($fixture, ['DELETE', 'POST']);
            self::assertNotSame(
                $fixture->recordingAction()->requests[0],
                $fixture->recordingAction()->requests[1],
            );
            self::assertDecisionSpans($fixture, ['applied', 'skipped']);
            self::assertAppliedCounters($fixture, 1);
            self::assertTransportCompletion($fixture, 2);
            self::assertLifecycle($fixture, 2);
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
            'method_override' => ['enabled' => true],
            'tracing' => ['enabled' => $tracing],
            'metrics' => ['enabled' => $metrics],
            'access_log' => ['enabled' => $logging],
        ]);

        try {
            $kernel = $fixture->kernel();
            self::assertSame(
                200,
                $kernel->handle(
                    $fixture->request(
                        'POST',
                        self::PATH,
                        headers: ['X-Http-Method-Override' => ['PUT']],
                    ),
                )->getStatusCode(),
            );
            self::assertSame(200, $kernel->handle($fixture->request('POST', self::PATH))->getStatusCode());
            self::assertSame(
                400,
                $kernel->handle(
                    $fixture->request(
                        'POST',
                        self::PATH,
                        headers: ['X-Http-Method-Override' => ['GET']],
                    ),
                )->getStatusCode(),
            );

            self::assertMatched($fixture, ['PUT', 'POST']);
            self::assertDecisionSpans($fixture, $tracing ? ['applied', 'skipped', 'invalid'] : []);
            self::assertSame(
                $metrics ? [[self::APPLIED, 1, ['outcome' => 'applied']]] : [],
                $fixture->recordingMeter()->incrementsFor(self::APPLIED),
            );
            self::assertSame(
                $metrics ? [[self::INVALID, 1, ['status' => 400, 'outcome' => 'invalid']]] : [],
                $fixture->recordingMeter()->incrementsFor(self::INVALID),
            );
            self::assertSame(
                $logging ? [['warning', self::WARNING, ['status' => 400, 'outcome' => 'invalid']]] : [],
                $fixture->logger()->recordsFor(self::WARNING),
            );
            self::assertLifecycle($fixture, 3);
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, bool, bool}> */
    public static function observationToggles(): iterable
    {
        foreach (['source', 'compiled'] as $mode) {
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
    public function testCanonicalNoopBindingsDoNotChangeOverrideDecision(string $mode): void
    {
        $fixture = $this->boot(
            $mode,
            ['method_override' => ['enabled' => true]],
            ['recordTracer' => false, 'recordMeter' => false],
        );

        try {
            self::assertInstanceOf(NoopTracer::class, $fixture->container->get(TracerPortInterface::class));
            self::assertInstanceOf(NoopMeter::class, $fixture->meter());
            $response = $fixture->kernel()->handle(
                $fixture->request(
                    'POST',
                    self::PATH,
                    headers: ['X-Http-Method-Override' => ['PATCH']],
                ),
            );
            self::assertSame(200, $response->getStatusCode());
            self::assertSame([['POST', 'PATCH']], $fixture->requestProbe->methodReplacements);
            self::assertMatched($fixture, ['PATCH']);
            self::assertSame([], $fixture->logger()->recordsFor(self::WARNING));
            self::assertLifecycle($fixture, 1);
        } finally {
            $fixture->close();
        }
    }

    #[DataProvider('observationFailures')]
    public function testIndependentObservationFailuresCannotReplaceAppliedDecisionOrResponse(
        string $mode,
        string $failure,
    ): void {
        $fixture = $this->boot(
            $mode,
            ['method_override' => ['enabled' => true]],
            [$failure => true],
        );

        try {
            $response = $fixture->kernel()->handle(
                $fixture->request(
                    'POST',
                    self::PATH,
                    headers: ['X-Http-Method-Override' => ['PATCH']],
                ),
            );
            self::assertSame(200, $response->getStatusCode());
            self::assertSame([['POST', 'PATCH']], $fixture->requestProbe->methodReplacements);
            self::assertMatched($fixture, ['PATCH']);
            self::assertSame([[self::SPAN, []]], $fixture->recordingTracer()->startsFor(self::SPAN));
            $spans = $fixture->recordingTracer()->spansFor(self::SPAN);
            if ($failure === 'throwSpanStart') {
                self::assertSame([], $spans);
            } else {
                self::assertCount(1, $spans);
                self::assertSame([['outcome', 'applied']], $spans[0]->attributeUpdates);
                self::assertSame(
                    $failure === 'throwSpanAttribute' ? [] : ['outcome' => 'applied'],
                    $spans[0]->attributes,
                );
                self::assertSame(1, $spans[0]->endCalls);
                self::assertSame(0, $spans[0]->exceptionCalls);
            }
            self::assertAppliedCounters($fixture, 1);
            self::assertLifecycle($fixture, 1);

            // Failure isolation also applies to the invalid-only warning operation.
            if ($failure === 'throwLogger') {
                $response = $fixture->kernel()->handle(
                    $fixture->request(
                        'POST',
                        self::PATH,
                        headers: ['X-Http-Method-Override' => ['GET']],
                    ),
                );
                self::assertSame(400, $response->getStatusCode());
                self::assertMatched($fixture, ['PATCH']);
                self::assertSame([
                    ['warning', self::WARNING, ['status' => 400, 'outcome' => 'invalid']],
                ], $fixture->logger()->recordsFor(self::WARNING));
                self::assertSame([
                    [self::INVALID, 1, ['status' => 400, 'outcome' => 'invalid']],
                ], $fixture->recordingMeter()->incrementsFor(self::INVALID));
                self::assertLifecycle($fixture, 2);
            }
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function observationFailures(): iterable
    {
        foreach (['source', 'compiled'] as $mode) {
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
    public function testDecisionCompletesBeforeSingleDelegationAndDoesNotClassifyDownstreamFailure(string $mode): void
    {
        $fixture = $this->boot($mode, ['method_override' => ['enabled' => true]]);

        try {
            $middleware = $fixture->container->get(MethodOverrideMiddleware::class);
            $request = $fixture->request('POST', self::PATH, headers: ['X-Http-Method-Override' => ['PUT']]);
            $response = $fixture->factories()->createResponse(202);
            $handler = $this->createMock(RequestHandlerInterface::class);
            $handler->expects(self::once())->method('handle')->willReturnCallback(
                static function (ServerRequestInterface $effective) use (
                    $fixture,
                    $request,
                    $response,
                ): ResponseInterface {
                    self::assertNotSame($request, $effective);
                    self::assertSame('PUT', $effective->getMethod());
                    self::assertDecisionSpans($fixture, ['applied']);
                    self::assertAppliedCounters($fixture, 1);

                    return $response;
                },
            );

            self::assertSame($response, $middleware->process($request, $handler));
            self::assertSame([['POST', 'PUT']], $fixture->requestProbe->methodReplacements);

            $unchanged = $fixture->request('POST', self::PATH);
            $failure = new \RuntimeException('method-override-downstream-probe');
            $handler = $this->createMock(RequestHandlerInterface::class);
            $handler->expects(self::once())->method('handle')->willReturnCallback(
                static function (ServerRequestInterface $effective) use (
                    $fixture,
                    $unchanged,
                    $failure,
                ): ResponseInterface {
                    self::assertSame($unchanged, $effective);
                    self::assertDecisionSpans($fixture, ['applied', 'skipped']);
                    self::assertAppliedCounters($fixture, 1);

                    throw $failure;
                },
            );
            try {
                $middleware->process($unchanged, $handler);
                self::fail('The downstream Throwable must propagate unchanged.');
            } catch (\RuntimeException $actual) {
                self::assertSame($failure, $actual);
            }
            self::assertSame([['POST', 'PUT']], $fixture->requestProbe->methodReplacements);
            self::assertDecisionSpans($fixture, ['applied', 'skipped']);
            self::assertAppliedCounters($fixture, 1);
            self::assertLifecycle($fixture, 0);
        } finally {
            $fixture->close();
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testDisabledResolvedMiddlewareDelegatesTheExactRequestWithoutInspection(string $mode): void
    {
        $fixture = $this->boot($mode, ['method_override' => ['enabled' => false]]);

        try {
            $middleware = $fixture->container->get(MethodOverrideMiddleware::class);
            $request = $this->createMock(ServerRequestInterface::class);
            foreach (
                [
                    'getMethod',
                    'hasHeader',
                    'getHeader',
                    'getHeaderLine',
                    'getUri',
                    'getQueryParams',
                    'getBody',
                    'getParsedBody',
                    'withMethod',
                ] as $operation
            ) {
                $request->expects(self::never())->method($operation);
            }
            $response = $fixture->factories()->createResponse(202);
            $handler = $this->createMock(RequestHandlerInterface::class);
            $handler->expects(self::once())->method('handle')->with(self::identicalTo($request))->willReturn($response);

            self::assertSame($response, $middleware->process($request, $handler));
            self::assertNoDecisionObservations($fixture);
            self::assertLifecycle($fixture, 0);
        } finally {
            $fixture->close();
        }
    }

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testUnexpectedMethodReplacementFailureRemainsThePrimaryThrowable(string $mode): void
    {
        $fixture = $this->boot($mode, ['method_override' => ['enabled' => true]]);

        try {
            $middleware = $fixture->container->get(MethodOverrideMiddleware::class);
            $request = $fixture->request('POST', self::PATH, headers: ['X-Http-Method-Override' => ['PATCH']]);
            $failure = new \RuntimeException('method-override-with-method-probe');
            $fixture->requestProbe->withMethodFailure = $failure;
            $handler = $this->createMock(RequestHandlerInterface::class);
            $handler->expects(self::never())->method('handle');

            try {
                $middleware->process($request, $handler);
                self::fail('The original PSR-7 Throwable must propagate unchanged.');
            } catch (\RuntimeException $actual) {
                self::assertSame($failure, $actual);
            }
            self::assertSame('POST', $request->getMethod());
            self::assertSame([['POST', 'PATCH']], $fixture->requestProbe->methodReplacements);
            self::assertDecisionSpans($fixture, ['failed']);
            self::assertAppliedCounters($fixture, 0);
            self::assertLifecycle($fixture, 0);
        } finally {
            $fixture->close();
        }
    }

    private function boot(
        string $mode,
        array $http = [],
        array $options = [],
    ): SystemEndpointRuntimeFixture {
        return SystemEndpointRuntimeFixture::boot($mode, fn (string $class): object => $this->createStub($class), [
            'httpApp' => true,
            'recordTracer' => true,
            'recordMeter' => true,
            ...$options,
            'http' => [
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
        $pipeline = $fixture->container->get(Pipeline::class);
        $middleware = new \ReflectionProperty(Pipeline::class, 'middleware')->getValue($pipeline);

        return \array_map(static fn (object $entry): string => $entry::class, $middleware);
    }

    private static function assertBefore(array $ids, string $first, string $second): void
    {
        $firstIndex = \array_search($first, $ids, true);
        $secondIndex = \array_search($second, $ids, true);
        self::assertIsInt($firstIndex);
        self::assertIsInt($secondIndex);
        self::assertTrue($firstIndex < $secondIndex);
    }

    /** @param list<string> $methods */
    private static function assertMatched(SystemEndpointRuntimeFixture $fixture, array $methods): void
    {
        self::assertSame(
            \array_map(static fn (string $method): array => [$method, self::PATH, 'example.test'], $methods),
            $fixture->recordingRouter()->matches,
        );
        self::assertSame([], $fixture->recordingRouter()->allowedMethodsCalls);
        self::assertSame(
            $methods,
            \array_map(
                static fn (ServerRequestInterface $request): string => $request->getMethod(),
                $fixture->recordingAction()->requests,
            ),
        );
    }

    /** @param list<string> $outcomes */
    private static function assertDecisionSpans(SystemEndpointRuntimeFixture $fixture, array $outcomes): void
    {
        $tracer = $fixture->recordingTracer();
        self::assertSame(\array_fill(0, \count($outcomes), [self::SPAN, []]), $tracer->startsFor(self::SPAN));
        $spans = $tracer->spansFor(self::SPAN);
        self::assertCount(\count($outcomes), $spans);
        foreach ($outcomes as $index => $outcome) {
            self::assertSame(['outcome' => $outcome], $spans[$index]->attributes);
            self::assertSame([['outcome', $outcome]], $spans[$index]->attributeUpdates);
            self::assertSame(1, $spans[$index]->endCalls);
            self::assertSame([], $spans[$index]->events);
            self::assertSame(0, $spans[$index]->exceptionCalls);
        }
        self::assertNull($tracer->currentSpan());
    }

    private static function assertAppliedCounters(SystemEndpointRuntimeFixture $fixture, int $count): void
    {
        self::assertSame(
            \array_fill(0, $count, [self::APPLIED, 1, ['outcome' => 'applied']]),
            $fixture->recordingMeter()->incrementsFor(self::APPLIED),
        );
        self::assertSame([], $fixture->recordingMeter()->incrementsFor(self::INVALID));
        self::assertSame([], $fixture->logger()->recordsFor(self::WARNING));
    }

    private static function assertNoDecisionObservations(SystemEndpointRuntimeFixture $fixture): void
    {
        self::assertDecisionSpans($fixture, []);
        self::assertAppliedCounters($fixture, 0);
    }

    private static function assertAdmissionResult(
        SystemEndpointRuntimeFixture $fixture,
        ResponseInterface $response,
        bool $accepted,
    ): void {
        self::assertSame($accepted ? 200 : 400, $response->getStatusCode());
        self::assertSame($accepted ? [['POST', 'PATCH']] : [], $fixture->requestProbe->methodReplacements);
        self::assertMatched($fixture, $accepted ? ['PATCH'] : []);
        self::assertDecisionSpans($fixture, [$accepted ? 'applied' : 'invalid']);
        if ($accepted) {
            self::assertAppliedCounters($fixture, 1);
        } else {
            self::assertSame([], $fixture->recordingMeter()->incrementsFor(self::APPLIED));
            self::assertSame(
                [[self::INVALID, 1, ['status' => 400, 'outcome' => 'invalid']]],
                $fixture->recordingMeter()->incrementsFor(self::INVALID)
            );
            self::assertSame(
                [['warning', self::WARNING, ['status' => 400, 'outcome' => 'invalid']]],
                $fixture->logger()->recordsFor(self::WARNING)
            );
        }
        self::assertLifecycle($fixture, 1);
    }

    private static function assertTransportCompletion(SystemEndpointRuntimeFixture $fixture, int $count): void
    {
        $tracer = $fixture->recordingTracer();
        self::assertSame(
            \array_fill(0, $count, ['http.request', ['method' => 'POST']]),
            $tracer->startsFor('http.request')
        );
        $spans = $tracer->spansFor('http.request');
        self::assertCount($count, $spans);
        foreach ($spans as $span) {
            self::assertSame(['method' => 'POST', 'status' => 200, 'outcome' => 'success'], $span->attributes);
            self::assertSame(1, $span->endCalls);
        }

        $labels = ['method' => 'POST', 'status' => 200, 'outcome' => 'success'];
        $meter = $fixture->recordingMeter();
        self::assertSame(
            \array_fill(0, $count, ['http.request_total', 1, $labels]),
            $meter->incrementsFor('http.request_total')
        );
        $duration = \array_values(
            \array_filter(
                $meter->observations,
                static fn (array $entry): bool => $entry[0] === 'http.request_duration_ms',
            ),
        );
        self::assertCount($count, $duration);
        foreach ($duration as $observation) {
            self::assertIsInt($observation[1]);
            self::assertSame($labels, $observation[2]);
        }

        $logs = $fixture->logger()->recordsFor('http.request.completed');
        self::assertCount($count, $logs);
        foreach ($logs as $record) {
            self::assertSame('info', $record[0]);
            self::assertSame('POST', $record[2]['method']);
            self::assertSame(200, $record[2]['status']);
            self::assertSame('success', $record[2]['outcome']);
        }
    }

    private static function assertLifecycle(SystemEndpointRuntimeFixture $fixture, int $count): void
    {
        $runtime = $fixture->runtime();
        self::assertCount($count, $runtime->begins);
        self::assertCount($count, $runtime->completions);
        foreach ($runtime->begins as $index => $handle) {
            self::assertSame($handle, $runtime->completions[$index][0]);
            self::assertSame('http', $handle->context()['type']);
        }
        self::assertSame([], $fixture->container->get(ContextStore::class)->all());
        $tags = $fixture->container->get(TagRegistry::class);
        foreach ([ReservedTags::KERNEL_RESET, ReservedTags::KERNEL_STATEFUL] as $tag) {
            foreach ($tags->all($tag) as $service) {
                self::assertNotContains($service->id(), [MethodOverrideMiddleware::class, MethodOverridePolicy::class]);
            }
        }
    }
}
