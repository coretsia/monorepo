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

namespace Coretsia\Kernel\Tests\Integration;

use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\Boot\BootstrapOverridesLoader;
use Coretsia\Kernel\Boot\Exception\BootstrapException;
use PHPUnit\Framework\TestCase;

final class BootstrapOverridesLoaderReadsOnlyAppPhpTest extends TestCase
{
    private static int $sequence = 0;

    public function testReadsApplicationConfigAppPhpWhenPresentAndAllowsOnlyBootOverrides(): void
    {
        $applicationRoot = self::createApplicationRoot('reads-app-php');

        try {
            self::writePhpArrayFile($applicationRoot . '/config/app.php', [
                'appEnv' => 'staging',
                'preset' => 'micro',
                'presets' => [
                    'worker' => 'enterprise',
                    'web' => 'express',
                    'console' => 'hybrid',
                    'api' => 'micro',
                ],
                'debug' => true,
            ]);

            self::writeThrowingPhpFile(
                $applicationRoot . '/config/modules.php',
                'modules-php-must-not-be-read',
            );

            $overrides = self::loader()->load(
                new BootstrapInput(
                    applicationRoot: $applicationRoot,
                    appTarget: AppTarget::Api,
                ),
            );

            self::assertSame(
                [
                    'appEnv' => 'staging',
                    'preset' => 'micro',
                    'presets' => [
                        'api' => 'micro',
                        'console' => 'hybrid',
                        'web' => 'express',
                        'worker' => 'enterprise',
                    ],
                    'debug' => true,
                ],
                $overrides,
            );
        } finally {
            self::removeDirectory($applicationRoot);
        }
    }

    public function testAcceptsPartialPresetsMap(): void
    {
        $applicationRoot = self::createApplicationRoot('partial-presets');

        try {
            self::writePhpArrayFile($applicationRoot . '/config/app.php', [
                'presets' => [
                    'worker' => 'enterprise',
                    'api' => 'micro',
                ],
            ]);

            $overrides = self::loader()->load(
                new BootstrapInput(
                    applicationRoot: $applicationRoot,
                    appTarget: AppTarget::Worker,
                ),
            );

            self::assertSame(
                [
                    'presets' => [
                        'api' => 'micro',
                        'worker' => 'enterprise',
                    ],
                ],
                $overrides,
            );
        } finally {
            self::removeDirectory($applicationRoot);
        }
    }

    public function testEmptyPresetsMapBehavesAsAbsent(): void
    {
        $applicationRoot = self::createApplicationRoot('empty-presets');

        try {
            self::writePhpArrayFile($applicationRoot . '/config/app.php', [
                'presets' => [],
            ]);

            $overrides = self::loader()->load(
                new BootstrapInput(
                    applicationRoot: $applicationRoot,
                    appTarget: AppTarget::Console,
                ),
            );

            self::assertSame([], $overrides);
        } finally {
            self::removeDirectory($applicationRoot);
        }
    }

    public function testDoesNotReadApplicationConfigModulesPhp(): void
    {
        $applicationRoot = self::createApplicationRoot('does-not-read-modules-php');

        try {
            self::writeThrowingPhpFile(
                $applicationRoot . '/config/modules.php',
                'modules-php-must-not-be-read',
            );

            $overrides = self::loader()->load(
                new BootstrapInput(
                    applicationRoot: $applicationRoot,
                    appTarget: AppTarget::Web,
                ),
            );

            self::assertSame([], $overrides);
        } finally {
            self::removeDirectory($applicationRoot);
        }
    }

    public function testRejectsNonArrayAppPhpReturnValueDeterministically(): void
    {
        $applicationRoot = self::createApplicationRoot('non-array-return');

        try {
            self::writePhpReturnFile(
                $applicationRoot . '/config/app.php',
                "'unsafe-token Authorization Cookie session_id password SELECT * FROM users /tmp/coretsia-secret'",
            );

            self::assertInvalidOverridesWithoutLeaking(
                applicationRoot: $applicationRoot,
                appTarget: AppTarget::Api,
                forbiddenFragments: [
                    'unsafe-token',
                    'Authorization',
                    'Cookie',
                    'session_id',
                    'password',
                    'SELECT * FROM users',
                    '/tmp/coretsia-secret',
                    $applicationRoot,
                ],
            );
        } finally {
            self::removeDirectory($applicationRoot);
        }
    }

    public function testUnknownOverrideKeysFailDeterministicallyAndDoNotLeakRawOverrideValues(): void
    {
        $applicationRoot = self::createApplicationRoot('unknown-keys');

        $unsafeValue = 'unsafe-token Authorization Cookie session_id password SELECT * FROM users /tmp/coretsia-secret';

        try {
            self::writePhpArrayFile($applicationRoot . '/config/app.php', [
                'appEnv' => 'local',
                'unknownKey' => $unsafeValue,
            ]);

            self::writeThrowingPhpFile(
                $applicationRoot . '/config/modules.php',
                'modules-php-must-not-be-read',
            );

            self::assertInvalidOverridesWithoutLeaking(
                applicationRoot: $applicationRoot,
                appTarget: AppTarget::Console,
                forbiddenFragments: [
                    'unknownKey',
                    $unsafeValue,
                    'unsafe-token',
                    'Authorization',
                    'Cookie',
                    'session_id',
                    'password',
                    'SELECT * FROM users',
                    '/tmp/coretsia-secret',
                    $applicationRoot,
                ],
            );
        } finally {
            self::removeDirectory($applicationRoot);
        }
    }

    public function testUnknownPresetsAppTargetKeysFailDeterministicallyAndDoNotLeakRawValues(): void
    {
        $applicationRoot = self::createApplicationRoot('unknown-presets-app-target');

        $unsafeValue = 'unsafe-preset Authorization Cookie SECRET /tmp/coretsia-secret';

        try {
            self::writePhpArrayFile($applicationRoot . '/config/app.php', [
                'presets' => [
                    'admin' => $unsafeValue,
                ],
            ]);

            self::writeThrowingPhpFile(
                $applicationRoot . '/config/modules.php',
                'modules-php-must-not-be-read',
            );

            self::assertInvalidOverridesWithoutLeaking(
                applicationRoot: $applicationRoot,
                appTarget: AppTarget::Api,
                forbiddenFragments: [
                    'admin',
                    $unsafeValue,
                    'unsafe-preset',
                    'Authorization',
                    'Cookie',
                    'SECRET',
                    '/tmp/coretsia-secret',
                    $applicationRoot,
                ],
            );
        } finally {
            self::removeDirectory($applicationRoot);
        }
    }

    public function testRejectsPresetsListSequenceWithoutLeakingRawValues(): void
    {
        $applicationRoot = self::createApplicationRoot('presets-list');

        try {
            self::writePhpArrayFile($applicationRoot . '/config/app.php', [
                'presets' => [
                    'micro',
                    'express',
                    'unsafe-preset Authorization /tmp/coretsia-secret',
                ],
            ]);

            self::assertInvalidOverridesWithoutLeaking(
                applicationRoot: $applicationRoot,
                appTarget: AppTarget::Worker,
                forbiddenFragments: [
                    'unsafe-preset',
                    'Authorization',
                    '/tmp/coretsia-secret',
                    $applicationRoot,
                ],
            );
        } finally {
            self::removeDirectory($applicationRoot);
        }
    }

    public function testRejectsInvalidPresetsValuesWithoutLeakingRawValues(): void
    {
        $cases = [
            'non-string-preset-value' => [
                'value' => 123,
                'forbiddenFragments' => [
                    $this->name(),
                ],
            ],
            'empty-preset-value' => [
                'value' => '',
                'forbiddenFragments' => [
                    $this->name(),
                ],
            ],
            'unsafe-preset-value' => [
                'value' => "invalid-preset\nAuthorization Bearer SECRET /tmp/coretsia-secret",
                'forbiddenFragments' => [
                    'invalid-preset',
                    'Authorization',
                    'Bearer',
                    'SECRET',
                    '/tmp/coretsia-secret',
                ],
            ],
            'trimmed-preset-value' => [
                'value' => ' micro ',
                'forbiddenFragments' => [
                    ' micro ',
                ],
            ],
        ];

        foreach ($cases as $case => $fixture) {
            $applicationRoot = self::createApplicationRoot($case);

            try {
                self::writePhpArrayFile($applicationRoot . '/config/app.php', [
                    'presets' => [
                        'api' => $fixture['value'],
                    ],
                ]);

                self::assertInvalidOverridesWithoutLeaking(
                    applicationRoot: $applicationRoot,
                    appTarget: AppTarget::Api,
                    forbiddenFragments: [
                        ...$fixture['forbiddenFragments'],
                        $applicationRoot,
                    ],
                );
            } finally {
                self::removeDirectory($applicationRoot);
            }
        }
    }

    public function testInvalidAllowedOverrideValueFailsWithoutLeakingRawValue(): void
    {
        $applicationRoot = self::createApplicationRoot('invalid-allowed-value');

        $unsafeValue = "invalid-env\nAuthorization Bearer SECRET /tmp/coretsia-secret";

        try {
            self::writePhpArrayFile($applicationRoot . '/config/app.php', [
                'appEnv' => $unsafeValue,
            ]);

            self::assertInvalidOverridesWithoutLeaking(
                applicationRoot: $applicationRoot,
                appTarget: AppTarget::Worker,
                forbiddenFragments: [
                    $unsafeValue,
                    'invalid-env',
                    'Authorization',
                    'Bearer',
                    'SECRET',
                    '/tmp/coretsia-secret',
                    $applicationRoot,
                ],
            );
        } finally {
            self::removeDirectory($applicationRoot);
        }
    }

    public function testProjectWideActiveTargetsAreCanonicalWithoutSelectingARuntimeTarget(): void
    {
        $applicationRoot = self::createApplicationRoot('active-targets');

        try {
            self::writePhpArrayFile($applicationRoot . '/config/app.php', [
                'activeTargets' => ['worker', 'web'],
                'presets' => ['worker' => 'enterprise'],
            ]);
            self::writeThrowingPhpFile(
                $applicationRoot . '/config/modules.php',
                'modules-php-must-not-be-read',
            );

            $expected = [
                'activeTargets' => ['web', 'worker'],
                'presets' => ['worker' => 'enterprise'],
            ];

            self::assertSame($expected, self::loader()->loadPartialFromApplicationRoot($applicationRoot));
            self::assertSame(
                $expected,
                self::loader()->load(new BootstrapInput($applicationRoot, AppTarget::Api)),
            );
        } finally {
            self::removeDirectory($applicationRoot);
        }
    }

    public function testRejectsMalformedActiveTargetsWithoutLeakingValues(): void
    {
        foreach (
            [
                [],
                ['web', 'web'],
                ['admin'],
                ['web' => 'worker'],
                ['web', 42],
            ] as $index => $targets
        ) {
            $applicationRoot = self::createApplicationRoot('invalid-targets-' . $index);

            try {
                self::writePhpArrayFile($applicationRoot . '/config/app.php', [
                    'activeTargets' => $targets,
                ]);

                self::assertInvalidOverridesWithoutLeaking(
                    applicationRoot: $applicationRoot,
                    appTarget: AppTarget::Web,
                    forbiddenFragments: [$applicationRoot, 'admin'],
                );
            } finally {
                self::removeDirectory($applicationRoot);
            }
        }
    }

    public function testRejectsEchoPrintAndFlushedOutputWithoutLeakingOrDamagingCallerBuffers(): void
    {
        $sources = [
            "echo 'secret-echo';",
            "print 'secret-print';",
            "echo 'secret-flush'; ob_flush();",
        ];

        foreach ($sources as $index => $source) {
            $applicationRoot = self::createApplicationRoot('source-output-' . $index);
            $initialLevel = \ob_get_level();
            \ob_start();

            try {
                self::writePhpSourceFile($applicationRoot . '/config/app.php', $source . "\nreturn [];\n");
                self::assertInvalidOverridesWithoutLeaking(
                    applicationRoot: $applicationRoot,
                    appTarget: AppTarget::Web,
                    forbiddenFragments: ['secret-echo', 'secret-print', 'secret-flush', $applicationRoot],
                );
                self::assertSame('', \ob_get_contents());
                self::assertSame($initialLevel + 1, \ob_get_level());
            } finally {
                while (\ob_get_level() > $initialLevel) {
                    \ob_end_clean();
                }

                self::removeDirectory($applicationRoot);
            }
        }
    }

    public function testRestoresOutputBufferAndErrorHandlerAfterSuccessfulAndFailedIncludes(): void
    {
        $applicationRoot = self::createApplicationRoot('buffer-handler-discipline');
        $initialLevel = \ob_get_level();
        $sentinel = static fn (): bool => false;
        $previous = \set_error_handler($sentinel);

        try {
            self::writePhpArrayFile($applicationRoot . '/config/app.php', []);
            self::assertSame([], self::loader()->loadPartialFromApplicationRoot($applicationRoot));
            self::assertSame($initialLevel, \ob_get_level());
            self::assertSame($sentinel, self::currentErrorHandler());

            self::writePhpSourceFile(
                $applicationRoot . '/config/app.php',
                "trigger_error('secret-warning', E_USER_WARNING);\nreturn [];\n",
            );
            self::assertInvalidOverridesWithoutLeaking(
                applicationRoot: $applicationRoot,
                appTarget: AppTarget::Web,
                forbiddenFragments: ['secret-warning', $applicationRoot],
            );
            self::assertSame($initialLevel, \ob_get_level());
            self::assertSame($sentinel, self::currentErrorHandler());
        } finally {
            \restore_error_handler();
            self::assertSame($previous, self::currentErrorHandler());
            self::removeDirectory($applicationRoot);
        }
    }

    public function testRestoresCallerBuffersAfterNestedOutputHandlerFailure(): void
    {
        $applicationRoot = self::createApplicationRoot('nested-output-handler-failure');
        $initialLevel = \ob_get_level();
        \ob_start();

        try {
            self::writePhpSourceFile(
                $applicationRoot . '/config/app.php',
                "ob_start(static function (string \$chunk): string {\n"
                . "    throw new \\RuntimeException('secret-output-handler');\n"
                . "});\n"
                . "echo 'secret-output';\n"
                . "return [];\n",
            );

            self::assertInvalidOverridesWithoutLeaking(
                applicationRoot: $applicationRoot,
                appTarget: AppTarget::Web,
                forbiddenFragments: ['secret-output-handler', 'secret-output', $applicationRoot],
            );
            self::assertSame($initialLevel + 1, \ob_get_level());
            self::assertSame('', \ob_get_contents());
        } finally {
            while (\ob_get_level() > $initialLevel) {
                \ob_end_clean();
            }

            self::removeDirectory($applicationRoot);
        }
    }

    public function testRestoresCallerErrorHandlerStackAfterOverrideHandlerChanges(): void
    {
        $applicationRoot = self::createApplicationRoot('handler-stack-restoration');
        $outerHandler = static fn (): bool => false;
        $innerHandler = static fn (): bool => false;
        $previous = \set_error_handler($outerHandler);

        try {
            \set_error_handler($innerHandler);

            try {
                foreach (
                    [
                        "restore_error_handler();\nreturn [];\n",
                        "for (\$i = 0; \$i < 40; \$i++) {\n"
                        . "    set_error_handler(static fn (): bool => true);\n"
                        . "}\nreturn [];\n",
                    ] as $body
                ) {
                    self::writePhpSourceFile($applicationRoot . '/config/app.php', $body);
                    self::assertInvalidOverridesWithoutLeaking(
                        applicationRoot: $applicationRoot,
                        appTarget: AppTarget::Web,
                        forbiddenFragments: [$applicationRoot],
                    );
                    self::assertSame($innerHandler, self::currentErrorHandler());
                }
            } finally {
                \restore_error_handler();
            }

            self::assertSame($outerHandler, self::currentErrorHandler());
        } finally {
            \restore_error_handler();
            self::assertSame($previous, self::currentErrorHandler());
            self::removeDirectory($applicationRoot);
        }
    }

    public function testIsolatedSuccessfulAndMissingOverrideLoadsPreserveCallerState(): void
    {
        foreach ([false, true] as $defaultHandler) {
            self::assertIsolatedOverrideLoading(
                'return ["debug" => true];',
                success: true,
                defaultHandler: $defaultHandler,
            );
            self::assertIsolatedOverrideLoading(null, success: true, defaultHandler: $defaultHandler);
        }
    }

    public function testIsolatedHandlerChangesFailWithoutLeakingOrDamagingCallerState(): void
    {
        foreach ([false, true] as $defaultHandler) {
            foreach (
                [
                    '\set_error_handler(null);',
                    '\set_error_handler(null); \trigger_error("raw-disabled-handler-warning", E_USER_WARNING);',
                    '\restore_error_handler(); \restore_error_handler();',
                ] as $source
            ) {
                self::assertIsolatedOverrideLoading($source . "\nreturn [];", defaultHandler: $defaultHandler);
            }
        }

        self::assertIsolatedOverrideLoading(
            '\set_error_handler($GLOBALS["bootstrapCallerHandler"]); return [];',
        );
    }

    public function testRestrictedOverrideFileAdmissionFailsWithoutLeakingOrDamagingCallerState(): void
    {
        foreach ([false, true] as $defaultHandler) {
            self::assertIsolatedOverrideLoading(
                'return ["debug" => true];',
                defaultHandler: $defaultHandler,
                restrictPath: true,
            );
        }
    }

    private static function assertIsolatedOverrideLoading(
        ?string $body,
        bool $success = false,
        bool $defaultHandler = false,
        bool $restrictPath = false,
    ): void {
        $applicationRoot = self::createApplicationRoot('isolated-loading');

        try {
            $allowedRoot = $applicationRoot . '/allowed';
            self::ensureDirectory($allowedRoot);

            if ($body !== null) {
                self::writePhpSourceFile($applicationRoot . '/config/app.php', $body);
            }

            if ($restrictPath) {
                self::assertFileExists($applicationRoot . '/config/app.php');
            }

            $scriptPath = $allowedRoot . '/child.php';
            $stdoutPath = $allowedRoot . '/stdout.txt';
            $stderrPath = $allowedRoot . '/stderr.txt';
            $written = \file_put_contents(
                $scriptPath,
                <<<'PHP_CHILD'
<?php

declare(strict_types=1);

use Coretsia\Kernel\Boot\BootstrapOverridesLoader;
use Coretsia\Kernel\Boot\Exception\BootstrapException;

require $argv[1] . '/Boot/Exception/BootstrapException.php';
require $argv[1] . '/Boot/BootstrapOverridesLoader.php';

$applicationRoot = $argv[2];
$success = $argv[3] === '1';
$defaultHandler = $argv[4] === '1';
$restrictPath = $argv[5] === '1';
$missing = $argv[6] === '1';
$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new \LogicException($message);
    }
};
$currentHandler = static function (): ?callable {
    $handler = \set_error_handler(static fn (): bool => true);
    \restore_error_handler();

    return $handler;
};

if ($restrictPath) {
    $check(\ini_set('open_basedir', $applicationRoot . '/allowed') !== false, 'restriction-not-installed');
    $warnings = 0;
    \set_error_handler(static function () use (&$warnings): bool {
        ++$warnings;

        return true;
    });

    try {
        \clearstatcache(true);
        $check(!\file_exists($applicationRoot . '/config/app.php'), 'restricted-file-admitted');
    } finally {
        \restore_error_handler();
    }

    $check($warnings > 0, 'filesystem-warning-not-reproduced');
    \clearstatcache(true);
}

$captured = [];
$lower = static function (int $severity) use (&$captured): bool {
    $captured[] = ['lower', $severity];

    return true;
};
$upper = static function (int $severity) use (&$captured): bool {
    $captured[] = ['upper', $severity];

    return true;
};
$GLOBALS['bootstrapCallerHandler'] = $upper;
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

try {
    $overrides = new BootstrapOverridesLoader()->loadPartialFromApplicationRoot($applicationRoot);
    $check($success, 'unsafe-overrides-accepted');
    $check($overrides === ($missing ? [] : ['debug' => true]), 'overrides-result-invalid');
} catch (BootstrapException $exception) {
    $check(!$success, 'valid-overrides-rejected');
    $check($exception->errorCode() === 'CORETSIA_BOOTSTRAP_FAILED', 'error-code-invalid');
    $check($exception->reason() === 'bootstrap-overrides-invalid', 'reason-invalid');
    $check($exception->getMessage() === 'CORETSIA_BOOTSTRAP_FAILED: bootstrap-overrides-invalid', 'message-invalid');
    $check($exception->getCode() === 0, 'exception-code-invalid');
    $check($exception->getPrevious() === null, 'previous-throwable-retained');
}

$check(\ob_get_level() === $callerLevel, 'output-buffer-level-changed');
$check(\ob_get_contents() === 'caller-owned-content', 'caller-output-changed');
\ob_end_clean();
$check(\ob_get_level() === $initialLevel, 'loader-output-buffer-retained');
$check($captured === [], 'diagnostic-reached-caller-handler');
$check(\error_reporting() === $reporting, 'error-reporting-changed');

if ($defaultHandler) {
    $check($currentHandler() === null, 'default-handler-not-restored');
    \restore_error_handler();
    $check($currentHandler() === null, 'hidden-loader-handler-retained');
} else {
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

echo 'bootstrap-overrides-checks-complete';
PHP_CHILD,
            );
            self::assertIsInt($written);

            self::assertTrue(\function_exists('proc_open'));
            $process = \proc_open(
                [
                    \PHP_BINARY,
                    '-n',
                    '-d',
                    'display_errors=1',
                    '-d',
                    'log_errors=1',
                    '-d',
                    'error_log=',
                    $scriptPath,
                    \dirname(__DIR__, 2) . '/src',
                    $applicationRoot,
                    $success ? '1' : '0',
                    $defaultHandler ? '1' : '0',
                    $restrictPath ? '1' : '0',
                    $body === null ? '1' : '0',
                ],
                [0 => ['pipe', 'r'], 1 => ['file', $stdoutPath, 'w'], 2 => ['file', $stderrPath, 'w']],
                $pipes,
            );
            self::assertIsResource($process);
            \fclose($pipes[0]);

            try {
                $deadline = \hrtime(true) + 10_000_000_000;

                do {
                    $status = \proc_get_status($process);

                    if (!$status['running']) {
                        break;
                    }

                    \usleep(10_000);
                } while (\hrtime(true) < $deadline);

                self::assertFalse($status['running'], 'Bootstrap overrides subprocess did not terminate.');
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
            self::assertSame('bootstrap-overrides-checks-complete', $stdout);
            self::assertSame('', $stderr);
        } finally {
            self::removeDirectory($applicationRoot);
        }
    }

    private static function writePhpSourceFile(string $file, string $body): void
    {
        self::ensureDirectory(\dirname($file));
        self::assertIsInt(\file_put_contents($file, "<?php\n\ndeclare(strict_types=1);\n\n" . $body));
    }

    private static function currentErrorHandler(): ?callable
    {
        $previous = \set_error_handler(static fn (): bool => false);
        \restore_error_handler();

        return $previous;
    }

    /**
     * @param list<string> $forbiddenFragments
     */
    private static function assertInvalidOverridesWithoutLeaking(
        string $applicationRoot,
        AppTarget $appTarget,
        array $forbiddenFragments,
    ): void {
        try {
            self::loader()->load(
                new BootstrapInput(
                    applicationRoot: $applicationRoot,
                    appTarget: $appTarget,
                ),
            );
        } catch (BootstrapException $exception) {
            self::assertSame(BootstrapException::ERROR_CODE, $exception->errorCode());
            self::assertSame(
                BootstrapException::REASON_OVERRIDES_INVALID,
                $exception->reason(),
            );
            self::assertSame(
                'CORETSIA_BOOTSTRAP_FAILED: bootstrap-overrides-invalid',
                $exception->getMessage(),
            );
            self::assertSame(0, $exception->getCode());

            foreach ($forbiddenFragments as $fragment) {
                if ($fragment === '') {
                    continue;
                }

                self::assertStringNotContainsString($fragment, $exception->getMessage());
            }

            return;
        }

        self::fail('Expected invalid bootstrap overrides to fail with BootstrapException.');
    }

    private static function loader(): BootstrapOverridesLoader
    {
        return new BootstrapOverridesLoader();
    }

    private static function createApplicationRoot(string $case): string
    {
        $root = self::normalizePath(
            \sys_get_temp_dir()
            . '/coretsia-kernel-bootstrap-overrides-loader/'
            . \getmypid()
            . '/'
            . (++self::$sequence)
            . '-'
            . $case,
        );

        self::removeDirectory($root);
        self::ensureDirectory($root . '/config');

        return $root;
    }

    /**
     * @param array<mixed> $payload
     */
    private static function writePhpArrayFile(string $file, array $payload): void
    {
        self::ensureDirectory(\dirname($file));

        $written = \file_put_contents(
            $file,
            "<?php\n\ndeclare(strict_types=1);\n\nreturn " . \var_export($payload, true) . ";\n",
        );

        self::assertIsInt($written);
    }

    private static function writePhpReturnFile(string $file, string $returnExpression): void
    {
        self::ensureDirectory(\dirname($file));

        $written = \file_put_contents(
            $file,
            "<?php\n\ndeclare(strict_types=1);\n\nreturn " . $returnExpression . ";\n",
        );

        self::assertIsInt($written);
    }

    private static function writeThrowingPhpFile(string $file, string $message): void
    {
        self::ensureDirectory(\dirname($file));

        $written = \file_put_contents(
            $file,
            "<?php\n\ndeclare(strict_types=1);\n\nthrow new \\RuntimeException('" . $message . "');\n",
        );

        self::assertIsInt($written);
    }

    private static function ensureDirectory(string $directory): void
    {
        if (\is_dir($directory)) {
            return;
        }

        self::assertTrue(
            \mkdir($directory, 0777, true),
            \sprintf('Failed to create test directory "%s".', $directory),
        );
    }

    private static function removeDirectory(string $path): void
    {
        if (!\file_exists($path)) {
            return;
        }

        if (\is_file($path) || \is_link($path)) {
            self::assertTrue(
                \unlink($path),
                \sprintf('Failed to remove test file "%s".', $path),
            );

            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $path,
                \FilesystemIterator::SKIP_DOTS,
            ),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo instanceof \SplFileInfo) {
                continue;
            }

            $filePath = $fileInfo->getPathname();

            if ($fileInfo->isDir() && !$fileInfo->isLink()) {
                self::assertTrue(
                    \rmdir($filePath),
                    \sprintf('Failed to remove test directory "%s".', $filePath),
                );

                continue;
            }

            self::assertTrue(
                \unlink($filePath),
                \sprintf('Failed to remove test file "%s".', $filePath),
            );
        }

        self::assertTrue(
            \rmdir($path),
            \sprintf('Failed to remove test directory "%s".', $path),
        );
    }

    private static function normalizePath(string $path): string
    {
        return \str_replace('\\', '/', $path);
    }
}
