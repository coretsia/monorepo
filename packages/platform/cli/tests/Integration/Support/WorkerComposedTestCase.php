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

namespace Coretsia\Platform\Cli\Tests\Integration\Support;

use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Worker\Console\WorkerHealthCommand;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Console\WorkerStatusCommand;
use Coretsia\Platform\Worker\Console\WorkerStopCommand;
use Coretsia\Platform\Worker\Module\WorkerModule;
use Psr\Container\ContainerInterface;

/**
 * Real canonical Console and Worker source hosts with independent target-local
 * composition and project-wide installed Worker lifecycle contributions.
 */
abstract class WorkerComposedTestCase extends CliIntegrationTestCase
{
    protected const string ARTIFACTS_CACHE_DIR = 'var/composed-cache';

    /** @return list<class-string> */
    protected static function workerCommands(): array
    {
        return [
            WorkerStartCommand::class,
            WorkerStopCommand::class,
            WorkerStatusCommand::class,
            WorkerHealthCommand::class,
        ];
    }

    /**
     * @param non-empty-list<string> $activeTargets
     * @param array<string, array{include?: list<string>, exclude?: list<string>}> $moduleOverrides
     */
    protected static function workerConsumer(
        array $activeTargets = ['worker'],
        array $moduleOverrides = [],
        string $workerPreset = 'hybrid',
    ): string {
        $root = self::consumer();

        self::write(
            $root . '/config/app.php',
            '<?php return ' . \var_export([
                'activeTargets' => $activeTargets,
                'preset' => 'micro',
                'presets' => [
                    'worker' => $workerPreset,
                ],
                'artifactsCacheDir' => self::ARTIFACTS_CACHE_DIR,
                'moduleOverrides' => $moduleOverrides,
            ], true) . ';' . "\n",
        );
        self::write(
            $root . '/apps/console/config/logging.php',
            "<?php return ['driver' => 'null'];\n",
        );
        self::write(
            $root . '/apps/worker/config/worker.php',
            '<?php return ' . \var_export([
                'workers' => 2,
                'driver' => 'proc',
                'control' => ['transport' => 'tcp'],
            ], true) . ';' . "\n",
        );

        return $root;
    }

    /** @return array{0:ModulePlan,1:CommandCatalog,2:TagRegistry,3:ContainerInterface} */
    protected static function composedWorkerHost(string $root): array
    {
        $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
        $plan = $host->get(ModulePlan::class);

        self::assertInstanceOf(ModulePlan::class, $plan);
        self::assertTrue($plan->hasEnabledModule('platform.cli'));
        self::assertSame(AppTarget::Console->value, $plan->app());

        $paths = $host->get(RuntimePathContext::class);

        self::assertInstanceOf(RuntimePathContext::class, $paths);
        self::assertSame(
            \str_replace('\\', '/', $root) . '/' . self::ARTIFACTS_CACHE_DIR . '/console',
            $paths->artifactRoot(),
        );

        $catalog = $host->get(CommandCatalog::class);
        $registry = $host->get(TagRegistry::class);

        self::assertInstanceOf(CommandCatalog::class, $catalog);
        self::assertInstanceOf(TagRegistry::class, $registry);

        return [$plan, $catalog, $registry, $host];
    }

    protected static function composedWorkerTargetHost(string $root): ContainerInterface
    {
        $host = new KernelOpsHostBooter()->bootForCommandTarget(
            input: new KernelOpsHostInput($root),
            target: AppTarget::Worker,
            ownerModuleId: WorkerModule::MODULE_ID,
        );

        $plan = $host->get(ModulePlan::class);
        $paths = $host->get(RuntimePathContext::class);

        self::assertInstanceOf(ModulePlan::class, $plan);
        self::assertSame(AppTarget::Worker->value, $plan->app());
        self::assertTrue($plan->hasEnabledModule(WorkerModule::MODULE_ID));
        self::assertFalse($plan->hasEnabledModule('platform.cli'));

        self::assertInstanceOf(RuntimePathContext::class, $paths);
        self::assertSame(\str_replace('\\', '/', $root), $paths->applicationRoot());
        self::assertSame(
            \str_replace('\\', '/', $root) . '/' . self::ARTIFACTS_CACHE_DIR . '/worker',
            $paths->artifactRoot(),
        );

        return $host;
    }

    protected static function assertWorkerTags(
        CommandCatalog $catalog,
        TagRegistry $registry,
        bool $startupAvailable = true,
    ): void {
        $tagged = $registry->all(ReservedTags::CLI_COMMAND);
        $ids = \array_map(static fn ($service): string => $service->id(), $tagged);

        foreach (self::workerCommands() as $command) {
            if ($command === WorkerStartCommand::class && !$startupAvailable) {
                self::assertNull($catalog->find($command::NAME));

                continue;
            }

            self::assertContains($command, $ids);

            $descriptor = $catalog->require($command::NAME);

            self::assertSame($command, $descriptor->serviceId());
            self::assertSame($command::NAME, $descriptor->name());
            self::assertSame(WorkerModule::MODULE_ID, $descriptor->owner());
        }
    }

    protected static function assertNoArtifacts(string $root): void
    {
        parent::assertNoArtifacts($root);

        foreach ([AppTarget::Console->value, AppTarget::Worker->value] as $app) {
            $path = $root . '/' . self::ARTIFACTS_CACHE_DIR . '/' . $app;

            self::assertFalse(\file_exists($path) || \is_link($path));
        }
    }

    protected static function assertNoWorkerImportsInCli(): void
    {
        $source = self::packageRoot() . '/src';
        foreach (
            new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            ) as $file
        ) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $php = (string) \file_get_contents($file->getPathname());
            self::assertStringNotContainsString('Coretsia\\Platform\\Worker\\', $php, $file->getFilename());
        }
    }
}
