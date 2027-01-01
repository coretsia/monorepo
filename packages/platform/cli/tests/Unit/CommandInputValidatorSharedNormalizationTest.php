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

namespace Coretsia\Platform\Cli\Tests\Unit;

use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Contracts\Cli\Output\OutputInterface;
use Coretsia\Contracts\Context\ContextAccessorInterface;
use Coretsia\Contracts\Runtime\KernelRuntimeInterface;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Observability\Tracing\NoopTracer;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Kernel\Runtime\UnitOfWorkType;
use Coretsia\Platform\Cli\Catalog\CommandAvailabilityResolver;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Catalog\CommandDescriptor;
use Coretsia\Platform\Cli\Catalog\CommandOverrides;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Command\ListCommand;
use Coretsia\Platform\Cli\Exception\CliInputInvalidException;
use Coretsia\Platform\Cli\Input\ArgvInput;
use Coretsia\Platform\Cli\Input\ArgvInputParser;
use Coretsia\Platform\Cli\Input\CommandInputValidator;
use Coretsia\Platform\Cli\Output\CommandOutputBuffer;
use Coretsia\Platform\Cli\Provider\CliServiceProvider;
use Coretsia\Platform\Cli\Runner\CommandRunner;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalModeCommand;
use Coretsia\Platform\Cli\Workflow\WorkflowSchema;
use Coretsia\Platform\Cli\Workflow\WorkflowStepInputFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

final class CommandInputValidatorSharedNormalizationTest extends TestCase
{
    public function testSingleRepeatableRequiredValueBecomesOneElementList(): void
    {
        $raw = self::input(['item' => 'only']);
        $descriptor = self::descriptor();
        $validator = self::validator();
        $normalized = $validator->normalize($descriptor, $raw);
        $validator->validate($descriptor, $normalized);

        self::assertSame(['item' => 'only'], $raw->options());
        self::assertSame(['item' => ['only']], $normalized->options());
        self::assertSame($raw->tokens(), $normalized->tokens());
        self::assertSame($raw->arguments(), $normalized->arguments());
        self::assertSame($raw->commandName(), $normalized->commandName());
    }

    public function testMultipleRepeatableValuesRetainTheirDeclaredOrder(): void
    {
        $raw = self::input(['mode' => 'fast', 'item' => ['third', 'first', 'second']]);
        $descriptor = self::descriptor();
        $validator = self::validator();
        $normalized = $validator->normalize($descriptor, $raw);
        $validator->validate($descriptor, $normalized);

        self::assertSame(['mode' => 'fast', 'item' => ['third', 'first', 'second']], $normalized->options());
        self::assertSame(['third', 'first', 'second'], $normalized->option('item'));
        $normalizedAgain = $validator->normalize($descriptor, $normalized);
        $validator->validate($descriptor, $normalizedAgain);

        self::assertSame($normalized->options(), $normalizedAgain->options());
    }

    public function testNonRepeatableRequiredOptionRetainsExistingRejectionReason(): void
    {
        $input = self::input(['mode' => ['fast', 'safe']]);

        try {
            $descriptor = self::descriptor();
            $validator = self::validator();
            $normalized = $validator->normalize($descriptor, $input);
            $validator->validate($descriptor, $normalized);
            self::fail('A repeated non-repeatable option must be rejected.');
        } catch (CliInputInvalidException $exception) {
            self::assertSame(CliInputInvalidException::ERROR_CODE, $exception->errorCode());
            self::assertSame(CliInputInvalidException::REASON_OPTION_REPEATED, $exception->reason());
            self::assertSame(
                CliInputInvalidException::ERROR_CODE . ': ' . CliInputInvalidException::REASON_OPTION_REPEATED,
                $exception->getMessage(),
            );
        }
    }

    public function testNormalArgvAndStructuredWorkflowStepShareOneValidationPolicy(): void
    {
        $descriptor = self::descriptor();
        $validator = self::validator();
        $parser = new ArgvInputParser();
        $factory = new WorkflowStepInputFactory();
        $schema = new WorkflowSchema();

        foreach ([['only'], ['third', 'first', 'second']] as $items) {
            $definitions = $schema->normalize([
                'verify' => [
                    'summary' => 'Verify the command input.',
                    'steps' => [
                        [
                            'command' => ExternalModeCommand::NAME,
                            'arguments' => [],
                            'options' => ['item' => \count($items) === 1 ? $items[0] : $items],
                        ],
                    ],
                ],
            ]);
            $workflowInput = $factory->create($definitions['verify']->steps()[0]);
            $normalArgv = [
                'coretsia',
                ExternalModeCommand::NAME,
                ...\array_map(static fn (string $value): string => '--item=' . $value, $items),
            ];
            $normalInput = $parser->parse($normalArgv)->commandInput;

            $normalizedNormal = $validator->normalize($descriptor, $normalInput);
            $validator->validate($descriptor, $normalizedNormal);

            $normalizedWorkflow = $validator->normalizeForWorkflow($descriptor, $workflowInput);

            self::assertInstanceOf(ArgvInput::class, $normalizedWorkflow);
            self::assertSame($normalizedNormal->options(), $normalizedWorkflow->options());
            self::assertSame(['item' => $items], $normalizedWorkflow->options());
            self::assertSame($workflowInput->arguments(), $normalizedWorkflow->arguments());
            self::assertSame($workflowInput->tokens(), $normalizedWorkflow->tokens());
        }

        $invalidStep = $schema->normalize([
            'verify' => [
                'summary' => 'Verify rejection parity.',
                'steps' => [
                    [
                        'command' => ExternalModeCommand::NAME,
                        'arguments' => [],
                        'options' => ['mode' => ['fast', 'safe']],
                    ],
                ],
            ],
        ]);
        $workflowInput = $factory->create($invalidStep['verify']->steps()[0]);
        $normalInput = $parser->parse([
            'coretsia',
            ExternalModeCommand::NAME,
            '--mode=fast',
            '--mode=safe',
        ])->commandInput;

        foreach ([$workflowInput, $normalInput] as $input) {
            try {
                if ($input === $workflowInput) {
                    $validator->normalizeForWorkflow($descriptor, $input);
                } else {
                    $normalized = $validator->normalize($descriptor, $input);
                    $validator->validate($descriptor, $normalized);
                }
                self::fail('The shared validator must reject repeated non-repeatable options.');
            } catch (CliInputInvalidException $exception) {
                self::assertSame(CliInputInvalidException::REASON_OPTION_REPEATED, $exception->reason());
            }
        }
    }

    public function testDeclaredTargetAndAppSelectorsShareCanonicalNormalization(): void
    {
        [$catalog, $validator] = self::targetFixture();
        $parser = new ArgvInputParser();

        foreach (
            [
                SharedNormalizationTargetCommand::NAME => 'target',
                SharedNormalizationAppCommand::NAME => 'app',
            ] as $command => $selector
        ) {
            $descriptor = $catalog->require($command);
            $otherSelector = $selector === 'target' ? 'app' : 'target';
            $raw = $parser->parse([
                'coretsia',
                $command,
                'subject',
                '--' . \strtoupper($selector) . '=web',
                '--' . $otherSelector . '=owner-domain-value',
                '--item=only',
            ])->commandInput;

            self::assertSame(['api', 'web'], $descriptor->scope()->targets());
            self::assertSame(['web'], $descriptor->effectiveTargets());
            self::assertSame($selector, $descriptor->scope()->selector());

            $normalized = $validator->normalize($descriptor, $raw);
            $validator->validate($descriptor, $normalized);

            self::assertSame('only', $raw->option('item'));
            self::assertSame('web', $normalized->option($selector));
            self::assertSame('owner-domain-value', $normalized->option($otherSelector));
            self::assertSame(['only'], $normalized->option('item'));
            self::assertSame(['subject'], $normalized->arguments());
            self::assertSame($raw->tokens(), $normalized->tokens());

            $workflow = $validator->normalizeForWorkflow($descriptor, $raw);

            self::assertInstanceOf(ArgvInput::class, $workflow);
            self::assertSame($normalized->options(), $workflow->options());
            self::assertSame($normalized->arguments(), $workflow->arguments());
        }
    }

    public function testExplicitSelectorsRemainRequiredAndRejectInvalidTargetsBeforeDispatch(): void
    {
        [$catalog, $validator] = self::targetFixture();

        self::assertSame('cli-target-invalid', CliInputInvalidException::REASON_TARGET_INVALID);

        foreach (
            [
                SharedNormalizationTargetCommand::NAME => 'target',
                SharedNormalizationAppCommand::NAME => 'app',
            ] as $command => $selector
        ) {
            $descriptor = $catalog->require($command);
            $otherSelector = $selector === 'target' ? 'app' : 'target';

            self::assertSame(['web'], $descriptor->effectiveTargets());

            foreach (
                [
                    [[], CliInputInvalidException::REASON_TARGET_INVALID, false],
                    [
                        [$selector => 'PRIVATE_UNKNOWN_TARGET'],
                        CliInputInvalidException::REASON_TARGET_INVALID,
                        false,
                    ],
                    [
                        [$selector => 'WEB'],
                        CliInputInvalidException::REASON_TARGET_INVALID,
                        false,
                    ],
                    [
                        [$selector => 'api'],
                        CliInputInvalidException::REASON_TARGET_INVALID,
                        true,
                    ],
                    [
                        [$selector => 'worker'],
                        CliInputInvalidException::REASON_TARGET_INVALID,
                        true,
                    ],
                    [
                        [$selector => ['web', 'web']],
                        CliInputInvalidException::REASON_OPTION_REPEATED,
                        false,
                    ],
                    [
                        [$selector => true],
                        CliInputInvalidException::REASON_OPTION_INVALID,
                        false,
                    ],
                    [
                        [$selector => ''],
                        CliInputInvalidException::REASON_OPTION_INVALID,
                        false,
                    ],
                    [
                        [$otherSelector => 'web'],
                        CliInputInvalidException::REASON_TARGET_INVALID,
                        false,
                    ],
                    [
                        [$selector => 'api', $otherSelector => 'web'],
                        CliInputInvalidException::REASON_TARGET_INVALID,
                        true,
                    ],
                    [
                        ['unrelated' => 'web'],
                        CliInputInvalidException::REASON_OPTION_UNKNOWN,
                        false,
                    ],
                ] as [$options, $reason, $workflowUnavailable]
            ) {
                $this->assertRejectedBeforeDispatch(
                    $descriptor,
                    new ArgvInput([$command], $command, ['subject'], $options),
                    $validator,
                    $reason,
                    $workflowUnavailable,
                );
            }
        }
    }

    public function testFixedWorkerAndUnrelatedDomainOptionsRequireNoExecutionSelector(): void
    {
        [$catalog, $validator] = self::targetFixture();

        $worker = $catalog->require(SharedNormalizationFixedWorkerCommand::NAME);
        self::assertSame('worker', $worker->scope()->fixedTarget());
        self::assertNull($worker->scope()->selector());
        self::assertSame(['worker'], $worker->effectiveTargets());
        self::assertSame([], $worker->options());

        $input = new ArgvInput([$worker->name()], $worker->name(), [], []);
        $normalized = $validator->normalize($worker, $input);
        $validator->validate($worker, $normalized);
        self::assertInstanceOf(
            ArgvInput::class,
            $validator->normalizeForWorkflow($worker, $input),
        );

        $this->assertRejectedBeforeDispatch(
            $worker,
            new ArgvInput([$worker->name()], $worker->name(), [], ['target' => 'worker']),
            $validator,
            CliInputInvalidException::REASON_OPTION_UNKNOWN,
        );

        foreach (
            [
                SharedNormalizationConsoleDomainCommand::NAME => 'console',
                SharedNormalizationProjectDomainCommand::NAME => 'project',
            ] as $name => $kind
        ) {
            $descriptor = $catalog->require($name);

            self::assertSame($kind, $descriptor->scope()->kind());
            self::assertNull($descriptor->scope()->selector());

            foreach ([[], ['target' => 'owner-domain-value']] as $options) {
                $input = new ArgvInput([$name], $name, [], $options);
                $normalized = $validator->normalize($descriptor, $input);
                $validator->validate($descriptor, $normalized);

                self::assertSame($options, $normalized->options());
                self::assertInstanceOf(
                    ArgvInput::class,
                    $validator->normalizeForWorkflow($descriptor, $input),
                );
            }
        }
    }

    public function testStructuralInputFailuresRetainTheirExistingReasons(): void
    {
        [$catalog, $validator] = self::targetFixture();
        $descriptor = $catalog->require(SharedNormalizationTargetCommand::NAME);
        $name = $descriptor->name();

        foreach (
            [
                [[], ['target' => 'web'], CliInputInvalidException::REASON_ARGUMENT_COUNT_INVALID],
                [
                    ['subject', 'extra'],
                    ['target' => 'web'],
                    CliInputInvalidException::REASON_ARGUMENT_COUNT_INVALID,
                ],
                [
                    ['subject'],
                    ['target' => 'web', 'unrelated' => true],
                    CliInputInvalidException::REASON_OPTION_UNKNOWN,
                ],
                [
                    ['subject'],
                    ['target' => 'web', 'item' => []],
                    CliInputInvalidException::REASON_OPTION_INVALID,
                ],
                [
                    ['subject'],
                    ['target' => 'web', 'item' => ['valid', '']],
                    CliInputInvalidException::REASON_OPTION_INVALID,
                ],
                [
                    ['subject'],
                    ['target' => 'web', 'mode' => ['one', 'two']],
                    CliInputInvalidException::REASON_OPTION_REPEATED,
                ],
            ] as [$arguments, $options, $reason]
        ) {
            $this->assertRejectedBeforeDispatch(
                $descriptor,
                new ArgvInput([$name], $name, $arguments, $options),
                $validator,
                $reason,
            );
        }
    }

    public function testTargetOptionIsNotAFirstClassGlobalParserOption(): void
    {
        try {
            new ArgvInputParser()->parse([
                'coretsia',
                '--target=web',
                SharedNormalizationTargetCommand::NAME,
            ]);
        } catch (CliInputInvalidException $exception) {
            self::assertSame(CliInputInvalidException::REASON_COMMAND_MISSING, $exception->reason());
            self::assertSame(CliInputInvalidException::ERROR_CODE, $exception->errorCode());
            return;
        }

        self::fail('Target selection must not be parsed as a global option.');
    }

    public function testListTargetFiltersPresentationWithoutChangingProjectExecutionScope(): void
    {
        [$catalog, $validator] = self::targetFixture();
        $descriptor = $catalog->require(ListCommand::NAME);

        self::assertSame('project', $descriptor->scope()->kind());
        self::assertNull($descriptor->scope()->selector());
        self::assertSame([], $descriptor->effectiveTargets());

        $unfiltered = new ArgvInput(['list'], ListCommand::NAME, [], []);
        $validator->validate($descriptor, $validator->normalize($descriptor, $unfiltered));

        $input = new ArgvInputParser()->parse([
            'coretsia',
            'list',
            '--target=web',
        ])->commandInput;
        $normalized = $validator->normalize($descriptor, $input);
        $validator->validate($descriptor, $normalized);

        $runtime = $this->createMock(KernelRuntimeInterface::class);
        $runtime->expects(self::once())
            ->method('runUnitOfWork')
            ->with(
                UnitOfWorkType::CLI,
                self::anything(),
                ['operation' => ListCommand::NAME, 'output_format' => 'json'],
            )
            ->willReturnCallback(
                static fn (string $type, callable $body, array $attributes): mixed => $body(),
            );

        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())
            ->method('get')
            ->with(ListCommand::class)
            ->willReturn(new ListCommand($catalog));
        $container->expects(self::never())->method('has');

        $output = new CommandOutputBuffer();

        self::assertSame(
            0,
            $this->runner($runtime, $container, $validator)
                ->run($descriptor, $normalized, $output, 'json'),
        );

        $groups = $output->finalize()->records()[0]['payload']['groups'];

        self::assertSame(['probe'], \array_keys($groups));
        self::assertSame(
            [SharedNormalizationAppCommand::NAME, SharedNormalizationTargetCommand::NAME],
            \array_column($groups['probe'], 'name'),
        );
        self::assertSame([['web'], ['web']], \array_column($groups['probe'], 'targets'));
        self::assertSame(['app', 'target'], \array_column($groups['probe'], 'selector'));
        self::assertSame('project', $descriptor->scope()->kind());
        self::assertNull($descriptor->scope()->selector());
        self::assertSame([], $descriptor->effectiveTargets());
    }

    public function testInvalidOrInactiveListFiltersFailBeforeServiceResolutionAndUow(): void
    {
        [$catalog, $validator] = self::targetFixture();
        $descriptor = $catalog->require(ListCommand::NAME);

        foreach (
            [
                ['PRIVATE_UNKNOWN_TARGET', CliInputInvalidException::REASON_TARGET_INVALID, false],
                ['api', CliInputInvalidException::REASON_TARGET_INVALID, true],
                [['web', 'worker'], CliInputInvalidException::REASON_OPTION_REPEATED, false],
                [true, CliInputInvalidException::REASON_OPTION_INVALID, false],
            ] as [$target, $reason, $workflowUnavailable]
        ) {
            $this->assertRejectedBeforeDispatch(
                $descriptor,
                new ArgvInput(['list'], ListCommand::NAME, [], ['target' => $target]),
                $validator,
                $reason,
                $workflowUnavailable,
            );
        }
    }

    private function assertRejectedBeforeDispatch(
        CommandDescriptor $descriptor,
        ArgvInput $input,
        CommandInputValidator $validator,
        string $reason,
        bool $workflowUnavailable = false,
    ): void {
        $runtime = $this->createMock(KernelRuntimeInterface::class);
        $runtime->expects(self::never())->method('runUnitOfWork');
        $runtime->expects(self::never())->method('beginUnitOfWork');
        $runtime->expects(self::never())->method('afterUnitOfWork');

        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $container->expects(self::never())->method('has');

        $normalized = $validator->normalize($descriptor, $input);

        try {
            $this->runner($runtime, $container, $validator)->run(
                $descriptor,
                $normalized,
                new CommandOutputBuffer(),
                'plain',
            );
            self::fail('Invalid input must fail before service resolution or UnitOfWork.');
        } catch (CliInputInvalidException $exception) {
            self::assertSame($reason, $exception->reason());
            self::assertSame(CliInputInvalidException::ERROR_CODE, $exception->errorCode());
            self::assertSame(
                CliInputInvalidException::ERROR_CODE . ': ' . $reason,
                $exception->getMessage(),
            );
        }

        if ($workflowUnavailable) {
            self::assertNull($validator->normalizeForWorkflow($descriptor, $input));
            return;
        }

        try {
            $validator->normalizeForWorkflow($descriptor, $input);
            self::fail('Malformed input must not become an unavailable workflow step.');
        } catch (CliInputInvalidException $exception) {
            self::assertSame($reason, $exception->reason());
            self::assertSame(CliInputInvalidException::ERROR_CODE, $exception->errorCode());
        }
    }

    private function runner(
        KernelRuntimeInterface $runtime,
        ContainerInterface $container,
        CommandInputValidator $validator,
    ): CommandRunner {
        return new CommandRunner(
            runtime: $runtime,
            context: $this->createStub(ContextAccessorInterface::class),
            tracer: new NoopTracer(),
            meter: new NoopMeter(),
            logger: new NullLogger(),
            container: $container,
            stopwatch: new Stopwatch(),
            validator: $validator,
        );
    }

    /** @return array{CommandCatalog, CommandInputValidator} */
    private static function targetFixture(): array
    {
        $registry = new TagRegistry();
        $origins = [];

        $projectTargets = [
            ['app' => 'console'],
            ['app' => 'web'],
            ['app' => 'worker'],
        ];

        foreach (
            [
                ListCommand::class,
                SharedNormalizationTargetCommand::class,
                SharedNormalizationAppCommand::class,
                SharedNormalizationFixedWorkerCommand::class,
                SharedNormalizationConsoleDomainCommand::class,
                SharedNormalizationProjectDomainCommand::class,
            ] as $class
        ) {
            $registry->add(ReservedTags::CLI_COMMAND, $class, meta: [
                'name' => $class::NAME,
                'summary' => $class::SUMMARY,
                'group' => $class::GROUP,
                'hidden' => $class::HIDDEN,
                'arguments' => $class::ARGUMENTS,
                'options' => $class::OPTIONS,
                'scope' => $class::SCOPE,
            ]);

            $origins[] = [
                'serviceId' => $class,
                'kind' => 'native',
                'moduleId' => $class === ListCommand::class ? 'platform.cli' : 'test.normalization',
                'providerClass' => $class === ListCommand::class ? CliServiceProvider::class : self::class,
                'enabledTargets' => $class === ListCommand::class
                    ? [['app' => 'console']]
                    : $projectTargets,
            ];
        }

        $context = new ConsoleCommandAvailabilityContext(
            projectTargets: $projectTargets,
            serviceOrigins: $origins,
        );

        return [
            new CommandCatalog(
                $registry,
                new CommandTagSchema(),
                new CommandOverrides(),
                [],
                CommandAvailabilityResolver::reservedBuiltInServiceIds(),
                new CommandAvailabilityResolver($context),
            ),
            new CommandInputValidator($context),
        ];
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

    private static function descriptor(): CommandDescriptor
    {
        return CommandDescriptor::fromValidatedMetadata(ExternalModeCommand::class, [
            'name' => ExternalModeCommand::NAME,
            'summary' => ExternalModeCommand::SUMMARY,
            'group' => ExternalModeCommand::GROUP,
            'hidden' => ExternalModeCommand::HIDDEN,
            'arguments' => ExternalModeCommand::ARGUMENTS,
            'options' => ExternalModeCommand::OPTIONS,
            'scope' => ExternalModeCommand::SCOPE,
        ])->withAvailability('test.external', ['console']);
    }

    /** @param array<string, string|bool|list<string>|null> $options */
    private static function input(array $options): ArgvInput
    {
        return new ArgvInput(
            tokens: [ExternalModeCommand::NAME],
            commandName: ExternalModeCommand::NAME,
            arguments: [],
            options: $options,
        );
    }
}

abstract class SharedNormalizationProbeCommand implements CommandInterface
{
    public const string NAME = 'probe:base';
    public const string SUMMARY = 'Shared input normalization fixture.';
    public const string GROUP = 'probe';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [];
    public const array SCOPE = [
        'kind' => 'console',
        'targets' => [['app' => 'console']],
        'selector' => null,
    ];

    public function __construct()
    {
        throw new \LogicException('Input validation must not construct owner commands.');
    }

    public function name(): string
    {
        return static::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        throw new \LogicException('Input validation must not execute owner commands.');
    }
}

final class SharedNormalizationTargetCommand extends SharedNormalizationProbeCommand
{
    public const string NAME = 'probe:target';
    public const array ARGUMENTS = [
        ['name' => 'subject', 'summary' => 'Subject.', 'required' => true, 'variadic' => false],
    ];
    public const array OPTIONS = [
        ...ExternalModeCommand::OPTIONS,
        [
            'name' => 'target',
            'summary' => 'Target value.',
            'value' => 'required',
            'repeatable' => false,
        ],
        [
            'name' => 'app',
            'summary' => 'Application value.',
            'value' => 'required',
            'repeatable' => false,
        ],
    ];
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [
            ['app' => 'api'],
            ['app' => 'web'],
        ],
        'selector' => 'target',
    ];
}

final class SharedNormalizationAppCommand extends SharedNormalizationProbeCommand
{
    public const string NAME = 'probe:app';
    public const array ARGUMENTS = SharedNormalizationTargetCommand::ARGUMENTS;
    public const array OPTIONS = SharedNormalizationTargetCommand::OPTIONS;
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [
            ['app' => 'api'],
            ['app' => 'web'],
        ],
        'selector' => 'app',
    ];
}

final class SharedNormalizationFixedWorkerCommand extends SharedNormalizationProbeCommand
{
    public const string NAME = 'probe:worker';
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [['app' => 'worker']],
        'selector' => null,
    ];
}

final class SharedNormalizationConsoleDomainCommand extends SharedNormalizationProbeCommand
{
    public const string NAME = 'probe:console-domain';
    public const array OPTIONS = [
        [
            'name' => 'target',
            'summary' => 'Owner domain value.',
            'value' => 'required',
            'repeatable' => false,
        ],
    ];
}

final class SharedNormalizationProjectDomainCommand extends SharedNormalizationProbeCommand
{
    public const string NAME = 'probe:project-domain';
    public const array OPTIONS = SharedNormalizationConsoleDomainCommand::OPTIONS;
    public const array SCOPE = [
        'kind' => 'project',
        'targets' => [],
        'selector' => null,
    ];
}
