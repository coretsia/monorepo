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
use Coretsia\Contracts\Observability\CorrelationIdProviderInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\SpanInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Contracts\Runtime\KernelRuntimeInterface;
use Coretsia\Contracts\Runtime\ResetInterface;
use Coretsia\Contracts\Runtime\UnitOfWorkHandle;
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Foundation\Id\UlidGenerator;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Platform\Http\Cors\CorsPolicy;
use Coretsia\Platform\Http\Exception\BadFormException;
use Coretsia\Platform\Http\Exception\BadJsonException;
use Coretsia\Platform\Http\Exception\BodyTooLargeException;
use Coretsia\Platform\Http\HttpKernel;
use Coretsia\Platform\Http\Middleware\FormBodyParserMiddleware;
use Coretsia\Platform\Http\Middleware\HttpMiddlewareStackBuilder;
use Coretsia\Platform\Http\Middleware\JsonBodyParserMiddleware;
use Coretsia\Platform\Http\Middleware\Pipeline;
use Coretsia\Platform\Http\Observability\HttpAccessLogWriter;
use Coretsia\Platform\Http\Observability\HttpRequestMetricsRecorder;
use Coretsia\Platform\Http\Observability\HttpRequestSpanRecorder;
use Coretsia\Platform\Http\RequestId\RequestIdPolicy;
use Coretsia\Platform\Http\Response\HttpResponseFinalizer;
use Coretsia\Platform\Http\SecurityHeaders\SecurityHeadersPolicy;
use Coretsia\Platform\Http\Tests\Support\SystemEndpointRuntimeFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Message\UriInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

final class FormBodyParserPsr7ParsedBodyTest extends TestCase
{
    private const string FORM = 'application/x-www-form-urlencoded';

    #[DataProviderExternal(SystemEndpointRuntimeFixture::class, 'modes')]
    public function testDefaultDisabledAndManuallyAppendedDisabledParser(string $mode): void
    {
        foreach ([false, true] as $manual) {
            $fixture = SystemEndpointRuntimeFixture::boot(
                $mode,
                fn (string $class): object => $this->createStub($class),
                $manual ? ['http' => ['middleware' => ['system_pre' => [FormBodyParserMiddleware::class]]]] : [],
            );

            try {
                $http = $fixture->container->get(ConfigRepositoryInterface::class)->get('http');
                self::assertFalse($http['request']['form']['enabled']);
                $stack = $fixture->container->get(HttpMiddlewareStackBuilder::class)->build($http);
                self::assertSame($manual, \in_array(FormBodyParserMiddleware::class, $stack, true));
                $parser = $fixture->container->get(FormBodyParserMiddleware::class);
                $request = $this->createMock(ServerRequestInterface::class);
                foreach (
                    [
                        'getHeader',
                        'hasHeader',
                        'getBody',
                        'getParsedBody',
                        'withBody',
                        'withParsedBody',
                    ] as $method
                ) {
                    $request->expects(self::never())->method($method);
                }
                $response = $this->createStub(ResponseInterface::class);
                $terminal = $this->createMock(RequestHandlerInterface::class);
                $terminal->expects(self::once())->method('handle')->with(self::identicalTo($request))->willReturn(
                    $response,
                );
                self::assertSame($response, $parser->process($request, $terminal));
                self::assertSame([], $fixture->factories()->bodies);

                $response = $fixture->kernel()->handle(
                    $fixture->request(
                        'GET',
                        '/_alive',
                        headers: ['Content-Type' => ['invalid-media-type']],
                        body: $fixture->factories()->stream('private=%GG'),
                    ),
                );
                self::assertSame(200, $response->getStatusCode());
            } finally {
                $fixture->close();
            }
        }
    }

    #[DataProvider('bypassCases')]
    public function testDisabledOrUnrelatedContentTypeDelegatesWithoutBodyAccess(bool $enabled, ?string $type): void
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects($enabled ? self::once() : self::never())->method('getHeader')->with('Content-Type')
            ->willReturn($type === null ? [] : [$type]);
        $request->expects($enabled && $type === null ? self::once() : self::never())->method('hasHeader')
            ->with('Content-Type')->willReturn(false);
        foreach (['getBody', 'getParsedBody', 'withBody', 'withParsedBody'] as $method) {
            $request->expects(self::never())->method($method);
        }
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects(self::never())->method('createStream');
        $response = $this->createStub(ResponseInterface::class);
        $terminal = $this->createMock(RequestHandlerInterface::class);
        $terminal->expects(self::once())->method('handle')->with(self::identicalTo($request))->willReturn($response);
        self::assertSame(
            $response,
            new FormBodyParserMiddleware($streams, $enabled, 1024, 16, 1024)
                ->process($request, $terminal),
        );
    }

    /** @return iterable<string, array{bool, ?string}> */
    public static function bypassCases(): iterable
    {
        yield 'disabled-form' => [false, self::FORM];
        yield 'disabled-invalid-envelope' => [false, 'not-a-media-type'];
        yield 'missing-content-type' => [true, null];
        yield 'json' => [true, 'application/json'];
        yield 'structured-json' => [true, 'application/vnd.api+json'];
        yield 'multipart' => [true, 'multipart/form-data; boundary=fixture'];
        yield 'unrelated-parameters' => [true, 'text/plain; arbitrary=; charset=unsupported'];
        yield 'unrelated-form-like' => [true, 'application/x-www-form-urlencoded-extra'];
    }

    #[DataProvider('parserCombinations')]
    public function testFormAndJsonEnablementAreIndependent(
        bool $form,
        bool $json,
        string $type,
        string $payload,
        ?array $expected,
    ): void {
        $fixture = SystemEndpointRuntimeFixture::boot(
            'source',
            fn (string $class): object => $this->createStub($class),
            ['http' => ['request' => ['form' => ['enabled' => $form], 'json' => ['enabled' => $json]]]],
        );

        try {
            $http = $fixture->container->get(ConfigRepositoryInterface::class)->get('http');
            $stack = $fixture->container->get(HttpMiddlewareStackBuilder::class)->build($http);
            self::assertSame($form, \in_array(FormBodyParserMiddleware::class, $stack, true));
            self::assertSame($json, \in_array(JsonBodyParserMiddleware::class, $stack, true));
            $request = $fixture->request(
                'POST',
                '/form',
                headers: ['Content-Type' => [$type]],
                body: $fixture->factories()->stream($payload),
            );
            $response = $this->createStub(ResponseInterface::class);
            $terminal = $this->createMock(RequestHandlerInterface::class);
            $terminal->expects(self::once())->method('handle')->willReturnCallback(
                static function (ServerRequestInterface $accepted) use (
                    $request,
                    $response,
                    $expected,
                    $payload,
                ): ResponseInterface {
                    self::assertSame($expected, $accepted->getParsedBody());
                    self::assertSame($request->getBody(), $accepted->getBody());
                    self::assertSame(0, $accepted->getBody()->tell());
                    self::assertSame($payload, $accepted->getBody()->getContents());
                    self::assertNull($request->getParsedBody());
                    if ($expected === null) {
                        self::assertSame($request, $accepted);
                    } else {
                        self::assertNotSame($request, $accepted);
                    }

                    return $response;
                },
            );
            $pipeline = new Pipeline([
                $fixture->container->get(JsonBodyParserMiddleware::class),
                $fixture->container->get(FormBodyParserMiddleware::class),
            ], $terminal, false, [], false);
            self::assertSame($response, $pipeline->handle($request));
        } finally {
            $fixture->close();
        }
    }

    /** @return iterable<string, array{bool, bool, string, string, ?array}> */
    public static function parserCombinations(): iterable
    {
        foreach ([false, true] as $form) {
            foreach ([false, true] as $json) {
                $key = (int) $form . '-' . (int) $json;
                yield $key . '-form' => [$form, $json, self::FORM, 'value=123', $form ? ['value' => '123'] : null];
                yield $key . '-json' => [
                    $form,
                    $json,
                    'application/json',
                    '{"value":123}',
                    $json ? ['value' => 123] : null,
                ];
                yield $key . '-multipart' => [
                    $form,
                    $json,
                    'multipart/form-data; boundary=fixture',
                    "--fixture\r\nvalue\r\n--fixture--\r\n",
                    null,
                ];
            }
        }
    }

    #[DataProvider('acceptedContentTypes')]
    public function testAcceptedFormsPreserveImmutableRequestAndRawBody(
        string $type,
        bool $seekable,
        bool $replacementSeekable,
    ): void {
        $payload = 'name=Coretsia+Framework&user%5Bdisplay.name%5D=Tokyo&tags[]=php&tags[]=http&number=123&flag=true&empty=';
        $expected = [
            'name' => 'Coretsia Framework',
            'user' => ['display.name' => 'Tokyo'],
            'tags' => ['php', 'http'],
            'number' => '123',
            'flag' => 'true',
            'empty' => '',
        ];
        $cursor = $seekable ? 7 : 0;
        $reads = [];
        $body = $this->stream($payload, $seekable, $cursor, $reads);
        $replacementCursor = 0;
        $replacementReads = [];
        $replacement = $this->stream($payload, $replacementSeekable, $replacementCursor, $replacementReads);
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects($seekable ? self::never() : self::once())->method('createStream')
            ->with($payload)->willReturn($replacement);
        $uri = $this->createStub(UriInterface::class);
        $upload = $this->createStub(UploadedFileInterface::class);
        $metadata = [
            'getMethod' => 'PATCH',
            'getUri' => $uri,
            'getHeaders' => ['Content-Type' => [$type], 'X-Private' => ['kept']],
            'getAttributes' => ['application' => 'kept'],
            'getCookieParams' => ['session' => 'kept'],
            'getQueryParams' => ['q' => 'kept'],
            'getUploadedFiles' => ['file' => $upload],
            'getServerParams' => ['fixture' => 'kept'],
        ];
        $original = $this->createMock(ServerRequestInterface::class);
        $rebodied = $this->createMock(ServerRequestInterface::class);
        $parsed = $this->createMock(ServerRequestInterface::class);
        foreach ([$original, $rebodied, $parsed] as $request) {
            foreach ($metadata as $method => $value) {
                $request->method($method)->willReturn($value);
            }
        }
        $original->method('getHeader')->with('Content-Type')->willReturn([$type]);
        $original->method('getBody')->willReturn($body);
        $original->method('getParsedBody')->willReturn(['old' => 'value']);
        $rebodied->method('getBody')->willReturn($replacement);
        $rebodied->method('getParsedBody')->willReturn(['old' => 'value']);
        $parsed->method('getBody')->willReturn($seekable ? $body : $replacement);
        $parsed->method('getParsedBody')->willReturn($expected);
        $original->expects($seekable ? self::never() : self::once())->method('withBody')
            ->with(self::identicalTo($replacement))->willReturn($rebodied);
        $original->expects($seekable ? self::once() : self::never())->method('withParsedBody')
            ->with(self::identicalTo($expected))->willReturn($parsed);
        $rebodied->expects($seekable ? self::never() : self::once())->method('withParsedBody')
            ->with(self::identicalTo($expected))->willReturn($parsed);
        $rebodied->expects(self::never())->method('withBody');
        $parsed->expects(self::never())->method('withBody');
        $parsed->expects(self::never())->method('withParsedBody');
        foreach (
            [
                'withMethod',
                'withUri',
                'withRequestTarget',
                'withProtocolVersion',
                'withHeader',
                'withAddedHeader',
                'withoutHeader',
                'withAttribute',
                'withoutAttribute',
                'withCookieParams',
                'withQueryParams',
                'withUploadedFiles',
            ] as $method
        ) {
            $original->expects(self::never())->method($method);
            $rebodied->expects(self::never())->method($method);
            $parsed->expects(self::never())->method($method);
        }
        $response = $this->createStub(ResponseInterface::class);
        $terminal = $this->createMock(RequestHandlerInterface::class);
        $terminal->expects(self::once())->method('handle')->with(self::identicalTo($parsed))->willReturn($response);
        self::assertSame(
            $response,
            new FormBodyParserMiddleware($streams, true, 1024, 16, \strlen($payload))
                ->process($original, $terminal),
        );
        self::assertNotSame($original, $parsed);
        self::assertSame(['old' => 'value'], $original->getParsedBody());
        self::assertSame($expected, $parsed->getParsedBody());
        foreach ($metadata as $method => $value) {
            self::assertSame($original->{$method}(), $parsed->{$method}());
        }
        self::assertSame($body, $original->getBody());
        self::assertSame($seekable ? $body : $replacement, $parsed->getBody());
        self::assertSame($seekable ? 7 : 0, $parsed->getBody()->tell());
        if ($seekable || $replacementSeekable) {
            $parsed->getBody()->rewind();
        }
        self::assertSame($payload, $parsed->getBody()->getContents());
        self::assertLessThanOrEqual(\strlen($payload) + 1, \array_sum($reads));
    }

    /** @return iterable<string, array{string, bool, bool}> */
    public static function acceptedContentTypes(): iterable
    {
        foreach (
            [
                self::FORM,
                'Application/X-WWW-Form-Urlencoded',
                self::FORM . '; charset=UTF-8',
                self::FORM . '; CHARSET = "utf-8"',
                " \t" . self::FORM . "\t;\tcharset = UTF-8\t",
            ] as $index => $type
        ) {
            yield $index . '-seekable' => [$type, true, true];
            yield $index . '-nonseekable-to-seekable' => [$type, false, true];
            yield $index . '-nonseekable-to-nonseekable' => [$type, false, false];
        }
    }

    /** @param list<string> $types */
    #[DataProvider('invalidContentTypes')]
    public function testInvalidContentTypesPreserveOwningParserClassification(
        array $types,
        bool $json,
        string $expected,
    ): void {
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getHeader')->with('Content-Type')->willReturn($types);
        $request->method('hasHeader')->with('Content-Type')->willReturn(true);
        foreach (['getBody', 'withBody', 'withParsedBody'] as $method) {
            $request->expects(self::never())->method($method);
        }
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects(self::never())->method('createStream');
        $terminal = $this->createMock(RequestHandlerInterface::class);
        $terminal->expects(self::never())->method('handle');
        $pipeline = new Pipeline([
            new JsonBodyParserMiddleware($streams, $json, 32, 1024),
            new FormBodyParserMiddleware($streams, true, 1024, 16, 1024),
        ], $terminal, false, [], false);
        try {
            $pipeline->handle($request);
            self::fail('Invalid Content-Type must fail before body access.');
        } catch (BadFormException|BadJsonException $failure) {
            self::assertSame($expected, $failure::class);
            self::assertSame(
                match ($expected) {
                    BadFormException::class => BadFormException::invalid()->getMessage(),
                    BadJsonException::class => BadJsonException::invalid()->getMessage(),
                },
                $failure->getMessage(),
            );
            self::assertNull($failure->getPrevious());
        }
    }

    /** @return iterable<string, array{list<string>, bool, class-string}> */
    public static function invalidContentTypes(): iterable
    {
        $generic = [
            'present-without-values' => [],
            'empty' => [''],
            'multiple' => [self::FORM, self::FORM],
            'overlong' => [self::FORM . ';' . \str_repeat('x', 512)],
            'invalid-media' => ['application /x-www-form-urlencoded'],
            'comma-list' => [self::FORM . ', application/json'],
        ];
        $specific = [
            'unsupported-charset' => '; charset=iso-8859-1',
            'duplicate-charset' => '; charset=UTF-8; CHARSET=utf-8',
            'unknown-parameter' => '; private=value',
            'empty-parameter' => ';',
            'empty-charset' => '; charset=',
            'empty-quoted-charset' => '; charset=""',
            'missing-equals' => '; charset',
            'unterminated-quote' => '; charset="utf-8',
            'trailing-data' => '; charset="utf-8"suffix',
            'malformed-token' => '; charset=utf 8',
            'extra-parameter' => '; charset=utf-8; private=value',
        ];
        foreach ([false, true] as $json) {
            foreach ($generic as $name => $types) {
                yield $name . '-' . (int) $json => [
                    $types,
                    $json,
                    $json ? BadJsonException::class : BadFormException::class,
                ];
            }
            foreach ($specific as $name => $suffix) {
                yield $name . '-' . (int) $json => [[self::FORM . $suffix], $json, BadFormException::class];
            }
        }
    }

    #[DataProvider('invalidBodies')]
    public function testInvalidDecoderInputDoesNotPublishPartialData(
        string $payload,
        int $fields,
        int $depth,
        bool $seekable,
    ): void {
        $cursor = $seekable ? 2 : 0;
        $reads = [];
        $body = $this->stream($payload, $seekable, $cursor, $reads);
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getHeader')->with('Content-Type')->willReturn([self::FORM]);
        $request->method('getBody')->willReturn($body);
        $request->expects(self::never())->method('withParsedBody');
        $replacement = $this->createStub(StreamInterface::class);
        $rebodied = $this->createMock(ServerRequestInterface::class);
        $rebodied->expects(self::never())->method('withParsedBody');
        $request->expects($seekable ? self::never() : self::once())->method('withBody')
            ->with(self::identicalTo($replacement))->willReturn($rebodied);
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects($seekable ? self::never() : self::once())->method('createStream')
            ->with($payload)->willReturn($replacement);
        $terminal = $this->createMock(RequestHandlerInterface::class);
        $terminal->expects(self::never())->method('handle');
        try {
            new FormBodyParserMiddleware($streams, true, $fields, $depth, 1024)->process($request, $terminal);
            self::fail('Invalid form must not publish parsed data.');
        } catch (BadFormException $failure) {
            self::assertSame('CORETSIA_HTTP_BAD_FORM: http-bad-form', $failure->getMessage());
            self::assertNull($failure->getPrevious());
        }
        self::assertSame($seekable ? 2 : \strlen($payload), $cursor);
        self::assertNotEmpty($reads);
    }

    /** @return iterable<string, array{string, int, int, bool}> */
    public static function invalidBodies(): iterable
    {
        $cases = [
            'malformed' => ['safe=1&private=%GG', 10, 4],
            'duplicate' => ['safe=1&safe=2', 10, 4],
            'ambiguous' => ['safe=1&safe[x]=2', 10, 4],
            'too-many-fields' => ['a=1&b=2', 1, 4],
            'too-deep' => ['a[b][c]=1', 10, 1],
        ];
        foreach ($cases as $name => $case) {
            yield $name . '-seekable' => [...$case, true];
            yield $name . '-nonseekable' => [...$case, false];
        }
    }

    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfigurationFailsIndependentlyOfEnablement(
        int $fields,
        int $depth,
        int $bytes,
        bool $enabled,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('http-request-form-config-invalid');
        new FormBodyParserMiddleware(
            $this->createStub(StreamFactoryInterface::class),
            $enabled,
            $fields,
            $depth,
            $bytes,
        );
    }

    /** @return iterable<string, array{int, int, int, bool}> */
    public static function invalidConfigurations(): iterable
    {
        foreach (
            [
                [0, 16, 1024],
                [4097, 16, 1024],
                [1024, 0, 1024],
                [1024, 33, 1024],
                [1024, 16, 0],
                [1024, 16, 16_777_217],
            ] as $index => $limits
        ) {
            foreach ([false, true] as $enabled) {
                yield $index . '-' . (int) $enabled => [...$limits, $enabled];
            }
        }
    }

    #[DataProvider('streamFailureCases')]
    public function testStandaloneBodyBudgetAndInfrastructureFailureClassification(string $stage): void
    {
        $payload = 'value=123';
        $cursor = 0;
        $reads = [];
        $original = new \RuntimeException('private-stream-failure');
        $body = match ($stage) {
            'tell', 'read' => $this->createMock(StreamInterface::class),
            default => $this->stream($payload, $stage === 'overflow-seekable', $cursor, $reads),
        };
        if ($stage === 'tell' || $stage === 'read') {
            $body->method('isSeekable')->willReturn(false);
            if ($stage === 'tell') {
                $body->expects(self::once())->method('tell')->willThrowException($original);
                $body->expects(self::never())->method('read');
                $body->expects(self::never())->method('eof');
            } else {
                $body->method('tell')->willReturn(0);
                $body->method('isReadable')->willReturn(true);
                $body->method('eof')->willReturn(false);
                $body->expects(self::once())->method('read')->willThrowException($original);
            }
        }
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getHeader')->willReturnCallback(static fn (string $name): array => match ($name) {
            'Content-Type' => [self::FORM],
            'Content-Length' => ['1'],
            default => [],
        });
        $request->method('getBody')->willReturn($body);
        $request->expects(self::never())->method('withParsedBody');
        $streams = $this->createMock(StreamFactoryInterface::class);
        $factory = $streams->expects(
            \in_array($stage, ['factory', 'with-body'], true) ? self::once() : self::never(),
        )->method('createStream');
        if ($stage === 'factory') {
            $factory->with($payload)->willThrowException($original);
        } elseif ($stage === 'with-body') {
            $factory->with($payload)->willReturn($this->createStub(StreamInterface::class));
        }
        $mutation = $request->expects($stage === 'with-body' ? self::once() : self::never())->method('withBody');
        if ($stage === 'with-body') {
            $mutation->willThrowException($original);
        }
        $terminal = $this->createMock(RequestHandlerInterface::class);
        $terminal->expects(self::never())->method('handle');
        $overflow = \str_starts_with($stage, 'overflow');
        try {
            new FormBodyParserMiddleware($streams, true, 1024, 16, $overflow ? 8 : 1024)->process($request, $terminal);
            self::fail('Body admission failure must propagate.');
        } catch (\RuntimeException $failure) {
            self::assertSame($overflow ? BodyTooLargeException::class : \RuntimeException::class, $failure::class);
            self::assertSame(
                $overflow ? BodyTooLargeException::tooLarge()->getMessage() : 'http-request-body-stream-invalid',
                $failure->getMessage(),
            );
            self::assertNull($failure->getPrevious());
            self::assertNotSame($original, $failure);
        }
        if ($overflow) {
            self::assertSame([9], $reads);
            self::assertSame($stage === 'overflow-seekable' ? 0 : 9, $cursor);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function streamFailureCases(): iterable
    {
        foreach (['overflow-seekable', 'overflow-nonseekable', 'tell', 'read', 'factory', 'with-body'] as $stage) {
            yield $stage => [$stage];
        }
    }

    public function testRepeatedRequestsAndDownstreamFailureDoNotRetainParsedData(): void
    {
        $fixture = SystemEndpointRuntimeFixture::boot(
            'source',
            fn (string $class): object => $this->createStub($class),
        );
        try {
            $parser = new FormBodyParserMiddleware($fixture->factories(), true, 1024, 16, 1024);
            $response = $this->createStub(ResponseInterface::class);
            foreach (
                [
                    ['a=first', self::FORM, ['a' => 'first'], null, false],
                    ['a=failed', self::FORM, ['a' => 'failed'], new \Error('synthetic-downstream-error'), false],
                    [
                        'a=failed',
                        self::FORM,
                        ['a' => 'failed'],
                        new \RuntimeException('synthetic-downstream-failure'),
                        false,
                    ],
                    ['a=failed', self::FORM, ['a' => 'failed'], BadFormException::invalid(), false],
                    ['a=bad%GG', self::FORM, null, null, true],
                    ['raw', 'text/plain', null, null, false],
                    ['', self::FORM, [], null, false],
                    ['b=last', self::FORM, ['b' => 'last'], null, false],
                ] as [$payload, $type, $expected, $failure, $invalid]
            ) {
                $request = $fixture->request(
                    'POST',
                    '/form',
                    headers: ['Content-Type' => [$type]],
                    body: $fixture->factories()->stream($payload),
                );
                $terminal = $this->createMock(RequestHandlerInterface::class);
                if ($invalid) {
                    $terminal->expects(self::never())->method('handle');
                    try {
                        $parser->process($request, $terminal);
                        self::fail('Malformed form must not delegate.');
                    } catch (BadFormException $actual) {
                        self::assertSame('CORETSIA_HTTP_BAD_FORM: http-bad-form', $actual->getMessage());
                    }

                    continue;
                }
                $terminal->expects(self::once())->method('handle')->willReturnCallback(
                    static function (ServerRequestInterface $accepted) use (
                        $expected,
                        $failure,
                        $response,
                        $request,
                    ): ResponseInterface {
                        self::assertSame($expected, $accepted->getParsedBody());
                        self::assertNull($request->getParsedBody());
                        if ($failure !== null) {
                            throw $failure;
                        }

                        return $response;
                    },
                );
                try {
                    self::assertSame($response, $parser->process($request, $terminal));
                    self::assertNull($failure);
                } catch (\Throwable $actual) {
                    self::assertSame($failure, $actual);
                }
            }
            self::assertSame([], $fixture->container->get(ContextStore::class)->all());
            self::assertSame([], $fixture->runtime()->begins);
            self::assertSame([], $fixture->runtime()->completions);
            self::assertSame([], $fixture->recordingMeter()->increments);
            self::assertSame([], $fixture->recordingMeter()->observations);
            self::assertSame([], $fixture->logger()->records);
            self::assertNotInstanceOf(ResetInterface::class, $parser);
        } finally {
            $fixture->close();
        }
    }

    public function testParsedFormDoesNotAddContextOrRequestCompletionTelemetry(): void
    {
        $payload = 'secret=PRIVATE_PARSED_FORM_VALUE';
        $cursor = 0;
        $reads = [];
        $body = $this->stream($payload, true, $cursor, $reads);
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getMethod')->willReturn('POST');
        $request->method('getBody')->willReturn($body);
        $request->method('hasHeader')->willReturn(false);
        $request->method('getHeader')->willReturnCallback(
            static fn (string $name): array => $name === 'Content-Type' ? [self::FORM] : [],
        );
        $request->method('getParsedBody')->willReturn(null);
        $parsedRequest = $this->createStub(ServerRequestInterface::class);
        $parsedRequest->method('getParsedBody')->willReturn(['secret' => 'PRIVATE_PARSED_FORM_VALUE']);
        $parsedRequest->method('getBody')->willReturn($body);
        $request->expects(self::once())->method('withParsedBody')
            ->with(['secret' => 'PRIVATE_PARSED_FORM_VALUE'])->willReturn($parsedRequest);
        $request->expects(self::never())->method('withBody');
        $response = $this->createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(200);
        $terminal = $this->createMock(RequestHandlerInterface::class);
        $context = new ContextStore();
        $terminal->expects(self::once())->method('handle')->with(self::identicalTo($parsedRequest))
            ->willReturnCallback(
                static function (ServerRequestInterface $parsed) use (
                    $response,
                    $payload,
                    $context,
                ): ResponseInterface {
                    self::assertSame([], $context->all());
                    self::assertSame(['secret' => 'PRIVATE_PARSED_FORM_VALUE'], $parsed->getParsedBody());
                    self::assertSame($payload, $parsed->getBody()->getContents());

                    return $response;
                },
            );
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects(self::never())->method('createStream');
        $runtime = $this->createMock(KernelRuntimeInterface::class);
        $handle = new UnitOfWorkHandle([
            'attributes' => [],
            'correlationId' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            'type' => 'http',
            'uowId' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        ]);
        $runtime->expects(self::once())->method('beginUnitOfWork')->willReturn($handle);
        $runtime->expects(self::once())->method('afterUnitOfWork')
            ->with(self::identicalTo($handle), 'success', null)->willReturn([]);
        $telemetry = [];
        $meter = $this->createMock(MeterPortInterface::class);
        $meter->expects(self::once())->method('increment')
            ->willReturnCallback(static function (string $name, int $delta, array $labels) use (&$telemetry): void {
                $telemetry[] = [$name, $delta, $labels];
            });
        $meter->expects(self::once())->method('observe')
            ->willReturnCallback(static function (string $name, int $duration, array $labels) use (&$telemetry): void {
                $telemetry[] = [$name, $duration, $labels];
            });
        $logger = $this->createMock(LoggerInterface::class);
        foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'debug', 'log'] as $method) {
            $logger->expects(self::never())->method($method);
        }
        $logger->expects(self::once())->method('info')
            ->willReturnCallback(static function (string $event, array $context) use (&$telemetry): void {
                $telemetry[] = [$event, $context];
            });
        $span = $this->createMock(SpanInterface::class);
        $span->expects(self::exactly(3))->method('setAttribute')
            ->willReturnCallback(static function (string $name, mixed $value) use (&$telemetry): void {
                $telemetry[] = [$name, $value];
            });
        $span->expects(self::once())->method('end');
        foreach (['setAttributes', 'addEvent', 'recordException'] as $method) {
            $span->expects(self::never())->method($method);
        }
        $tracer = $this->createMock(TracerPortInterface::class);
        $tracer->expects(self::never())->method('inSpan');
        $tracer->expects(self::never())->method('currentSpan');
        $tracer->expects(self::once())->method('startSpan')->willReturnCallback(
            static function (string $name, array $attributes) use ($span, &$telemetry): SpanInterface {
                $telemetry[] = [$name, $attributes];

                return $span;
            },
        );
        $correlation = $this->createMock(CorrelationIdProviderInterface::class);
        $correlation->expects(self::never())->method('correlationId');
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
            new Pipeline([
                new FormBodyParserMiddleware($streams, true, 1024, 16, 1024),
            ], $terminal, false, [], false),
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
        self::assertCount(7, $telemetry);
        self::assertSame(['http.request', ['method' => 'POST']], $telemetry[0]);
        self::assertSame(
            ['http.request_total', 1, ['method' => 'POST', 'status' => 200, 'outcome' => 'success']],
            $telemetry[1]
        );
        self::assertSame('http.request_duration_ms', $telemetry[2][0]);
        self::assertSame(['method' => 'POST', 'status' => 200, 'outcome' => 'success'], $telemetry[2][2]);
        self::assertSame('http.request.completed', $telemetry[3][0]);
        self::assertSame([['method', 'POST'], ['status', 200], ['outcome', 'success']], \array_slice($telemetry, 4));
        self::assertSame([], $context->all());
        self::assertNull($request->getParsedBody());
        $exported = \json_encode($telemetry, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('PRIVATE_PARSED_FORM_VALUE', $exported);
        self::assertStringNotContainsString($payload, $exported);
        self::assertStringNotContainsString('secret', $exported);
    }

    /** @param list<int> $readLengths */
    private function stream(string $bytes, bool $seekable, int &$cursor, array &$readLengths): StreamInterface
    {
        $body = $this->createStub(StreamInterface::class);
        $body->method('isSeekable')->willReturn($seekable);
        $body->method('isReadable')->willReturn(true);
        $body->method('tell')->willReturnCallback(static function () use (&$cursor): int {
            return $cursor;
        });
        $body->method('rewind')->willReturnCallback(static function () use (&$cursor, $seekable): void {
            if (!$seekable) {
                throw new \RuntimeException('not-seekable');
            }
            $cursor = 0;
        });
        $body->method('seek')->willReturnCallback(static function (int $next) use (&$cursor, $seekable): void {
            if (!$seekable) {
                throw new \RuntimeException('not-seekable');
            }
            $cursor = $next;
        });
        $body->method('eof')->willReturnCallback(static function () use (&$cursor, $bytes): bool {
            return $cursor >= \strlen($bytes);
        });
        $body->method('read')->willReturnCallback(
            static function (int $length) use ($bytes, &$cursor, &$readLengths): string {
                $readLengths[] = $length;
                $chunk = \substr($bytes, $cursor, $length);
                $cursor += \strlen($chunk);

                return $chunk;
            },
        );
        $body->method('getContents')->willReturnCallback(static function () use ($bytes, &$cursor): string {
            $remaining = \substr($bytes, $cursor);
            $cursor = \strlen($bytes);

            return $remaining;
        });

        return $body;
    }
}
