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

namespace Coretsia\Platform\Http\Body;

use Coretsia\Platform\Http\Exception\BadFormException;

/**
 * Deterministic bounded URL-encoded form field decoding.
 *
 * The complete request body is supplied by the caller after byte-budget
 * enforcement. Field pairs are scanned incrementally and accepted values
 * remain strings in the resulting nested array.
 *
 * @internal
 */
final class UrlEncodedFormDecoder
{
    private function __construct()
    {
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function decode(
        string $body,
        int $maxFields,
        int $maxDepth,
    ): array {
        $bodyLength = \strlen($body);

        if ($bodyLength === 0) {
            return [];
        }

        $parsed = [];
        $offset = 0;
        $pairCount = 0;

        while ($offset <= $bodyLength) {
            ++$pairCount;

            if ($pairCount > $maxFields) {
                throw BadFormException::invalid();
            }

            $separator = \strpos($body, '&', $offset);
            $pairEnd = $separator === false ? $bodyLength : $separator;
            $pair = \substr($body, $offset, $pairEnd - $offset);

            if ($pair === '') {
                throw BadFormException::invalid();
            }

            $equals = \strpos($pair, '=');

            if ($equals === false) {
                $rawName = $pair;
                $rawValue = '';
            } else {
                $rawName = \substr($pair, 0, $equals);
                $rawValue = \substr($pair, $equals + 1);
            }

            $name = self::decodeComponent($rawName);
            $value = self::decodeComponent($rawValue);

            if ($name === '' || \strlen($name) > 256) {
                throw BadFormException::invalid();
            }

            $path = self::fieldPath($name, $maxDepth);
            self::insert($parsed, $path, 0, $value);

            if ($separator === false) {
                break;
            }

            $offset = $separator + 1;
        }

        return $parsed;
    }

    private static function decodeComponent(string $value): string
    {
        if (\preg_match('/%(?![0-9A-Fa-f]{2})/', $value) === 1) {
            throw BadFormException::invalid();
        }

        $decoded = \urldecode($value);

        if (
            \str_contains($decoded, "\0")
            || \preg_match('//u', $decoded) !== 1
        ) {
            throw BadFormException::invalid();
        }

        return $decoded;
    }

    /**
     * @return list<int|string|null>
     */
    private static function fieldPath(string $name, int $maxDepth): array
    {
        $length = \strlen($name);
        $opening = \strpos($name, '[');

        if ($opening === false) {
            if (\str_contains($name, ']')) {
                throw BadFormException::invalid();
            }

            return [self::topLevelKey($name)];
        }

        $base = \substr($name, 0, $opening);

        if ($base === '' || \str_contains($base, ']')) {
            throw BadFormException::invalid();
        }

        $path = [self::topLevelKey($base)];
        $offset = $opening;
        $depth = 0;

        while ($offset < $length) {
            if ($name[$offset] !== '[') {
                throw BadFormException::invalid();
            }

            $closing = \strpos($name, ']', $offset + 1);

            if ($closing === false) {
                throw BadFormException::invalid();
            }

            $segment = \substr($name, $offset + 1, $closing - $offset - 1);

            if (\str_contains($segment, '[')) {
                throw BadFormException::invalid();
            }

            ++$depth;

            if ($depth > $maxDepth) {
                throw BadFormException::invalid();
            }

            $offset = $closing + 1;

            if ($segment === '') {
                if ($offset !== $length) {
                    throw BadFormException::invalid();
                }

                $path[] = null;

                break;
            }

            $path[] = self::bracketKey($segment);

            if ($offset < $length && $name[$offset] !== '[') {
                throw BadFormException::invalid();
            }
        }

        if ($offset !== $length) {
            throw BadFormException::invalid();
        }

        return $path;
    }

    private static function topLevelKey(string $name): int|string
    {
        $probe = [];
        $probe[$name] = true;
        $key = \array_key_first($probe);

        if (!\is_int($key)) {
            return $name;
        }

        return self::numericIndex($name);
    }

    private static function bracketKey(string $segment): int|string
    {
        $probe = [];
        $probe[$segment] = true;
        $key = \array_key_first($probe);
        $numericSyntax = \preg_match('/\A[+-]?[0-9]+\z/D', $segment) === 1;

        if (!\is_int($key) && !$numericSyntax) {
            return $segment;
        }

        return self::numericIndex($segment);
    }

    private static function numericIndex(string $value): int
    {
        if (
            \preg_match('/\A(?:0|[1-9][0-9]*)\z/D', $value) !== 1
            || \strlen($value) > 4
            || (\strlen($value) === 4 && \strcmp($value, '4095') > 0)
        ) {
            throw BadFormException::invalid();
        }

        return (int) $value;
    }

    /**
     * @param list<int|string|null> $path
     */
    private static function insert(
        array &$target,
        array $path,
        int $position,
        string $value,
    ): void {
        $last = \count($path) - 1;
        $key = $path[$position];

        if ($key === null) {
            if ($position !== $last) {
                throw BadFormException::invalid();
            }

            $key = self::nextAppendIndex($target);
        }

        if ($position === $last) {
            if (\array_key_exists($key, $target)) {
                throw BadFormException::invalid();
            }

            $target[$key] = $value;

            return;
        }

        if (!\array_key_exists($key, $target)) {
            $target[$key] = [];
        } elseif (!\is_array($target[$key])) {
            throw BadFormException::invalid();
        }

        self::insert($target[$key], $path, $position + 1, $value);
    }

    /**
     * @param array<array-key, mixed> $target
     */
    private static function nextAppendIndex(array $target): int
    {
        $maximum = -1;

        foreach ($target as $key => $_) {
            if (\is_int($key) && $key > $maximum) {
                $maximum = $key;
            }
        }

        $next = $maximum + 1;

        if ($next > 4095) {
            throw BadFormException::invalid();
        }

        return $next;
    }
}
