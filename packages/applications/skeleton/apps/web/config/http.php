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
 * Web target-local HTTP configuration overrides.
 *
 * This file returns the `http` configuration subtree only. It explicitly
 * selects the application-owned Nyholm PSR-7/17 implementation through the
 * canonical HTTP factory selection and enables URL-encoded form parsing
 * for the Web target. All other HTTP defaults, including request-body and
 * form-parser limits, remain owned by the HTTP package.
 */
return [
    'factory' => 'nyholm',
    'request' => [
        'form' => [
            'enabled' => true,
        ],
    ],
];
