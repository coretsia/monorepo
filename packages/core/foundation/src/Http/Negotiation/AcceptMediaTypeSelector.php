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

namespace Coretsia\Foundation\Http\Negotiation;

/**
 * Bounded, representation-neutral Accept media-range evaluation.
 *
 * A candidate derives its quality from its most specific matching ranges.
 * Caller-supplied candidate order resolves equal positive preferences.
 * No response-format policy or request-message handling belongs here.
 *
 * @phpstan-type Candidate array{type: string, subtype: string, parameters: array<string, string>}
 * @phpstan-type MediaRange array{type: string, subtype: string, parameters: array<array-key, string>, quality: int}
 */
final class AcceptMediaTypeSelector
{
    private const string TOKEN_CHARS = "!#$%&'*+-.^_`|~" . '0123456789' . 'ABCDEFGHIJKLMNOPQRSTUVWXYZ' . 'abcdefghijklmnopqrstuvwxyz';

    private const int MAX_ACCEPT_FIELDS = 128;
    private const int MAX_ACCEPT_BYTES = 8192;
    private const int MAX_ACCEPT_SEGMENTS = 128;

    private function __construct()
    {
    }

    /**
     * Trusted candidates must be concrete media types with fixed parameters,
     * keyed by non-empty string identifiers in preference order.
     *
     * Returns null for malformed or oversized Accept input, an invalid
     * candidate map, or the absence of a positive-quality candidate.
     *
     * @param array<array-key, mixed> $fieldValues
     * @param array<non-empty-string, Candidate> $candidates
     */
    public static function select(array $fieldValues, array $candidates): ?string
    {
        $ranges = self::parseAccept($fieldValues);
        if ($ranges === null) {
            return null;
        }

        $selected = null;
        $bestQuality = 0;
        foreach ($candidates as $identifier => $candidate) {
            if (!\is_string($identifier) || $identifier === '' || !self::isValidCandidate($candidate)) {
                return null;
            }

            $quality = self::candidateQuality($ranges, $candidate);
            if ($quality > $bestQuality) {
                $selected = $identifier;
                $bestQuality = $quality;
            }
        }

        return $selected;
    }

    /** @phpstan-assert-if-true Candidate $candidate */
    private static function isValidCandidate(mixed $candidate): bool
    {
        if (
            !\is_array($candidate)
            || \count($candidate) !== 3
            || !isset($candidate['type'], $candidate['subtype'], $candidate['parameters'])
            || !\is_string($candidate['type'])
            || !\is_string($candidate['subtype'])
            || !\is_array($candidate['parameters'])
        ) {
            return false;
        }

        foreach ([$candidate['type'], $candidate['subtype']] as $token) {
            if (!self::isToken($token) || \strtolower($token) !== $token || \str_contains($token, '*')) {
                return false;
            }
        }

        foreach ($candidate['parameters'] as $name => $value) {
            if (
                !\is_string($name)
                || !self::isToken($name)
                || \strtolower($name) !== $name
                || $name === 'q'
                || !\is_string($value)
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $fieldValues
     * @return list<MediaRange>|null
     */
    private static function parseAccept(array $fieldValues): ?array
    {
        $fieldCount = \count($fieldValues);
        if ($fieldCount === 0 || $fieldCount > self::MAX_ACCEPT_FIELDS) {
            return null;
        }

        // Account for the logical commas without concatenating field values.
        $bytes = $fieldCount - 1;
        $fields = [];
        foreach ($fieldValues as $field) {
            if (!\is_string($field) || \strlen($field) > self::MAX_ACCEPT_BYTES - $bytes) {
                return null;
            }

            $bytes += \strlen($field);
            $fields[] = $field;
        }

        $segments = [];
        foreach ($fields as $field) {
            if (\preg_match('/[^\x09\x20-\x7E]/', $field) !== 0) {
                return null;
            }

            // Quoted strings and quoted-pairs cannot span field values.
            $parts = self::splitOutsideQuotes($field, ',', self::MAX_ACCEPT_SEGMENTS - \count($segments));
            if ($parts === null) {
                return null;
            }

            foreach ($parts as $part) {
                $segments[] = $part;
            }
        }

        $ranges = [];
        foreach ($segments as $segment) {
            $segment = \trim($segment, " \t");
            if ($segment === '') {
                continue;
            }

            $range = self::parseRange($segment);
            if ($range === null) {
                return null;
            }

            $ranges[] = $range;
        }

        return $ranges;
    }

    /**
     * Splits an ASCII field or range without crossing quoted values.
     *
     * Empty segments count toward the supplied limit. The caller has already
     * admitted only SP, HTAB, and printable ASCII bytes in the field.
     *
     * @return non-empty-list<string>|null
     */
    private static function splitOutsideQuotes(string $value, string $separator, int $limit): ?array
    {
        if ($limit < 1) {
            return null;
        }

        $parts = [];
        $quoted = false;
        $start = 0;
        $length = \strlen($value);

        for ($index = 0; $index < $length; ++$index) {
            $char = $value[$index];
            if ($quoted && $char === '\\') {
                ++$index;
                if ($index >= $length) {
                    return null;
                }

                continue;
            }

            if ($char === '"') {
                $quoted = !$quoted;
                continue;
            }

            if (!$quoted && $char === $separator) {
                if (\count($parts) >= $limit - 1) {
                    return null;
                }

                $parts[] = \substr($value, $start, $index - $start);
                $start = $index + 1;
            }
        }

        if ($quoted) {
            return null;
        }

        $parts[] = \substr($value, $start);

        return $parts;
    }

    /** @return MediaRange|null */
    private static function parseRange(string $segment): ?array
    {
        // Segment bytes are already bounded; no second parameter budget is needed.
        $parts = self::splitOutsideQuotes($segment, ';', \strlen($segment) + 1);
        if ($parts === null) {
            return null;
        }

        $mediaType = \explode('/', \trim($parts[0], " \t"), 2);
        if (\count($mediaType) !== 2 || !self::isToken($mediaType[0]) || !self::isToken($mediaType[1])) {
            return null;
        }

        $type = \strtolower($mediaType[0]);
        $subtype = \strtolower($mediaType[1]);
        if ($type === '*' && $subtype !== '*') {
            return null;
        }

        $parameters = [];
        $quality = 1000;
        foreach ($parts as $index => $part) {
            if ($index === 0) {
                continue;
            }

            $parameter = \explode('=', \trim($part, " \t"), 2);
            if (\count($parameter) !== 2 || !self::isToken($parameter[0])) {
                return null;
            }

            $name = \strtolower($parameter[0]);
            if (isset($parameters[$name])) {
                return null;
            }

            if ($name === 'q') {
                if ($index !== \count($parts) - 1) {
                    return null;
                }

                $parsedQuality = self::parseQuality($parameter[1]);
                if ($parsedQuality === null) {
                    return null;
                }

                $quality = $parsedQuality;
                continue;
            }

            $value = self::decodeParameterValue($parameter[1]);
            if ($value === null) {
                return null;
            }

            $parameters[$name] = $value;
        }

        return [
            'type' => $type,
            'subtype' => $subtype,
            'parameters' => $parameters,
            'quality' => $quality,
        ];
    }

    private static function isToken(string $value): bool
    {
        return $value !== '' && \strspn($value, self::TOKEN_CHARS) === \strlen($value);
    }

    private static function decodeParameterValue(string $value): ?string
    {
        if (self::isToken($value)) {
            return $value;
        }

        $end = \strlen($value) - 1;
        if ($end < 1 || $value[0] !== '"' || $value[$end] !== '"') {
            return null;
        }

        // The field-level ASCII check admits the quoted-pair character set.
        // Unescaped quotes are forbidden inside the surrounding quotes.
        $decoded = '';
        for ($index = 1; $index < $end; ++$index) {
            $char = $value[$index];
            if ($char === '\\') {
                ++$index;
                if ($index >= $end) {
                    return null;
                }

                $decoded .= $value[$index];
                continue;
            }

            if ($char === '"') {
                return null;
            }

            $decoded .= $char;
        }

        return $decoded;
    }

    private static function parseQuality(string $value): ?int
    {
        if (\preg_match('/\A(?:0(?:\.[0-9]{0,3})?|1(?:\.0{0,3})?)\z/D', $value) !== 1) {
            return null;
        }

        if ($value[0] === '1') {
            return 1000;
        }

        return (int) \str_pad(\substr($value, 2), 3, '0');
    }

    /**
     * @param list<MediaRange> $ranges
     * @param Candidate $candidate
     */
    private static function candidateQuality(array $ranges, array $candidate): int
    {
        $highestMediaSpecificity = -1;
        $highestParameterCount = -1;
        $quality = 0;

        foreach ($ranges as $range) {
            $specificity = self::matchingSpecificity($range, $candidate);
            if ($specificity === null) {
                continue;
            }

            [$mediaSpecificity, $parameterCount] = $specificity;
            if (
                $mediaSpecificity > $highestMediaSpecificity
                || ($mediaSpecificity === $highestMediaSpecificity && $parameterCount > $highestParameterCount)
            ) {
                $highestMediaSpecificity = $mediaSpecificity;
                $highestParameterCount = $parameterCount;
                $quality = $range['quality'];
            } elseif ($mediaSpecificity === $highestMediaSpecificity && $parameterCount === $highestParameterCount) {
                $quality = \min($quality, $range['quality']);
            }
        }

        return $quality;
    }

    /**
     * @param MediaRange $range
     * @param Candidate $candidate
     * @return array{int, int}|null
     */
    private static function matchingSpecificity(array $range, array $candidate): ?array
    {
        if (
            ($range['type'] !== '*' && $range['type'] !== $candidate['type'])
            || ($range['subtype'] !== '*' && $range['subtype'] !== $candidate['subtype'])
        ) {
            return null;
        }

        foreach ($range['parameters'] as $name => $value) {
            if (!isset($candidate['parameters'][$name])) {
                return null;
            }

            $candidateValue = $candidate['parameters'][$name];
            if ($name === 'charset') {
                if (\strtolower($value) !== \strtolower($candidateValue)) {
                    return null;
                }
            } elseif ($value !== $candidateValue) {
                return null;
            }
        }

        $mediaSpecificity = match (true) {
            $range['type'] === '*' => 0,
            $range['subtype'] === '*' => 1,
            default => 2,
        };

        // Media specificity always dominates the number of matching parameters.
        return [$mediaSpecificity, \count($range['parameters'])];
    }
}
