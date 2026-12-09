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

use App\Bootstrap\HttpFrontController;

$applicationRoot = \dirname(__DIR__, 3);

require_once $applicationRoot . '/bootstrap/HttpFrontController.php';

HttpFrontController::run(
    applicationRoot: $applicationRoot,
    target: 'web',
);
