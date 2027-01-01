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

namespace Coretsia\Tools\Tests\Integration;

use Coretsia\Tools\Tests\Integration\Support\SkeletonHttpConsumerFixture;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
final class SkeletonHttpDevelopmentCommandsTest extends TestCase
{
    public static function tearDownAfterClass(): void
    {
        SkeletonHttpConsumerFixture::removeTemplate();
        parent::tearDownAfterClass();
    }

    public function testDefaultSkeletonPreparesWebAndApiWithoutConsoleHttpRuntime(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            $configuration = SkeletonHttpConsumerFixture::readPhpArray($root . '/config/app.php');
            self::assertSame(['api', 'console', 'web'], $configuration['activeTargets']);
            self::assertSame('micro', $configuration['preset']);
            self::assertArrayNotHasKey('moduleOverrides', $configuration);

            $httpModules = [
                'core.foundation',
                'core.kernel',
                'platform.errors',
                'platform.http',
                'platform.http-app',
                'platform.logging',
                'platform.problem-details',
                'platform.redaction',
                'platform.routing',
            ];

            $expectedModules = [
                'api' => $httpModules,
                'console' => [
                    'core.foundation',
                    'core.kernel',
                    'platform.cli',
                    'platform.errors',
                    'platform.logging',
                    'platform.redaction',
                ],
                'web' => $httpModules,
            ];

            foreach ($expectedModules as $target => $modules) {
                $result = SkeletonHttpConsumerFixture::runPhpScript(
                    $root,
                    $root . '/coretsia',
                    ['debug:modules', '--target=' . $target, '--format=json'],
                );
                self::assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);

                $document = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
                self::assertSame('coretsia.cli-output@1', $document['schema'] ?? null);
                self::assertSame('debug:modules', $document['meta']['command'] ?? null);
                self::assertSame('success', $document['meta']['outcome'] ?? null);
                self::assertCount(1, $document['data']['records'] ?? []);

                $record = $document['data']['records'][0];
                self::assertSame('json', $record['type'] ?? null);

                $payload = $record['payload'] ?? null;
                self::assertIsArray($payload);
                self::assertSame($target, $payload['app_target'] ?? null);
                self::assertSame('micro', $payload['preset'] ?? null);
                self::assertSame('modules.debug', $payload['operation'] ?? null);
                self::assertSame('success', $payload['outcome'] ?? null);
                self::assertSame($modules, $payload['data']['enabled'] ?? null);
                self::assertSame([], $payload['data']['excluded'] ?? null);
            }

            self::assertFileExists($root . '/var/cache/web/current');
            self::assertFileExists($root . '/var/cache/api/current');
            self::assertDirectoryDoesNotExist($root . '/var/cache/console');
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testConsumerComposerSmokeHttpRunsAgainstAnExistingServerWithoutOwningItsLifecycle(): void
    {
        $root = SkeletonHttpConsumerFixture::create();
        $port = SkeletonHttpConsumerFixture::freePort();
        $process = null;
        $pipes = [];

        try {
            $docroot = $root . '/apps/web/public';
            $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
            $process = proc_open(
                [
                    PHP_BINARY,
                    '-d',
                    'enable_post_data_reading=0',
                    '-S',
                    '127.0.0.1:' . $port,
                    '-t',
                    $docroot,
                    $docroot . '/index.php',
                ],
                [0 => ['file', $nullDevice, 'r'], 1 => ['file', $nullDevice, 'w'], 2 => ['file', $nullDevice, 'w']],
                $pipes,
                sys_get_temp_dir(),
                null,
                ['bypass_shell' => true],
            );
            self::assertIsResource($process);
            $this->waitUntilSmokeSucceeds($root, 'web', $port, sys_get_temp_dir());

            $statusBefore = proc_get_status($process);
            self::assertTrue($statusBefore['running']);

            $composerSmoke = SkeletonHttpConsumerFixture::runComposer(
                $root,
                [
                    'smoke:http',
                    '--',
                    '--target=web',
                    '--host=localhost',
                    '--port=' . $port,
                    '--timeout=2',
                ],
                20,
            );
            self::assertSame(0, $composerSmoke['exitCode'], $composerSmoke['stdout'] . $composerSmoke['stderr']);

            $directSmoke = $this->runDirect(
                $root,
                $root . '/bin/smoke-http.php',
                ['--target=web', '--host=127.0.0.1', '--port=' . $port, '--timeout=2'],
                sys_get_temp_dir(),
            );
            self::assertSame(0, $directSmoke['exitCode']);
            self::assertSame('', $directSmoke['stdout']);
            self::assertSame('', $directSmoke['stderr']);

            $statusAfter = proc_get_status($process);
            self::assertTrue($statusAfter['running']);
            $this->assertPortAcceptsConnections($port);
        } finally {
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }

            $this->assertPortAvailable($port);
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testServeAndSmokeRejectMalformedOptionsWithExactSafeOutput(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            $serveCases = [
                ['--unknown=value'],
                ['--target'],
                ['--target='],
                ['--target=console'],
                ['--target=web', '--target=api'],
                ['--target=web', '--target=console'],
                ['--host='],
                ['--host=localhost', '--host=127.0.0.1'],
                ['--host=0.0.0.0'],
                ['--host=localhost:8080'],
                ['--port='],
                ['--port=8080', '--port=8081'],
                ['--port=0'],
                ['--port=65536'],
                ['--port=12.5'],
                ['--port=-1'],
                ['--port=１２３４'],
                ['--timeout=1'],
            ];

            foreach ($serveCases as $arguments) {
                $result = $this->runDirect(
                    $root,
                    $root . '/bin/serve.php',
                    $arguments,
                    sys_get_temp_dir(),
                );
                self::assertSame(1, $result['exitCode'], implode(' ', $arguments));
                self::assertSame('', $result['stdout'], implode(' ', $arguments));
                self::assertSame("http-serve-failed\n", $result['stderr'], implode(' ', $arguments));
            }

            $smokeCases = [
                ['--unknown=value'],
                ['--target'],
                ['--target='],
                ['--target=worker'],
                ['--target=web', '--target=api'],
                ['--host='],
                ['--host=localhost', '--host=127.0.0.1'],
                ['--host=0.0.0.0'],
                ['--host=localhost:8080'],
                ['--port='],
                ['--port=8080', '--port=8081'],
                ['--port=0'],
                ['--port=65536'],
                ['--port=12.5'],
                ['--port=-1'],
                ['--port=１２３４'],
                ['--timeout='],
                ['--timeout=0'],
                ['--timeout=61'],
                ['--timeout=1.5'],
                ['--timeout=abc'],
                ['--timeout=1', '--timeout=2'],
            ];

            foreach ($smokeCases as $arguments) {
                $result = $this->runDirect(
                    $root,
                    $root . '/bin/smoke-http.php',
                    $arguments,
                    sys_get_temp_dir(),
                );
                self::assertSame(1, $result['exitCode'], implode(' ', $arguments));
                self::assertSame('', $result['stdout'], implode(' ', $arguments));
                self::assertSame("http-smoke-failed\n", $result['stderr'], implode(' ', $arguments));
            }

            $unavailable = $this->runDirect(
                $root,
                $root . '/bin/smoke-http.php',
                [
                    '--target=web',
                    '--host=127.0.0.1',
                    '--port=' . SkeletonHttpConsumerFixture::freePort(),
                    '--timeout=1',
                ],
                sys_get_temp_dir(),
            );
            self::assertSame(1, $unavailable['exitCode']);
            self::assertSame('', $unavailable['stdout']);
            self::assertSame("http-smoke-failed\n", $unavailable['stderr']);
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testOccupiedPortFailsWithoutTerminatingTheUnrelatedListener(): void
    {
        $root = SkeletonHttpConsumerFixture::create();
        $port = SkeletonHttpConsumerFixture::freePort();
        $listener = stream_socket_server('tcp://127.0.0.1:' . $port, $errorCode, $errorMessage);
        self::assertIsResource($listener);

        try {
            $result = $this->runDirect(
                $root,
                $root . '/bin/serve.php',
                ['--target=web', '--host=127.0.0.1', '--port=' . $port],
                sys_get_temp_dir(),
                timeoutSeconds: 15,
            );
            self::assertSame(1, $result['exitCode']);
            self::assertSame('', $result['stdout']);
            self::assertSame("http-serve-failed\n", $result['stderr']);

            $client = stream_socket_client('tcp://127.0.0.1:' . $port, $clientErrorCode, $clientErrorMessage, 1);
            self::assertIsResource($client);
            fclose($client);
            self::assertIsResource($listener);
        } finally {
            fclose($listener);
            $this->assertPortAvailable($port);
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testMissingNativeProcessLifecycleCapabilitiesFailBeforeListenerAcquisition(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            foreach (
                [
                    'proc_get_status',
                    'proc_terminate',
                    'proc_open',
                    'proc_close',
                    'hrtime',
                    'usleep',
                    'stream_socket_client',
                ] as $function
            ) {
                $port = SkeletonHttpConsumerFixture::freePort();
                $result = $this->runDirect(
                    $root,
                    $root . '/bin/serve.php',
                    ['--target=web', '--port=' . $port],
                    sys_get_temp_dir(),
                    ini: ['disable_functions' => $function],
                );

                self::assertSame(1, $result['exitCode'], $function);
                self::assertSame('', $result['stdout'], $function);
                self::assertSame("http-serve-failed\n", $result['stderr'], $function);
                $this->assertPortAvailable($port);
            }
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testSupportedOrderlyTerminationCleansUpTheOwnedServerProcess(): void
    {
        $this->requireOrderlyTerminationSupport();

        $root = SkeletonHttpConsumerFixture::create();
        $port = SkeletonHttpConsumerFixture::freePort();
        $process = null;
        $pipes = [];

        try {
            [$process, $pipes] = $this->startServe(
                $root,
                ['--target=web', '--port=' . $port],
                sys_get_temp_dir(),
            );
            $this->waitUntilSmokeSucceeds($root, 'web', $port, sys_get_temp_dir());

            self::assertTrue($this->signalServe($process));
            $deadline = hrtime(true) + 5_000_000_000;
            $status = proc_get_status($process);

            while ($status['running'] && hrtime(true) < $deadline) {
                usleep(20_000);
                $status = proc_get_status($process);
            }

            self::assertFalse($status['running'], 'The development server did not terminate after SIGTERM.');
            $this->closeProcessPipes($pipes);
            $exitCode = proc_close($process);
            $process = null;
            self::assertSame(0, $status['exitcode'] >= 0 ? $status['exitcode'] : $exitCode);
            $this->assertPortAvailable($port);
        } finally {
            if (is_resource($process)) {
                $this->stopDirectServe($process, $pipes);
            }

            $this->assertPortAvailable($port);
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testComposerServeDisablesItsInheritedTimeoutAndPassesTargetHostAndPort(): void
    {
        $this->requireOrderlyTerminationSupport();
        $windows = PHP_OS_FAMILY === 'Windows';

        if (!$windows) {
            self::assertTrue(
                function_exists('posix_kill'),
                'The POSIX extension is required for process-group cleanup.',
            );
            self::assertTrue(
                is_executable('/usr/bin/setsid') || is_executable('/bin/setsid'),
                'A POSIX process-group launcher is required.',
            );
        }
        $composer = $windows ? $this->windowsComposerCommand() : [
            is_executable('/usr/bin/setsid') ? '/usr/bin/setsid' : '/bin/setsid',
            'composer',
        ];

        $root = SkeletonHttpConsumerFixture::create();
        $port = SkeletonHttpConsumerFixture::freePort();
        $process = null;
        $pipes = [];

        try {
            $manifestPath = $root . '/composer.json';
            $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
            $manifest['config']['process-timeout'] = 1;
            $manifestSource = json_encode(
                $manifest,
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
            ) . "\n";
            self::assertSame(strlen($manifestSource), file_put_contents($manifestPath, $manifestSource));

            $command = [
                ...$composer,
                'serve',
                '--',
                '--target=api',
                '--host=localhost',
                '--port=' . $port,
            ];
            $nullDevice = $windows ? 'NUL' : '/dev/null';
            $environment = getenv();
            $environment['COMPOSER_PROCESS_TIMEOUT'] = '1';
            $process = proc_open(
                $command,
                [
                    0 => ['file', $nullDevice, 'r'],
                    1 => ['file', $root . '/var/composer-serve.stdout', 'w'],
                    2 => ['file', $root . '/var/composer-serve.stderr', 'w'],
                ],
                $pipes,
                $root,
                $environment,
                ['bypass_shell' => true, 'create_process_group' => true],
            );
            self::assertIsResource($process);

            $this->waitUntilSmokeSucceeds($root, 'api', $port, $root);
            usleep(2_200_000);

            $smoke = SkeletonHttpConsumerFixture::runComposer(
                $root,
                [
                    'smoke:http',
                    '--',
                    '--target=api',
                    '--host=localhost',
                    '--port=' . $port,
                    '--timeout=2',
                ],
                20,
            );
            self::assertSame(0, $smoke['exitCode'], $smoke['stdout'] . $smoke['stderr']);
            self::assertTrue(proc_get_status($process)['running']);

            $context = stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true]]);
            $body = file_get_contents('http://127.0.0.1:' . $port . '/', false, $context);
            self::assertIsString($body);
            self::assertStringContainsString('Hello Coretsia', $body);
            self::assertStringContainsString('"message":"Hello Coretsia"', $body);
            self::assertTrue(proc_get_status($process)['running']);
        } finally {
            if (is_resource($process)) {
                $status = proc_get_status($process);
                $pid = $status['pid'];

                if ($status['running'] && is_int($pid) && $pid > 0) {
                    if ($windows) {
                        $this->signalServe($process);
                    } else {
                        @posix_kill(-$pid, 15);
                    }
                }

                $deadline = hrtime(true) + 5_000_000_000;

                while (proc_get_status($process)['running'] && hrtime(true) < $deadline) {
                    usleep(20_000);
                }

                if (proc_get_status($process)['running']) {
                    if ($windows) {
                        $this->terminateOwnedTree($process);
                    } else {
                        @posix_kill(-$pid, 9);
                    }
                }
                proc_close($process);
            }

            $this->assertPortAvailable($port);
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testCustomArtifactLocationIsConsumedThroughTheShippedFrontController(): void
    {
        $this->requireOrderlyTerminationSupport();
        $root = SkeletonHttpConsumerFixture::create();
        $port = SkeletonHttpConsumerFixture::freePort();
        $process = null;
        $pipes = [];

        try {
            $configuration = SkeletonHttpConsumerFixture::readPhpArray($root . '/config/app.php');
            $configuration['artifactsCacheDir'] = 'var/custom-http-cache';
            SkeletonHttpConsumerFixture::writePhpArray($root . '/config/app.php', $configuration);
            SkeletonHttpConsumerFixture::prepareTarget($root, 'api');
            self::assertFileExists($root . '/var/custom-http-cache/api/current');
            $this->removePath($root . '/var/cache/api');
            self::assertDirectoryDoesNotExist($root . '/var/cache/api');

            [$process, $pipes] = $this->startServe(
                $root,
                ['--target=api', '--host=127.0.0.1', '--port=' . $port],
                sys_get_temp_dir(),
            );
            $this->waitUntilSmokeSucceeds($root, 'api', $port, sys_get_temp_dir());

            $smoke = $this->runDirect(
                $root,
                $root . '/bin/smoke-http.php',
                ['--target=api', '--port=' . $port, '--timeout=2'],
                sys_get_temp_dir(),
            );
            self::assertSame(0, $smoke['exitCode']);
            self::assertSame('', $smoke['stdout']);
            self::assertSame('', $smoke['stderr']);
            $composerSmoke = SkeletonHttpConsumerFixture::runComposer(
                $root,
                ['smoke:http', '--', '--target=api', '--port=' . $port, '--timeout=2'],
                20,
            );
            self::assertSame(0, $composerSmoke['exitCode'], $composerSmoke['stdout'] . $composerSmoke['stderr']);

            $context = stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true]]);
            $body = file_get_contents('http://127.0.0.1:' . $port . '/', false, $context);
            self::assertIsString($body);
            self::assertStringContainsString('"message":"Hello Coretsia"', $body);
            self::assertDirectoryDoesNotExist($root . '/var/cache/api');
        } finally {
            if (is_resource($process)) {
                $this->stopDirectServe($process, $pipes);
            }

            $this->assertPortAvailable($port);
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testDevelopmentScriptsDoNotResolveOrOverrideArtifactCacheLocations(): void
    {
        $repoRoot = dirname(__DIR__, 3);
        $serve = file_get_contents($repoRoot . '/packages/applications/skeleton/bin/serve.php');
        $smoke = file_get_contents($repoRoot . '/packages/applications/skeleton/bin/smoke-http.php');
        $manifest = json_decode(
            (string) file_get_contents($repoRoot . '/packages/applications/skeleton/composer.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        self::assertIsString($serve);
        self::assertIsString($smoke);

        foreach (
            [
                'artifactsCacheDir',
                'artifactRoot',
                'ArtifactPathResolver',
                'ArtifactRuntimeInputResolver',
            ] as $forbidden
        ) {
            self::assertStringNotContainsString($forbidden, $serve);
            self::assertStringNotContainsString($forbidden, $smoke);
        }

        self::assertDoesNotMatchRegularExpression(
            '/\b(?:proc_[a-z_]+|exec|shell_exec|system|passthru|popen|pcntl_[a-z_]+|posix_[a-z_]+|sapi_windows_[a-z_]+|stream_socket_server)\s*\(/',
            $smoke,
        );
        self::assertStringNotContainsString("'-S'", $smoke);
        self::assertStringNotContainsString('"-S"', $smoke);
        self::assertStringContainsString("\$entrypoint = \$docroot . '/index.php';", $serve);
        self::assertStringContainsString("'-S',", $serve);
        self::assertStringContainsString("\$entrypoint,", $serve);
        self::assertArrayNotHasKey('process-timeout', $manifest['config'] ?? []);
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $ini
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function runDirect(
        string $root,
        string $script,
        array $arguments,
        string $workingDirectory,
        int $timeoutSeconds = 15,
        array $ini = [],
    ): array {
        return SkeletonHttpConsumerFixture::runPhpScript(
            $root,
            $script,
            $arguments,
            $timeoutSeconds,
            $workingDirectory,
            $ini,
        );
    }

    /** @param list<string> $arguments */
    private function startServe(string $root, array $arguments, string $workingDirectory): array
    {
        $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = proc_open(
            [PHP_BINARY, $root . '/bin/serve.php', ...$arguments],
            [
                0 => ['file', $nullDevice, 'r'],
                1 => ['file', $root . '/var/serve.stdout', 'w'],
                2 => ['file', $root . '/var/serve.stderr', 'w'],
            ],
            $pipes,
            $workingDirectory,
            null,
            ['bypass_shell' => true, 'create_process_group' => true],
        );
        self::assertIsResource($process);

        return [$process, []];
    }

    private function waitUntilSmokeSucceeds(string $root, string $target, int $port, string $workingDirectory): void
    {
        $deadline = hrtime(true) + 10_000_000_000;
        $last = null;

        do {
            $last = $this->runDirect(
                $root,
                $root . '/bin/smoke-http.php',
                ['--target=' . $target, '--host=127.0.0.1', '--port=' . $port, '--timeout=1'],
                $workingDirectory,
                timeoutSeconds: 3,
            );

            if ($last['exitCode'] === 0) {
                self::assertSame('', $last['stdout']);
                self::assertSame('', $last['stderr']);
                return;
            }

            usleep(50_000);
        } while (hrtime(true) < $deadline);

        self::fail('The development server did not become ready: ' . ($last['stderr'] ?? 'unknown failure'));
    }

    /** @param resource $process @param array<int, resource> $pipes */
    private function stopDirectServe($process, array $pipes): void
    {
        if (proc_get_status($process)['running']) {
            $this->signalServe($process);
            $deadline = hrtime(true) + 5_000_000_000;

            while (proc_get_status($process)['running'] && hrtime(true) < $deadline) {
                usleep(20_000);
            }

            if (proc_get_status($process)['running']) {
                $this->terminateOwnedTree($process);
            }
        }

        $this->closeProcessPipes($pipes);
        proc_close($process);
    }

    /** @param array<int, resource> $pipes */
    private function closeProcessPipes(array $pipes): void
    {
        foreach ([1, 2] as $index) {
            if (isset($pipes[$index]) && is_resource($pipes[$index])) {
                $this->readAvailable($pipes[$index]);
                fclose($pipes[$index]);
            }
        }
    }

    /** @param resource $stream */
    private function readAvailable($stream): string
    {
        $value = stream_get_contents($stream);

        return is_string($value) ? $value : '';
    }

    private function removePath(string $path): void
    {
        if (is_file($path) || is_link($path)) {
            self::assertTrue(unlink($path));
            return;
        }

        if (!is_dir($path)) {
            return;
        }

        foreach (new \FilesystemIterator($path) as $entry) {
            $this->removePath($entry->getPathname());
        }

        self::assertTrue(rmdir($path));
    }

    /** @return non-empty-list<string> */
    private function windowsComposerCommand(): array
    {
        $binary = getenv('COMPOSER_BINARY');
        $paths = is_string($binary) && $binary !== '' ? [$binary, dirname($binary) . '/composer.phar'] : [];
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            $paths[] = rtrim(trim($directory, '"'), '/\\') . '/composer.phar';
        }

        foreach ($paths as $path) {
            if (is_file($path) && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['phar', 'php'], true)) {
                return [PHP_BINARY, $path];
            }
        }

        self::fail('A directly launchable Composer PHP executable is required.');
    }

    private function requireOrderlyTerminationSupport(): void
    {
        $supported = PHP_OS_FAMILY === 'Windows'
            ? function_exists('sapi_windows_generate_ctrl_event') && function_exists('sapi_windows_set_ctrl_handler')
            : function_exists('pcntl_signal') && function_exists('pcntl_async_signals');

        self::assertTrue(
            $supported,
            'Orderly development-server cleanup is required.',
        );
    }

    /** @param resource $process */
    private function signalServe($process): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return @sapi_windows_generate_ctrl_event(PHP_WINDOWS_EVENT_CTRL_BREAK, proc_get_status($process)['pid']);
        }

        return proc_terminate($process, 15);
    }

    /** @param resource $process */
    private function terminateOwnedTree($process): void
    {
        $status = proc_get_status($process);
        if (!$status['running']) {
            return;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $pid = (int) $status['pid'];
            // Only this test's directly acquired process tree is eligible.
            $killer = proc_open(
                ['taskkill.exe', '/PID', (string) $pid, '/T', '/F'],
                [0 => ['file', 'NUL', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']],
                $pipes,
                null,
                null,
                ['bypass_shell' => true],
            );
            if (is_resource($killer)) {
                proc_close($killer);
            }

            return;
        }

        proc_terminate($process, 9);
    }

    private function assertPortAvailable(int $port): void
    {
        $listener = @stream_socket_server('tcp://127.0.0.1:' . $port, $errorCode, $errorMessage);
        self::assertIsResource($listener, 'The development server left its listener occupied.');
        fclose($listener);
    }

    private function assertPortAcceptsConnections(int $port): void
    {
        $client = stream_socket_client('tcp://127.0.0.1:' . $port, $errorCode, $errorMessage, 1);
        self::assertIsResource($client, 'The development server stopped after smoke verification.');
        fclose($client);
    }
}
