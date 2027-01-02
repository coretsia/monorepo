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

namespace Coretsia\Kernel\Tests\Unit;

use Coretsia\Contracts\Kernel\Ops\Exception\KernelOpsFailedException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class KernelOpsFailedExceptionIsSafeTest extends TestCase
{
    public function testPublicFailureSurfaceIsStableAndDoesNotRetainPreviousThrowable(): void
    {
        $rawValue = 'raw-kernel-ops-secret-value';
        $absolutePath = self::absolutePathFixture();
        $previous = new \RuntimeException('previous failure: ' . $rawValue . ' at ' . $absolutePath);

        foreach (
            [
                KernelOpsFailedException::REASON_OPERATION_FAILED,
                KernelOpsFailedException::REASON_HOST_BOOT_FAILED,
                KernelOpsFailedException::REASON_PROVIDER_INVALID,
                KernelOpsFailedException::REASON_DEFINITION_INVALID,
                KernelOpsFailedException::REASON_REFERENCE_INVALID,
                KernelOpsFailedException::REASON_REQUIRED_SERVICE_INVALID,
                KernelOpsFailedException::REASON_COMMAND_TARGET_INELIGIBLE,
                KernelOpsFailedException::REASON_COMMAND_OWNER_NOT_ENABLED,
            ] as $reason
        ) {
            $exception = new KernelOpsFailedException($reason);

            self::assertSame('CORETSIA_KERNEL_OPS_FAILED', $exception->errorCode());
            self::assertSame($reason, $exception->reason());
            self::assertSame(
                'CORETSIA_KERNEL_OPS_FAILED: ' . $reason,
                $exception->getMessage(),
            );
            self::assertNull($exception->getPrevious());

            $surface = \var_export(
                [
                    'message' => $exception->getMessage(),
                    'errorCode' => $exception->errorCode(),
                    'reason' => $exception->reason(),
                    'previous' => $exception->getPrevious(),
                ],
                true,
            );

            self::assertStringNotContainsString($previous->getMessage(), $surface);
            self::assertStringNotContainsString($rawValue, $surface);
            self::assertStringNotContainsString($absolutePath, $surface);
        }
    }

    public function testReasonsAreExactlyTheReviewedFailureReasons(): void
    {
        $reflection = new ReflectionClass(KernelOpsFailedException::class);
        $reasons = $reflection->getConstant('REASONS');

        self::assertSame(
            [
                'command-owner-not-enabled' => true,
                'command-target-ineligible' => true,
                'definition-invalid' => true,
                'host-boot-failed' => true,
                'operation-failed' => true,
                'provider-invalid' => true,
                'reference-invalid' => true,
                'required-service-invalid' => true,
            ],
            $reasons,
        );

        self::assertSame(
            'operation-failed',
            KernelOpsFailedException::REASON_OPERATION_FAILED,
        );
        self::assertSame(
            'host-boot-failed',
            KernelOpsFailedException::REASON_HOST_BOOT_FAILED,
        );

        self::assertSame('provider-invalid', KernelOpsFailedException::REASON_PROVIDER_INVALID);
        self::assertSame('definition-invalid', KernelOpsFailedException::REASON_DEFINITION_INVALID);
        self::assertSame('reference-invalid', KernelOpsFailedException::REASON_REFERENCE_INVALID);
        self::assertSame('required-service-invalid', KernelOpsFailedException::REASON_REQUIRED_SERVICE_INVALID);
        self::assertSame('command-target-ineligible', KernelOpsFailedException::REASON_COMMAND_TARGET_INELIGIBLE);
        self::assertSame('command-owner-not-enabled', KernelOpsFailedException::REASON_COMMAND_OWNER_NOT_ENABLED);
        self::assertSame('CORETSIA_KERNEL_OPS_FAILED', KernelOpsFailedException::ERROR_CODE);

        foreach (
            [
                '',
                'raw-unapproved-reason',
                'operation-failed ',
                'OPERATION-FAILED',
                'command-target-ineligible ',
                'COMMAND-TARGET-INELIGIBLE',
                'command-owner-not-enabled ',
                'COMMAND-OWNER-NOT-ENABLED',
                'worker-target-invalid',
                'routing-module-not-enabled',
                'CORETSIA_KERNEL_OPS_FAILED: operation-failed',
                'raw-secret-value at ' . self::absolutePathFixture(),
            ] as $reason
        ) {
            try {
                new KernelOpsFailedException($reason);

                self::fail('Expected an unapproved Kernel Ops failure reason to be rejected.');
            } catch (\InvalidArgumentException $exception) {
                self::assertSame('kernel-ops-failed-reason-invalid', $exception->getMessage());
                self::assertNull($exception->getPrevious());
            }
        }
    }

    private static function absolutePathFixture(): string
    {
        return \DIRECTORY_SEPARATOR === '\\'
            ? 'C:\\private\\kernel-ops\\secret.txt'
            : '/private/kernel-ops/secret.txt';
    }
}
