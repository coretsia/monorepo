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

use Coretsia\Foundation\Container\Container;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Cli\Application\CliApplication;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Command\CacheVerifyCommand;
use Coretsia\Platform\Cli\Command\ConfigCompileCommand;
use Coretsia\Platform\Cli\Command\ConfigValidateCommand;
use Coretsia\Platform\Cli\Command\WorkflowListCommand;
use Coretsia\Platform\Cli\Command\WorkflowRunCommand;
use Coretsia\Platform\Cli\Exception\CliInputInvalidException;
use Coretsia\Platform\Cli\Exception\WorkflowDefinitionInvalidException;
use Coretsia\Platform\Cli\Output\ConsoleOutputWriter;
use Coretsia\Platform\Cli\Output\TerminalCapabilities;
use Coretsia\Platform\Cli\Tests\Integration\Support\CliIntegrationTestCase;
use Coretsia\Platform\Cli\Tests\Integration\Support\RecordingKernelOpsPort;
use Coretsia\Platform\Cli\Tests\Integration\Support\WorkflowExecutionProbeCommand;
use Coretsia\Platform\Cli\Tests\Integration\Support\WorkflowIntegrationFixture;
use Coretsia\Platform\Cli\Workflow\WorkflowCatalog;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Coretsia\Platform\Routing\Console\RoutesValidateCommand;
use PHPUnit\Framework\Attributes\DataProvider;

final class WorkflowTargetAvailabilityGuardTest extends CliIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        WorkflowExecutionProbeCommand::reset();
    }

    protected function tearDown(): void
    {
        WorkflowExecutionProbeCommand::reset();
        parent::tearDown();
    }

    /**
     * @param list<string>|null $membership
     * @param list<string> $available
     */
    #[DataProvider('skeletonCompositions')]
    public function testShippedPreparationWorkflowsFollowActualCatalogAvailability(
        ?array $membership,
        bool $excludeRouting,
        array $available,
    ): void {
        $root = self::temporaryRoot('workflow-targets');
        try {
            $skeleton = self::repositoryRoot() . '/packages/applications/skeleton';
            $config = require $skeleton . '/config/app.php';
            if ($membership !== null) {
                $config['activeTargets'] = $membership;
            }
            if ($excludeRouting) {
                $config['moduleOverrides'] = ['console' => ['exclude' => ['platform.routing']]];
            }
            self::write($root . '/config/app.php', '<?php return ' . \var_export($config, true) . ';');
            self::write($root . '/apps/console/config/logging.php', "<?php return ['driver' => 'null'];");
            $workflowConfig = \file_get_contents($skeleton . '/apps/console/config/cli.php');
            self::assertIsString($workflowConfig);
            self::write($root . '/apps/console/config/cli.php', $workflowConfig);

            $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
            self::assertInstanceOf(Container::class, $host);
            $catalog = $host->get(CommandCatalog::class);
            $workflows = $host->get(WorkflowCatalog::class);
            $application = $host->get(CliApplication::class);
            self::assertInstanceOf(CommandCatalog::class, $catalog);
            self::assertInstanceOf(WorkflowCatalog::class, $workflows);
            self::assertInstanceOf(CliApplication::class, $application);
            self::assertSame($available, \array_keys($workflows->definitions()));
            $childClasses = [
                ConfigCompileCommand::class,
                RoutesValidateCommand::class,
                RoutesCompileCommand::class,
                CacheVerifyCommand::class,
            ];
            self::assertChildrenUnresolved($host, $childClasses);

            $list = self::runApplication($application, ['workflow:list']);
            self::assertSame(0, $list['exit'], $list['stderr']);
            $payload = self::jsonRecord($list['stdout'])['data']['records'][0]['payload'];
            self::assertSame($available, \array_column($payload['workflows'], 'name'));
            self::assertChildrenUnresolved($host, $childClasses);

            foreach (['prepare-api' => 'api', 'prepare-web' => 'web'] as $workflow => $target) {
                if (\in_array($workflow, $available, true)) {
                    $definition = $workflows->require($workflow);
                    self::assertSame(
                        ['config:compile', 'routes:validate', 'routes:compile', 'cache:verify'],
                        \array_map(static fn ($step): string => $step->command(), $definition->steps()),
                    );
                    self::assertSame(
                        [['target' => $target], ['app' => $target], ['app' => $target], ['target' => $target]],
                        \array_map(static fn ($step): array => $step->options(), $definition->steps()),
                    );
                    continue;
                }

                $member = \in_array($target, $membership ?? $config['activeTargets'], true);
                [$code, $reason] = $member
                    ? [
                        WorkflowDefinitionInvalidException::ERROR_CODE,
                        WorkflowDefinitionInvalidException::REASON_COMMAND_UNKNOWN,
                    ]
                    : [CliInputInvalidException::ERROR_CODE, CliInputInvalidException::REASON_TARGET_INVALID];
                self::assertError(self::runApplication($application, ['workflow:run', $workflow]), $code, $reason);
                self::assertChildrenUnresolved($host, $childClasses);
                self::assertDirectoryDoesNotExist($root . '/var/cache');
            }
        } finally {
            self::removeTree($root);
        }
    }

    public static function skeletonCompositions(): iterable
    {
        yield 'console-only' => [['console'], false, []];
        yield 'console-web' => [['console', 'web'], false, ['prepare-web']];
        yield 'console-api' => [['console', 'api'], false, ['prepare-api']];
        yield 'default-skeleton' => [null, false, ['prepare-api', 'prepare-web']];
        yield 'routing-excluded' => [null, true, []];
    }

    /**
     * Every rejected workflow starts with an otherwise runnable owner step.
     * Later structural and availability failures are evaluated independently.
     *
     * @param list<array<string, mixed>> $steps
     */
    #[DataProvider('admissionFailures')]
    public function testWorkflowLocalFailurePrecedenceAndNoPartialExecution(
        array $steps,
        string $code,
        string $reason,
    ): void {
        $fixture = self::fixture([
            'denied' => self::definition([self::probe('must-not-run'), ...$steps]),
            'verify' => self::definition([self::probe('accepted'), self::target('web')]),
        ]);
        self::assertSame(['verify'], \array_keys($fixture->workflows->definitions()));
        self::assertSame([], $fixture->container->resolved);
        self::assertSame(0, $fixture->runtime->calls);
        self::assertSame(0, WorkflowExecutionProbeCommand::$constructed);

        $list = $fixture->run(['workflow:list', '--format=json']);
        self::assertSame(0, $list['exit'], $list['stderr']);
        $payload = WorkflowIntegrationFixture::document($list)['data']['records'][0]['payload'];
        self::assertSame(['verify'], \array_column($payload['workflows'], 'name'));
        self::assertSame([WorkflowListCommand::class], $fixture->container->resolved);
        self::assertSame(1, $fixture->runtime->calls);
        $before = $fixture->runtime->invocations;

        self::assertError($fixture->run(['workflow:run', 'denied', '--format=json']), $code, $reason);
        self::assertSame([WorkflowListCommand::class, WorkflowRunCommand::class], $fixture->container->resolved);
        self::assertSame($before, $fixture->runtime->invocations);
        self::assertSame([], $fixture->ops->calls);
        self::assertSame(0, WorkflowExecutionProbeCommand::$constructed);
        self::assertSame([], WorkflowExecutionProbeCommand::$calls);

        $accepted = $fixture->run(['workflow:run', 'verify', '--format=json']);
        self::assertSame(0, $accepted['exit'], $accepted['stderr']);
        self::assertSame([
            WorkflowListCommand::class,
            WorkflowRunCommand::class,
            WorkflowRunCommand::class,
            WorkflowExecutionProbeCommand::class,
            ConfigValidateCommand::class,
        ], $fixture->container->resolved);
        self::assertSame(3, $fixture->runtime->calls);
        self::assertSame(
            ['workflow:list', WorkflowExecutionProbeCommand::NAME, ConfigValidateCommand::NAME],
            \array_map(
                static fn (array $call): string => $call['attributes']['operation'],
                $fixture->runtime->invocations
            ),
        );
        self::assertSame(['accepted'], \array_column(WorkflowExecutionProbeCommand::$calls, 'subject'));
        self::assertSame([['method' => 'validateConfig', 'appTarget' => 'web']], $fixture->ops->calls);
    }

    public static function admissionFailures(): iterable
    {
        $unknown = ['command' => 'routes:compile', 'arguments' => [], 'options' => ['app' => 'web']];
        $unavailable = self::target('api');
        $invalid = [
            'command' => ConfigValidateCommand::NAME,
            'arguments' => [],
            'options' => ['target' => 'web', 'bad' => 'value'],
        ];
        $composite = ['command' => WorkflowRunCommand::NAME, 'arguments' => ['verify'], 'options' => []];
        $missingSelector = ['command' => ConfigValidateCommand::NAME, 'arguments' => [], 'options' => []];

        yield 'unavailable-descriptor' => [
            [$unknown],
            WorkflowDefinitionInvalidException::ERROR_CODE,
            WorkflowDefinitionInvalidException::REASON_COMMAND_UNKNOWN,
        ];
        yield 'unavailable-selector' => [
            [$unavailable],
            CliInputInvalidException::ERROR_CODE,
            CliInputInvalidException::REASON_TARGET_INVALID,
        ];
        yield 'unknown-before-target' => [
            [$unknown, $unavailable],
            WorkflowDefinitionInvalidException::ERROR_CODE,
            WorkflowDefinitionInvalidException::REASON_COMMAND_UNKNOWN,
        ];
        yield 'target-before-unknown' => [
            [$unavailable, $unknown],
            CliInputInvalidException::ERROR_CODE,
            CliInputInvalidException::REASON_TARGET_INVALID,
        ];
        yield 'later-structural-beats-missing' => [
            [$unknown, $invalid],
            CliInputInvalidException::ERROR_CODE,
            CliInputInvalidException::REASON_OPTION_UNKNOWN,
        ];
        yield 'later-structural-beats-target' => [
            [$unavailable, $invalid],
            CliInputInvalidException::ERROR_CODE,
            CliInputInvalidException::REASON_OPTION_UNKNOWN,
        ];
        yield 'later-composite-beats-missing' => [
            [$unknown, $composite],
            WorkflowDefinitionInvalidException::ERROR_CODE,
            WorkflowDefinitionInvalidException::REASON_COMMAND_COMPOSITE,
        ];
        yield 'later-composite-beats-target' => [
            [$unavailable, $composite],
            WorkflowDefinitionInvalidException::ERROR_CODE,
            WorkflowDefinitionInvalidException::REASON_COMMAND_COMPOSITE,
        ];
        yield 'first-structural-option' => [
            [$unavailable, $invalid, $composite, $missingSelector],
            CliInputInvalidException::ERROR_CODE,
            CliInputInvalidException::REASON_OPTION_UNKNOWN,
        ];
        yield 'first-structural-composite' => [
            [$unknown, $composite, $invalid],
            WorkflowDefinitionInvalidException::ERROR_CODE,
            WorkflowDefinitionInvalidException::REASON_COMMAND_COMPOSITE,
        ];
        yield 'first-structural-selector' => [
            [$unknown, $missingSelector, $invalid],
            CliInputInvalidException::ERROR_CODE,
            CliInputInvalidException::REASON_TARGET_INVALID,
        ];
    }

    public function testDirectAndWorkflowInputShareAvailabilityAndFailFastBoundary(): void
    {
        $fixture = self::fixture([
            'denied' => self::definition([self::probe('never'), self::target('api')]),
            'invalid' => self::definition([
                self::probe('never'),
                ['command' => ConfigValidateCommand::NAME, 'arguments' => [], 'options' => ['target' => 'unknown']],
            ]),
            'stop' => self::definition([self::probe('failure', 'fail'), self::target('web')]),
            'verify' => self::definition([self::target('web'), self::probe('recovered')]),
        ]);

        foreach (
            [
                ['config:validate', '--target=api'],
                ['config:validate', '--target=unknown'],
                ['config:validate'],
            ] as $tokens
        ) {
            self::assertError(
                $fixture->run([...$tokens, '--format=json']),
                CliInputInvalidException::ERROR_CODE,
                CliInputInvalidException::REASON_TARGET_INVALID,
            );
        }
        self::assertSame([], $fixture->container->resolved);
        self::assertSame(0, $fixture->runtime->calls);

        foreach (['denied', 'invalid'] as $name) {
            self::assertError(
                $fixture->run(['workflow:run', $name, '--format=json']),
                CliInputInvalidException::ERROR_CODE,
                CliInputInvalidException::REASON_TARGET_INVALID,
            );
        }
        self::assertSame([WorkflowRunCommand::class, WorkflowRunCommand::class], $fixture->container->resolved);
        self::assertSame(0, $fixture->runtime->calls);
        self::assertSame([], $fixture->ops->calls);
        self::assertSame([], WorkflowExecutionProbeCommand::$calls);

        $direct = $fixture->run(['config:validate', '--target=web', '--format=json']);
        self::assertSame(0, $direct['exit'], $direct['stderr']);
        $stop = $fixture->run(['workflow:run', 'stop', '--format=json']);
        self::assertSame(17, $stop['exit'], $stop['stderr']);
        $steps = WorkflowIntegrationFixture::document($stop)['data']['records'][0]['payload']['steps'];
        self::assertSame([WorkflowExecutionProbeCommand::NAME], \array_column($steps, 'command'));
        self::assertSame([17], \array_column($steps, 'exit_code'));
        self::assertSame(2, $fixture->runtime->calls);
        self::assertSame([['method' => 'validateConfig', 'appTarget' => 'web']], $fixture->ops->calls);

        $verify = $fixture->run(['workflow:run', 'verify', '--format=json']);
        self::assertSame(0, $verify['exit'], $verify['stderr']);
        self::assertSame(['failure', 'recovered'], \array_column(WorkflowExecutionProbeCommand::$calls, 'subject'));
        self::assertSame(4, $fixture->runtime->calls);
        self::assertSame([
            ['method' => 'validateConfig', 'appTarget' => 'web'],
            ['method' => 'validateConfig', 'appTarget' => 'web'],
        ], $fixture->ops->calls);
        self::assertSame(
            ['enter', 'leave', 'enter', 'leave', 'enter', 'leave', 'enter', 'leave'],
            $fixture->runtime->events
        );
    }

    private static function fixture(array $definitions): WorkflowIntegrationFixture
    {
        $fixture = new WorkflowIntegrationFixture($definitions, withProbe: true, projectTargets: ['console', 'web']);
        $fixture->ops->respondTo(
            'validateConfig',
            RecordingKernelOpsPort::success('config.validate', 'web', 'micro', ['valid' => true]),
        );

        return $fixture;
    }

    private static function definition(array $steps): array
    {
        return ['summary' => 'Exercise target admission.', 'steps' => $steps];
    }

    private static function target(string $target): array
    {
        return ['command' => ConfigValidateCommand::NAME, 'arguments' => [], 'options' => ['target' => $target]];
    }

    private static function probe(string $subject, string $mode = 'mixed'): array
    {
        return [
            'command' => WorkflowExecutionProbeCommand::NAME,
            'arguments' => [$subject],
            'options' => ['mode' => $mode],
        ];
    }

    private static function assertError(array $result, string $code, string $reason): void
    {
        self::assertSame(1, $result['exit'], $result['stderr']);
        self::assertSame('', $result['stderr']);
        self::assertSame([
            ['code' => $code, 'message' => $reason, 'type' => 'error'],
        ], self::jsonRecord($result['stdout'])['data']['records']);
    }

    private static function assertChildrenUnresolved(Container $host, array $classes): void
    {
        $resolved = new \ReflectionProperty(Container::class, 'resolved')->getValue($host);
        self::assertSame([], \array_values(\array_intersect($classes, \array_keys($resolved))));
    }

    /**
     * @param list<string> $tokens
     * @return array{exit:int,stdout:string,stderr:string}
     */
    private static function runApplication(CliApplication $application, array $tokens): array
    {
        $stdout = \fopen('php://temp', 'w+');
        $stderr = \fopen('php://temp', 'w+');
        self::assertIsResource($stdout);
        self::assertIsResource($stderr);
        try {
            $exit = $application->run(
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
