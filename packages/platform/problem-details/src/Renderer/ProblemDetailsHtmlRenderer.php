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

namespace Coretsia\Platform\ProblemDetails\Renderer;

use Coretsia\Platform\ProblemDetails\ProblemDetails;

/**
 * Stateless HTML renderer for the canonical public error status and title.
 *
 * ProblemDetails owns the status/title mapping. The fixed document exposes
 * only escaped public model values and always ends with a single LF.
 */
final class ProblemDetailsHtmlRenderer
{
    public const string CONTENT_TYPE = 'text/html; charset=utf-8';

    public function render(ProblemDetails $problem): string
    {
        $status = self::escape((string) $problem->status());
        $title = self::escape($problem->title());

        return <<<HTML
            <!doctype html>
            <html lang="en">
            <head>
                <meta charset="utf-8">
                <title>Error {$status} - {$title}</title>
            </head>
            <body>
                <main>
                    <h1>{$status} {$title}</h1>
                </main>
            </body>
            </html>
            HTML . "\n";
    }

    public function contentType(): string
    {
        return self::CONTENT_TYPE;
    }

    private static function escape(string $value): string
    {
        return \htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8', true);
    }
}
