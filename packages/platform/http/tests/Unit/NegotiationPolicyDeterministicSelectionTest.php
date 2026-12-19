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

namespace Coretsia\Platform\Http\Tests\Unit;

use Coretsia\Platform\Http\Exception\NotAcceptableException;
use Coretsia\Platform\Http\Negotiation\ContentNegotiationPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;

final class NegotiationPolicyDeterministicSelectionTest extends TestCase
{
    private const array DEFAULTS = [
        'enabled' => false,
        'supported' => ['json', 'html'],
        'default' => 'json',
        'allow_query_param' => true,
        'query_param_name' => '_format',
        'strict_accept' => false,
    ];

    public function testCanonicalDefaultsAndImmutableConstructorContract(): void
    {
        $configuration = require \dirname(__DIR__, 2) . '/config/http.php';
        self::assertSame(self::DEFAULTS, $configuration['negotiation']);
        $policy = self::policy($configuration['negotiation']);
        self::assertFalse($policy->enabled());
        $reflection = new \ReflectionClass($policy);
        self::assertTrue($reflection->isFinal());
        self::assertTrue($reflection->isReadOnly());
        $constructor = $reflection->getConstructor();
        self::assertNotNull($constructor);
        $parameters = [];
        foreach ($constructor->getParameters() as $parameter) {
            self::assertFalse($parameter->isOptional());
            self::assertFalse($parameter->allowsNull());
            self::assertFalse($parameter->isDefaultValueAvailable());
            self::assertFalse($parameter->isVariadic());
            self::assertFalse($parameter->isPassedByReference());
            $parameters[$parameter->getName()] = (string) $parameter->getType();
        }
        self::assertSame([
            'enabled' => 'bool',
            'supported' => 'array',
            'default' => 'string',
            'allowQueryParam' => 'bool',
            'queryParamName' => 'string',
            'strictAccept' => 'bool',
        ], $parameters);

        $publicMethods = \array_map(
            static fn (\ReflectionMethod $method): string => $method->getName(),
            $reflection->getMethods(\ReflectionMethod::IS_PUBLIC),
        );
        \sort($publicMethods);
        self::assertSame(['__construct', 'enabled', 'resolve'], $publicMethods);
        self::assertSame('bool', (string) $reflection->getMethod('enabled')->getReturnType());
        self::assertSame('?string', (string) $reflection->getMethod('resolve')->getReturnType());
        $resolveParameters = $reflection->getMethod('resolve')->getParameters();
        self::assertCount(1, $resolveParameters);
        self::assertSame(ServerRequestInterface::class, (string) $resolveParameters[0]->getType());
    }

    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfigurationFailsSafelyIndependentlyOfEnablement(
        array $overrides,
        string $reason,
    ): void {
        foreach ([false, true] as $enabled) {
            try {
                self::policy(['enabled' => $enabled, ...$overrides]);
                self::fail('Invalid negotiation configuration must never be admitted.');
            } catch (\InvalidArgumentException $exception) {
                self::assertSame(\InvalidArgumentException::class, $exception::class);
                self::assertSame($reason, $exception->getMessage());
                self::assertSame(0, $exception->getCode());
                self::assertNull($exception->getPrevious());
            }
        }
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidConfigurations(): iterable
    {
        foreach (
            [
                'empty' => [],
                'associative' => ['format' => 'json'],
                'sparse' => [1 => 'html'],
                'duplicate' => ['json', 'json'],
                'uppercase' => ['JSON'],
                'unsupported' => ['private-format'],
                'whitespace' => [' html'],
                'empty-token' => [''],
                'non-string' => [42],
                'nested' => [['json']],
            ] as $name => $formats
        ) {
            yield 'supported-' . $name => [
                ['supported' => $formats],
                'http-negotiation-supported-invalid',
            ];
        }
        foreach (['html', 'JSON', 'private-default', '', ' json'] as $default) {
            yield 'default-' . $default => [
                ['supported' => ['json'], 'default' => $default],
                'http-negotiation-default-invalid',
            ];
        }
        foreach (
            [
                'empty' => '',
                'digit-first' => '1format',
                'hyphen-first' => '-format',
                'dot' => '_format.other',
                'space' => '_format other',
                'bracket' => '_format[]',
                'non-ascii' => "f\xC3\xA9rmat",
                'control' => "_format\n",
                'too-long' => \str_repeat('a', 65),
            ] as $name => $value
        ) {
            yield 'param-' . $name => [
                ['query_param_name' => $value, 'allow_query_param' => false],
                'http-negotiation-query-param-name-invalid',
            ];
        }
    }

    public function testDisabledPolicyNeverInspectsRequest(): void
    {
        foreach ([false, true] as $query) {
            $request = $this->createMock(ServerRequestInterface::class);
            foreach (new \ReflectionClass(ServerRequestInterface::class)->getMethods() as $method) {
                $request->expects(self::never())->method($method->getName());
            }
            self::assertNull(
                self::policy([
                    'allow_query_param' => $query,
                    'strict_accept' => true,
                ])->resolve($request),
            );
        }
    }

    public function testValidCustomQueryNamesAndDisabledQueryParticipation(): void
    {
        foreach (['a', '_format-9', '_' . \str_repeat('a', 61) . '-9'] as $name) {
            $policy = self::policy(['enabled' => true, 'query_param_name' => $name]);
            self::assertSame(
                'html',
                $policy->resolve(
                    $this->request(\rawurlencode($name) . '=html', null, readAccept: false),
                ),
            );
        }
        self::assertSame(
            'html',
            self::policy([
                'enabled' => true,
                'allow_query_param' => false,
                'strict_accept' => true,
            ])->resolve($this->request(null, ['text/html'])),
        );
    }

    #[DataProvider('validQueries')]
    public function testValidQueryWinsWithoutReadingAccept(string $query): void
    {
        $policy = self::policy(['enabled' => true, 'strict_accept' => true]);
        self::assertSame('html', $policy->resolve($this->request($query, null, readAccept: false)));
    }

    /** @return iterable<string, array{string}> */
    public static function validQueries(): iterable
    {
        yield 'exact' => ['_format=html'];
        yield 'encoded-name-and-value' => ['%5Ffor%6dat=%68t%6Dl'];
        yield 'unrelated-invalid-value' => ['other=%ZZ&other2=%FF&_format=html'];
        yield 'unrelated-brackets-and-bare-key' => ['other[]=x&flag&_format=html'];
        yield 'empty-segments' => ['&&_format=html&&'];
        yield 'byte-limit-inclusive' => ['_format=html&x=' . \str_repeat('a', 8192 - 15)];
        yield 'segment-limit-inclusive' => [\str_repeat('&', 1023) . '_format=html'];
        yield 'unrelated-semicolon' => ['other=x;y=z&_format=html'];
    }

    #[DataProvider('inadmissibleQueries')]
    public function testInadmissibleQueryFallsThroughToAccept(string $query): void
    {
        $policy = self::policy(['enabled' => true, 'strict_accept' => true, 'default' => 'html']);
        self::assertSame('json', $policy->resolve($this->request($query, ['application/json'])));
    }

    /** @return iterable<string, array{string}> */
    public static function inadmissibleQueries(): iterable
    {
        yield 'empty' => [''];
        yield 'absent' => ['other=html'];
        yield 'empty-segments' => ['&&'];
        yield 'case-sensitive-name' => ['_FORMAT=html'];
        yield 'uppercase-value' => ['_format=HTML'];
        yield 'unsupported' => ['_format=xml'];
        yield 'empty-value' => ['_format='];
        yield 'bare-name' => ['_format'];
        yield 'leading-space' => ['_format=%20html'];
        yield 'trailing-plus' => ['_format=html+'];
        yield 'nul' => ['_format=html%00'];
        yield 'double-encoded-name' => ['%255Fformat=html'];
        yield 'double-encoded-value' => ['_format=%2568tml'];
        yield 'repeated-identical' => ['_format=html&_format=html'];
        yield 'repeated-different' => ['_format=html&_format=json'];
        yield 'repeated-encoded-alias' => ['_format=html&%5Fformat=html'];
        yield 'bracket' => ['_format[]=html'];
        yield 'incomplete-bracket' => ['_format[=html'];
        yield 'encoded-bracket' => ['%5Fformat%5B0%5D=html'];
        yield 'nested-bracket' => ['_format%5Ba%5D%5Bb%5D=html'];
        yield 'bracket-with-valid-value' => ['_format=html&_format[]=html'];
        yield 'malformed-name' => ['other%=x&_format=html'];
        yield 'malformed-value' => ['_format=%GG'];
        yield 'invalid-utf8-name' => ['%FF=x&_format=html'];
        yield 'invalid-utf8-value' => ['_format=%FF'];
        yield 'no-semicolon-splitting' => ['other=x;_format=html'];
        yield 'extra-equals' => ['_format=html=json'];
        yield 'byte-limit-exceeded' => ['_format=html&x=' . \str_repeat('a', 8193 - 15)];
        yield 'byte-limit-exceeded-without-format' => ['x=' . \str_repeat('a', 8191)];
        yield 'segment-limit-exceeded' => [\str_repeat('&', 1024) . '_format=html'];
        yield 'segment-limit-exceeded-without-format' => [\str_repeat('&', 1024)];
    }

    public function testUriAuthorityIsIndependentOfParsedQueryAndConfiguredSupportedFormats(): void
    {
        $policy = self::policy(['enabled' => true, 'strict_accept' => true]);
        foreach (['%5Fformat=html' => 'html', '' => 'json'] as $query => $expected) {
            $uri = $this->createStub(UriInterface::class);
            $uri->method('getQuery')->willReturn($query);
            $request = $this->createStub(ServerRequestInterface::class);
            $request->method('getUri')->willReturn($uri);
            $request->method('getQueryParams')->willReturn(['_format' => $expected === 'html' ? 'json' : 'html']);
            $request->method('hasHeader')->willReturn(true);
            $request->method('getHeader')->willReturn(['application/json']);
            self::assertSame($expected, $policy->resolve($request));
        }

        self::assertSame(
            'json',
            self::policy([
                'enabled' => true,
                'supported' => ['json'],
                'strict_accept' => true,
            ])->resolve($this->request('_format=html', ['application/json'])),
        );
        self::assertSame('json', $policy->resolve($this->request('_format=json', null, readAccept: false)));
    }

    public function testAbsentAcceptUsesConfiguredDefaultIndependentlyOfStrictModeAndOrder(): void
    {
        foreach ([true, false] as $strict) {
            foreach ([['json', 'html'], ['html', 'json']] as $supported) {
                foreach (['json', 'html'] as $default) {
                    $policy = self::policy([
                        'enabled' => true,
                        'supported' => $supported,
                        'default' => $default,
                        'strict_accept' => $strict,
                    ]);
                    self::assertSame($default, $policy->resolve($this->request('', null)));
                }
            }
        }
    }

    public function testConfiguredSupportedSubsetRestrictsAcceptCandidates(): void
    {
        $policy = self::policy([
            'enabled' => true,
            'supported' => ['html'],
            'default' => 'html',
            'strict_accept' => true,
        ]);
        self::assertSame('html', $policy->resolve($this->request('', null)));
        self::assertSame('html', $policy->resolve($this->request('', ['application/json;q=1, text/html;q=0.1'])));

        $this->expectException(NotAcceptableException::class);
        $this->expectExceptionMessage('CORETSIA_HTTP_NOT_ACCEPTABLE: http-not-acceptable');
        $policy->resolve($this->request('', ['application/json']));
    }

    /** @param list<string> $accept */
    #[DataProvider('acceptableRanges')]
    public function testAcceptQualityAndSpecificityAreDeterministic(
        array $accept,
        string $expected,
        array $supported = ['json', 'html'],
    ): void {
        $policy = self::policy(['enabled' => true, 'strict_accept' => true, 'supported' => $supported]);
        self::assertSame($expected, $policy->resolve($this->request('', $accept)));
    }

    /** @return iterable<string, array{0: list<string>, 1: string, 2?: list<string>}> */
    public static function acceptableRanges(): iterable
    {
        yield 'json' => [['application/json'], 'json'];
        yield 'case-insensitive-html' => [['TEXT/HTML'], 'html'];
        yield 'separate-fields' => [['application/json;q=0.2', 'text/html;q=0.8'], 'html'];
        yield 'type-wildcard' => [['text/*'], 'html'];
        yield 'global-wildcard' => [['*/*'], 'json'];
        yield 'global-wildcard-reversed-order' => [['*/*'], 'html', ['html', 'json']];
        yield 'arrival-order-not-preference' => [['text/html, application/json'], 'json'];
        yield 'specificity-not-cross-candidate-tiebreak' => [['text/html, application/*'], 'json'];
        yield 'configured-order-not-default' => [['application/json, text/html'], 'html', ['html', 'json']];
        yield 'ows' => [[" \t, text/html \t;\t Q=0.9 , application/json;q=0.1, \t"], 'html'];
        yield 'unsupported-range' => [['image/png, text/html'], 'html'];
        yield 'suffix-not-alias' => [['application/problem+json, text/html'], 'html'];
        yield 'partial-wildcard-not-alias' => [['application/*+json, text/html'], 'html'];
        yield 'quoted-delimiters' => [['image/png;note="a,b;c", text/html'], 'html'];
        yield 'quoted-pairs' => [['image/png;note="a\"b\\\\c,;", text/html'], 'html'];
        yield 'other-parameter-does-not-match' => [['application/json;profile=v, text/html;q=0.1'], 'html'];
        yield 'html-other-parameter-does-not-match' => [
            ['text/html;charset=UTF-8;profile=v, application/json;q=0.1'],
            'json',
        ];
        yield 'json-charset-does-not-match' => [['application/json;charset=UTF-8, text/html;q=0.1'], 'html'];
        yield 'html-unsupported-charset-does-not-match' => [
            ['text/html;charset=latin1, application/json;q=0.1'],
            'json',
        ];
        foreach (['text/html', 'text/*', '*/*'] as $range) {
            yield 'charset-' . $range => [[$range . ';CHARSET="UtF-8", application/json;q=0.1'], 'html'];
            yield 'quoted-pair-' . $range => [[$range . ';charset="UT\\F-8", application/json;q=0.1'], 'html'];
            yield 'decode-once-' . $range => [[$range . ';charset="UT\\\\F-8", application/json;q=0.1'], 'json'];
            yield 'charset-no-percent-decoding-' . $range => [
                [$range . ';charset="UTF%2D8", application/json;q=0.1'],
                'json',
            ];
        }
        yield 'exact-over-type' => [['application/*;q=1, application/json;q=0.1, text/html;q=0.2'], 'html'];
        yield 'type-over-global' => [['*/*;q=1, application/*;q=0.1, text/html;q=0.2'], 'html'];
        yield 'parameter-specificity' => [
            ['text/html;q=1, text/html;charset=UTF-8;q=0.2, application/json;q=0.3'],
            'json',
        ];
        yield 'range-specificity-before-parameter-count' => [
            ['text/*;charset=UTF-8;q=1, text/html;q=0.1, application/json;q=0.2'],
            'json',
        ];
        yield 'zero-excludes-exact' => [['application/json;q=0, */*;q=1'], 'html'];
        yield 'zero-excludes-type' => [['application/*;q=0., */*;q=1'], 'html'];
        yield 'zero-excludes-charset' => [['text/html;charset=UTF-8;q=0.000, text/html;q=1, */*;q=0.5'], 'json'];
        yield 'duplicate-minimum' => [['application/json;q=0.9, APPLICATION/JSON;q=0.1, text/html;q=0.5'], 'html'];
        yield 'duplicate-minimum-reversed' => [
            ['APPLICATION/JSON;q=0.1, text/html;q=0.5, application/json;q=0.9'],
            'html',
        ];
        yield 'charset-duplicate-minimum' => [
            ['text/html;charset=UTF-8;q=1, TEXT/HTML;CHARSET="utf-8";q=0, application/json;q=0.001'],
            'json',
        ];
        yield 'integer-quality-precision' => [['application/json;q=0.998, text/html;q=0.999'], 'html'];
        yield 'integer-quality-tie' => [['application/json;q=0.5, text/html;q=0.500'], 'json'];
        foreach (['1', '1.', '1.0', '1.00', '1.000'] as $quality) {
            yield 'max-quality-' . $quality => [['application/json;q=0.999, text/html;q=' . $quality], 'html'];
        }
        foreach (['0', '0.', '0.0', '0.00', '0.000'] as $quality) {
            yield 'zero-quality-' . $quality => [['application/json;q=' . $quality . ', text/html;q=0.001'], 'html'];
        }
        foreach (['0.1', '0.10', '0.100'] as $quality) {
            yield 'fraction-' . $quality => [['application/json;q=0.099, text/html;q=' . $quality], 'html'];
        }
        yield 'minimum-positive-quality' => [['application/json;q=0, text/html;q=0.001'], 'html'];
        yield 'byte-limit-inclusive' => [['text/html' . \str_repeat(' ', 8192 - 9)], 'html'];
        yield 'logical-comma-byte-limit-inclusive' => [['text/html', \str_repeat(' ', 8192 - 10)], 'html'];
        yield 'field-limit-inclusive' => [[...\array_fill(0, 127, ''), 'text/html'], 'html'];
        yield 'segment-limit-inclusive' => [[\str_repeat(',', 127) . 'text/html'], 'html'];
        yield 'aggregate-segment-limit-inclusive' => [
            [\str_repeat(',', 63), \str_repeat(',', 63) . 'text/html'],
            'html',
        ];
    }

    /** @param list<mixed> $accept */
    #[DataProvider('unacceptableRanges')]
    public function testSameInadmissibleAcceptRejectsStrictlyOrFallsBackLeniently(array $accept): void
    {
        $overrides = ['enabled' => true, 'default' => 'html'];
        self::assertSame('html', self::policy($overrides)->resolve($this->request('', $accept)));

        try {
            self::policy([...$overrides, 'strict_accept' => true])->resolve($this->request('', $accept));
            self::fail('Present inadmissible Accept must fail in strict mode.');
        } catch (NotAcceptableException $exception) {
            self::assertSame('CORETSIA_HTTP_NOT_ACCEPTABLE', $exception->errorCode());
            self::assertSame('http-not-acceptable', $exception->reason());
            self::assertSame('CORETSIA_HTTP_NOT_ACCEPTABLE: http-not-acceptable', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }

    /** @return iterable<string, array{list<mixed>}> */
    public static function unacceptableRanges(): iterable
    {
        yield 'no-fields' => [[]];
        yield 'empty-field' => [['']];
        yield 'only-empty-segments' => [[", ,\t,"]];
        yield 'unsupported' => [['image/png']];
        yield 'suffix' => [['application/problem+json']];
        yield 'partial-wildcard' => [['application/*+json']];
        yield 'unmatched-media-parameter' => [['application/json;profile=x']];
        yield 'all-excluded' => [['application/json;q=0, text/html;q=0, */*;q=1']];
        yield 'non-string-value' => [['application/json', 42]];
        yield 'non-ascii' => [["application/json, image/\xC3\xA9"]];
        yield 'control-byte' => [["application/json\0"]];
        yield 'del' => [["application/json\x7f"]];
        yield 'crlf' => [["application/json,\r\ntext/html"]];
        yield 'malformed-wildcard' => [['application/json, */json']];
        yield 'missing-subtype' => [['application/json, text/']];
        yield 'invalid-token' => [['application/json, image/(png)']];
        yield 'unquoted-delimiter' => [['application/json, image/png;p=a:b']];
        yield 'duplicate-parameter' => [['application/json, text/html;charset=UTF-8;CHARSET=utf-8']];
        yield 'duplicate-quality' => [['application/json;q=1;Q=1']];
        yield 'quality-not-final' => [['application/json;q=1;profile=x']];
        yield 'whitespace-before-slash' => [['application/json, text /html']];
        yield 'whitespace-after-slash' => [["application/json, text/\thtml"]];
        yield 'whitespace-before-equals' => [['application/json, text/html;charset =UTF-8']];
        yield 'whitespace-after-equals' => [["application/json, text/html;charset=\tUTF-8"]];
        yield 'unterminated-quote' => [['application/json, image/png;p="a,b']];
        yield 'quoted-string-across-fields' => [['application/json, image/png;p="a', 'b"']];
        yield 'quoted-pair-across-fields' => [['application/json, image/png;p="a\\', 'b"']];
        yield 'quote-inside-token' => [['application/json, image/png;p=a"b"']];
        yield 'quoted-pair-control' => [["application/json, image/png;p=\"a\\\x01b\""]];
        foreach (
            [
                '',
                '+1',
                '-0',
                '.5',
                '00',
                '01',
                '0.0000',
                '1.0000',
                '1.001',
                '2',
                '0e0',
                '1e-1',
                '"0.5"',
            ] as $quality
        ) {
            yield 'invalid-quality-' . $quality => [['application/json, text/html;q=' . $quality]];
        }
        yield 'byte-limit-exceeded' => [['application/json' . \str_repeat(' ', 8193 - 16)]];
        yield 'logical-comma-byte-limit-exceeded' => [['application/json', \str_repeat(' ', 8193 - 17)]];
        yield 'field-limit-exceeded' => [[...\array_fill(0, 128, ''), 'application/json']];
        yield 'segment-limit-exceeded' => [[\str_repeat(',', 128) . 'application/json']];
        yield 'aggregate-segment-limit-exceeded' => [[\str_repeat(',', 64), \str_repeat(',', 63) . 'application/json']];
    }

    private static function policy(array $overrides = []): ContentNegotiationPolicy
    {
        $config = [...self::DEFAULTS, ...$overrides];

        return new ContentNegotiationPolicy(
            $config['enabled'],
            $config['supported'],
            $config['default'],
            $config['allow_query_param'],
            $config['query_param_name'],
            $config['strict_accept'],
        );
    }

    /**
     * A null query means URI access is forbidden. A null Accept means the header is absent.
     *
     * @param list<mixed>|null $accept
     */
    private function request(?string $query, ?array $accept, bool $readAccept = true): ServerRequestInterface
    {
        $request = $this->createMock(ServerRequestInterface::class);
        if ($query === null) {
            $request->expects(self::never())->method('getUri');
        } else {
            $uri = $this->createMock(UriInterface::class);
            $uri->expects(self::once())->method('getQuery')->willReturn($query);
            $request->expects(self::once())->method('getUri')->willReturn($uri);
        }
        $request->expects($readAccept ? self::once() : self::never())
            ->method('hasHeader')->with('Accept')->willReturn($accept !== null);
        $request->expects($readAccept && $accept !== null ? self::once() : self::never())
            ->method('getHeader')->with('Accept')->willReturn($accept ?? []);
        foreach (new \ReflectionClass(ServerRequestInterface::class)->getMethods() as $method) {
            if (!\in_array($method->getName(), ['getUri', 'hasHeader', 'getHeader'], true)) {
                $request->expects(self::never())->method($method->getName());
            }
        }

        return $request;
    }
}
