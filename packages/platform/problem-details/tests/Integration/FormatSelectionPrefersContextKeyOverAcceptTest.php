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
use Coretsia\Foundation\Context\ContextStore;
use Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

final class FormatSelectionPrefersContextKeyOverAcceptTest extends TestCase
{
    #[DataProvider('availabilityCases')]
    public function testAvailabilityAndContextPrecedeEveryAcceptRead(
        bool $jsonEnabled,
        bool $htmlEnabled,
        ?string $contextValue,
        string $accept,
        int $status,
        ?string $expected,
    ): void {
        $this->expectOutputString('');
        $context = $this->createMock(ContextAccessorInterface::class);
        $context->expects(self::never())->method('has');
        if ($jsonEnabled && $htmlEnabled) {
            $context->expects(self::once())->method('get')
                ->with(ContextKeys::HTTP_RESPONSE_FORMAT)->willReturn($contextValue);
        } else {
            $context->expects(self::never())->method('get');
        }

        $request = $this->request([$accept], false);
        $selector = new ProblemDetailsRendererSelector($context, $jsonEnabled, $htmlEnabled);
        self::assertSame($jsonEnabled && $htmlEnabled, $selector->canVaryByAccept());
        self::assertSame($expected, $selector->select($request, $status));
    }

    /** @return iterable<string, array{bool, bool, ?string, string, int, ?string}> */
    public static function availabilityCases(): iterable
    {
        foreach (
            [
                'both-enabled' => [true, true],
                'json-only' => [true, false],
                'html-only' => [false, true],
                'both-disabled' => [false, false],
            ] as $mode => [$json, $html]
        ) {
            foreach (
                [
                    'json' => 'text/html',
                    'html' => 'application/problem+json',
                ] as $context => $accept
            ) {
                foreach ([404, 406] as $status) {
                    $expected = $json && $html ? $context : ($json ? 'json' : ($html ? 'html' : null));
                    yield $mode . '-' . $context . '-' . $status => [
                        $json,
                        $html,
                        $context,
                        $accept,
                        $status,
                        $expected,
                    ];
                }
            }
            if (!$json || !$html) {
                foreach (['text/html', 'application/problem+json'] as $accept) {
                    yield $mode . '-absent-' . $accept => [
                        $json,
                        $html,
                        null,
                        $accept,
                        404,
                        $json ? 'json' : ($html ? 'html' : null),
                    ];
                }
            }
        }
    }

    #[DataProvider('invalidContextValues')]
    public function testUnexpectedNonNullContextValuesFailClosedWithoutAcceptReads(mixed $value): void
    {
        $this->expectOutputString('');
        $context = $this->createMock(ContextAccessorInterface::class);
        $context->expects(self::never())->method('has');
        $context->expects(self::once())->method('get')->with(ContextKeys::HTTP_RESPONSE_FORMAT)->willReturn($value);

        self::assertSame(
            'json',
            new ProblemDetailsRendererSelector($context, true, true)->select($this->request(['text/html'], false), 404),
        );
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidContextValues(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['HTML'];
        yield 'space' => [' html'];
        yield 'unknown' => ['xml'];
        yield 'false' => [false];
        yield 'integer' => [0];
        yield 'array' => [['html']];
        yield 'object' => [new \stdClass()];
    }

    /** @param list<string>|null $fields */
    #[DataProvider('acceptCases')]
    public function testAbsentOrExplicitNullContextUsesBoundedActualRepresentationSelection(
        ?array $fields,
        string $expected,
    ): void {
        $this->expectOutputString('');
        foreach ([false, true] as $present) {
            $context = new ContextStore();
            if ($present) {
                $context->set(ContextKeys::HTTP_RESPONSE_FORMAT, null);
            }
            self::assertSame($present, $context->has(ContextKeys::HTTP_RESPONSE_FORMAT));
            $before = $context->all();
            $accessor = $this->createMock(ContextAccessorInterface::class);
            $accessor->expects(self::never())->method('has');
            $accessor->expects(self::once())->method('get')
                ->with(ContextKeys::HTTP_RESPONSE_FORMAT)->willReturnCallback($context->get(...));
            $selector = new ProblemDetailsRendererSelector($accessor, true, true);

            self::assertSame($expected, $selector->select($this->request($fields, true), 404));
            self::assertSame($before, $context->all());
        }
    }

    /** @return iterable<string, array{?list<string>, string}> */
    public static function acceptCases(): iterable
    {
        yield 'absent' => [null, 'json'];
        yield 'empty-present' => [[], 'json'];
        yield 'empty-field' => [[''], 'json'];
        yield 'html' => [['text/html'], 'html'];
        yield 'problem-json' => [['application/problem+json'], 'json'];
        yield 'unsupported' => [['image/png'], 'json'];
        yield 'application-json-is-not-an-alias' => [['application/json, text/html;q=0.1'], 'html'];
        yield 'suffix-wildcard-is-not-an-alias' => [['application/*+json, text/html;q=0.1'], 'html'];
        yield 'different-suffix' => [['application/vnd.example+json, text/html;q=0.1'], 'html'];
        yield 'problem-json-wins' => [['application/problem+json;q=0.9, text/html;q=0.1'], 'json'];
        yield 'html-wins' => [['application/problem+json;q=0.1, text/html;q=0.9'], 'html'];
        yield 'equal-positive-prefers-json' => [['text/html, application/problem+json'], 'json'];
        yield 'global-wildcard' => [['*/*'], 'json'];
        yield 'subtype-wildcard' => [['text/*'], 'html'];
        yield 'application-wildcard' => [['application/*'], 'json'];
        yield 'exact-exclusion' => [['*/*, application/problem+json;q=0'], 'html'];
        yield 'html-exclusion' => [['text/*, text/html;q=0'], 'json'];
        yield 'both-excluded' => [['application/problem+json;q=0, text/html;q=0'], 'json'];
        yield 'exact-over-wildcard' => [['text/*;q=1, text/html;q=0.2, application/problem+json;q=0.5'], 'json'];
        yield 'parameter-specific' => [
            ['text/html;q=0.2, text/html;charset=utf-8;q=1, application/problem+json;q=0.5'],
            'html',
        ];
        yield 'case-insensitive-charset' => [['TEXT/HTML;CHARSET="UTF-8"'], 'html'];
        yield 'wrong-charset' => [['text/html;charset=iso-8859-1'], 'json'];
        yield 'json-has-no-parameters' => [['application/problem+json;charset=utf-8, text/html;q=0.1'], 'html'];
        yield 'multiple-fields' => [['application/problem+json;q=0.2', 'text/html;q=0.8'], 'html'];
        yield 'minimum-equally-specific-quality' => [
            [
                'text/html;q=1',
                'text/html;q=0.2',
                'application/problem+json;q=0.5',
            ],
            'json',
        ];
        yield 'malformed-after-valid' => [['text/html', 'SYNTHETIC_PRIVATE_ACCEPT'], 'json'];
        yield 'malformed-quality' => [['text/html;q=1.1'], 'json'];
        yield 'quoted-field-boundary' => [['text/html', 'application/example;label="a', 'b"'], 'json'];
        yield 'quoted-pair-boundary' => [['text/html', 'application/example;label="a' . '\\', 'b"'], 'json'];
        yield 'field-limit' => [['text/html', ...\array_fill(0, 127, '')], 'html'];
        yield 'field-limit-exceeded' => [['text/html', ...\array_fill(0, 128, '')], 'json'];
        yield 'segment-limit' => [['text/html' . \str_repeat(',', 127)], 'html'];
        yield 'segment-limit-exceeded' => [['text/html' . \str_repeat(',', 128)], 'json'];
        yield 'byte-limit-with-comma' => [['text/html', \str_repeat(' ', 8182)], 'html'];
        yield 'byte-limit-exceeded-with-comma' => [['text/html', \str_repeat(' ', 8183)], 'json'];
    }

    #[DataProvider('missingContext406Cases')]
    public function test406WithoutCanonicalContextDoesNotEvaluateAccept(
        bool $jsonEnabled,
        bool $htmlEnabled,
        ?string $expected,
    ): void {
        $context = $this->createMock(ContextAccessorInterface::class);
        $context->expects(self::never())->method('has');
        $context->expects($jsonEnabled && $htmlEnabled ? self::once() : self::never())
            ->method('get')->with(ContextKeys::HTTP_RESPONSE_FORMAT)->willReturn(null);

        self::assertSame(
            $expected,
            new ProblemDetailsRendererSelector($context, $jsonEnabled, $htmlEnabled)
                ->select($this->request(['text/html'], false), 406),
        );
    }

    /** @return iterable<string, array{bool, bool, ?string}> */
    public static function missingContext406Cases(): iterable
    {
        yield 'both-enabled' => [true, true, 'json'];
        yield 'json-only' => [true, false, 'json'];
        yield 'html-only' => [false, true, 'html'];
        yield 'both-disabled' => [false, false, null];
    }

    #[DataProvider('inputFailures')]
    public function testOptionalInputFailuresSelectJsonOnceWithoutDiagnostics(string $stage): void
    {
        $this->expectOutputString('');
        $failure = new \RuntimeException('SYNTHETIC_PRIVATE_SELECTION_FAILURE');
        $context = $this->createMock(ContextAccessorInterface::class);
        $context->expects(self::never())->method('has');
        $getter = $context->expects(self::once())->method('get')->with(ContextKeys::HTTP_RESPONSE_FORMAT);
        if ($stage === 'context') {
            $getter->willThrowException($failure);
        } else {
            $getter->willReturn(null);
        }

        $request = $this->createMock(ServerRequestInterface::class);
        $this->forbidOtherRequestMethods($request);
        $has = $request->expects($stage === 'context' ? self::never() : self::once())
            ->method('hasHeader')->with('Accept');
        if ($stage === 'has-header') {
            $has->willThrowException($failure);
        } else {
            $has->willReturn(true);
        }
        $get = $request->expects($stage === 'get-header' ? self::once() : self::never())
            ->method('getHeader')->with('Accept');
        if ($stage === 'get-header') {
            $get->willThrowException($failure);
        }

        self::assertSame('json', new ProblemDetailsRendererSelector($context, true, true)->select($request, 404));
    }

    /** @return iterable<string, array{string}> */
    public static function inputFailures(): iterable
    {
        yield 'context' => ['context'];
        yield 'has-header' => ['has-header'];
        yield 'get-header' => ['get-header'];
    }

    public function testSharedSelectorDoesNotRetainPreviousPreferenceOrModifyContext(): void
    {
        $this->expectOutputString('');
        $context = new ContextStore();
        $selector = new ProblemDetailsRendererSelector($context, true, true);
        foreach (['html', 'json', null, 'html', null] as $format) {
            $context->reset();
            if ($format !== null) {
                $context->set(ContextKeys::HTTP_RESPONSE_FORMAT, $format);
            }
            $before = $context->all();
            self::assertSame(
                $format ?? 'json',
                $selector->select($this->request(['application/problem+json'], $format === null), 500),
            );
            self::assertSame($before, $context->all());
        }
        $reflection = new \ReflectionClass($selector);
        self::assertTrue($reflection->isReadOnly());
        foreach ($reflection->getMethods() as $method) {
            self::assertSame([], $method->getStaticVariables());
        }
    }

    /** @param list<string>|null $fields */
    private function request(?array $fields, bool $read): ServerRequestInterface
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $this->forbidOtherRequestMethods($request);
        $request->expects($read ? self::once() : self::never())
            ->method('hasHeader')->with('Accept')->willReturn($fields !== null);
        $request->expects($read && $fields !== null ? self::once() : self::never())
            ->method('getHeader')->with('Accept')->willReturn($fields ?? []);

        return $request;
    }

    private function forbidOtherRequestMethods(ServerRequestInterface&MockObject $request): void
    {
        foreach (new \ReflectionClass(ServerRequestInterface::class)->getMethods() as $method) {
            if (!\in_array($method->getName(), ['hasHeader', 'getHeader'], true)) {
                $request->expects(self::never())->method($method->getName());
            }
        }
    }
}
