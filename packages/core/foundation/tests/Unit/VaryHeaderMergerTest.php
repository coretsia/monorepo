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

namespace Coretsia\Foundation\Tests\Unit;

use Coretsia\Foundation\Http\Header\VaryHeaderMerger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VaryHeaderMergerTest extends TestCase
{
    #[DataProvider('mergeCases')]
    public function testCanonicalMerge(?array $fieldValues, array $requiredHeaders, string $expected): void
    {
        self::assertSame($expected, VaryHeaderMerger::merge($fieldValues, $requiredHeaders));
    }

    /** @return iterable<string, array{?list<string>, non-empty-list<string>, string}> */
    public static function mergeCases(): iterable
    {
        yield 'absent' => [null, ['Accept', 'Origin'], 'Accept, Origin'];
        yield 'present-empty-array' => [[], ['Accept'], '*'];
        yield 'single-field' => [['Accept-Encoding'], ['Accept'], 'Accept-Encoding, Accept'];
        yield 'comma-separated' => [['Accept-Encoding, X-Mode'], ['Origin'], 'Accept-Encoding, X-Mode, Origin'];
        yield 'multiple-fields' => [
            ['Accept-Encoding', 'X-Mode, X-Variant'],
            ['Accept', 'Origin'],
            'Accept-Encoding, X-Mode, X-Variant, Accept, Origin',
        ];
        yield 'sp-and-htab-trimming' => [
            [" \tAccept-Encoding\t , \tX-Mode ", "\t Origin\t"],
            ['Accept', 'origin'],
            'Accept-Encoding, X-Mode, Origin, Accept',
        ];
        yield 'duplicates-retain-first-occurrence-and-casing' => [
            ['aCcEpT, Accept-Encoding', 'ACCEPT, accept-encoding, X-Mode'],
            ['accept', 'x-mode', 'Origin'],
            'aCcEpT, Accept-Encoding, X-Mode, Origin',
        ];
        yield 'required-order-and-deduplication' => [
            ['origin'],
            ['Accept', 'ACCEPT', 'Origin', 'Access-Control-Request-Method', 'Access-Control-Request-Headers'],
            'origin, Accept, Access-Control-Request-Method, Access-Control-Request-Headers',
        ];
        yield 'required-order-without-existing-fields' => [
            null,
            ['Origin', 'Accept', 'origin', 'X-Mode', 'x-mode'],
            'Origin, Accept, X-Mode',
        ];
        yield 'all-required-dimensions-present' => [
            ['ORIGIN, accept'],
            ['Accept', 'Origin'],
            'ORIGIN, accept',
        ];
        yield 'valid-token-punctuation' => [
            ["X-!#$%&'+.^_`|~"],
            ['Accept'],
            "X-!#$%&'+.^_`|~, Accept",
        ];
        yield 'wildcard' => [['*'], ['Accept', 'Origin'], '*'];
        yield 'wildcard-with-ows' => [[" \t*\t "], ['Accept'], '*'];
        yield 'wildcard-among-existing-tokens' => [['Accept-Encoding, *', 'Origin'], ['Accept'], '*'];
        yield 'wildcard-in-later-field' => [['Accept-Encoding', '*'], ['Accept'], '*'];
    }

    #[DataProvider('malformedFields')]
    public function testMalformedFieldsFailClosedWithoutDiagnostics(array $fieldValues): void
    {
        $this->expectOutputString('');

        self::assertSame('*', VaryHeaderMerger::merge($fieldValues, ['Accept', 'Origin']));
    }

    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function malformedFields(): iterable
    {
        yield 'empty-field' => [['']];
        yield 'whitespace-only' => [[" \t"]];
        yield 'empty-leading-token' => [[', Accept']];
        yield 'empty-interior-token' => [['Origin, , Accept']];
        yield 'empty-trailing-token' => [['Accept,']];
        yield 'empty-later-field' => [['Accept-Encoding', '']];
        yield 'embedded-space' => [['Accept, X Mode']];
        yield 'embedded-tab' => [["X-\tMode"]];
        yield 'quoted-token' => [['"Origin"']];
        yield 'colon' => [['Origin:']];
        yield 'slash' => [['X/Mode']];
        yield 'control-byte' => [["X-Mode\x1F"]];
        yield 'carriage-return' => [["Origin\r"]];
        yield 'line-feed' => [["Origin\n"]];
        yield 'non-ascii' => [["X-\xC3\xA9"]];
        yield 'non-string' => [['Origin', 42]];
        yield 'null' => [['Origin', null]];
        yield 'nested-array' => [['Origin', ['Accept']]];
        yield 'private-malformed-value' => [['Origin', 'SYNTHETIC_PRIVATE_VARY:invalid']];
    }

    public function testInvalidRequiredHeadersFailClosedWithoutDiagnostics(): void
    {
        $this->expectOutputString('');

        foreach ([[], ['header' => 'Accept'], ['*'], [''], [' Accept'], ['X Mode'], [42]] as $required) {
            self::assertSame('*', VaryHeaderMerger::merge(['Origin'], $required));
        }
    }

    public function testRepeatedMergesDoNotRetainInputState(): void
    {
        $fields = ['Accept-Encoding', 'aCcEpT'];
        $required = ['Accept', 'Origin'];

        for ($iteration = 0; $iteration < 3; ++$iteration) {
            self::assertSame('Accept-Encoding, aCcEpT, Origin', VaryHeaderMerger::merge($fields, $required));
            self::assertSame('Accept, Origin', VaryHeaderMerger::merge(null, $required));
            self::assertSame('*', VaryHeaderMerger::merge(['*'], $required));
            self::assertSame('*', VaryHeaderMerger::merge(['Origin,'], $required));
            self::assertSame('Origin, Accept', VaryHeaderMerger::merge(null, ['Origin', 'Accept']));
        }

        self::assertSame(['Accept-Encoding', 'aCcEpT'], $fields);
        self::assertSame(['Accept', 'Origin'], $required);

        $reflection = new \ReflectionClass(VaryHeaderMerger::class);
        self::assertTrue($reflection->isFinal());
        self::assertFalse($reflection->isInstantiable());
        self::assertSame([], $reflection->getProperties());
        foreach ($reflection->getMethods() as $method) {
            self::assertSame([], $method->getStaticVariables());
        }
    }
}
