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

use Coretsia\Foundation\Http\Negotiation\AcceptMediaTypeSelector;
use Coretsia\Platform\Http\Exception\NotAcceptableException;
use Coretsia\Platform\Http\Query\SingleQueryParameterReader;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Immutable HTTP-owned response-format selection policy.
 *
 * A valid enabled query selection takes precedence over bounded Accept
 * evaluation delegated to Foundation. The configured supported order resolves
 * equal positive preferences. Selection does not establish the actual response
 * representation.
 *
 * @internal
 */
final readonly class ContentNegotiationPolicy
{
    /** @var list<'json'|'html'> */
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
        $candidates = [];
        foreach ($this->supported as $format) {
            $candidates[$format] = match ($format) {
                'json' => [
                    'type' => 'application',
                    'subtype' => 'json',
                    'parameters' => [],
                ],
                'html' => [
                    'type' => 'text',
                    'subtype' => 'html',
                    'parameters' => ['charset' => 'utf-8'],
                ],
            };
        }

        return AcceptMediaTypeSelector::select($fieldValues, $candidates);
    }
}
