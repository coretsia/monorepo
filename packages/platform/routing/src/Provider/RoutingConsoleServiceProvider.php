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

namespace Coretsia\Platform\Routing\Provider;

use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Routing\Console\RoutesCommandTargetResolver;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Coretsia\Platform\Routing\Console\RoutesValidateCommand;

/**
 * Declarative target-aware Routing command contribution.
 *
 * Kernel owns contribution admission and destination source-host composition.
 * Only command-side dependencies are registered here; route compilation and
 * artifact publication remain in the explicitly selected target's owner graph.
 *
 * @internal
 */
final class RoutingConsoleServiceProvider implements ContainerDefinitionProviderInterface
{
    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        $definitions
            ->requireService(RuntimePathContext::class)
            ->requireService(RuntimeDiagnosticsInput::class)
            ->requireService(ModulePlan::class)
            ->classMethodFactory(
                RoutesCommandTargetResolver::class,
                RoutingServiceFactory::class,
                'commandTargetResolver',
                [
                    ContainerValueReference::service(RuntimePathContext::class),
                    ContainerValueReference::service(RuntimeDiagnosticsInput::class),
                    ContainerValueReference::service(ModulePlan::class),
                ],
            )
            ->classMethodFactory(
                RoutesCompileCommand::class,
                RoutingServiceFactory::class,
                'compileCommand',
                [ContainerValueReference::service(RoutesCommandTargetResolver::class)],
            )
            ->classMethodFactory(
                RoutesValidateCommand::class,
                RoutingServiceFactory::class,
                'validateCommand',
                [ContainerValueReference::service(RoutesCommandTargetResolver::class)],
            );

        foreach (
            [
                RoutesCompileCommand::class,
                RoutesValidateCommand::class,
            ] as $commandClass
        ) {
            $definitions->tag(
                ReservedTags::CLI_COMMAND,
                $commandClass,
                priority: 0,
                meta: self::commandMeta($commandClass),
            );
        }
    }

    /**
     * @param class-string<RoutesCompileCommand|RoutesValidateCommand> $class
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
