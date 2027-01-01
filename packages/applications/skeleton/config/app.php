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
 * Configured activeTargets define project membership for dependency
 * synchronization and target admission. Bootstrap Phase A retains its
 * existing source precedence. BootstrapSourceSnapshot::effectiveProjectTargets()
 * derives effective membership, including the mandatory Console source host,
 * without changing configured activeTargets. Runtime AppTarget selection
 * remains explicit.
 *
 * The target-aware micro preset selects runtime modules together with
 * optional application-owned moduleOverrides.console.include/exclude.
 * An absent override means no local override. Command contributions do not
 * require their owning runtime modules to be enabled in Console.
 *
 * For a Console-only application, set activeTargets to ['console'] and retain
 * the other defaults below, without HTTP-related module overrides.
 * The minimal micro Console runtime enables only core.foundation, core.kernel,
 * platform.cli, platform.errors, platform.logging, and platform.redaction.
 */
return [
    'appEnv' => 'local',
    'activeTargets' => [
        'api',
        'console',
        'web',
    ],
    'preset' => 'micro',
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
