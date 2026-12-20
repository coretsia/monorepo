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

use Coretsia\Contracts\Observability\CorrelationIdProviderInterface;
use Coretsia\Contracts\Observability\Errors\ErrorDescriptor;
use Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\SpanInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Contracts\Runtime\KernelRuntimeInterface;
use Coretsia\Contracts\Runtime\UnitOfWorkHandle;
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Foundation\Id\UlidGenerator;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\Error\HttpExceptionMapper;
use Coretsia\Platform\Http\Exception\BodyTooLargeException;
use Coretsia\Platform\Http\HttpKernel;
use Coretsia\Platform\Http\Middleware\FormBodyParserMiddleware;
use Coretsia\Platform\Http\Middleware\Pipeline;
use Coretsia\Platform\Http\Middleware\RequestBodySizeLimitMiddleware;
use Coretsia\Platform\Http\Observability\HttpAccessLogWriter;
use Coretsia\Platform\Http\Observability\HttpRequestMetricsRecorder;
use Coretsia\Platform\Http\Observability\HttpRequestSpanRecorder;
use Coretsia\Platform\Http\RequestId\RequestIdPolicy;
use Coretsia\Platform\Http\Response\HttpResponseFinalizer;
use Coretsia\Platform\Http\SecurityHeaders\SecurityHeadersPolicy;
use Coretsia\Platform\ProblemDetails\Adapter\ErrorDescriptorToProblemDetailsAdapter;
use Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsHtmlRenderer;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsJsonRenderer;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

final class BodySizeLimitReturns413Test extends TestCase
{
    #[DataProvider('oversizedBodies')]
    public function testKnownAndUnknownOversizedBodiesProduceOneCanonicalSafe413(
        bool $seekable,
        ?string $declaredLength,
        string $bodyBytes,
        ?string $contentType,
    ): void {
        $limit = 5;
        $offset = 0;
        $readLengths = [];
        $body = $this->createStub(StreamInterface::class);
        $body->method('isSeekable')->willReturn($seekable);
        $body->method('isReadable')->willReturn(true);
        $body->method('tell')->willReturnCallback(static function () use (&$offset): int {
            return $offset;
        });
        $body->method('rewind')->willReturnCallback(static function () use (&$offset): void {
            $offset = 0;
        });
        $body->method('seek')->willReturnCallback(static function (int $position) use (&$offset): void {
            $offset = $position;
        });
        $body->method('eof')->willReturnCallback(static function () use (&$offset, $bodyBytes): bool {
            return $offset >= \strlen($bodyBytes);
        });
        $body->method('read')->willReturnCallback(
            static function (int $length) use (&$offset, &$readLengths, $bodyBytes): string {
                $readLengths[] = $length;
                $chunk = \substr($bodyBytes, $offset, $length);
                $offset += \strlen($chunk);

                return $chunk;
            },
        );

        $headerReads = [];
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getMethod')->willReturn('POST');
        $request->method('getBody')->willReturn($body);
        $request->method('hasHeader')->willReturnCallback(
            static fn (string $name): bool => match ($name) {
                'Content-Length' => $declaredLength !== null,
                'Content-Type' => $contentType !== null,
                default => false,
            },
        );
        $request->method('getHeader')->willReturnCallback(
            static function (string $name) use ($declaredLength, $contentType, &$headerReads): array {
                $headerReads[] = $name;

                return match ($name) {
                    'Content-Length' => $declaredLength === null ? [] : [$declaredLength],
                    'Content-Type' => $contentType === null ? [] : [$contentType],
                    default => [],
                };
            },
        );
        $request->expects(self::never())->method('withBody');
        $request->expects(self::never())->method('withParsedBody');
        $terminal = $this->createMock(RequestHandlerInterface::class);
        $terminal->expects(self::never())->method('handle');

        $errors = $this->createMock(ErrorHandlerInterface::class);
        $errors->expects(self::once())->method('handle')
            ->with(
                self::callback(static function (\Throwable $failure) use ($bodyBytes): bool {
                    self::assertInstanceOf(BodyTooLargeException::class, $failure);
                    self::assertSame(BodyTooLargeException::ERROR_CODE, $failure->errorCode());
                    self::assertSame(BodyTooLargeException::REASON_PAYLOAD_TOO_LARGE, $failure->reason());
                    self::assertNull($failure->getPrevious());
                    self::assertStringNotContainsString('private', $failure->getMessage());
                    self::assertStringNotContainsString($bodyBytes, $failure->getMessage());

                    return true;
                }),
            )
            ->willReturnCallback(static function (\Throwable $failure): ErrorDescriptor {
                $descriptor = new HttpExceptionMapper()->map($failure);
                self::assertInstanceOf(ErrorDescriptor::class, $descriptor);
                self::assertSame(413, $descriptor->httpStatus());
                self::assertSame([], $descriptor->extensions());

                return $descriptor;
            });
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(413);
        $headers = [];
        $response->expects(self::exactly(2))->method('withHeader')->willReturnCallback(
            static function (string $name, string $value) use ($response, &$headers): ResponseInterface {
                $headers[$name] = $value;

                return $response;
            },
        );
        $response->expects(self::once())->method('withBody')->willReturn($response);
        $responses = $this->createMock(ResponseFactoryInterface::class);
        $responses->expects(self::once())->method('createResponse')->with(413)->willReturn($response);
        $streams = $this->createMock(StreamFactoryInterface::class);
        $problemBody = null;
        $stream = $this->createStub(StreamInterface::class);
        $streams->expects(self::once())->method('createStream')->willReturnCallback(
            static function (string $bytes) use (&$problemBody, $stream): StreamInterface {
                $problemBody = $bytes;

                return $stream;
            },
        );
        $boundary = new HttpErrorHandlingMiddleware(
            $errors,
            new ErrorDescriptorToProblemDetailsAdapter(),
            new ProblemDetailsJsonRenderer(),
            new ProblemDetailsHtmlRenderer(),
            new ProblemDetailsRendererSelector(new ContextStore(), true, false),
            $responses,
            $streams,
            new NoopMeter(),
            false,
        );

        $pipeline = new Pipeline(
            [
                $boundary,
                new RequestBodySizeLimitMiddleware($streams, $limit),
                new FormBodyParserMiddleware($streams, true, 1024, 16, 1024),
            ],
            $terminal,
            false,
            [],
            false,
        );

        $id = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
        $handle = new UnitOfWorkHandle([
            'attributes' => [],
            'correlationId' => $id,
            'type' => 'http',
            'uowId' => $id,
        ]);
        $runtime = $this->createMock(KernelRuntimeInterface::class);
        $runtime->expects(self::once())->method('beginUnitOfWork')->with('http')->willReturn($handle);
        $runtime->expects(self::once())->method('afterUnitOfWork')
            ->with(self::identicalTo($handle), 'handled_error', null)->willReturn([]);

        $labels = [
            'method' => 'POST',
            'status' => 413,
            'outcome' => 'handled_error',
        ];
        $meter = $this->createMock(MeterPortInterface::class);
        $meter->expects(self::once())->method('increment')->with('http.request_total', 1, $labels);
        $meter->expects(self::once())->method('observe')->with(
            'http.request_duration_ms',
            self::isInt(),
            $labels,
        );

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')->with(
            'http.request.completed',
            self::callback(
                static fn (array $context): bool => $context['method'] === 'POST'
                    && $context['status'] === 413
                    && $context['outcome'] === 'handled_error',
            ),
        );

        $spanAttributes = [];
        $span = $this->createMock(SpanInterface::class);
        $span->expects(self::exactly(3))->method('setAttribute')->willReturnCallback(
            static function (string $name, mixed $value) use (&$spanAttributes): void {
                $spanAttributes[] = [$name, $value];
            },
        );
        $span->expects(self::once())->method('end');
        $tracer = $this->createMock(TracerPortInterface::class);
        $tracer->expects(self::once())->method('startSpan')
            ->with('http.request', ['method' => 'POST'])->willReturn($span);

        $correlation = $this->createMock(CorrelationIdProviderInterface::class);
        $correlation->expects(self::never())->method('correlationId');
        $context = new ContextStore();
        $requestIds = new RequestIdPolicy(
            $context,
            $context,
            new UlidGenerator(),
            false,
            'X-Request-Id',
            false,
            128,
        );

        $kernel = new HttpKernel(
            $runtime,
            new Stopwatch(),
            $pipeline,
            new HttpResponseFinalizer(
                $correlation,
                false,
                'X-Correlation-Id',
                $requestIds,
                new SecurityHeadersPolicy(false, 'nosniff', 'deny', 'no-referrer', '', ''),
            ),
            new HttpRequestMetricsRecorder($meter, true),
            new HttpAccessLogWriter($logger, true),
            new HttpRequestSpanRecorder($tracer, true),
            $requestIds,
            new CorsPolicy(false, [], [], [], [], false, 0),
        );

        self::assertSame($response, $kernel->handle($request));
        self::assertSame(['Content-Length'], $headerReads);
        self::assertSame([
            ['method', 'POST'],
            ['status', 413],
            ['outcome', 'handled_error'],
        ], $spanAttributes);
        self::assertSame(413, $response->getStatusCode());
        self::assertSame([
            'Content-Type' => 'application/problem+json',
            'Cache-Control' => 'no-store',
        ], $headers);
        self::assertIsString($problemBody);
        self::assertSame([
            'status' => 413,
            'title' => 'Content Too Large',
            'type' => 'about:blank',
        ], \json_decode($problemBody, true, 512, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('private', $problemBody);
        self::assertStringNotContainsString($bodyBytes, $problemBody);
        self::assertLessThanOrEqual($limit + 1, \array_sum($readLengths));
        foreach ($readLengths as $length) {
            self::assertGreaterThan(0, $length);
            self::assertLessThanOrEqual($limit + 1, $length);
        }
    }

    /** @return iterable<string, array{bool, ?string, string, ?string}> */
    public static function oversizedBodies(): iterable
    {
        yield 'known-length-preflight' => [true, '9', 'private-body', null];
        yield 'unknown-seekable-body' => [true, null, 'private-body', null];
        yield 'unknown-nonseekable-body' => [false, null, 'private-body', null];
        yield 'understated-known-length' => [false, '2', 'private-body', null];

        yield 'form-known-oversized-length' => [
            true,
            '13',
            'private=value',
            'application/x-www-form-urlencoded',
        ];
        yield 'form-unknown-seekable-body' => [
            true,
            null,
            'private=value',
            'application/x-www-form-urlencoded',
        ];
        yield 'form-unknown-nonseekable-body' => [
            false,
            null,
            'private=value',
            'application/x-www-form-urlencoded',
        ];
        yield 'form-understated-known-length' => [
            false,
            '2',
            'private=value',
            'application/x-www-form-urlencoded',
        ];
    }
}
