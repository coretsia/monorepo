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

namespace Coretsia\Platform\ProblemDetails\Tests\Contract;

use Coretsia\Contracts\Context\ContextAccessorInterface;
use Coretsia\Contracts\Observability\Errors\ErrorDescriptor;
use Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Platform\ProblemDetails\Adapter\ErrorDescriptorToProblemDetailsAdapter;
use Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware;
use Coretsia\Platform\ProblemDetails\ProblemDetails;
use Coretsia\Platform\ProblemDetails\Provider\ProblemDetailsServiceProvider;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsHtmlRenderer;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsJsonRenderer;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

final class CrossCuttingNoopDoesNotThrowTest extends TestCase
{
    public function testRepeatedAdaptationAndRenderingAreSafeWithoutObservabilityOrOutput(): void
    {
        $adapter = new ErrorDescriptorToProblemDetailsAdapter();
        $renderer = new ProblemDetailsJsonRenderer();
        $htmlRenderer = new ProblemDetailsHtmlRenderer();
        $expectedHtml = $htmlRenderer->render(new ProblemDetails(500));
        $expected = "{\"status\":500,\"title\":\"Internal Server Error\",\"type\":\"about:blank\"}\n";
        $descriptors = [
            new ErrorDescriptor(
                code: 'SYNTHETIC_FIRST_SECRET',
                message: 'SYNTHETIC_MESSAGE_PRIVATE',
                httpStatus: null,
                extensions: ['note' => 'SYNTHETIC_EXTENSION_PRIVATE'],
            ),
            new ErrorDescriptor(
                code: 'SYNTHETIC_SECOND_SECRET',
                message: 'SYNTHETIC_THROWABLE_PRIVATE',
                httpStatus: 302,
                extensions: ['other_note' => 'SYNTHETIC_OTHER_PRIVATE'],
            ),
        ];

        \ob_start();
        try {
            for ($attempt = 0; $attempt < 24; ++$attempt) {
                $problem = $adapter->map($descriptors[$attempt % 2]);

                self::assertSame(500, $problem->status());
                self::assertSame('Internal Server Error', $problem->title());
                self::assertSame('about:blank', $problem->type());
                self::assertSame($expected, $renderer->render($problem));
                self::assertSame($expected, new ProblemDetailsJsonRenderer()->render(new ProblemDetails(500)));
                self::assertSame($expectedHtml, $htmlRenderer->render($problem));
                self::assertSame($expectedHtml, new ProblemDetailsHtmlRenderer()->render(new ProblemDetails(500)));
            }
        } finally {
            $output = (string) \ob_get_clean();
        }

        self::assertSame('', $output);
        self::assertStringNotContainsString('SYNTHETIC_', $expected);
        self::assertStringNotContainsString('SYNTHETIC_', $expectedHtml);
    }

    public function testNoopAndThrowingMeterCannotInvalidateOrdinaryErrorResponses(): void
    {
        foreach (['json', 'html'] as $format) {
            foreach ([false, true] as $throwMeter) {
                $primary = new \RuntimeException('SYNTHETIC_PRIMARY_PRIVATE');
                $errors = $this->createMock(ErrorHandlerInterface::class);
                $errors->expects(self::once())->method('handle')->with(self::identicalTo($primary))
                    ->willReturn(new ErrorDescriptor('SYNTHETIC_ERROR', 'SYNTHETIC_MESSAGE_PRIVATE', httpStatus: 503));

                $context = $this->createMock(ContextAccessorInterface::class);
                $context->expects(self::never())->method('get');
                $context->expects(self::never())->method('has');

                $jsonRenderer = new ProblemDetailsJsonRenderer();
                $htmlRenderer = new ProblemDetailsHtmlRenderer();
                $renderer = $format === 'json' ? $jsonRenderer : $htmlRenderer;
                $body = $renderer->render(new ProblemDetails(503));

                $response = $this->createMock(ResponseInterface::class);
                $stream = $this->createStub(StreamInterface::class);
                $headers = [];
                $bodyApplied = false;

                $response->expects(self::exactly(2))->method('withHeader')
                    ->willReturnCallback(static function (
                        string $name,
                        string $value,
                    ) use (&$headers, $response): ResponseInterface {
                        $headers[] = [$name, $value];

                        return $response;
                    });
                $response->expects(self::once())->method('withBody')->with($stream)
                    ->willReturnCallback(static function (
                        StreamInterface $body,
                    ) use (&$bodyApplied, $response): ResponseInterface {
                        $bodyApplied = true;

                        return $response;
                    });

                $responses = $this->createMock(ResponseFactoryInterface::class);
                $responses->expects(self::once())->method('createResponse')->with(503)->willReturn($response);
                $streams = $this->createMock(StreamFactoryInterface::class);
                $streams->expects(self::once())->method('createStream')->with($body)->willReturn($stream);

                $attempts = [];
                $meter = new NoopMeter();
                if ($throwMeter) {
                    $meter = $this->createMock(MeterPortInterface::class);
                    $meter->expects(self::once())->method('increment')->willReturnCallback(
                        static function (
                            string $name,
                            int $delta,
                            array $labels,
                        ) use (&$attempts, &$bodyApplied): void {
                            $attempts[] = [$name, $delta, $labels, $bodyApplied];

                            throw new \RuntimeException('SYNTHETIC_METER_FAILURE');
                        },
                    );
                    $meter->expects(self::never())->method('observe');
                }

                $request = $this->createStub(ServerRequestInterface::class);
                $handler = $this->createMock(RequestHandlerInterface::class);
                $handler->expects(self::once())->method('handle')->with(self::identicalTo($request))
                    ->willThrowException($primary);

                $actual = new HttpErrorHandlingMiddleware(
                    $errors,
                    new ErrorDescriptorToProblemDetailsAdapter(),
                    $jsonRenderer,
                    $htmlRenderer,
                    new ProblemDetailsRendererSelector($context, $format === 'json', $format === 'html'),
                    $responses,
                    $streams,
                    $meter,
                    true,
                )->process($request, $handler);

                self::assertSame($response, $actual);
                self::assertTrue($bodyApplied);
                self::assertSame([
                    ['Content-Type', $renderer->contentType()],
                    ['Cache-Control', 'no-store'],
                ], $headers);
                self::assertSame(
                    $throwMeter ? [
                        ['http.error_render_total', 1, ['status' => 503, 'outcome' => $format], true],
                    ] : [],
                    $attempts,
                );
                self::assertStringNotContainsString('SYNTHETIC_', $body);
            }
        }
    }

    public function testProviderContributesNoObservabilityOrResetServicesAndNoExtraTags(): void
    {
        $definitions = new ContainerDefinitionBuilder();
        new ProblemDetailsServiceProvider()->define(
            $definitions,
            new ContainerDefinitionContext([
                'problem_details' => require \dirname(__DIR__, 2) . '/config/problem_details.php',
            ]),
        );
        $set = $definitions->build();
        $operations = $set->toDescriptorStream();

        self::assertSame(
            [
                ErrorDescriptorToProblemDetailsAdapter::class,
                ProblemDetailsJsonRenderer::class,
                ProblemDetailsHtmlRenderer::class,
                ProblemDetailsRendererSelector::class,
                HttpErrorHandlingMiddleware::class,
            ],
            \array_values(
                \array_column(
                    \array_filter(
                        $operations,
                        static fn (array $operation): bool => $operation['kind'] === 'service.class',
                    ),
                    'id',
                ),
            ),
        );

        $tags = \array_values(
            \array_filter(
                $operations,
                static fn (array $operation): bool => $operation['kind'] === 'tag',
            ),
        );
        self::assertCount(1, $tags);
        self::assertSame(ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE, $tags[0]['tag']);
        self::assertSame(HttpErrorHandlingMiddleware::class, $tags[0]['serviceId']);
        self::assertSame([], $tags[0]['meta']);
        self::assertNotContains(ReservedTags::KERNEL_RESET, \array_column($tags, 'tag'));
        self::assertSame(
            [],
            \array_values(
                \array_filter(
                    $operations,
                    static fn (array $operation): bool => \in_array($operation['kind'], ['alias', 'parameter'], true),
                ),
            ),
        );
    }

    public function testRuntimeComponentsHaveNoMutableRegistryOrResetLifecycle(): void
    {
        foreach (
            [
                ProblemDetails::class,
                ErrorDescriptorToProblemDetailsAdapter::class,
                ProblemDetailsJsonRenderer::class,
                ProblemDetailsHtmlRenderer::class,
                ProblemDetailsRendererSelector::class,
                ProblemDetailsServiceProvider::class,
                HttpErrorHandlingMiddleware::class,
            ] as $class
        ) {
            $reflection = new ReflectionClass($class);
            self::assertTrue($reflection->isFinal(), $class);
            self::assertFalse($reflection->hasMethod('reset'), $class);
            self::assertFalse($reflection->hasMethod('report'), $class);
            self::assertFalse($reflection->hasMethod('log'), $class);
            self::assertFalse($reflection->hasMethod('record'), $class);

            foreach ($reflection->getInterfaceNames() as $interface) {
                self::assertStringNotContainsString('ResetInterface', $interface);
            }
            foreach ($reflection->getProperties() as $property) {
                self::assertFalse($property->isStatic(), $class);
                self::assertTrue($property->isReadOnly(), $class);
            }
        }

        self::assertSame([], new ReflectionClass(ErrorDescriptorToProblemDetailsAdapter::class)->getProperties());
        self::assertSame([], new ReflectionClass(ProblemDetailsJsonRenderer::class)->getProperties());
        self::assertSame([], new ReflectionClass(ProblemDetailsHtmlRenderer::class)->getProperties());
        self::assertTrue(new ReflectionClass(ProblemDetailsRendererSelector::class)->isReadOnly());
        self::assertSame([], new ReflectionClass(ProblemDetailsServiceProvider::class)->getProperties());
    }

    public function testProductionSourceUsesOnlyAuthorizedContextAndMeterBoundaries(): void
    {
        $sourceRoot = \dirname(__DIR__, 2) . '/src';
        $count = 0;

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceRoot)) as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            ++$count;
            $relative = \str_replace('\\', '/', \substr($file->getPathname(), \strlen($sourceRoot) + 1));
            $source = \file_get_contents($file->getPathname());
            self::assertIsString($source);
            $code = '';
            $strings = '';

            foreach (\token_get_all($source) as $token) {
                if (\is_array($token) && $token[0] === \T_CONSTANT_ENCAPSED_STRING) {
                    $strings .= $token[1] . "\n";
                    self::assertDoesNotMatchRegularExpression(
                        '/\b(?:ContextStore|ContextWriterInterface)\b/i',
                        $token[1],
                    );
                }

                if (
                    \is_array($token)
                    && \in_array($token[0], [\T_COMMENT, \T_DOC_COMMENT, \T_CONSTANT_ENCAPSED_STRING], true)
                ) {
                    continue;
                }

                $code .= \is_array($token) ? $token[1] : $token;
            }

            $references = $code . "\n" . $strings;

            self::assertDoesNotMatchRegularExpression(
                '/\b(?:ContextStore|(?i:ContextWriterInterface)|'
                . 'UnitOfWork|ResetInterface|'
                . 'ErrorReporterPortInterface|LoggerInterface|TracerPortInterface|'
                . 'SpanInterface|error_log|trigger_error|syslog|fwrite|file_put_contents)\b/',
                $code,
            );

            if (
                !\in_array(
                    $relative,
                    [
                        'Renderer/ProblemDetailsRendererSelector.php',
                        'Provider/ProblemDetailsServiceProvider.php',
                    ],
                    true,
                )
            ) {
                self::assertDoesNotMatchRegularExpression('/\bContextAccessorInterface\b/i', $references);
            }

            if ($relative === 'Renderer/ProblemDetailsRendererSelector.php') {
                \preg_match_all('/\bContextKeys\s*::\s*([A-Z][A-Z0-9_]*)\b/', $code, $keys);
                self::assertSame(['HTTP_RESPONSE_FORMAT'], $keys[1]);
            } else {
                self::assertDoesNotMatchRegularExpression('/\bContextKeys\b/i', $references);
            }

            if (
                !\in_array(
                    $relative,
                    [
                        'Http/Middleware/HttpErrorHandlingMiddleware.php',
                        'Provider/ProblemDetailsServiceProvider.php',
                    ],
                    true,
                )
            ) {
                self::assertDoesNotMatchRegularExpression('/\bMeterPortInterface\b/i', $references);
            }

            if ($relative !== 'Http/Middleware/HttpErrorHandlingMiddleware.php') {
                self::assertDoesNotMatchRegularExpression('/->\s*increment\s*\(/', $code);
            }

            self::assertDoesNotMatchRegularExpression(
                '/->\s*(?:set|remove|clear|snapshot|observe)\s*\(/',
                $code,
            );
            self::assertDoesNotMatchRegularExpression(
                '/\b(?:echo|print|exit|die|var_dump|print_r)\b|'
                . '\b(?:report|log|record|startSpan|reset)\s*\(/',
                $code,
            );
        }

        self::assertSame(8, $count);
    }
}
