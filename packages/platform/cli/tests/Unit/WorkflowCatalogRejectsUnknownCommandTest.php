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
use Coretsia\Platform\Cli\Catalog\CommandOverrides;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Command\ConfigValidateCommand;
use Coretsia\Platform\Cli\Exception\CliInputInvalidException;
use Coretsia\Platform\Cli\Exception\WorkflowDefinitionInvalidException;
use Coretsia\Platform\Cli\Exception\WorkflowNotFoundException;
use Coretsia\Platform\Cli\Input\CommandInputValidator;
use Coretsia\Platform\Cli\Provider\CliServiceProvider;
use Coretsia\Platform\Cli\Runner\CommandRunner;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalCommandServiceProvider;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalModeCommand;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalOwnerService;
use Coretsia\Platform\Cli\Workflow\WorkflowCatalog;
use Coretsia\Platform\Cli\Workflow\WorkflowRunner;
use Coretsia\Platform\Cli\Workflow\WorkflowSchema;
use Coretsia\Platform\Cli\Workflow\WorkflowStepInputFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

final class WorkflowCatalogRejectsUnknownCommandTest extends TestCase
{
    protected function setUp(): void
    {
        UnknownCatalogKnownProbeCommand::$constructorCalls = 0;
        UnknownCatalogKnownProbeCommand::$runCalls = 0;
    }

    public function testUnknownReferenceOmitsOnlyRejectedWorkflowBeforeAnyStepIsDispatched(): void
    {
        $secretArgument = 'PRIVATE_STEP_ARGUMENT';
        $secretOption = 'PRIVATE_OPTION_VALUE';
        $definitions = new WorkflowSchema()->normalize([
            'zeta' => [
                'summary' => 'Later workflow remains validated.',
                'steps' => [
                    self::step('probe:known'),
                    self::step('external:mode', [$secretArgument], ['private-option' => $secretOption]),
                    self::step('probe:known'),
                ],
            ],
            'alpha' => [
                'summary' => 'Earlier valid workflow remains available.',
                'steps' => [self::step('probe:known')],
            ],
        ]);
        self::assertSame(['alpha', 'zeta'], \array_keys($definitions));

        $availability = self::availabilityContext(false);
        $catalog = new WorkflowCatalog(
            $definitions,
            self::commands(false, $availability),
            new CommandInputValidator($availability),
            new WorkflowStepInputFactory(),
        );
        self::assertSame(['alpha' => $definitions['alpha']], $catalog->definitions());
        self::assertSame($definitions['alpha'], $catalog->require('alpha'));

        try {
            $catalog->require('zeta');
            self::fail('A declared workflow with an unknown reference must be rejected.');
        } catch (WorkflowDefinitionInvalidException $exception) {
            self::assertSame(WorkflowDefinitionInvalidException::ERROR_CODE, $exception->errorCode());
            self::assertSame(WorkflowDefinitionInvalidException::REASON_COMMAND_UNKNOWN, $exception->reason());
            self::assertSame(
                WorkflowDefinitionInvalidException::ERROR_CODE . ': ' . WorkflowDefinitionInvalidException::REASON_COMMAND_UNKNOWN,
                $exception->getMessage(),
            );
            self::assertNull($exception->getPrevious());
            foreach (
                [
                    'external:mode',
                    $secretArgument,
                    'private-option',
                    $secretOption,
                    UnknownCatalogKnownProbeCommand::class,
                    'alpha',
                    'zeta',
                ] as $private
            ) {
                self::assertStringNotContainsString($private, $exception->getMessage());
            }
        }
        self::assertSame(0, UnknownCatalogKnownProbeCommand::$constructorCalls);
        self::assertSame(0, UnknownCatalogKnownProbeCommand::$runCalls);
    }

    public function testOnlyFinalCommandCatalogDeterminesWhetherAReferenceExists(): void
    {
        $definitions = new WorkflowSchema()->normalize([
            'verify' => [
                'summary' => 'Verify against final command catalog.',
                'steps' => [self::step('external:mode'), self::step('probe:known')],
            ],
        ]);
        foreach ([[false, true], [true, false]] as [$includeExternal, $externalAvailable]) {
            $availability = self::availabilityContext($includeExternal, $externalAvailable);
            $without = self::commands($includeExternal, $availability);
            self::assertNull($without->find(ExternalModeCommand::NAME));

            $workflows = new WorkflowCatalog(
                $definitions,
                $without,
                new CommandInputValidator($availability),
                new WorkflowStepInputFactory(),
            );
            self::assertSame([], $workflows->definitions());

            try {
                $workflows->require('verify');
                self::fail('Absent and scope-unavailable commands must reject the declared workflow.');
            } catch (WorkflowDefinitionInvalidException $exception) {
                self::assertSame(WorkflowDefinitionInvalidException::ERROR_CODE, $exception->errorCode());
                self::assertSame(WorkflowDefinitionInvalidException::REASON_COMMAND_UNKNOWN, $exception->reason());
                self::assertSame(
                    WorkflowDefinitionInvalidException::ERROR_CODE . ': ' . WorkflowDefinitionInvalidException::REASON_COMMAND_UNKNOWN,
                    $exception->getMessage(),
                );
            }

            try {
                $workflows->require('undeclared');
                self::fail('An undeclared workflow must retain the not-found boundary.');
            } catch (WorkflowNotFoundException $exception) {
                self::assertSame(WorkflowNotFoundException::ERROR_CODE, $exception->errorCode());
                self::assertSame(WorkflowNotFoundException::REASON_WORKFLOW_NOT_FOUND, $exception->reason());
                self::assertSame('CORETSIA_CLI_WORKFLOW_NOT_FOUND: workflow-not-found', $exception->getMessage());
            }
        }

        $availability = self::availabilityContext(true);
        $with = self::commands(true, $availability);
        self::assertSame(ExternalModeCommand::class, $with->require(ExternalModeCommand::NAME)->serviceId());
        $workflows = new WorkflowCatalog(
            $definitions,
            $with,
            new CommandInputValidator($availability),
            new WorkflowStepInputFactory(),
        );
        self::assertSame(['verify'], \array_keys($workflows->definitions()));
        self::assertSame(
            ['external:mode', 'probe:known'],
            \array_map(
                static fn ($step): string => $step->command(),
                $workflows->require('verify')->steps(),
            ),
        );
        self::assertSame(0, UnknownCatalogKnownProbeCommand::$constructorCalls);
        self::assertSame(0, UnknownCatalogKnownProbeCommand::$runCalls);
    }

    public function testFailurePrecedenceDoesNotPreventUnrelatedWorkflowExecution(): void
    {
        $availability = self::availabilityContext(true);
        $commands = self::commands(true, $availability);
        $validator = new CommandInputValidator($availability);
        $inputs = new WorkflowStepInputFactory();
        $unknown = self::step('probe:absent');
        $unavailable = self::step(ConfigValidateCommand::NAME, options: ['target' => 'api']);
        $invalidArgument = self::step(UnknownCatalogKnownProbeCommand::NAME, ['PRIVATE_ARGUMENT']);
        $invalidOption = self::step(
            UnknownCatalogKnownProbeCommand::NAME,
            options: ['private-option' => 'PRIVATE_VALUE'],
        );
        $valid = self::step(ExternalModeCommand::NAME, options: ['mode' => 'fast', 'item' => 'single']);
        $raw = [];

        foreach (
            [
                'unknown-first' => [$valid, $unknown, $unavailable, $valid],
                'target-first' => [$valid, $unavailable, $unknown, $valid],
                'argument-first' => [$unknown, $unavailable, $invalidArgument, $invalidOption],
                'option-first' => [$unavailable, $unknown, $invalidOption, $invalidArgument],
                'valid' => [$valid],
            ] as $name => $steps
        ) {
            $raw[$name] = ['summary' => 'Verify workflow admission.', 'steps' => $steps];
        }

        $definitions = new WorkflowSchema()->normalize($raw);
        $workflows = new WorkflowCatalog($definitions, $commands, $validator, $inputs);
        self::assertSame(['console', 'web'], $commands->require(ConfigValidateCommand::NAME)->effectiveTargets());
        self::assertSame(['valid' => $definitions['valid']], $workflows->definitions());

        $owner = new ExternalOwnerService();
        $runtime = $this->createMock(KernelRuntimeInterface::class);
        $runtime->expects(self::once())
            ->method('runUnitOfWork')
            ->with(
                UnitOfWorkType::CLI,
                self::anything(),
                ['operation' => ExternalModeCommand::NAME, 'output_format' => 'json'],
            )
            ->willReturnCallback(
                static fn (string $type, callable $body, array $attributes): mixed => $body(),
            );
        $context = $this->createStub(ContextAccessorInterface::class);
        $context->method('has')->willReturn(false);
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())
            ->method('get')
            ->with(ExternalModeCommand::class)
            ->willReturnCallback(static fn (string $id): object => new ExternalModeCommand($owner));
        $container->expects(self::never())->method('has');
        $runner = new WorkflowRunner(
            $commands,
            $validator,
            new CommandRunner(
                $runtime,
                $context,
                new NoopTracer(),
                new NoopMeter(),
                new NullLogger(),
                $container,
                new Stopwatch(),
                $validator,
            ),
            $inputs,
        );

        foreach (
            [
                'unknown-first' => [
                    WorkflowDefinitionInvalidException::class,
                    WorkflowDefinitionInvalidException::ERROR_CODE,
                    WorkflowDefinitionInvalidException::REASON_COMMAND_UNKNOWN,
                ],
                'target-first' => [
                    CliInputInvalidException::class,
                    CliInputInvalidException::ERROR_CODE,
                    CliInputInvalidException::REASON_TARGET_INVALID,
                ],
                'argument-first' => [
                    CliInputInvalidException::class,
                    CliInputInvalidException::ERROR_CODE,
                    CliInputInvalidException::REASON_ARGUMENT_COUNT_INVALID,
                ],
                'option-first' => [
                    CliInputInvalidException::class,
                    CliInputInvalidException::ERROR_CODE,
                    CliInputInvalidException::REASON_OPTION_UNKNOWN,
                ],
            ] as $name => [$type, $code, $reason]
        ) {
            try {
                $runner->run($workflows->require($name), 'json');
                self::fail('Rejected workflows must never partially execute.');
            } catch (WorkflowDefinitionInvalidException|CliInputInvalidException $exception) {
                self::assertSame($type, \get_class($exception));
                self::assertSame($code, $exception->errorCode());
                self::assertSame($reason, $exception->reason());
                self::assertSame($code . ': ' . $reason, $exception->getMessage());
            }

            self::assertSame([], $owner->invocations());
        }

        $result = $runner->run($workflows->require('valid'), 'json');
        self::assertSame(0, $result->exitCode());
        self::assertSame('success', $result->outcome());
        self::assertCount(1, $result->steps());
        self::assertSame(ExternalModeCommand::NAME, $result->steps()[0]->command());
        self::assertSame([['payload' => ['handled' => true], 'type' => 'json']], $result->steps()[0]->records());
        self::assertSame([['mode' => 'fast', 'items' => ['single']]], $owner->invocations());
        self::assertSame(0, UnknownCatalogKnownProbeCommand::$constructorCalls);
        self::assertSame(0, UnknownCatalogKnownProbeCommand::$runCalls);
    }

    /**
     * @param list<string> $arguments
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private static function step(string $command, array $arguments = [], array $options = []): array
    {
        return ['command' => $command, 'arguments' => $arguments, 'options' => $options];
    }

    private static function availabilityContext(
        bool $includeExternal,
        bool $externalAvailable = true,
    ): ConsoleCommandAvailabilityContext {
        $origins = [
            [
                'serviceId' => UnknownCatalogKnownProbeCommand::class,
                'kind' => 'native',
                'moduleId' => 'test.workflow',
                'providerClass' => self::class,
                'enabledTargets' => [['app' => 'console']],
            ],
            [
                'serviceId' => ConfigValidateCommand::class,
                'kind' => 'native',
                'moduleId' => 'platform.cli',
                'providerClass' => CliServiceProvider::class,
                'enabledTargets' => [['app' => 'console']],
            ],
        ];
        if ($includeExternal) {
            $origins[] = [
                'serviceId' => ExternalModeCommand::class,
                'kind' => $externalAvailable ? 'native' : 'contribution',
                'moduleId' => 'test.external',
                'providerClass' => ExternalCommandServiceProvider::class,
                'enabledTargets' => [['app' => $externalAvailable ? 'console' : 'web']],
            ];
        }

        return new ConsoleCommandAvailabilityContext(
            projectTargets: [['app' => 'console'], ['app' => 'web']],
            serviceOrigins: $origins,
        );
    }

    private static function commands(
        bool $includeExternal,
        ConsoleCommandAvailabilityContext $availability,
    ): CommandCatalog {
        $registry = new TagRegistry();
        $classes = [UnknownCatalogKnownProbeCommand::class, ConfigValidateCommand::class];
        if ($includeExternal) {
            $classes[] = ExternalModeCommand::class;
        }
        foreach ($classes as $class) {
            $registry->add(ReservedTags::CLI_COMMAND, $class, meta: [
                'name' => $class::NAME,
                'summary' => $class::SUMMARY,
                'group' => $class::GROUP,
                'hidden' => $class::HIDDEN,
                'arguments' => $class::ARGUMENTS,
                'options' => $class::OPTIONS,
                'scope' => $class::SCOPE,
            ]);
        }

        return new CommandCatalog(
            $registry,
            new CommandTagSchema(),
            new CommandOverrides(),
            [],
            CommandAvailabilityResolver::reservedBuiltInServiceIds(),
            new CommandAvailabilityResolver($availability),
        );
    }
}

final class UnknownCatalogKnownProbeCommand implements CommandInterface
{
    public static int $constructorCalls = 0;
    public static int $runCalls = 0;
    public const string NAME = 'probe:known';
    public const string SUMMARY = 'Known command reference without service resolution.';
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
        ++self::$constructorCalls;
        throw new \LogicException('catalog-must-not-resolve-command-services');
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        ++self::$runCalls;
        return 0;
    }
}
