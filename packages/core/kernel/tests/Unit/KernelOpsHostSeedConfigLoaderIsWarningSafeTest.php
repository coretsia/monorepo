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

namespace Coretsia\Kernel\Tests\Unit;

use Coretsia\Foundation\Module\FoundationModule;
use Coretsia\Kernel\Config\Source\ComposerPackageInstallPathResolver;
use Coretsia\Kernel\Module\KernelModule;
use Coretsia\Kernel\Ops\KernelOpsHostSeedConfigLoader;
use PHPUnit\Framework\TestCase;

final class KernelOpsHostSeedConfigLoaderIsWarningSafeTest extends TestCase
{
    private string $temporaryDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->temporaryDirectory = \sys_get_temp_dir()
            . '/coretsia-kernel-ops-seed-config-loader-'
            . \bin2hex(\random_bytes(8));

        \mkdir($this->temporaryDirectory, 0777, true);
    }

    protected function tearDown(): void
    {
        self::removeTree($this->temporaryDirectory);

        parent::tearDown();
    }

    public function testMissingFoundationSeedConfigFailsDeterministicallyWithoutWarningOutput(): void
    {
        $foundationRoot = $this->packageRoot('foundation');
        $kernelRoot = $this->packageRoot('kernel');

        $this->writeConfig(
            $kernelRoot . '/config/kernel.php',
            <<<'PHP'
<?php

declare(strict_types=1);

return [
    'fixture' => true,
];
PHP,
        );

        $loader = $this->loader(
            foundationRoot: $foundationRoot,
            kernelRoot: $kernelRoot,
        );

        $outerWarnings = [];

        \set_error_handler(
            static function (
                int $severity,
                string $message,
                string $_file,
                int $_line,
            ) use (&$outerWarnings): bool {
                $outerWarnings[] = [$severity, $message];

                return true;
            },
        );

        \ob_start();

        try {
            $exception = $this->assertSafeFailure(
                loader: $loader,
                forbiddenNeedles: [
                    $foundationRoot,
                    $kernelRoot,
                    'foundation.php',
                ],
            );
        } finally {
            $output = (string) \ob_get_clean();
            \restore_error_handler();
        }

        self::assertSame('', $output);
        self::assertSame([], $outerWarnings);
        self::assertNull($exception->getPrevious());
    }

    public function testWarningFromInjectedKernelSeedConfigFailsDeterministicallyWithoutWarningOutput(): void
    {
        $foundationRoot = $this->packageRoot('foundation');
        $kernelRoot = $this->packageRoot('kernel');

        $this->writeValidFoundationConfig($foundationRoot);
        $this->writeConfig(
            $kernelRoot . '/config/kernel.php',
            <<<'PHP'
<?php

declare(strict_types=1);

\trigger_error('raw-kernel-seed-warning-value', E_USER_WARNING);

return [
    'fixture' => true,
];
PHP,
        );

        $loader = $this->loader(
            foundationRoot: $foundationRoot,
            kernelRoot: $kernelRoot,
        );

        $outerWarnings = [];

        \set_error_handler(
            static function (
                int $severity,
                string $message,
                string $_file,
                int $_line,
            ) use (&$outerWarnings): bool {
                $outerWarnings[] = [$severity, $message];

                return true;
            },
        );

        \ob_start();

        try {
            $exception = $this->assertSafeFailure(
                loader: $loader,
                forbiddenNeedles: [
                    'raw-kernel-seed-warning-value',
                    $foundationRoot,
                    $kernelRoot,
                    'config/kernel.php',
                ],
            );
        } finally {
            $output = (string) \ob_get_clean();
            \restore_error_handler();
        }

        self::assertSame('', $output);
        self::assertSame([], $outerWarnings);
        self::assertNull($exception->getPrevious());
    }

    public function testThrowableFromSeedConfigIsNotExposedVerbatim(): void
    {
        $foundationRoot = $this->packageRoot('foundation');
        $kernelRoot = $this->packageRoot('kernel');
        $rawSecret = 'raw-seed-config-secret-value';
        $absolutePath = $kernelRoot . '/private/credential.txt';

        $this->writeValidFoundationConfig($foundationRoot);
        $this->writeConfig(
            $kernelRoot . '/config/kernel.php',
            '<?php declare(strict_types=1); throw new \RuntimeException('
            . \var_export($rawSecret . ' ' . $absolutePath, true)
            . ');',
        );

        $exception = $this->assertSafeFailure(
            loader: $this->loader(
                foundationRoot: $foundationRoot,
                kernelRoot: $kernelRoot,
            ),
            forbiddenNeedles: [
                $rawSecret,
                $absolutePath,
                $foundationRoot,
                $kernelRoot,
            ],
        );

        self::assertNull($exception->getPrevious());
    }

    public function testPreviousPhpErrorHandlerIsRestoredAfterSeedConfigFailure(): void
    {
        $foundationRoot = $this->packageRoot('foundation');
        $kernelRoot = $this->packageRoot('kernel');

        $this->writeValidFoundationConfig($foundationRoot);
        $this->writeConfig(
            $kernelRoot . '/config/kernel.php',
            <<<'PHP'
<?php

declare(strict_types=1);

\trigger_error('inner-kernel-seed-warning', E_USER_WARNING);

return [];
PHP,
        );

        $captured = [];

        \set_error_handler(
            static function (
                int $severity,
                string $message,
                string $_file,
                int $_line,
            ) use (&$captured): bool {
                $captured[] = [$severity, $message];

                return true;
            },
        );

        try {
            $this->assertSafeFailure(
                loader: $this->loader(
                    foundationRoot: $foundationRoot,
                    kernelRoot: $kernelRoot,
                ),
                forbiddenNeedles: [
                    'inner-kernel-seed-warning',
                    $foundationRoot,
                    $kernelRoot,
                ],
            );

            \trigger_error('outer-handler-restored-probe', E_USER_WARNING);
        } finally {
            \restore_error_handler();
        }

        self::assertSame(
            [
                [\E_USER_WARNING, 'outer-handler-restored-probe'],
            ],
            $captured,
        );
    }

    public function testSilentLoadingPreservesExactSeedConfigurationAndCallerState(): void
    {
        $this->assertIsolatedLoading('', '', success: true);
        $this->assertIsolatedLoading('', '', success: true, defaultHandler: true);
    }

    public function testUnsafePackageConfigEvaluationFailsWithoutDiagnosticLeakage(): void
    {
        foreach (
            [
                'echo "raw-seed-config-diagnostic";',
                'echo "raw-seed-config-diagnostic"; throw new \RuntimeException("raw-secret");',
                'echo "raw-seed-config-diagnostic"; \trigger_error("raw-secret", E_USER_ERROR);',
                'echo "raw-seed-config-diagnostic"; \ob_flush();',
                '\ob_end_clean(); echo "raw-seed-config-diagnostic";',
                '\ob_end_clean(); \ob_start();',
                '\ob_start(static function (): never { throw new \RuntimeException("raw-handler-secret"); }); echo "raw-seed-config-diagnostic";',
                'try { \trigger_error("raw-secret", E_USER_WARNING); } catch (\Throwable) {}',
                'return 123;',
                'return ["invalid-list"];',
                'return ["fixture" => true, 0 => true];',
            ] as $source
        ) {
            $this->assertIsolatedLoading($source, '', evaluations: ['foundation']);
            $this->assertIsolatedLoading('', $source);
        }
    }

    public function testUnsafeErrorHandlerChangesPreserveCallerStackAndMasks(): void
    {
        foreach (
            [
                '\restore_error_handler();',
                '\set_error_handler(static fn (): bool => true);',
                '\set_error_handler(null);',
                '\set_error_handler(null); \trigger_error("raw-native-warning", E_USER_WARNING);',
                '\set_error_handler($GLOBALS["seedCallerHandler"]);',
                '\restore_error_handler(); \restore_error_handler();',
                'for ($i = 0; $i < 250; ++$i) { \set_error_handler(static fn (): bool => true); }',
            ] as $source
        ) {
            $this->assertIsolatedLoading('', $source);
        }

        $this->assertIsolatedLoading('', '\set_error_handler(null);', defaultHandler: true);
        $this->assertIsolatedLoading(
            '',
            '\set_error_handler(null); \trigger_error("raw-native-warning", E_USER_WARNING);',
            defaultHandler: true,
        );
        $this->assertIsolatedLoading(
            '',
            '\restore_error_handler(); \restore_error_handler();',
            defaultHandler: true,
        );
    }

    public function testErrorHandlerCleanupIsBoundedWhenAdditionalFramesExceedTheLimit(): void
    {
        // Beyond the supported unwind boundary the operation must fail promptly.
        // The isolated process owns any unrecoverable remaining handler frames.
        $this->assertIsolatedLoading(
            '',
            '$GLOBALS["seedOverflowHandler"] = static fn (): bool => true; '
            . 'for ($i = 0; $i < 300; ++$i) { \set_error_handler($GLOBALS["seedOverflowHandler"]); }',
            beyondUnwindLimit: true,
        );
    }

    public function testComposerInstallPathDiagnosticsFailBeforePackageEvaluation(): void
    {
        foreach (['foundation-warning', 'foundation-output', 'kernel-warning', 'kernel-output'] as $mode) {
            $this->assertIsolatedLoading('', '', metadataMode: $mode, evaluations: []);
        }
    }

    /** @param list<string> $evaluations */
    private function assertIsolatedLoading(
        string $foundationSource,
        string $kernelSource,
        bool $success = false,
        bool $defaultHandler = false,
        string $metadataMode = 'silent',
        array $evaluations = ['foundation', 'kernel'],
        bool $beyondUnwindLimit = false,
    ): void {
        $foundationRoot = $this->packageRoot('foundation-' . \bin2hex(\random_bytes(4)));
        $kernelRoot = $this->packageRoot('kernel-' . \bin2hex(\random_bytes(4)));

        foreach (
            [
                'foundation' => [$foundationRoot, $foundationSource],
                'kernel' => [$kernelRoot, $kernelSource],
            ] as $name => [$root, $source]
        ) {
            $this->writeConfig(
                $root . '/config/' . $name . '.php',
                '<?php declare(strict_types=1); $GLOBALS["seedEvaluations"][] = ' . \var_export($name, true) . '; '
                . $source . "\nreturn ['fixture' => " . \var_export($name, true) . '];',
            );
        }

        $scriptPath = $this->temporaryDirectory . '/seed-loader-child.php';
        $stdoutPath = $this->temporaryDirectory . '/stdout.txt';
        $stderrPath = $this->temporaryDirectory . '/stderr.txt';
        $this->writeConfig(
            $scriptPath,
            <<<'PHP_CHILD'
<?php

declare(strict_types=1);

namespace Composer {
    final class InstalledVersions
    {
        public static array $calls = [];

        public static function getInstallPath(string $package): string
        {
            self::$calls[] = $package;
            $name = match ($package) {
                'coretsia/core-foundation' => 'foundation',
                'coretsia/core-kernel' => 'kernel',
            };

            if ($GLOBALS['seedMetadataMode'] === $name . '-warning') {
                \trigger_error('raw-installed-path-warning', E_USER_WARNING);
            }

            if ($GLOBALS['seedMetadataMode'] === $name . '-output') {
                echo 'raw-installed-path-output';
            }

            return $GLOBALS['seedPackageRoots'][$name];
        }
    }
}

namespace {
    use Composer\InstalledVersions;
    use Coretsia\Kernel\Config\Source\ComposerPackageInstallPathResolver;
    use Coretsia\Kernel\Ops\KernelOpsHostSeedConfigLoader;

    $coreRoot = $argv[1];
    require $coreRoot . '/foundation/src/Module/FoundationModule.php';
    require $coreRoot . '/kernel/src/Module/KernelModule.php';
    require $coreRoot . '/kernel/src/Config/Exception/ConfigInvalidException.php';
    require $coreRoot . '/kernel/src/Config/Source/ComposerPackageInstallPathResolver.php';
    require $coreRoot . '/kernel/src/Ops/KernelOpsHostSeedConfigLoader.php';

    $GLOBALS['seedPackageRoots'] = ['foundation' => $argv[2], 'kernel' => $argv[3]];
    $GLOBALS['seedMetadataMode'] = $argv[4];
    $GLOBALS['seedEvaluations'] = [];
    $success = $argv[5] === '1';
    $defaultHandler = $argv[6] === '1';
    $evaluations = $argv[7] === '' ? [] : \explode(',', $argv[7]);
    $beyondUnwindLimit = $argv[8] === '1';

    $check = static function (bool $condition, string $message): void {
        if (!$condition) {
            throw new \LogicException($message);
        }
    };
    $currentHandler = static function (): mixed {
        $handler = \set_error_handler(static fn (): bool => true);
        \restore_error_handler();

        return $handler;
    };
    $captured = [];
    $lower = static function (int $severity) use (&$captured): bool {
        $captured[] = ['lower', $severity];

        return true;
    };
    $upper = static function (int $severity) use (&$captured): bool {
        $captured[] = ['upper', $severity];

        return true;
    };
    $GLOBALS['seedCallerHandler'] = $upper;
    $reporting = E_ALL & ~E_USER_DEPRECATED;
    \error_reporting($reporting);

    if (!$defaultHandler) {
        \set_error_handler($lower, E_USER_WARNING);
        \set_error_handler($upper, E_USER_NOTICE);
    }

    $initialLevel = \ob_get_level();
    \ob_start();
    echo 'caller-owned-content';
    $callerLevel = \ob_get_level();
    $loader = new KernelOpsHostSeedConfigLoader(new ComposerPackageInstallPathResolver());

    try {
        $result = $loader->load();
        $check($success, 'unsafe-loading-accepted');
        $check($result === ['foundation' => ['fixture' => 'foundation'], 'kernel' => ['fixture' => 'kernel']], 'seed-return-shape-invalid');
    } catch (\RuntimeException $exception) {
        $check(!$success, 'silent-loading-failed');
        $check($exception->getMessage() === 'kernel-ops-host-seed-config-load-failed', 'failure-message-invalid');
        $check($exception->getPrevious() === null, 'previous-throwable-retained');
    }

    $check(\ob_get_level() === $callerLevel, 'output-buffer-level-changed');
    $check(\ob_get_contents() === 'caller-owned-content', 'caller-output-changed');
    \ob_end_clean();
    $check(\ob_get_level() === $initialLevel, 'loader-output-buffer-retained');
    $check($captured === [], 'diagnostic-reached-caller-handler');
    $check(\error_reporting() === $reporting, 'error-reporting-changed');
    $check($GLOBALS['seedEvaluations'] === $evaluations, 'package-evaluation-order-invalid');
    $expectedPackages = \str_starts_with($argv[4], 'foundation-')
        ? ['coretsia/core-foundation']
        : ['coretsia/core-foundation', 'coretsia/core-kernel'];
    $check(InstalledVersions::$calls === $expectedPackages, 'package-resolution-order-invalid');

    if ($beyondUnwindLimit) {
        $remainingFrames = 0;

        while ($remainingFrames < 300 && $currentHandler() === $GLOBALS['seedOverflowHandler']) {
            \restore_error_handler();
            ++$remainingFrames;
        }

        // The 256-frame unwind budget includes the cleanup handler itself.
        $check($remainingFrames === 45, 'error-handler-unwind-budget-invalid');

        exit(0);
    }

    if ($defaultHandler) {
        $check($currentHandler() === null, 'default-handler-not-restored');
        \restore_error_handler();
        $check($currentHandler() === null, 'hidden-loader-handler-retained');

        exit(0);
    }

    $check($currentHandler() === $upper, 'upper-handler-not-restored');
    \error_reporting(0);
    \trigger_error('mask-probe', E_USER_WARNING);
    \trigger_error('mask-probe', E_USER_NOTICE);
    \restore_error_handler();
    $check($currentHandler() === $lower, 'lower-handler-not-restored');
    \trigger_error('mask-probe', E_USER_NOTICE);
    \trigger_error('mask-probe', E_USER_WARNING);
    \restore_error_handler();
    $check($currentHandler() === null, 'hidden-loader-handler-retained');
    \error_reporting($reporting);
    $check($captured === [['upper', E_USER_NOTICE], ['lower', E_USER_WARNING]], 'caller-handler-masks-changed');
}
PHP_CHILD,
        );

        self::assertTrue(\function_exists('proc_open'));
        $process = \proc_open(
            [
                \PHP_BINARY,
                '-d',
                'display_errors=1',
                '-d',
                'log_errors=1',
                '-d',
                'error_log=',
                $scriptPath,
                \dirname(__DIR__, 3),
                $foundationRoot,
                $kernelRoot,
                $metadataMode,
                $success ? '1' : '0',
                $defaultHandler ? '1' : '0',
                \implode(',', $evaluations),
                $beyondUnwindLimit ? '1' : '0',
            ],
            [0 => ['pipe', 'r'], 1 => ['file', $stdoutPath, 'w'], 2 => ['file', $stderrPath, 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        \fclose($pipes[0]);

        try {
            $deadline = \microtime(true) + 10.0;

            do {
                $status = \proc_get_status($process);

                if (!$status['running']) {
                    break;
                }

                \usleep(10_000);
            } while (\microtime(true) < $deadline);

            self::assertFalse($status['running'], 'Seed loader subprocess did not terminate.');
            $exitCode = $status['exitcode'];
        } finally {
            if (\proc_get_status($process)['running']) {
                \proc_terminate($process, 9);
            }

            \proc_close($process);
        }

        $stdout = \file_get_contents($stdoutPath);
        $stderr = \file_get_contents($stderrPath);
        self::assertSame(0, $exitCode, (string) $stderr . (string) $stdout);
        self::assertSame('', $stdout);
        self::assertSame('', $stderr);
    }

    private function loader(
        string $foundationRoot,
        string $kernelRoot,
    ): KernelOpsHostSeedConfigLoader {
        return new KernelOpsHostSeedConfigLoader(
            new ComposerPackageInstallPathResolver(
                installRoots: [
                    FoundationModule::COMPOSER_PACKAGE => $foundationRoot,
                    KernelModule::COMPOSER_PACKAGE => $kernelRoot,
                ],
            ),
        );
    }

    private function packageRoot(string $name): string
    {
        $root = $this->temporaryDirectory . '/' . $name;

        \mkdir($root, 0777, true);

        return $root;
    }

    private function writeValidFoundationConfig(string $foundationRoot): void
    {
        $this->writeConfig(
            $foundationRoot . '/config/foundation.php',
            <<<'PHP'
<?php

declare(strict_types=1);

return [
    'fixture' => true,
];
PHP,
        );
    }

    private function writeConfig(string $path, string $source): void
    {
        $directory = \dirname($path);

        if (!\is_dir($directory)) {
            \mkdir($directory, 0777, true);
        }

        self::assertNotFalse(\file_put_contents($path, $source));
    }

    /**
     * @param list<string> $forbiddenNeedles
     */
    private function assertSafeFailure(
        KernelOpsHostSeedConfigLoader $loader,
        array $forbiddenNeedles,
    ): \RuntimeException {
        try {
            $loader->load();

            self::fail('Expected Kernel Ops seed config loading to fail.');
        } catch (\RuntimeException $exception) {
            self::assertSame(
                'kernel-ops-host-seed-config-load-failed',
                $exception->getMessage(),
            );
            self::assertNull($exception->getPrevious());

            foreach ($forbiddenNeedles as $needle) {
                self::assertStringNotContainsString(
                    $needle,
                    $exception->getMessage(),
                );
            }

            return $exception;
        }
    }

    private static function removeTree(string $path): void
    {
        if (!\is_dir($path)) {
            return;
        }

        $items = \scandir($path);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $itemPath = $path . '/' . $item;

            if (\is_dir($itemPath)) {
                self::removeTree($itemPath);

                continue;
            }

            @\unlink($itemPath);
        }

        @\rmdir($path);
    }
}
