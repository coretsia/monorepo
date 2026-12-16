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

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\UriInterface;

/**
 * Classic SAPI request construction and finalized response emission.
 *
 * PHP and the web server own the transport representation and framing. Header
 * casing, wire order and fields already merged by SAPI cannot be reconstructed.
 * The supplied factories own the PSR message and stream implementations.
 */
final readonly class SapiTransport
{
    private const int CHUNK_BYTES = 8192;
    private const string TOKEN_PATTERN = '/\A[!#$%&\'*+.^_`|~0-9A-Za-z-]+\z/D';

    /** @var list<string> */
    private const array SERVER_PARAMETERS = [
        'REQUEST_METHOD',
        'REQUEST_URI',
        'SERVER_PROTOCOL',
        'SERVER_NAME',
        'SERVER_ADDR',
        'SERVER_PORT',
        'REMOTE_ADDR',
        'REMOTE_PORT',
        'HTTPS',
        'REQUEST_SCHEME',
        'CONTENT_TYPE',
        'CONTENT_LENGTH',
    ];

    public function __construct(
        private ServerRequestFactoryInterface $serverRequestFactory,
        private UriFactoryInterface $uriFactory,
        private StreamFactoryInterface $streamFactory,
    ) {
    }

    /**
     * Checks the effective PHP INI value without changing transport settings.
     *
     * An unavailable directive or an unrecognized value fails closed.
     *
     * @internal
     */
    public static function isPostDataReadingDisabled(string|false $value): bool
    {
        if ($value === false) {
            return false;
        }

        return \in_array(\strtolower($value), ['', '0', 'off', 'false', 'no'], true);
    }

    public function createRequest(): ServerRequestInterface
    {
        // Do not permit PHP to consume or parse the body before transport owns it.
        if (!self::isPostDataReadingDisabled(\ini_get('enable_post_data_reading'))) {
            throw SapiTransportException::notReady();
        }

        $resource = null;
        $stream = null;
        $transferred = false;
        $inputAdmitted = false;

        \set_error_handler(static function (): never {
            throw SapiTransportException::infrastructureFailure();
        });

        try {
            $server = $_SERVER;
            $method = self::serverString($server, 'REQUEST_METHOD');
            $target = self::serverString($server, 'REQUEST_URI');
            $protocol = self::serverString($server, 'SERVER_PROTOCOL');

            if (
                !self::isToken($method)
                || \preg_match('/\AHTTP\/(1\.[01]|2(?:\.0)?|3(?:\.0)?)\z/D', $protocol, $version) !== 1
            ) {
                throw SapiTransportException::invalidRequest();
            }

            [$path, $query] = self::requestTarget($target);
            $headers = self::requestHeaders($server);
            $scheme = self::scheme($server);
            if (!isset($headers['host']) && $version[1] !== '1.0') {
                throw SapiTransportException::invalidRequest();
            }

            $authority = $headers['host'] ?? self::serverAuthority($server, $scheme);
            [$host, $port] = self::authority($authority);
            $parameters = [];

            foreach (self::SERVER_PARAMETERS as $name) {
                if (\array_key_exists($name, $server)) {
                    $parameters[$name] = self::serverString($server, $name);
                }
            }

            $inputAdmitted = true;

            $uri = $this->uriFactory->createUri($scheme . '://' . $authority . $target);
            self::assertUri($uri, $scheme, $host, $port, $path, $query);

            $resource = \fopen('php://input', 'rb');

            if (!\is_resource($resource)) {
                throw SapiTransportException::infrastructureFailure();
            }

            $stream = $this->streamFactory->createStreamFromResource($resource);

            if (!$stream->isReadable()) {
                throw SapiTransportException::infrastructureFailure();
            }

            $request = $this->serverRequestFactory->createServerRequest($method, $uri, $parameters);
            $request = $request->withProtocolVersion($version[1]);
            $request = $request->withRequestTarget($target);
            $headers['host'] = $authority;

            foreach ($headers as $name => $value) {
                $request = $request->withHeader((string) $name, $value);
            }

            $request = $request->withQueryParams($_GET);
            $request = $request->withCookieParams($_COOKIE);
            $request = $request->withBody($stream);

            if (
                $request->getMethod() !== $method
                || $request->getRequestTarget() !== $target
                || $request->getProtocolVersion() !== $version[1]
                || $request->getBody() !== $stream
                || $request->getServerParams() !== $parameters
                || $request->getQueryParams() !== $_GET
                || $request->getCookieParams() !== $_COOKIE
            ) {
                throw SapiTransportException::infrastructureFailure();
            }

            self::assertUri($request->getUri(), $scheme, $host, $port, $path, $query);

            foreach ($headers as $name => $value) {
                if ($request->getHeader((string) $name) !== [$value]) {
                    throw SapiTransportException::infrastructureFailure();
                }
            }

            $transferred = true;

            return $request;
        } catch (SapiTransportException $exception) {
            if (!$inputAdmitted) {
                throw $exception;
            }

            // Factory and stream failures cannot establish client input or readiness failures.
            throw SapiTransportException::infrastructureFailure();
        } catch (\Throwable) {
            // A vendor exception does not establish invalid client input.
            throw SapiTransportException::infrastructureFailure();
        } finally {
            try {
                if (!$transferred) {
                    try {
                        $stream?->close();
                    } catch (\Throwable) {
                        // Still release the native resource if the factory did not.
                    }

                    if (\is_resource($resource)) {
                        \fclose($resource);
                    }
                }
            } finally {
                \restore_error_handler();
            }
        }
    }

    public function emit(ResponseInterface $response, string $requestMethod): void
    {
        if (self::outputCommitted()) {
            throw SapiTransportException::emissionCommitted();
        }

        $committed = false;
        \set_error_handler(static function (): never {
            throw SapiTransportException::emissionInvalid();
        });

        try {
            $status = $response->getStatusCode();

            if (
                !self::isToken($requestMethod)
                || $status < 200
                || $status > 599
                || ($requestMethod === 'CONNECT' && $status < 300)
            ) {
                throw SapiTransportException::emissionInvalid();
            }

            [$headers, $length] = self::responseHeaders($response, $status);
            $bodyless = $requestMethod === 'HEAD' || \in_array($status, [204, 205, 304], true);
            $body = null;

            if (!$bodyless) {
                $body = $response->getBody();
                self::prepareBody($body, $length);
            }

            if (self::outputCommitted()) {
                throw SapiTransportException::emissionCommitted();
            }

            // PHP otherwise appends default_charset to some explicit text
            // Content-Type fields. Preserve the effective response header and
            // restore the invocation-local SAPI setting before body emission.
            $charset = self::suppressDefaultCharset($headers);

            try {
                // Native publication is irreversible even while PHP buffers output.
                $committed = true;
                \header_remove();
                \http_response_code($status);

                foreach ($headers as $header) {
                    foreach ($header['values'] as $index => $value) {
                        \header($header['name'] . ': ' . $value, $index === 0, $status);
                    }
                }

                // Native Location handling must not select a different status.
                \http_response_code($status);
            } finally {
                if ($charset !== null && \ini_set('default_charset', $charset) === false) {
                    throw SapiTransportException::emissionInvalid();
                }
            }

            if ($body !== null) {
                self::emitBody($body, $length);
            }
        } catch (\Throwable) {
            throw $committed || self::outputCommitted()
                ? SapiTransportException::emissionCommitted()
                : SapiTransportException::emissionInvalid();
        } finally {
            \restore_error_handler();
        }
    }

    private static function isToken(string $value): bool
    {
        return \preg_match(self::TOKEN_PATTERN, $value) === 1;
    }

    private static function isHeaderValue(string $value): bool
    {
        return \preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $value) === 0;
    }

    /** @param array<string, mixed> $server */
    private static function serverString(array $server, string $name): string
    {
        $value = $server[$name] ?? null;

        if (!\is_string($value)) {
            throw SapiTransportException::invalidRequest();
        }

        return $value;
    }

    /** @return array{string, string} */
    private static function requestTarget(string $target): array
    {
        // Origin-form permits encoded pchar, slash, and query delimiters only.
        // No decoding or normalization is performed, including dot segments.
        if (
            \preg_match(
                '#\A/(?:[A-Za-z0-9._~!$&\'()*+,;=:@/-]|%[0-9A-Fa-f]{2})*(?:\?(?:[A-Za-z0-9._~!$&\'()*+,;=:@/?-]|%[0-9A-Fa-f]{2})*)?\z#D',
                $target,
            ) !== 1
        ) {
            throw SapiTransportException::invalidRequest();
        }

        $parts = \explode('?', $target, 2);

        return [$parts[0], $parts[1] ?? ''];
    }

    /**
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    private static function requestHeaders(array $server): array
    {
        $headers = [];
        $sources = [];

        foreach ($server as $source => $value) {
            if ($source === 'CONTENT_TYPE' || $source === 'CONTENT_LENGTH') {
                $name = \strtolower(\str_replace('_', '-', $source));
            } elseif (\is_string($source) && \str_starts_with($source, 'HTTP_')) {
                $name = \strtolower(\str_replace('_', '-', \substr($source, 5)));
            } else {
                continue;
            }

            if (!self::isToken($name) || !\is_string($value) || !self::isHeaderValue($value)) {
                throw SapiTransportException::invalidRequest();
            }

            if (\array_key_exists($name, $headers)) {
                $alternate = match ($name) {
                    'content-type' => ['CONTENT_TYPE', 'HTTP_CONTENT_TYPE'],
                    'content-length' => ['CONTENT_LENGTH', 'HTTP_CONTENT_LENGTH'],
                    default => [],
                };

                if (
                    !\in_array($source, $alternate, true)
                    || !\in_array($sources[$name], $alternate, true)
                    || $headers[$name] !== $value
                ) {
                    throw SapiTransportException::invalidRequest();
                }

                continue;
            }

            if ($name === 'content-length' && \preg_match('/\A[0-9]+\z/D', $value) !== 1) {
                throw SapiTransportException::invalidRequest();
            }

            $headers[$name] = $value;
            $sources[$name] = $source;
        }

        return $headers;
    }

    /** @param array<string, mixed> $server */
    private static function scheme(array $server): string
    {
        if (\array_key_exists('HTTPS', $server)) {
            return match (\strtolower(self::serverString($server, 'HTTPS'))) {
                'on', '1' => 'https',
                '', 'off', '0' => 'http',
                default => throw SapiTransportException::invalidRequest(),
            };
        }

        if (\array_key_exists('REQUEST_SCHEME', $server)) {
            return match (self::serverString($server, 'REQUEST_SCHEME')) {
                'http' => 'http',
                'https' => 'https',
                default => throw SapiTransportException::invalidRequest(),
            };
        }

        return 'http';
    }

    /** @param array<string, mixed> $server */
    private static function serverAuthority(array $server, string $scheme): string
    {
        $host = self::serverString($server, 'SERVER_NAME');
        $port = self::serverString($server, 'SERVER_PORT');

        if (\filter_var($host, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6) !== false) {
            $host = '[' . $host . ']';
        }

        [$host, $number] = self::authority($host . ':' . $port);

        return $number === self::defaultPort($scheme) ? $host : $host . ':' . $port;
    }

    /** @return array{string, int|null} */
    private static function authority(string $authority): array
    {
        if (\preg_match('/\A(\[[0-9A-Fa-f:.]+]|[A-Za-z0-9._~-]+)(?::([0-9]+))?\z/D', $authority, $parts) !== 1) {
            throw SapiTransportException::invalidRequest();
        }

        $host = $parts[1];

        if (
            \str_starts_with($host, '[') && \filter_var(
                \substr($host, 1, -1),
                \FILTER_VALIDATE_IP,
                \FILTER_FLAG_IPV6,
            ) === false
        ) {
            throw SapiTransportException::invalidRequest();
        }

        $port = isset($parts[2]) ? (int) $parts[2] : null;

        if ($port !== null && ($port < 1 || $port > 65535)) {
            throw SapiTransportException::invalidRequest();
        }

        return [$host, $port];
    }

    private static function defaultPort(string $scheme): int
    {
        return $scheme === 'https' ? 443 : 80;
    }

    private static function assertUri(
        UriInterface $uri,
        string $scheme,
        string $host,
        ?int $port,
        string $path,
        string $query,
    ): void {
        $effectivePort = $port ?? self::defaultPort($scheme);
        $actualPort = $uri->getPort() ?? self::defaultPort($scheme);
        $actualAuthority = $uri->getAuthority();
        $expectedAuthority = $uri->getHost() . ($uri->getPort() === null ? '' : ':' . $uri->getPort());

        // PSR-7 may lowercase a host and omit its default port. Neither is a
        // change of authority. The original Host field is admitted separately.
        if (
            $uri->getScheme() !== $scheme
            || \strtolower($uri->getHost()) !== \strtolower($host)
            || $actualPort !== $effectivePort
            || $actualAuthority !== $expectedAuthority
            || $uri->getUserInfo() !== ''
            || $uri->getFragment() !== ''
            || $uri->getPath() !== $path
            || $uri->getQuery() !== $query
        ) {
            throw SapiTransportException::infrastructureFailure();
        }
    }

    /**
     * @return array{list<array{name: string, values: list<string>}>, int|null}
     */
    private static function responseHeaders(ResponseInterface $response, int $status): array
    {
        $headers = [];
        $hopByHop = \array_fill_keys([
            'connection',
            'keep-alive',
            'proxy-authenticate',
            'proxy-authorization',
            'proxy-connection',
            'te',
            'trailer',
            'transfer-encoding',
            'upgrade',
        ], true);

        foreach ($response->getHeaders() as $name => $values) {
            // PHP array keys convert decimal field names to integers.
            $name = (string) $name;

            if (!self::isToken($name) || !\is_array($values) || !\array_is_list($values) || $values === []) {
                throw SapiTransportException::emissionInvalid();
            }

            $key = \strtolower($name);

            if ($key === 'status' || isset($headers[$key])) {
                throw SapiTransportException::emissionInvalid();
            }

            foreach ($values as $value) {
                if (!\is_string($value) || !self::isHeaderValue($value)) {
                    throw SapiTransportException::emissionInvalid();
                }

                if ($key === 'connection') {
                    foreach (\explode(',', $value) as $option) {
                        $option = \trim($option, " \t");

                        if (!self::isToken($option)) {
                            throw SapiTransportException::emissionInvalid();
                        }

                        $hopByHop[\strtolower($option)] = true;
                    }
                }
            }

            $headers[$key] = ['name' => $name, 'values' => $values];
        }

        $length = null;

        if (isset($headers['content-length'])) {
            $values = $headers['content-length']['values'];

            if (\count($values) !== 1 || \preg_match('/\A[0-9]+\z/D', $values[0]) !== 1) {
                throw SapiTransportException::emissionInvalid();
            }

            $digits = \ltrim($values[0], '0');
            $digits = $digits === '' ? '0' : $digits;
            $maximum = (string) \PHP_INT_MAX;

            if (
                \strlen($digits) > \strlen($maximum)
                || (\strlen($digits) === \strlen($maximum) && \strcmp($digits, $maximum) > 0)
            ) {
                throw SapiTransportException::emissionInvalid();
            }

            $length = (int) $digits;

            if ($status === 204 || ($status === 205 && $length !== 0)) {
                throw SapiTransportException::emissionInvalid();
            }
        }

        return [\array_values(\array_diff_key($headers, $hopByHop)), $length];
    }

    /**
     * @param list<array{name: string, values: list<string>}> $headers
     */
    private static function suppressDefaultCharset(array $headers): ?string
    {
        foreach ($headers as $header) {
            if (\strtolower($header['name']) !== 'content-type') {
                continue;
            }

            foreach ($header['values'] as $value) {
                if (!\str_starts_with(\strtolower(\ltrim($value, " \t")), 'text/')) {
                    continue;
                }

                $charset = \ini_get('default_charset');

                if ($charset === false || $charset === '') {
                    return null;
                }

                if (\ini_set('default_charset', '') === false) {
                    throw SapiTransportException::emissionInvalid();
                }

                return $charset;
            }
        }

        return null;
    }

    private static function prepareBody(StreamInterface $body, ?int $length): void
    {
        if (!$body->isReadable()) {
            throw SapiTransportException::emissionInvalid();
        }

        $seekable = $body->isSeekable();

        if ($seekable) {
            $body->rewind();
        }

        if ($length === null) {
            return;
        }

        $size = $body->getSize();

        if ($size !== null) {
            // Non-seekable streams may not report a position. In that case
            // the actual byte count is verified during bounded emission.
            try {
                $position = $seekable ? 0 : $body->tell();
            } catch (\Throwable) {
                return;
            }

            if ($position < 0 || $position > $size || $size - $position !== $length) {
                throw SapiTransportException::emissionInvalid();
            }
        }
    }

    private static function emitBody(StreamInterface $body, ?int $length): void
    {
        $remaining = $length;
        $emptyRead = false;

        while (!$body->eof()) {
            if ($emptyRead) {
                throw SapiTransportException::emissionInvalid();
            }

            $chunk = $body->read(self::CHUNK_BYTES);
            $bytes = \strlen($chunk);

            if ($bytes === 0) {
                $emptyRead = true;
                continue;
            }

            if ($bytes > self::CHUNK_BYTES || ($remaining !== null && $bytes > $remaining)) {
                throw SapiTransportException::emissionInvalid();
            }

            echo $chunk;

            if ($remaining !== null) {
                $remaining -= $bytes;
            }
        }

        if ($remaining !== null && $remaining !== 0) {
            throw SapiTransportException::emissionInvalid();
        }
    }

    private static function outputCommitted(): bool
    {
        if (\headers_sent()) {
            return true;
        }

        foreach (\ob_get_status(true) as $buffer) {
            if (($buffer['buffer_used'] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }
}
