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

namespace Coretsia\Platform\Http\Query;

/**
 * Bounded selection of one parameter from an original encoded URI query.
 *
 * Inspected names and the selected value are decoded exactly once. Unrelated
 * values remain undecoded. Missing input, invalid input, and a unique
 * non-empty value are represented distinctly without feature-specific errors.
 *
 * @internal
 */
final class SingleQueryParameterReader
{
    private const int MAX_QUERY_BYTES = 8192;
    private const int MAX_QUERY_SEGMENTS = 1024;

    private function __construct()
    {
    }

    public static function isValidName(string $name): bool
    {
        return \preg_match('/\A[A-Za-z_][A-Za-z0-9_-]{0,63}\z/D', $name) === 1;
    }

    /**
     * The parameter name must already have been validated through isValidName().
     *
     * Returns null for an absent parameter, false for invalid or ambiguous
     * input, or the unique non-empty decoded parameter value.
     */
    public static function read(string $encodedQuery, string $paramName): string|false|null
    {
        if ($encodedQuery === '') {
            return null;
        }

        if (\strlen($encodedQuery) > self::MAX_QUERY_BYTES) {
            return false;
        }

        // The extra segment detects an exceeded limit without decoding any pairs.
        $segments = \explode('&', $encodedQuery, self::MAX_QUERY_SEGMENTS + 1);
        if (\count($segments) > self::MAX_QUERY_SEGMENTS) {
            return false;
        }

        $selected = null;
        foreach ($segments as $segment) {
            if ($segment === '') {
                continue;
            }

            $components = \explode('=', $segment, 2);
            $name = self::decodeComponent($components[0]);

            if ($name === false || \str_starts_with($name, $paramName . '[')) {
                return false;
            }

            if ($name !== $paramName) {
                continue;
            }

            if ($selected !== null || !isset($components[1])) {
                return false;
            }

            $value = self::decodeComponent($components[1]);
            if ($value === false || $value === '') {
                return false;
            }

            $selected = $value;
        }

        return $selected;
    }

    private static function decodeComponent(string $value): string|false
    {
        if (\preg_match('/%(?![0-9A-Fa-f]{2})/', $value) !== 0) {
            return false;
        }

        $decoded = \urldecode($value);
        if (\preg_match('//u', $decoded) !== 1) {
            return false;
        }

        return $decoded;
    }
}
