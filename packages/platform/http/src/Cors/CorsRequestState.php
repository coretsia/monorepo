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

namespace Coretsia\Platform\Http\Cors;

/**
 * Invocation-local handoff for a completed CORS admission decision.
 *
 * The state retains only the original OPTIONS classification and the decision
 * produced by CorsMiddleware. It is not a shared service or request registry.
 *
 * @internal
 */
final class CorsRequestState
{
    public const string ATTRIBUTE = 'coretsia.http.cors_state';

    /**
     * @var array{operation: 'preflight'|'simple', headers: array<string, string>|null}|null
     */
    private ?array $decision = null;

    public function __construct(
        private readonly bool $optionsRequest,
    ) {
    }

    /**
     * @param array<string, string>|null $headers
     */
    public function complete(string $operation, ?array $headers): void
    {
        if ($operation !== 'preflight' && $operation !== 'simple') {
            throw new \InvalidArgumentException('http-cors-operation-invalid');
        }

        if ($operation === 'preflight' && !$this->optionsRequest) {
            throw new \InvalidArgumentException('http-cors-operation-invalid');
        }

        if ($this->decision !== null) {
            throw new \LogicException('http-cors-decision-already-completed');
        }

        $this->decision = [
            'operation' => $operation,
            'headers' => $headers,
        ];
    }

    /**
     * @return array{operation: 'preflight'|'simple', headers: array<string, string>|null}|null
     */
    public function decision(): ?array
    {
        return $this->decision;
    }

    public function optionsRequest(): bool
    {
        return $this->optionsRequest;
    }
}
