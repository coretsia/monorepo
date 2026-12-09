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

namespace App\Home\Http\Action;

use Coretsia\Contracts\Runtime\AppTargetProviderInterface;

/**
 * Shipped application home action for the selected Web or API target.
 *
 * Returns application-owned content only. HttpApp owns response mapping,
 * serialization, and response construction.
 */
final readonly class HomeAction
{
    public const string ID = 'home';

    public function __construct(
        private AppTargetProviderInterface $appTargetProvider,
    ) {
    }

    /**
     * @return string|array{message: string}
     */
    public function __invoke(): string|array
    {
        return match ($this->appTargetProvider->app()) {
            'web' => self::webDocument(),
            'api' => ['message' => 'Hello Coretsia'],
            default => throw new \LogicException('home-action-target-invalid'),
        };
    }

    private static function webDocument(): string
    {
        return <<<'HTML'
            <!DOCTYPE html>
            <html lang="en">
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <meta name="color-scheme" content="light dark">
                <title>Hello Coretsia</title>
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
                    dl,
                    dd {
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
                    }

                    .hero {
                        padding-block: clamp(0.5rem, 2svh, 1.5rem) clamp(2rem, 4svh, 3rem);
                    }

                    h1 {
                        margin-bottom: 1.5rem;
                        font-size: clamp(3rem, 8vw, 6.5rem);
                        font-weight: 700;
                        line-height: 1.05;
                        letter-spacing: -0.055em;
                        overflow-wrap: anywhere;
                    }

                    h1 span {
                        color: var(--accent-text);
                    }

                    .description {
                        max-width: 42rem;
                        color: var(--text-secondary);
                        font-size: clamp(1.0625rem, 2vw, 1.375rem);
                        line-height: 1.7;
                    }

                    .description + .description {
                        margin-top: 0.375rem;
                    }

                    /* Application information */

                    .runtime {
                        padding-top: clamp(1.25rem, 3svh, 2rem);
                        border-top: 1px solid var(--border);
                    }

                    .section-heading {
                        margin-bottom: 1.5rem;
                        font-size: 1.125rem;
                        font-weight: 600;
                        line-height: 1.4;
                        letter-spacing: -0.015em;
                    }

                    .runtime-grid {
                        display: grid;
                        grid-template-columns: repeat(3, minmax(0, 1fr));
                        gap: clamp(0.875rem, 2vw, 1.5rem);
                    }

                    .runtime-item {
                        display: flex;
                        flex-direction: column;
                        min-width: 0;
                        padding: clamp(1.25rem, 3vw, 2rem);
                        background: var(--surface);
                        border: 1px solid var(--border);
                        border-radius: 0.625rem;
                    }

                    .runtime-item-heading {
                        display: flex;
                        align-items: baseline;
                        justify-content: space-between;
                        gap: 0.75rem;
                        margin-bottom: 1.25rem;
                    }

                    .runtime-item dt {
                        color: var(--text-secondary);
                        font-size: 0.9375rem;
                        font-weight: 500;
                    }

                    .runtime-index {
                        flex-shrink: 0;
                        color: var(--text-secondary);
                        font: 500 0.75rem/1.5 var(--font-mono);
                    }

                    .runtime-item dd {
                        margin-top: auto;
                        color: var(--text-primary);
                        font: 600 clamp(1.25rem, 2.5vw, 1.75rem)/1.4 var(--font-mono);
                        overflow-wrap: anywhere;
                    }

                    /* Architecture overview */

                    .architecture {
                        margin-top: clamp(1.5rem, 3svh, 2.5rem);
                    }

                    .architecture-list {
                        display: grid;
                        grid-template-columns: repeat(2, minmax(0, 1fr));
                        gap: 0.75rem 1.5rem;
                        margin: 0;
                        padding: 0;
                        list-style: none;
                        color: var(--text-secondary);
                        font-size: 0.9375rem;
                        line-height: 1.6;
                    }

                    .architecture-list li {
                        position: relative;
                        min-width: 0;
                        padding-left: 1rem;
                        overflow-wrap: anywhere;
                    }

                    .architecture-list li::before {
                        position: absolute;
                        top: 0.6em;
                        left: 0;
                        width: 0.375rem;
                        height: 0.375rem;
                        background: var(--accent);
                        border-radius: 0.0625rem;
                        content: "";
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

                        .runtime-grid {
                            grid-template-columns: 1fr;
                        }

                        .runtime-item {
                            padding: 1.25rem 1.5rem;
                        }

                        .runtime-item-heading {
                            margin-bottom: 0.75rem;
                        }

                        .architecture-list {
                            grid-template-columns: 1fr;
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
                            <h1>Hello <span>Coretsia</span>.</h1>

                            <p class="description">
                                Your application is running successfully and ready to use.
                            </p>

                            <p class="description">
                                Built on a deterministic, artifact-based runtime.
                            </p>
                        </header>

                        <section class="runtime" aria-labelledby="application-information">
                            <h2 class="section-heading" id="application-information">
                                Application information
                            </h2>

                            <dl class="runtime-grid">
                                <div class="runtime-item">
                                    <dt class="runtime-item-heading">
                                        Application target
                                        <span class="runtime-index" aria-hidden="true">01</span>
                                    </dt>
                                    <dd>web</dd>
                                </div>

                                <div class="runtime-item">
                                    <dt class="runtime-item-heading">
                                        HTTP runtime
                                        <span class="runtime-index" aria-hidden="true">02</span>
                                    </dt>
                                    <dd>Coretsia</dd>
                                </div>

                                <div class="runtime-item">
                                    <dt class="runtime-item-heading">
                                        Application dispatch
                                        <span class="runtime-index" aria-hidden="true">03</span>
                                    </dt>
                                    <dd>HttpApp</dd>
                                </div>
                            </dl>
                        </section>

                        <section class="architecture" aria-labelledby="architecture-overview">
                            <h2 class="section-heading" id="architecture-overview">
                                Coretsia architecture
                            </h2>

                            <ul class="architecture-list" role="list">
                                <li>Modular architecture</li>
                                <li>Compiled configuration</li>
                                <li>Compiled DI container</li>
                                <li>Compiled routing</li>
                            </ul>
                        </section>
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
}
