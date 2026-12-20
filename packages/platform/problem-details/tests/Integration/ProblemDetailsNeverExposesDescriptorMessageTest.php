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
use Coretsia\Contracts\Observability\Errors\ErrorSeverity;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Platform\ProblemDetails\Adapter\ErrorDescriptorToProblemDetailsAdapter;
use Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware;
use Coretsia\Platform\ProblemDetails\ProblemDetails;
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

final class ProblemDetailsNeverExposesDescriptorMessageTest extends TestCase
{
    public function testDefaultConfigurationDoesNotEnablePublicDisclosure(): void
    {
        $packageRoot = \dirname(__DIR__, 2);

        self::assertSame([
            'renderers' => [
                'enabled' => [
                    'json' => true,
                    'html' => true,
                ],
            ],
            'metrics' => [
                'enabled' => false,
            ],
        ], require $packageRoot . '/config/problem_details.php');
        self::assertSame([
            'schemaVersion' => 1,
            'configRoot' => 'problem_details',
            'additionalKeys' => false,
            'keys' => [
                'renderers' => [
                    'required' => true,
                    'type' => 'map',
                    'additionalKeys' => false,
                    'keys' => [
                        'enabled' => [
                            'required' => true,
                            'type' => 'map',
                            'additionalKeys' => false,
                            'keys' => [
                                'json' => [
                                    'required' => true,
                                    'type' => 'bool',
                                ],
                                'html' => [
                                    'required' => true,
                                    'type' => 'bool',
                                ],
                            ],
                        ],
                    ],
                ],
                'metrics' => [
                    'required' => true,
                    'type' => 'map',
                    'additionalKeys' => false,
                    'keys' => [
                        'enabled' => [
                            'required' => true,
                            'type' => 'bool',
                        ],
                    ],
                ],
            ],
        ], require $packageRoot . '/config/rules.php');
    }

    /** @return iterable<string, array{int, string, string, string, bool}> */
    public static function disclosureStatuses(): iterable
    {
        foreach ([403 => 'Forbidden', 405 => 'Method Not Allowed'] as $status => $title) {
            foreach (['json', 'html', 'status-only'] as $format) {
                foreach (
                    [
                        'production' => ['prod', false],
                        'local' => ['local', false],
                        'local-debug' => ['local', true],
                        'dev-debug' => ['dev', true],
                    ] as $name => [$appEnv, $debug]
                ) {
                    yield $status . '-' . $format . '-' . $name => [
                        $status,
                        $title,
                        $format,
                        $appEnv,
                        $debug,
                    ];
                }
            }
        }
    }

    #[DataProvider('disclosureStatuses')]
    public function testSensitiveDescriptorAndRequestDataNeverReachRepeatedHttpResponses(
        int $status,
        string $title,
        string $format,
        string $appEnv,
        bool $debug,
    ): void {
        $environment = [
            'CORETSIA_BOOT_APP_ENV' => $appEnv,
            'CORETSIA_BOOT_DEBUG' => $debug ? 'true' : 'false',
        ];
        $previous = [];
        $previousEnv = $_ENV;
        $previousServer = $_SERVER;

        foreach ($environment as $key => $value) {
            $previous[$key] = \getenv($key);
        }

        try {
            foreach ($environment as $key => $value) {
                self::assertTrue(\putenv($key . '=' . $value));
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }

            $this->assertRepeatedResponsesDoNotDisclosePrivateData($status, $title, $format);
        } finally {
            foreach ($previous as $key => $value) {
                \putenv($value === false ? $key : $key . '=' . $value);
            }

            $_ENV = $previousEnv;
            $_SERVER = $previousServer;
        }
    }

    private function assertRepeatedResponsesDoNotDisclosePrivateData(
        int $status,
        string $title,
        string $format,
    ): void {
        $primary = new \RuntimeException('SYNTHETIC_THROWABLE_PRIVATE');
        $descriptor = new ErrorDescriptor(
            code: 'SYNTHETIC_ERROR_CODE',
            message: 'SYNTHETIC_MESSAGE_PRIVATE',
            severity: ErrorSeverity::Critical,
            httpStatus: $status,
            extensions: [
                'allowed_methods' => ['GET', 'POST'],
                'safe_note' => 'SYNTHETIC_EXTENSION_PRIVATE',
                'details' => ['example' => 'SYNTHETIC_NESTED_PRIVATE'],
            ],
        );
        $redactedDescriptor = new ErrorDescriptor(
            code: 'SYNTHETIC_REDACTED_CODE',
            message: 'Operation failed.',
            severity: ErrorSeverity::Critical,
            httpStatus: $status,
            extensions: [
                'allowed_methods' => ['GET', 'POST'],
                'safe_note' => 'SYNTHETIC_REDACTED_PRIVATE_VALUE',
                'details' => [
                    'recipient' => [
                        'hash' => null,
                        'kind' => 'pii',
                        'length' => null,
                        'mode' => 'placeholder',
                        'redacted' => true,
                        'schemaVersion' => 1,
                    ],
                ],
            ],
        );
        $handled = 0;
        $errors = $this->createMock(ErrorHandlerInterface::class);
        $errors->expects(self::exactly(12))->method('handle')->with(self::identicalTo($primary))
            ->willReturnCallback(
                static function () use ($descriptor, $redactedDescriptor, &$handled): ErrorDescriptor {
                    return $handled++ % 2 === 0 ? $descriptor : $redactedDescriptor;
                },
            );

        $privateBody = $this->createStub(StreamInterface::class);
        $privateBody->method('__toString')->willReturn('SYNTHETIC_RAW_REQUEST_BODY');

        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::never())->method('getBody')->willReturn($privateBody);
        $request->expects(self::never())->method('getHeaders')->willReturn([
            'Authorization' => ['Bearer SYNTHETIC_PRIVATE_CREDENTIAL'],
            'Cookie' => ['session=SYNTHETIC_PRIVATE_SESSION'],
        ]);
        $request->expects(self::never())->method('getParsedBody')->willReturn([
            'private' => 'SYNTHETIC_PARSED_BODY',
        ]);
        $request->expects(self::never())->method('getCookieParams')->willReturn([
            'session' => 'SYNTHETIC_PRIVATE_SESSION',
        ]);
        $request->expects(self::never())->method('getQueryParams')->willReturn([
            'private' => 'SYNTHETIC_PRIVATE_QUERY',
        ]);
        $request->expects(self::never())->method('getServerParams')->willReturn([
            'REMOTE_ADDR' => '192.0.2.10',
        ]);
        $request->expects(self::never())->method('getAttributes')->willReturn([
            'private' => 'SYNTHETIC_PRIVATE_ATTRIBUTE',
        ]);
        $request->expects(self::never())->method('getUri');
        $request->expects(self::never())->method('getRequestTarget');
        $request->expects(self::never())->method('getHeader');
        $request->expects(self::never())->method('getHeaderLine');
        $request->expects(self::never())->method('hasHeader');
        $downstream = $this->createMock(RequestHandlerInterface::class);
        $downstream->expects(self::exactly(12))->method('handle')->with(self::identicalTo($request))
            ->willThrowException($primary);

        $expectedHeaders = [
            match ($format) {
                'json' => ['Content-Type', 'application/problem+json'],
                'html' => ['Content-Type', 'text/html; charset=utf-8'],
                'status-only' => ['Content-Length', '0'],
            },
            ['Cache-Control', 'no-store'],
        ];

        if ($status === 405) {
            $expectedHeaders[] = ['Allow', 'GET, POST'];
        }

        if ($format !== 'status-only') {
            $expectedHeaders[] = ['Vary', 'Accept'];
        }

        $headers = [];
        $response = $this->createMock(ResponseInterface::class);
        $response->expects(self::exactly(12 * \count($expectedHeaders)))->method('withHeader')
            ->willReturnCallback(static function (
                string $name,
                string $value,
            ) use (&$headers, $response): ResponseInterface {
                $headers[] = [$name, $value];

                return $response;
            });
        $response->expects(self::exactly(12))->method('withBody')->willReturnSelf();
        $responses = $this->createMock(ResponseFactoryInterface::class);
        $responses->expects(self::exactly(12))->method('createResponse')->with($status)->willReturn($response);
        $bodies = [];
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects(self::exactly(12))->method('createStream')->willReturnCallback(
            function (string $body) use (&$bodies): StreamInterface {
                $bodies[] = $body;

                /** @var StreamInterface $stream */
                $stream = $this->createStub(StreamInterface::class);

                return $stream;
            },
        );
        $context = $this->createMock(ContextAccessorInterface::class);
        $context->expects(self::never())->method('has');

        if ($format === 'status-only') {
            $context->expects(self::never())->method('get');
        } else {
            $context->expects(self::exactly(12))->method('get')
                ->with(ContextKeys::HTTP_RESPONSE_FORMAT)
                ->willReturn($format);
        }

        $renderersEnabled = $format !== 'status-only';
        $middleware = new HttpErrorHandlingMiddleware(
            $errors,
            new ErrorDescriptorToProblemDetailsAdapter(),
            new ProblemDetailsJsonRenderer(),
            new ProblemDetailsHtmlRenderer(),
            new ProblemDetailsRendererSelector(
                $context,
                $renderersEnabled,
                $renderersEnabled,
            ),
            $responses,
            $streams,
            new NoopMeter(),
            false,
        );

        for ($attempt = 0; $attempt < 12; ++$attempt) {
            self::assertSame($response, $middleware->process($request, $downstream));
        }

        self::assertSame(12, $handled);
        self::assertCount(12, $bodies);
        self::assertSame(\array_merge(...\array_fill(0, 12, $expectedHeaders)), $headers);

        $expected = match ($format) {
            'json' => "{\"status\":{$status},\"title\":\"{$title}\",\"type\":\"about:blank\"}\n",
            'html' => <<<HTML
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
            'status-only' => '',
        };
        foreach ($bodies as $body) {
            self::assertSame($expected, $body);
            foreach (
                [
                    'SYNTHETIC_',
                    'detail',
                    'instance',
                    'extensions',
                    'schemaVersion',
                    'severity',
                    'allowed_methods',
                    'Operation failed.',
                    'placeholder',
                    'redacted',
                    'stacktrace',
                    '192.0.2.10',
                ] as $private
            ) {
                self::assertStringNotContainsString($private, $body);
            }
            if ($format === 'json') {
                self::assertSame(
                    ['status' => $status, 'title' => $title, 'type' => 'about:blank'],
                    \json_decode($body, true, flags: \JSON_THROW_ON_ERROR),
                );
            }
        }
        self::assertSame(
            [],
            \array_diff(\array_keys(new ProblemDetails($status)->toArray()), ['status', 'title', 'type']),
        );
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function rendererEnablement(): iterable
    {
        yield 'both-enabled' => [true, true];
        yield 'json-only' => [true, false];
        yield 'html-only' => [false, true];
        yield 'both-disabled' => [false, false];
    }

    #[DataProvider('rendererEnablement')]
    public function testHandlerFailureEmergencyResponseContainsNoRawErrorOrRequestData(
        bool $jsonEnabled,
        bool $htmlEnabled,
    ): void {
        $primary = new \RuntimeException('SYNTHETIC_THROWABLE_PRIVATE');
        $errors = $this->createMock(ErrorHandlerInterface::class);
        $errors->expects(self::once())->method('handle')->with(self::identicalTo($primary))
            ->willThrowException(new \RuntimeException('SYNTHETIC_MAPPER_PRIVATE'));
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::never())->method('getBody');
        $request->expects(self::never())->method('getHeaders');
        $request->expects(self::never())->method('getParsedBody');
        $request->expects(self::never())->method('hasHeader');
        $request->expects(self::never())->method('getHeader');
        $request->expects(self::never())->method('getHeaderLine');
        $downstream = $this->createMock(RequestHandlerInterface::class);
        $downstream->expects(self::once())->method('handle')->with(self::identicalTo($request))
            ->willThrowException($primary);
        $response = $this->createMock(ResponseInterface::class);
        $headers = [];
        $response->expects(self::exactly(2))->method('withHeader')
            ->willReturnCallback(static function (
                string $key,
                string $value,
            ) use (&$headers, $response): ResponseInterface {
                $headers[] = [$key, $value];

                return $response;
            });
        $response->expects(self::once())->method('withBody')->willReturnSelf();
        $responses = $this->createMock(ResponseFactoryInterface::class);
        $responses->expects(self::once())->method('createResponse')->with(500)->willReturn($response);
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects(self::once())->method('createStream')
            ->with("{\"status\":500,\"title\":\"Internal Server Error\",\"type\":\"about:blank\"}\n")
            ->willReturn($this->createStub(StreamInterface::class));
        $context = $this->createMock(ContextAccessorInterface::class);
        $context->expects(self::never())->method('get');
        $context->expects(self::never())->method('has');

        $middleware = new HttpErrorHandlingMiddleware(
            $errors,
            new ErrorDescriptorToProblemDetailsAdapter(),
            new ProblemDetailsJsonRenderer(),
            new ProblemDetailsHtmlRenderer(),
            new ProblemDetailsRendererSelector($context, $jsonEnabled, $htmlEnabled),
            $responses,
            $streams,
            new NoopMeter(),
            false,
        );

        self::assertSame($response, $middleware->process($request, $downstream));
        self::assertSame([
            ['Content-Type', 'application/problem+json'],
            ['Cache-Control', 'no-store'],
        ], $headers);
        self::assertSame(
            [],
            \array_diff(\array_keys(new ProblemDetails(500)->toArray()), ['status', 'title', 'type']),
        );
    }
}
