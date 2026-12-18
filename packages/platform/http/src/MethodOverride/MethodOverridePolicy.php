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

namespace Coretsia\Platform\Http\MethodOverride;

use Coretsia\Platform\Http\Exception\InvalidMethodOverrideException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Immutable HTTP-owned method override policy.
 *
 * Configuration is validated independently of enablement. Enabled sources
 * are evaluated against the original request without mutating it. The
 * original encoded URI query is the sole query source; unrelated values
 * remain undecoded. All present enabled sources must agree on a valid
 * canonical target method.
 *
 * @internal
 */
final readonly class MethodOverridePolicy
{
    /** @var list<string> */
    private const array SUPPORTED_METHODS = [
        'PUT',
        'PATCH',
        'DELETE',
    ];

    private const int MAX_HEADER_NAME_BYTES = 128;
    private const int MAX_QUERY_BYTES = 8192;
    private const int MAX_QUERY_PAIRS = 1024;

    /** @var array<string, true> */
    private array $allowedMethods;

    /** @param list<string> $allowedMethods Canonical HTTP override target methods. */
    public function __construct(
        private bool $enabled,
        private bool $allowFromHeaders,
        private bool $allowFromQuery,
        private bool $onlyIfOriginalPost,
        array $allowedMethods,
        private string $paramName,
        private string $headerName,
    ) {
        if (!\array_is_list($allowedMethods)) {
            throw new \InvalidArgumentException('http-method-override-allowed-methods-invalid');
        }

        $methods = [];
        foreach ($allowedMethods as $method) {
            if (
                !\is_string($method)
                || !\in_array($method, self::SUPPORTED_METHODS, true)
                || isset($methods[$method])
            ) {
                throw new \InvalidArgumentException('http-method-override-allowed-methods-invalid');
            }

            $methods[$method] = true;
        }

        if (\preg_match('/\A[A-Za-z_][A-Za-z0-9_-]{0,63}\z/D', $this->paramName) !== 1) {
            throw new \InvalidArgumentException('http-method-override-param-name-invalid');
        }

        if (
            \strlen($this->headerName) > self::MAX_HEADER_NAME_BYTES
            || \preg_match('/\A[!#$%&\'\x2a+.^_\x60|~0-9A-Za-z-]+\z/D', $this->headerName) !== 1
        ) {
            throw new \InvalidArgumentException('http-method-override-header-name-invalid');
        }

        $this->allowedMethods = $methods;
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Returns the canonical replacement method, or null when no change is required.
     */
    public function resolve(ServerRequestInterface $request): ?string
    {
        if (!$this->enabled || (!$this->allowFromHeaders && !$this->allowFromQuery)) {
            return null;
        }

        $originalMethod = $request->getMethod();
        if (
            $originalMethod !== 'POST'
            && ($this->onlyIfOriginalPost || !\in_array($originalMethod, self::SUPPORTED_METHODS, true))
        ) {
            return null;
        }

        $headerMethod = $this->allowFromHeaders ? $this->resolveHeader($request) : null;
        $queryMethod = $this->allowFromQuery ? $this->resolveQuery($request) : null;

        if ($headerMethod !== null && $queryMethod !== null && $headerMethod !== $queryMethod) {
            throw InvalidMethodOverrideException::invalid();
        }

        $targetMethod = $headerMethod ?? $queryMethod;

        return $targetMethod === $originalMethod ? null : $targetMethod;
    }

    private function resolveHeader(ServerRequestInterface $request): ?string
    {
        if (!$request->hasHeader($this->headerName)) {
            return null;
        }

        $values = $request->getHeader($this->headerName);
        if (\count($values) !== 1) {
            throw InvalidMethodOverrideException::invalid();
        }

        $value = \array_values($values)[0];
        if (!\is_string($value)) {
            throw InvalidMethodOverrideException::invalid();
        }

        return $this->normalizeMethod($value);
    }

    private function resolveQuery(ServerRequestInterface $request): ?string
    {
        $query = $request->getUri()->getQuery();
        if ($query === '') {
            return null;
        }

        if (\strlen($query) > self::MAX_QUERY_BYTES) {
            throw InvalidMethodOverrideException::invalid();
        }

        // The extra segment detects an exceeded limit without decoding any pairs.
        $pairs = \explode('&', $query, self::MAX_QUERY_PAIRS + 1);
        if (\count($pairs) > self::MAX_QUERY_PAIRS) {
            throw InvalidMethodOverrideException::invalid();
        }

        $method = null;
        foreach ($pairs as $pair) {
            if ($pair === '') {
                continue;
            }

            $components = \explode('=', $pair, 2);
            $name = self::decodeComponent($components[0]);

            if (\str_starts_with($name, $this->paramName . '[')) {
                throw InvalidMethodOverrideException::invalid();
            }

            if ($name !== $this->paramName) {
                continue;
            }

            if ($method !== null) {
                throw InvalidMethodOverrideException::invalid();
            }

            $method = $this->normalizeMethod(self::decodeComponent($components[1] ?? ''));
        }

        return $method;
    }

    private static function decodeComponent(string $value): string
    {
        if (\preg_match('/%(?![0-9A-Fa-f]{2})/', $value) !== 0) {
            throw InvalidMethodOverrideException::invalid();
        }

        $decoded = \urldecode($value);
        if (\preg_match('//u', $decoded) !== 1) {
            throw InvalidMethodOverrideException::invalid();
        }

        return $decoded;
    }

    private function normalizeMethod(string $value): string
    {
        if (\preg_match('/\A[A-Za-z]{1,16}\z/D', $value) !== 1) {
            throw InvalidMethodOverrideException::invalid();
        }

        $method = \strtoupper($value);
        if (!isset($this->allowedMethods[$method])) {
            throw InvalidMethodOverrideException::invalid();
        }

        return $method;
    }
}
