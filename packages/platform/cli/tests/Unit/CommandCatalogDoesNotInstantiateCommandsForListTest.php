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
use Coretsia\Platform\Cli\Input\ArgvInput;
use Coretsia\Platform\Cli\Output\CommandOutputBuffer;
use PHPUnit\Framework\TestCase;

final class CommandCatalogDoesNotInstantiateCommandsForListTest extends TestCase
{
    public function testBuildsCompleteDescriptorsWithoutConstructingTaggedCommands(): void
    {
        LazyListProbeCommand::$constructorCalls = 0;
        UnavailableLazyListProbeCommand::$constructorCalls = 0;
        $registry = new TagRegistry();
        $origins = [];

        foreach ([LazyListProbeCommand::class, UnavailableLazyListProbeCommand::class] as $class) {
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
                'moduleId' => 'test.lazy',
                'providerClass' => self::class,
                'enabledTargets' => [['app' => 'console']],
            ];
        }

        $context = new ConsoleCommandAvailabilityContext(
            projectTargets: [
                ['app' => 'console'],
                ['app' => 'worker'],
            ],
            serviceOrigins: $origins,
        );

        self::assertSame(
            [LazyListProbeCommand::class, UnavailableLazyListProbeCommand::class],
            \array_map(
                static fn ($tagged): string => $tagged->id(),
                $registry->all(ReservedTags::CLI_COMMAND),
            ),
        );

        $catalog = new CommandCatalog(
            $registry,
            new CommandTagSchema(),
            new CommandOverrides(),
            [],
            [],
            new CommandAvailabilityResolver($context),
        );
        $descriptor = $catalog->require(LazyListProbeCommand::NAME);
        self::assertSame([LazyListProbeCommand::NAME], \array_keys($catalog->descriptors()));
        self::assertSame(LazyListProbeCommand::class, $descriptor->serviceId());
        self::assertSame(LazyListProbeCommand::SUMMARY, $descriptor->summary());
        self::assertSame(LazyListProbeCommand::GROUP, $descriptor->group());
        self::assertSame(0, LazyListProbeCommand::$constructorCalls);
        self::assertSame($descriptor, $catalog->require(LazyListProbeCommand::NAME));
        self::assertSame('test.lazy', $descriptor->owner());
        self::assertSame(['console'], $descriptor->effectiveTargets());
        self::assertNull($catalog->find(UnavailableLazyListProbeCommand::NAME));
        self::assertSame(0, UnavailableLazyListProbeCommand::$constructorCalls);

        $output = new CommandOutputBuffer();
        $list = new ListCommand($catalog);

        self::assertSame(
            0,
            $list->run(
                new ArgvInput([ListCommand::NAME], ListCommand::NAME, [], []),
                $output,
            ),
        );
        self::assertSame(
            [
                [
                    'payload' => [
                        'groups' => [
                            'external' => [
                                [
                                    'name' => LazyListProbeCommand::NAME,
                                    'owner' => 'test.lazy',
                                    'scope' => 'console',
                                    'selector' => null,
                                    'summary' => LazyListProbeCommand::SUMMARY,
                                    'targets' => ['console'],
                                ],
                            ],
                        ],
                    ],
                    'type' => 'json',
                ],
            ],
            $output->finalize()->records(),
        );

        self::assertSame(0, LazyListProbeCommand::$constructorCalls);
        self::assertSame(0, UnavailableLazyListProbeCommand::$constructorCalls);
    }
}

class LazyListProbeCommand implements CommandInterface
{
    public static int $constructorCalls = 0;
    public const string NAME = 'external:lazy';
    public const string SUMMARY = 'Lazy descriptor must not construct the command.';
    public const string GROUP = 'external';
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
        ++static::$constructorCalls;
        throw new \LogicException('lazy-command-must-not-be-constructed');
    }

    public function name(): string
    {
        return static::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        return 0;
    }
}

final class UnavailableLazyListProbeCommand extends LazyListProbeCommand
{
    public static int $constructorCalls = 0;
    public const string NAME = 'external:unavailable-lazy';
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [['app' => 'worker']],
        'selector' => null,
    ];
}
