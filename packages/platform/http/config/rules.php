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
 * Validation rules for the `http` configuration subtree.
 *
 * These rules intentionally keep the HTTP config strict:
 * - the file validates the `http` root subtree;
 * - every declared key is required, including disabled feature settings;
 * - unknown keys are rejected at every declared map level;
 * - reserved `@*` keys are rejected by the same strict-shape policy;
 * - `http.factory` must be exactly `external`, `nyholm`, `guzzlehttp`,
 *   `laminas`, or `slim`; `auto` and differently cased values are invalid;
 * - `http.middleware` contains exactly the nine canonical slot append lists;
 * - each middleware slot must be a list of non-empty, whitespace-free service
 *   id strings; class-string grammar and cross-slot duplicate checks remain
 *   owned by HttpMiddlewareStackBuilder;
 * - correlation, request-id, upstream request-id acceptance, tracing, metrics,
 *   access logging, maintenance, proxy, debug endpoints, context enrichment,
 *   host validation, security headers, HTTPS redirect, CORS, JSON parsing, and
 *   form parsing toggles must be actual booleans;
 * - all four method override policy flags must be actual booleans;
 * - all three content negotiation policy flags must be actual booleans;
 * - `http.maintenance.retry_after_default_seconds` must be an integer
 *   in 1..86400;
 * - `http.correlation.header_name` and `http.request_id.header_name` must be
 *   non-empty and whitespace-free;
 * - `http.request_id.max_length` must be an integer in 26..128;
 * - `http.proxy.trusted_proxies` and `http.hosts.allowed` must be lists of
 *   non-empty, whitespace-free strings;
 * - security-header directives must match their canonical allowed values;
 * - optional security-header values and HTTPS target authority must be strings;
 * - `http.https_redirect.status` must be exactly integer `307` or `308`;
 * - `http.https_redirect.allow_methods` must be a list of supported canonical
 *   uppercase HTTP method strings;
 * - `http.debug.allowlist` must be a list of non-empty, whitespace-free strings;
 * - `http.debug.token_sha256` must be a string;
 * - `http.debug.paths.enabled` must be a list restricted to the four canonical
 *   operations: headers, modules, config, and cache;
 * - `http.debug.config.allowlist` must be a list of non-empty, whitespace-free
 *   logical key-prefix strings;
 * - DebugGuard owns semantic IP, token digest, logical key grammar, uniqueness,
 *   and bounded-list validation independently of feature activation;
 * - HTTP-owned policies validate canonical header tokens, request identity
 *   semantics, IP/CIDR addresses, host syntax, entry lengths, bounded list
 *   limits, redirect method uniqueness, target authority semantics, and
 *   bounded optional security-header values;
 * - ConfigValidator supplies only existing declarative structural, type,
 *   allowed-value, and integer range rules;
 * - structural validation applies independently of feature enablement;
 * - semantic policy validation executes during policy construction;
 * - CORS semantic validation executes during CorsPolicy construction through
 *   the canonical HTTP container, so invalid policy configuration prevents
 *   successful HttpKernel resolution before the first HTTP UnitOfWork;
 * - SecurityHeadersPolicy is validated independently of enablement;
 * - HttpsRedirectPolicy validates its semantic configuration whenever resolved;
 *   selected HTTPS redirect or method override middleware resolves the policy
 *   before the first HTTP UnitOfWork. Disabled unselected redirect configuration
 *   does not require eager policy resolution solely for semantic validation
 *   when no selected middleware or explicitly resolved service requires it;
 * - `http.request.max_body_bytes` must be an integer in 1..16777216 and is
 *   shared by the JSON and URL-encoded form parsers;
 * - `http.request.json.max_depth` must be an integer in 1..512;
 * - `http.request.form.max_fields` must be an integer in 1..4096;
 * - `http.request.form.max_depth` must be an integer in 1..32;
 * - CORS structural validation covers required keys, strict booleans, list
 *   shapes, supported methods, and max-age bounds independently of enablement;
 * - CorsPolicy exclusively owns semantic origin and authority validation,
 *   header-token grammar, duplicate rejection, collection cardinality, and
 *   wildcard/credentials invariants;
 * - method override structural validation requires all seven keys, strict
 *   booleans, an allowed-method list restricted to PUT, PATCH, and DELETE,
 *   and non-empty, whitespace-free header and parameter names;
 * - MethodOverridePolicy exclusively owns semantic method uniqueness and
 *   header-name and parameter-name grammar and bounds;
 * - MethodOverridePolicy validates its semantic configuration whenever resolved;
 *   selected method override middleware resolves the policy before the first
 *   HTTP UnitOfWork. Disabled unselected method override configuration does
 *   not require eager policy resolution solely for semantic validation;
 * - content negotiation structural validation requires all six keys, strict
 *   booleans, a supported-format list and a default restricted to json and
 *   html, and a non-empty, whitespace-free query parameter name;
 * - ContentNegotiationPolicy exclusively owns semantic supported-list
 *   non-emptiness, uniqueness, default membership, and query parameter-name
 *   grammar validation;
 * - ContentNegotiationPolicy validates its semantic configuration whenever
 *   resolved; selected content negotiation middleware resolves the policy
 *   before the first HTTP UnitOfWork. Disabled unselected negotiation
 *   configuration does not require eager policy resolution solely for
 *   semantic validation;
 * - form configuration validation applies independently of parser enablement;
 * - form parser limits are declared in HTTP configuration and do not depend
 *   on PHP INI directives;
 * - no `http.middleware.auto.*`, implicit factory selection, implementation
 *   class-name, Composer installation, optional module activation, general
 *   application routing, or environment-specific disclosure override keys
 *   are declared.
 *
 * These rules contain only existing declarative ConfigValidator types and
 * constraints. They MUST NOT inspect installed PSR-7/17 packages, resolve
 * factory services, execute validators, or introduce another rules DSL.
 * Effective PSR-17 binding compatibility is checked at HTTP runtime readiness.
 *
 * The defaults file must return the subtree only:
 *
 *     config/http.php => ['factory' => 'external', 'middleware' => [...], ...]
 *
 * It must not return:
 *
 *     ['http' => [...]]
 */
return [
    'schemaVersion' => 1,
    'configRoot' => 'http',
    'additionalKeys' => false,
    'keys' => [
        'factory' => [
            'required' => true,
            'type' => 'string',
            'allowedValues' => [
                'external',
                'nyholm',
                'guzzlehttp',
                'laminas',
                'slim',
            ],
        ],
        'middleware' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'system_pre' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
                'system' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
                'system_post' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
                'app_pre' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
                'app' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
                'app_post' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
                'route_pre' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
                'route' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
                'route_post' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
            ],
        ],
        'correlation' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'enabled' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'header_name' => [
                    'required' => true,
                    'type' => 'non-empty-string-no-ws',
                ],
            ],
        ],
        'request_id' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'enabled' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'header_name' => [
                    'required' => true,
                    'type' => 'non-empty-string-no-ws',
                ],
                'accept_from_upstream' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'max_length' => [
                    'required' => true,
                    'type' => 'int',
                    'min' => 26,
                    'max' => 128,
                ],
            ],
        ],
        'tracing' => [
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
        'access_log' => [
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
        'maintenance' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'enabled' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'retry_after_default_seconds' => [
                    'required' => true,
                    'type' => 'int',
                    'min' => 1,
                    'max' => 86400,
                ],
            ],
        ],
        'proxy' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'enabled' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'trusted_proxies' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
            ],
        ],
        'debug' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'endpoints' => [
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
                'allowlist' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
                'token_sha256' => [
                    'required' => true,
                    'type' => 'string',
                ],
                'paths' => [
                    'required' => true,
                    'type' => 'map',
                    'additionalKeys' => false,
                    'keys' => [
                        'enabled' => [
                            'required' => true,
                            'type' => 'list',
                            'items' => [
                                'type' => 'string',
                                'allowedValues' => [
                                    'headers',
                                    'modules',
                                    'config',
                                    'cache',
                                ],
                            ],
                        ],
                    ],
                ],
                'config' => [
                    'required' => true,
                    'type' => 'map',
                    'additionalKeys' => false,
                    'keys' => [
                        'allowlist' => [
                            'required' => true,
                            'type' => 'list',
                            'items' => [
                                'type' => 'non-empty-string-no-ws',
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'context' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'enrich' => [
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
        ],
        'hosts' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'enabled' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'allowed' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
            ],
        ],
        'security_headers' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'enabled' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'x_content_type_options' => [
                    'required' => true,
                    'type' => 'string',
                    'allowedValues' => [
                        'nosniff',
                    ],
                ],
                'x_frame_options' => [
                    'required' => true,
                    'type' => 'string',
                    'allowedValues' => [
                        'deny',
                        'sameorigin',
                    ],
                ],
                'referrer_policy' => [
                    'required' => true,
                    'type' => 'string',
                    'allowedValues' => [
                        'no-referrer',
                        'no-referrer-when-downgrade',
                        'origin',
                        'origin-when-cross-origin',
                        'same-origin',
                        'strict-origin',
                        'strict-origin-when-cross-origin',
                        'unsafe-url',
                    ],
                ],
                'permissions_policy' => [
                    'required' => true,
                    'type' => 'string',
                ],
                'csp' => [
                    'required' => true,
                    'type' => 'string',
                ],
            ],
        ],
        'https_redirect' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'enabled' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'status' => [
                    'required' => true,
                    'type' => 'int',
                    'allowedValues' => [
                        307,
                        308,
                    ],
                ],
                'allow_methods' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'string',
                        'allowedValues' => [
                            'GET',
                            'HEAD',
                            'POST',
                            'PUT',
                            'PATCH',
                            'DELETE',
                            'OPTIONS',
                        ],
                    ],
                ],
                'target_authority' => [
                    'required' => true,
                    'type' => 'string',
                ],
            ],
        ],
        'cors' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'enabled' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'allowed_origins' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
                'allowed_methods' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'string',
                        'allowedValues' => [
                            'GET',
                            'HEAD',
                            'POST',
                            'PUT',
                            'PATCH',
                            'DELETE',
                            'OPTIONS',
                        ],
                    ],
                ],
                'allowed_headers' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
                'exposed_headers' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'non-empty-string-no-ws',
                    ],
                ],
                'allow_credentials' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'max_age' => [
                    'required' => true,
                    'type' => 'int',
                    'min' => 0,
                    'max' => 86400,
                ],
            ],
        ],
        'method_override' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'enabled' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'allow_from_headers' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'allow_from_query' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'only_if_original_post' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'allowed_methods' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'string',
                        'allowedValues' => [
                            'PUT',
                            'PATCH',
                            'DELETE',
                        ],
                    ],
                ],
                'param_name' => [
                    'required' => true,
                    'type' => 'non-empty-string-no-ws',
                ],
                'header_name' => [
                    'required' => true,
                    'type' => 'non-empty-string-no-ws',
                ],
            ],
        ],
        'negotiation' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'enabled' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'supported' => [
                    'required' => true,
                    'type' => 'list',
                    'items' => [
                        'type' => 'string',
                        'allowedValues' => [
                            'json',
                            'html',
                        ],
                    ],
                ],
                'default' => [
                    'required' => true,
                    'type' => 'string',
                    'allowedValues' => [
                        'json',
                        'html',
                    ],
                ],
                'allow_query_param' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'query_param_name' => [
                    'required' => true,
                    'type' => 'non-empty-string-no-ws',
                ],
                'strict_accept' => [
                    'required' => true,
                    'type' => 'bool',
                ],
            ],
        ],
        'request' => [
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'max_body_bytes' => [
                    'required' => true,
                    'type' => 'int',
                    'min' => 1,
                    'max' => 16777216,
                ],
                'json' => [
                    'required' => true,
                    'type' => 'map',
                    'additionalKeys' => false,
                    'keys' => [
                        'enabled' => [
                            'required' => true,
                            'type' => 'bool',
                        ],
                        'max_depth' => [
                            'required' => true,
                            'type' => 'int',
                            'min' => 1,
                            'max' => 512,
                        ],
                    ],
                ],
                'form' => [
                    'required' => true,
                    'type' => 'map',
                    'additionalKeys' => false,
                    'keys' => [
                        'enabled' => [
                            'required' => true,
                            'type' => 'bool',
                        ],
                        'max_fields' => [
                            'required' => true,
                            'type' => 'int',
                            'min' => 1,
                            'max' => 4096,
                        ],
                        'max_depth' => [
                            'required' => true,
                            'type' => 'int',
                            'min' => 1,
                            'max' => 32,
                        ],
                    ],
                ],
            ],
        ],
    ],
];
