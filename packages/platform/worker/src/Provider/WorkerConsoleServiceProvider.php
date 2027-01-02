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

namespace Coretsia\Platform\Worker\Provider;

use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Worker\Console\WorkerCommandTargetResolver;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Internal\WorkerCommandTargetResolverInterface;

/**
 * Declarative fixed-target Worker startup command contribution.
 *
 * Kernel owns contribution admission and Worker source-host composition.
 * Only the command and its target resolver are registered here; startup
 * services remain in the admitted Worker application's runtime graph.
 *
 * @internal
 */
final class WorkerConsoleServiceProvider implements ContainerDefinitionProviderInterface
{
    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        $definitions
            ->requireService(RuntimePathContext::class)
            ->classMethodFactory(
                WorkerCommandTargetResolver::class,
                WorkerServiceFactory::class,
                'workerCommandTargetResolver',
                [ContainerValueReference::service(RuntimePathContext::class)],
            )
            ->alias(
                WorkerCommandTargetResolverInterface::class,
                WorkerCommandTargetResolver::class,
            )
            ->classService(
                WorkerStartCommand::class,
                WorkerStartCommand::class,
                [ContainerValueReference::service(WorkerCommandTargetResolverInterface::class)],
            )
            ->tag(
                ReservedTags::CLI_COMMAND,
                WorkerStartCommand::class,
                priority: 0,
                meta: self::commandMeta(WorkerStartCommand::class),
            );
    }

    /**
     * @param class-string<WorkerStartCommand> $class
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
