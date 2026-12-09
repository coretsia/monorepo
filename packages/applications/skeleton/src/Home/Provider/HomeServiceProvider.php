<?php

declare(strict_types=1);

/*
 * Coretsia Skeleton
 *
 * Project: Coretsia Skeleton
 * Authors: Vladyslav Mudrichenko and contributors
 * Copyright (c) 2026 Vladyslav Mudrichenko
 *
 * SPDX-FileCopyrightText: 2026 Vladyslav Mudrichenko
 * SPDX-License-Identifier: Apache-2.0
 *
 * For contributors list, see git history.
 * See LICENSE and NOTICE in the project root for full license information.
 */

namespace App\Home\Provider;

use App\Home\Http\Action\HomeAction;
use App\Home\Routing\HomeRouteProvider;
use Coretsia\Contracts\Runtime\AppTargetProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Tag\ReservedTags;

/**
 * Application-owned composition root for the explicitly declared targets.
 *
 * Definitions declare actual service dependencies and reserved tag membership.
 * Kernel owns provider ordering and graph validation; runtime module selection
 * remains independent of application composition.
 */
final class HomeServiceProvider implements ContainerDefinitionProviderInterface
{
    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        $definitions
            ->requireService(AppTargetProviderInterface::class)
            ->classService(
                id: HomeAction::ID,
                class: HomeAction::class,
                arguments: [ContainerValueReference::service(AppTargetProviderInterface::class)],
                shared: true,
            )
            ->tag(
                tag: ReservedTags::HTTP_APP_ACTION,
                serviceId: HomeAction::ID,
                priority: 0,
                meta: [],
            )
            ->classService(
                id: HomeRouteProvider::class,
                class: HomeRouteProvider::class,
                shared: true,
            )
            ->tag(
                tag: ReservedTags::ROUTING_ROUTE_PROVIDER,
                serviceId: HomeRouteProvider::class,
                priority: 0,
                meta: [],
            );
    }
}
