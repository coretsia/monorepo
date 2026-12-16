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

use Coretsia\Platform\Http\Body\UrlEncodedFormDecoder;
use Coretsia\Platform\Http\Exception\BadFormException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class UrlEncodedFormDecoderTest extends TestCase
{
    /** @param array<array-key, mixed> $expected */
    #[DataProvider('acceptedForms')]
    public function testAcceptedFormsPreserveExactKeysValuesAndInsertionOrder(string $body, array $expected): void
    {
        self::assertSame($expected, UrlEncodedFormDecoder::decode($body, 32, 8));
    }

    /** @return iterable<string, array{string, array<array-key, mixed>}> */
    public static function acceptedForms(): iterable
    {
        yield 'empty-body' => ['', []];
        yield 'first-equals-only' => ['z=first=second&b=2&a=3', ['z' => 'first=second', 'b' => '2', 'a' => '3']];
        yield 'plus-percent-and-empty' => [
            'name=Coretsia+Framework&path=%2fapi%2Fv1&empty=&flag',
            ['name' => 'Coretsia Framework', 'path' => '/api/v1', 'empty' => '', 'flag' => ''],
        ];
        yield 'exactly-one-decoding-pass' => [
            'percent=%2526%253D%252B%2500&literal%255Bname%255D=%25GG&plus=%2B+',
            ['percent' => '%26%3D%2B%00', 'literal%5Bname%5D' => '%GG', 'plus' => '+ '],
        ];
        yield 'encoded-delimiters-are-data' => [
            'a%26b%3Dc=one%26two%3Dthree&next=x%3dy%26z',
            ['a&b=c' => 'one&two=three', 'next' => 'x=y&z'],
        ];
        yield 'semicolon-is-data' => ['a;b=c;d&other=x%3By', ['a;b' => 'c;d', 'other' => 'x;y']];
        yield 'all-leaves-remain-strings' => [
            'int=123&zero=0&float=1.25&negative=-4&yes=true&no=false&nil=null&json=%7B%22a%22%3A1%7D',
            [
                'int' => '123',
                'zero' => '0',
                'float' => '1.25',
                'negative' => '-4',
                'yes' => 'true',
                'no' => 'false',
                'nil' => 'null',
                'json' => '{"a":1}',
            ],
        ];
        yield 'utf8-names-and-values' => [
            '%E5%90%8D%E5%89%8D=%E6%97%A5%E6%9C%AC&caf%C3%A9=%C3%A9&ключ=значення',
            ['名前' => '日本', 'café' => 'é', 'ключ' => 'значення'],
        ];
        yield 'no-php-variable-name-normalization' => [
            'a.b=dot&a+b=space&a-b=hyphen&+edge+=kept&user[a.b]=x&user[a+b]=y',
            [
                'a.b' => 'dot',
                'a b' => 'space',
                'a-b' => 'hyphen',
                ' edge ' => 'kept',
                'user' => ['a.b' => 'x', 'a b' => 'y'],
            ],
        ];
        yield 'named-nested-maps' => [
            'user[name]=Coretsia&user[address][city]=Tokyo&user[active]=true',
            ['user' => ['name' => 'Coretsia', 'address' => ['city' => 'Tokyo'], 'active' => 'true']],
        ];
        yield 'percent-encoded-brackets' => [
            'user%5Bname%5D=Coretsia&tags%5b%5d=php&tags[]=http',
            ['user' => ['name' => 'Coretsia'], 'tags' => ['php', 'http']],
        ];
        yield 'explicit-numeric-indexes-and-terminal-append' => [
            'items[2]=two&items[]=three&items[0]=zero&items[]=four',
            ['items' => [2 => 'two', 3 => 'three', 0 => 'zero', 4 => 'four']],
        ];
        yield 'append-index-is-local-to-parent' => [
            'map[left][2]=a&map[right][]=b&map[left][]=c&map[right][]=d',
            ['map' => ['left' => [2 => 'a', 3 => 'c'], 'right' => ['b', 'd']]],
        ];
        yield 'named-keys-do-not-advance-append-index' => [
            'items[name]=named&items[]=zero&items[other]=other&items[]=one',
            ['items' => ['name' => 'named', 0 => 'zero', 'other' => 'other', 1 => 'one']],
        ];
        yield 'top-level-numeric-key-canonicalization' => [
            '4095=last&0=first&01=leading&%2B1=plus&-0=negative-zero&2[name]=nested',
            [
                4095 => 'last',
                0 => 'first',
                '01' => 'leading',
                '+1' => 'plus',
                '-0' => 'negative-zero',
                2 => ['name' => 'nested'],
            ],
        ];
        yield 'non-integer-coercible-top-level-decimal-string' => [
            '999999999999999999999999999999=value',
            ['999999999999999999999999999999' => 'value'],
        ];
        yield 'interleaved-maps-retain-insertion-order' => [
            'z[b]=1&a=2&z[a]=3&z[0]=4&b=5',
            ['z' => ['b' => '1', 'a' => '3', 0 => '4'], 'a' => '2', 'b' => '5'],
        ];
    }

    #[DataProvider('invalidForms')]
    public function testMalformedOrAmbiguousFormsThrowOnlyCanonicalBadFormException(string $body): void
    {
        self::assertInvalid($body, 32, 8);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidForms(): iterable
    {
        yield 'bare-percent-in-name' => ['bad%=value'];
        yield 'short-percent-in-value' => ['name=%A'];
        yield 'nonhex-percent-in-name' => ['bad%GG=value'];
        yield 'nonhex-percent-in-value' => ['name=%0G'];
        yield 'invalid-percent-after-valid-escape' => ['name=%20%'];
        yield 'invalid-utf8-name' => ['%FF=value'];
        yield 'invalid-utf8-value' => ['name=%C3%28'];
        yield 'invalid-utf8-raw' => ["name=\xff"];
        yield 'overlong-utf8' => ['name=%C0%AF'];
        yield 'utf8-surrogate' => ['name=%ED%A0%80'];
        yield 'decoded-nul-in-name' => ['bad%00name=value'];
        yield 'decoded-nul-in-value' => ['name=bad%00value'];
        yield 'raw-nul-in-value' => ["name=bad\0value"];
        yield 'empty-name' => ['=value'];
        yield 'empty-base-name' => ['[name]=value'];
        yield 'unclosed-bracket' => ['a[b=value'];
        yield 'unexpected-closing-bracket' => ['a]=value'];
        yield 'nested-opening-bracket-in-segment' => ['a[[b]]=value'];
        yield 'extra-closing-bracket' => ['a[b]]=value'];
        yield 'suffix-after-bracket' => ['a[b]suffix=value'];
        yield 'encoded-malformed-bracket' => ['a%5Bb=value'];
        yield 'single-empty-pair' => ['&'];
        yield 'leading-empty-pair' => ['&a=1'];
        yield 'consecutive-empty-pair' => ['a=1&&b=2'];
        yield 'trailing-empty-pair' => ['a=1&'];
        yield 'nonterminal-anonymous-append' => ['items[][name]=value'];
        yield 'multiple-anonymous-appends' => ['items[][]=value'];
        yield 'encoded-nonterminal-append' => ['items%5B%5D%5B0%5D=value'];
        yield 'duplicate-scalar' => ['a=1&a=2'];
        yield 'duplicate-identical-value' => ['a=1&a=1'];
        yield 'duplicate-explicit-map-assignment' => ['a[b]=1&a[b]=2'];
        yield 'duplicate-explicit-index-assignment' => ['a[0]=1&a[0]=2'];
        yield 'scalar-then-container' => ['a=1&a[b]=2'];
        yield 'container-then-scalar' => ['a[b]=1&a=2'];
        yield 'nested-scalar-then-container' => ['a[b]=1&a[b][c]=2'];
        yield 'nested-container-then-scalar' => ['a[b][c]=1&a[b]=2'];
        yield 'append-then-scalar' => ['a[]=1&a=2'];
        yield 'scalar-then-append' => ['a=1&a[]=2'];
        yield 'append-then-explicit-overwrite' => ['a[]=1&a[0]=2'];
        yield 'explicit-container-then-scalar' => ['a[0][name]=1&a[0]=2'];
        yield 'explicit-scalar-then-container' => ['a[0]=1&a[0][name]=2'];
        yield 'equivalent-percent-encoded-name' => ['name=1&n%61me=2'];
        yield 'equivalent-plus-and-percent-space' => ['a+b=1&a%20b=2'];
        yield 'equivalent-percent-encoded-bracket-path' => ['a[b]=1&a%5B%62%5D=2'];
        yield 'equivalent-numeric-index' => ['a[0]=1&a[%30]=2'];
        yield 'equivalent-top-level-integer-key' => ['0=1&%30=2'];
        yield 'negative-bracket-index' => ['a[-1]=value'];
        yield 'negative-zero-bracket-index' => ['a[-0]=value'];
        yield 'positive-sign-bracket-index' => ['a[%2B1]=value'];
        yield 'leading-zero-bracket-index' => ['a[01]=value'];
        yield 'out-of-range-bracket-index' => ['a[4096]=value'];
        yield 'large-integer-bracket-index' => ['a[' . \PHP_INT_MAX . ']=value'];
        yield 'integer-overflow-bracket-index' => ['a[999999999999999999999999999999]=value'];
        yield 'negative-top-level-integer-key' => ['-1=value'];
        yield 'out-of-range-top-level-integer-key' => ['4096=value'];
        yield 'large-top-level-integer-key' => [\PHP_INT_MAX . '=value'];
        yield 'negative-top-level-container' => ['-1[name]=value'];
        yield 'out-of-range-top-level-container' => ['4096[name]=value'];
        yield 'append-after-maximum-index' => ['a[4095]=last&a[]=overflow'];
        yield 'append-after-sparse-maximum-index' => ['a[4095]=last&a[0]=first&a[]=overflow'];
    }

    public function testExactFieldCountLimitsCountSubmittedPairsIncludingAppends(): void
    {
        self::assertSame(['tags' => ['a', 'b']], UrlEncodedFormDecoder::decode('tags[]=a&tags[]=b', 2, 1));
        self::assertInvalid('tags[]=a&tags[]=b&tags[]=c', 2, 1);
        self::assertSame(['one' => '1'], UrlEncodedFormDecoder::decode('one=1', 1, 1));
        self::assertInvalid('one=1&two=2', 1, 1);

        $pairs = [];
        $expected = [];
        for ($index = 0; $index < 4096; ++$index) {
            $name = 'field' . $index;
            $pairs[] = $name . '=v';
            $expected[$name] = 'v';
        }
        $body = \implode('&', $pairs);
        self::assertSame($expected, UrlEncodedFormDecoder::decode($body, 4096, 1));
        self::assertInvalid($body . '&overflow=v', 4096, 1);
    }

    public function testExactDepthLimitsExcludeTopLevelFieldAndIncludeTerminalAppend(): void
    {
        self::assertSame(['a' => 'v'], UrlEncodedFormDecoder::decode('a=v', 1, 1));
        self::assertSame(['a' => ['v']], UrlEncodedFormDecoder::decode('a[]=v', 1, 1));
        self::assertInvalid('a[b][]=v', 1, 1);
        self::assertSame(['a' => ['b' => ['v']]], UrlEncodedFormDecoder::decode('a[b][]=v', 1, 2));

        $name = 'root' . \str_repeat('[x]', 32);
        $expected = 'v';
        for ($depth = 0; $depth < 32; ++$depth) {
            $expected = ['x' => $expected];
        }
        self::assertSame(['root' => $expected], UrlEncodedFormDecoder::decode($name . '=v', 1, 32));
        self::assertInvalid($name . '[x]=v', 1, 32);
    }

    public function testExactDecodedFieldNameLimitIsMeasuredInBytesIncludingBrackets(): void
    {
        $name = \str_repeat('a', 256);
        self::assertSame([$name => 'v'], UrlEncodedFormDecoder::decode($name . '=v', 1, 1));
        self::assertInvalid($name . 'a=v', 1, 1);

        $encodedName = \str_repeat('%61', 256);
        self::assertSame([$name => 'v'], UrlEncodedFormDecoder::decode($encodedName . '=v', 1, 1));
        self::assertInvalid($encodedName . '%61=v', 1, 1);

        $utf8Name = \str_repeat('é', 128);
        self::assertSame([$utf8Name => 'v'], UrlEncodedFormDecoder::decode(\rawurlencode($utf8Name) . '=v', 1, 1));
        self::assertInvalid(\rawurlencode($utf8Name . 'a') . '=v', 1, 1);

        $nestedBase = \str_repeat('a', 253);
        self::assertSame([$nestedBase => ['b' => 'v']], UrlEncodedFormDecoder::decode($nestedBase . '[b]=v', 1, 1));
        self::assertInvalid($nestedBase . 'a[b]=v', 1, 1);
    }

    public function testExactNumericIndexAndAppendBoundaries(): void
    {
        self::assertSame(
            ['a' => [0 => 'first', 4094 => 'penultimate', 4095 => 'last']],
            UrlEncodedFormDecoder::decode('a[0]=first&a[4094]=penultimate&a[]=last', 3, 1),
        );
        self::assertInvalid('a[0]=first&a[4094]=penultimate&a[]=last&a[]=overflow', 4, 1);
        self::assertSame([0 => 'first', 4095 => 'last'], UrlEncodedFormDecoder::decode('0=first&4095=last', 2, 1));
        self::assertInvalid('4096=overflow', 1, 1);
        self::assertInvalid('a[4096]=overflow', 1, 1);
    }

    public function testPhpInputIniLimitsAndSeparatorsDoNotControlDecoder(): void
    {
        $script = <<<'PHP'
            require $argv[1];
            require $argv[2];

            echo json_encode([
                'ini' => [
                    ini_get('max_input_vars'),
                    ini_get('max_input_nesting_level'),
                    ini_get('arg_separator.input'),
                ],
                'parsed' => \Coretsia\Platform\Http\Body\UrlEncodedFormDecoder::decode(
                    'a=1&nested[x][y]=2&semi;name=v;w',
                    3,
                    2,
                ),
            ], JSON_THROW_ON_ERROR);
            PHP;
        $process = \proc_open(
            [
                \PHP_BINARY,
                '-n',
                '-d',
                'max_input_vars=1',
                '-d',
                'max_input_nesting_level=1',
                '-d',
                'arg_separator.input=";"',
                '-r',
                $script,
                '--',
                __DIR__ . '/../../src/Exception/BadFormException.php',
                __DIR__ . '/../../src/Body/UrlEncodedFormDecoder.php',
            ],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        \fclose($pipes[0]);
        $stdout = (string) \stream_get_contents($pipes[1]);
        $stderr = (string) \stream_get_contents($pipes[2]);
        \fclose($pipes[1]);
        \fclose($pipes[2]);
        self::assertSame(0, \proc_close($process), $stdout . $stderr);
        self::assertSame('', $stderr);
        self::assertSame(
            [
                'ini' => ['1', '1', ';'],
                'parsed' => ['a' => '1', 'nested' => ['x' => ['y' => '2']], 'semi;name' => 'v;w'],
            ],
            \json_decode($stdout, true, 512, \JSON_THROW_ON_ERROR),
        );
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFieldCountOverflowDoesNotAllocateCompletePairCollection(): void
    {
        // The body is already bounded and allocated before measuring decoder overhead.
        $body = 'first=value' . \str_repeat('&x', 500_000);
        self::assertLessThan(16_777_216, \strlen($body));
        \memory_reset_peak_usage();
        $before = \memory_get_usage();
        try {
            UrlEncodedFormDecoder::decode($body, 1, 1);
        } catch (BadFormException $failure) {
            $extraBytes = \memory_get_peak_usage() - $before;
            self::assertCanonicalFailure($failure);
            // A complete split would allocate an array with half a million entries.
            self::assertLessThan(1_048_576, $extraBytes);

            return;
        }

        self::fail('Field-count overflow must be rejected without building the complete pair collection.');
    }

    public function testRejectedFieldNamesValuesAndPayloadFragmentsAreAbsentFromCustomExceptionState(): void
    {
        $name = 'private-form-field-name';
        $value = 'private-form-field-value';
        $body = $name . '=' . $value . '&' . $name . '=private-rejected-value';
        try {
            UrlEncodedFormDecoder::decode($body, 2, 1);
        } catch (BadFormException $failure) {
            self::assertCanonicalFailure($failure);
            foreach ([$name, $value, 'private-rejected-value', $body] as $private) {
                self::assertStringNotContainsString($private, $failure->getMessage());
                self::assertStringNotContainsString($private, $failure->errorCode());
                self::assertStringNotContainsString($private, $failure->reason());
            }
            self::assertSame([], \get_object_vars($failure));
            $reflection = new \ReflectionClass($failure);
            foreach ($reflection->getProperties() as $property) {
                self::assertNotSame(BadFormException::class, $property->getDeclaringClass()->getName());
            }

            return;
        }

        self::fail('Expected canonical rejection of duplicate fields.');
    }

    private static function assertInvalid(string $body, int $maxFields, int $maxDepth): void
    {
        try {
            UrlEncodedFormDecoder::decode($body, $maxFields, $maxDepth);
        } catch (BadFormException $failure) {
            self::assertCanonicalFailure($failure);

            return;
        }

        self::fail('Expected canonical URL-encoded form validation failure.');
    }

    private static function assertCanonicalFailure(BadFormException $failure): void
    {
        $canonical = BadFormException::invalid();
        self::assertSame(BadFormException::class, $failure::class);
        self::assertSame('CORETSIA_HTTP_BAD_FORM: http-bad-form', $failure->getMessage());
        self::assertSame($canonical->getMessage(), $failure->getMessage());
        self::assertSame('CORETSIA_HTTP_BAD_FORM', $failure->errorCode());
        self::assertSame('http-bad-form', $failure->reason());
        self::assertSame(0, $failure->getCode());
        self::assertNull($failure->getPrevious());
    }
}
