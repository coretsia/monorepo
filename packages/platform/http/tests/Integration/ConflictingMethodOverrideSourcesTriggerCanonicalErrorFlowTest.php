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

use Coretsia\Contracts\Observability\Errors\ErrorSeverity;
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Platform\Http\Exception\InvalidMethodOverrideException;
use Coretsia\Platform\Http\Middleware\MethodOverrideMiddleware;
use Coretsia\Platform\Http\Tests\Support\SystemEndpointRecordingRouter;
use Coretsia\Platform\Http\Tests\Support\SystemEndpointRuntimeFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;

final class ConflictingMethodOverrideSourcesTriggerCanonicalErrorFlowTest extends TestCase
{
    private const string PATH = SystemEndpointRecordingRouter::PATH;
    private const string HEADER = 'X-Http-Method-Override';
    private const string SPAN = 'http.method_override';
    private const string APPLIED = 'http.method_override.applied_total';
    private const string INVALID = 'http.method_override.invalid_total';
    private const string WARNING = 'http.method_override.invalid';

    /** @param list<string> $headers */
    #[DataProvider('invalidSourceCombinations')]
    public function testConflictingOrMalformedEnabledSourcesNormalizeExactlyOnceWithoutRouting(
        string $mode,
        array $headers,
        string $query,
    ): void {
        $fixture = $this->boot($mode, true, true);
        try {
            $request = $fixture->request('POST', self::PATH, $query, [self::HEADER => $headers]);
            $response = $fixture->kernel()->handle($request);

            self::assertSame(400, $response->getStatusCode());
            self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
            self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
            self::assertSame(
                "{\"status\":400,\"title\":\"Bad Request\",\"type\":\"about:blank\"}\n",
                (string) $response->getBody(),
            );
            self::assertSame([400], $fixture->factories()->statuses);
            self::assertSame([(string) $response->getBody()], $fixture->factories()->bodies);
            self::assertSame('POST', $request->getMethod());
            self::assertSame($headers, $request->getHeader(self::HEADER));
            self::assertSame($query, $request->getUri()->getQuery());
            self::assertSame([], $fixture->requestProbe->methodReplacements);
            self::assertSame([], $fixture->recordingRouter()->matches);
            self::assertSame([], $fixture->recordingRouter()->allowedMethodsCalls);
            self::assertSame([], $fixture->recordingAction()->requests);

            self::assertDecision($fixture, 'invalid');
            self::assertCanonicalNormalization($fixture);
            self::assertCompletion($fixture, 'POST', 400, 'handled_error');
        } finally {
            $fixture->close();
        }
    }

    /** @param list<string> $headers */
    #[DataProvider('invalidSourceCombinations')]
    public function testInvalidCombinationNeverDelegatesFromTheResolvedMiddleware(
        string $mode,
        array $headers,
        string $query,
    ): void {
        $fixture = $this->boot($mode, true, true);
        try {
            $request = $fixture->request('POST', self::PATH, $query, [self::HEADER => $headers]);
            $middleware = $fixture->container->get(MethodOverrideMiddleware::class);
            self::assertInstanceOf(MethodOverrideMiddleware::class, $middleware);
            $handler = $this->createMock(RequestHandlerInterface::class);
            $handler->expects(self::never())->method('handle');

            try {
                $middleware->process($request, $handler);
                self::fail('Every invalid enabled source combination must throw before delegation.');
            } catch (InvalidMethodOverrideException $failure) {
                self::assertSame(InvalidMethodOverrideException::class, $failure::class);
                self::assertSame('CORETSIA_HTTP_METHOD_OVERRIDE_INVALID', $failure->errorCode());
                self::assertSame('http-method-override-invalid', $failure->reason());
                self::assertSame(
                    'CORETSIA_HTTP_METHOD_OVERRIDE_INVALID: http-method-override-invalid',
                    $failure->getMessage(),
                );
                self::assertNull($failure->getPrevious());
            }

            self::assertSame('POST', $request->getMethod());
            self::assertSame([], $fixture->requestProbe->methodReplacements);
            self::assertSame([], $fixture->recordingRouter()->matches);
            self::assertSame([], $fixture->recordingAction()->requests);
            self::assertSame([], $fixture->factories()->statuses);
            self::assertSame([], $fixture->factories()->bodies);
            self::assertDecision($fixture, 'invalid');

            // The middleware must not normalize, render, or own the HTTP UoW.
            self::assertNoNormalization($fixture);
            self::assertSame([], $fixture->runtime()->begins);
            self::assertSame([], $fixture->runtime()->completions);
            self::assertSame([], $fixture->container->get(ContextStore::class)->all());
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, list<string>, string}> */
    public static function invalidSourceCombinations(): iterable
    {
        $cases = [
            'different-normalized-targets' => [['pUt'], '%5Fmethod=pAtCh'],
            'different-normalized-targets-reversed' => [['pAtCh'], '_method=%64%65%6C%65%74%65'],
            'malformed-header-with-valid-query' => [[' PUT'], '_method=PUT'],
            'empty-header-with-valid-query' => [[''], '_method=PATCH'],
            'repeated-header-with-valid-query' => [['PATCH', 'PATCH'], '_method=PATCH'],
            'comma-header-with-valid-query' => [['PUT,PUT'], '_method=PUT'],
            'unsupported-header-with-valid-query' => [['GET'], '_method=PATCH'],
            'valid-header-with-malformed-query' => [['PATCH'], '_method=PA%GGCH'],
            'valid-header-with-empty-query-value' => [['PATCH'], '_method='],
            'valid-header-with-bare-query-key' => [['PATCH'], '_method'],
            'valid-header-with-duplicate-query' => [['PUT'], '_method=PUT&%5Fmethod=PUT'],
            'valid-header-with-bracketed-query' => [['PUT'], '_method%5B%5D=PUT'],
            'valid-header-with-unsupported-query' => [['PATCH'], '_method=GET'],
            'valid-header-with-unrelated-malformed-query-name' => [['PUT'], 'other%GG=value&_method=PUT'],
            'valid-header-with-excessive-query-pairs' => [['PUT'], \str_repeat('&', 1024) . '_method=PUT'],
            'valid-header-with-excessive-query-size' => [
                ['PUT'],
                '_method=PUT&other=' . \str_repeat('x', 8192),
            ],
        ];
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach ($cases as $name => [$headers, $query]) {
                yield $mode . '-' . $name => [$mode, $headers, $query];
            }
        }
    }

    /** @param list<string>|null $headers */
    #[DataProvider('successfulSourceCombinations')]
    public function testIdenticalTargetsAndDisabledSourcesProduceOneDeterministicDecision(
        string $mode,
        bool $headersEnabled,
        bool $queryEnabled,
        string $original,
        ?array $headers,
        string $query,
        string $expected,
    ): void {
        $fixture = $this->boot($mode, $headersEnabled, $queryEnabled, $original === 'POST');
        try {
            $request = $fixture->request(
                $original,
                self::PATH,
                $query,
                $headers === null ? [] : [self::HEADER => $headers],
            );
            $response = $fixture->kernel()->handle($request);

            self::assertSame(200, $response->getStatusCode());
            self::assertSame(
                ['method' => $expected],
                \json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR),
            );
            self::assertSame([200], $fixture->factories()->statuses);
            self::assertSame($original, $request->getMethod());
            $applied = $expected !== $original;
            self::assertSame(
                $applied ? [[$original, $expected]] : [],
                $fixture->requestProbe->methodReplacements,
            );
            self::assertSame([[$expected, self::PATH, 'example.test']], $fixture->recordingRouter()->matches);
            self::assertSame([], $fixture->recordingRouter()->allowedMethodsCalls);
            $requests = $fixture->recordingAction()->requests;
            self::assertCount(1, $requests);
            self::assertSame($expected, $requests[0]->getMethod());

            foreach ([$request, $requests[0]] as $snapshot) {
                self::assertSame($headers ?? [], $snapshot->getHeader(self::HEADER));
                self::assertSame($headers !== null, $snapshot->hasHeader(self::HEADER));
                self::assertSame($query, $snapshot->getUri()->getQuery());
                self::assertSame($request->getUri(), $snapshot->getUri());
            }
            self::assertDecision($fixture, $applied ? 'applied' : 'skipped');
            self::assertNoNormalization($fixture);
            self::assertCompletion($fixture, $original, 200, 'success');
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{string, bool, bool, string, list<string>|null, string, string}> */
    public static function successfulSourceCombinations(): iterable
    {
        $cases = [
            'identical-normalized-targets' => [true, true, 'POST', ['pAtCh'], '%5Fmethod=%70%61tch', 'PATCH'],
            'identical-delete-targets' => [true, true, 'POST', ['delete'], '_method=DELETE', 'DELETE'],
            'identical-original-target' => [true, true, 'PATCH', ['patch'], '_method=PATCH', 'PATCH'],
            'absent-header' => [true, true, 'POST', null, '_method=PUT', 'PUT'],
            'absent-query' => [true, true, 'POST', ['DELETE'], 'other=value', 'DELETE'],
            'both-absent' => [true, true, 'POST', null, 'other=value', 'POST'],
            'disabled-header-conflict' => [false, true, 'POST', ['PUT'], '_method=PATCH', 'PATCH'],
            'disabled-header-malformed' => [false, true, 'POST', ['GET', 'DELETE'], '_method=PUT', 'PUT'],
            'disabled-header-empty' => [false, true, 'POST', [''], '_method=PATCH', 'PATCH'],
            'disabled-query-conflict' => [true, false, 'POST', ['PUT'], '_method=DELETE', 'PUT'],
            'disabled-query-malformed' => [true, false, 'POST', ['PATCH'], '_method=%GG&_method=GET', 'PATCH'],
            'disabled-query-over-limit' => [true, false, 'POST', ['PUT'], \str_repeat('&', 1024), 'PUT'],
            'both-disabled-invalid' => [false, false, 'POST', ['GET', 'DELETE'], '_method=%GG', 'POST'],
        ];
        foreach (SystemEndpointRuntimeFixture::modes() as [$mode]) {
            foreach ($cases as $name => $case) {
                yield $mode . '-' . $name => [$mode, ...$case];
            }
        }
    }

    private function boot(
        string $mode,
        bool $headersEnabled,
        bool $queryEnabled,
        bool $onlyIfOriginalPost = true,
    ): SystemEndpointRuntimeFixture {
        return SystemEndpointRuntimeFixture::boot(
            $mode,
            fn (string $class): object => $this->createStub($class),
            [
                'httpApp' => true,
                'problemDetails' => true,
                'reporter' => true,
                'recordTracer' => true,
                'recordMeter' => true,
                'http' => [
                    'method_override' => [
                        'enabled' => true,
                        'allow_from_headers' => $headersEnabled,
                        'allow_from_query' => $queryEnabled,
                        'only_if_original_post' => $onlyIfOriginalPost,
                    ],
                    'tracing' => ['enabled' => true],
                    'metrics' => ['enabled' => true],
                    'access_log' => ['enabled' => true],
                ],
            ],
        );
    }

    private static function assertDecision(SystemEndpointRuntimeFixture $fixture, string $outcome): void
    {
        $tracer = $fixture->recordingTracer();
        self::assertSame([[self::SPAN, []]], $tracer->startsFor(self::SPAN));
        $spans = $tracer->spansFor(self::SPAN);
        self::assertCount(1, $spans);
        self::assertSame(['outcome' => $outcome], $spans[0]->attributes);
        self::assertSame([['outcome', $outcome]], $spans[0]->attributeUpdates);
        self::assertSame([], $spans[0]->events);
        self::assertSame(0, $spans[0]->exceptionCalls);
        self::assertSame(1, $spans[0]->endCalls);
        self::assertNull($tracer->currentSpan());

        $meter = $fixture->recordingMeter();
        self::assertSame(
            $outcome === 'applied' ? [[self::APPLIED, 1, ['outcome' => 'applied']]] : [],
            $meter->incrementsFor(self::APPLIED),
        );
        self::assertSame(
            $outcome === 'invalid' ? [[self::INVALID, 1, ['status' => 400, 'outcome' => 'invalid']]] : [],
            $meter->incrementsFor(self::INVALID),
        );
        self::assertSame(
            $outcome === 'invalid' ? [['warning', self::WARNING, ['status' => 400, 'outcome' => 'invalid']]] : [],
            $fixture->logger()->recordsFor(self::WARNING),
        );
    }

    private static function assertCanonicalNormalization(SystemEndpointRuntimeFixture $fixture): void
    {
        $reports = $fixture->reporter()->reports;
        self::assertCount(1, $reports);
        [$descriptor, $context] = $reports[0];
        self::assertSame([
            'code' => 'CORETSIA_HTTP_METHOD_OVERRIDE_INVALID',
            'extensions' => [],
            'httpStatus' => 400,
            'message' => 'http-method-override-invalid',
            'schemaVersion' => 1,
            'severity' => ErrorSeverity::Error->value,
        ], $descriptor->toArray());
        self::assertNotNull($context);
        self::assertSame([
            'correlationId' => SystemEndpointRuntimeFixture::CORRELATION_ID,
            'metadata' => [],
            'operation' => 'map',
        ], $context->toArray());

        self::assertSame([
            ['error.map_total', 1, ['operation' => 'map', 'outcome' => 'ok']],
        ], $fixture->recordingMeter()->incrementsFor('error.map_total'));
        $tracer = $fixture->recordingTracer();
        self::assertSame([['error.map', ['operation' => 'map']]], $tracer->startsFor('error.map'));
        $spans = $tracer->spansFor('error.map');
        self::assertCount(1, $spans);
        self::assertSame(['operation' => 'map', 'outcome' => 'ok'], $spans[0]->attributes);
        self::assertSame(1, $spans[0]->endCalls);
        self::assertSame(0, $spans[0]->exceptionCalls);

        $duration = \array_values(
            \array_filter(
                $fixture->recordingMeter()->observations,
                static fn (array $entry): bool => $entry[0] === 'error.map_duration_ms',
            ),
        );
        self::assertCount(1, $duration);
        self::assertIsInt($duration[0][1]);
        self::assertSame(['operation' => 'map', 'outcome' => 'ok'], $duration[0][2]);
    }

    private static function assertNoNormalization(SystemEndpointRuntimeFixture $fixture): void
    {
        self::assertSame([], $fixture->reporter()->reports);
        self::assertSame([], $fixture->recordingMeter()->incrementsFor('error.map_total'));
        self::assertSame([], $fixture->recordingTracer()->startsFor('error.map'));
    }

    private static function assertCompletion(
        SystemEndpointRuntimeFixture $fixture,
        string $original,
        int $status,
        string $outcome,
    ): void {
        $runtime = $fixture->runtime();
        self::assertCount(1, $runtime->begins);
        self::assertSame('http', $runtime->begins[0]->context()['type']);
        self::assertSame([[$runtime->begins[0], $outcome, null]], $runtime->completions);
        self::assertSame([], $fixture->container->get(ContextStore::class)->all());

        $labels = ['method' => $original, 'status' => $status, 'outcome' => $outcome];
        self::assertSame(
            [['http.request_total', 1, $labels]],
            $fixture->recordingMeter()->incrementsFor('http.request_total'),
        );
        $logs = $fixture->logger()->recordsFor('http.request.completed');
        self::assertCount(1, $logs);
        self::assertSame('info', $logs[0][0]);
        self::assertSame($original, $logs[0][2]['method']);
        self::assertSame($status, $logs[0][2]['status']);
        self::assertSame($outcome, $logs[0][2]['outcome']);
        $tracer = $fixture->recordingTracer();
        self::assertSame([['http.request', ['method' => $original]]], $tracer->startsFor('http.request'));
        $spans = $tracer->spansFor('http.request');
        self::assertCount(1, $spans);
        self::assertSame($labels, $spans[0]->attributes);
        self::assertSame(1, $spans[0]->endCalls);
    }
}
