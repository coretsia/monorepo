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

namespace Coretsia\Platform\Cli\Tests\Integration;

use Coretsia\Platform\Cli\Tests\Integration\Support\BoundaryScenarioCommand;
use Coretsia\Platform\Cli\Tests\Integration\Support\BoundaryScenarioFixture;
use Coretsia\Platform\Cli\Tests\Integration\Support\CliIntegrationTestCase;
use Coretsia\Platform\Logging\Record\LogRecordPolicy;

final class NormalCommandExecutesExactlyOneKernelUowTest extends CliIntegrationTestCase
{
    public function testSuccessfulCommandResolvesAndExecutesInsideExactlyOneUow(): void
    {
        $fixture = new BoundaryScenarioFixture();
        $result = $fixture->run(['external:boundary', '--format=json']);
        self::assertSame(0, $result['exit']);
        self::assertSame(1, $fixture->runtime->calls);
        self::assertSame(['enter', 'resolve', 'construct', 'run', 'leave'], $fixture->runtime->events);
        self::assertTrue(BoundaryScenarioCommand::$constructedInUow);
        self::assertTrue(BoundaryScenarioCommand::$ranInUow);
        self::assertFalse($fixture->runtime->active);
        self::assertSame('', $result['stderr']);
    }

    public function testTargetCommandBootsDestinationSourceHostWithoutStartingAnotherUow(): void
    {
        $root = self::consumer();
        try {
            self::write($root . '/config/app.php', "<?php return ['activeTargets' => ['web']];\n");
            self::write(
                $root . '/config/logging.php',
                "<?php return ['driver' => 'stream', 'format' => 'jsonl', 'level' => 'info'];\n",
            );

            $result = self::execute($root . '/vendor/bin/coretsia', [
                'routes:validate',
                '--app=web',
                '--format=json',
            ]);

            self::assertSame(0, $result['exit'], $result['stderr']);
            $document = self::jsonRecord($result['stdout']);
            self::assertSame(0, $document['meta']['exit_code']);
            self::assertSame('success', $document['meta']['outcome']);
            self::assertSame([
                'app' => 'web',
                'route_count' => 0,
                'valid' => true,
            ], $document['data']['records'][0]['payload']);

            self::assertNotSame('', $result['stderr']);
            $lifecycle = [];

            foreach (\explode("\n", \rtrim($result['stderr'], "\n")) as $line) {
                $record = \json_decode($line, true, flags: \JSON_THROW_ON_ERROR);
                self::assertIsArray($record);
                self::assertTrue(LogRecordPolicy::isValidCanonicalRecord($record));

                if (\in_array($record['message'], ['kernel.uow', 'cli.command'], true)) {
                    $lifecycle[] = $record;
                }
            }

            self::assertSame(['kernel.uow', 'cli.command'], \array_column($lifecycle, 'message'));
            self::assertSame(['console', 'console'], \array_column($lifecycle, 'app_target'));
            self::assertSame(['console', 'console'], \array_column($lifecycle, 'service_name'));
            self::assertSame('cli', $lifecycle[0]['uow_type']);
            self::assertSame('cli', $lifecycle[0]['context']['operation']);
            self::assertSame('success', $lifecycle[0]['context']['outcome']);
            self::assertSame('routes:validate', $lifecycle[1]['context']['operation']);
            self::assertSame('success', $lifecycle[1]['context']['outcome']);
            self::assertSame(0, $lifecycle[1]['context']['exit_code']);

            self::assertNoArtifacts($root);
            self::assertFalse(
                \file_exists($root . '/var/cache/web')
                || \is_link($root . '/var/cache/web'),
            );
        } finally {
            self::removeTree($root);
        }
    }

    public function testThrownCommandAndInvalidExitCodeNeverStartAnotherUow(): void
    {
        foreach (['throw', 'invalid-code'] as $case) {
            $fixture = new BoundaryScenarioFixture();
            BoundaryScenarioCommand::$throw = $case === 'throw';
            BoundaryScenarioCommand::$exitCode = $case === 'invalid-code' ? 256 : 0;
            $result = $fixture->run(['external:boundary', '--format=json']);
            self::assertSame(1, $result['exit']);
            self::assertSame(1, $fixture->runtime->calls);
            self::assertSame(['enter', 'resolve', 'construct', 'run', 'leave'], $fixture->runtime->events);
            self::assertTrue(BoundaryScenarioCommand::$ranInUow);
            self::assertFalse($fixture->runtime->active);
            self::assertSame('', $result['stderr']);
            $records = self::jsonRecord($result['stdout'])['data']['records'];
            self::assertSame('error', $records[0]['type']);
            self::assertCount(1, $records);
        }
    }

    public function testIdentityVerificationOccursInsideSameUowBeforeCommandRun(): void
    {
        $fixture = new BoundaryScenarioFixture();
        BoundaryScenarioCommand::$identityMismatch = true;
        $result = $fixture->run(['external:boundary', '--format=json']);
        self::assertSame(1, $result['exit']);
        self::assertSame(1, $fixture->runtime->calls);
        self::assertSame(['enter', 'resolve', 'construct', 'leave'], $fixture->runtime->events);
        self::assertTrue(BoundaryScenarioCommand::$constructedInUow);
        self::assertFalse(BoundaryScenarioCommand::$ran);
        self::assertSame('', $result['stderr']);
        self::assertSame(
            'CORETSIA_CLI_INVALID_COMMAND_META',
            self::jsonRecord($result['stdout'])['data']['records'][0]['code'],
        );
    }

    public function testStructuralFailureNeverStartsUowOrConstructsCommand(): void
    {
        $fixture = new BoundaryScenarioFixture();
        $result = $fixture->run(['external:boundary', '--undeclared=private', '--format=json']);
        self::assertSame(1, $result['exit']);
        self::assertSame(0, $fixture->runtime->calls);
        self::assertSame([], $fixture->runtime->events);
        self::assertFalse(BoundaryScenarioCommand::$constructed);
        self::assertFalse(BoundaryScenarioCommand::$ran);
    }
}
