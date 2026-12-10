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

namespace Coretsia\Platform\Http\Exception;

/**
 * Public deterministic HTTP factory readiness failure.
 *
 * The message contains only the admitted reason token. The selected factory
 * identifier is bounded to the canonical configured selections. No raw
 * implementation diagnostics or previous Throwable is retained.
 */
final class HttpFactoryReadinessException extends \RuntimeException
{
    public const string REASON_IMPLEMENTATION_UNAVAILABLE = 'http-factory-implementation-unavailable';
    public const string REASON_CONTRACT_INVALID = 'http-factory-contract-invalid';
    public const string REASON_SELECTION_MISMATCH = 'http-factory-selection-mismatch';

    private function __construct(
        private readonly string $reason,
        private readonly string $selection,
    ) {
        if (!\in_array($reason, [
            self::REASON_IMPLEMENTATION_UNAVAILABLE,
            self::REASON_CONTRACT_INVALID,
            self::REASON_SELECTION_MISMATCH,
        ], true)) {
            throw new \InvalidArgumentException('http-factory-readiness-reason-invalid');
        }

        if (!\in_array($selection, [
            'external',
            'nyholm',
            'guzzlehttp',
            'laminas',
            'slim',
        ], true)) {
            throw new \InvalidArgumentException('http-factory-selection-invalid');
        }

        parent::__construct($reason);
    }

    public static function implementationUnavailable(string $selection): self
    {
        return new self(
            reason: self::REASON_IMPLEMENTATION_UNAVAILABLE,
            selection: $selection,
        );
    }

    public static function contractInvalid(string $selection): self
    {
        return new self(
            reason: self::REASON_CONTRACT_INVALID,
            selection: $selection,
        );
    }

    public static function selectionMismatch(string $selection): self
    {
        return new self(
            reason: self::REASON_SELECTION_MISMATCH,
            selection: $selection,
        );
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function selection(): string
    {
        return $this->selection;
    }
}
