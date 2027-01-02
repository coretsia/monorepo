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

use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Platform\Cli\Catalog\CommandDescriptor;
use Coretsia\Platform\Cli\Command\CacheVerifyCommand;
use Coretsia\Platform\Cli\Command\ConfigCompileCommand;
use Coretsia\Platform\Cli\Command\ConfigDebugCommand;
use Coretsia\Platform\Cli\Command\ConfigHashCommand;
use Coretsia\Platform\Cli\Command\ConfigValidateCommand;
use Coretsia\Platform\Cli\Command\DebugModulesCommand;
use Coretsia\Platform\Cli\Exception\CliInputInvalidException;
use Coretsia\Platform\Cli\Input\ArgvInputParser;
use Coretsia\Platform\Cli\Input\CommandInputValidator;
use Coretsia\Platform\Cli\Kernel\KernelOpsRequestResolver;
use Coretsia\Platform\Cli\Output\CommandOutputBuffer;
use Coretsia\Platform\Cli\Tests\Integration\Support\CliIntegrationTestCase;
use Coretsia\Platform\Cli\Tests\Integration\Support\KernelOpsCommandFixture;

final class KernelCommandsRequireExplicitTargetTest extends CliIntegrationTestCase
{
    private const array COMMANDS = [
        CacheVerifyCommand::class => 'verifyCache',
        ConfigCompileCommand::class => 'compileConfig',
        ConfigDebugCommand::class => 'debugConfig',
        ConfigHashCommand::class => 'hashConfig',
        ConfigValidateCommand::class => 'validateConfig',
        DebugModulesCommand::class => 'debugModules',
    ];

    public function testMissingOrIneligibleTargetIsRejectedBySharedValidatorBeforeAnyKernelOperation(): void
    {
        $validator = self::validator();

        foreach (\array_keys(self::COMMANDS) as $class) {
            $descriptor = self::descriptor($class);
            self::assertSame(['console'], $descriptor->effectiveTargets());

            $valid = new ArgvInputParser()->parse([
                'coretsia',
                $class::NAME,
                '--target=console',
            ]);
            $validator->validate($descriptor, $validator->normalize($descriptor, $valid->commandInput));

            foreach ([null, 'web', 'api', 'worker', 'unknown'] as $target) {
                $parsed = new ArgvInputParser()->parse([
                    'coretsia',
                    $class::NAME,
                    ...($target === null ? [] : ['--target=' . $target]),
                ]);
                $input = $validator->normalize($descriptor, $parsed->commandInput);

                try {
                    $validator->validate($descriptor, $input);
                    self::fail('Missing or ineligible target must fail shared input validation.');
                } catch (CliInputInvalidException $exception) {
                    self::assertSame(CliInputInvalidException::ERROR_CODE, $exception->errorCode());
                    self::assertSame(CliInputInvalidException::REASON_TARGET_INVALID, $exception->reason());
                }

                $fixture = new KernelOpsCommandFixture(['console']);
                $result = $fixture->run($class::NAME, $target);

                self::assertSame(1, $result['exit']);
                self::assertSame('', $result['stderr']);
                self::assertSame([
                    [
                        'code' => CliInputInvalidException::ERROR_CODE,
                        'message' => CliInputInvalidException::REASON_TARGET_INVALID,
                        'type' => 'error',
                    ],
                ], self::jsonRecord($result['stdout'])['data']['records']);
                self::assertSame([], $fixture->container->resolvedIds);
                self::assertSame([], $fixture->ops->calls);
                self::assertSame(0, $fixture->runtime->calls);
                self::assertSame([], $fixture->runtime->events);
            }
        }
    }

    public function testDirectCommandInvocationRejectsMissingTargetBeforeAnyKernelOperation(): void
    {
        foreach (self::COMMANDS as $class => $method) {
            $ops = $this->createMock(KernelOpsInterface::class);
            $ops->expects(self::never())->method($method);
            $command = new $class($ops, new KernelOpsRequestResolver());
            $parsed = new ArgvInputParser()->parse(['coretsia', $class::NAME]);

            try {
                $command->run($parsed->commandInput, new CommandOutputBuffer());
                self::fail('Direct Kernel operation invocation requires explicit --target.');
            } catch (CliInputInvalidException $exception) {
                self::assertSame(CliInputInvalidException::ERROR_CODE, $exception->errorCode());
                self::assertSame(CliInputInvalidException::REASON_TARGET_INVALID, $exception->reason(), $class);
            }
        }
    }

    public function testEmptyTargetFailsStructuralValidationBeforeKernelOperationDispatch(): void
    {
        foreach (\array_keys(self::COMMANDS) as $class) {
            $parsed = new ArgvInputParser()->parse(['coretsia', $class::NAME, '--target=']);
            try {
                $validator = self::validator();
                $descriptor = self::descriptor($class);
                $validator->validate($descriptor, $validator->normalize($descriptor, $parsed->commandInput));
                self::fail('Empty target must fail before resolving a command.');
            } catch (CliInputInvalidException $exception) {
                self::assertSame(CliInputInvalidException::REASON_OPTION_INVALID, $exception->reason(), $class);
            }
        }
    }

    public function testPackagedBinaryNeverInfersTargetOrPreset(): void
    {
        $root = self::consumer();
        try {
            self::write($root . '/config/logging.php', "<?php return ['driver' => 'null'];\n");
            self::write($root . '/config/app.php', "<?php return ['activeTargets' => ['console']];\n");

            self::assertSafeFailure(
                self::execute($root . '/vendor/bin/coretsia', ['config:validate', '--format=plain']),
                'CORETSIA_CLI_INPUT_INVALID: cli-target-invalid',
            );
            self::assertSafeFailure(
                self::execute($root . '/vendor/bin/coretsia', ['config:validate', '--target=', '--format=plain']),
                'CORETSIA_CLI_INPUT_INVALID: cli-option-invalid',
            );

            foreach (['web', 'api', 'worker', 'unknown'] as $target) {
                self::assertSafeFailure(
                    self::execute($root . '/vendor/bin/coretsia', [
                        'config:validate',
                        '--target=' . $target,
                        '--format=plain',
                    ]),
                    'CORETSIA_CLI_INPUT_INVALID: cli-target-invalid',
                );
            }

            $valid = self::execute($root . '/vendor/bin/coretsia', [
                'config:validate',
                '--target=console',
                '--format=json',
            ]);
            self::assertSame(0, $valid['exit'], $valid['stderr']);
            $payload = self::jsonRecord($valid['stdout'])['data']['records'][0]['payload'];
            self::assertSame('console', $payload['app_target']);
            self::assertTrue($payload['data']['valid']);
            self::assertNoArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    private static function validator(): CommandInputValidator
    {
        return new CommandInputValidator(
            new ConsoleCommandAvailabilityContext(
                projectTargets: [['app' => 'console']],
                serviceOrigins: [],
            ),
        );
    }

    /** @param class-string $class */
    private static function descriptor(string $class): CommandDescriptor
    {
        return CommandDescriptor::fromValidatedMetadata($class, [
            'name' => $class::NAME,
            'summary' => $class::SUMMARY,
            'group' => $class::GROUP,
            'hidden' => $class::HIDDEN,
            'arguments' => $class::ARGUMENTS,
            'options' => $class::OPTIONS,
            'scope' => $class::SCOPE,
        ])->withAvailability('platform.cli', ['console']);
    }
}
