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

use Coretsia\Contracts\Observability\Errors\ErrorDescriptor;
use Coretsia\Contracts\Observability\Errors\ErrorSeverity;
use Coretsia\Platform\ProblemDetails\Adapter\ErrorDescriptorToProblemDetailsAdapter;
use Coretsia\Platform\ProblemDetails\ProblemDetails;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsHtmlRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

final class ProblemDetailsHtmlDeterministicContractTest extends TestCase
{
    #[DataProvider('canonicalStatusCases')]
    public function testCanonicalHtmlHasExactBytesAndFixedContentType(int $status, string $title): void
    {
        $renderer = new ProblemDetailsHtmlRenderer();
        $problem = new ProblemDetails($status);
        $body = $renderer->render($problem);

        self::assertSame('text/html; charset=utf-8', ProblemDetailsHtmlRenderer::CONTENT_TYPE);
        self::assertSame('text/html; charset=utf-8', $renderer->contentType());
        self::assertSame(self::expectedHtml($status, $title), $body);
        self::assertSame(1, \preg_match('//u', $body));
        self::assertStringNotContainsString("\r", $body);
        self::assertStringNotContainsString("\xEF\xBB\xBF", $body);
        self::assertStringStartsWith("<!doctype html>\n", $body);
        self::assertStringEndsWith("</html>\n", $body);
        self::assertFalse(\str_ends_with($body, "\n\n"));
        self::assertSame(['status' => $status, 'title' => $title, 'type' => 'about:blank'], $problem->toArray());
    }

    /** @return iterable<string, array{int, string}> */
    public static function canonicalStatusCases(): iterable
    {
        yield 'bad-request' => [400, 'Bad Request'];
        yield 'forbidden' => [403, 'Forbidden'];
        yield 'not-found' => [404, 'Not Found'];
        yield 'method-not-allowed' => [405, 'Method Not Allowed'];
        yield 'not-acceptable' => [406, 'Not Acceptable'];
        yield 'internal-server-error' => [500, 'Internal Server Error'];
        yield 'service-unavailable' => [503, 'Service Unavailable'];
        yield 'unknown-client-error' => [499, 'HTTP Error'];
        yield 'unknown-server-error' => [599, 'HTTP Error'];
    }

    public function testRepeatedRenderingIsDeterministicAcrossEquivalentPublicModels(): void
    {
        $renderer = new ProblemDetailsHtmlRenderer();
        $otherRenderer = new ProblemDetailsHtmlRenderer();
        $first = new ProblemDetails(404);
        $equivalent = new ProblemDetails(404);

        self::assertNotSame($first, $equivalent);
        self::assertSame($first->toArray(), $equivalent->toArray());
        $expected = self::expectedHtml(404, 'Not Found');

        for ($iteration = 0; $iteration < 3; ++$iteration) {
            self::assertSame($expected, $renderer->render($first));
            self::assertSame(
                self::expectedHtml(503, 'Service Unavailable'),
                $renderer->render(new ProblemDetails(503)),
            );
            self::assertSame(self::expectedHtml(499, 'HTTP Error'), $renderer->render(new ProblemDetails(499)));
            self::assertSame($expected, $renderer->render($equivalent));
            self::assertSame($expected, $otherRenderer->render($equivalent));
            self::assertSame('text/html; charset=utf-8', $renderer->contentType());
        }

        self::assertSame(['status' => 404, 'title' => 'Not Found', 'type' => 'about:blank'], $first->toArray());
        self::assertSame($first->toArray(), $equivalent->toArray());
    }

    public function testRendererExposesOnlyThePublicModelInputAndRetainsNoState(): void
    {
        $reflection = new \ReflectionClass(ProblemDetailsHtmlRenderer::class);
        self::assertTrue($reflection->isFinal());
        self::assertNull($reflection->getConstructor());
        self::assertSame([], $reflection->getProperties());

        $publicMethods = \array_map(
            static fn (\ReflectionMethod $method): string => $method->getName(),
            $reflection->getMethods(\ReflectionMethod::IS_PUBLIC),
        );
        \sort($publicMethods);
        self::assertSame(['contentType', 'render'], $publicMethods);

        $render = $reflection->getMethod('render');
        self::assertFalse($render->isStatic());
        self::assertFalse($render->returnsReference());
        self::assertSame('string', (string) $render->getReturnType());
        $parameters = $render->getParameters();
        self::assertCount(1, $parameters);
        self::assertSame('problem', $parameters[0]->getName());
        self::assertSame(ProblemDetails::class, (string) $parameters[0]->getType());
        self::assertFalse($parameters[0]->allowsNull());
        self::assertFalse($parameters[0]->isOptional());
        self::assertFalse($parameters[0]->isVariadic());
        self::assertFalse($parameters[0]->isPassedByReference());

        $contentType = $reflection->getMethod('contentType');
        self::assertFalse($contentType->isStatic());
        self::assertSame('string', (string) $contentType->getReturnType());
        self::assertSame([], $contentType->getParameters());

        $model = new \ReflectionClass(ProblemDetails::class);
        self::assertTrue($model->isFinal());
        self::assertTrue($model->isReadOnly());
        $constructor = $model->getConstructor();
        self::assertNotNull($constructor);
        $modelParameters = $constructor->getParameters();
        self::assertCount(1, $modelParameters);
        self::assertSame('status', $modelParameters[0]->getName());
        self::assertSame('int', (string) $modelParameters[0]->getType());
        self::assertFalse($modelParameters[0]->isOptional());

        // Run the public operation before inspecting any retained method state.
        $renderer = new ProblemDetailsHtmlRenderer();
        self::assertSame(self::expectedHtml(400, 'Bad Request'), $renderer->render(new ProblemDetails(400)));
        self::assertSame('text/html; charset=utf-8', $renderer->contentType());
        self::assertSame([], \get_object_vars($renderer));
        foreach ($reflection->getMethods() as $method) {
            self::assertSame([], $method->getStaticVariables());
        }
    }

    public function testOnlyCanonicalStatusAndTitleReachHtmlFromErrorDescriptors(): void
    {
        $this->expectOutputString('');

        $adapter = new ErrorDescriptorToProblemDetailsAdapter();
        $renderer = new ProblemDetailsHtmlRenderer();
        // Synthetic canaries model already-admitted diagnostics; their presence
        // in an ErrorDescriptor does not authorize publication in the public model.
        $descriptors = [
            new ErrorDescriptor(
                code: 'SYNTHETIC_PRIVATE_CODE_ONE',
                message: 'SYNTHETIC_PRIVATE_MESSAGE <script>alert("SYNTHETIC_PRIVATE_MARKUP")</script>',
                severity: ErrorSeverity::Warning,
                httpStatus: 403,
                extensions: [
                    'note' => 'SYNTHETIC_PRIVATE_REQUEST_FRAGMENT',
                    'metadata' => ['marker' => 'SYNTHETIC_PRIVATE_EXTENSION_ONE'],
                ],
            ),
            new ErrorDescriptor(
                code: 'SYNTHETIC_PRIVATE_CODE_TWO',
                message: 'SYNTHETIC_PRIVATE_MESSAGE_TWO & "example"',
                severity: ErrorSeverity::Critical,
                httpStatus: 403,
                extensions: ['note' => 'SYNTHETIC_PRIVATE_EXTENSION_TWO'],
            ),
        ];

        foreach ($descriptors as $descriptor) {
            self::assertNotEmpty($descriptor->extensions());
            $problem = $adapter->map($descriptor);

            self::assertSame(['status' => 403, 'title' => 'Forbidden', 'type' => 'about:blank'], $problem->toArray());
            $body = $renderer->render($problem);
            self::assertSame(self::expectedHtml(403, 'Forbidden'), $body);
            self::assertStringNotContainsString('SYNTHETIC_PRIVATE_', $body);
            self::assertStringNotContainsString('<script', $body);
            self::assertStringNotContainsString('&lt;script', $body);
            self::assertSame($body, $renderer->render(new ProblemDetails(403)));
        }
    }

    public function testRendererRejectsDiagnosticAndRequestObjectsAsInput(): void
    {
        $this->expectOutputString('');

        $renderer = new ProblemDetailsHtmlRenderer();
        $render = new \ReflectionMethod($renderer, 'render');
        $request = $this->createMock(ServerRequestInterface::class);
        foreach (new \ReflectionClass(ServerRequestInterface::class)->getMethods() as $method) {
            $request->expects(self::never())->method($method->getName());
        }

        foreach (
            [
                new ErrorDescriptor('SYNTHETIC_PRIVATE_CODE', 'SYNTHETIC_PRIVATE_MESSAGE', httpStatus: 400),
                new \RuntimeException('SYNTHETIC_PRIVATE_THROWABLE'),
                $request,
                ['status' => 400, 'title' => 'SYNTHETIC_PRIVATE_TITLE'],
            ] as $input
        ) {
            try {
                $render->invoke($renderer, $input);
                self::fail('Only the canonical ProblemDetails model may enter the HTML renderer.');
            } catch (\TypeError) {
                self::assertSame(self::expectedHtml(400, 'Bad Request'), $renderer->render(new ProblemDetails(400)));
            }
        }
    }

    private static function expectedHtml(int $status, string $title): string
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
