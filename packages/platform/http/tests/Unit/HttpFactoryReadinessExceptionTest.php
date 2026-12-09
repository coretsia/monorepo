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

use Coretsia\Platform\Http\Exception\HttpFactoryReadinessException;
use PHPUnit\Framework\TestCase;

final class HttpFactoryReadinessExceptionTest extends TestCase
{
    public function testNamedConstructorsExposeOnlyCanonicalReasonAndSelection(): void
    {
        foreach (
            [
                'implementationUnavailable' => 'http-factory-implementation-unavailable',
                'contractInvalid' => 'http-factory-contract-invalid',
                'selectionMismatch' => 'http-factory-selection-mismatch',
            ] as $constructor => $reason
        ) {
            foreach (['external', 'nyholm', 'guzzlehttp', 'laminas', 'slim'] as $selection) {
                $exception = HttpFactoryReadinessException::$constructor($selection);
                self::assertInstanceOf(\RuntimeException::class, $exception);
                self::assertSame($reason, $exception->reason());
                self::assertSame($selection, $exception->selection());
                self::assertSame($reason, $exception->getMessage());
                self::assertNull($exception->getPrevious());
                self::assertSame(0, $exception->getCode());
            }
        }
        self::assertSame(
            'http-factory-implementation-unavailable',
            HttpFactoryReadinessException::REASON_IMPLEMENTATION_UNAVAILABLE,
        );
        self::assertSame('http-factory-contract-invalid', HttpFactoryReadinessException::REASON_CONTRACT_INVALID);
        self::assertSame('http-factory-selection-mismatch', HttpFactoryReadinessException::REASON_SELECTION_MISMATCH);
    }

    public function testUnsupportedSelectionsAndReasonsAreRejectedWithoutRawDiagnostics(): void
    {
        foreach (['implementationUnavailable', 'contractInvalid', 'selectionMismatch'] as $constructor) {
            foreach (
                [
                    '',
                    'Nyholm',
                    'nyholm ',
                    'auto',
                    '/private/vendor/factory.php',
                    "nyholm\nprivate",
                ] as $selection
            ) {
                self::assertRejected(
                    static fn () => HttpFactoryReadinessException::$constructor($selection),
                    'http-factory-selection-invalid',
                );
            }
        }
        $class = new \ReflectionClass(HttpFactoryReadinessException::class);
        $constructor = $class->getConstructor();
        self::assertNotNull($constructor);
        self::assertTrue($constructor->isPrivate());
        foreach (['', 'http-factory-unknown', '/private/raw-reason', "invalid\nprivate"] as $reason) {
            self::assertRejected(
                static fn () => $constructor->invoke($class->newInstanceWithoutConstructor(), $reason, 'external'),
                'http-factory-readiness-reason-invalid',
            );
        }
    }

    private static function assertRejected(callable $operation, string $message): void
    {
        try {
            $operation();
            self::fail('Expected invalid HTTP factory readiness input.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame($message, $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }
}
