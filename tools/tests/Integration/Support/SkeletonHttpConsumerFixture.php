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

namespace Coretsia\Tools\Tests\Integration\Support;

use Composer\InstalledVersions;
use Coretsia\Kernel\DependencySync\Process\DependencySyncProcessRunner;
use RuntimeException;

/**
 * Creates isolated consumer copies from the shipped Skeleton distribution.
 *
 * Templates use copied local package repositories. The synchronized template
 * includes an installed vendor tree; the uninstalled template contains only
 * the project files and the resolved Composer lock.
 */
final class SkeletonHttpConsumerFixture
{
    public const string DEFAULT_NYHOLM_VERSION = '1.8.3';

    private static ?string $templateRoot = null;
    private static ?string $unpreparedTemplateRoot = null;

    private function __construct()
    {
    }

    public static function create(): string
    {
        $template = self::template(true);
        $root = self::temporaryRoot('coretsia-skeleton-http-consumer');

        try {
            self::copyTree($template, $root);
            self::prepareTarget($root, 'web');
            self::prepareTarget($root, 'api');

            return $root;
        } catch (\Throwable $exception) {
            self::remove($root);
            throw $exception;
        }
    }

    /**
     * Creates a locked consumer before Composer installation, DependencySync or artifact preparation.
     */
    public static function createUninstalled(): string
    {
        $template = self::template(false);
        $root = self::temporaryRoot('coretsia-skeleton-http-consumer');

        try {
            self::copyTree($template, $root);

            return $root;
        } catch (\Throwable $exception) {
            self::remove($root);
            throw $exception;
        }
    }

    public static function remove(string $root): void
    {
        if (!is_dir($root) && !is_file($root) && !is_link($root)) {
            return;
        }

        self::removePath($root);
    }

    public static function removeTemplate(): void
    {
        if (self::$templateRoot !== null) {
            self::remove(self::$templateRoot);
            self::$templateRoot = null;
        }

        if (self::$unpreparedTemplateRoot !== null) {
            self::remove(self::$unpreparedTemplateRoot);
            self::$unpreparedTemplateRoot = null;
        }
    }

    /** @param list<string> $arguments */
    public static function runComposer(
        string $root,
        array $arguments,
        int $timeoutSeconds = 300,
    ): array {
        return new DependencySyncProcessRunner()->runComposer(
            $root,
            $arguments,
            $timeoutSeconds,
        );
    }

    /** @param list<string> $arguments */
    public static function runPhpScript(
        string $root,
        string $script,
        array $arguments = [],
        int $timeoutSeconds = 120,
        ?string $workingDirectory = null,
        array $ini = [],
    ): array {
        // File-backed capture avoids blocking Windows proc_open pipes and
        // keeps stdout and stderr independent on every supported platform.
        $capture = self::temporaryRoot('coretsia-skeleton-http-process');
        $stdoutPath = $capture . '/stdout';
        $stderrPath = $capture . '/stderr';
        $process = null;

        try {
            $process = proc_open(
                [PHP_BINARY, ...self::iniArguments($ini), $script, ...$arguments],
                [
                    0 => ['pipe', 'r'],
                    1 => ['file', $stdoutPath, 'w'],
                    2 => ['file', $stderrPath, 'w'],
                ],
                $pipes,
                $workingDirectory ?? $root,
                null,
                ['bypass_shell' => true],
            );

            if (!is_resource($process)) {
                throw new RuntimeException('skeleton-http-test-process-start-failed');
            }

            fclose($pipes[0]);
            $deadline = hrtime(true) + ($timeoutSeconds * 1_000_000_000);

            do {
                $status = proc_get_status($process);
                if (!$status['running']) {
                    break;
                }

                if (hrtime(true) >= $deadline) {
                    throw new RuntimeException('skeleton-http-test-process-timeout');
                }

                usleep(10_000);
            } while (true);

            $exitCode = $status['exitcode'];
            $closed = proc_close($process);
            $process = null;

            $stdout = file_get_contents($stdoutPath);
            $stderr = file_get_contents($stderrPath);

            if (!is_string($stdout) || !is_string($stderr)) {
                throw new RuntimeException('skeleton-http-test-process-capture-failed');
            }

            return [
                'exitCode' => $exitCode >= 0 ? $exitCode : $closed,
                'stdout' => $stdout,
                'stderr' => $stderr,
            ];
        } finally {
            if (is_resource($process)) {
                if (proc_get_status($process)['running']) {
                    proc_terminate($process, 15);
                    usleep(100_000);
                    if (proc_get_status($process)['running']) {
                        proc_terminate($process, 9);
                    }
                }
                proc_close($process);
            }
            self::remove($capture);
        }
    }

    /**
     * @param array<string, mixed> $configuration
     */
    public static function writePhpArray(string $path, array $configuration): void
    {
        self::write(
            $path,
            "<?php\n\nreturn " . var_export($configuration, true) . ";\n",
        );
    }

    /** @return array<string, mixed> */
    public static function readPhpArray(string $path): array
    {
        $value = require $path;

        if (!is_array($value)) {
            throw new RuntimeException('skeleton-http-test-config-invalid');
        }

        return $value;
    }

    public static function prepareTarget(string $root, string $target): void
    {
        if (!in_array($target, ['web', 'api'], true)) {
            throw new RuntimeException('skeleton-http-test-target-invalid');
        }

        $result = self::runPhpScript(
            $root,
            $root . '/coretsia',
            ['workflow:run', 'prepare-' . $target],
            300,
        );

        if ($result['exitCode'] !== 0) {
            throw new RuntimeException(
                'skeleton-http-test-preparation-failed:'
                . $target
                . ':'
                . $result['stdout']
                . $result['stderr'],
            );
        }
    }

    /** @return array{exitCode: int, stdout: string, stderr: string} */
    public static function request(
        string $root,
        string $target,
        string $method = 'GET',
        array $ini = [],
    ): array {
        if (!in_array($target, ['web', 'api'], true)) {
            throw new RuntimeException('skeleton-http-test-target-invalid');
        }

        $script = $root . '/var/http-front-controller-probe.php';
        $server = [
            'REQUEST_METHOD' => $method,
            'REQUEST_URI' => '/',
            'SERVER_PROTOCOL' => 'HTTP/1.1',
            'SERVER_NAME' => '127.0.0.1',
            'SERVER_PORT' => '8080',
            'SERVER_ADDR' => '127.0.0.1',
            'REMOTE_ADDR' => '127.0.0.1',
            'REMOTE_PORT' => '12345',
            'HTTP_HOST' => '127.0.0.1:8080',
        ];
        self::write(
            $script,
            "<?php\n"
            . '$_SERVER = '
            . var_export($server, true)
            . ";\n"
            . 'require '
            . var_export($root . '/apps/' . $target . '/public/index.php', true)
            . ";\n"
            . 'fwrite(STDERR, "CORETSIA_HTTP_STATUS:" . http_response_code() . "\n");'
            . "\n",
        );

        return self::runPhpScript($root, $script, ini: [
            'enable_post_data_reading' => '0',
            'display_errors' => 'stderr',
            'log_errors' => '1',
            'error_log' => '',
            'html_errors' => '0',
            'error_reporting' => '-1',
            ...$ini,
        ]);
    }

    /** @return array{status: int, headers: array<string, string>, body: string, diagnostics: string} */
    public static function requestOverHttp(
        string $root,
        string $target,
        string $method,
        string $body = '',
    ): array {
        if (
            !in_array($target, ['web', 'api'], true)
            || !in_array($method, ['GET', 'HEAD', 'POST'], true)
            || ($method !== 'POST' && $body !== '')
        ) {
            throw new RuntimeException('skeleton-http-test-request-invalid');
        }

        $capture = self::temporaryRoot('coretsia-skeleton-http-wire');
        $port = self::freePort();
        $docroot = $root . '/apps/' . $target . '/public';
        $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $environment = getenv();
        foreach (array_keys($environment) as $name) {
            if (strtoupper((string) $name) === 'PHP_CLI_SERVER_WORKERS') {
                unset($environment[$name]);
            }
        }
        $process = null;

        try {
            $process = proc_open(
                [
                    PHP_BINARY,
                    '-d',
                    'enable_post_data_reading=0',
                    '-d',
                    'display_errors=0',
                    '-d',
                    'html_errors=0',
                    '-d',
                    'log_errors=1',
                    '-d',
                    'error_reporting=-1',
                    '-d',
                    'error_log=' . $capture . '/errors',
                    '-S',
                    '127.0.0.1:' . $port,
                    '-t',
                    $docroot,
                    $docroot . '/index.php',
                ],
                [
                    0 => ['file', $nullDevice, 'r'],
                    1 => ['file', $capture . '/stdout', 'w'],
                    2 => ['file', $capture . '/stderr', 'w'],
                ],
                $pipes,
                $root,
                $environment,
                ['bypass_shell' => true],
            );
            if (!is_resource($process)) {
                throw new RuntimeException('skeleton-http-test-server-start-failed');
            }

            $deadline = hrtime(true) + 10_000_000_000;
            do {
                if (!proc_get_status($process)['running']) {
                    throw new RuntimeException('skeleton-http-test-server-exited');
                }
                $socket = @stream_socket_client('tcp://127.0.0.1:' . $port, $errorCode, $errorMessage, 0.2);
                if (is_resource($socket)) {
                    break;
                }
                usleep(20_000);
            } while (hrtime(true) < $deadline);

            if (!is_resource($socket)) {
                throw new RuntimeException('skeleton-http-test-server-timeout');
            }

            try {
                stream_set_timeout($socket, 5);
                $request = $method
                    . " / HTTP/1.1\r\n"
                    . 'Host: 127.0.0.1:' . $port . "\r\n"
                    . "Connection: close\r\n";

                if ($method === 'POST') {
                    $request .= "Content-Type: application/octet-stream\r\n"
                        . 'Content-Length: ' . strlen($body) . "\r\n";
                }

                $payload = $request . "\r\n" . $body;
                $payloadLength = strlen($payload);
                $writtenBytes = 0;

                while ($writtenBytes < $payloadLength) {
                    $written = fwrite($socket, substr($payload, $writtenBytes));

                    if (!is_int($written) || $written < 1) {
                        throw new RuntimeException('skeleton-http-test-request-write-failed');
                    }

                    $writtenBytes += $written;
                }
                $raw = stream_get_contents($socket);
                $metadata = stream_get_meta_data($socket);
                if (!is_string($raw) || $metadata['timed_out']) {
                    throw new RuntimeException('skeleton-http-test-response-read-failed');
                }
            } finally {
                fclose($socket);
            }

            $parts = explode("\r\n\r\n", $raw, 2);
            if (count($parts) !== 2 || preg_match('/\AHTTP\/1\.[01] ([0-9]{3}) /', $parts[0], $matches) !== 1) {
                throw new RuntimeException('skeleton-http-test-response-invalid');
            }
            $headers = [];
            foreach (array_slice(explode("\r\n", $parts[0]), 1) as $line) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower($name)] = trim($value);
            }
            $diagnostics = is_file($capture . '/errors') ? file_get_contents($capture . '/errors') : '';
            if (!is_string($diagnostics)) {
                throw new RuntimeException('skeleton-http-test-diagnostics-read-failed');
            }

            $response = [
                'status' => (int) $matches[1],
                'headers' => $headers,
                'body' => $parts[1],
                'diagnostics' => $diagnostics,
            ];
        } finally {
            if (is_resource($process)) {
                if (proc_get_status($process)['running']) {
                    proc_terminate($process);
                    usleep(100_000);
                    if (proc_get_status($process)['running']) {
                        proc_terminate($process, 9);
                    }
                }
                proc_close($process);
            }
            self::remove($capture);
        }

        return $response;
    }

    public static function freePort(): int
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);

        if (!is_resource($server)) {
            throw new RuntimeException('skeleton-http-test-port-allocation-failed');
        }

        $name = stream_socket_get_name($server, false);
        fclose($server);

        if (!is_string($name) || preg_match('/:(\d+)\z/D', $name, $parts) !== 1) {
            throw new RuntimeException('skeleton-http-test-port-allocation-failed');
        }

        return (int) $parts[1];
    }

    private static function template(bool $synchronize): string
    {
        $cachedRoot = $synchronize ? self::$templateRoot : self::$unpreparedTemplateRoot;

        if ($cachedRoot !== null && is_dir($cachedRoot)) {
            return $cachedRoot;
        }

        $repoRoot = dirname(__DIR__, 4);
        $skeletonRoot = $repoRoot . '/packages/applications/skeleton';
        $templateRoot = self::temporaryRoot('coretsia-skeleton-http-template');
        $repositoryRoot = $templateRoot . '/repository';

        try {
            self::copyTree($skeletonRoot, $templateRoot, ['var', 'vendor', 'composer.lock', '.git']);
            self::ensureDirectory($repositoryRoot);

            $release = json_decode(
                (string) file_get_contents($repoRoot . '/tools/release/release-line.json'),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
            $version = is_array($release) && is_string($release['publicConstraint'] ?? null)
                ? substr($release['publicConstraint'], 1)
                : null;

            if (!is_string($version) || $version === '') {
                throw new RuntimeException('skeleton-http-test-release-line-invalid');
            }

            $repositories = self::copyCoretsiaPackages($repoRoot, $repositoryRoot, $version);
            $repositories = [...$repositories, ...self::copyInstalledPsrContracts($repositoryRoot)];

            $manifest = json_decode(
                (string) file_get_contents($skeletonRoot . '/composer.json'),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            if (!is_array($manifest)) {
                throw new RuntimeException('skeleton-http-test-manifest-invalid');
            }

            // Keep Packagist available for consumer-owned concrete PSR-7/17 implementations.
            $manifest['repositories'] = $repositories;
            self::write(
                $templateRoot . '/composer.json',
                json_encode(
                    $manifest,
                    JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
                ) . "\n",
            );

            $update = self::runComposer($templateRoot, [
                'update',
                ...($synchronize ? [] : ['--no-install']),
                '--with=nyholm/psr7:' . self::DEFAULT_NYHOLM_VERSION,
                '--prefer-dist',
                '--no-interaction',
                '--no-plugins',
                '--no-scripts',
                '--no-ansi',
                '--no-progress',
            ]);

            if ($update['exitCode'] !== 0 || $update['timedOut']) {
                throw new RuntimeException(
                    'skeleton-http-test-composer-update-failed:'
                    . $update['stdout']
                    . $update['stderr'],
                );
            }

            if ($synchronize) {
                $synchronization = self::runPhpScript(
                    $templateRoot,
                    $templateRoot . '/coretsia',
                    ['apply'],
                    300,
                );

                if ($synchronization['exitCode'] !== 0) {
                    throw new RuntimeException(
                        'skeleton-http-test-dependency-sync-failed:'
                        . $synchronization['stdout']
                        . $synchronization['stderr'],
                    );
                }

                self::$templateRoot = $templateRoot;
            } else {
                self::$unpreparedTemplateRoot = $templateRoot;
            }

            return $templateRoot;
        } catch (\Throwable $exception) {
            self::remove($templateRoot);
            throw $exception;
        }
    }

    /** @return list<array<string, mixed>> */
    private static function copyCoretsiaPackages(
        string $repoRoot,
        string $repositoryRoot,
        string $version,
    ): array {
        $repositories = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($repoRoot . '/packages', \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $item) {
            if (!$item->isFile() || $item->getFilename() !== 'composer.json') {
                continue;
            }

            $relativeManifest = str_replace(
                '\\',
                '/',
                substr($item->getPathname(), strlen(rtrim($repoRoot . '/packages', '/\\')) + 1),
            );

            if ($relativeManifest !== 'framework/composer.json' && count(explode('/', $relativeManifest)) !== 3) {
                continue;
            }

            $packageRoot = dirname($item->getPathname());
            $manifest = json_decode(
                (string) file_get_contents($item->getPathname()),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            if (
                !is_array($manifest)
                || !is_string($manifest['name'] ?? null)
                || !str_starts_with($manifest['name'], 'coretsia/')
                || ($manifest['type'] ?? null) === 'project'
            ) {
                continue;
            }

            $name = $manifest['name'];
            $directory = 'coretsia-' . str_replace('/', '-', substr($name, strlen('coretsia/')));
            $destination = $repositoryRoot . '/' . $directory;
            self::copyTree($packageRoot, $destination);

            $repositories[] = [
                'type' => 'path',
                'url' => 'repository/' . $directory,
                'options' => [
                    'symlink' => false,
                    'versions' => [$name => $version],
                ],
            ];
        }

        return $repositories;
    }

    /** @return list<array<string, mixed>> */
    private static function copyInstalledPsrContracts(string $repositoryRoot): array
    {
        $repositories = [];

        // Concrete PSR-7/17 implementations are resolved by Composer, not copied from the monorepo vendor.
        foreach (
            [
                'psr/clock',
                'psr/container',
                'psr/http-factory',
                'psr/http-message',
                'psr/http-server-handler',
                'psr/http-server-middleware',
                'psr/log',
            ] as $name
        ) {
            $source = InstalledVersions::getInstallPath($name);
            $version = InstalledVersions::getPrettyVersion($name);

            if (!is_string($source) || !is_dir($source) || !is_string($version) || $version === '') {
                throw new RuntimeException('skeleton-http-test-required-dependency-unavailable:' . $name);
            }

            $directory = 'external-' . str_replace('/', '-', $name);
            self::copyTree($source, $repositoryRoot . '/' . $directory);
            $repositories[] = [
                'type' => 'path',
                'url' => 'repository/' . $directory,
                'options' => [
                    'symlink' => false,
                    'versions' => [$name => $version],
                ],
            ];
        }

        return $repositories;
    }

    /** @return list<string> */
    private static function iniArguments(array $ini): array
    {
        $arguments = [];

        foreach ($ini as $name => $value) {
            if (!is_string($name) || !is_string($value)) {
                throw new RuntimeException('skeleton-http-test-ini-invalid');
            }

            $arguments[] = '-d';
            $arguments[] = $name . '=' . $value;
        }

        return $arguments;
    }

    private static function temporaryRoot(string $prefix): string
    {
        $root = rtrim(sys_get_temp_dir(), '/\\') . '/' . $prefix . '-' . bin2hex(random_bytes(8));
        self::ensureDirectory($root);

        return $root;
    }

    private static function ensureDirectory(string $path): void
    {
        if (!is_dir($path) && !mkdir($path, 0777, true) && !is_dir($path)) {
            throw new RuntimeException('skeleton-http-test-directory-create-failed');
        }
    }

    private static function write(string $path, string $content): void
    {
        self::ensureDirectory(dirname($path));

        if (file_put_contents($path, $content) !== strlen($content)) {
            throw new RuntimeException('skeleton-http-test-file-write-failed');
        }
    }

    /**
     * @param list<string> $excludedDirectories
     */
    private static function copyTree(
        string $source,
        string $destination,
        array $excludedDirectories = [],
    ): void {
        if (!is_dir($source)) {
            throw new RuntimeException('skeleton-http-test-copy-source-missing');
        }

        self::ensureDirectory($destination);
        $base = rtrim($source, '/\\');
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $item) {
            $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($base) + 1));
            $firstSegment = explode('/', $relative, 2)[0];

            if (in_array($firstSegment, $excludedDirectories, true)) {
                continue;
            }

            $target = $destination . '/' . $relative;

            if ($item->isDir()) {
                self::ensureDirectory($target);
                continue;
            }

            self::ensureDirectory(dirname($target));

            if (is_link($item->getPathname())) {
                $resolved = realpath($item->getPathname());

                if (!is_string($resolved) || !is_file($resolved)) {
                    continue;
                }

                $sourceFile = $resolved;
            } else {
                $sourceFile = $item->getPathname();
            }

            if (!copy($sourceFile, $target)) {
                throw new RuntimeException('skeleton-http-test-copy-failed');
            }
        }
    }

    private static function removePath(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            if (!unlink($path)) {
                throw new RuntimeException('skeleton-http-test-cleanup-failed');
            }

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        foreach (new \FilesystemIterator($path) as $entry) {
            self::removePath($entry->getPathname());
        }

        if (!rmdir($path)) {
            throw new RuntimeException('skeleton-http-test-cleanup-failed');
        }
    }
}
