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

use Coretsia\Foundation\Http\Negotiation\AcceptMediaTypeSelector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AcceptMediaTypeSelectorTest extends TestCase
{
    private const array CANDIDATES = [
        'json' => ['type' => 'application', 'subtype' => 'json', 'parameters' => []],
        'html' => ['type' => 'text', 'subtype' => 'html', 'parameters' => ['charset' => 'utf-8']],
    ];

    private const array PARAMETERIZED_CANDIDATES = [
        'document' => [
            'type' => 'application',
            'subtype' => 'vnd.example+json',
            'parameters' => [
                'profile' => 'CaseSensitive',
                'version' => '2',
                'charset' => 'UTF-8',
                'label' => 'a"b,c;d',
                'path' => 'a\\b',
                'empty' => '',
                'spaced' => 'two words',
            ],
        ],
        'fallback' => ['type' => 'application', 'subtype' => 'json', 'parameters' => []],
    ];

    #[DataProvider('selectionCases')]
    public function testSelectsByQualityAndSpecificity(array $fieldValues, ?string $expected): void
    {
        $this->expectOutputString('');

        self::assertSame($expected, AcceptMediaTypeSelector::select($fieldValues, self::CANDIDATES));
    }

    /** @return iterable<string, array{list<string>, ?string}> */
    public static function selectionCases(): iterable
    {
        yield 'exact-json' => [['application/json'], 'json'];
        yield 'exact-html' => [['text/html'], 'html'];
        yield 'case-insensitive-media-type' => [['TEXT/HTML'], 'html'];
        yield 'subtype-wildcard' => [['text/*'], 'html'];
        yield 'global-wildcard' => [['*/*'], 'json'];
        yield 'unsupported' => [['image/png'], null];
        yield 'q-value-ordering' => [['application/json;q=0.4, text/html;q=0.9'], 'html'];
        yield 'q-value-not-float-rounded' => [['text/html;q=0.998, application/json;q=0.999'], 'json'];
        yield 'smallest-positive-quality' => [['text/html;q=0.001'], 'html'];
        yield 'trailing-decimal-point-one' => [['text/html;q=1.'], 'html'];
        yield 'trailing-decimal-point-zero' => [['text/html;q=0.'], null];
        yield 'uppercase-quality-name' => [['text/html;Q=0.5'], 'html'];
        yield 'candidate-order-not-header-order' => [['text/html, application/json'], 'json'];
        yield 'equal-quality-across-media-specificities' => [['text/html;q=0.7, application/*;q=0.7'], 'json'];
        yield 'exact-over-subtype-wildcard' => [['text/*;q=1, text/html;q=0.2, application/json;q=0.5'], 'json'];
        yield 'subtype-wildcard-over-global' => [['*/*;q=1, application/*;q=0.2'], 'html'];
        yield 'higher-quality-less-specific-candidate' => [['text/html;q=0.2, application/*;q=0.8'], 'json'];
        yield 'exact-exclusion-over-wildcard' => [['*/*;q=1, application/json;q=0'], 'html'];
        yield 'subtype-exclusion-over-global' => [['*/*;q=1, text/*;q=0'], 'json'];
        yield 'all-excluded' => [['application/json;q=0, text/html;q=0'], null];
        yield 'global-exclusion' => [['*/*;q=0'], null];
        yield 'equal-specificity-minimum-quality' => [
            ['text/html;q=0.9, text/html;q=0.2, application/json;q=0.5'],
            'json',
        ];
        yield 'equal-specificity-minimum-quality-reversed' => [
            ['text/html;q=0.2, text/html;q=0.9, application/json;q=0.5'],
            'json',
        ];
        yield 'equal-specificity-exclusion' => [['text/html, text/html;q=0'], null];
        yield 'exact-over-global-exclusion' => [['*/*;q=0, text/html;q=0.5'], 'html'];
        yield 'matching-charset' => [['text/html;charset=UTF-8'], 'html'];
        yield 'quoted-charset' => [['text/html;CHARSET="UtF-8"'], 'html'];
        yield 'mismatching-charset' => [['text/html;charset=iso-8859-1'], null];
        yield 'parameter-not-present-in-candidate' => [['application/json;charset=utf-8'], null];
        yield 'charset-specific-exclusion' => [['text/html, text/html;charset=utf-8;q=0'], null];
        yield 'charset-specific-quality' => [
            ['text/html;q=0.2, text/html;charset=utf-8;q=1, application/json;q=0.5'],
            'html',
        ];
        yield 'multiple-field-values' => [['application/json;q=0.2', 'text/html;q=0.8'], 'html'];
        yield 'equal-specificity-across-fields' => [
            ['text/html;q=0.9', 'text/html;q=0.2', 'application/json;q=0.5'],
            'json',
        ];
        yield 'field-ows-and-empty-segments' => [[" \t, text/html\t, ", '', ' , '], 'html'];
    }

    public function testEqualPositiveQualitiesFollowTheSuppliedCandidateOrder(): void
    {
        $reverse = \array_reverse(self::CANDIDATES, true);

        foreach ([['*/*'], ['application/json, text/html'], ['text/html;q=0.5', 'application/json;q=0.5']] as $fields) {
            self::assertSame('json', AcceptMediaTypeSelector::select($fields, self::CANDIDATES));
            self::assertSame('html', AcceptMediaTypeSelector::select($fields, $reverse));
        }

        self::assertSame('json', AcceptMediaTypeSelector::select(['application/json;q=1, text/html;q=0.5'], $reverse));
        self::assertNull(AcceptMediaTypeSelector::select(['*/*;q=0'], $reverse));
    }

    #[DataProvider('parameterCases')]
    public function testMatchesGenericParameterSubsetsAndSpecificity(array $fieldValues, ?string $expected): void
    {
        $this->expectOutputString('');

        self::assertSame($expected, AcceptMediaTypeSelector::select($fieldValues, self::PARAMETERIZED_CANDIDATES));
    }

    /** @return iterable<string, array{list<string>, ?string}> */
    public static function parameterCases(): iterable
    {
        $document = 'application/vnd.example+json';
        $fallback = 'application/json;q=0.5';
        $parameters = ';profile=CaseSensitive;version=2;charset=utf-8;empty=""';

        yield 'candidate-extra-parameters-are-allowed' => [[$document], 'document'];
        yield 'one-parameter-subset' => [[$document . ';version=2'], 'document'];
        yield 'multiple-parameter-subset' => [[$document . ';VERSION=2;PROFILE=CaseSensitive'], 'document'];
        yield 'non-charset-value-is-case-sensitive' => [[$document . ';profile=casesensitive'], null];
        yield 'generic-token-exact-value' => [[$document . ';version=02'], null];
        yield 'generic-quoted-exact-value' => [[$document . ';profile="CaseSensitive"'], 'document'];
        yield 'quoted-spaces-preserved' => [[$document . ';spaced="two words"'], 'document'];
        yield 'quoted-spaces-not-trimmed' => [[$document . ';spaced="two words "'], null];
        yield 'empty-quoted-value' => [[$document . ';empty=""'], 'document'];
        yield 'unknown-parameter' => [[$document . ';unknown=value'], null];
        yield 'charset-case-insensitive' => [[$document . ';charset=utf-8'], 'document'];
        yield 'escaped-quote-and-quoted-delimiters' => [[$document . ';label="a\"b,c;d"'], 'document'];
        yield 'escaped-backslash' => [[$document . ';path="a\\\\b"'], 'document'];
        yield 'quoted-delimiters-with-multiple-field-values' => [
            [$document . ';label="a\"b,c;d";q=0.8', $fallback],
            'document',
        ];
        yield 'more-parameters-are-more-specific' => [
            [
                $document . ';profile=CaseSensitive;q=1, ' . $document . ';profile=CaseSensitive;version=2;q=0.1',
                $fallback,
            ],
            'fallback',
        ];
        yield 'more-specific-parameter-exclusion' => [
            [$document . ';profile=CaseSensitive;version=2;q=0, ' . $document . ';profile=CaseSensitive;q=1'],
            null,
        ];
        yield 'equally-specific-distinct-parameters-use-minimum-quality' => [
            [$document . ';profile=CaseSensitive;q=0.9', $document . ';version=2;q=0.2', $fallback],
            'fallback',
        ];
        yield 'exact-dominates-parameterized-subtype-wildcard' => [
            ['application/*' . $parameters . ';q=1, ' . $document . ';q=0, ' . $fallback],
            'fallback',
        ];
        yield 'exact-dominates-parameterized-subtype-wildcard-reversed' => [
            [$document . ';q=0, application/*' . $parameters . ';q=1, ' . $fallback],
            'fallback',
        ];
        yield 'exact-dominates-parameterized-global-wildcard' => [
            ['*/*' . $parameters . ';q=1, ' . $document . ';q=0.2, ' . $fallback],
            'fallback',
        ];
        yield 'subtype-wildcard-dominates-parameterized-global-wildcard' => [
            ['*/*' . $parameters . ';q=1, application/*;q=0.2, ' . $fallback],
            'fallback',
        ];
        yield 'nonmatching-specific-range-does-not-exclude' => [
            [$document . ';profile=other;q=0, ' . $document . ';q=1, ' . $fallback],
            'document',
        ];
    }

    public function testSelectsBetweenCandidatesWithTheSameMediaTypeAndDifferentParameters(): void
    {
        $candidates = [
            'v1' => [
                'type' => 'application',
                'subtype' => 'example',
                'parameters' => ['version' => '1', 'profile' => 'CaseSensitive'],
            ],
            'v2' => [
                'type' => 'application',
                'subtype' => 'example',
                'parameters' => ['version' => '2', 'profile' => 'CaseSensitive'],
            ],
        ];

        self::assertSame('v1', AcceptMediaTypeSelector::select(['application/example'], $candidates));
        self::assertSame('v2', AcceptMediaTypeSelector::select(['application/example;version=2'], $candidates));
        self::assertSame(
            'v2',
            AcceptMediaTypeSelector::select(
                ['application/example;version=1;q=0.2, application/example;version=2;q=0.8'],
                $candidates,
            ),
        );
        self::assertNull(AcceptMediaTypeSelector::select(['application/example;profile=casesensitive'], $candidates));
    }

    public function testJsonAndProblemJsonAreDistinctConcreteMediaTypes(): void
    {
        $candidates = [
            'json' => ['type' => 'application', 'subtype' => 'json', 'parameters' => []],
            'problem-json' => ['type' => 'application', 'subtype' => 'problem+json', 'parameters' => []],
        ];

        self::assertSame('json', AcceptMediaTypeSelector::select(['application/json'], $candidates));
        self::assertSame('problem-json', AcceptMediaTypeSelector::select(['application/problem+json'], $candidates));
        self::assertSame(
            'problem-json',
            AcceptMediaTypeSelector::select(
                ['application/json;q=0, application/*;q=1'],
                $candidates,
            ),
        );
        self::assertSame(
            'json',
            AcceptMediaTypeSelector::select(
                ['application/problem+json;q=0, application/*;q=1'],
                $candidates,
            ),
        );
        self::assertNull(AcceptMediaTypeSelector::select(['application/*+json'], $candidates));
        self::assertNull(AcceptMediaTypeSelector::select(['application/vnd.example+json'], $candidates));
        self::assertNull(
            AcceptMediaTypeSelector::select(
                ['application/json'],
                ['problem-json' => $candidates['problem-json']],
            ),
        );
        self::assertNull(AcceptMediaTypeSelector::select(['application/problem+json'], self::CANDIDATES));
    }

    #[DataProvider('malformedFields')]
    public function testMalformedOrUnusableInputReturnsNullWithoutDiagnostics(array $fieldValues): void
    {
        $this->expectOutputString('');

        self::assertNull(AcceptMediaTypeSelector::select($fieldValues, self::CANDIDATES));
        self::assertNull(
            AcceptMediaTypeSelector::select(['application/json', 'text/html', ...$fieldValues], self::CANDIDATES),
        );
        self::assertNull(
            AcceptMediaTypeSelector::select([...$fieldValues, 'application/json', 'text/html'], self::CANDIDATES),
        );
    }

    public function testEmptyInputReturnsNullWithoutDiagnostics(): void
    {
        $this->expectOutputString('');

        foreach ([[], [''], [" , \t, "]] as $fieldValues) {
            self::assertNull(AcceptMediaTypeSelector::select($fieldValues, self::CANDIDATES));
        }
    }

    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function malformedFields(): iterable
    {
        yield 'non-string' => [['text/html', 42]];
        yield 'nested-value' => [['text/html', ['application/json']]];
        yield 'null-field-value' => [['text/html', null]];
        yield 'missing-slash' => [['text/html, SYNTHETIC_PRIVATE_ACCEPT']];
        yield 'missing-type' => [['/html']];
        yield 'missing-subtype' => [['text/']];
        yield 'invalid-token' => [['text/h tml']];
        yield 'invalid-wildcard-type' => [['*/html']];
        yield 'extra-slash' => [['text/html/extra']];
        yield 'invalid-carriage-return' => [["text/html\r"]];
        yield 'invalid-line-feed' => [["text/html\n"]];
        yield 'invalid-nul' => [["text/html\0"]];
        yield 'invalid-del' => [["text/html\x7F"]];
        yield 'invalid-non-ascii' => [["text/html;note=\"\xC3\xA9\""]];
        yield 'missing-parameter-value' => [['text/html;charset']];
        yield 'empty-unquoted-parameter' => [['text/html;charset=']];
        yield 'empty-parameter-name' => [['text/html;=utf-8']];
        yield 'empty-parameter-segment' => [['text/html;']];
        yield 'duplicate-parameter-case-insensitive' => [['text/html;charset=utf-8;CHARSET=utf-8']];
        yield 'unterminated-quoted-parameter' => [['text/html;charset="utf-8']];
        yield 'unescaped-quote' => [['text/html;charset="utf-"8""']];
        yield 'trailing-quoted-pair' => [['text/html;charset="utf-8' . '\\']];
        yield 'quoted-value-crosses-field-boundary' => [['text/html;charset="utf-', '8"']];
        yield 'quoted-pair-crosses-field-boundary' => [['text/html;charset="utf-' . '\\', '8"']];
        yield 'duplicate-quality' => [['text/html;q=0.5;q=1']];
        yield 'parameter-after-quality' => [['text/html;q=0.5;charset=utf-8']];
        yield 'quoted-quality' => [['text/html;q="0.5"']];
        yield 'missing-leading-zero' => [['text/html;q=.5']];
        yield 'out-of-range-quality' => [['text/html;q=1.001']];
        yield 'negative-quality' => [['text/html;q=-0.1']];
        yield 'too-many-quality-decimals' => [['text/html;q=0.1234']];
        yield 'too-many-one-decimals' => [['text/html;q=1.0000']];
        yield 'leading-zeroes' => [['text/html;q=00']];
        yield 'malformed-later-field-rejects-valid-prefix' => [
            ['text/html', 'application/json;q=SYNTHETIC_PRIVATE_ACCEPT'],
        ];
    }

    public function testExactFieldCountLimit(): void
    {
        $this->expectOutputString('');

        foreach ([127, 128, 129] as $count) {
            $emptyFields = ['text/html', ...\array_fill(0, $count - 1, '')];
            $nonEmptyFields = \array_fill(0, $count, 'text/html');

            foreach ([$emptyFields, $nonEmptyFields] as $fields) {
                self::assertCount($count, $fields);
                self::assertSame(
                    $count <= 128 ? 'html' : null,
                    AcceptMediaTypeSelector::select($fields, self::CANDIDATES),
                );
            }
        }
    }

    public function testExactSegmentLimitCountsEmptySegmentsAcrossFields(): void
    {
        $this->expectOutputString('');

        foreach ([127, 128, 129] as $count) {
            $single = ['text/html' . \str_repeat(',', $count - 1)];
            $multiple = ['text/html' . \str_repeat(',', $count - 2), ''];

            foreach ([$single, $multiple] as $fields) {
                self::assertSame($count, \substr_count(\implode(',', $fields), ',') + 1);
                self::assertSame(
                    $count <= 128 ? 'html' : null,
                    AcceptMediaTypeSelector::select($fields, self::CANDIDATES),
                );
            }
        }
    }

    public function testQuotedCommasDoNotConsumeTheMediaRangeSegmentBudget(): void
    {
        $value = \str_repeat(',', 128);
        $candidates = [
            'document' => [
                'type' => 'application',
                'subtype' => 'example',
                'parameters' => ['label' => $value],
            ],
        ];
        $range = 'application/example;label="' . $value . '"';

        self::assertSame('document', AcceptMediaTypeSelector::select([$range . \str_repeat(',', 127)], $candidates));
        self::assertNull(AcceptMediaTypeSelector::select([$range . \str_repeat(',', 128)], $candidates));
    }

    public function testExactByteLimitIncludesLogicalCommasBetweenFields(): void
    {
        $this->expectOutputString('');

        $html = 'text/html';
        $json = 'application/json;q=0.5';

        foreach ([8191, 8192, 8193] as $bytes) {
            $single = [$html . \str_repeat(' ', $bytes - \strlen($html))];
            $multiple = [$json, $html . \str_repeat(' ', $bytes - \strlen($json) - 1 - \strlen($html))];

            foreach ([$single, $multiple] as $fields) {
                self::assertSame($bytes, \strlen(\implode(',', $fields)));
                self::assertSame(
                    $bytes <= 8192 ? 'html' : null,
                    AcceptMediaTypeSelector::select($fields, self::CANDIDATES),
                );
            }
        }
    }

    public function testInvalidCandidateMapsFailClosedWithoutDiagnostics(): void
    {
        $this->expectOutputString('');

        $candidate = self::CANDIDATES['json'];
        $invalid = [
            [],
            ['' => $candidate],
            [0 => $candidate],
            ['invalid' => []],
            ['invalid' => [...$candidate, 'extra' => true]],
            ['invalid' => [...$candidate, 'type' => 'Application']],
            ['invalid' => [...$candidate, 'type' => '*']],
            ['invalid' => [...$candidate, 'subtype' => '*+json']],
            ['invalid' => [...$candidate, 'parameters' => ['q' => '1']]],
            ['invalid' => [...$candidate, 'parameters' => ['Charset' => 'utf-8']]],
            ['invalid' => [...$candidate, 'parameters' => ['version' => 1]]],
            ['json' => $candidate, 'invalid' => [...$candidate, 'subtype' => 'SYNTHETIC PRIVATE']],
        ];

        foreach ($invalid as $candidates) {
            self::assertNull(AcceptMediaTypeSelector::select(['application/json'], $candidates));
        }
    }

    public function testRepeatedSelectionDoesNotRetainInputState(): void
    {
        $this->expectOutputString('');

        $fields = ['text/html'];
        $candidates = self::CANDIDATES;

        for ($iteration = 0; $iteration < 3; ++$iteration) {
            self::assertSame('html', AcceptMediaTypeSelector::select($fields, $candidates));
            self::assertSame('json', AcceptMediaTypeSelector::select(['application/json'], $candidates));
            self::assertNull(AcceptMediaTypeSelector::select(['text/html;q=0'], $candidates));
            self::assertNull(AcceptMediaTypeSelector::select(['SYNTHETIC_PRIVATE_ACCEPT'], $candidates));
            self::assertSame('html', AcceptMediaTypeSelector::select(['*/*'], \array_reverse($candidates, true)));
            self::assertSame('json', AcceptMediaTypeSelector::select(['*/*'], $candidates));
        }

        self::assertSame(['text/html'], $fields);
        self::assertSame(self::CANDIDATES, $candidates);

        $reflection = new \ReflectionClass(AcceptMediaTypeSelector::class);
        self::assertTrue($reflection->isFinal());
        self::assertFalse($reflection->isInstantiable());
        self::assertSame([], $reflection->getProperties());
        foreach ($reflection->getMethods() as $method) {
            self::assertSame([], $method->getStaticVariables());
        }
    }
}
