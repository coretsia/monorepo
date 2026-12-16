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

use Coretsia\Contracts\Runtime\ResetInterface;
use Coretsia\Platform\Http\Cors\CorsRequestState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CorsRequestStateTest extends TestCase
{
    public function testReservedAttributeIdentifierIsExact(): void
    {
        self::assertSame('coretsia.http.cors_state', CorsRequestState::ATTRIBUTE);
    }

    #[DataProvider('optionsClassifications')]
    public function testInitialDecisionIsUndecidedAndOptionsClassificationIsImmutable(bool $options): void
    {
        $state = new CorsRequestState($options);
        self::assertNull($state->decision());
        self::assertSame($options, $state->optionsRequest());
        $classification = new \ReflectionProperty($state, 'optionsRequest');
        self::assertTrue($classification->isReadOnly());
        $state->complete('simple', ['Access-Control-Allow-Origin' => 'https://client.example.test']);
        self::assertSame($options, $state->optionsRequest());
    }

    /** @return iterable<string, array{bool}> */
    public static function optionsClassifications(): iterable
    {
        yield 'ordinary-request' => [false];
        yield 'options-request' => [true];
    }

    /** @param array<string, string>|null $headers */
    #[DataProvider('completedDecisions')]
    public function testCompletedDecisionPreservesExactOperationAndHeaderMap(
        bool $options,
        string $operation,
        ?array $headers,
    ): void {
        $state = new CorsRequestState($options);
        self::assertNull($state->decision());
        $state->complete($operation, $headers);
        $expected = ['operation' => $operation, 'headers' => $headers];
        self::assertSame($expected, $state->decision());
        self::assertSame($options, $state->optionsRequest());
        if ($headers !== null) {
            $headers['Access-Control-Allow-Origin'] = 'https://other.example.test';
            $copy = $state->decision();
            $copy['headers']['Access-Control-Allow-Origin'] = 'https://changed.example.test';
            self::assertSame($expected, $state->decision());
        }
    }

    /** @return iterable<string, array{bool, string, array<string, string>|null}> */
    public static function completedDecisions(): iterable
    {
        $simple = [
            'Access-Control-Allow-Origin' => 'https://client.example.test',
            'Access-Control-Expose-Headers' => 'x-request-id',
        ];
        $preflight = [
            'Access-Control-Allow-Origin' => 'https://client.example.test',
            'Access-Control-Allow-Methods' => 'POST',
            'Access-Control-Allow-Headers' => 'content-type',
            'Access-Control-Max-Age' => '600',
        ];
        yield 'allowed-simple' => [false, 'simple', $simple];
        yield 'allowed-ordinary-options' => [true, 'simple', $simple];
        yield 'allowed-preflight' => [true, 'preflight', $preflight];
        yield 'blocked-simple' => [false, 'simple', null];
        yield 'blocked-ordinary-options' => [true, 'simple', null];
        yield 'blocked-preflight' => [true, 'preflight', null];
    }

    public function testUndecidedAndCompletedBlockedStatesAreDistinct(): void
    {
        $state = new CorsRequestState(true);
        $undecided = new CorsRequestState(true);
        self::assertNull($state->decision());
        $state->complete('preflight', null);
        self::assertSame(['operation' => 'preflight', 'headers' => null], $state->decision());
        self::assertNotSame($undecided->decision(), $state->decision());
        self::assertNull($undecided->decision());
    }

    /** @param array<string, string>|null $headers */
    #[DataProvider('completedDecisions')]
    public function testDuplicateCompletionPreservesOriginalDecisionAndFailsWithFixedReason(
        bool $options,
        string $operation,
        ?array $headers,
    ): void {
        $state = new CorsRequestState($options);
        $state->complete($operation, $headers);
        $original = ['operation' => $operation, 'headers' => $headers];
        foreach ([null, ['Access-Control-Allow-Origin' => 'https://other.example.test']] as $replacement) {
            try {
                $state->complete($operation, $replacement);
            } catch (\LogicException $exception) {
                self::assertSame(\LogicException::class, $exception::class);
                self::assertSame('http-cors-decision-already-completed', $exception->getMessage());
                self::assertSame(0, $exception->getCode());
                self::assertNull($exception->getPrevious());
                self::assertSame($original, $state->decision());
                self::assertSame($options, $state->optionsRequest());

                continue;
            }

            self::fail('A completed CORS decision must not be replaced.');
        }
    }

    public function testCompletedOptionsDecisionCannotBeReplacedByAnotherValidOperation(): void
    {
        $state = new CorsRequestState(true);
        $state->complete('simple', null);
        try {
            $state->complete('preflight', ['Access-Control-Allow-Origin' => 'https://client.example.test']);
        } catch (\LogicException $exception) {
            self::assertSame(\LogicException::class, $exception::class);
            self::assertSame('http-cors-decision-already-completed', $exception->getMessage());
            self::assertSame(['operation' => 'simple', 'headers' => null], $state->decision());
            self::assertTrue($state->optionsRequest());

            return;
        }

        self::fail('A second valid operation must not overwrite the completed decision.');
    }

    #[DataProvider('invalidOperations')]
    public function testInvalidOperationLeavesStateUndecidedAndFailsWithFixedReason(
        bool $options,
        string $operation,
    ): void {
        $state = new CorsRequestState($options);
        foreach ([null, ['Access-Control-Allow-Origin' => 'https://client.example.test']] as $headers) {
            try {
                $state->complete($operation, $headers);
            } catch (\InvalidArgumentException $exception) {
                self::assertSame(\InvalidArgumentException::class, $exception::class);
                self::assertSame('http-cors-operation-invalid', $exception->getMessage());
                self::assertSame(0, $exception->getCode());
                self::assertNull($exception->getPrevious());
                self::assertNull($state->decision());
                self::assertSame($options, $state->optionsRequest());

                continue;
            }

            self::fail('Invalid CORS operation must not complete a decision.');
        }
        $state->complete('simple', null);
        self::assertSame(['operation' => 'simple', 'headers' => null], $state->decision());
    }

    /** @return iterable<string, array{bool, string}> */
    public static function invalidOperations(): iterable
    {
        foreach (
            [
                '',
                'unknown',
                'Simple',
                'PREFLIGHT',
                ' simple',
                'preflight ',
                'private-operation',
            ] as $index => $operation
        ) {
            yield 'ordinary-' . $index => [false, $operation];
            yield 'options-' . $index => [true, $operation];
        }
        yield 'preflight-for-non-options' => [false, 'preflight'];
    }

    public function testIndependentInstancesDoNotShareDecisions(): void
    {
        $first = new CorsRequestState(false);
        $second = new CorsRequestState(true);
        $first->complete('simple', ['Access-Control-Allow-Origin' => 'https://first.example.test']);
        self::assertNull($second->decision());
        $second->complete('preflight', null);
        $third = new CorsRequestState(false);
        self::assertNull($third->decision());
        $third->complete('simple', ['Access-Control-Allow-Origin' => 'https://third.example.test']);
        self::assertSame([
            'operation' => 'simple',
            'headers' => ['Access-Control-Allow-Origin' => 'https://first.example.test'],
        ], $first->decision());
        self::assertSame(['operation' => 'preflight', 'headers' => null], $second->decision());
        self::assertSame([
            'operation' => 'simple',
            'headers' => ['Access-Control-Allow-Origin' => 'https://third.example.test'],
        ], $third->decision());
        self::assertFalse($first->optionsRequest());
        self::assertTrue($second->optionsRequest());
        self::assertFalse($third->optionsRequest());
    }

    public function testStateRetainsOnlyOptionsClassificationAndCompletedProtocolData(): void
    {
        $state = new CorsRequestState(true);
        $reflection = new \ReflectionClass($state);
        self::assertTrue($reflection->isFinal());
        self::assertNotInstanceOf(ResetInterface::class, $state);
        self::assertFalse($reflection->implementsInterface(ResetInterface::class));
        self::assertSame(['decision' => null, 'optionsRequest' => true], self::storedState($state));
        $headers = ['Access-Control-Allow-Origin' => 'https://client.example.test'];
        $state->complete('simple', $headers);
        self::assertSame([
            'decision' => ['operation' => 'simple', 'headers' => $headers],
            'optionsRequest' => true,
        ], self::storedState($state));
        foreach ($reflection->getMethods() as $method) {
            self::assertSame([], $method->getStaticVariables());
        }
    }

    /** @return array<string, mixed> */
    private static function storedState(CorsRequestState $state): array
    {
        $values = [];
        foreach (new \ReflectionClass($state)->getProperties() as $property) {
            self::assertFalse($property->isStatic());
            self::assertTrue($property->isPrivate());
            $values[$property->getName()] = $property->getValue($state);
        }
        \ksort($values, \SORT_STRING);

        return $values;
    }
}
