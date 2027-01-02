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
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Platform\Cli\Command\HelpCommand;
use Coretsia\Platform\Cli\Command\ListCommand;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalModeCommand;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalOwnerCommand;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalOwnerServiceProvider;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalPackageCliFixture;
use Coretsia\Platform\Cli\Tests\Integration\Support\WorkerComposedTestCase;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Provider\WorkerConsoleServiceProvider;

final class ExternalTaggedCommandDiscoveryTest extends WorkerComposedTestCase
{
    public function testEnabledOwnerProviderContributesThroughReservedTagOnly(): void
    {
        $fixture = new ExternalPackageCliFixture();
        $catalog = $fixture->catalog;
        $registry = $fixture->container->get(TagRegistry::class);
        $availability = $fixture->container->get(CommandAvailabilityContextInterface::class);

        $ids = \array_map(
            static fn ($entry): string => $entry->id(),
            $registry->all(ReservedTags::CLI_COMMAND),
        );

        self::assertSame([
            HelpCommand::class,
            ListCommand::class,
            ExternalOwnerCommand::class,
        ], $ids);

        $descriptor = $catalog->require(ExternalOwnerCommand::NAME);

        self::assertSame(ExternalOwnerCommand::class, $descriptor->serviceId());
        self::assertSame('console', $descriptor->scope()->kind());
        self::assertSame(['console'], $descriptor->scope()->targets());
        self::assertNull($descriptor->scope()->selector());
        self::assertSame(['console'], $descriptor->effectiveTargets());
        self::assertSame('platform.test-cli-external', $descriptor->owner());
        self::assertSame(['console', 'web'], $availability->projectTargets());
        self::assertSame([
            'kind' => 'contribution',
            'moduleId' => 'platform.test-cli-external',
            'providerClass' => ExternalOwnerServiceProvider::class,
            'enabledTargets' => ['console'],
        ], $availability->originForService(ExternalOwnerCommand::class));

        self::assertNotContains(ExternalModeCommand::class, $ids);
        self::assertNull($catalog->find(ExternalModeCommand::NAME));
        self::assertNull($availability->originForService(ExternalModeCommand::class));

        self::assertSame(
            ExternalOwnerCommand::NAME,
            $fixture->container->get(ExternalOwnerCommand::class)->name(),
        );
        $source = (string) \file_get_contents(self::packageRoot() . '/src/Catalog/CommandCatalog.php');
        self::assertStringContainsString('ReservedTags::CLI_COMMAND', $source);
        self::assertStringNotContainsString('glob(', $source);
        self::assertStringNotContainsString('scandir(', $source);
        self::assertStringNotContainsString('cli.commands.list', $source);
    }

    public function testEnabledExternalModuleIsDiscoveredThroughCanonicalHostTags(): void
    {
        $root = self::workerConsumer();
        try {
            [$plan, $catalog, $registry, $host] = self::composedWorkerHost($root);
            self::assertFalse($plan->hasEnabledModule('platform.worker'));
            self::assertWorkerTags($catalog, $registry);

            $descriptor = $catalog->require(WorkerStartCommand::NAME);
            $availability = $host->get(CommandAvailabilityContextInterface::class);

            self::assertSame('target', $descriptor->scope()->kind());
            self::assertSame(['worker'], $descriptor->scope()->targets());
            self::assertNull($descriptor->scope()->selector());
            self::assertSame(['worker'], $descriptor->effectiveTargets());
            self::assertSame('platform.worker', $descriptor->owner());
            self::assertSame(['console', 'worker'], $availability->projectTargets());
            self::assertSame([
                'kind' => 'contribution',
                'moduleId' => 'platform.worker',
                'providerClass' => WorkerConsoleServiceProvider::class,
                'enabledTargets' => ['worker'],
            ], $availability->originForService(WorkerStartCommand::class));

            self::assertNoWorkerImportsInCli();
            self::assertNoArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    public function testEnabledOnlyExternalContributionIsAbsentWithoutEligibleOwnerTarget(): void
    {
        foreach (
            [
                [['web'], 'hybrid'],
                [['worker'], 'micro'],
            ] as [$activeTargets, $workerPreset]
        ) {
            $root = self::workerConsumer(
                activeTargets: $activeTargets,
                workerPreset: $workerPreset,
            );

            try {
                [$plan, $catalog, $registry, $host] = self::composedWorkerHost($root);
                $availability = $host->get(CommandAvailabilityContextInterface::class);

                self::assertFalse($plan->hasEnabledModule('platform.worker'));
                self::assertWorkerTags($catalog, $registry, startupAvailable: false);
                self::assertNotContains(
                    WorkerStartCommand::class,
                    \array_map(
                        static fn ($entry): string => $entry->id(),
                        $registry->all(ReservedTags::CLI_COMMAND),
                    ),
                );
                self::assertNull($catalog->find(WorkerStartCommand::NAME));
                self::assertNull($availability->originForService(WorkerStartCommand::class));

                self::assertNoArtifacts($root);
            } finally {
                self::removeTree($root);
            }
        }
    }
}
