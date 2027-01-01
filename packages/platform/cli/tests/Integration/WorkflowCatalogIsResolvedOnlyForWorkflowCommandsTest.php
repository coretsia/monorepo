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
use Coretsia\Contracts\Security\SensitiveDataRedactorInterface;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Exception\ContainerException;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Cli\Application\CliApplication;
use Coretsia\Platform\Cli\Catalog\CommandAvailabilityResolver;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Catalog\CommandOverrides;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Command\ListCommand;
use Coretsia\Platform\Cli\Command\WorkflowListCommand;
use Coretsia\Platform\Cli\Command\WorkflowRunCommand;
use Coretsia\Platform\Cli\Exception\CliInputInvalidException;
use Coretsia\Platform\Cli\Exception\WorkflowDefinitionInvalidException;
use Coretsia\Platform\Cli\Provider\CliServiceProvider;
use Coretsia\Platform\Cli\Tests\Integration\Support\BoundaryScenarioRuntime;
use Coretsia\Platform\Cli\Tests\Integration\Support\CliApplicationFixtureHarness;
use Coretsia\Platform\Cli\Tests\Integration\Support\CliIntegrationTestCase;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalOwnerCommand;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalOwnerServiceProvider;
use Coretsia\Platform\Cli\Tests\Integration\Support\RecordingKernelOpsPort;
use Coretsia\Platform\Cli\Tests\Integration\Support\RecordingOwnerCommand;
use Coretsia\Platform\Cli\Tests\Integration\Support\WorkflowIntegrationFixture;
use Coretsia\Platform\Cli\Workflow\WorkflowCatalog;

final class WorkflowCatalogIsResolvedOnlyForWorkflowCommandsTest extends CliIntegrationTestCase
{
    public function testUnnormalizableDefinitionsDoNotBlockNormalCommandDispatch(): void
    {
        $root = self::consumer();

        try {
            self::setWorkflows($root, [
                'verify' => [
                    'summary' => 'Invalid deep workflow definition.',
                    'steps' => [],
                ],
            ]);
            foreach (
                [
                    ['list', '--format=json'],
                    ['help', 'list', '--format=json'],
                    ['config:validate', '--target=web', '--format=json'],
                ] as $tokens
            ) {
                $result = self::execute($root . '/vendor/bin/coretsia', $tokens);
                self::assertSame(0, $result['exit'], $result['stderr']);
                self::jsonlDiagnostics($result['stderr']);
                self::assertStringNotContainsString('PRIVATE_', $result['stderr']);
                self::assertSame('coretsia.cli-output@1', self::jsonRecord($result['stdout'])['schema']);
                self::assertStringNotContainsString(WorkflowDefinitionInvalidException::ERROR_CODE, $result['stdout']);
            }
            $result = self::execute(
                $root . '/vendor/bin/coretsia',
                ['workflow:list', '--format=json'],
            );
            self::assertSame(1, $result['exit']);
            self::jsonlDiagnostics($result['stderr']);
            self::assertSame([
                [
                    'code' => 'CORETSIA_CLI_INTERNAL_ERROR',
                    'message' => 'Internal CLI error.',
                    'type' => 'error',
                ],
            ], self::jsonRecord($result['stdout'])['data']['records']);
            self::assertNoArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    public function testWorkflowCommandsResolveCatalogLazilyAndRejectUnavailableDefinitionsBeforeStepDispatch(): void
    {
        $root = self::consumer();

        try {
            self::setWorkflows($root, self::deepInvalidDefinitions());
            $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
            $config = $host->get(ConfigRepositoryInterface::class);
            self::assertInstanceOf(ConfigRepositoryInterface::class, $config);
            $cli = $config->get('cli');
            self::assertIsArray($cli);

            foreach (\array_keys(self::deepInvalidDefinitions()) as $name) {
                self::assertArrayHasKey($name, $cli['workflows']['definitions']);
            }

            $commands = $host->get(CommandCatalog::class);
            self::assertInstanceOf(CommandCatalog::class, $commands);
            self::assertNull($commands->find('worker:start'));
            self::assertInstanceOf(CliApplication::class, $host->get(CliApplication::class));

            $catalog = $host->get(WorkflowCatalog::class);
            self::assertInstanceOf(WorkflowCatalog::class, $catalog);
            self::assertSame(['available'], \array_keys($catalog->definitions()));
            self::assertSame($catalog->definitions()['available'], $catalog->require('available'));

            $result = self::execute(
                $root . '/vendor/bin/coretsia',
                ['workflow:list', '--format=json'],
            );
            self::assertSame(0, $result['exit'], $result['stderr']);
            self::jsonlDiagnostics($result['stderr']);
            self::assertSame([
                [
                    'payload' => [
                        'workflows' => [
                            [
                                'name' => 'available',
                                'summary' => 'Available workflow.',
                            ],
                        ],
                    ],
                    'type' => 'json',
                ],
            ], self::jsonRecord($result['stdout'])['data']['records']);

            foreach (self::rejectedWorkflowErrors() as $name => [$code, $reason]) {
                $result = self::execute(
                    $root . '/vendor/bin/coretsia',
                    ['workflow:run', $name, '--format=json'],
                );
                self::assertSame(1, $result['exit'], $name);
                self::jsonlDiagnostics($result['stderr']);
                self::assertSame([
                    [
                        'code' => $code,
                        'message' => $reason,
                        'type' => 'error',
                    ],
                ], self::jsonRecord($result['stdout'])['data']['records']);

                foreach (['PRIVATE_', 'missing:private', 'CORETSIA_CLI_INTERNAL_ERROR'] as $private) {
                    self::assertStringNotContainsString($private, $result['stdout']);
                    self::assertStringNotContainsString($private, $result['stderr']);
                }
            }

            $result = self::execute(
                $root . '/vendor/bin/coretsia',
                ['workflow:run', 'available', '--format=json'],
            );
            self::assertSame(0, $result['exit'], $result['stderr']);
            self::jsonlDiagnostics($result['stderr']);
            $records = self::jsonRecord($result['stdout'])['data']['records'];
            self::assertCount(1, $records);
            self::assertSame('available', $records[0]['payload']['workflow']);
            self::assertSame('success', $records[0]['payload']['outcome']);

            self::assertNoArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    public function testRejectedWorkflowsNeverResolveOrExecuteAnyStepAndNeverStartStepUow(): void
    {
        RecordingOwnerCommand::reset();
        $definitions = self::deepInvalidDefinitions();

        foreach (\array_keys(self::rejectedWorkflowErrors()) as $name) {
            \array_unshift($definitions[$name]['steps'], [
                'command' => RecordingOwnerCommand::NAME,
                'arguments' => [],
                'options' => [],
            ]);
        }

        $fixture = new WorkflowIntegrationFixture($definitions);

        self::assertSame(['available'], \array_keys($fixture->workflows->definitions()));
        self::assertSame([], $fixture->container->resolved);
        self::assertSame([], $fixture->ops->calls);
        self::assertSame(0, $fixture->runtime->calls);
        self::assertSame(0, RecordingOwnerCommand::$constructed);
        self::assertSame(0, RecordingOwnerCommand::$executed);

        $result = $fixture->run(['workflow:list', '--format=json']);
        self::assertSame(0, $result['exit']);
        self::assertSame('', $result['stderr']);
        self::assertSame([
            [
                'name' => 'available',
                'summary' => 'Available workflow.',
            ],
        ], WorkflowIntegrationFixture::document($result)['data']['records'][0]['payload']['workflows']);

        $resolved = [WorkflowListCommand::class];
        self::assertSame($resolved, $fixture->container->resolved);
        self::assertSame(1, $fixture->runtime->calls);

        foreach (self::rejectedWorkflowErrors() as $name => [$code, $reason]) {
            $result = $fixture->run(['workflow:run', $name, '--format=json']);
            self::assertSame(1, $result['exit'], $name);
            self::assertSame('', $result['stderr']);
            self::assertSame([
                [
                    'code' => $code,
                    'message' => $reason,
                    'type' => 'error',
                ],
            ], WorkflowIntegrationFixture::document($result)['data']['records']);

            $resolved[] = WorkflowRunCommand::class;

            self::assertSame($resolved, $fixture->container->resolved);
            self::assertSame([], $fixture->ops->calls);
            self::assertSame(1, $fixture->runtime->calls);
            self::assertSame(0, RecordingOwnerCommand::$constructed);
            self::assertSame(0, RecordingOwnerCommand::$executed);
            self::assertNull(RecordingOwnerCommand::$received);
            self::assertStringNotContainsString('PRIVATE_', $result['stdout']);
            self::assertStringNotContainsString('missing:private', $result['stdout']);
        }

        self::assertSame([
            [
                'type' => 'cli',
                'attributes' => [
                    'operation' => WorkflowListCommand::NAME,
                    'output_format' => 'json',
                ],
            ],
        ], $fixture->runtime->invocations);

        $fixture->ops->respondTo(
            'validateConfig',
            RecordingKernelOpsPort::success('config.validate', 'web', 'micro', ['valid' => true]),
        );

        $result = $fixture->run(['workflow:run', 'available', '--format=json']);
        self::assertSame(0, $result['exit']);
        self::assertSame([
            ['method' => 'validateConfig', 'appTarget' => 'web'],
        ], $fixture->ops->calls);
        self::assertSame(2, $fixture->runtime->calls);
    }

    public function testUnexpectedWorkflowInfrastructureFailureRetainsContainerFailureBoundary(): void
    {
        $root = self::consumer();

        try {
            self::setWorkflows($root, [
                'verify' => [
                    'summary' => 'Workflow requiring availability context.',
                    'steps' => [
                        ['command' => 'list', 'arguments' => [], 'options' => ['target' => 'web']],
                    ],
                ],
            ]);

            $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
            $commands = $host->get(CommandCatalog::class);
            self::assertInstanceOf(CommandCatalog::class, $commands);

            $failure = new \LogicException('PRIVATE_WORKFLOW_INFRASTRUCTURE_FAILURE');
            $availability = $this->createMock(CommandAvailabilityContextInterface::class);
            $availability
                ->expects(self::exactly(2))
                ->method('projectTargets')
                ->willThrowException($failure);

            $builder = new ContainerBuilder();
            $builder->registerDefinitionProvider(new CliServiceProvider());
            $builder
                ->instance(CommandCatalog::class, $commands)
                ->instance(ConfigRepositoryInterface::class, $host->get(ConfigRepositoryInterface::class))
                ->instance(CommandAvailabilityContextInterface::class, $availability);

            $container = $builder->build();

            self::assertInstanceOf(ListCommand::class, $container->get(ListCommand::class));

            try {
                $container->get(WorkflowCatalog::class);
                self::fail('Unexpected infrastructure failures must not become workflow-local rejections.');
            } catch (ContainerException $exception) {
                self::assertSame('container-definition-factory-failed', $exception->reason());
                self::assertSame($failure, $exception->getPrevious());
                self::assertStringNotContainsString('PRIVATE_', $exception->getMessage());
            }

            $runtime = new BoundaryScenarioRuntime();
            $application = new CliApplicationFixtureHarness(
                $commands,
                $runtime,
                $container,
                $host->get(SensitiveDataRedactorInterface::class),
                $availability,
            );

            $result = $application->run(['workflow:run', 'verify', '--format=json']);
            self::assertSame(1, $result['exit']);
            self::assertSame('', $result['stderr']);
            self::assertSame([
                [
                    'code' => 'CORETSIA_CLI_INTERNAL_ERROR',
                    'message' => 'Internal CLI error.',
                    'type' => 'error',
                ],
            ], self::jsonRecord($result['stdout'])['data']['records']);
            self::assertStringNotContainsString('PRIVATE_', $result['stdout']);
            self::assertSame(0, $runtime->calls);

            self::assertNoArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    public function testStructurallyInvalidWorkflowMapsFailAtHostBoot(): void
    {
        foreach (
            [
                ['workflows' => 'PRIVATE_WORKFLOWS_MAP'],
                ['workflows' => ['definitions' => 'PRIVATE_DEFINITIONS_MAP']],
            ] as $invalid
        ) {
            $root = self::consumer();

            try {
                self::write($root . '/config/cli.php', '<?php return ' . \var_export($invalid, true) . ';');
                $result = self::execute($root . '/vendor/bin/coretsia', ['list']);
                self::assertSafeFailure($result, 'CORETSIA_CLI_HOST_BOOT_FAILED: host-boot-failed');
                self::assertStringNotContainsString('PRIVATE_', $result['stderr']);
                self::assertNoArtifacts($root);
            } finally {
                self::removeTree($root);
            }
        }
    }

    public function testCommandCatalogConstructionNeverResolvesServicesOrWorkflowCatalog(): void
    {
        ExternalOwnerCommand::reset();
        $registry = new TagRegistry();
        $registry->add(ReservedTags::CLI_COMMAND, ExternalOwnerCommand::class, meta: [
            'name' => ExternalOwnerCommand::NAME,
            'summary' => ExternalOwnerCommand::SUMMARY,
            'group' => ExternalOwnerCommand::GROUP,
            'hidden' => ExternalOwnerCommand::HIDDEN,
            'arguments' => ExternalOwnerCommand::ARGUMENTS,
            'options' => ExternalOwnerCommand::OPTIONS,
            'scope' => ExternalOwnerCommand::SCOPE,
        ]);

        $availability = new ConsoleCommandAvailabilityContext(
            projectTargets: [['app' => 'console'], ['app' => 'web']],
            serviceOrigins: [
                [
                    'serviceId' => ExternalOwnerCommand::class,
                    'kind' => 'native',
                    'moduleId' => 'platform.test-cli-external',
                    'providerClass' => ExternalOwnerServiceProvider::class,
                    'enabledTargets' => [['app' => 'console']],
                ],
            ],
        );

        $catalog = new CommandCatalog(
            $registry,
            new CommandTagSchema(),
            new CommandOverrides(),
            [],
            CommandAvailabilityResolver::reservedBuiltInServiceIds(),
            new CommandAvailabilityResolver($availability),
        );
        self::assertSame(ExternalOwnerCommand::class, $catalog->require(ExternalOwnerCommand::NAME)->serviceId());
        self::assertSame(
            ['console'],
            $catalog->require(ExternalOwnerCommand::NAME)->effectiveTargets(),
        );
        self::assertSame(
            'platform.test-cli-external',
            $catalog->require(ExternalOwnerCommand::NAME)->owner(),
        );
        self::assertSame(0, ExternalOwnerCommand::$constructed);
        self::assertSame(0, ExternalOwnerCommand::$executed);
        self::assertNull($catalog->find(WorkflowListCommand::NAME));
        self::assertNull($catalog->find(WorkflowRunCommand::NAME));

        $sourcePath = new \ReflectionClass(CliApplication::class)->getFileName();
        self::assertIsString($sourcePath);
        $source = \file_get_contents($sourcePath);
        self::assertIsString($source);
        self::assertStringNotContainsString('WorkflowCatalog', $source);
        self::assertStringNotContainsString('WorkflowSchema', $source);
    }

    /** @return array<string, mixed> */
    private static function deepInvalidDefinitions(): array
    {
        $validStep = [
            'command' => 'config:validate',
            'arguments' => [],
            'options' => ['target' => 'web'],
        ];

        return [
            'available' => [
                'summary' => 'Available workflow.',
                'steps' => [$validStep],
            ],
            'verify' => [
                'summary' => 'Workflow with an unknown command.',
                'steps' => [
                    $validStep,
                    ['command' => 'missing:private', 'arguments' => [], 'options' => []],
                ],
            ],
            'unavailable' => [
                'summary' => 'Workflow with an unavailable command.',
                'steps' => [
                    $validStep,
                    ['command' => 'worker:start', 'arguments' => [], 'options' => []],
                ],
            ],
            'composite' => [
                'summary' => 'Workflow with a prohibited composite step.',
                'steps' => [
                    $validStep,
                    ['command' => WorkflowRunCommand::NAME, 'arguments' => ['available'], 'options' => []],
                ],
            ],
            'unknown-option' => [
                'summary' => 'Workflow with an unknown step option.',
                'steps' => [
                    $validStep,
                    [
                        'command' => 'config:validate',
                        'arguments' => [],
                        'options' => ['target' => 'web', 'unexpected' => 'PRIVATE_OPTION'],
                    ],
                ],
            ],
            'invalid-argument' => [
                'summary' => 'Workflow with an invalid step argument.',
                'steps' => [
                    $validStep,
                    [
                        'command' => 'config:validate',
                        'arguments' => ['PRIVATE_ARGUMENT'],
                        'options' => ['target' => 'web'],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, array{string, string}> */
    private static function rejectedWorkflowErrors(): array
    {
        return [
            'verify' => [
                WorkflowDefinitionInvalidException::ERROR_CODE,
                WorkflowDefinitionInvalidException::REASON_COMMAND_UNKNOWN,
            ],
            'unavailable' => [
                WorkflowDefinitionInvalidException::ERROR_CODE,
                WorkflowDefinitionInvalidException::REASON_COMMAND_UNKNOWN,
            ],
            'composite' => [
                WorkflowDefinitionInvalidException::ERROR_CODE,
                WorkflowDefinitionInvalidException::REASON_COMMAND_COMPOSITE,
            ],
            'unknown-option' => [
                CliInputInvalidException::ERROR_CODE,
                CliInputInvalidException::REASON_OPTION_UNKNOWN,
            ],
            'invalid-argument' => [
                CliInputInvalidException::ERROR_CODE,
                CliInputInvalidException::REASON_ARGUMENT_COUNT_INVALID,
            ],
        ];
    }

    /** @param array<string, mixed> $definitions */
    private static function setWorkflows(string $root, array $definitions): void
    {
        self::write(
            $root . '/config/cli.php',
            '<?php return ' . \var_export(['workflows' => ['definitions' => $definitions]], true) . ';',
        );
    }
}
