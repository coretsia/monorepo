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

namespace App\Bootstrap;

/**
 * Fixed emergency presentation for failures outside a usable HTTP runtime.
 *
 * This responder requires neither Composer nor PSR implementations. The caller
 * owns failure classification and must supply the transport commitment outcome.
 * No Throwable or arbitrary diagnostic text is accepted.
 */
final class StartupFailureResponder
{
    public const string REASON_AUTOLOAD_UNAVAILABLE = 'http-autoload-unavailable';
    public const string REASON_BOOTSTRAP_INVALID = 'http-bootstrap-invalid';
    public const string REASON_ARTIFACT_RUNTIME_UNAVAILABLE = 'http-artifact-runtime-unavailable';
    public const string REASON_RUNTIME_DRIVER_INVALID = 'http-runtime-driver-invalid';
    public const string REASON_MODULE_NOT_ENABLED = 'http-runtime-module-not-enabled';
    public const string REASON_ROUTING_READINESS_INVALID = 'http-routing-artifact-readiness-invalid';
    public const string REASON_ROUTING_READINESS_UNAVAILABLE = 'http-routing-artifact-readiness-unavailable';
    public const string REASON_FACTORY_IMPLEMENTATION_UNAVAILABLE = 'http-factory-implementation-unavailable';
    public const string REASON_FACTORY_CONTRACT_INVALID = 'http-factory-contract-invalid';
    public const string REASON_FACTORY_SELECTION_MISMATCH = 'http-factory-selection-mismatch';
    public const string REASON_TRANSPORT_NOT_READY = 'http-transport-not-ready';
    public const string REASON_INVALID_REQUEST = 'http-transport-request-invalid';
    public const string REASON_INFRASTRUCTURE_FAILURE = 'http-infrastructure-failure';

    /** @var array<string, string> */
    private const array FACTORY_INSTALL_COMMANDS = [
        'nyholm' => 'composer require nyholm/psr7',
        'guzzlehttp' => 'composer require guzzlehttp/psr7',
        'laminas' => 'composer require laminas/laminas-diactoros',
        'slim' => 'composer require slim/psr7',
    ];

    private function __construct()
    {
    }

    /**
     * Emits at most one emergency response. The caller supplies committed=true
     * after irreversible native publication, even if headers_sent() is false.
     */
    public static function emit(
        string $target,
        string $reason,
        string $requestMethod,
        ?string $selection,
        bool $committed,
    ): void {
        if ($committed || self::outputCommitted()) {
            return;
        }

        $workflow = match ($target) {
            'web' => 'php coretsia workflow:run prepare-web',
            'api' => 'php coretsia workflow:run prepare-api',
            default => throw new \InvalidArgumentException('startup-failure-target-invalid'),
        };
        $failure = self::failure($reason, $selection, $workflow);
        $status = $failure['status'];
        $body = $target === 'web'
            ? self::html($failure)
            : \json_encode($failure, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE) . "\n";
        $contentType = $target === 'web' ? 'text/html; charset=utf-8' : 'application/json';

        // Recheck before touching provisional native response headers.
        if (self::outputCommitted()) {
            return;
        }

        \header_remove();
        \http_response_code($status);
        \header('Cache-Control: no-store', true, $status);
        \header('Content-Type: ' . $contentType, true, $status);
        \header('Content-Length: ' . \strlen($body), true, $status);

        if ($requestMethod !== 'HEAD') {
            echo $body;
        }
    }

    /**
     * @return array{status: int, reason: string, heading: string, description: string, selection: string|null, guidance: list<string>}
     */
    private static function failure(string $reason, ?string $selection, string $workflow): array
    {
        $factoryFailure = \in_array($reason, [
            self::REASON_FACTORY_IMPLEMENTATION_UNAVAILABLE,
            self::REASON_FACTORY_CONTRACT_INVALID,
            self::REASON_FACTORY_SELECTION_MISMATCH,
        ], true);

        if ($factoryFailure) {
            if (
                $selection === null
                || ($selection !== 'external' && !isset(self::FACTORY_INSTALL_COMMANDS[$selection]))
            ) {
                throw new \InvalidArgumentException('startup-failure-selection-invalid');
            }

            if ($reason === self::REASON_FACTORY_IMPLEMENTATION_UNAVAILABLE && $selection === 'external') {
                throw new \InvalidArgumentException('startup-failure-selection-invalid');
            }
        } elseif ($selection !== null) {
            throw new \InvalidArgumentException('startup-failure-selection-invalid');
        }

        $preparation = [
            'Complete the documented runtime module selection and dependency synchronization requirements.',
            'Prepare the affected target: ' . $workflow,
        ];

        [$status, $heading, $description, $guidance] = match ($reason) {
            self::REASON_AUTOLOAD_UNAVAILABLE => [
                503,
                'Application dependencies unavailable',
                'The consumer Composer autoloader is unavailable.',
                ['Install the consumer dependencies: composer install', ...$preparation],
            ],
            self::REASON_BOOTSTRAP_INVALID => [
                503,
                'Application bootstrap configuration invalid',
                'The application could not resolve its startup configuration.',
                [
                    'Correct the effective Bootstrap Phase A configuration.',
                    'Prepare the affected target: ' . $workflow,
                ],
            ],
            self::REASON_ARTIFACT_RUNTIME_UNAVAILABLE => [
                503,
                'HTTP runtime preparation required',
                'The application could not establish a usable prepared runtime for the selected target.',
                [
                    'Complete the documented factory installation and configuration prerequisites for the selected target.',
                    ...$preparation,
                ],
            ],
            self::REASON_RUNTIME_DRIVER_INVALID => [
                503,
                'HTTP runtime driver unavailable',
                'The configured runtime driver does not permit this standalone classic SAPI entrypoint.',
                ['Correct the effective kernel.runtime.http_driver selection for classic SAPI.', ...$preparation],
            ],
            self::REASON_MODULE_NOT_ENABLED => [
                503,
                'HTTP runtime module not enabled',
                'The prepared application target does not enable the required HTTP runtime module.',
                $preparation,
            ],
            self::REASON_ROUTING_READINESS_INVALID,
            self::REASON_ROUTING_READINESS_UNAVAILABLE => [
                503,
                'Routing runtime preparation required',
                'The selected Routing runtime could not establish artifact readiness.',
                $preparation,
            ],
            self::REASON_FACTORY_IMPLEMENTATION_UNAVAILABLE => [
                503,
                'HTTP factory implementation unavailable',
                'The selected concrete PSR-7/17 implementation is unavailable: ' . $selection . '.',
                self::installationGuidance($selection, $workflow),
            ],
            self::REASON_FACTORY_CONTRACT_INVALID,
            self::REASON_FACTORY_SELECTION_MISMATCH => [
                503,
                'HTTP factory bindings invalid',
                $selection === 'external'
                    ? 'External mode requires explicit application-owned factory bindings.'
                    : 'The effective factory bindings do not satisfy the configured selection: ' . $selection . '.',
                $selection === 'external'
                    ? [
                    'Provide compatible ResponseFactoryInterface, StreamFactoryInterface, ServerRequestFactoryInterface, and UriFactoryInterface bindings.',
                    'Correct the application-owned DI bindings for the affected targets.',
                    'Prepare the affected target: ' . $workflow,
                ]
                    : [
                    'Correct the target-local http.factory configuration or application-owned DI bindings.',
                    'Prepare the affected target: ' . $workflow,
                ],
            ],
            self::REASON_TRANSPORT_NOT_READY => [
                503,
                'HTTP transport not ready',
                'The classic SAPI transport is not ready for request execution.',
                ['Configure the PHP HTTP entrypoint with enable_post_data_reading=0 before accepting requests.'],
            ],
            self::REASON_INVALID_REQUEST => [
                400,
                'Invalid HTTP request',
                'The request cannot be admitted by the classic SAPI transport.',
                [],
            ],
            self::REASON_INFRASTRUCTURE_FAILURE => [
                500,
                'Application execution unavailable',
                'The application could not return a usable response.',
                [],
            ],
            default => throw new \InvalidArgumentException('startup-failure-reason-invalid'),
        };

        return [
            'status' => $status,
            'reason' => $reason,
            'heading' => $heading,
            'description' => $description,
            'selection' => $selection,
            'guidance' => $guidance,
        ];
    }

    /** @return list<string> */
    private static function installationGuidance(string $selection, string $workflow): array
    {
        $guidance = [
            'The shipped Skeleton initially requires Nyholm. The consumer owns this dependency and may replace it; Framework and HTTP runtime packages do not install a concrete implementation.',
            'Install the selected implementation: ' . self::FACTORY_INSTALL_COMMANDS[$selection],
            'Configure the matching target-local http.factory value: ' . $selection . '.',
            'The following commands are alternative implementation choices, not a list of packages to install together:',
        ];

        foreach (self::FACTORY_INSTALL_COMMANDS as $alternative => $command) {
            $guidance[] = $command . ' (http.factory = ' . $alternative . ')';
        }

        $guidance[] = 'To replace the implementation, install the replacement, configure all affected targets, remove the previous dependency when no longer required, and rebuild affected runtime artifacts.';
        $guidance[] = 'After correcting the dependency and configuration and satisfying the documented dependency synchronization prerequisites, prepare the affected target: ' . $workflow;

        return $guidance;
    }

    /**
     * @param array{status: int, reason: string, heading: string, description: string, selection: string|null, guidance: list<string>} $failure
     */
    private static function html(array $failure): string
    {
        $heading = self::escape($failure['heading']);
        $description = self::escape($failure['description']);
        $guidance = '';

        if ($failure['guidance'] !== []) {
            $items = [];

            foreach ($failure['guidance'] as $instruction) {
                $items[] = '            <li>' . self::escape($instruction) . '</li>';
            }

            $guidance = "\n    <section aria-labelledby=\"next-steps\">\n"
                . "        <h2 id=\"next-steps\">Next steps</h2>\n"
                . "        <ul>\n"
                . \implode("\n", $items)
                . "\n        </ul>\n    </section>";
        }

        $status = match ($failure['status']) {
            400 => '400 Bad Request',
            500 => '500 Internal Server Error',
            503 => '503 Service Unavailable',
            default => throw new \InvalidArgumentException('startup-failure-status-invalid'),
        };

        return <<<HTML
            <!DOCTYPE html>
            <html lang="en">
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <meta name="color-scheme" content="light dark">
                <title>{$heading}</title>
                <style>
                    :root {
                        color-scheme: light dark;

                        --canvas: #F8F8F8;
                        --surface: #FFFFFF;
                        --text-primary: #31353E;
                        --text-secondary: #4D5159;
                        --border: #E0E2E6;
                        --accent: #E41E29;
                        --accent-text: #BE1828;

                        --font-sans: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
                        --font-mono: ui-monospace, SFMono-Regular, Consolas, "Liberation Mono", monospace;

                        --content-width: 80rem;
                        --page-gutter: clamp(1.25rem, 5vw, 4rem);
                    }

                    @media (prefers-color-scheme: dark) {
                        :root {
                            --canvas: #0F1115;
                            --surface: #171A20;
                            --text-primary: #D7DCE5;
                            --text-secondary: #C3CAD5;
                            --border: #343942;
                            --accent-text: #FF626B;
                        }
                    }

                    *,
                    *::before,
                    *::after {
                        box-sizing: border-box;
                    }

                    body {
                        display: flex;
                        flex-direction: column;
                        min-height: 100svh;
                        margin: 0;
                        background: var(--canvas);
                        color: var(--text-primary);
                        font: 1rem/1.6 var(--font-sans);
                        -webkit-font-smoothing: antialiased;
                    }

                    h1,
                    h2,
                    p,
                    ul {
                        margin: 0;
                    }

                    a {
                        color: inherit;
                        text-decoration: none;
                    }

                    a:hover {
                        color: var(--accent-text);
                    }

                    a:focus-visible {
                        outline: 2px solid var(--accent-text);
                        outline-offset: 4px;
                        border-radius: 0.125rem;
                    }

                    ::selection {
                        background: var(--accent);
                        color: #FFFFFF;
                    }

                    .container {
                        width: 100%;
                        max-width: calc(var(--content-width) + var(--page-gutter) * 2);
                        margin-inline: auto;
                        padding-inline: var(--page-gutter);
                    }

                    /* Header */

                    .site-header {
                        background: var(--surface);
                        border-top: 3px solid var(--accent);
                        border-bottom: 1px solid var(--border);
                    }

                    .header-inner {
                        display: flex;
                        align-items: center;
                        min-height: 4.75rem;
                        padding-block: 1rem;
                    }

                    .brand {
                        font-size: 1.25rem;
                        font-weight: 700;
                        line-height: 1.2;
                        letter-spacing: -0.035em;
                    }

                    /* Main content */

                    main {
                        display: flex;
                        flex: 1;
                        flex-direction: column;
                        justify-content: center;
                        padding-block: clamp(2rem, 4svh, 4rem);
                        overflow-wrap: anywhere;
                    }

                    .hero {
                        padding-block: 0 clamp(2rem, 4svh, 3rem);
                    }

                    .eyebrow {
                        margin-bottom: 1.5rem;
                        color: var(--accent-text);
                        font: 600 0.8125rem/1.5 var(--font-mono);
                        letter-spacing: 0.12em;
                        text-transform: uppercase;
                    }

                    h1 {
                        max-width: 64rem;
                        margin-bottom: 1.5rem;
                        font-size: clamp(2.25rem, 5vw, 3.75rem);
                        font-weight: 700;
                        line-height: 1.15;
                        letter-spacing: -0.045em;
                    }

                    .description {
                        max-width: 56rem;
                        color: var(--text-secondary);
                        font-size: clamp(1.0625rem, 2vw, 1.375rem);
                        line-height: 1.7;
                    }

                    /* Recovery guidance */

                    main section {
                        padding-top: clamp(1.25rem, 3svh, 2rem);
                        border-top: 1px solid var(--border);
                    }

                    main section h2 {
                        margin-bottom: 1.5rem;
                        font-size: 1.125rem;
                        font-weight: 600;
                        line-height: 1.4;
                        letter-spacing: -0.015em;
                    }

                    main section ul {
                        padding-block: clamp(1.25rem, 3vw, 2rem);
                        padding-inline: clamp(2rem, 4vw, 3.25rem)
                                        clamp(1.25rem, 3vw, 2rem);
                        background: var(--surface);
                        border: 1px solid var(--border);
                        border-radius: 0.625rem;
                        color: var(--text-secondary);
                        font-size: 1rem;
                        line-height: 1.7;
                    }

                    main section li {
                        padding-left: 0.25rem;
                    }

                    main section li + li {
                        margin-top: 0.875rem;
                    }

                    main section li::marker {
                        color: var(--accent);
                    }

                    /* Footer */

                    .site-footer {
                        background: var(--surface);
                        border-top: 1px solid var(--border);
                    }

                    .footer-inner {
                        display: flex;
                        align-items: center;
                        justify-content: space-between;
                        flex-wrap: wrap;
                        gap: 1.5rem;
                        padding-block: 1.75rem;
                    }

                    .footer-brand {
                        display: flex;
                        flex-direction: column;
                        gap: 0.25rem;
                    }

                    .footer-title {
                        color: var(--text-primary);
                        font-size: 0.9375rem;
                        font-weight: 600;
                    }

                    .footer-license {
                        color: var(--text-secondary);
                        font-size: 0.8125rem;
                    }

                    .footer-links {
                        display: flex;
                        align-items: center;
                        gap: 0.75rem;
                        color: var(--text-secondary);
                        font-size: 0.875rem;
                        font-weight: 500;
                    }

                    .footer-links a:hover {
                        text-decoration: underline;
                        text-underline-offset: 0.25em;
                    }

                    /* Responsive layout */

                    @media (max-width: 48rem) {
                        main {
                            justify-content: flex-start;
                            padding-block: 2rem 3rem;
                        }

                        .hero {
                            padding-block: 2rem 3rem;
                        }
                    }

                    @media (max-width: 30rem) {
                        .header-inner {
                            min-height: auto;
                        }

                        h1 {
                            font-size: clamp(2.5rem, 11vw, 3.5rem);
                        }

                        .footer-inner {
                            flex-direction: column;
                            align-items: flex-start;
                            gap: 1.25rem;
                        }
                    }
                </style>
            </head>
            <body>
                <header class="site-header">
                    <div class="container header-inner">
                        <span class="brand">Coretsia Skeleton</span>
                    </div>
                </header>

                <main>
                    <div class="container">
                        <header class="hero">
                            <p class="eyebrow">HTTP {$status}</p>

                            <h1>{$heading}</h1>

                            <p class="description">
                                {$description}
                            </p>
                        </header>{$guidance}
                    </div>
                </main>

                <footer class="site-footer">
                    <div class="container footer-inner">
                        <div class="footer-brand">
                            <span class="footer-title">Coretsia Framework</span>
                            <span class="footer-license">Licensed under Apache-2.0</span>
                        </div>

                        <nav class="footer-links" aria-label="Project resources">
                            <a href="https://coretsia.dev/" target="_blank" rel="noopener">Website</a>
                            <span aria-hidden="true">|</span>
                            <a href="https://github.com/coretsia/monorepo" target="_blank" rel="noopener">GitHub</a>
                        </nav>
                    </div>
                </footer>
            </body>
            </html>
            HTML;
    }

    private static function escape(string $value): string
    {
        return \htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }

    /**
     * @phpstan-impure
     */
    private static function outputCommitted(): bool
    {
        if (\headers_sent()) {
            return true;
        }

        foreach (\ob_get_status(true) as $buffer) {
            if (($buffer['buffer_used'] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }
}
