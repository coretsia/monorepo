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
 * Public deterministic non-factory HTTP runtime readiness failure.
 *
 * The message contains only the admitted reason token. Routing readiness
 * failures do not expose an underlying cause, artifact path, container
 * diagnostic, or previous Throwable.
 */
final class HttpRuntimeReadinessException extends \RuntimeException
{
    public const string REASON_MODULE_NOT_ENABLED = 'http-runtime-module-not-enabled';
    public const string REASON_ROUTING_READINESS_INVALID = 'http-routing-artifact-readiness-invalid';
    public const string REASON_ROUTING_READINESS_UNAVAILABLE = 'http-routing-artifact-readiness-unavailable';

    private function __construct(
        private readonly string $reason,
    ) {
        if (!\in_array($reason, [
            self::REASON_MODULE_NOT_ENABLED,
            self::REASON_ROUTING_READINESS_INVALID,
            self::REASON_ROUTING_READINESS_UNAVAILABLE,
        ], true)) {
            throw new \InvalidArgumentException('http-runtime-readiness-reason-invalid');
        }

        parent::__construct($reason);
    }

    public static function moduleNotEnabled(): self
    {
        return new self(self::REASON_MODULE_NOT_ENABLED);
    }

    public static function routingInvalid(): self
    {
        return new self(self::REASON_ROUTING_READINESS_INVALID);
    }

    public static function routingUnavailable(): self
    {
        return new self(self::REASON_ROUTING_READINESS_UNAVAILABLE);
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
