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

/**
 * Console target-local CLI configuration overrides.
 *
 * This file returns the `cli` configuration subtree only. The application
 * owns both preparation workflows; their explicit step options select the
 * Web or API target independently of the Console configuration owner.
 *
 * Steps execute through the existing CLI workflow and command lifecycle in
 * the declared order. Dependency synchronization remains a separate explicit
 * operation, and no workflow is executed during HTTP runtime bootstrap.
 * Application owners may update or remove these definitions when changing
 * the available command-owning runtime modules.
 */
return [
    'workflows' => [
        'definitions' => [
            'prepare-web' => [
                'summary' => 'Prepare the web target.',
                'steps' => [
                    [
                        'command' => 'config:compile',
                        'arguments' => [],
                        'options' => ['target' => 'web'],
                    ],
                    [
                        'command' => 'routes:validate',
                        'arguments' => [],
                        'options' => ['app' => 'web'],
                    ],
                    [
                        'command' => 'routes:compile',
                        'arguments' => [],
                        'options' => ['app' => 'web'],
                    ],
                    [
                        'command' => 'cache:verify',
                        'arguments' => [],
                        'options' => ['target' => 'web'],
                    ],
                ],
            ],
            'prepare-api' => [
                'summary' => 'Prepare the api target.',
                'steps' => [
                    [
                        'command' => 'config:compile',
                        'arguments' => [],
                        'options' => ['target' => 'api'],
                    ],
                    [
                        'command' => 'routes:validate',
                        'arguments' => [],
                        'options' => ['app' => 'api'],
                    ],
                    [
                        'command' => 'routes:compile',
                        'arguments' => [],
                        'options' => ['app' => 'api'],
                    ],
                    [
                        'command' => 'cache:verify',
                        'arguments' => [],
                        'options' => ['target' => 'api'],
                    ],
                ],
            ],
        ],
    ],
];
