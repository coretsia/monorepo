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

namespace Coretsia\Platform\ProblemDetails\Tests\Integration;

use Coretsia\Contracts\Context\ContextAccessorInterface;
use Coretsia\Contracts\Context\ContextKeys;
use Coretsia\Contracts\Observability\Errors\ErrorDescriptor;
use Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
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

final class AcceptHtmlReturnsTextHtmlErrorPageTest extends TestCase
{
    private const string EMERGENCY_BODY = "{\"status\":500,\"title\":\"Internal Server Error\",\"type\":\"about:blank\"}\n";

    #[DataProvider('ordinaryCases')]
    public function testOrdinaryErrorResponsesRespectRendererAvailabilityAndPreserveAllow(
        bool $jsonEnabled,
        bool $htmlEnabled,
        ?string $context,
        string $accept,
        string $format,
        int $status,
    ): void {
        $this->assertErrorResponse(
            $jsonEnabled,
            $htmlEnabled,
            $context,
            $accept,
            $format,
            $status,
            $status === 405 ? ['allowed_methods' => ['GET', 'POST']] : [],
            null,
            $jsonEnabled && $htmlEnabled ? 'Accept' : null,
            'recording',
        );
    }

    /** @return iterable<string, array{bool, bool, ?string, string, string, int}> */
    public static function ordinaryCases(): iterable
    {
        foreach (
            [
                'fallback-html' => [true, true, null, 'text/html', 'html'],
                'fallback-json' => [true, true, null, 'application/problem+json', 'json'],
                'context-html' => [true, true, 'html', 'application/problem+json', 'html'],
                'context-json' => [true, true, 'json', 'text/html', 'json'],
                'html-only' => [false, true, 'json', 'application/problem+json', 'html'],
                'json-only' => [true, false, 'html', 'text/html', 'json'],
                'both-disabled' => [false, false, 'html', 'text/html', 'status-only'],
            ] as $name => $case
        ) {
            foreach ([404, 405, 500] as $status) {
                yield $name . '-' . $status => [...$case, $status];
            }
        }

        yield 'invalid-context-405' => [true, true, 'HTML', 'text/html', 'json', 405];
        yield 'context-html-406' => [true, true, 'html', 'application/problem+json', 'html', 406];
        yield 'context-json-406' => [true, true, 'json', 'text/html', 'json', 406];
        yield 'missing-context-406' => [true, true, null, 'text/html', 'json', 406];
    }

    #[DataProvider('selectionFailureCases')]
    public function testSelectionInputFailuresPreserveAdaptedStatusWithoutRetry(
        string $stage,
        int $status,
    ): void {
        $this->assertErrorResponse(
            true,
            true,
            null,
            'text/html',
            'json',
            $status,
            $status === 405 ? ['allowed_methods' => ['GET', 'POST']] : [],
            null,
            'Accept',
            'recording',
            selectionFailure: $stage,
        );
    }

    /** @return iterable<string, array{string, int}> */
    public static function selectionFailureCases(): iterable
    {
        foreach ([404, 405] as $status) {
            foreach (['context', 'has-header', 'get-header'] as $stage) {
                yield $stage . '-' . $status => [$stage, $status];
            }
        }

        yield 'context-406' => ['context', 406];
    }

    /** @param list<string> $initialVary */
    #[DataProvider('varyCases')]
    public function testVaryMergingIsLimitedToOrdinaryDualRendererResponses(
        bool $jsonEnabled,
        bool $htmlEnabled,
        string $format,
        array $initialVary,
        string $expectedVary,
    ): void {
        $this->assertErrorResponse(
            $jsonEnabled,
            $htmlEnabled,
            null,
            'text/html',
            $format,
            404,
            [],
            $initialVary,
            $expectedVary,
            'recording',
        );
    }

    /** @return iterable<string, array{bool, bool, string, list<string>, string}> */
    public static function varyCases(): iterable
    {
        yield 'append' => [true, true, 'html', ['X-Mode', 'Origin'], 'X-Mode, Origin, Accept'];
        yield 'deduplicate' => [true, true, 'html', ['aCcEpT, X-Mode', 'ACCEPT, x-mode'], 'aCcEpT, X-Mode'];
        yield 'wildcard' => [true, true, 'html', ['Origin, *'], '*'];
        yield 'malformed' => [true, true, 'html', ['Origin,'], '*'];
        yield 'present-empty' => [true, true, 'html', [], '*'];
        yield 'json-only' => [true, false, 'json', ['Origin'], 'Origin'];
        yield 'html-only' => [false, true, 'html', ['Origin'], 'Origin'];
        yield 'status-only' => [false, false, 'status-only', ['Origin'], 'Origin'];
    }

    #[DataProvider('emergencyCases')]
    public function testFixedEmergencyJsonDoesNotDependOnOrdinaryRendererAvailability(
        bool $jsonEnabled,
        bool $htmlEnabled,
        bool $handlerFails,
    ): void {
        $this->assertErrorResponse(
            $jsonEnabled,
            $htmlEnabled,
            null,
            'text/html',
            'emergency',
            405,
            ['allowed_methods' => ['GET', 'GET']],
            ['Origin'],
            'Origin',
            'recording',
            $handlerFails,
        );
    }

    /** @return iterable<string, array{bool, bool, bool}> */
    public static function emergencyCases(): iterable
    {
        foreach (
            [
                'both-enabled' => [true, true],
                'json-only' => [true, false],
                'html-only' => [false, true],
                'both-disabled' => [false, false],
            ] as $name => [$json, $html]
        ) {
            yield $name . '-invalid-allow' => [$json, $html, false];
            yield $name . '-normalization-failure' => [$json, $html, true];
        }
    }

    #[DataProvider('meterCases')]
    public function testRenderMetricsAreIsolatedAndDescribeOnlyCompletedOrdinaryRendering(
        string $meterMode,
        string $format,
    ): void {
        $this->assertErrorResponse(
            $format !== 'status-only',
            $format !== 'status-only',
            $format === 'json' ? 'json' : null,
            'text/html',
            $format,
            $format === 'emergency' ? 405 : 404,
            $format === 'emergency' ? ['allowed_methods' => []] : [],
            null,
            \in_array($format, ['json', 'html'], true) ? 'Accept' : null,
            $meterMode,
        );
    }

    /** @return iterable<string, array{string, string}> */
    public static function meterCases(): iterable
    {
        foreach (['disabled', 'recording', 'noop', 'throwing'] as $meterMode) {
            foreach (['json', 'html', 'status-only', 'emergency'] as $format) {
                yield $meterMode . '-' . $format => [$meterMode, $format];
            }
        }
    }

    public function testDownstreamResponsePassesThroughWithoutAnyErrorPathWork(): void
    {
        $context = $this->createMock(ContextAccessorInterface::class);
        $context->expects(self::never())->method('get');
        $context->expects(self::never())->method('has');
        $errors = $this->createMock(ErrorHandlerInterface::class);
        $errors->expects(self::never())->method('handle');
        $responses = $this->createMock(ResponseFactoryInterface::class);
        $responses->expects(self::never())->method('createResponse');
        $streams = $this->createMock(StreamFactoryInterface::class);
        foreach (new \ReflectionClass(StreamFactoryInterface::class)->getMethods() as $method) {
            $streams->expects(self::never())->method($method->getName());
        }
        $meter = $this->createMock(MeterPortInterface::class);
        $meter->expects(self::never())->method('increment');
        $meter->expects(self::never())->method('observe');
        $request = $this->createMock(ServerRequestInterface::class);
        foreach (new \ReflectionClass(ServerRequestInterface::class)->getMethods() as $method) {
            $request->expects(self::never())->method($method->getName());
        }
        $response = $this->createMock(ResponseInterface::class);
        $response->expects(self::never())->method('withHeader');
        $response->expects(self::never())->method('withBody');
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())->method('handle')->with(self::identicalTo($request))->willReturn($response);

        self::assertSame(
            $response,
            self::middleware(
                $errors,
                $context,
                true,
                true,
                $responses,
                $streams,
                $meter,
                true,
            )->process($request, $handler),
        );
    }

    #[DataProvider('transportCases')]
    public function testTransportFailuresPreserveOriginalThrowableWithoutRetryOrRenderMetric(
        string $format,
        string $stage,
    ): void {
        $this->expectOutputString('');
        $primary = new \RuntimeException('SYNTHETIC_PRIVATE_PRIMARY');
        $secondary = new \RuntimeException('SYNTHETIC_PRIVATE_TRANSPORT_FAILURE');
        $errors = $this->createMock(ErrorHandlerInterface::class);
        $errors->expects(self::once())->method('handle')->with(self::identicalTo($primary))->willReturn(
            new ErrorDescriptor('SYNTHETIC_PRIVATE_CODE', 'SYNTHETIC_PRIVATE_MESSAGE', httpStatus: 404),
        );
        $request = $this->createStub(ServerRequestInterface::class);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())->method('handle')->with(self::identicalTo($request))->willThrowException(
            $primary,
        );
        $context = $this->createMock(ContextAccessorInterface::class);
        $context->expects(self::never())->method('get');
        $context->expects(self::never())->method('has');
        $responses = $this->createMock(ResponseFactoryInterface::class);
        $streams = $this->createMock(StreamFactoryInterface::class);
        $response = $this->createMock(ResponseInterface::class);
        $stream = $this->createStub(StreamInterface::class);
        $meter = $this->createMock(MeterPortInterface::class);
        $meter->expects(self::never())->method('increment');
        $meter->expects(self::never())->method('observe');

        $create = $responses->expects(self::once())->method('createResponse')->with(404);
        if ($stage === 'response') {
            $create->willThrowException($secondary);
        } else {
            $create->willReturn($response);
        }
        $streamCall = $streams->expects($stage === 'response' ? self::never() : self::once())->method('createStream');
        if ($stage === 'stream') {
            $streamCall->willThrowException($secondary);
        } else {
            $streamCall->willReturn($stream);
        }
        $headers = $response->expects(
            match ($stage) {
                'response', 'stream', 'remove-content-type', 'remove-content-encoding' => self::never(),
                'header' => self::once(),
                default => self::exactly(2),
            },
        )->method('withHeader');
        if ($stage === 'header') {
            $headers->willThrowException($secondary);
        } else {
            $headers->willReturn($response);
        }
        if (\in_array($stage, ['remove-content-type', 'remove-content-encoding'], true)) {
            $response->method('hasHeader')->willReturnCallback(
                static fn (string $name): bool => $name === match ($stage) {
                    'remove-content-type' => 'Content-Type',
                    'remove-content-encoding' => 'Content-Encoding',
                },
            );
            $response->expects(self::once())->method('withoutHeader')->willThrowException($secondary);
        } else {
            $response->method('hasHeader')->willReturn(false);
            $response->expects(self::never())->method('withoutHeader');
        }
        $body = $response->expects($stage === 'body' ? self::once() : self::never())->method('withBody');
        if ($stage === 'body') {
            $body->willThrowException($secondary);
        }

        try {
            self::middleware(
                $errors,
                $context,
                false,
                $format === 'html',
                $responses,
                $streams,
                $meter,
                true,
            )->process($request, $handler);
            self::fail('A transport failure must preserve the original downstream Throwable.');
        } catch (\RuntimeException $actual) {
            self::assertSame($primary, $actual);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function transportCases(): iterable
    {
        foreach (['html', 'status-only'] as $format) {
            foreach (['response', 'stream', 'header', 'body'] as $stage) {
                yield $format . '-' . $stage => [$format, $stage];
            }
        }
        yield 'status-only-remove-content-type' => ['status-only', 'remove-content-type'];
        yield 'status-only-remove-content-encoding' => ['status-only', 'remove-content-encoding'];
    }

    /**
     * @param array<string, mixed> $extensions
     * @param list<string>|null $initialVary
     */
    private function assertErrorResponse(
        bool $jsonEnabled,
        bool $htmlEnabled,
        ?string $contextValue,
        string $accept,
        string $format,
        int $adaptedStatus,
        array $extensions,
        ?array $initialVary,
        ?string $expectedVary,
        string $meterMode,
        bool $handlerFails = false,
        ?string $selectionFailure = null,
    ): void {
        $this->expectOutputString('');
        $primary = new \RuntimeException('SYNTHETIC_PRIVATE_PRIMARY');
        $errors = $this->createMock(ErrorHandlerInterface::class);
        $handle = $errors->expects(self::once())->method('handle')->with(self::identicalTo($primary));
        if ($handlerFails) {
            $handle->willThrowException(new \RuntimeException('SYNTHETIC_PRIVATE_NORMALIZATION_FAILURE'));
        } else {
            $handle->willReturn(
                new ErrorDescriptor(
                    code: 'SYNTHETIC_PRIVATE_CODE',
                    message: 'SYNTHETIC_PRIVATE_MESSAGE',
                    httpStatus: $adaptedStatus,
                    extensions: $extensions,
                ),
            );
        }

        $ordinary = $format !== 'emergency';
        $rendered = \in_array($format, ['json', 'html'], true);
        $readContext = $ordinary && $jsonEnabled && $htmlEnabled;
        $readAccept = $readContext
            && $contextValue === null
            && $adaptedStatus !== 406
            && $selectionFailure !== 'context';

        $failure = new \RuntimeException('SYNTHETIC_PRIVATE_SELECTION_FAILURE');

        $context = $this->createMock(ContextAccessorInterface::class);
        $context->expects(self::never())->method('has');
        $getter = $context->expects($readContext ? self::once() : self::never())->method('get')
            ->with(ContextKeys::HTTP_RESPONSE_FORMAT);

        if ($selectionFailure === 'context') {
            $getter->willThrowException($failure);
        } else {
            $getter->willReturn($contextValue);
        }

        $request = $this->createMock(ServerRequestInterface::class);
        $hasHeader = $request->expects($readAccept ? self::once() : self::never())
            ->method('hasHeader')->with('Accept');

        if ($selectionFailure === 'has-header') {
            $hasHeader->willThrowException($failure);
        } else {
            $hasHeader->willReturn(true);
        }

        $readHeader = $readAccept && $selectionFailure !== 'has-header';
        $getHeader = $request->expects($readHeader ? self::once() : self::never())
            ->method('getHeader')->with('Accept');

        if ($selectionFailure === 'get-header') {
            $getHeader->willThrowException($failure);
        } else {
            $getHeader->willReturn([$accept]);
        }
        foreach (new \ReflectionClass(ServerRequestInterface::class)->getMethods() as $method) {
            if (!\in_array($method->getName(), ['hasHeader', 'getHeader'], true)) {
                $request->expects(self::never())->method($method->getName());
            }
        }
        $downstream = $this->createMock(RequestHandlerInterface::class);
        $downstream->expects(self::once())->method('handle')->with(self::identicalTo($request))->willThrowException(
            $primary,
        );

        $status = $ordinary ? $adaptedStatus : 500;
        $title = match ($status) {
            404 => 'Not Found',
            405 => 'Method Not Allowed',
            406 => 'Not Acceptable',
            500 => 'Internal Server Error',
        };
        $body = match ($format) {
            'html' => self::html($status, $title),
            'json' => "{\"status\":{$status},\"title\":\"{$title}\",\"type\":\"about:blank\"}\n",
            'emergency' => self::EMERGENCY_BODY,
            'status-only' => '',
        };

        $headers = ['Allow' => ['STALE']];
        if ($format === 'status-only') {
            $headers['Content-Type'] = ['application/octet-stream'];
            $headers['Content-Encoding'] = ['gzip'];
            $headers['Content-Length'] = ['123'];
        }
        if ($initialVary !== null) {
            $headers['Vary'] = $initialVary;
        }
        $initial = $this->createMock(ResponseInterface::class);
        $final = $this->createStub(ResponseInterface::class);
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('__toString')->willReturn($body);
        $responses = $this->createMock(ResponseFactoryInterface::class);
        $responses->expects(self::once())->method('createResponse')->with($status)->willReturn($initial);
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects(self::once())->method('createStream')->with($body)->willReturn($stream);
        $streams->expects(self::never())->method('createStreamFromFile');
        $streams->expects(self::never())->method('createStreamFromResource');

        $mutations = [];
        $bodyApplied = false;
        // Record each response transition; the final object is distinct from the factory response.
        $initial->method('hasHeader')->willReturnCallback(
            static function (string $name) use (&$headers): bool {
                return \array_key_exists($name, $headers);
            },
        );
        $initial->method('getHeader')->willReturnCallback(
            static function (string $name) use (&$headers): array {
                return $headers[$name] ?? [];
            },
        );
        $initial->method('withHeader')->willReturnCallback(
            static function (string $name, string $value) use (&$headers, &$mutations, $initial): ResponseInterface {
                $headers[$name] = [$value];
                $mutations[] = ['header', $name, $value];

                return $initial;
            },
        );
        $initial->method('withoutHeader')->willReturnCallback(
            static function (string $name) use (&$headers, &$mutations, $initial): ResponseInterface {
                unset($headers[$name]);
                $mutations[] = ['remove', $name];

                return $initial;
            },
        );
        $initial->expects(self::once())->method('withBody')->with(self::identicalTo($stream))->willReturnCallback(
            static function () use ($final, &$bodyApplied, &$mutations): ResponseInterface {
                $bodyApplied = true;
                $mutations[] = ['body'];

                return $final;
            },
        );
        $final->method('getStatusCode')->willReturn($status);
        $final->method('getHeaders')->willReturnCallback(static function () use (&$headers): array {
            return $headers;
        });
        $final->method('getBody')->willReturn($stream);

        $metrics = [];
        $metricEnabled = $meterMode !== 'disabled';
        if ($meterMode === 'noop') {
            $meter = new NoopMeter();
        } else {
            $meter = $this->createMock(MeterPortInterface::class);
            $meter->expects($metricEnabled && $rendered ? self::once() : self::never())->method('increment')
                ->willReturnCallback(static function (string $name, int $delta, array $labels) use (
                    &$metrics,
                    &$bodyApplied,
                    $meterMode,
                ): void {
                    $metrics[] = [$name, $delta, $labels, $bodyApplied];
                    if ($meterMode === 'throwing') {
                        throw new \RuntimeException('SYNTHETIC_METER_FAILURE');
                    }
                });
            $meter->expects(self::never())->method('observe');
        }

        $response = self::middleware(
            $errors,
            $context,
            $jsonEnabled,
            $htmlEnabled,
            $responses,
            $streams,
            $meter,
            $metricEnabled,
        )->process($request, $downstream);

        self::assertSame($final, $response);
        self::assertSame($status, $response->getStatusCode());
        self::assertSame($body, (string) $response->getBody());
        self::assertStringNotContainsString('SYNTHETIC_PRIVATE_', $body);

        $expectedHeaders = ['Cache-Control' => ['no-store']];
        $expectedMutations = [];
        if ($format === 'status-only') {
            $expectedHeaders['Content-Length'] = ['0'];
            $expectedMutations[] = ['remove', 'Content-Type'];
            $expectedMutations[] = ['remove', 'Content-Encoding'];
            $expectedMutations[] = ['header', 'Content-Length', '0'];
        } else {
            $contentType = $format === 'html' ? 'text/html; charset=utf-8' : 'application/problem+json';
            $expectedHeaders['Content-Type'] = [$contentType];
            $expectedMutations[] = ['header', 'Content-Type', $contentType];
        }
        $expectedMutations[] = ['header', 'Cache-Control', 'no-store'];
        if ($status === 405) {
            $expectedHeaders['Allow'] = ['GET, POST'];
            $expectedMutations[] = ['header', 'Allow', 'GET, POST'];
        } else {
            $expectedMutations[] = ['remove', 'Allow'];
        }
        if ($expectedVary !== null) {
            $expectedHeaders['Vary'] = [$expectedVary];
        }
        if ($rendered && $jsonEnabled && $htmlEnabled) {
            $expectedMutations[] = ['header', 'Vary', $expectedVary];
        }
        $expectedMutations[] = ['body'];
        $actualHeaders = $response->getHeaders();
        \ksort($expectedHeaders);
        \ksort($actualHeaders);
        self::assertSame($expectedHeaders, $actualHeaders);
        self::assertSame($expectedMutations, $mutations);
        self::assertSame(
            $metricEnabled && $rendered && $meterMode !== 'noop'
                ? [['http.error_render_total', 1, ['status' => $status, 'outcome' => $format], true]]
                : [],
            $metrics,
        );
    }

    public function testRenderingAndAdaptationHaveSingleGuardedInvocationSites(): void
    {
        $reflection = new \ReflectionClass(HttpErrorHandlingMiddleware::class);
        $filename = $reflection->getFileName();
        self::assertIsString($filename);

        $source = \file_get_contents($filename);
        self::assertIsString($source);

        $code = '';
        foreach (\token_get_all($source) as $token) {
            if (
                \is_array($token)
                && \in_array($token[0], [\T_COMMENT, \T_DOC_COMMENT, \T_WHITESPACE], true)
            ) {
                continue;
            }

            $code .= \is_array($token) ? $token[1] : $token;
        }

        foreach (
            [
                '$this->errorHandler->handle(',
                '$this->adapter->map(',
                '$this->adapter->allowHeader(',
                '$this->selector->select(',
                '$this->jsonRenderer',
                '$this->htmlRenderer',
                '->render(',
                '->contentType(',
            ] as $invocation
        ) {
            self::assertSame(1, \substr_count($code, $invocation), $invocation);
        }

        self::assertStringContainsString(
            '$adaptedFormat=$this->selector->select($request,$adaptedStatus);'
            . '$renderer=match($adaptedFormat){'
            . "'json'=>\$this->jsonRenderer,"
            . "'html'=>\$this->htmlRenderer,"
            . 'null=>null,};'
            . '$adaptedBody=$renderer===null?\'\':$renderer->render($problem);'
            . '$adaptedContentType=$renderer?->contentType();',
            $code,
        );
    }

    private static function middleware(
        ErrorHandlerInterface $errors,
        ContextAccessorInterface $context,
        bool $jsonEnabled,
        bool $htmlEnabled,
        ResponseFactoryInterface $responses,
        StreamFactoryInterface $streams,
        MeterPortInterface $meter,
        bool $metricsEnabled,
    ): HttpErrorHandlingMiddleware {
        return new HttpErrorHandlingMiddleware(
            $errors,
            new ErrorDescriptorToProblemDetailsAdapter(),
            new ProblemDetailsJsonRenderer(),
            new ProblemDetailsHtmlRenderer(),
            new ProblemDetailsRendererSelector($context, $jsonEnabled, $htmlEnabled),
            $responses,
            $streams,
            $meter,
            $metricsEnabled,
        );
    }

    private static function html(int $status, string $title): string
    {
        return <<<HTML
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
