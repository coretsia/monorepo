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
use RuntimeException;

#[Group('slow')]
final class SkeletonHttpEntrypointReadinessTest extends TestCase
{
    public static function tearDownAfterClass(): void
    {
        SkeletonHttpConsumerFixture::removeTemplate();
        parent::tearDownAfterClass();
    }

    public function testMissingAndUnsafeComposerAutoloadAdmissionProduceFixedPreRuntime503Responses(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            $autoload = $root . '/vendor/autoload.php';
            $realAutoload = $root . '/vendor/autoload.real.php';
            self::assertFileExists($autoload);

            self::assertTrue(rename($autoload, $realAutoload));
            $missing = SkeletonHttpConsumerFixture::request($root, 'api');
            $this->assertApiFailure($missing, 503, 'http-autoload-unavailable');
            self::assertStringNotContainsString('autoload.real.php', $missing['stdout']);

            $booterMarker = $this->instrumentArtifactRuntimeBooter($root);
            $applicationConfig = $root . '/config/app.php';
            $applicationConfiguration = SkeletonHttpConsumerFixture::readPhpArray($applicationConfig);
            $resolutionMarker = $root . '/var/unsafe-autoload-resolved-config';
            $markedApplicationSource = "<?php\nfile_put_contents(" . var_export($resolutionMarker, true)
                . ", 'resolved');\nreturn " . var_export($applicationConfiguration, true) . ";\n";
            self::assertSame(
                strlen($markedApplicationSource),
                file_put_contents($applicationConfig, $markedApplicationSource),
            );

            $failureScripts = [
                'diagnostic-output' => "<?php\necho 'PRIVATE_AUTOLOAD_DIAGNOSTIC';\nrequire __DIR__ . '/autoload.real.php';\n",
                'diagnostic-before-throw' => "<?php\necho 'PRIVATE_AUTOLOAD_DIAGNOSTIC';\nthrow new RuntimeException('PRIVATE_AUTOLOAD_EXCEPTION');\n",
                'premature-capture-close' => "<?php\nob_end_clean();\necho 'PRIVATE_AUTOLOAD_DIAGNOSTIC';\nrequire __DIR__ . '/autoload.real.php';\n",
                'capture-replacement' => "<?php\nob_end_clean();\nob_start();\nrequire __DIR__ . '/autoload.real.php';\n",
                'nested-handler-throwable' => "<?php\nob_start(static function (string \$output): string { throw new RuntimeException('PRIVATE_NESTED_HANDLER'); });\necho 'PRIVATE_AUTOLOAD_DIAGNOSTIC';\nrequire __DIR__ . '/autoload.real.php';\n",
                'caught-warning' => "<?php\ntry { trigger_error('PRIVATE_AUTOLOAD_WARNING', E_USER_WARNING); } catch (Throwable) {}\nrequire __DIR__ . '/autoload.real.php';\n",
                'uncaught-user-error' => "<?php\ntrigger_error('PRIVATE_AUTOLOAD_USER_ERROR', E_USER_ERROR);\nrequire __DIR__ . '/autoload.real.php';\n",
                'removed-error-handlers' => "<?php\nrestore_error_handler();\nrestore_error_handler();\nrequire __DIR__ . '/autoload.real.php';\n",
                'disabled-handler' => "<?php\nset_error_handler(null);\ntrigger_error('PRIVATE_AUTOLOAD_WARNING', E_USER_WARNING);\nrequire __DIR__ . '/autoload.real.php';\n",
                'single-removed-handler' => "<?php\nrestore_error_handler();\nrequire __DIR__ . '/autoload.real.php';\n",
                'additional-error-handler' => "<?php\nset_error_handler(static fn (): bool => true);\nrequire __DIR__ . '/autoload.real.php';\n",
                'repeated-error-handlers' => "<?php\n\$handler = static fn (): bool => true;\nset_error_handler(\$handler);\nset_error_handler(\$handler);\nrequire __DIR__ . '/autoload.real.php';\n",
            ];

            foreach ($failureScripts as $scenario => $source) {
                self::assertFileExists($realAutoload, $scenario);
                self::assertFileDoesNotExist($autoload, $scenario);
                self::assertSame(strlen($source), file_put_contents($autoload, $source), $scenario);

                $response = SkeletonHttpConsumerFixture::request($root, 'api');
                $this->assertApiFailure($response, 503, 'http-autoload-unavailable');
                self::assertStringNotContainsString('PRIVATE_AUTOLOAD', $response['stdout'], $scenario);
                self::assertStringNotContainsString('PRIVATE_NESTED_HANDLER', $response['stdout'], $scenario);

                self::assertFileDoesNotExist($resolutionMarker, $scenario);
                self::assertFileDoesNotExist($booterMarker, $scenario);
                self::assertTrue(unlink($autoload), $scenario);
            }

            $resolverAutoload = <<<'PHP'
                <?php
                require __DIR__ . '/autoload.real.php';
                spl_autoload_register(
                    static function (string $class): bool {
                        if ($class === \Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver::class) {
                            set_error_handler(static fn (): bool => true);
                            echo 'PRIVATE_RESOLVER_AUTOLOAD_DIAGNOSTIC';
                            throw new RuntimeException('PRIVATE_RESOLVER_AUTOLOAD_FAILURE');
                        }

                        return false;
                    },
                    prepend: true,
                );
                PHP;
            self::assertSame(strlen($resolverAutoload), file_put_contents($autoload, $resolverAutoload));
            $resolverFailure = SkeletonHttpConsumerFixture::request($root, 'api');
            $this->assertApiFailure($resolverFailure, 503, 'http-autoload-unavailable');
            self::assertStringNotContainsString('PRIVATE_RESOLVER', $resolverFailure['stdout']);
            self::assertFileDoesNotExist($resolutionMarker);
            self::assertFileDoesNotExist($booterMarker);
            self::assertSame(
                strlen("<?php\nreturn " . var_export($applicationConfiguration, true) . ";\n"),
                file_put_contents(
                    $applicationConfig,
                    "<?php\nreturn " . var_export($applicationConfiguration, true) . ";\n",
                ),
            );

            self::assertTrue(unlink($autoload));
            self::assertTrue(rename($realAutoload, $autoload));

            foreach (['ArtifactRuntimeInputResolver', 'ArtifactRuntimeBooter'] as $class) {
                $path = $root . '/vendor/coretsia/core-kernel/src/Boot/' . $class . '.php';
                self::assertFileExists($path);
                self::assertTrue(rename($path, $path . '.disabled'));
                try {
                    $missingPublicClass = SkeletonHttpConsumerFixture::request($root, 'api');
                    $this->assertApiFailure($missingPublicClass, 503, 'http-autoload-unavailable');
                    self::assertFileDoesNotExist($booterMarker);
                } finally {
                    self::assertTrue(rename($path . '.disabled', $path));
                }
            }
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testAutoloadAdmissionRestoresCallerErrorHandlersReportingAndOutputBuffers(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        SkeletonHttpConsumerFixture::writePhpArray(
            $root . '/apps/api/config/logging.php',
            ['driver' => 'null'],
        );

        SkeletonHttpConsumerFixture::prepareTarget($root, 'api');

        try {
            $autoload = $root . '/vendor/autoload.php';
            self::assertTrue(rename($autoload, $root . '/vendor/autoload.real.php'));
            $source = "<?php\nerror_reporting(E_ALL);\nreturn require __DIR__ . '/autoload.real.php';\n";
            self::assertSame(strlen($source), file_put_contents($autoload, $source));
            $script = $root . '/var/autoload-state-probe.php';
            $entrypoint = $root . '/apps/api/public/index.php';
            $source = <<<'PHP'
                <?php
                $calls = [];
                $callerA = static function (int $severity) use (&$calls): bool { $calls[] = ['a', $severity]; return true; };
                $callerB = static function (int $severity) use (&$calls): bool { $calls[] = ['b', $severity]; return true; };
                set_error_handler($callerA, E_USER_WARNING);
                set_error_handler($callerB, E_USER_NOTICE);
                $expectedReporting = E_USER_WARNING | E_USER_NOTICE;
                error_reporting($expectedReporting);
                ob_start();
                $_SERVER['REQUEST_METHOD'] = 'GET';
                $_SERVER['REQUEST_URI'] = '/';
                $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
                $_SERVER['SERVER_NAME'] = '127.0.0.1';
                $_SERVER['SERVER_PORT'] = '8080';
                $_SERVER['SERVER_ADDR'] = '127.0.0.1';
                $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
                $_SERVER['REMOTE_PORT'] = '12345';
                $_SERVER['HTTP_HOST'] = '127.0.0.1:8080';
                require __ENTRYPOINT__;
                $body = ob_get_contents();
                $bufferLevel = ob_get_level();
                ob_end_clean();
                $probe = static function (): bool { return true; };
                $top = set_error_handler($probe);
                restore_error_handler();
                $restoredReporting = error_reporting();
                error_reporting(0);
                $calls = [];
                trigger_error('mask-probe', E_USER_WARNING);
                trigger_error('mask-probe', E_USER_NOTICE);
                restore_error_handler();
                $second = set_error_handler($probe);
                restore_error_handler();
                trigger_error('mask-probe', E_USER_WARNING);
                trigger_error('mask-probe', E_USER_NOTICE);
                error_reporting($restoredReporting);
                set_error_handler($callerB, E_USER_NOTICE);
                $state = [
                    'body' => $body,
                    'bufferLevel' => $bufferLevel,
                    'reporting' => error_reporting(),
                    'calls' => $calls,
                    'topRestored' => $top === $callerB,
                    'secondRestored' => $second === $callerA,
                    'status' => http_response_code(),
                ];
                restore_error_handler();
                restore_error_handler();
                echo json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
                PHP;
            $source = str_replace('__ENTRYPOINT__', var_export($entrypoint, true), $source);
            self::assertSame(strlen($source), file_put_contents($script, $source));

            $result = SkeletonHttpConsumerFixture::runPhpScript(
                $root,
                $script,
                timeoutSeconds: 120,
                ini: ['enable_post_data_reading' => '0', 'display_errors' => '0', 'html_errors' => '0'],
            );
            self::assertSame(0, $result['exitCode'], $result['stderr']);
            self::assertSame('', $result['stderr']);
            $state = json_decode(trim($result['stdout']), true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($state);
            self::assertSame(1, $state['bufferLevel']);
            self::assertSame(E_USER_WARNING | E_USER_NOTICE, $state['reporting']);
            self::assertTrue($state['topRestored']);
            self::assertTrue($state['secondRestored']);
            self::assertSame([['b', E_USER_NOTICE], ['a', E_USER_WARNING]], $state['calls']);
            self::assertSame(
                200,
                $state['status'],
                json_encode($state, JSON_THROW_ON_ERROR),
            );
            self::assertStringContainsString('Hello Coretsia', $state['body']);

            $callerBufferScript = <<<'PHP'
                <?php
                ob_start();
                echo 'CALLER_OWNED_BUFFER_CONTENT';
                $_SERVER['REQUEST_METHOD'] = 'GET';
                require __ENTRYPOINT__;
                $content = ob_get_contents();
                $level = ob_get_level();
                ob_end_clean();
                echo json_encode(['content' => $content, 'level' => $level], JSON_THROW_ON_ERROR) . "\n";
                PHP;
            $callerBufferScript = str_replace('__ENTRYPOINT__', var_export($entrypoint, true), $callerBufferScript);
            self::assertSame(strlen($callerBufferScript), file_put_contents($script, $callerBufferScript));
            $autoload = $root . '/vendor/autoload.php';
            $autoloadBackup = $root . '/vendor/autoload.disabled.php';
            self::assertTrue(rename($autoload, $autoloadBackup));
            $callerBuffer = SkeletonHttpConsumerFixture::runPhpScript(
                $root,
                $script,
                ini: ['display_errors' => '0', 'html_errors' => '0'],
            );
            self::assertTrue(rename($autoloadBackup, $autoload));
            self::assertSame(0, $callerBuffer['exitCode'], $callerBuffer['stderr']);
            $bufferState = json_decode(trim($callerBuffer['stdout']), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('CALLER_OWNED_BUFFER_CONTENT', $bufferState['content']);
            self::assertSame(1, $bufferState['level']);
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testRemovingBothAutoloadOwnedErrorHandlersDoesNotRemoveCallerOwnedFrames(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            $autoload = $root . '/vendor/autoload.php';
            $realAutoload = $root . '/vendor/autoload.real.php';
            self::assertTrue(rename($autoload, $realAutoload));
            $faults = [
                'restore_error_handler(); restore_error_handler();',
                'restore_error_handler();',
                'set_error_handler(null); trigger_error("PRIVATE_WARNING", E_USER_WARNING);',
                '$handler = static fn (): bool => true; for ($i = 0; $i < 40; ++$i) { set_error_handler($handler); }',
                'error_reporting(E_ALL); throw new RuntimeException("PRIVATE_REPORTING");',
            ];

            $script = $root . '/var/autoload-handler-stack-probe.php';
            $entrypoint = $root . '/apps/api/public/index.php';
            $source = <<<'PHP'
                <?php
                $calls = [];
                $callerA = static function (int $severity) use (&$calls): bool { $calls[] = ['a', $severity]; return true; };
                $callerB = static function (int $severity) use (&$calls): bool { $calls[] = ['b', $severity]; return true; };
                set_error_handler($callerA, E_USER_WARNING);
                set_error_handler($callerB, E_USER_NOTICE);
                $expectedReporting = E_USER_WARNING | E_USER_NOTICE;
                error_reporting($expectedReporting);
                ob_start();
                $_SERVER['REQUEST_METHOD'] = 'GET';
                require __ENTRYPOINT__;
                $body = ob_get_contents();
                $level = ob_get_level();
                ob_end_clean();
                $probe = static function (): bool { return true; };
                $top = set_error_handler($probe);
                restore_error_handler();
                $restoredReporting = error_reporting();
                error_reporting(0);
                $calls = [];
                trigger_error('mask-probe', E_USER_WARNING);
                trigger_error('mask-probe', E_USER_NOTICE);
                restore_error_handler();
                $second = set_error_handler($probe);
                restore_error_handler();
                trigger_error('mask-probe', E_USER_WARNING);
                trigger_error('mask-probe', E_USER_NOTICE);
                error_reporting($restoredReporting);
                set_error_handler($callerB, E_USER_NOTICE);
                $state = [
                    'body' => $body,
                    'level' => $level,
                    'reporting' => error_reporting(),
                    'calls' => $calls,
                    'topRestored' => $top === $callerB,
                    'secondRestored' => $second === $callerA,
                    'status' => http_response_code(),
                ];
                restore_error_handler();
                restore_error_handler();
                echo json_encode($state, JSON_THROW_ON_ERROR) . "\n";
                PHP;
            $source = str_replace('__ENTRYPOINT__', var_export($entrypoint, true), $source);
            self::assertSame(strlen($source), file_put_contents($script, $source));

            foreach ($faults as $fault) {
                $autoloadSource = "<?php\n" . $fault . "\nrequire __DIR__ . '/autoload.real.php';\n";
                self::assertSame(strlen($autoloadSource), file_put_contents($autoload, $autoloadSource));
                $result = SkeletonHttpConsumerFixture::runPhpScript(
                    $root,
                    $script,
                    ini: ['display_errors' => '0', 'html_errors' => '0'],
                );
                self::assertSame(0, $result['exitCode'], $result['stderr']);
                self::assertSame('', $result['stderr']);
                $state = json_decode(trim($result['stdout']), true, 512, JSON_THROW_ON_ERROR);
                self::assertSame(1, $state['level']);
                self::assertSame(E_USER_WARNING | E_USER_NOTICE, $state['reporting']);
                self::assertTrue($state['topRestored']);
                self::assertTrue($state['secondRestored']);
                self::assertSame([['b', E_USER_NOTICE], ['a', E_USER_WARNING]], $state['calls']);
                self::assertSame(503, $state['status']);
                self::assertStringNotContainsString('PRIVATE_', $state['body']);
            }
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testMissingInvalidAndMismatchedKernelGenerationsFailClosed(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            self::assertDirectoryExists($root . '/var/cache/web');
            self::assertDirectoryExists($root . '/var/cache/api');

            $this->removePath($root . '/var/cache/api');
            $missing = SkeletonHttpConsumerFixture::request($root, 'api');
            $this->assertApiFailure($missing, 503, 'http-artifact-runtime-unavailable');
            self::assertDirectoryDoesNotExist($root . '/var/cache/api');
            self::assertStringNotContainsString('composer require', $missing['stdout']);
            self::assertStringNotContainsString('PSR-7/17 implementation', $missing['stdout']);

            SkeletonHttpConsumerFixture::prepareTarget($root, 'api');
            $current = $root . '/var/cache/api/current';
            self::assertFileExists($current);
            self::assertSame(
                strlen('invalid-generation-pointer'),
                file_put_contents($current, 'invalid-generation-pointer'),
            );
            $invalid = SkeletonHttpConsumerFixture::request($root, 'api');
            $this->assertApiFailure($invalid, 503, 'http-artifact-runtime-unavailable');
            self::assertStringNotContainsString('composer require', $invalid['stdout']);
            self::assertStringNotContainsString('PSR-7/17 implementation', $invalid['stdout']);
            self::assertSame('invalid-generation-pointer', trim((string) file_get_contents($current)));

            SkeletonHttpConsumerFixture::prepareTarget($root, 'api');
            $this->replaceDirectory($root . '/var/cache/web', $root . '/var/cache/api');
            $mismatched = SkeletonHttpConsumerFixture::request($root, 'api');
            $this->assertApiFailure($mismatched, 503, 'http-artifact-runtime-unavailable');
            self::assertStringNotContainsString('composer require', $mismatched['stdout']);
            self::assertStringNotContainsString('PSR-7/17 implementation', $mismatched['stdout']);
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testBootstrapPhaseAFailuresRemainDistinctFromArtifactAndFactoryFailures(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            $this->installProbeProvider($root, 'kernel', 'api');
            SkeletonHttpConsumerFixture::prepareTarget($root, 'api');
            $booterMarker = $this->instrumentArtifactRuntimeBooter($root);
            $httpServiceMarker = $this->instrumentHttpServiceResolution($root);
            $configuration = SkeletonHttpConsumerFixture::readPhpArray($root . '/config/app.php');
            $configuration['artifactsCacheDir'] = '../private-artifact-root';
            SkeletonHttpConsumerFixture::writePhpArray($root . '/config/app.php', $configuration);

            $invalidBootstrap = SkeletonHttpConsumerFixture::request($root, 'api');
            $this->assertApiFailure($invalidBootstrap, 503, 'http-bootstrap-invalid');
            self::assertSame($invalidBootstrap, SkeletonHttpConsumerFixture::request($root, 'api'));
            $apiHead = SkeletonHttpConsumerFixture::request($root, 'api', 'HEAD');
            self::assertSame(503, $this->responseStatus($apiHead));
            self::assertSame('', $apiHead['stdout']);
            self::assertFileDoesNotExist($booterMarker);
            $invalidBootstrapWeb = SkeletonHttpConsumerFixture::request($root, 'web');
            $this->assertWebFailure($invalidBootstrapWeb, 503, 'Application bootstrap configuration invalid');
            $invalidBootstrapHead = SkeletonHttpConsumerFixture::request($root, 'web', 'HEAD');
            self::assertSame(503, $this->responseStatus($invalidBootstrapHead));
            self::assertSame('', $invalidBootstrapHead['stdout']);
            self::assertStringNotContainsString('private-artifact-root', $invalidBootstrap['stdout']);
            self::assertStringNotContainsString('composer require', $invalidBootstrap['stdout']);
            self::assertStringNotContainsString('PSR-7/17 implementation', $invalidBootstrap['stdout']);
            self::assertFileDoesNotExist($httpServiceMarker);
            self::assertFileDoesNotExist($root . '/var/http-kernel-resolved');
            self::assertFileDoesNotExist($root . '/var/http-uow-started');

            $configuration['artifactsCacheDir'] = 'var/cache';
            SkeletonHttpConsumerFixture::writePhpArray($root . '/config/app.php', $configuration);
            $dotenv = $root . '/.env';
            self::assertSame(
                strlen("CORETSIA_INVALID_DOTENV_LINE\n"),
                file_put_contents($dotenv, "CORETSIA_INVALID_DOTENV_LINE\n"),
            );
            $invalidDotenv = SkeletonHttpConsumerFixture::request($root, 'api');
            $this->assertApiFailure($invalidDotenv, 503, 'http-bootstrap-invalid');
            self::assertStringNotContainsString('CORETSIA_INVALID_DOTENV_LINE', $invalidDotenv['stdout']);
            self::assertStringNotContainsString('composer require', $invalidDotenv['stdout']);
            self::assertStringNotContainsString('PSR-7/17 implementation', $invalidDotenv['stdout']);
            self::assertFileDoesNotExist($booterMarker);
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testMissingSelectedHttpModuleIsRejectedBeforeHttpOwnedRuntimeServices(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            $app = SkeletonHttpConsumerFixture::readPhpArray($root . '/config/app.php');
            $app['moduleOverrides']['web'] = [
                'exclude' => ['platform.http', 'platform.http-app', 'platform.problem-details'],
            ];
            SkeletonHttpConsumerFixture::writePhpArray($root . '/config/app.php', $app);
            self::assertTrue(unlink($root . '/apps/web/config/http.php'));
            $http = $root . '/vendor/coretsia/platform-http';
            self::assertFileExists($http . '/src/Runtime/HttpRuntimeEntrypointGuard.php');

            foreach ([true, false] as $autowireConcrete) {
                SkeletonHttpConsumerFixture::writePhpArray(
                    $root . '/apps/web/config/foundation.php',
                    ['container' => ['autowire_concrete' => $autowireConcrete]],
                );
                SkeletonHttpConsumerFixture::prepareTarget($root, 'web');
                $this->assertRuntimeHasNoHttpModule($root);
                $sourcePath = $root . '/vendor/coretsia/core-foundation/src/Container/Container.php';
                $original = file_get_contents($sourcePath);
                self::assertIsString($original);
                $marker = $this->instrumentHttpServiceResolution($root);

                try {
                    $response = SkeletonHttpConsumerFixture::request($root, 'web');
                    $this->assertWebFailure($response, 503, 'HTTP runtime module not enabled');
                    self::assertStringNotContainsString('composer require', $response['stdout']);
                    self::assertStringNotContainsString('PSR-7/17 implementation', $response['stdout']);
                    self::assertFileDoesNotExist($marker);

                    // The same hydrated module plan must fail even when no HTTP class is loadable.
                    self::assertTrue(rename($http, $http . '.disabled'));
                    try {
                        $unavailable = SkeletonHttpConsumerFixture::request($root, 'web');
                        self::assertSame($response, $unavailable);
                        self::assertFileDoesNotExist($marker);
                    } finally {
                        self::assertTrue(rename($http . '.disabled', $http));
                    }
                } finally {
                    self::assertSame(strlen($original), file_put_contents($sourcePath, $original));
                }
            }
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    private function assertRuntimeHasNoHttpModule(string $root): void
    {
        $path = $root . '/var/module-plan-probe.php';
        $source = <<<'PHP'
            <?php
            require dirname(__DIR__) . '/vendor/autoload.php';
            $root = dirname(__DIR__);
            $input = new \Coretsia\Kernel\Boot\ArtifactRuntimeInput($root, $root . '/var/cache/web');
            $container = new \Coretsia\Kernel\Boot\ArtifactRuntimeBooter()->boot($input);
            $plan = $container->get(\Coretsia\Kernel\Module\ModulePlan::class);
            if ($plan->app() !== 'web' || $plan->hasEnabledModule('platform.http')) { exit(92); }
            echo "module-only-runtime-ok\n";
            PHP;
        self::assertSame(strlen($source), file_put_contents($path, $source));
        $result = SkeletonHttpConsumerFixture::runPhpScript($root, $path);
        self::assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        self::assertSame("module-only-runtime-ok\n", $result['stdout']);
        self::assertSame('', $result['stderr']);
    }

    private function instrumentHttpServiceResolution(string $root): string
    {
        $path = $root . '/vendor/coretsia/core-foundation/src/Container/Container.php';
        $source = file_get_contents($path);
        self::assertIsString($source);
        $needle = '    public function get(string $id): mixed' . "\n    {";
        self::assertSame(1, substr_count($source, $needle));
        $marker = $root . '/var/http-service-resolved';
        $guard = <<<'PHP'
            if (\in_array($id, [
                'Coretsia\Platform\Http\Runtime\HttpRuntimeEntrypointGuard',
                'Coretsia\Platform\Http\HttpKernelInterface',
            ], true)) {
                \file_put_contents(MARKER_PATH, $id);
            }
            PHP;
        $source = str_replace(
            $needle,
            $needle . "\n        " . str_replace('MARKER_PATH', var_export($marker, true), $guard),
            $source,
        );
        self::assertSame(strlen($source), file_put_contents($path, $source));

        return $marker;
    }

    public function testMissingBuiltInAndExternalFactoryBindingsProduceOnlyTheirCanonicalGuidance(): void
    {
        $factoryCommands = [
            'nyholm' => 'composer require nyholm/psr7',
            'guzzlehttp' => 'composer require guzzlehttp/psr7',
            'laminas' => 'composer require laminas/laminas-diactoros',
            'slim' => 'composer require slim/psr7',
        ];

        foreach ($factoryCommands as $selection => $command) {
            $root = SkeletonHttpConsumerFixture::create();

            try {
                $this->setFactory($root, 'api', $selection);
                SkeletonHttpConsumerFixture::prepareTarget($root, 'api');

                if ($selection === 'nyholm') {
                    $nyholm = $root . '/vendor/nyholm/psr7';
                    self::assertDirectoryExists($nyholm);
                    $this->removePath($nyholm);
                }

                $response = SkeletonHttpConsumerFixture::request($root, 'api');
                $payload = $this->assertApiFailure($response, 503, 'http-factory-implementation-unavailable');
                self::assertSame($selection, $payload['selection']);
                self::assertContains('Install the selected implementation: ' . $command, $payload['guidance']);
                self::assertContains(
                    'Configure the matching target-local http.factory value: ' . $selection . '.',
                    $payload['guidance'],
                );
            } finally {
                SkeletonHttpConsumerFixture::remove($root);
            }
        }

        $root = SkeletonHttpConsumerFixture::create();
        try {
            // The compiled graph requires response/stream bindings, but the SAPI
            // entrypoint must also reject missing server-request and URI factories.
            $this->setFactory($root, 'api', 'external');
            $this->installProbeProvider($root, 'external-partial');
            SkeletonHttpConsumerFixture::prepareTarget($root, 'api');
            $external = SkeletonHttpConsumerFixture::request($root, 'api');
            $payload = $this->assertApiFailure($external, 503, 'http-factory-contract-invalid');
            self::assertSame('external', $payload['selection']);
            self::assertStringContainsString('explicit application-owned factory bindings', $external['stdout']);
            self::assertStringNotContainsString('composer require', $external['stdout']);
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testMismatchedAndFailingExistingFactoryBindingsAreNotReportedAsMissingImplementations(): void
    {
        foreach (['factory-mismatch', 'factory-invalid-binding', 'factory-throws'] as $mode) {
            $root = SkeletonHttpConsumerFixture::create();

            try {
                $this->installProbeProvider($root, $mode);
                $this->setFactory($root, 'api', 'nyholm');
                SkeletonHttpConsumerFixture::prepareTarget($root, 'api');

                $response = SkeletonHttpConsumerFixture::request($root, 'api');
                $payload = $this->apiPayload($response);

                if ($mode === 'factory-mismatch') {
                    self::assertSame(503, $this->responseStatus($response));
                    self::assertSame('http-factory-selection-mismatch', $payload['reason']);
                } elseif ($mode === 'factory-invalid-binding') {
                    self::assertSame(503, $this->responseStatus($response));
                    self::assertSame('http-factory-contract-invalid', $payload['reason']);
                } else {
                    self::assertSame(500, $this->responseStatus($response));
                    self::assertSame('http-infrastructure-failure', $payload['reason']);
                }

                self::assertStringNotContainsString('composer require', $response['stdout']);
                self::assertStringNotContainsString('PRIVATE_FACTORY', $response['stdout']);
                self::assertStringNotContainsString('PRIVATE_FACTORY', $response['stderr']);
            } finally {
                SkeletonHttpConsumerFixture::remove($root);
            }
        }
    }

    public function testRoutingArtifactReadinessFailuresUseTypedSafeBoundaryBeforeKernelAndUnitOfWork(): void
    {
        foreach (
            [
                'missing-routing-artifact',
                'invalid-routing-artifact',
                'routing-binding-missing',
                'routing-binding-throws',
            ] as $mode
        ) {
            $root = SkeletonHttpConsumerFixture::create();

            try {
                if (in_array($mode, ['routing-binding-throws', 'kernel-routing-throws'], true)) {
                    $this->installProbeProvider($root, 'kernel-routing-throws');
                } else {
                    $this->installProbeProvider($root, 'kernel-only');
                }

                if ($mode === 'routing-binding-missing') {
                    $providerPath = $root . '/vendor/coretsia/platform-routing/src/Provider/RoutingServiceProvider.php';
                    $source = file_get_contents($providerPath);
                    self::assertIsString($source);
                    $alias = '            ->alias(RoutingArtifactReadinessInterface::class, RoutingArtifactReadiness::class)';
                    self::assertSame(1, substr_count($source, $alias));
                    $source = str_replace($alias, '', $source);
                    self::assertSame(strlen($source), file_put_contents($providerPath, $source));
                }

                if (in_array($mode, ['routing-binding-throws', 'routing-binding-missing'], true)) {
                    SkeletonHttpConsumerFixture::prepareTarget($root, 'api');
                } else {
                    SkeletonHttpConsumerFixture::prepareTarget($root, 'api');
                    $routesArtifact = $root . '/var/cache/api/routes.php';
                    self::assertFileExists($routesArtifact);

                    if ($mode === 'missing-routing-artifact') {
                        self::assertTrue(unlink($routesArtifact));
                    } else {
                        self::assertSame(
                            strlen('<?php return [];'),
                            file_put_contents($routesArtifact, '<?php return [];'),
                        );
                    }
                }

                @unlink($root . '/var/http-kernel-resolved');
                @unlink($root . '/var/http-uow-started');
                $response = SkeletonHttpConsumerFixture::request($root, 'api');
                $payload = $this->assertApiFailure($response, 503, 'http-routing-artifact-readiness-unavailable');
                self::assertStringContainsString(
                    'php coretsia workflow:run prepare-api',
                    implode("\n", $payload['guidance']),
                );
                $this->assertTypedRoutingFailure($root, 'http-routing-artifact-readiness-unavailable');
                self::assertStringNotContainsString('composer require', $response['stdout']);
                self::assertStringNotContainsString('PSR-7/17 implementation', $response['stdout']);
                self::assertFileDoesNotExist($root . '/var/http-kernel-resolved');
                self::assertFileDoesNotExist($root . '/var/http-uow-started');
            } finally {
                SkeletonHttpConsumerFixture::remove($root);
            }
        }

        $root = SkeletonHttpConsumerFixture::create();
        try {
            $this->installProbeProvider($root, 'kernel-routing-invalid');
            SkeletonHttpConsumerFixture::prepareTarget($root, 'api');
            $response = SkeletonHttpConsumerFixture::request($root, 'api');
            $this->assertApiFailure($response, 503, 'http-routing-artifact-readiness-invalid');
            $this->assertTypedRoutingFailure($root, 'http-routing-artifact-readiness-invalid');
            self::assertFileDoesNotExist($root . '/var/http-kernel-resolved');
            self::assertFileDoesNotExist($root . '/var/http-uow-started');
            self::assertStringNotContainsString('composer require', $response['stdout']);
            self::assertStringNotContainsString('PSR-7/17 implementation', $response['stdout']);
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    private function assertTypedRoutingFailure(string $root, string $reason): void
    {
        $script = $root . '/var/routing-readiness-probe.php';
        $source = <<<'PHP'
            <?php
            require dirname(__DIR__) . '/vendor/autoload.php';
            $root = dirname(__DIR__);
            $input = new \Coretsia\Kernel\Boot\ArtifactRuntimeInput($root, $root . '/var/cache/api');
            $container = new \Coretsia\Kernel\Boot\ArtifactRuntimeBooter()->boot($input);
            try {
                $container->get(\Coretsia\Platform\Http\Runtime\HttpRuntimeEntrypointGuard::class)->assertEntrypointAllowed(
                    $container->get(\Coretsia\Contracts\Config\ConfigRepositoryInterface::class),
                    $container->get(\Coretsia\Kernel\Module\ModulePlan::class),
                    \Coretsia\Kernel\Runtime\Driver\RuntimeDriverContributions::fromDrivers([], []),
                    $container,
                );
                exit(91);
            } catch (\Coretsia\Platform\Http\Exception\HttpRuntimeReadinessException $exception) {
                if ($exception->reason() !== $argv[1] || $exception->getPrevious() !== null) { exit(92); }
            }
            echo "typed-routing-rejection-ok\n";
            PHP;
        self::assertSame(strlen($source), file_put_contents($script, $source));
        $result = SkeletonHttpConsumerFixture::runPhpScript($root, $script, [$reason]);
        self::assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        self::assertSame("typed-routing-rejection-ok\n", $result['stdout']);
        self::assertSame('', $result['stderr']);
    }

    public function testUnexpectedSeedConfigurationAndInstallPathFailuresRemainFixedInfrastructure500(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            $configurationPath = $root . '/vendor/coretsia/core-kernel/config/kernel.php';
            $original = file_get_contents($configurationPath);
            self::assertIsString($original);

            $applicationConfig = $root . '/config/app.php';
            $booterMarker = $this->instrumentArtifactRuntimeBooter($root);
            $marker = $root . '/var/runtime-input-resolved';
            $applicationConfiguration = SkeletonHttpConsumerFixture::readPhpArray($applicationConfig);
            $applicationSource = file_get_contents($applicationConfig);
            self::assertIsString($applicationSource);
            $markedApplicationSource = "<?php\nfile_put_contents(" . var_export($marker, true)
                . ", 'resolved');\nreturn " . var_export($applicationConfiguration, true) . ";\n";

            $failingSeedSources = [
                'diagnostic-throw' => "<?php\necho 'PRIVATE_SEED_CONFIGURATION';\nthrow new RuntimeException('PRIVATE_SEED_EXCEPTION');\n",
                'premature-buffer-close' => "<?php\nob_end_clean();\necho 'PRIVATE_SEED_CONFIGURATION';\nthrow new RuntimeException('PRIVATE_SEED_EXCEPTION');\n",
                'nested-handler-throwable' => "<?php\nob_start(static function (string \$output): string { throw new RuntimeException('PRIVATE_SEED_HANDLER'); });\necho 'PRIVATE_SEED_CONFIGURATION';\nthrow new RuntimeException('PRIVATE_SEED_EXCEPTION');\n",
                'error-handler-change' => "<?php\nrestore_error_handler();\nset_error_handler(static fn (): bool => true);\nreturn [];\n",
            ];

            foreach ($failingSeedSources as $scenario => $source) {
                self::assertSame(strlen($source), file_put_contents($configurationPath, $source), $scenario);
                self::assertSame(
                    strlen($markedApplicationSource),
                    file_put_contents($applicationConfig, $markedApplicationSource),
                    $scenario,
                );

                $response = SkeletonHttpConsumerFixture::request($root, 'api');
                $payload = $this->assertApiFailure($response, 500, 'http-infrastructure-failure');
                $webResponse = SkeletonHttpConsumerFixture::request($root, 'web');
                $this->assertWebFailure($webResponse, 500, 'Application execution unavailable');
                self::assertSame('http-infrastructure-failure', $payload['reason']);
                self::assertStringNotContainsString('PRIVATE_SEED', $response['stdout']);
                self::assertStringNotContainsString('PRIVATE_SEED', $response['stderr']);
                self::assertStringNotContainsString('PRIVATE_SEED', $webResponse['stdout']);
                self::assertStringNotContainsString('PSR-7/17 implementation', $response['stdout']);
                self::assertStringNotContainsString('composer require', $response['stdout']);
                self::assertFileDoesNotExist($marker);
                self::assertFileDoesNotExist($booterMarker);

                self::assertSame(strlen($applicationSource), file_put_contents($applicationConfig, $applicationSource));
            }

            self::assertSame(strlen($original), file_put_contents($configurationPath, $original));
            $installedPath = $root . '/vendor/composer/installed.php';
            $installed = require $installedPath;
            self::assertIsArray($installed);
            $installed['versions']['coretsia/core-kernel']['install_path'] = $root . '/missing-core-kernel-package';
            $installedSource = "<?php\nreturn " . var_export($installed, true) . ";\n";
            self::assertSame(strlen($installedSource), file_put_contents($installedPath, $installedSource));
            $missingInstallPath = SkeletonHttpConsumerFixture::request($root, 'api');
            $this->assertApiFailure($missingInstallPath, 500, 'http-infrastructure-failure');
            self::assertStringNotContainsString('missing-core-kernel-package', $missingInstallPath['stdout']);
            self::assertStringNotContainsString('composer require', $missingInstallPath['stdout']);
            self::assertStringNotContainsString('PSR-7/17 implementation', $missingInstallPath['stdout']);
            self::assertFileDoesNotExist($booterMarker);
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testCustomArtifactLocationNeverFallsBackToPreviouslyPreparedDefaultGeneration(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            self::assertFileExists($root . '/var/cache/web/current');
            self::assertFileExists($root . '/var/cache/api/current');
            $configuration = SkeletonHttpConsumerFixture::readPhpArray($root . '/config/app.php');
            $configuration['artifactsCacheDir'] = 'var/custom-cache';
            SkeletonHttpConsumerFixture::writePhpArray($root . '/config/app.php', $configuration);

            $response = SkeletonHttpConsumerFixture::request($root, 'api');
            $this->assertApiFailure($response, 503, 'http-artifact-runtime-unavailable');
            self::assertDirectoryDoesNotExist($root . '/var/custom-cache');
            self::assertFileExists($root . '/var/cache/api/current');
            self::assertStringNotContainsString('var/custom-cache', $response['stdout']);
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testEmergencyResponsesAreAvailableForWebApiAndHeadWithoutComposerOrFactories(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            $autoload = $root . '/vendor/autoload.php';
            $realAutoload = $root . '/vendor/autoload.real.php';
            self::assertTrue(rename($autoload, $realAutoload));

            $web = SkeletonHttpConsumerFixture::request($root, 'web');
            $this->assertWebFailure($web, 503, 'Application dependencies unavailable');
            self::assertStringContainsString('HTTP 503 Service Unavailable', $web['stdout']);

            $head = SkeletonHttpConsumerFixture::request($root, 'web', 'HEAD');
            self::assertSame(0, $head['exitCode']);
            self::assertSame(503, $this->responseStatus($head));
            self::assertSame('', $head['stdout']);

            $api = SkeletonHttpConsumerFixture::request($root, 'api');
            $this->assertApiFailure($api, 503, 'http-autoload-unavailable');
            $apiRepeat = SkeletonHttpConsumerFixture::request($root, 'api');
            self::assertSame($api['stdout'], $apiRepeat['stdout']);
            self::assertStringNotContainsString('PRIVATE_', $api['stdout']);
            self::assertStringNotContainsString('PSR-7/17 implementation', $api['stdout']);

            self::assertTrue(rename($realAutoload, $autoload));
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testEmergencyHttpStatusHeadersAndHeadBodyAreObservedOnTheNativeWire(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            $configPath = $root . '/config/app.php';
            $configuration = SkeletonHttpConsumerFixture::readPhpArray($configPath);
            $configuration['artifactsCacheDir'] = '../PRIVATE_CACHE_ROOT';
            SkeletonHttpConsumerFixture::writePhpArray($configPath, $configuration);
            $this->assertEmergencyWireResponses($root, 'http-bootstrap-invalid');

            $autoload = $root . '/vendor/autoload.php';
            self::assertTrue(rename($autoload, $autoload . '.disabled'));
            $this->assertEmergencyWireResponses($root, 'http-autoload-unavailable');
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    private function assertEmergencyWireResponses(string $root, string $reason): void
    {
        foreach (['web', 'api'] as $target) {
            $get = SkeletonHttpConsumerFixture::requestOverHttp($root, $target, 'GET');
            $head = SkeletonHttpConsumerFixture::requestOverHttp($root, $target, 'HEAD');
            $repeat = SkeletonHttpConsumerFixture::requestOverHttp($root, $target, 'GET');
            self::assertSame(503, $get['status']);
            self::assertSame(503, $head['status']);
            self::assertSame($get['body'], $repeat['body']);
            self::assertSame('', $head['body']);
            self::assertSame('', $get['diagnostics']);
            self::assertSame('', $head['diagnostics']);
            self::assertSame('', $repeat['diagnostics']);
            self::assertSame('no-store', $get['headers']['cache-control']);
            self::assertSame('no-store', $head['headers']['cache-control']);
            self::assertSame((string) strlen($get['body']), $get['headers']['content-length']);
            self::assertSame($get['headers']['content-length'], $head['headers']['content-length']);
            self::assertSame($get['headers']['content-type'], $head['headers']['content-type']);
            self::assertStringNotContainsString('PRIVATE_', $get['body']);
            if ($target === 'web') {
                self::assertSame('text/html; charset=utf-8', $get['headers']['content-type']);
                self::assertStringContainsString('HTTP 503 Service Unavailable', $get['body']);
                self::assertStringContainsString(
                    $reason === 'http-bootstrap-invalid' ? 'Application bootstrap configuration invalid' : 'Application dependencies unavailable',
                    $get['body'],
                );
            } else {
                self::assertSame('application/json', $get['headers']['content-type']);
                $payload = json_decode($get['body'], true, 512, JSON_THROW_ON_ERROR);
                self::assertSame(503, $payload['status']);
                self::assertSame($reason, $payload['reason']);
            }
        }
    }

    public function testSuccessfulClassicSapiRequestsPreserveTheCompleteUnreadBodyAndEmitOnce(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            $web = SkeletonHttpConsumerFixture::requestOverHttp($root, 'web', 'GET');

            self::assertSame(200, $web['status']);
            self::assertSame('text/html; charset=utf-8', $web['headers']['content-type']);
            self::assertStringContainsString('<title>Hello Coretsia</title>', $web['body']);
            self::assertSame('', $web['diagnostics']);

            $head = SkeletonHttpConsumerFixture::requestOverHttp($root, 'web', 'HEAD');

            self::assertSame(405, $head['status']);
            self::assertSame('GET', $head['headers']['allow'] ?? null);
            self::assertSame('', $head['body']);
            self::assertSame('', $head['diagnostics']);

            $api = SkeletonHttpConsumerFixture::requestOverHttp($root, 'api', 'GET');

            self::assertSame(200, $api['status']);
            self::assertSame('application/json', $api['headers']['content-type']);
            self::assertSame(
                ['message' => 'Hello Coretsia'],
                json_decode($api['body'], true, 512, JSON_THROW_ON_ERROR),
            );
            self::assertSame('', $api['diagnostics']);

            $this->installRequestBodyProbe($root);
            SkeletonHttpConsumerFixture::prepareTarget($root, 'api');

            $body = str_repeat("Coretsia unread request body αβγ\n", 4096);
            $post = SkeletonHttpConsumerFixture::requestOverHttp($root, 'api', 'POST', $body);

            self::assertSame(200, $post['status']);
            self::assertSame('application/json', $post['headers']['content-type']);

            $payload = json_decode($post['body'], true, 512, JSON_THROW_ON_ERROR);

            self::assertSame('Hello Coretsia', $payload['message']);
            self::assertSame($body, $payload['body']);
            self::assertSame("invoked\n", file_get_contents($root . '/var/http-body-probe-count'));
            self::assertSame('', $post['diagnostics']);
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testCanonicalKernelDriverInvalidConfigExceptionRetainsItsExistingHttpClassification(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            // A valid prepared generation cannot contain an invalid driver selector.
            // Inject a missing key at runtime without overriding a protected seed binding.
            $repository = $root . '/vendor/coretsia/core-kernel/src/Config/ArrayConfigRepository.php';
            $source = file_get_contents($repository);
            self::assertIsString($source);
            $needle = '    public function has(string $keyPath): bool' . "\n    {";
            self::assertSame(1, substr_count($source, $needle));
            $replacement = $needle . "\n        if (\$keyPath === 'kernel.runtime.http_driver') { return false; }";
            $source = str_replace($needle, $replacement, $source);
            self::assertSame(strlen($source), file_put_contents($repository, $source));

            $response = SkeletonHttpConsumerFixture::request($root, 'api');
            $this->assertApiFailure($response, 503, 'http-runtime-driver-invalid');
            self::assertStringNotContainsString('composer require', $response['stdout']);
            self::assertStringNotContainsString('PSR-7/17 implementation', $response['stdout']);
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    public function testInvalidDriverAndMissingFactoryFailuresKeepTheirCanonicalClassifications(): void
    {
        $root = SkeletonHttpConsumerFixture::create();

        try {
            SkeletonHttpConsumerFixture::writePhpArray(
                $root . '/apps/api/config/kernel.php',
                ['runtime' => ['http_driver' => 'http.frankenphp']],
            );
            SkeletonHttpConsumerFixture::prepareTarget($root, 'api');
            $driver = SkeletonHttpConsumerFixture::request($root, 'api');
            $this->assertApiFailure($driver, 503, 'http-runtime-driver-invalid');
            self::assertStringNotContainsString('composer require', $driver['stdout']);
            self::assertStringNotContainsString('PSR-7/17 implementation', $driver['stdout']);
        } finally {
            SkeletonHttpConsumerFixture::remove($root);
        }
    }

    private function instrumentArtifactRuntimeBooter(string $root): string
    {
        $path = $root . '/vendor/coretsia/core-kernel/src/Boot/ArtifactRuntimeBooter.php';
        $source = file_get_contents($path);
        self::assertIsString($source);
        $needle = '    ): ContainerInterface {';
        self::assertSame(1, substr_count($source, $needle));
        $marker = $root . '/var/artifact-runtime-booter-invoked';
        $replacement = $needle . "\n        \\file_put_contents(" . var_export($marker, true) . ", 'called');";
        $instrumented = str_replace($needle, $replacement, $source);
        self::assertSame(strlen($instrumented), file_put_contents($path, $instrumented));

        return $marker;
    }

    private function setFactory(string $root, string $target, string $factory): void
    {
        SkeletonHttpConsumerFixture::writePhpArray(
            $root . '/apps/' . $target . '/config/http.php',
            ['factory' => $factory],
        );
    }

    private function installRequestBodyProbe(string $root): void
    {
        $actionPath = $root . '/src/Home/Http/Action/HomeAction.php';
        $action = file_get_contents($actionPath);
        self::assertIsString($action);

        $import = "use Coretsia\\Contracts\\Runtime\\AppTargetProviderInterface;\n";
        self::assertSame(1, substr_count($action, $import));

        $action = str_replace(
            $import,
            $import . "use Psr\\Http\\Message\\ServerRequestInterface;\n",
            $action,
        );

        $original = <<<'PHP'
            /**
             * @return string|array{message: string}
             */
            public function __invoke(): string|array
            {
                return match ($this->appTargetProvider->app()) {
                    'web' => self::webDocument(),
                    'api' => ['message' => 'Hello Coretsia'],
        PHP;

        $replacement = <<<'PHP'
            /**
             * @return string|array{message: string, body?: string}
             */
            public function __invoke(ServerRequestInterface $request): string|array
            {
                \file_put_contents(
                    \dirname(__DIR__, 4) . '/var/http-body-probe-count',
                    "invoked\n",
                    \FILE_APPEND | \LOCK_EX,
                );

                return match ($this->appTargetProvider->app()) {
                    'web' => self::webDocument(),
                    'api' => [
                        'message' => 'Hello Coretsia',
                        'body' => $request->getBody()->getContents(),
                    ],
        PHP;

        self::assertSame(1, substr_count($action, $original));
        $action = str_replace($original, $replacement, $action);

        self::assertSame(strlen($action), file_put_contents($actionPath, $action));

        $routePath = $root . '/src/Home/Routing/HomeRouteProvider.php';
        $route = file_get_contents($routePath);
        self::assertIsString($route);

        self::assertSame(1, substr_count($route, "methods: ['GET'],"));
        $route = str_replace("methods: ['GET'],", "methods: ['GET', 'POST'],", $route);

        self::assertSame(strlen($route), file_put_contents($routePath, $route));
    }

    private function installProbeProvider(string $root, string $mode, string $target = 'api'): void
    {
        $directory = $root . '/src/HttpProbe';
        self::assertTrue(is_dir($directory) || mkdir($directory, 0777, true));

        $provider = <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\HttpProbe;

            use Coretsia\Contracts\Config\ConfigRepositoryInterface;
            use Coretsia\Contracts\Routing\RoutingArtifactReadinessInterface;
            use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
            use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
            use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
            use Coretsia\Foundation\Tag\ReservedTags;
            use Coretsia\Platform\Http\HttpKernelInterface;
            use Psr\Http\Message\ResponseFactoryInterface;

            final class HttpProbeProvider implements ContainerDefinitionProviderInterface
            {
                public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
                {
                    MODE_DEFINITIONS
                }
            }
            PHP;

        $definitions = match ($mode) {
            'kernel-only' => <<<'PHP'
                $definitions
                    ->classService('app.http-probe-kernel', HttpProbeKernel::class)
                    ->alias(HttpKernelInterface::class, 'app.http-probe-kernel')
                    ->classService('app.http-probe-hook', HttpProbeHook::class)
                    ->tag(ReservedTags::KERNEL_HOOK_BEFORE_UOW, 'app.http-probe-hook');
                PHP,
            'kernel' => <<<'PHP'
                $definitions
                    ->classService('app.http-probe-kernel', HttpProbeKernel::class)
                    ->alias(HttpKernelInterface::class, 'app.http-probe-kernel')
                    ->classService('app.http-probe-hook', HttpProbeHook::class)
                    ->tag(ReservedTags::KERNEL_HOOK_BEFORE_UOW, 'app.http-probe-hook');
                PHP,
            'external-partial' => <<<'PHP'
                $definitions
                    ->classService('app.http-probe-factory', \Nyholm\Psr7\Factory\Psr17Factory::class)
                    ->alias(ResponseFactoryInterface::class, 'app.http-probe-factory')
                    ->alias(\Psr\Http\Message\StreamFactoryInterface::class, 'app.http-probe-factory');
                PHP,
            'factory-mismatch' => <<<'PHP'
                $definitions
                    ->classService('app.http-probe-factory', WrongResponseFactory::class)
                    ->alias(ResponseFactoryInterface::class, 'app.http-probe-factory');
                PHP,
            'factory-throws' => <<<'PHP'
                $definitions
                    ->classService('app.http-probe-factory', ThrowingResponseFactory::class)
                    ->alias(ResponseFactoryInterface::class, 'app.http-probe-factory');
                PHP,
            'factory-invalid-binding' => <<<'PHP'
                $definitions
                    ->classService('app.http-probe-factory', \stdClass::class)
                    ->alias(ResponseFactoryInterface::class, 'app.http-probe-factory');
                PHP,
            'routing-binding-invalid' => <<<'PHP'
                $definitions
                    ->classService('app.routing-probe', \stdClass::class)
                    ->alias(RoutingArtifactReadinessInterface::class, 'app.routing-probe');
                PHP,
            'routing-binding-throws' => <<<'PHP'
                $definitions
                    ->classService('app.routing-probe', ThrowingRoutingReadiness::class)
                    ->alias(RoutingArtifactReadinessInterface::class, 'app.routing-probe');
                PHP,
            'kernel-routing-invalid' => <<<'PHP'
                $definitions
                    ->classService('app.http-probe-kernel', HttpProbeKernel::class)
                    ->alias(HttpKernelInterface::class, 'app.http-probe-kernel')
                    ->classService('app.http-probe-hook', HttpProbeHook::class)
                    ->tag(ReservedTags::KERNEL_HOOK_BEFORE_UOW, 'app.http-probe-hook')
                    ->classService('app.routing-probe', \stdClass::class)
                    ->alias(RoutingArtifactReadinessInterface::class, 'app.routing-probe');
                PHP,
            'kernel-routing-throws' => <<<'PHP'
                $definitions
                    ->classService('app.http-probe-kernel', HttpProbeKernel::class)
                    ->alias(HttpKernelInterface::class, 'app.http-probe-kernel')
                    ->classService('app.http-probe-hook', HttpProbeHook::class)
                    ->tag(ReservedTags::KERNEL_HOOK_BEFORE_UOW, 'app.http-probe-hook')
                    ->classService('app.routing-probe', ThrowingRoutingReadiness::class)
                    ->alias(RoutingArtifactReadinessInterface::class, 'app.routing-probe');
                PHP,
            default => throw new RuntimeException('skeleton-http-test-probe-mode-invalid'),
        };

        $provider = str_replace('MODE_DEFINITIONS', $definitions, $provider);
        self::assertSame(strlen($provider), file_put_contents($directory . '/HttpProbeProvider.php', $provider));

        if (str_starts_with($mode, 'kernel')) {
            $kernel = <<<'PHP'
                <?php

                declare(strict_types=1);

                namespace App\HttpProbe;

                use Coretsia\Platform\Http\HttpKernelInterface;
                use Psr\Http\Message\ServerRequestInterface;
                use Psr\Http\Message\ResponseInterface;

                final class HttpProbeKernel implements HttpKernelInterface
                {
                    public function __construct()
                    {
                        file_put_contents(dirname(__DIR__, 2) . '/var/http-kernel-resolved', 'resolved');
                    }

                    public function handle(ServerRequestInterface $request): ResponseInterface
                    {
                        throw new \RuntimeException('PRIVATE_HTTP_KERNEL_EXECUTED');
                    }
                }
                PHP;
            $hook = <<<'PHP'
                <?php

                declare(strict_types=1);

                namespace App\HttpProbe;

                use Coretsia\Contracts\Runtime\Hook\BeforeUowHookInterface;

                final class HttpProbeHook implements BeforeUowHookInterface
                {
                    public function beforeUow(array $context): void
                    {
                        file_put_contents(dirname(__DIR__, 2) . '/var/http-uow-started', 'started');
                    }
                }
                PHP;
            self::assertSame(strlen($kernel), file_put_contents($directory . '/HttpProbeKernel.php', $kernel));
            self::assertSame(strlen($hook), file_put_contents($directory . '/HttpProbeHook.php', $hook));
        }

        if ($mode === 'factory-mismatch') {
            $class = <<<'PHP'
                <?php

                declare(strict_types=1);

                namespace App\HttpProbe;

                use Psr\Http\Message\ResponseFactoryInterface;
                use Psr\Http\Message\ResponseInterface;

                final class WrongResponseFactory implements ResponseFactoryInterface
                {
                    public function createResponse(int $code = 200, string $reasonPhrase = ''): ResponseInterface
                    {
                        throw new \RuntimeException('PRIVATE_WRONG_FACTORY_INVOKED');
                    }
                }
                PHP;
            self::assertSame(strlen($class), file_put_contents($directory . '/WrongResponseFactory.php', $class));
        }

        if ($mode === 'factory-throws') {
            $class = <<<'PHP'
                <?php

                declare(strict_types=1);

                namespace App\HttpProbe;

                use Psr\Http\Message\ResponseFactoryInterface;
                use Psr\Http\Message\ResponseInterface;

                final class ThrowingResponseFactory implements ResponseFactoryInterface
                {
                    public function __construct()
                    {
                        throw new \RuntimeException('PRIVATE_FACTORY_CONSTRUCTION');
                    }

                    public function createResponse(int $code = 200, string $reasonPhrase = ''): ResponseInterface
                    {
                        throw new \RuntimeException('PRIVATE_FACTORY_INVOKED');
                    }
                }
                PHP;
            self::assertSame(strlen($class), file_put_contents($directory . '/ThrowingResponseFactory.php', $class));
        }

        if (in_array($mode, ['routing-binding-throws', 'kernel-routing-throws'], true)) {
            $class = <<<'PHP'
                <?php

                declare(strict_types=1);

                namespace App\HttpProbe;

                use Coretsia\Contracts\Routing\RoutingArtifactReadinessInterface;

                final class ThrowingRoutingReadiness implements RoutingArtifactReadinessInterface
                {
                    public function __construct()
                    {
                        throw new \RuntimeException('PRIVATE_ROUTING_READINESS_CONSTRUCTION');
                    }

                    public function assertReady(): void
                    {
                    }
                }
                PHP;
            self::assertSame(strlen($class), file_put_contents($directory . '/ThrowingRoutingReadiness.php', $class));
        }

        $providersPath = $root . '/apps/providers.php';
        $providers = require $providersPath;
        $providers[$target][] = 'App\\HttpProbe\\HttpProbeProvider';
        self::assertSame(
            strlen("<?php\n\nreturn " . var_export($providers, true) . ";\n"),
            file_put_contents($providersPath, "<?php\n\nreturn " . var_export($providers, true) . ";\n"),
        );
    }

    /** @return array<string, mixed> */
    private function assertApiFailure(array $response, int $status, string $reason): array
    {
        self::assertSame(0, $response['exitCode'], $response['stderr']);
        self::assertSame($status, $this->responseStatus($response));
        $payload = $this->apiPayload($response);
        self::assertSame($status, $payload['status']);
        self::assertSame($reason, $payload['reason']);
        self::assertSame(['status', 'reason', 'heading', 'description', 'selection', 'guidance'], array_keys($payload));
        self::assertIsString($payload['heading']);
        self::assertIsString($payload['description']);
        self::assertIsArray($payload['guidance']);
        self::assertTrue(array_is_list($payload['guidance']));

        if (!in_array($reason, [
            'http-factory-implementation-unavailable',
            'http-factory-contract-invalid',
            'http-factory-selection-mismatch',
        ], true)) {
            self::assertNull($payload['selection']);
        }

        foreach ($payload['guidance'] as $instruction) {
            self::assertIsString($instruction);
        }

        self::assertSame(
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
            $response['stdout'],
        );
        self::assertStringNotContainsString('PRIVATE_', $response['stdout']);

        return $payload;
    }

    private function assertWebFailure(array $response, int $status, string $heading): void
    {
        self::assertSame(0, $response['exitCode'], $response['stderr']);
        self::assertSame($status, $this->responseStatus($response));
        self::assertStringStartsWith('<!DOCTYPE html>', $response['stdout']);
        self::assertStringContainsString($heading, $response['stdout']);
        self::assertStringContainsString('HTTP ' . $status, $response['stdout']);
        self::assertStringNotContainsString('PRIVATE_', $response['stdout']);
    }

    /** @return array<string, mixed> */
    private function apiPayload(array $response): array
    {
        $payload = json_decode($response['stdout'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);

        return $payload;
    }

    private function responseStatus(array $response): int
    {
        self::assertMatchesRegularExpression('/\ACORETSIA_HTTP_STATUS:([0-9]{3})\n\z/', $response['stderr']);
        preg_match('/\ACORETSIA_HTTP_STATUS:([0-9]{3})\n\z/', $response['stderr'], $matches);

        return (int) $matches[1];
    }

    private function removePath(string $path): void
    {
        if (is_link($path) || is_file($path)) {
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

    private function replaceDirectory(string $source, string $destination): void
    {
        $this->removePath($destination);
        self::assertTrue(mkdir($destination, 0777, true));
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $item) {
            $relative = substr($item->getPathname(), strlen(rtrim($source, '/\\')) + 1);
            $target = $destination . '/' . $relative;

            if ($item->isDir()) {
                if (!is_dir($target)) {
                    self::assertTrue(mkdir($target, 0777, true));
                }

                continue;
            }

            if (!is_dir(dirname($target))) {
                self::assertTrue(mkdir(dirname($target), 0777, true));
            }

            self::assertTrue(copy($item->getPathname(), $target));
        }
    }
}
