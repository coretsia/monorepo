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
 * Problem Details runtime defaults.
 *
 * This file returns the `problem_details` configuration subtree only.
 * It MUST NOT wrap values in a repeated root key such as:
 *
 *     return ['problem_details' => [...]];
 *
 * Runtime code reads these values from the merged global configuration under
 * `problem_details.*`.
 *
 * Baseline invariants:
 * - runtime module selection and middleware registration are independent
 *   of renderer and metric configuration;
 * - ordinary JSON and HTML error renderers are independently configurable;
 * - both ordinary renderers are enabled by default;
 * - disabling both ordinary renderers selects status-only error responses;
 * - canonical error normalization, redaction, reporting eligibility, and
 *   HTTP status adaptation remain independent of renderer enablement;
 * - the fixed emergency JSON 500 response cannot be disabled through config;
 * - public error representations remain deterministic and safe by construction;
 * - HTML structure, public titles, and disclosure policy are not configurable;
 * - error-render metrics are optional and disabled by default;
 * - defaults contain no environment reads, runtime service references,
 *   or invocation-local state;
 * - keys beginning with `@` are reserved and rejected by config rules.
 */
return [
    /*
     * Ordinary public error representation availability.
     *
     * JSON and HTML renderers are independently configurable.
     *
     * When both renderers are enabled, the canonical response-format context
     * preference takes precedence over bounded Accept evaluation.
     * When only one renderer is enabled, that renderer is selected without
     * reading the response-format context or Accept header.
     * When both renderers are disabled, an ordinary status-only error
     * response is constructed without invoking either renderer.
     *
     * These settings do not disable canonical error handling, reporting
     * eligibility, status adaptation, or the fixed emergency JSON response.
     */
    'renderers' => [
        /*
         * Independent ordinary renderer enablement.
         *
         * All four combinations of the two boolean flags are supported.
         * These flags control renderer availability and invocation only.
         */
        'enabled' => [
            /*
             * Enable ordinary RFC 9457 JSON error rendering.
             *
             * When false, JSON is unavailable for ordinary error responses.
             * The fixed emergency JSON 500 representation remains available
             * independently of this setting.
             */
            'json' => true,

            /*
             * Enable ordinary HTML error rendering.
             *
             * When true, the fixed deterministic HTML error-page renderer
             * is available for selection.
             * When false, HTML cannot be selected through the canonical
             * response-format context preference or Accept evaluation.
             *
             * This setting does not enable public diagnostics, configurable
             * HTML templates, or environment-specific disclosure.
             */
            'html' => true,
        ],
    ],

    /*
     * Optional error-render metrics.
     *
     * These settings control only metrics owned by platform/problem-details.
     * They do not control canonical error reporting, HTTP request lifecycle
     * observations, or content negotiation metrics.
     */
    'metrics' => [
        /*
         * Enable the http.error_render_total counter.
         *
         * When true, an increment is attempted after successful construction
         * of an ordinary JSON or HTML error response.
         * The counter records the actual HTTP error status and rendered
         * representation using the canonical status and outcome labels.
         *
         * Ordinary status-only responses, fixed emergency responses,
         * successful downstream pass-through, and failed transport
         * construction do not emit this metric.
         *
         * Meter failures must not invalidate an already constructed response.
         * Disabling this metric does not disable any renderer.
         */
        'enabled' => false,
    ],
];
