#!/usr/bin/env php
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

/**
 * Read-only readiness check for an already running consumer development server.
 *
 * The target option selects the intended endpoint context; /_alive does not
 * authenticate the server's application target or prove home-route dispatch.
 */

\set_error_handler(static function (): never {
    throw new \RuntimeException('http-smoke-failed');
});

try {
    if (\PHP_SAPI !== 'cli') {
        throw new \RuntimeException('http-smoke-failed');
    }

    $options = parseOptions($argv);
    verifyAlive($options['host'], $options['port'], $options['timeout']);
} catch (\Throwable) {
    \restore_error_handler();
    \fwrite(\STDERR, "http-smoke-failed\n");
    exit(1);
}

\restore_error_handler();
exit(0);

/**
 * @param list<string> $argv
 * @return array{target: 'web'|'api', host: '127.0.0.1', port: int, timeout: int}
 */
function parseOptions(array $argv): array
{
    $options = [
        'target' => 'web',
        'host' => '127.0.0.1',
        'port' => '8080',
        'timeout' => '5',
    ];
    $seen = [];

    foreach (\array_slice($argv, 1) as $argument) {
        if (
            \preg_match('/\A--(target|host|port|timeout)=(.+)\z/Ds', $argument, $parts) !== 1
            || isset($seen[$parts[1]])
        ) {
            throw new \InvalidArgumentException('http-smoke-failed');
        }

        $options[$parts[1]] = $parts[2];
        $seen[$parts[1]] = true;
    }

    if (
        !\in_array($options['target'], ['web', 'api'], true)
        || !\in_array($options['host'], ['localhost', '127.0.0.1'], true)
    ) {
        throw new \InvalidArgumentException('http-smoke-failed');
    }

    return [
        'target' => $options['target'],
        'host' => '127.0.0.1',
        'port' => decimalOption($options['port'], 65535),
        'timeout' => decimalOption($options['timeout'], 60),
    ];
}

function decimalOption(string $value, int $maximum): int
{
    if (\preg_match('/\A[0-9]+\z/D', $value) !== 1) {
        throw new \InvalidArgumentException('http-smoke-failed');
    }

    $number = (int) $value;

    if ($number < 1 || $number > $maximum) {
        throw new \InvalidArgumentException('http-smoke-failed');
    }

    return $number;
}

function verifyAlive(string $host, int $port, int $timeout): void
{
    if (
        !\in_array(\ini_get('allow_url_fopen'), ['1', 'On'], true)
        || !\in_array('http', \stream_get_wrappers(), true)
    ) {
        throw new \RuntimeException('http-smoke-failed');
    }

    $context = \stream_context_create([
        'http' => [
            'method' => 'GET',
            'protocol_version' => 1.1,
            'header' => ['Connection: close'],
            'follow_location' => 0,
            'max_redirects' => 0,
            'ignore_errors' => true,
            'timeout' => (float) $timeout,
        ],
    ]);
    $stream = \fopen('http://' . $host . ':' . $port . '/_alive', 'rb', false, $context);

    if (!\is_resource($stream)) {
        throw new \RuntimeException('http-smoke-failed');
    }

    try {
        if (!\stream_set_timeout($stream, $timeout)) {
            throw new \RuntimeException('http-smoke-failed');
        }

        $metadata = \stream_get_meta_data($stream);
        assertAliveHeaders($metadata['wrapper_data'] ?? null);

        // Read only the five expected bytes and at most one additional byte.
        $body = \stream_get_contents($stream, 6);
        $metadata = \stream_get_meta_data($stream);

        if ($body !== 'ALIVE' || $metadata['timed_out'] || !\feof($stream)) {
            throw new \RuntimeException('http-smoke-failed');
        }
    } finally {
        \fclose($stream);
    }
}

/**
 * Checks the native wrapper's parsed response metadata, not raw HTTP framing.
 */
function assertAliveHeaders(mixed $lines): void
{
    if (!\is_array($lines) || !\array_is_list($lines)) {
        throw new \RuntimeException('http-smoke-failed');
    }

    $status = null;
    $headers = [];

    foreach ($lines as $line) {
        if (!\is_string($line)) {
            throw new \RuntimeException('http-smoke-failed');
        }

        if (\preg_match('/\AHTTP\/[0-9]+(?:\.[0-9]+)? ([0-9]{3})(?:[ \t].*)?\z/D', $line, $parts) === 1) {
            if ($status !== null && ($status < 100 || $status >= 200 || $status === 101)) {
                throw new \RuntimeException('http-smoke-failed');
            }

            $status = (int) $parts[1];
            $headers = [];
            continue;
        }

        $parts = \explode(':', $line, 2);

        if ($status === null || \count($parts) !== 2) {
            throw new \RuntimeException('http-smoke-failed');
        }

        $name = \strtolower($parts[0]);

        if (!\in_array($name, ['content-type', 'cache-control', 'content-length'], true)) {
            continue;
        }

        if (isset($headers[$name])) {
            throw new \RuntimeException('http-smoke-failed');
        }

        $headers[$name] = \trim($parts[1], " \t");
    }

    if (
        $status !== 200
        || ($headers['content-type'] ?? null) !== 'text/plain; charset=utf-8'
        || ($headers['cache-control'] ?? null) !== 'no-store'
        || (isset($headers['content-length']) && \preg_match('/\A0*5\z/D', $headers['content-length']) !== 1)
    ) {
        throw new \RuntimeException('http-smoke-failed');
    }
}
