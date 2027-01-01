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

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Context\ContextAccessorInterface;
use Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Observability\Tracing\NoopSpan;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Module\Exception\InvalidModuleSelectionException;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Kernel\Runtime\UnitOfWorkType;
use Coretsia\Platform\Cli\Application\CliApplication;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Command\ConfigValidateCommand;
use Coretsia\Platform\Cli\Command\ListCommand;
use Coretsia\Platform\Cli\Command\WorkflowListCommand;
use Coretsia\Platform\Cli\Command\WorkflowRunCommand;
use Coretsia\Platform\Cli\Diagnostics\ExceptionRenderer;
use Coretsia\Platform\Cli\Exception\CliInputInvalidException;
use Coretsia\Platform\Cli\Exception\WorkflowDefinitionInvalidException;
use Coretsia\Platform\Cli\Input\ArgvInputParser;
use Coretsia\Platform\Cli\Input\CommandInputValidator;
use Coretsia\Platform\Cli\Output\ColorResolver;
use Coretsia\Platform\Cli\Output\ConsoleOutputWriter;
use Coretsia\Platform\Cli\Output\FormatResolver;
use Coretsia\Platform\Cli\Output\OutputFormatter;
use Coretsia\Platform\Cli\Output\TerminalCapabilities;
use Coretsia\Platform\Cli\Runner\CommandRunner;
use Coretsia\Platform\Cli\Tests\Integration\Support\BoundaryScenarioRuntime;
use Coretsia\Platform\Cli\Tests\Integration\Support\CliIntegrationTestCase;
use Coretsia\Platform\Cli\UX\SmartSuggestor;
use Coretsia\Platform\Cli\Workflow\WorkflowCatalog;
use Coretsia\Platform\Cli\Workflow\WorkflowRunner;
use Coretsia\Platform\Cli\Workflow\WorkflowSchema;
use Coretsia\Platform\Cli\Workflow\WorkflowStepInputFactory;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Coretsia\Platform\Routing\Console\RoutesValidateCommand;
use Coretsia\Platform\Routing\Exception\RoutesCommandTargetInvalidException;
use Coretsia\Platform\Worker\Console\WorkerCommandTargetResolver;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Internal\WorkerCommandTargetResolverInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorResolverInterface;
use Coretsia\Platform\Worker\Runtime\WorkerPoolSpec;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

final class CommandTargetDispatchGuardTest extends CliIntegrationTestCase
{
    /**
     * @param list<string> $targets
     * @param list<string> $tokens
     */
    #[DataProvider('directRejections')]
    public function testRejectedDirectInputNeverEntersExecutionBoundary(
        array $targets,
        array $tokens,
        string $reason,
    ): void {
        $root = self::temporaryRoot('dispatch-denied');
        try {
            self::project($root, $targets);
            $fixture = $this->fixture($root);
            $reads = self::reads($root);
            $result = $fixture->run($tokens);
            self::assertError($result, CliInputInvalidException::ERROR_CODE, $reason);
            self::assertSame([], $fixture->container->resolved);
            self::assertSame([], $fixture->runtime->invocations);
            self::assertSame([], $fixture->spans);
            self::assertSame([], $fixture->metrics);
            self::assertSame([], $fixture->logs);
            self::assertSame($reads, self::reads($root));
            self::assertDirectoryDoesNotExist($root . '/var/cache');
        } finally {
            self::removeTree($root);
        }
    }

    public static function directRejections(): iterable
    {
        $targets = ['web', 'worker'];
        $invalid = CliInputInvalidException::REASON_TARGET_INVALID;
        $unknown = CliInputInvalidException::REASON_OPTION_UNKNOWN;

        yield 'missing-target' => [$targets, ['config:validate'], $invalid];
        yield 'unknown-target' => [$targets, ['config:validate', '--target=unknown'], $invalid];
        yield 'inactive-target' => [$targets, ['config:validate', '--target=api'], $invalid];
        yield 'undeclared-app' => [$targets, ['config:validate', '--app=web'], $unknown];
        yield 'missing-app-singleton' => [$targets, ['routes:validate'], $invalid];
        yield 'unknown-app' => [$targets, ['routes:validate', '--app=unknown'], $invalid];
        yield 'inactive-app' => [$targets, ['routes:validate', '--app=api'], $invalid];
        yield 'member-but-unavailable-worker' => [$targets, ['routes:validate', '--app=worker'], $invalid];
        yield 'member-but-unavailable-console' => [$targets, ['routes:validate', '--app=console'], $invalid];
        yield 'undeclared-target' => [$targets, ['routes:validate', '--target=web'], $unknown];
        yield 'fixed-worker-rejects-target' => [$targets, ['worker:start', '--target=worker'], $unknown];
        yield 'fixed-worker-rejects-app' => [$targets, ['worker:start', '--app=worker'], $unknown];
        yield 'inactive-fixed-worker' => [['web'], ['worker:start'], CliInputInvalidException::REASON_COMMAND_UNKNOWN];
    }

    public function testExplicitOwnersUseActualDestinationHostAndRecheckStaleMembership(): void
    {
        $root = self::temporaryRoot('dispatch-owners');
        try {
            self::project($root, ['api', 'web', 'worker']);
            $fixture = $this->fixture($root);
            $catalog = $fixture->catalog;
            self::assertSame(['api', 'web'], $catalog->require(RoutesValidateCommand::NAME)->effectiveTargets());
            self::assertSame(['worker'], $catalog->require(WorkerStartCommand::NAME)->effectiveTargets());
            self::assertNull($catalog->require(WorkerStartCommand::NAME)->scope()->selector());

            // Use real Routing commands and the normal, canonical destination
            // composition. A Phase A read and only the chosen target's Phase B
            // probe must occur for each invocation.
            foreach (['web', 'api'] as $target) {
                $before = self::reads($root);
                $result = $fixture->run(['routes:validate', '--app=' . $target]);
                self::assertSame(0, $result['exit'], $result['stderr']);
                $payload = self::jsonRecord($result['stdout'])['data']['records'][0]['payload'];
                self::assertSame($target, $payload['app']);
                self::assertTrue($payload['valid']);
                ++$before['phase-a'];
                ++$before[$target];
                self::assertSame($before, self::reads($root));
            }

            $before = self::reads($root);
            $result = $fixture->run(['config:validate', '--target=worker']);
            self::assertSame(0, $result['exit'], $result['stderr']);
            $payload = self::jsonRecord($result['stdout'])['data']['records'][0]['payload'];
            self::assertSame('worker', $payload['app_target']);
            self::assertTrue($payload['data']['valid']);
            ++$before['phase-a'];
            ++$before['worker'];
            self::assertSame($before, self::reads($root));

            // A fixed-target command does not require or infer a selector.
            // Only foreground execution is substituted; the target resolver,
            // startup config/spec and guard are the real Worker source host.
            $fixture->container->worker = function () use ($fixture): WorkerStartCommand {
                $resolver = $fixture->host->get(WorkerCommandTargetResolverInterface::class);
                self::assertInstanceOf(WorkerCommandTargetResolver::class, $resolver);
                self::assertSame(
                    $resolver,
                    new \ReflectionProperty(WorkerStartCommand::class, 'targetResolver')->getValue(
                        $fixture->host->get(WorkerStartCommand::class),
                    ),
                );
                $supervisor = $this->createMock(WorkerSupervisorInterface::class);
                $supervisor->expects(self::once())->method('run')->willReturnCallback(
                    static function (WorkerPoolSpec $spec, \Closure $onReady): int {
                        self::assertSame(7, $spec->workers());
                        self::assertSame('proc', $spec->driver());

                        return 0;
                    },
                );
                $foreground = $this->createMock(WorkerSupervisorResolverInterface::class);
                $foreground->expects(self::once())->method('resolve')->willReturn($supervisor);
                $observed = new class ($resolver, $foreground) implements WorkerCommandTargetResolverInterface {
                    public function __construct(
                        private readonly WorkerCommandTargetResolver $resolver,
                        private readonly WorkerSupervisorResolverInterface $foreground,
                    ) {
                    }

                    public function resolve(): ContainerInterface
                    {
                        $host = $this->resolver->resolve();
                        $plan = $host->get(ModulePlan::class);
                        $paths = $host->get(RuntimePathContext::class);
                        $config = $host->get(ConfigRepositoryInterface::class);
                        CommandTargetDispatchGuardTest::assertInstanceOf(ModulePlan::class, $plan);
                        CommandTargetDispatchGuardTest::assertInstanceOf(RuntimePathContext::class, $paths);
                        CommandTargetDispatchGuardTest::assertInstanceOf(ConfigRepositoryInterface::class, $config);
                        CommandTargetDispatchGuardTest::assertSame('worker', $plan->app());
                        CommandTargetDispatchGuardTest::assertTrue($plan->hasEnabledModule('platform.worker'));
                        CommandTargetDispatchGuardTest::assertSame(
                            $paths->applicationRoot() . '/var/cache/worker',
                            $paths->artifactRoot(),
                        );
                        CommandTargetDispatchGuardTest::assertSame(7, $config->get('worker.workers'));

                        return new class ($host, $this->foreground) implements ContainerInterface {
                            public function __construct(
                                private readonly ContainerInterface $host,
                                private readonly WorkerSupervisorResolverInterface $foreground,
                            ) {
                            }

                            public function get(string $id): mixed
                            {
                                return $id === WorkerSupervisorResolverInterface::class
                                    ? $this->foreground
                                    : $this->host->get($id);
                            }

                            public function has(string $id): bool
                            {
                                return $this->host->has($id);
                            }
                        };
                    }
                };

                return new WorkerStartCommand($observed);
            };
            $before = self::reads($root);
            self::assertSame(0, $fixture->run(['worker:start'])['exit']);
            ++$before['phase-a'];
            ++$before['worker'];
            self::assertSame($before, self::reads($root));
            self::assertSame([
                RoutesValidateCommand::class,
                RoutesValidateCommand::class,
                ConfigValidateCommand::class,
                WorkerStartCommand::class,
            ], $fixture->container->resolved);
            self::assertSame(4, $fixture->runtime->calls);

            // Retain the already-built Console catalog. Kernel must reject
            // stale membership from a fresh single snapshot, before Phase B,
            // provider execution or route artifact publication.
            self::project($root, ['api', 'worker']);
            $before = self::reads($root);
            $contextReads = $fixture->context->reads;
            self::assertSame(['api', 'web'], $catalog->require(RoutesCompileCommand::NAME)->effectiveTargets());
            self::assertError(
                $fixture->run(['routes:compile', '--app=web']),
                RoutesCommandTargetInvalidException::ERROR_CODE,
                RoutesCommandTargetInvalidException::REASON_TARGET_INVALID,
            );
            ++$before['phase-a'];
            self::assertSame($before, self::reads($root));
            self::assertSame($contextReads, $fixture->context->reads);
            self::assertSame(5, $fixture->runtime->calls);
            self::assertSame(RoutesCompileCommand::class, $fixture->container->resolved[4]);
            self::assertDirectoryDoesNotExist($root . '/var/cache');
        } finally {
            self::removeTree($root);
        }
    }

    public function testDestinationAdmissionDoesNotRebuildConsoleCommandApplicability(): void
    {
        $root = self::temporaryRoot('dispatch-local-admission');
        try {
            self::project($root, ['web']);
            $fixture = $this->fixture($root);
            self::assertSame(
                ['web'],
                $fixture->catalog->require(RoutesValidateCommand::NAME)->effectiveTargets(),
            );

            // Keep the existing catalog, but make a new Console ModulePlan
            // impossible while the Web destination and owner remain eligible.
            self::project($root, ['web'], ['console' => ['exclude' => ['platform.cli']]]);
            $diagnostic = $fixture->run(['debug:modules', '--target=console']);
            self::assertSame(1, $diagnostic['exit'], $diagnostic['stderr']);
            $payload = self::jsonRecord($diagnostic['stdout'])['data']['records'][0]['payload'];
            self::assertSame('console', $payload['app_target']);
            self::assertSame('handled_error', $payload['outcome']);
            self::assertSame(InvalidModuleSelectionException::REASON_REQUIRED_EXCLUDED, $payload['reason']);

            $fixture->clearExecutionEvidence();
            $before = self::reads($root);
            $result = $fixture->run(['routes:validate', '--app=web']);
            self::assertSame(0, $result['exit'], $result['stderr']);
            $payload = self::jsonRecord($result['stdout'])['data']['records'][0]['payload'];
            self::assertSame('web', $payload['app']);
            self::assertTrue($payload['valid']);
            ++$before['phase-a'];
            ++$before['web'];
            self::assertSame($before, self::reads($root));
            self::assertSame([], $fixture->context->reads);
            self::assertSame([RoutesValidateCommand::class], $fixture->container->resolved);
            self::assertSame(1, $fixture->runtime->calls);
            self::assertDirectoryDoesNotExist($root . '/var/cache');

            // An additional Console projection would violate the same-snapshot
            // target-local admission boundary even if its failure were ignored.
            $source = self::methodSource(KernelOpsHostBooter::class, 'bootSourceHost');
            foreach (
                [
                    '$bootstrapSourceResolver->resolve(',
                    '$moduleResolutionOrchestrator->resolveForContainerComposition(',
                    '$moduleResolutionOrchestrator->resolve(',
                ] as $call
            ) {
                self::assertSame(1, \substr_count($source, $call));
            }
        } finally {
            self::removeTree($root);
        }
    }

    public function testExecutionValidationIsSingularAndRejectedWorkflowHasOnlyCompositeObservability(): void
    {
        $root = self::temporaryRoot('dispatch-observability');
        try {
            self::project($root, ['web']);
            $list = ['command' => ListCommand::NAME, 'arguments' => [], 'options' => ['target' => 'web']];
            $fixture = $this->fixture($root, [
                'denied' => [
                    'summary' => 'A later target is unavailable.',
                    'steps' => [
                        $list,
                        ['command' => RoutesValidateCommand::NAME, 'arguments' => [], 'options' => ['app' => 'api']],
                    ],
                ],
                'missing' => [
                    'summary' => 'A later command is unavailable.',
                    'steps' => [
                        $list,
                        ['command' => WorkerStartCommand::NAME, 'arguments' => [], 'options' => []],
                    ],
                ],
                'verify' => ['summary' => 'Two normal steps.', 'steps' => [$list, $list]],
            ]);
            // The ListCommand target filter uses the actual validator's
            // availability-context call; it is observable without replacing
            // the final validator or touching production code.
            self::assertSame(['projection', 'projection', 'projection', 'projection'], $fixture->context->reads);
            self::assertSame(['verify'], \array_keys($fixture->workflows->definitions()));
            self::assertSame([], $fixture->container->resolved);
            self::assertSame([], $fixture->runtime->invocations);
            self::assertSame([], $fixture->spans);
            self::assertSame([], $fixture->metrics);
            self::assertSame([], $fixture->logs);
            $before = self::reads($root);

            $fixture->context->reads = [];
            self::assertSame(0, $fixture->run(['list', '--target=web'])['exit']);
            self::assertSame(['execution'], $fixture->context->reads);
            self::assertSame([ListCommand::class], $fixture->container->resolved);
            self::assertSame(1, $fixture->runtime->calls);
            $fixture->clearExecutionEvidence();
            self::assertError(
                $fixture->run(['list', '--target=api']),
                CliInputInvalidException::ERROR_CODE,
                CliInputInvalidException::REASON_TARGET_INVALID,
            );
            self::assertSame(['execution'], $fixture->context->reads);
            self::assertSame([], $fixture->container->resolved);
            self::assertSame([], $fixture->runtime->invocations);
            self::assertSame([], $fixture->spans);
            self::assertSame([], $fixture->metrics);
            self::assertSame([], $fixture->logs);

            foreach (
                [
                    'denied' => [CliInputInvalidException::ERROR_CODE, CliInputInvalidException::REASON_TARGET_INVALID],
                    'missing' => [
                        WorkflowDefinitionInvalidException::ERROR_CODE,
                        WorkflowDefinitionInvalidException::REASON_COMMAND_UNKNOWN,
                    ],
                ] as $name => [$code, $reason]
            ) {
                $fixture->clearExecutionEvidence();
                self::assertError($fixture->run(['workflow:run', $name]), $code, $reason);
                self::assertSame([], $fixture->context->reads);
                self::assertSame([WorkflowRunCommand::class], $fixture->container->resolved);
                self::assertSame([], $fixture->runtime->invocations);
                self::assertObservability($fixture, ['workflow:run'], 'failure');
            }

            $fixture->clearExecutionEvidence();
            self::assertSame(0, $fixture->run(['workflow:run', 'verify'])['exit']);
            self::assertSame(['execution', 'execution'], $fixture->context->reads);
            self::assertSame(
                [WorkflowRunCommand::class, ListCommand::class, ListCommand::class],
                $fixture->container->resolved
            );
            self::assertSame([
                ['type' => UnitOfWorkType::CLI, 'attributes' => ['operation' => 'list', 'output_format' => 'json']],
                ['type' => UnitOfWorkType::CLI, 'attributes' => ['operation' => 'list', 'output_format' => 'json']],
            ], $fixture->runtime->invocations);
            self::assertSame(['workflow:run', 'list', 'list'], $fixture->spans);
            self::assertSame(['list', 'list', 'workflow:run'], \array_column($fixture->logs, 'operation'));
            self::assertSame(['success', 'success', 'success'], \array_column($fixture->logs, 'outcome'));
            self::assertSame(
                ['list', 'list', 'workflow:run'],
                \array_column(
                    \array_values(
                        \array_filter(
                            $fixture->metrics,
                            static fn (array $metric): bool => $metric['name'] === 'cli.command_total',
                        ),
                    ),
                    'operation',
                )
            );
            self::assertCount(6, $fixture->metrics);
            self::assertSame($before, self::reads($root));
            self::assertDirectoryDoesNotExist($root . '/var/cache');
        } finally {
            self::removeTree($root);
        }
    }

    public function testExecutionValidationOwnsExactlyOnePassBeforeStopwatchAndObservation(): void
    {
        // Stopwatch is final and has no observation port. Follow the existing
        // source-order contract together with the runtime negative probes.
        $runner = self::methodSource(CommandRunner::class, 'run');
        $validate = '$this->validator->validate($descriptor, $input);';
        $start = '$this->stopwatch->start()';
        self::assertSame(1, \substr_count($runner, $validate));
        self::assertSame(1, \substr_count($runner, $start));
        $validation = \strpos($runner, $validate);
        self::assertIsInt($validation);
        foreach (
            [
                $start,
                '$this->tracer->startSpan(',
                '$this->runtime->runUnitOfWork(',
                '$this->container->get(',
            ] as $operation
        ) {
            $offset = \strpos($runner, $operation);
            self::assertIsInt($offset);
            self::assertGreaterThan($validation, $offset);
        }

        foreach ([CliApplication::class, WorkflowRunner::class] as $class) {
            $source = self::methodSource($class, 'run');
            self::assertSame(1, \substr_count($source, '$this->runner->run('));
            self::assertStringNotContainsString('->validate(', $source);
            self::assertStringNotContainsString('->normalizeForWorkflow(', $source);
        }
    }

    private static function methodSource(string $class, string $method): string
    {
        $reflection = new \ReflectionMethod($class, $method);
        $path = $reflection->getFileName();
        self::assertIsString($path);
        $lines = \file($path);
        self::assertIsArray($lines);

        return \implode(
            '',
            \array_slice(
                $lines,
                $reflection->getStartLine() - 1,
                $reflection->getEndLine() - $reflection->getStartLine() + 1,
            ),
        );
    }

    private function fixture(string $root, array $definitions = []): CommandTargetDispatchFixture
    {
        $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
        self::assertInstanceOf(Container::class, $host);
        $catalog = $host->get(CommandCatalog::class);
        $context = $host->get(CommandAvailabilityContextInterface::class);
        self::assertInstanceOf(CommandCatalog::class, $catalog);
        self::assertInstanceOf(CommandAvailabilityContextInterface::class, $context);
        $fixture = new CommandTargetDispatchFixture($host, $catalog, new CommandTargetDispatchContext($context));

        $tracer = $this->createStub(TracerPortInterface::class);
        $tracer->method('startSpan')->willReturnCallback(
            static function (string $name, array $attributes) use ($fixture): NoopSpan {
                $fixture->spans[] = $attributes['operation'];

                return new NoopSpan($name);
            },
        );
        $meter = $this->createStub(MeterPortInterface::class);
        $recordMetric = static function (string $name, int $value, array $labels) use ($fixture): void {
            $fixture->metrics[] = ['name' => $name, ...$labels];
        };
        $meter->method('increment')->willReturnCallback($recordMetric);
        $meter->method('observe')->willReturnCallback($recordMetric);
        $logger = $this->createStub(LoggerInterface::class);
        $recordLog = static function (string|\Stringable $message, array $context) use ($fixture): void {
            $fixture->logs[] = ['message' => (string) $message, ...$context];
        };
        $logger->method('info')->willReturnCallback($recordLog);
        $logger->method('error')->willReturnCallback($recordLog);

        $validator = new CommandInputValidator($fixture->context);
        $runner = new CommandRunner(
            $fixture->runtime,
            $host->get(ContextAccessorInterface::class),
            $tracer,
            $meter,
            $logger,
            $fixture->container,
            new Stopwatch(),
            $validator,
        );
        $inputs = new WorkflowStepInputFactory();
        $fixture->workflows = new WorkflowCatalog(
            new WorkflowSchema()->normalize($definitions),
            $catalog,
            $validator,
            $inputs,
        );
        $resolved = new \ReflectionProperty(Container::class, 'resolved')->getValue($host);
        self::assertSame(
            [],
            \array_values(
                \array_intersect(
                    \array_map(static fn ($descriptor): string => $descriptor->serviceId(), $catalog->descriptors()),
                    \array_keys($resolved),
                ),
            )
        );
        $fixture->container->workflowList = new WorkflowListCommand($fixture->workflows);
        $fixture->container->workflowRun = new WorkflowRunCommand(
            $fixture->workflows,
            new WorkflowRunner($catalog, $validator, $runner, $inputs),
        );
        $fixture->application = new CliApplication(
            $host->get(ArgvInputParser::class),
            $catalog,
            $validator,
            $host->get(FormatResolver::class),
            $host->get(ColorResolver::class),
            $runner,
            $host->get(ErrorHandlerInterface::class),
            $host->get(ExceptionRenderer::class),
            $host->get(OutputFormatter::class),
            $host->get(SmartSuggestor::class),
        );

        return $fixture;
    }

    /**
     * @param list<string> $targets
     * @param array<string, array<string, list<string>>> $overrides
     */
    private static function project(string $root, array $targets, array $overrides = []): void
    {
        self::probedConfig($root, '/config/app.php', 'phase-a', [
            'appEnv' => 'test',
            'preset' => 'hybrid',
            'activeTargets' => $targets,
            'moduleOverrides' => $overrides,
        ]);
        self::probedConfig($root, '/apps/console/config/logging.php', 'console', ['driver' => 'null']);
        foreach (['api', 'web'] as $target) {
            self::probedConfig($root, '/apps/' . $target . '/config/http.php', $target, ['factory' => 'nyholm']);
        }
        self::probedConfig($root, '/apps/worker/config/worker.php', 'worker', [
            'workers' => 7,
            'driver' => 'proc',
            'control' => ['transport' => 'tcp'],
        ]);
        self::write($root . '/config/logging.php', "<?php return ['driver' => 'null'];");
    }

    private static function probedConfig(string $root, string $path, string $probe, array $config): void
    {
        self::write(
            $root . $path,
            '<?php file_put_contents(' . \var_export($root . '/reads-' . $probe, true)
            . ', "1", FILE_APPEND); return ' . \var_export($config, true) . ';',
        );
    }

    private static function reads(string $root): array
    {
        $result = [];
        foreach (['phase-a', 'console', 'api', 'web', 'worker'] as $probe) {
            $path = $root . '/reads-' . $probe;
            $result[$probe] = \is_file($path) ? \strlen((string) \file_get_contents($path)) : 0;
        }

        return $result;
    }

    private static function assertError(array $result, string $code, string $reason): void
    {
        self::assertSame(1, $result['exit'], $result['stderr']);
        self::assertSame('', $result['stderr']);
        $records = self::jsonRecord($result['stdout'])['data']['records'];
        self::assertSame(['code' => $code, 'message' => $reason, 'type' => 'error'], $records[0]);
    }

    /** @param list<string> $operations */
    private static function assertObservability(
        CommandTargetDispatchFixture $fixture,
        array $operations,
        string $outcome,
    ): void {
        self::assertSame($operations, $fixture->spans);
        self::assertSame($operations, \array_column($fixture->logs, 'operation'));
        self::assertSame(\array_fill(0, \count($operations), $outcome), \array_column($fixture->logs, 'outcome'));
        $expected = [];
        foreach ($operations as $operation) {
            foreach (['cli.command_total', 'cli.command_duration_ms'] as $name) {
                $expected[] = ['name' => $name, 'operation' => $operation, 'outcome' => $outcome];
            }
        }
        self::assertSame($expected, $fixture->metrics);
    }
}

/** Read-only observation of the actual input-validation collaborator. */
final class CommandTargetDispatchContext implements CommandAvailabilityContextInterface
{
    /** @var list<string> */
    public array $reads = [];

    public function __construct(private readonly CommandAvailabilityContextInterface $context)
    {
    }

    public function projectTargets(): array
    {
        $operation = 'project';
        foreach (\debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            if (($frame['class'] ?? null) !== CommandInputValidator::class) {
                continue;
            }
            if ($frame['function'] === 'normalizeForWorkflow') {
                $operation = 'projection';
                break;
            }
            if ($frame['function'] === 'validate') {
                $operation = 'execution';
                break;
            }
        }
        $this->reads[] = $operation;

        return $this->context->projectTargets();
    }

    public function originForService(string $serviceId): ?array
    {
        $this->reads[] = 'origin';

        return $this->context->originForService($serviceId);
    }
}

/** Observes selected command resolution while delegating to the actual host. */
final class CommandTargetDispatchContainer implements ContainerInterface
{
    /** @var list<string> */
    public array $resolved = [];
    public ?WorkflowListCommand $workflowList = null;
    public ?WorkflowRunCommand $workflowRun = null;
    /** @var (\Closure(): WorkerStartCommand)|null */
    public ?\Closure $worker = null;

    public function __construct(private readonly ContainerInterface $host)
    {
    }

    public function get(string $id): mixed
    {
        $this->resolved[] = $id;

        return match ($id) {
            WorkflowListCommand::class => $this->workflowList,
            WorkflowRunCommand::class => $this->workflowRun,
            WorkerStartCommand::class => $this->worker !== null
                ? ($this->worker)()
                : throw new \LogicException('unexpected-worker-start'),
            default => $this->host->get($id),
        };
    }

    public function has(string $id): bool
    {
        return $this->host->has($id);
    }
}

final class CommandTargetDispatchFixture
{
    public readonly BoundaryScenarioRuntime $runtime;
    public readonly CommandTargetDispatchContainer $container;
    public CliApplication $application;
    public WorkflowCatalog $workflows;

    /** @var list<string> */
    public array $spans = [];
    /** @var list<array<string, mixed>> */
    public array $metrics = [];
    /** @var list<array<string, mixed>> */
    public array $logs = [];

    public function __construct(
        public readonly Container $host,
        public readonly CommandCatalog $catalog,
        public readonly CommandTargetDispatchContext $context,
    ) {
        $this->runtime = new BoundaryScenarioRuntime();
        $this->container = new CommandTargetDispatchContainer($host);
    }

    public function clearExecutionEvidence(): void
    {
        $this->context->reads = [];
        $this->container->resolved = [];
        $this->runtime->invocations = [];
        $this->runtime->calls = 0;
        $this->runtime->events = [];
        $this->spans = [];
        $this->metrics = [];
        $this->logs = [];
    }

    /**
     * @param list<string> $tokens
     * @return array{exit:int,stdout:string,stderr:string}
     */
    public function run(array $tokens): array
    {
        $stdout = \fopen('php://temp', 'w+');
        $stderr = \fopen('php://temp', 'w+');
        if (!\is_resource($stdout) || !\is_resource($stderr)) {
            throw new \RuntimeException('dispatch-guard-stream-unavailable');
        }

        try {
            $exit = $this->application->run(
                ['coretsia', ...$tokens, '--format=json'],
                new TerminalCapabilities(false, false),
                new ConsoleOutputWriter($stdout, $stderr),
            );
            \rewind($stdout);
            \rewind($stderr);

            return [
                'exit' => $exit,
                'stdout' => (string) \stream_get_contents($stdout),
                'stderr' => (string) \stream_get_contents($stderr),
            ];
        } finally {
            \fclose($stdout);
            \fclose($stderr);
        }
    }
}
