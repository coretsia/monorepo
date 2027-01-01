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

return [
    'schemaVersion' => 1,
    'name' => 'enterprise',
    'description' => 'Enterprise web application mode.',
    'required' => [
        'core.foundation',
        'core.kernel',
    ],
    'modules' => [
        'platform.logging',
        'platform.metrics',
        'platform.tracing',
    ],
    'targetModules' => [
        'api' => [
            'platform.http',
            'platform.http-app',
            'platform.problem-details',
            'platform.routing',
        ],
        'console' => [],
        'web' => [
            'platform.http',
            'platform.http-app',
            'platform.problem-details',
            'platform.routing',
        ],
        'worker' => [
            'platform.worker',
        ],
    ],
    'featureBundles' => [
        'observability' => 'minimal',
    ],
    'metadata' => [],
];
