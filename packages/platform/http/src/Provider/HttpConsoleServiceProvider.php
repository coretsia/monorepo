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

namespace Coretsia\Platform\Http\Provider;

use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Filesystem\ScopedFileLock;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Http\Console\MaintenanceDisableCommand;
use Coretsia\Platform\Http\Console\MaintenanceEnableCommand;
use Coretsia\Platform\Http\Console\MaintenanceStatusCommand;
use Coretsia\Platform\Http\Maintenance\MaintenanceStateStore;

/**
 * Declarative project-wide maintenance command contribution.
 *
 * Kernel owns installed-project admission. Command-side state access uses a
 * separate service identity while retaining the same application-root state
 * and Foundation lock boundary as the HTTP runtime.
 *
 * @internal
 */
final class HttpConsoleServiceProvider implements ContainerDefinitionProviderInterface
{
    private const string MAINTENANCE_STATE_STORE_ID = 'platform.http.console.maintenance-state-store';

    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        $definitions
            ->requireService(RuntimePathContext::class)
            ->requireService(ScopedFileLock::class)
            ->classService(
                self::MAINTENANCE_STATE_STORE_ID,
                MaintenanceStateStore::class,
                [
                    ContainerValueReference::service(RuntimePathContext::class),
                    ContainerValueReference::service(ScopedFileLock::class),
                ],
            );

        foreach (
            [
                MaintenanceEnableCommand::class,
                MaintenanceDisableCommand::class,
                MaintenanceStatusCommand::class,
            ] as $commandClass
        ) {
            $definitions
                ->classService(
                    $commandClass,
                    $commandClass,
                    [ContainerValueReference::service(self::MAINTENANCE_STATE_STORE_ID)],
                )
                ->tag(
                    ReservedTags::CLI_COMMAND,
                    $commandClass,
                    priority: 0,
                    meta: self::commandMeta($commandClass),
                );
        }
    }

    /**
     * @param class-string<MaintenanceEnableCommand|MaintenanceDisableCommand|MaintenanceStatusCommand> $class
     * @return array{
     *     name: string,
     *     summary: string,
     *     group: string,
     *     hidden: bool,
     *     arguments: list<array<string, mixed>>,
     *     options: list<array<string, mixed>>,
     *     scope: array{
     *         kind: 'project'|'target'|'console',
     *         targets: list<array{app: string}>,
     *         selector: string|null,
     *     },
     * }
     */
    private static function commandMeta(string $class): array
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
