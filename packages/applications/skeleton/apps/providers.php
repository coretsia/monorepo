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

use App\Home\Provider\HomeServiceProvider;
use Coretsia\Kernel\Boot\AppTarget;

/**
 * Application-owned container definition provider declarations.
 *
 * Each canonical AppTarget value selects an ordered list of application-owned
 * providers. Kernel consumes only the selected target's providers after the
 * enabled runtime module providers, preserving the exact declared order.
 *
 * Application owners may add, remove, or reorder providers and declare the
 * same provider independently for multiple targets. An omitted target or an
 * empty list contributes no application providers and does not disable the
 * target itself.
 *
 * This declaration owns application composition only. Runtime module selection,
 * dependency closure, and Composer installation remain independent.
 */
return [
    AppTarget::Web->value => [
        HomeServiceProvider::class,
    ],
    AppTarget::Api->value => [
        HomeServiceProvider::class,
    ],
];
