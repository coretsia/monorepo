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

use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Platform\Cli\Catalog\CommandAvailabilityResolver;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Catalog\CommandDescriptor;
use Coretsia\Platform\Cli\Catalog\CommandOverrides;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Command\ConfigCompileCommand;
use Coretsia\Platform\Cli\Command\HelpCommand;
use Coretsia\Platform\Cli\Command\ListCommand;
use Coretsia\Platform\Cli\Command\WorkflowRunCommand;
use Coretsia\Platform\Cli\Exception\CliConfigInvalidException;
use Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException;
use Coretsia\Platform\Cli\Input\ArgvInput;
use Coretsia\Platform\Cli\Output\CommandOutputBuffer;
use Coretsia\Platform\Cli\Provider\CliServiceProvider;
use Coretsia\Platform\Cli\Runner\CommandRunner;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalCommandServiceProvider;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalModeCommand;
use Coretsia\Platform\Cli\Workflow\WorkflowCatalog;
use Coretsia\Platform\Cli\Workflow\WorkflowRunner;
use PHPUnit\Framework\TestCase;

final class CommandDescriptorCompositeKindPreservesOverridesTest extends TestCase
{
    public function testCatalogViewOverridesPreserveBothDerivedExecutionKindsAndIdentity(): void
    {
        $catalog = self::catalog([
            WorkflowRunCommand::NAME => [
                'summary' => 'Composite catalog presentation override.',
                'group' => 'tools',
                'hidden' => true,
            ],
            ExternalModeCommand::NAME => [
                'summary' => 'Normal catalog presentation override.',
                'group' => 'tools',
                'hidden' => true,
            ],
        ]);

        foreach (
            [
                WorkflowRunCommand::class => 'composite',
                ExternalModeCommand::class => 'normal',
            ] as $serviceId => $kind
        ) {
            $descriptor = $catalog->require($serviceId::NAME);
            self::assertSame($kind, $descriptor->executionKind());
            self::assertSame($serviceId, $descriptor->serviceId());
            self::assertSame($serviceId::NAME, $descriptor->name());
            self::assertSame(
                CommandTagSchema::normalize(['arguments' => $serviceId::ARGUMENTS])['arguments'],
                $descriptor->arguments(),
            );
            self::assertSame(
                CommandTagSchema::normalize(['options' => $serviceId::OPTIONS])['options'],
                $descriptor->options(),
            );
            self::assertSame('tools', $descriptor->group());
            self::assertTrue($descriptor->hidden());
            self::assertSame($descriptor, $catalog->find($descriptor->name()));
            $expectedOwner = $kind === 'composite' ? 'platform.cli' : 'test.external';
            $expectedTargets = $kind === 'composite' ? [] : ['console'];

            self::assertSame($expectedOwner, $descriptor->owner());
            self::assertSame($expectedTargets, $descriptor->effectiveTargets());
            self::assertSame(
                CommandTagSchema::normalize(['scope' => $serviceId::SCOPE])['scope'],
                $descriptor->scope()->toArray(),
            );

            $view = $descriptor->withCatalogView('Another safe summary.', 'other', false);

            self::assertNotSame($descriptor, $view);
            self::assertSame('Another safe summary.', $view->summary());
            self::assertSame('other', $view->group());
            self::assertFalse($view->hidden());
            self::assertSame($kind, $view->executionKind());
            self::assertSame($descriptor->serviceId(), $view->serviceId());
            self::assertSame($descriptor->name(), $view->name());
            self::assertSame($descriptor->arguments(), $view->arguments());
            self::assertSame($descriptor->options(), $view->options());
            self::assertSame($descriptor->scope(), $view->scope());
            self::assertSame($expectedOwner, $view->owner());
            self::assertSame($expectedTargets, $view->effectiveTargets());

            self::assertSame('tools', $descriptor->group());
            self::assertTrue($descriptor->hidden());
        }

        self::assertSame(
            'Composite catalog presentation override.',
            $catalog->require(WorkflowRunCommand::NAME)->summary(),
        );
        self::assertSame(
            'Normal catalog presentation override.',
            $catalog->require(ExternalModeCommand::NAME)->summary(),
        );
    }

    public function testCatalogViewPreservesStaticScopeAndNarrowedEffectiveTargets(): void
    {
        $descriptor = CommandDescriptor::fromValidatedMetadata(
            ConfigCompileCommand::class,
            self::metadata(ConfigCompileCommand::class),
        )->withAvailability('platform.cli', ['console', 'web']);

        $view = $descriptor->withCatalogView('Updated compilation summary.', 'tools', true);

        self::assertSame(['api', 'console', 'web', 'worker'], $descriptor->scope()->targets());
        self::assertSame(['console', 'web'], $descriptor->effectiveTargets());

        self::assertSame('Updated compilation summary.', $view->summary());
        self::assertSame('tools', $view->group());
        self::assertTrue($view->hidden());
        self::assertSame('normal', $view->executionKind());
        self::assertSame(ConfigCompileCommand::class, $view->serviceId());
        self::assertSame(ConfigCompileCommand::NAME, $view->name());
        self::assertSame($descriptor->scope(), $view->scope());
        self::assertSame('target', $view->scope()->kind());
        self::assertSame('target', $view->scope()->selector());
        self::assertSame(['api', 'console', 'web', 'worker'], $view->scope()->targets());
        self::assertSame(['console', 'web'], $view->effectiveTargets());
        self::assertSame('platform.cli', $view->owner());
        self::assertSame($descriptor->arguments(), $view->arguments());
        self::assertSame($descriptor->options(), $view->options());
    }

    public function testExecutionKindCannotBeProvidedAsTagMetadataOrCatalogOverride(): void
    {
        $metadata = self::metadata(WorkflowRunCommand::class);
        self::assertSame(
            ['name', 'summary', 'group', 'hidden', 'arguments', 'options', 'scope'],
            \array_keys($metadata),
        );

        try {
            CommandDescriptor::fromValidatedMetadata(WorkflowRunCommand::class, [
                ...$metadata,
                'executionKind' => 'normal',
            ]);
            self::fail('Execution kind must never be an eighth tag metadata field.');
        } catch (InvalidCommandTagMetaException $exception) {
            self::assertSame(InvalidCommandTagMetaException::REASON_SCHEMA_INVALID, $exception->reason());
        }

        try {
            self::catalog([WorkflowRunCommand::NAME => ['executionKind' => 'normal']]);
            self::fail('Execution kind must never be a catalog-view override.');
        } catch (CliConfigInvalidException $exception) {
            self::assertSame(CliConfigInvalidException::REASON_COMMAND_OVERRIDES_INVALID, $exception->reason());
        }
    }

    public function testExecutionKindIsNotExportedIntoCommandCatalogOutput(): void
    {
        $catalog = self::catalog();
        $output = new CommandOutputBuffer();
        $input = new ArgvInput([ListCommand::NAME], ListCommand::NAME, [], []);

        self::assertSame(0, new ListCommand($catalog)->run($input, $output));
        $records = $output->finalize()->records();
        self::assertCount(1, $records);
        self::assertSame('json', $records[0]['type']);
        self::assertSame([
            'groups' => [
                'external' => [
                    [
                        'name' => ExternalModeCommand::NAME,
                        'owner' => 'test.external',
                        'scope' => 'console',
                        'selector' => null,
                        'summary' => ExternalModeCommand::SUMMARY,
                        'targets' => ['console'],
                    ],
                ],
                'workflow' => [
                    [
                        'name' => WorkflowRunCommand::NAME,
                        'owner' => 'platform.cli',
                        'scope' => 'project',
                        'selector' => null,
                        'summary' => WorkflowRunCommand::SUMMARY,
                        'targets' => [],
                    ],
                ],
            ],
        ], $records[0]['payload']);
        self::assertStringNotContainsString('executionKind', \json_encode($records, \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('execution_kind', \json_encode($records, \JSON_THROW_ON_ERROR));
    }

    public function testExecutionKindIsNotExportedInCommandSpecificHelp(): void
    {
        $catalog = self::catalog();

        foreach ([WorkflowRunCommand::NAME, ExternalModeCommand::NAME] as $name) {
            $output = new CommandOutputBuffer();
            $input = new ArgvInput([HelpCommand::NAME, $name], HelpCommand::NAME, [$name], []);

            self::assertSame(0, new HelpCommand($catalog)->run($input, $output));
            $records = $output->finalize()->records();

            self::assertCount(1, $records);
            self::assertSame('json', $records[0]['type']);
            self::assertSame(
                [
                    'arguments',
                    'group',
                    'name',
                    'options',
                    'owner',
                    'scope',
                    'selector',
                    'summary',
                    'targets',
                ],
                \array_keys($records[0]['payload']),
            );
            self::assertSame($name, $records[0]['payload']['name']);
        }
    }

    public function testCatalogAndBothExecutionPathsConsumeOneDerivedClassification(): void
    {
        self::assertSame(
            'composite',
            CommandDescriptor::fromValidatedMetadata(
                WorkflowRunCommand::class,
                self::metadata(WorkflowRunCommand::class),
            )->executionKind(),
        );
        self::assertSame(
            'normal',
            CommandDescriptor::fromValidatedMetadata(
                ExternalModeCommand::class,
                self::metadata(ExternalModeCommand::class),
            )->executionKind(),
        );

        foreach ([CommandRunner::class, WorkflowCatalog::class, WorkflowRunner::class] as $class) {
            $sourcePath = new \ReflectionClass($class)->getFileName();
            self::assertIsString($sourcePath);

            $source = \file_get_contents($sourcePath);
            self::assertIsString($source);
            self::assertStringContainsString('->executionKind()', $source);
            self::assertStringNotContainsString('CommandTagSchema::isCompositeServiceId(', $source);
        }
        self::assertSame('composite', self::catalog()->require(WorkflowRunCommand::NAME)->executionKind());
        self::assertSame('normal', self::catalog()->require(ExternalModeCommand::NAME)->executionKind());
    }

    /** @param array<string, array<string, mixed>> $overrides */
    private static function catalog(array $overrides = []): CommandCatalog
    {
        $registry = new TagRegistry();
        foreach ([WorkflowRunCommand::class, ExternalModeCommand::class] as $class) {
            $registry->add(ReservedTags::CLI_COMMAND, $class, meta: self::metadata($class));
        }

        $availabilityContext = new ConsoleCommandAvailabilityContext(
            projectTargets: [
                ['app' => 'console'],
                ['app' => 'web'],
            ],
            serviceOrigins: [
                [
                    'serviceId' => WorkflowRunCommand::class,
                    'kind' => 'native',
                    'moduleId' => 'platform.cli',
                    'providerClass' => CliServiceProvider::class,
                    'enabledTargets' => [['app' => 'console']],
                ],
                [
                    'serviceId' => ExternalModeCommand::class,
                    'kind' => 'native',
                    'moduleId' => 'test.external',
                    'providerClass' => ExternalCommandServiceProvider::class,
                    'enabledTargets' => [['app' => 'console']],
                ],
            ],
        );

        return new CommandCatalog(
            $registry,
            new CommandTagSchema(),
            new CommandOverrides(),
            $overrides,
            CommandAvailabilityResolver::reservedBuiltInServiceIds(),
            new CommandAvailabilityResolver($availabilityContext),
        );
    }

    /** @param class-string $class @return array<string, mixed> */
    private static function metadata(string $class): array
    {
        return [
            'name' => $class::NAME,
            'summary' => $class::SUMMARY,
            'group' => $class::GROUP,
            'hidden' => $class::HIDDEN,
            'arguments' => $class::ARGUMENTS,
            'options' => $class::OPTIONS,
            'scope' => $class::SCOPE,
        ];
    }
}
