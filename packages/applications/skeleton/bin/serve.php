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
 * Runs one consumer-owned PHP development server for an explicit HTTP target.
 *
 * A short TCP connection preflight rejects ports with an active listener.
 * It sends no HTTP request or application payload and closes immediately.
 * The child performs the final socket acquisition; a bind race is reported
 * by the child's exit. This command does not perform preparation. Cleanup
 * is limited to the directly owned child during supported orderly termination.
 */

if (\PHP_SAPI !== 'cli') {
    exit(1);
}

\set_error_handler(static function (): never {
    throw new \RuntimeException('http-serve-failed');
});

try {
    $options = parseOptions($argv);
    runServer(\dirname(__DIR__), $options);
} catch (\Throwable) {
    \restore_error_handler();
    @\fwrite(\STDERR, "http-serve-failed\n");
    exit(1);
}

\restore_error_handler();
exit(0);

/**
 * @param list<string> $argv
 * @return array{target: 'web'|'api', host: '127.0.0.1', port: int}
 */
function parseOptions(array $argv): array
{
    $options = [
        'target' => 'web',
        'host' => '127.0.0.1',
        'port' => '8080',
    ];
    $seen = [];

    foreach (\array_slice($argv, 1) as $argument) {
        if (
            \preg_match('/\A--(target|host|port)=(.+)\z/Ds', $argument, $parts) !== 1
            || isset($seen[$parts[1]])
        ) {
            throw new \InvalidArgumentException('http-serve-failed');
        }

        $options[$parts[1]] = $parts[2];
        $seen[$parts[1]] = true;
    }

    if (
        !\in_array($options['target'], ['web', 'api'], true)
        || !\in_array($options['host'], ['localhost', '127.0.0.1'], true)
        || \preg_match('/\A[0-9]+\z/D', $options['port']) !== 1
    ) {
        throw new \InvalidArgumentException('http-serve-failed');
    }

    $port = (int) $options['port'];

    if ($port < 1 || $port > 65535) {
        throw new \InvalidArgumentException('http-serve-failed');
    }

    return [
        'target' => $options['target'],
        'host' => '127.0.0.1',
        'port' => $port,
    ];
}

/**
 * @param array{target: 'web'|'api', host: '127.0.0.1', port: int} $options
 */
function runServer(string $applicationRoot, array $options): void
{
    // Admit every required lifecycle capability before acquiring a child.
    foreach (
        [
            'proc_open',
            'proc_get_status',
            'proc_terminate',
            'proc_close',
            'hrtime',
            'usleep',
            'stream_socket_client',
        ] as $function
    ) {
        if (!\function_exists($function)) {
            throw new \RuntimeException('http-serve-failed');
        }
    }

    $docroot = $applicationRoot . '/apps/' . $options['target'] . '/public';
    $entrypoint = $docroot . '/index.php';

    if (!\is_dir($docroot) || !\is_readable($docroot) || !\is_file($entrypoint) || !\is_readable($entrypoint)) {
        throw new \RuntimeException('http-serve-failed');
    }

    $connection = false;

    \set_error_handler(static fn (): bool => true);

    try {
        $connection = \stream_socket_client(
            'tcp://' . $options['host'] . ':' . $options['port'],
            $errorCode,
            $errorMessage,
            0.25,
            STREAM_CLIENT_CONNECT,
        );
    } finally {
        \restore_error_handler();
    }

    if (\is_resource($connection)) {
        \fclose($connection);

        throw new \RuntimeException('http-serve-failed');
    }

    $environment = \getenv();

    foreach (\array_keys($environment) as $name) {
        if (\strtoupper((string) $name) === 'PHP_CLI_SERVER_WORKERS') {
            unset($environment[$name]);
        }
    }

    $command = [
        \PHP_BINARY,
        '-d',
        'enable_post_data_reading=0',
        '-d',
        'expose_php=0',
        '-d',
        'display_errors=0',
        '-d',
        'html_errors=0',
        '-d',
        'auto_prepend_file=',
        '-d',
        'auto_append_file=',
        '-S',
        $options['host'] . ':' . $options['port'],
        '-t',
        $docroot,
        $entrypoint,
    ];
    $nullDevice = \PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDevice, 'r'],
        1 => ['file', $nullDevice, 'w'],
        2 => ['file', $nullDevice, 'w'],
    ];
    $stopRequested = installTerminationHandlers();

    if (terminationRequested($stopRequested)) {
        return;
    }

    // No intermediary shell, worker process, or diagnostic forwarding.
    $process = \proc_open(
        $command,
        $descriptors,
        $pipes,
        $applicationRoot,
        $environment,
        ['bypass_shell' => true],
    );

    if (!\is_resource($process)) {
        throw new \RuntimeException('http-serve-failed');
    }

    try {
        while (!terminationRequested($stopRequested)) {
            if (!\proc_get_status($process)['running']) {
                // An unsolicited exit includes bind failures; a reachable port
                // is never evidence that this child acquired the listener.
                if (!terminationRequested($stopRequested)) {
                    throw new \RuntimeException('http-serve-failed');
                }

                break;
            }

            \usleep(50_000);
        }
    } finally {
        stopServer($process);
    }
}

/**
 * @return \Closure(): bool
 */
function installTerminationHandlers(): \Closure
{
    $stopRequested = false;
    $handler = static function () use (&$stopRequested): void {
        $stopRequested = true;
    };
    $requested = static function () use (&$stopRequested): bool {
        return $stopRequested;
    };

    if (\PHP_OS_FAMILY === 'Windows') {
        if (\function_exists('sapi_windows_set_ctrl_handler') && !\sapi_windows_set_ctrl_handler($handler)) {
            throw new \RuntimeException('http-serve-failed');
        }

        return $requested;
    }

    // Signal interception is available only on CLI builds with PCNTL.
    if (\function_exists('pcntl_signal') && \function_exists('pcntl_async_signals')) {
        if (!\pcntl_signal(\SIGINT, $handler) || !\pcntl_signal(\SIGTERM, $handler)) {
            throw new \RuntimeException('http-serve-failed');
        }

        \pcntl_async_signals(true);
    }

    return $requested;
}

/**
 * Reads termination intent that may change asynchronously between calls.
 *
 * @param \Closure(): bool $requested
 * @phpstan-impure
 */
function terminationRequested(\Closure $requested): bool
{
    return $requested();
}

/**
 * @param resource $process
 */
function stopServer($process): void
{
    if (\proc_get_status($process)['running']) {
        signalServer($process, 15);

        if (!waitForServerExit($process)) {
            signalServer($process, 9);

            if (!waitForServerExit($process)) {
                // Do not perform an unbounded proc_close() on a live child.
                throw new \RuntimeException('http-serve-failed');
            }
        }
    }

    \proc_close($process);
}

/**
 * @param resource $process
 */
function signalServer($process, int $signal): void
{
    try {
        \proc_terminate($process, $signal);
    } catch (\Throwable) {
        // The process may have exited concurrently. Poll its owned handle
        // before deciding whether escalation or failure is necessary.
    }
}

/**
 * @param resource $process
 */
function waitForServerExit($process): bool
{
    $deadline = \hrtime(true) + 1_000_000_000;

    while (true) {
        $expired = \hrtime(true) >= $deadline;

        if (!\proc_get_status($process)['running']) {
            return true;
        }

        if ($expired) {
            return false;
        }

        \usleep(20_000);
    }
}
