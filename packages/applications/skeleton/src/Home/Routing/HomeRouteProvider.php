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

namespace App\Home\Routing;

use App\Home\Http\Action\HomeAction;
use Coretsia\Contracts\Routing\RouteDefinition;
use Coretsia\Contracts\Routing\RouteProviderInterface;

/**
 * Declares the shipped application routes for the selected target.
 *
 * Routing owns declaration validation, compilation, and matching. Handler
 * identities directly reference application-owned admitted action services.
 */
final class HomeRouteProvider implements RouteProviderInterface
{
    public function id(): string
    {
        return 'app.home.routes';
    }

    /** @return list<RouteDefinition> */
    public function routes(): array
    {
        return [
            new RouteDefinition(
                name: 'home',
                methods: ['GET'],
                pathTemplate: '/',
                handler: HomeAction::ID,
            ),
        ];
    }
}
