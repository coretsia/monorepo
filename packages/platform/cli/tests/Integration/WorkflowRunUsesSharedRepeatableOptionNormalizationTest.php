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

use Coretsia\Platform\Cli\Command\WorkflowRunCommand;
use Coretsia\Platform\Cli\Exception\CliInputInvalidException;
use Coretsia\Platform\Cli\Runner\CommandRunner;
use Coretsia\Platform\Cli\Tests\Integration\Support\RecordingOwnerCommand;
use Coretsia\Platform\Cli\Tests\Integration\Support\WorkflowIntegrationFixture;
use Coretsia\Platform\Cli\Workflow\WorkflowRunner;
use PHPUnit\Framework\TestCase;

final class WorkflowRunUsesSharedRepeatableOptionNormalizationTest extends TestCase
{
    public function testScalarRepeatableRequiredValueIsNormalizedExactlyOnceBeforeOwnerDispatch(): void
    {
        RecordingOwnerCommand::reset();
        $fixture = self::fixture([self::step(['item' => 'first'])]);
        $result = $fixture->run(['workflow:run', 'verify', '--format=json']);
        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame(['item' => ['first']], RecordingOwnerCommand::$received['options']);
        self::assertSame(1, RecordingOwnerCommand::$constructed);
        self::assertSame(1, RecordingOwnerCommand::$executed);
        self::assertSame(1, $fixture->runtime->calls);
        self::assertSame('cli', $fixture->runtime->invocations[0]['type']);
        self::assertSame(
            ['operation' => RecordingOwnerCommand::NAME, 'output_format' => 'json'],
            $fixture->runtime->invocations[0]['attributes'],
        );
        self::assertSame([WorkflowRunCommand::class, RecordingOwnerCommand::class], $fixture->container->resolved);
        self::assertSame(
            ['first'],
            WorkflowIntegrationFixture::document(
                $result,
            )['data']['records'][0]['payload']['steps'][0]['records'][0]['data']['items'],
        );
    }

    public function testRepeatedValuesPreserveTheirDeclaredOrderAcrossMultipleSteps(): void
    {
        RecordingOwnerCommand::reset();
        $fixture = self::fixture([
            self::step(['item' => ['third', 'first', 'second']]),
            self::step(['item' => 'fourth']),
        ]);
        $result = $fixture->run(['workflow:run', 'verify', '--format=json']);
        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame(2, $fixture->runtime->calls);
        self::assertSame(['cli', 'cli'], \array_column($fixture->runtime->invocations, 'type'));
        self::assertSame(2, RecordingOwnerCommand::$executed);
        $steps = WorkflowIntegrationFixture::document($result)['data']['records'][0]['payload']['steps'];
        self::assertSame(['third', 'first', 'second'], $steps[0]['records'][0]['data']['items']);
        self::assertSame(['fourth'], $steps[1]['records'][0]['data']['items']);
        self::assertSame([0, 1], \array_column($steps, 'index'));
    }

    public function testLaterStructuralValidationFailureStopsWithoutPartialRecordsOrAnotherUow(): void
    {
        RecordingOwnerCommand::reset();
        $fixture = self::fixture([
            self::step(['item' => 'completed']),
            self::step(['unexpected' => 'PRIVATE_OPTION']),
            self::step(['item' => 'never']),
        ]);
        self::assertSame([], $fixture->workflows->definitions());
        self::assertSame([], $fixture->container->resolved);
        self::assertSame(0, RecordingOwnerCommand::$constructed);
        self::assertSame(0, RecordingOwnerCommand::$executed);
        self::assertSame(0, $fixture->runtime->calls);
        $result = $fixture->run(['workflow:run', 'verify', '--format=json']);
        self::assertSame(1, $result['exit']);
        self::assertSame('', $result['stderr']);
        $document = WorkflowIntegrationFixture::document($result);
        self::assertSame([
            [
                'code' => CliInputInvalidException::ERROR_CODE,
                'message' => CliInputInvalidException::REASON_OPTION_UNKNOWN,
                'type' => 'error',
            ],
        ], $document['data']['records']);
        self::assertSame(0, RecordingOwnerCommand::$constructed);
        self::assertSame(0, RecordingOwnerCommand::$executed);
        self::assertNull(RecordingOwnerCommand::$received);
        self::assertSame(0, $fixture->runtime->calls);
        self::assertSame([], $fixture->runtime->invocations);
        self::assertSame([WorkflowRunCommand::class], $fixture->container->resolved);
        self::assertStringNotContainsString('completed', $result['stdout']);
        self::assertStringNotContainsString('PRIVATE_OPTION', $result['stdout']);
        self::assertStringNotContainsString('never', $result['stdout']);
    }

    public function testFirstStepStructuralValidationFailureResolvesNoOwnerService(): void
    {
        RecordingOwnerCommand::reset();
        $fixture = self::fixture([self::step(['unknown' => true])]);
        self::assertSame([], $fixture->workflows->definitions());

        $result = $fixture->run(['workflow:run', 'verify', '--format=json']);
        self::assertSame(1, $result['exit']);
        self::assertSame([WorkflowRunCommand::class], $fixture->container->resolved);
        self::assertSame(0, $fixture->runtime->calls);
        self::assertSame(0, RecordingOwnerCommand::$constructed);
        self::assertSame(0, RecordingOwnerCommand::$executed);
        self::assertNull(RecordingOwnerCommand::$received);
        self::assertSame([
            [
                'code' => CliInputInvalidException::ERROR_CODE,
                'message' => CliInputInvalidException::REASON_OPTION_UNKNOWN,
                'type' => 'error',
            ],
        ], WorkflowIntegrationFixture::document($result)['data']['records']);
    }

    public function testCatalogRequirePreservesStructuralValidationFailureBeforeWorkflowDispatch(): void
    {
        RecordingOwnerCommand::reset();
        $fixture = self::fixture([
            self::step(['item' => 'finished']),
            self::step(['unexpected' => 'PRIVATE_OPTION']),
        ]);

        self::assertSame([], $fixture->workflows->definitions());

        try {
            $fixture->workflows->require('verify');
            self::fail('Structural input validation must reject the complete workflow before dispatch.');
        } catch (CliInputInvalidException $exception) {
            self::assertSame(CliInputInvalidException::ERROR_CODE, $exception->errorCode());
            self::assertSame(CliInputInvalidException::REASON_OPTION_UNKNOWN, $exception->reason());
            self::assertSame('CORETSIA_CLI_INPUT_INVALID: cli-option-unknown', $exception->getMessage());
            self::assertNull($exception->getPrevious());
            self::assertStringNotContainsString('PRIVATE_OPTION', $exception->getMessage());
        }

        self::assertSame(0, $fixture->runtime->calls);
        self::assertSame([], $fixture->runtime->invocations);
        self::assertSame([], $fixture->container->resolved);
        self::assertSame(0, RecordingOwnerCommand::$constructed);
        self::assertSame(0, RecordingOwnerCommand::$executed);
        self::assertNull(RecordingOwnerCommand::$received);
    }

    public function testStepNormalizationPrecedesBufferAllocationAndRunnerOwnsExecutionValidation(): void
    {
        $method = new \ReflectionMethod(
            WorkflowRunner::class,
            'run',
        );
        $path = $method->getFileName();
        self::assertIsString($path);

        $lines = \file($path);
        self::assertTrue(\is_array($lines));

        $source = \implode(
            '',
            \array_slice(
                $lines,
                $method->getStartLine() - 1,
                $method->getEndLine() - $method->getStartLine() + 1,
            ),
        );

        $normalization = \strpos($source, '$this->validator->normalize(');
        $allocation = \strpos($source, 'new CommandOutputBuffer(');
        $dispatch = \strpos($source, '$this->runner->run(');

        self::assertTrue(\is_int($normalization));
        self::assertTrue(\is_int($allocation));
        self::assertTrue(\is_int($dispatch));

        self::assertTrue($normalization < $allocation);
        self::assertTrue($allocation < $dispatch);

        self::assertSame(1, \substr_count($source, '$this->validator->normalize('));
        self::assertSame(1, \substr_count($source, '$this->validator->'));
        self::assertStringNotContainsString('$this->validator->validate(', $source);
        self::assertStringNotContainsString('$this->validator->normalizeAndValidate(', $source);
        self::assertStringNotContainsString('$this->validator->normalizeForWorkflow(', $source);

        $runnerMethod = new \ReflectionMethod(CommandRunner::class, 'run');
        $runnerPath = $runnerMethod->getFileName();
        self::assertIsString($runnerPath);

        $runnerLines = \file($runnerPath);
        self::assertTrue(\is_array($runnerLines));

        $runnerSource = \implode(
            '',
            \array_slice(
                $runnerLines,
                $runnerMethod->getStartLine() - 1,
                $runnerMethod->getEndLine() - $runnerMethod->getStartLine() + 1,
            ),
        );

        $validation = \strpos($runnerSource, '$this->validator->validate($descriptor, $input);');
        $serviceResolution = \strpos($runnerSource, '$this->container->get(');
        $uow = \strpos($runnerSource, '$this->runtime->runUnitOfWork(');

        self::assertTrue(\is_int($validation));
        self::assertTrue(\is_int($serviceResolution));
        self::assertTrue(\is_int($uow));

        self::assertSame(1, \substr_count($runnerSource, '$this->validator->validate('));
        self::assertTrue($validation < $serviceResolution);
        self::assertTrue($validation < $uow);
    }

    /** @param list<array<string,mixed>> $steps */
    private static function fixture(array $steps): WorkflowIntegrationFixture
    {
        return new WorkflowIntegrationFixture(
            ['verify' => ['summary' => 'Repeatable owner options.', 'steps' => $steps]],
        );
    }

    /** @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    private static function step(array $options): array
    {
        return ['command' => RecordingOwnerCommand::NAME, 'arguments' => [], 'options' => $options];
    }
}
