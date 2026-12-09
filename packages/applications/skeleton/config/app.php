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
 * Application-owned Bootstrap Phase A configuration.
 *
 * The active targets define project-wide DependencySync installation intent.
 * The micro preset and target-local module overrides select runtime modules.
 * Console retains CLI and Routing command owners and includes platform.http
 * for its maintenance commands, while excluding HttpApp dispatch and Problem
 * Details HTTP response handling.
 */
return [
    'appEnv' => 'local',
    'activeTargets' => [
        'api',
        'console',
        'web',
    ],
    'preset' => 'micro',
    'moduleOverrides' => [
        'console' => [
            'exclude' => [
                'platform.http-app',
                'platform.problem-details',
            ],
        ],
    ],
    'debug' => false,

    /*
     * Base application-relative directory for compiled artifacts.
     * Kernel appends the selected application target to this path.
     * Artifact preparation and configured HTTP startup use the same effective
     * artifact cache location and require consistent Bootstrap Phase A inputs.
     * When changing the effective cache directory, explicitly prepare the
     * artifacts for each affected target again.
     */
    'artifactsCacheDir' => 'var/cache',
];
