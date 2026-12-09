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
 * Bounded transport failure classification for the classic SAPI entrypoint.
 *
 * A committed failure never authorizes a replacement response. The class
 * exposes only fixed reason tokens and retains no underlying Throwable
 * or raw transport diagnostics.
 */
final class SapiTransportException extends \RuntimeException
{
    public const string REASON_INVALID_REQUEST = 'http-transport-request-invalid';
    public const string REASON_NOT_READY = 'http-transport-not-ready';
    public const string REASON_INFRASTRUCTURE_FAILURE = 'http-transport-infrastructure-failure';
    public const string REASON_EMISSION_INVALID = 'http-transport-emission-invalid';
    public const string REASON_EMISSION_COMMITTED = 'http-transport-emission-committed';

    private function __construct(private readonly string $reason)
    {
        parent::__construct($reason);
    }

    public static function invalidRequest(): self
    {
        return new self(self::REASON_INVALID_REQUEST);
    }

    public static function notReady(): self
    {
        return new self(self::REASON_NOT_READY);
    }

    public static function infrastructureFailure(): self
    {
        return new self(self::REASON_INFRASTRUCTURE_FAILURE);
    }

    public static function emissionInvalid(): self
    {
        return new self(self::REASON_EMISSION_INVALID);
    }

    public static function emissionCommitted(): self
    {
        return new self(self::REASON_EMISSION_COMMITTED);
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function committed(): bool
    {
        return $this->reason === self::REASON_EMISSION_COMMITTED;
    }
}
