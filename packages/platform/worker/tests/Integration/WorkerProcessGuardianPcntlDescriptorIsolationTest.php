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

namespace Coretsia\Platform\Worker\Tests\Integration;

use Coretsia\Platform\Worker\Tests\Support\PackageTestCase;

final class WorkerProcessGuardianPcntlDescriptorIsolationTest extends PackageTestCase
{
    public function testForkExecBoundaryExplicitlyDropsOwnerChannelAndGenerationFence(): void
    {
        $runtime = self::source('src/Process/Guardian/WorkerProcessGuardianRuntime.php');
        $child = \strstr($runtime, 'if ($pid === 0)');
        self::assertIsString($child);

        $blockSignalsMatches = [];
        \preg_match(
            '/@\\\\pcntl_sigprocmask\(\s*\\\\SIG_BLOCK,\s*\$forkSignals,\s*\$previousSignalMask,?\s*\)/',
            $runtime,
            $blockSignalsMatches,
            PREG_OFFSET_CAPTURE,
        );
        $blockSignals = $blockSignalsMatches[0][1] ?? false;
        $fork = \strpos($runtime, '@\\pcntl_fork()');
        $parentRestoreMatches = [];
        \preg_match_all(
            '/@\\\\pcntl_sigprocmask\(\s*\\\\SIG_SETMASK,\s*\$previousSignalMask,?\s*\)/',
            $runtime,
            $parentRestoreMatches,
            PREG_OFFSET_CAPTURE,
        );
        $parentRestoreOffsets = $parentRestoreMatches[0] ?? [];
        $parentRestore = $parentRestoreOffsets === []
            ? false
            : $parentRestoreOffsets[\array_key_last($parentRestoreOffsets)][1];
        $pidReturn = \strpos($runtime, 'return [\'pid-\' . $pid, $pid];');

        foreach ([$blockSignals, $fork, $parentRestore, $pidReturn] as $offset) {
            self::assertNotFalse($offset);
        }

        self::assertTrue($blockSignals < $fork);
        self::assertTrue($fork < $parentRestore);
        self::assertTrue($parentRestore < $pidReturn);

        $closeConnection = \strpos($child, '@\\fclose($this->connection)');
        $detachFence = \strpos($child, '$this->lifecycleLock?->detachInForkedChild()');
        $resetSignals = \strpos($child, 'self::resetForkedChildSignals()');
        $unblockSignalsMatches = [];
        \preg_match(
            '/@\\\\pcntl_sigprocmask\(\s*\\\\SIG_UNBLOCK,\s*\$forkSignals,?\s*\)/',
            $child,
            $unblockSignalsMatches,
            PREG_OFFSET_CAPTURE,
        );
        $unblockSignals = $unblockSignalsMatches[0][1] ?? false;
        $exec = \strpos($child, '@\\pcntl_exec(');

        foreach (
            [$closeConnection, $detachFence, $resetSignals, $unblockSignals, $exec] as $offset
        ) {
            self::assertNotFalse($offset);
        }

        self::assertTrue(
            $closeConnection < $detachFence
            && $detachFence < $resetSignals
            && $resetSignals < $unblockSignals
            && $unblockSignals < $exec,
        );

        $lock = self::source('src/Runtime/WorkerLifecycleLock.php');
        self::assertStringContainsString("'c+be'", $lock);
        self::assertStringContainsString('detachInForkedChild', $lock);
    }
}
