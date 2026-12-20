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

/**
 * Validation rules for the `problem_details` configuration subtree.
 *
 * These rules intentionally keep the Problem Details config strict:
 * - the file validates the `problem_details` root subtree;
 * - schemaVersion is fixed to `1`;
 * - every declared key is required, including disabled feature settings;
 * - unknown keys are rejected at every declared map level;
 * - reserved `@*` keys are rejected by the same strict-shape policy;
 * - `problem_details.renderers` must be a map containing only `enabled`;
 * - `problem_details.renderers.enabled` must be a map containing only
 *   `json` and `html`;
 * - `problem_details.renderers.enabled.json` must be a boolean;
 * - `problem_details.renderers.enabled.html` must be a boolean;
 * - all four combinations of the renderer enablement flags are valid;
 * - disabling both ordinary renderers selects status-only error responses
 *   without disabling canonical error handling;
 * - renderer enablement does not control the fixed emergency JSON response;
 * - `problem_details.metrics` must be a map containing only `enabled`;
 * - `problem_details.metrics.enabled` must be a boolean;
 * - metric enablement controls only the owner-specific error-render counter;
 * - runtime module selection and middleware registration are not configurable
 *   through these rules;
 * - configurable HTML templates, public titles, public details, debug output,
 *   stack traces, renderer class names, emergency-response overrides, and
 *   redaction overrides are intentionally not declared.
 *
 * The defaults file must return the subtree only:
 *
 *     config/problem_details.php => ['renderers' => [...], 'metrics' => [...]]
 *
 * It must not return:
 *
 *     ['problem_details' => [...]]
 */
return [
    'schemaVersion' => 1,
    'configRoot' => 'problem_details',
    'additionalKeys' => false,
    'keys' => [
        'renderers' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'enabled' => [
                    'required' => true,
                    'type' => 'map',
                    'additionalKeys' => false,
                    'keys' => [
                        'json' => [
                            'required' => true,
                            'type' => 'bool',
                        ],
                        'html' => [
                            'required' => true,
                            'type' => 'bool',
                        ],
                    ],
                ],
            ],
        ],
        'metrics' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'enabled' => [
                    'required' => true,
                    'type' => 'bool',
                ],
            ],
        ],
    ],
];
