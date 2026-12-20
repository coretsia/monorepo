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

namespace Coretsia\Foundation\Http\Header;

/**
 * Deterministic Vary field-value merging without HTTP response ownership.
 *
 * Null represents an absent header; a present but empty field-value array
 * is malformed. Existing token order and first-occurrence casing are retained.
 * Missing trusted dimensions are appended in the supplied order.
 */
final class VaryHeaderMerger
{
    private function __construct()
    {
    }

    /**
     * Returns a canonical Vary value, or '*' for wildcard or malformed input.
     *
     * @param array<array-key, mixed>|null $fieldValues
     * @param non-empty-list<string> $requiredHeaders Required header names in append order.
     */
    public static function merge(?array $fieldValues, array $requiredHeaders): string
    {
        if ($requiredHeaders === [] || !\array_is_list($requiredHeaders)) {
            return '*';
        }

        $varyHeaders = [];
        $seen = [];

        if ($fieldValues !== null) {
            if ($fieldValues === []) {
                return '*';
            }

            foreach ($fieldValues as $value) {
                if (!\is_string($value)) {
                    return '*';
                }

                foreach (\explode(',', $value) as $item) {
                    $name = \trim($item, " \t");
                    if ($name === '*' || !self::isHeaderName($name)) {
                        return '*';
                    }

                    $normalized = \strtolower($name);
                    if (isset($seen[$normalized])) {
                        continue;
                    }

                    $seen[$normalized] = true;
                    $varyHeaders[] = $name;
                }
            }
        }

        foreach ($requiredHeaders as $name) {
            if (!\is_string($name) || $name === '*' || !self::isHeaderName($name)) {
                return '*';
            }

            $normalized = \strtolower($name);
            if (isset($seen[$normalized])) {
                continue;
            }

            $seen[$normalized] = true;
            $varyHeaders[] = $name;
        }

        return \implode(', ', $varyHeaders);
    }

    private static function isHeaderName(string $name): bool
    {
        return \preg_match('/\A[!#$%&\'*+.^_`|~0-9A-Za-z-]+\z/D', $name) === 1;
    }
}
