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

namespace Coretsia\Platform\Worker\Tests\Contract;

use Coretsia\Platform\Worker\Tests\Support\PackageTestCase;

final class PcntlWorkerContainerIsolationContractTest extends PackageTestCase
{
    public function testPcntlDriverDelegatesProcessOwnershipToGuardian(): void
    {
        $driver = self::source('src/Process/Driver/PcntlWorkerProcessDriver.php');
        $guardian = self::source('src/Process/Guardian/WorkerProcessGuardianRuntime.php');

        foreach (['pcntl_fork(', 'pcntl_exec(', 'pcntl_waitpid(', 'posix_kill('] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $driver);
        }
        self::assertStringContainsString('WorkerProcessGuardianInterface', $driver);
        self::assertStringContainsString('$this->guardian->spawn(', $driver);

        foreach (['pcntl_fork(', 'pcntl_exec(', 'pcntl_waitpid(', 'posix_kill('] as $required) {
            self::assertStringContainsString($required, $guardian);
        }

        $blockSignalsMatches = [];
        \preg_match(
            '/@\\\\pcntl_sigprocmask\(\s*\\\\SIG_BLOCK,\s*\$forkSignals,\s*\$previousSignalMask,?\s*\)/',
            $guardian,
            $blockSignalsMatches,
            PREG_OFFSET_CAPTURE,
        );
        $blockSignals = $blockSignalsMatches[0][1] ?? false;
        $fork = \strpos($guardian, '@\\pcntl_fork()');
        $parentRestoreMatches = [];
        \preg_match_all(
            '/@\\\\pcntl_sigprocmask\(\s*\\\\SIG_SETMASK,\s*\$previousSignalMask,?\s*\)/',
            $guardian,
            $parentRestoreMatches,
            PREG_OFFSET_CAPTURE,
        );
        $parentRestoreOffsets = $parentRestoreMatches[0] ?? [];
        $parentRestore = $parentRestoreOffsets === []
            ? false
            : $parentRestoreOffsets[\array_key_last($parentRestoreOffsets)][1];
        $pidReturn = \strpos($guardian, 'return [\'pid-\' . $pid, $pid];');

        foreach ([$blockSignals, $fork, $parentRestore, $pidReturn] as $offset) {
            self::assertNotFalse($offset);
        }

        self::assertTrue($blockSignals < $fork);
        self::assertTrue($fork < $parentRestore);
        self::assertTrue($parentRestore < $pidReturn);

        $childBranch = \strstr($guardian, 'if ($pid === 0)');
        self::assertIsString($childBranch);

        $close = \strpos($childBranch, '@\\fclose($this->connection)');
        $detach = \strpos($childBranch, 'detachInForkedChild()');
        $reset = \strpos($childBranch, 'resetForkedChildSignals()');
        $unblockMatches = [];
        \preg_match(
            '/@\\\\pcntl_sigprocmask\(\s*\\\\SIG_UNBLOCK,\s*\$forkSignals,?\s*\)/',
            $childBranch,
            $unblockMatches,
            PREG_OFFSET_CAPTURE,
        );
        $unblock = $unblockMatches[0][1] ?? false;
        $chdir = \strpos($childBranch, '@\\chdir($workingDirectory)');
        $exec = \strpos($childBranch, '@\\pcntl_exec(');

        foreach ([$close, $detach, $reset, $unblock, $chdir, $exec] as $offset) {
            self::assertNotFalse($offset);
        }

        self::assertTrue(
            $close < $detach
            && $detach < $reset
            && $reset < $unblock
            && $unblock < $chdir
            && $chdir < $exec,
        );
    }
}
