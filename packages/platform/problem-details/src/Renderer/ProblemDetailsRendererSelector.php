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

use Coretsia\Contracts\Context\ContextAccessorInterface;
use Coretsia\Contracts\Context\ContextKeys;
use Coretsia\Foundation\Http\Negotiation\AcceptMediaTypeSelector;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Immutable ordinary Problem Details renderer selection policy.
 *
 * Renderer availability takes precedence over context and bounded Accept
 * evaluation. JSON is the safe fallback when both renderers are enabled.
 * Selection never changes the error status or constructs a response.
 */
final readonly class ProblemDetailsRendererSelector
{
    public function __construct(
        private ContextAccessorInterface $context,
        private bool $jsonEnabled,
        private bool $htmlEnabled,
    ) {
    }

    public function canVaryByAccept(): bool
    {
        return $this->jsonEnabled && $this->htmlEnabled;
    }

    /**
     * Selects the ordinary renderer, or null when public-body rendering is disabled.
     *
     * @return 'json'|'html'|null
     */
    public function select(ServerRequestInterface $request, int $status): ?string
    {
        if (!$this->jsonEnabled) {
            return $this->htmlEnabled ? 'html' : null;
        }

        if (!$this->htmlEnabled) {
            return 'json';
        }

        try {
            $format = $this->context->get(ContextKeys::HTTP_RESPONSE_FORMAT);
            if ($format === 'json' || $format === 'html') {
                return $format;
            }

            // An unexpected context value or a 406 must not trigger Accept evaluation.
            if ($format !== null || $status === 406 || !$request->hasHeader('Accept')) {
                return 'json';
            }

            $selected = AcceptMediaTypeSelector::select($request->getHeader('Accept'), [
                'json' => [
                    'type' => 'application',
                    'subtype' => 'problem+json',
                    'parameters' => [],
                ],
                'html' => [
                    'type' => 'text',
                    'subtype' => 'html',
                    'parameters' => ['charset' => 'utf-8'],
                ],
            ]);

            return $selected === 'html' ? 'html' : 'json';
        } catch (\Throwable) {
            // Context or Accept evaluation failures must preserve the original error.
            return 'json';
        }
    }
}
