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

namespace Coretsia\Platform\Http\Negotiation;

use Coretsia\Platform\Http\Exception\NotAcceptableException;
use Coretsia\Platform\Http\Query\SingleQueryParameterReader;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Immutable HTTP-owned response-format selection policy.
 *
 * A valid enabled query selection takes precedence over bounded Accept
 * evaluation. Each candidate derives its quality only from its most specific
 * matching ranges; the configured supported order resolves equal positive
 * preferences. Selection does not establish the actual response representation.
 *
 * @internal
 *
 * @phpstan-type MediaRange array{type: string, subtype: string, parameters: array<array-key, string>, quality: int}
 */
final readonly class ContentNegotiationPolicy
{
    private const string TOKEN_CHARS = "!#$%&'*+-.^_`|~"
        . '0123456789'
        . 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'
        . 'abcdefghijklmnopqrstuvwxyz';

    private const int MAX_ACCEPT_FIELDS = 128;
    private const int MAX_ACCEPT_BYTES = 8192;
    private const int MAX_ACCEPT_SEGMENTS = 128;

    /** @var list<string> */
    private array $supported;

    /** @param array<array-key, mixed> $supported Configured response-format order. */
    public function __construct(
        private bool $enabled,
        array $supported,
        private string $default,
        private bool $allowQueryParam,
        private string $queryParamName,
        private bool $strictAccept,
    ) {
        if ($supported === [] || !\array_is_list($supported)) {
            throw new \InvalidArgumentException('http-negotiation-supported-invalid');
        }

        $formats = [];
        foreach ($supported as $format) {
            if (
                ($format !== 'json' && $format !== 'html')
                || \in_array($format, $formats, true)
            ) {
                throw new \InvalidArgumentException('http-negotiation-supported-invalid');
            }

            $formats[] = $format;
        }

        if (!\in_array($this->default, $formats, true)) {
            throw new \InvalidArgumentException('http-negotiation-default-invalid');
        }

        if (!SingleQueryParameterReader::isValidName($this->queryParamName)) {
            throw new \InvalidArgumentException('http-negotiation-query-param-name-invalid');
        }

        $this->supported = $formats;
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Returns the preferred response format, or null when disabled.
     */
    public function resolve(ServerRequestInterface $request): ?string
    {
        if (!$this->enabled) {
            return null;
        }

        if ($this->allowQueryParam) {
            $format = SingleQueryParameterReader::read($request->getUri()->getQuery(), $this->queryParamName);
            if (\is_string($format) && \in_array($format, $this->supported, true)) {
                return $format;
            }
        }

        if (!$request->hasHeader('Accept')) {
            return $this->default;
        }

        $format = $this->selectAccept($request->getHeader('Accept'));
        if ($format !== null) {
            return $format;
        }

        if ($this->strictAccept) {
            throw NotAcceptableException::notAcceptable();
        }

        return $this->default;
    }

    /** @param array<array-key, mixed> $fieldValues */
    private function selectAccept(array $fieldValues): ?string
    {
        $ranges = self::parseAccept($fieldValues);
        if ($ranges === null) {
            return null;
        }

        $selected = null;
        $bestQuality = 0;
        foreach ($this->supported as $format) {
            $quality = self::candidateQuality($ranges, $format);
            if ($quality > $bestQuality) {
                $selected = $format;
                $bestQuality = $quality;
            }
        }

        return $selected;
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

    /** @param list<MediaRange> $ranges */
    private static function candidateQuality(array $ranges, string $format): int
    {
        $highestSpecificity = -1;
        $quality = 0;
        foreach ($ranges as $range) {
            $specificity = self::matchingSpecificity($range, $format);
            if ($specificity === null) {
                continue;
            }

            if ($specificity > $highestSpecificity) {
                $highestSpecificity = $specificity;
                $quality = $range['quality'];
            } elseif ($specificity === $highestSpecificity) {
                $quality = \min($quality, $range['quality']);
            }
        }

        return $quality;
    }

    /** @param MediaRange $range */
    private static function matchingSpecificity(array $range, string $format): ?int
    {
        $type = $format === 'json' ? 'application' : 'text';
        $subtype = $format === 'json' ? 'json' : 'html';

        if (
            ($range['type'] !== '*' && $range['type'] !== $type)
            || ($range['subtype'] !== '*' && $range['subtype'] !== $subtype)
        ) {
            return null;
        }

        $parameters = $range['parameters'];
        if (
            $parameters !== [] && (
                $format !== 'html'
                || \count($parameters) !== 1
                || !isset($parameters['charset'])
                || \strtolower($parameters['charset']) !== 'utf-8'
            )
        ) {
            return null;
        }

        $mediaSpecificity = match (true) {
            $range['type'] === '*' => 0,
            $range['subtype'] === '*' => 1,
            default => 2,
        };

        // A matching range has at most one media parameter; the media-type
        // specificity therefore always takes precedence over parameter count.
        return $mediaSpecificity * 2 + \count($parameters);
    }
}
