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

namespace Coretsia\Platform\Http\Cors;

use Coretsia\Platform\Http\Host\TrustedHostPolicy;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Immutable HTTP-owned CORS admission policy.
 *
 * Configuration is validated independently of enablement. Origin authority
 * syntax reuses TrustedHostPolicy; request admission and response-header
 * selection remain deterministic and do not mutate the request.
 *
 * @internal
 */
final readonly class CorsPolicy
{
    /** @var list<string> */
    private const array SUPPORTED_METHODS = [
        'GET',
        'HEAD',
        'POST',
        'PUT',
        'PATCH',
        'DELETE',
        'OPTIONS',
    ];

    private const string FIELD_NAME_CHARS = "!#$%&'*+-.^_`|~"
        . '0123456789'
        . 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'
        . 'abcdefghijklmnopqrstuvwxyz';

    private const int MAX_ALLOWED_ORIGINS = 64;
    private const int MAX_ALLOWED_METHODS = 7;
    private const int MAX_HEADER_NAMES = 64;
    private const int MAX_ORIGIN_BYTES = 261;
    private const int MAX_HEADER_NAME_BYTES = 128;
    private const int MAX_REQUESTED_HEADER_BYTES = 8192;
    private const int MAX_REQUESTED_HEADERS = 64;

    public const array RESPONSE_HEADER_NAMES = [
        'Access-Control-Allow-Origin',
        'Access-Control-Allow-Credentials',
        'Access-Control-Allow-Methods',
        'Access-Control-Allow-Headers',
        'Access-Control-Expose-Headers',
        'Access-Control-Max-Age',
    ];

    /** @var array<string, true> */
    private array $allowedOrigins;

    /** @var array<string, true> */
    private array $allowedMethods;

    /** @var list<string> Normalized and strcmp-sorted header names. */
    private array $allowedHeaders;

    /** @var list<string> Normalized and strcmp-sorted header names. */
    private array $exposedHeaders;

    /**
     * @param list<mixed> $allowedOrigins
     * @param list<mixed> $allowedMethods
     * @param list<mixed> $allowedHeaders
     * @param list<mixed> $exposedHeaders
     */
    public function __construct(
        private bool $enabled,
        array $allowedOrigins,
        array $allowedMethods,
        array $allowedHeaders,
        array $exposedHeaders,
        private bool $allowCredentials,
        private int $maxAge,
    ) {
        $this->allowedOrigins = self::configuredOrigins($allowedOrigins);
        $this->allowedMethods = self::configuredMethods($allowedMethods);
        $this->allowedHeaders = self::configuredHeaders(
            $allowedHeaders,
            'http-cors-allowed-headers-invalid',
        );
        $this->exposedHeaders = self::configuredHeaders(
            $exposedHeaders,
            'http-cors-exposed-headers-invalid',
            true,
        );

        if ($this->allowCredentials && isset($this->allowedOrigins['*'])) {
            throw new \InvalidArgumentException('http-cors-credentials-invalid');
        }

        if ($this->maxAge < 0 || $this->maxAge > 86400) {
            throw new \InvalidArgumentException('http-cors-max-age-invalid');
        }
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Checks exact method membership. An empty allowlist denies every method.
     */
    public function allowsMethod(string $method): bool
    {
        return isset($this->allowedMethods[$method]);
    }

    /**
     * Selects the CORS operation without validating or authorizing request input.
     */
    public function operation(ServerRequestInterface $request): ?string
    {
        if (!$this->enabled) {
            return null;
        }

        if ($request->getHeader('Origin') === []) {
            return null;
        }

        if (
            $request->getMethod() === 'OPTIONS'
            && $request->getHeader('Access-Control-Request-Method') !== []
        ) {
            return 'preflight';
        }

        return 'simple';
    }

    /**
     * Evaluates one operation selected by operation().
     *
     * @return array<string, string>|null Admitted response headers, or null when blocked.
     */
    public function evaluate(ServerRequestInterface $request, string $operation): ?array
    {
        if (
            ($operation !== 'preflight' && $operation !== 'simple')
            || $this->operation($request) !== $operation
        ) {
            throw new \InvalidArgumentException('http-cors-operation-invalid');
        }

        $originValues = $request->getHeader('Origin');
        if (\count($originValues) !== 1) {
            return null;
        }

        $origin = \array_values($originValues)[0];
        if (!\is_string($origin) || !self::isCanonicalOrigin($origin)) {
            return null;
        }

        $wildcard = isset($this->allowedOrigins['*']);
        if ($wildcard) {
            if ($origin === 'null') {
                return null;
            }
        } elseif (!isset($this->allowedOrigins[$origin])) {
            return null;
        }

        /** @var list<string> $requestedHeaders */
        $requestedHeaders = [];

        if ($operation === 'preflight') {
            $methodValues = $request->getHeader('Access-Control-Request-Method');
            if (\count($methodValues) !== 1) {
                return null;
            }

            $requestedMethod = \array_values($methodValues)[0];
            if (
                !\is_string($requestedMethod)
                || !\in_array($requestedMethod, self::SUPPORTED_METHODS, true)
                || !$this->allowsMethod($requestedMethod)
            ) {
                return null;
            }

            $requestedHeaders = $this->requestedHeaders($request);
            if ($requestedHeaders === null) {
                return null;
            }
        } else {
            $requestedMethod = $request->getMethod();
            if (!$this->allowsMethod($requestedMethod)) {
                return null;
            }
        }

        $admittedOrigin = $wildcard ? '*' : $origin;

        /** @var array<string, string> $headers */
        $headers = [
            'Access-Control-Allow-Origin' => $admittedOrigin,
        ];

        if ($this->allowCredentials) {
            $headers['Access-Control-Allow-Credentials'] = 'true';
        }

        if ($operation === 'preflight') {
            $headers['Access-Control-Allow-Methods'] = $requestedMethod;

            if ($requestedHeaders !== []) {
                $headers['Access-Control-Allow-Headers'] = \implode(', ', $requestedHeaders);
            }

            $headers['Access-Control-Max-Age'] = (string) $this->maxAge;
        } elseif ($this->exposedHeaders !== []) {
            $headers['Access-Control-Expose-Headers'] = \implode(', ', $this->exposedHeaders);
        }

        return $headers;
    }

    /**
     * Returns the request dimensions that the finalizer must merge into Vary.
     *
     * @return list<string>
     */
    public static function varyHeaders(string $operation): array
    {
        return match ($operation) {
            'simple' => ['Origin'],
            'preflight' => [
                'Origin',
                'Access-Control-Request-Method',
                'Access-Control-Request-Headers',
            ],
            default => throw new \InvalidArgumentException('http-cors-operation-invalid'),
        };
    }

    /**
     * @param list<mixed> $origins
     * @return array<string, true>
     */
    private static function configuredOrigins(array $origins): array
    {
        if (!\array_is_list($origins) || \count($origins) > self::MAX_ALLOWED_ORIGINS) {
            throw new \InvalidArgumentException('http-cors-allowed-origins-invalid');
        }

        if (\in_array('*', $origins, true) && \count($origins) !== 1) {
            throw new \InvalidArgumentException('http-cors-allowed-origins-invalid');
        }

        $allowed = [];
        foreach ($origins as $origin) {
            if (
                !\is_string($origin)
                || \strlen($origin) > self::MAX_ORIGIN_BYTES
                || ($origin !== '*' && !self::isCanonicalOrigin($origin))
                || isset($allowed[$origin])
            ) {
                throw new \InvalidArgumentException('http-cors-allowed-origins-invalid');
            }

            $allowed[$origin] = true;
        }

        \ksort($allowed, \SORT_STRING);

        return $allowed;
    }

    /**
     * @param list<mixed> $methods
     * @return array<string, true>
     */
    private static function configuredMethods(array $methods): array
    {
        if (!\array_is_list($methods) || \count($methods) > self::MAX_ALLOWED_METHODS) {
            throw new \InvalidArgumentException('http-cors-allowed-methods-invalid');
        }

        $allowed = [];
        foreach ($methods as $method) {
            if (
                !\is_string($method)
                || !\in_array($method, self::SUPPORTED_METHODS, true)
                || isset($allowed[$method])
            ) {
                throw new \InvalidArgumentException('http-cors-allowed-methods-invalid');
            }

            $allowed[$method] = true;
        }

        \ksort($allowed, \SORT_STRING);

        return $allowed;
    }

    /**
     * @param list<mixed> $headers
     * @return list<string>
     */
    private static function configuredHeaders(
        array $headers,
        string $error,
        bool $exposed = false,
    ): array {
        if (!\array_is_list($headers) || \count($headers) > self::MAX_HEADER_NAMES) {
            throw new \InvalidArgumentException($error);
        }

        $normalized = [];
        foreach ($headers as $header) {
            if (
                !\is_string($header)
                || \strlen($header) > self::MAX_HEADER_NAME_BYTES
                || $header === '*'
                || !self::isFieldName($header)
            ) {
                throw new \InvalidArgumentException($error);
            }

            $name = \strtolower($header);
            if (
                \in_array($name, $normalized, true)
                || ($exposed && ($name === 'set-cookie' || $name === 'set-cookie2'))
            ) {
                throw new \InvalidArgumentException($error);
            }

            $normalized[] = $name;
        }

        \sort($normalized, \SORT_STRING);

        return $normalized;
    }

    /**
     * Validates a canonical serialized origin without normalizing its authority.
     */
    private static function isCanonicalOrigin(string $origin): bool
    {
        if ($origin === 'null') {
            return true;
        }

        if ($origin === '' || \strlen($origin) > self::MAX_ORIGIN_BYTES) {
            return false;
        }

        if (\str_starts_with($origin, 'http://')) {
            $authority = \substr($origin, 7);
            $defaultPort = '80';
        } elseif (\str_starts_with($origin, 'https://')) {
            $authority = \substr($origin, 8);
            $defaultPort = '443';
        } else {
            return false;
        }

        if ($authority === '' || \strpbrk($authority, '/?#@') !== false) {
            return false;
        }

        try {
            new TrustedHostPolicy([$authority]);
        } catch (\InvalidArgumentException) {
            return false;
        }

        return !self::hasExplicitPort($authority, $defaultPort);
    }

    private static function hasExplicitPort(string $authority, string $port): bool
    {
        if (\str_starts_with($authority, '[')) {
            $closingBracket = \strpos($authority, ']');

            return $closingBracket !== false && \substr($authority, $closingBracket + 1) === ':' . $port;
        }

        $separator = \strrpos($authority, ':');

        return $separator !== false && \substr($authority, $separator + 1) === $port;
    }

    private static function isFieldName(string $value): bool
    {
        return $value !== '' && \strspn($value, self::FIELD_NAME_CHARS) === \strlen($value);
    }

    /**
     * @return list<string>|null Normalized, deduplicated and sorted requested names.
     */
    private function requestedHeaders(ServerRequestInterface $request): ?array
    {
        $values = $request->getHeader('Access-Control-Request-Headers');
        if ($values === []) {
            return [];
        }

        $aggregateBytes = 0;
        $entryCount = 0;
        $requested = [];
        $firstValue = true;

        foreach ($values as $value) {
            if (!\is_string($value)) {
                return null;
            }

            $aggregateBytes += \strlen($value) + ($firstValue ? 0 : 1);
            $firstValue = false;

            if ($aggregateBytes > self::MAX_REQUESTED_HEADER_BYTES) {
                return null;
            }

            $offset = 0;
            $valueLength = \strlen($value);

            while (true) {
                $comma = \strpos($value, ',', $offset);
                $end = $comma === false ? $valueLength : $comma;
                $name = \trim(\substr($value, $offset, $end - $offset), " \t");

                ++$entryCount;
                if (
                    $entryCount > self::MAX_REQUESTED_HEADERS
                    || $name === '*'
                    || !self::isFieldName($name)
                ) {
                    return null;
                }

                $normalized = \strtolower($name);
                if (!\in_array($normalized, $this->allowedHeaders, true)) {
                    return null;
                }

                if (!\in_array($normalized, $requested, true)) {
                    $requested[] = $normalized;
                }

                if ($comma === false) {
                    break;
                }

                $offset = $comma + 1;
            }
        }

        \sort($requested, \SORT_STRING);

        return $requested;
    }
}
