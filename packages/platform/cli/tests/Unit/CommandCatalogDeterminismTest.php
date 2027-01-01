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
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Platform\Cli\Catalog\CommandAvailabilityResolver;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Catalog\CommandOverrides;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Command\ListCommand;
use Coretsia\Platform\Cli\Exception\CliConfigInvalidException;
use Coretsia\Platform\Cli\Provider\CliServiceProvider;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalCommandServiceProvider;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalModeCommand;
use PHPUnit\Framework\TestCase;

final class CommandCatalogDeterminismTest extends TestCase
{
    public function testSameTagInputProducesIdenticalOrderedDescriptorsAndStableLookups(): void
    {
        $overrides = [
            'list' => ['summary' => 'Canonical list override.', 'hidden' => true, 'group' => 'custom-group'],
            'external:mode' => ['summary' => 'External summary override.', 'hidden' => true],
        ];
        $firstRegistry = self::registry();
        $secondRegistry = self::registry(reverse: true);
        $first = self::catalog($firstRegistry, $overrides);
        $second = self::catalog(
            $secondRegistry,
            $overrides,
            projectTargets: [
                ['app' => 'worker'],
                ['app' => 'web'],
                ['app' => 'api'],
                ['app' => 'console'],
            ],
            targetEnabledTargets: [
                ['app' => 'web'],
                ['app' => 'api'],
            ],
        );

        $expectedIds = \array_map(
            static fn ($tagged): string => $tagged->id(),
            $firstRegistry->all(ReservedTags::CLI_COMMAND),
        );
        self::assertSame(
            [ListCommand::class, ExternalModeCommand::class, CatalogDeterminismTargetCommand::class],
            $expectedIds,
        );
        self::assertSame(
            ['list', 'external:mode', 'external:target'],
            \array_keys($first->descriptors()),
        );
        self::assertSame(
            $expectedIds,
            \array_map(
                static fn ($descriptor): string => $descriptor->serviceId(),
                \array_values($first->descriptors()),
            ),
        );
        self::assertSame(self::snapshot($first), self::snapshot($second));
        self::assertSame(
            ['platform.cli', 'test.external', 'test.target'],
            \array_map(
                static fn ($descriptor): ?string => $descriptor->owner(),
                \array_values($first->descriptors()),
            ),
        );
        self::assertSame(
            [[], ['console'], ['api', 'web']],
            \array_map(
                static fn ($descriptor): array => $descriptor->effectiveTargets(),
                \array_values($first->descriptors()),
            ),
        );
        self::assertSame(
            ['api', 'console', 'web'],
            $first->require(CatalogDeterminismTargetCommand::NAME)->scope()->targets(),
        );

        $list = $first->require('list');
        self::assertSame('Canonical list override.', $list->summary());
        self::assertSame('custom-group', $list->group());
        self::assertTrue($list->hidden());
        self::assertSame(ListCommand::ARGUMENTS, $list->arguments());
        self::assertSame(
            CommandTagSchema::normalize(['options' => ListCommand::OPTIONS])['options'],
            $list->options(),
        );
        self::assertSame(ListCommand::NAME, $list->name());
        self::assertSame(ListCommand::class, $list->serviceId());

        $external = $first->require('external:mode');
        self::assertSame('External summary override.', $external->summary());
        self::assertSame(ExternalModeCommand::GROUP, $external->group());
        self::assertTrue($external->hidden());
        self::assertSame(
            CommandTagSchema::normalize(['options' => ExternalModeCommand::OPTIONS])['options'],
            $external->options(),
        );

        $snapshot = self::snapshot($first);
        for ($iteration = 0; $iteration < 3; ++$iteration) {
            self::assertSame($list, $first->require('list'));
            self::assertSame($external, $first->require('external:mode'));
            self::assertSame($snapshot, self::snapshot($first));
        }
        self::assertSame(ListCommand::SUMMARY, self::metadata(ListCommand::class)['summary']);
        self::assertSame(ExternalModeCommand::SUMMARY, self::metadata(ExternalModeCommand::class)['summary']);
    }

    public function testRepeatedRegistrationUsesFoundationFirstWinsBeforeCatalogConstruction(): void
    {
        $registry = self::registry();
        $registry->add(
            ReservedTags::CLI_COMMAND,
            ListCommand::class,
            priority: 100,
            meta: ['unknown' => 'must not replace original metadata'],
        );
        $tagged = $registry->all(ReservedTags::CLI_COMMAND);
        self::assertCount(3, $tagged);
        self::assertSame(0, $tagged[0]->priority());
        self::assertSame(self::metadata(ListCommand::class), $tagged[0]->meta());
        self::assertSame(
            ['list', 'external:mode', 'external:target'],
            \array_keys(self::catalog($registry)->descriptors()),
        );
    }

    public function testPresentationOverrideCannotRestoreUnavailableCommand(): void
    {
        $registry = self::registry();
        $name = CatalogDeterminismTargetCommand::NAME;

        self::assertContains(
            CatalogDeterminismTargetCommand::class,
            \array_map(
                static fn ($tagged): string => $tagged->id(),
                $registry->all(ReservedTags::CLI_COMMAND),
            ),
        );
        self::assertNotNull(self::catalog($registry)->find($name));

        $enabledTargets = [['app' => 'worker']];
        $baseline = self::catalog(
            $registry,
            targetEnabledTargets: $enabledTargets,
        );
        $overridden = self::catalog(
            $registry,
            [
                $name => [
                    'summary' => 'Unavailable command override.',
                    'group' => 'custom-group',
                    'hidden' => false,
                ],
            ],
            targetEnabledTargets: $enabledTargets,
        );

        self::assertNull($baseline->find($name));
        self::assertNull($overridden->find($name));
        self::assertSame(['list', 'external:mode'], \array_keys($overridden->descriptors()));
        self::assertSame(self::snapshot($baseline), self::snapshot($overridden));
    }

    public function testValidOverrideForUnregisteredCommandLeavesCatalogUnchanged(): void
    {
        $registry = self::registry();
        $baseline = self::catalog($registry);
        $overridden = self::catalog($registry, [
            'external:unregistered' => [
                'summary' => 'Unregistered command override.',
                'group' => 'custom-group',
                'hidden' => false,
            ],
        ]);

        self::assertNull($baseline->find('external:unregistered'));
        self::assertNull($overridden->find('external:unregistered'));
        self::assertSame(self::snapshot($baseline), self::snapshot($overridden));
    }

    public function testInvalidOverridesForUnregisteredCommandsRemainConfigurationErrors(): void
    {
        $registry = self::registry();

        foreach (
            [
                ['summary' => false],
                ['group' => 'Invalid Group'],
                ['hidden' => 'false'],
                ['scope' => []],
                ['owner' => 'test.external'],
                ['unknown'],
                'invalid',
            ] as $fields
        ) {
            try {
                self::catalog($registry, ['external:unregistered' => $fields]);
            } catch (CliConfigInvalidException $exception) {
                self::assertSame(
                    CliConfigInvalidException::REASON_COMMAND_OVERRIDES_INVALID,
                    $exception->reason(),
                );
                self::assertSame(CliConfigInvalidException::ERROR_CODE, $exception->errorCode());
                continue;
            }

            self::fail('Invalid overrides must be rejected independently of command registration.');
        }
    }

    public function testCatalogAppliesCommandOverridesExactlyOnceDuringConstruction(): void
    {
        $constructor = new \ReflectionMethod(CommandCatalog::class, '__construct');
        $sourcePath = $constructor->getFileName();
        self::assertTrue(\is_string($sourcePath));

        $sourceLines = \file($sourcePath);
        self::assertTrue(\is_array($sourceLines));

        $constructorSource = \implode(
            '',
            \array_slice(
                $sourceLines,
                $constructor->getStartLine() - 1,
                $constructor->getEndLine() - $constructor->getStartLine() + 1,
            ),
        );

        self::assertSame(
            1,
            \preg_match_all('/\$overlay\s*->\s*apply\s*\(/', $constructorSource),
        );
    }

    private static function registry(bool $reverse = false): TagRegistry
    {
        $registry = new TagRegistry();
        // Reverse registration order: TagRegistry owns class-ID ordering; command-name sorting differs.
        $classes = [
            CatalogDeterminismTargetCommand::class,
            ExternalModeCommand::class,
            ListCommand::class,
        ];

        foreach ($reverse ? \array_reverse($classes) : $classes as $class) {
            $registry->add(
                ReservedTags::CLI_COMMAND,
                $class,
                meta: self::metadata($class),
            );
        }

        return $registry;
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

    /**
     * @param array<string, mixed> $overrides
     * @param list<array{app: string}> $projectTargets
     * @param list<array{app: string}> $targetEnabledTargets
     */
    private static function catalog(
        TagRegistry $registry,
        array $overrides = [],
        array $projectTargets = [
            ['app' => 'console'],
            ['app' => 'api'],
            ['app' => 'web'],
            ['app' => 'worker'],
        ],
        array $targetEnabledTargets = [
            ['app' => 'api'],
            ['app' => 'web'],
        ],
    ): CommandCatalog {
        $context = new ConsoleCommandAvailabilityContext(
            projectTargets: $projectTargets,
            serviceOrigins: [
                [
                    'serviceId' => ListCommand::class,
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
                [
                    'serviceId' => CatalogDeterminismTargetCommand::class,
                    'kind' => 'contribution',
                    'moduleId' => 'test.target',
                    'providerClass' => self::class,
                    'enabledTargets' => $targetEnabledTargets,
                ],
            ],
        );

        return new CommandCatalog(
            $registry,
            new CommandTagSchema(),
            new CommandOverrides(),
            $overrides,
            ['list' => ListCommand::class],
            new CommandAvailabilityResolver($context),
        );
    }

    /** @return list<array<string, mixed>> */
    private static function snapshot(CommandCatalog $catalog): array
    {
        $result = [];
        foreach ($catalog->descriptors() as $descriptor) {
            $result[] = [
                'id' => $descriptor->serviceId(),
                'name' => $descriptor->name(),
                'summary' => $descriptor->summary(),
                'group' => $descriptor->group(),
                'hidden' => $descriptor->hidden(),
                'arguments' => $descriptor->arguments(),
                'options' => $descriptor->options(),
                'executionKind' => $descriptor->executionKind(),
                'scope' => $descriptor->scope()->toArray(),
                'effectiveTargets' => $descriptor->effectiveTargets(),
                'owner' => $descriptor->owner(),
            ];
        }

        return $result;
    }
}

final class CatalogDeterminismTargetCommand implements CommandInterface
{
    public const string NAME = 'external:target';
    public const string SUMMARY = 'Select an application target.';
    public const string GROUP = 'external';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [
        [
            'name' => 'target',
            'summary' => 'Application target.',
            'value' => 'required',
            'repeatable' => false,
        ],
    ];
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [
            ['app' => 'api'],
            ['app' => 'console'],
            ['app' => 'web'],
        ],
        'selector' => 'target',
    ];

    public function name(): string
    {
        return self::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        return 0;
    }
}
