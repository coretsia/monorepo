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

use Composer\InstalledVersions;
use Coretsia\Kernel\DependencySync\Composer\ComposerManifestStore;
use Coretsia\Kernel\DependencySync\Composer\ComposerSyncCoordinator;
use Coretsia\Kernel\DependencySync\Exception\DependencySyncErrorCodes;
use Coretsia\Kernel\DependencySync\Process\DependencySyncProcessRunner;
use Coretsia\Kernel\DependencySync\ProjectDependencySync;
use Coretsia\Kernel\DependencySync\ProjectPackagePlan;
use Coretsia\Kernel\DependencySync\Verification\DependencySyncVerificationCodec;
use Coretsia\Tools\Support\ReleaseLine;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
final class DependencySyncFreshProcessVerificationTest extends TestCase
{
    private static bool $composerVerified = false;

    private static ?string $consumerTemplate = null;

    public static function tearDownAfterClass(): void
    {
        if (self::$consumerTemplate !== null) {
            self::remove(self::$consumerTemplate);
            self::$consumerTemplate = null;
        }
    }

    public function testVerifierAdapterUsesOnlyPublicFacadeAndMachineProtocolBoundary(): void
    {
        $repoRoot = \dirname(__DIR__, 3);
        $source = \file_get_contents($repoRoot . '/packages/core/kernel/bin/dependency-sync-verify.php');

        self::assertIsString($source);
        self::assertStringContainsString('ProjectDependencySync::create()', $source);
        self::assertStringContainsString('->verifyInstalled(', $source);

        foreach (
            [
                'InstalledProjectVerifier',
                'ComposerManifestReader',
                'ModulePlanResolver',
                'ModuleGraphResolver',
                'ModuleResolutionOrchestrator',
            ] as $forbidden
        ) {
            self::assertStringNotContainsString($forbidden, $source);
        }

        self::assertStringContainsString('ob_start()', $source);
        self::assertStringContainsString('ob_end_clean()', $source);
    }

    public function testFreshVerifierTimeoutMapsToVerificationExecutionFailure(): void
    {
        $method = new \ReflectionMethod(ComposerSyncCoordinator::class, 'runFreshVerifier');
        $path = $method->getFileName();

        self::assertIsString($path);

        $lines = \file($path);

        self::assertIsArray($lines);

        $methodSource = \implode(
            '',
            \array_slice(
                $lines,
                $method->getStartLine() - 1,
                $method->getEndLine() - $method->getStartLine() + 1,
            ),
        );

        self::assertStringContainsString('VERIFICATION_TIMEOUT_SECONDS', $methodSource);
        self::assertStringContainsString("\$result['timedOut']", $methodSource);
        self::assertStringContainsString('VERIFICATION_EXECUTION_FAILED', $methodSource);
    }

    public function testBufferedPhpOutputIsRejectedWithoutContaminatingVerificationProtocol(): void
    {
        $root = self::consumer();

        try {
            $manifest = \json_decode(
                (string) \file_get_contents($root . '/composer.json'),
                true,
                flags: \JSON_THROW_ON_ERROR,
            );
            self::assertArrayHasKey('coretsia/platform-errors', $manifest['require']);

            $cli = \json_decode(
                (string) \file_get_contents($root . '/repository/coretsia-platform-cli/composer.json'),
                true,
                flags: \JSON_THROW_ON_ERROR,
            );
            self::assertSame(
                ReleaseLine::fromFile(
                    \dirname(__DIR__, 3) . '/tools/release/release-line.json',
                )->publicConstraint(),
                $cli['require']['coretsia/platform-errors'] ?? null,
            );

            $lock = \json_decode(
                (string) \file_get_contents($root . '/composer.lock'),
                true,
                flags: \JSON_THROW_ON_ERROR,
            );
            self::assertContains(
                'coretsia/platform-errors',
                \array_column($lock['packages'] ?? [], 'name'),
            );

            $installed = \json_decode(
                (string) \file_get_contents($root . '/vendor/composer/installed.json'),
                true,
                flags: \JSON_THROW_ON_ERROR,
            );
            self::assertContains(
                'coretsia/platform-errors',
                \array_column($installed['packages'] ?? [], 'name'),
            );

            $input = self::verificationInput($root);

            \file_put_contents(
                $root . '/config/app.php',
                "<?php\n\n"
                . "echo 'buffered-noise';\n\n"
                . "return [];\n",
            );

            $result = self::runInstalledVerifier($root, $input);

            self::assertSame(2, $result['exitCode']);
            self::assertFalse($result['timedOut']);
            self::assertSame(
                '{"schemaVersion":1,"status":"error","code":"INSTALLED_PLAN_MISMATCH"}',
                $result['stdout'],
            );
            self::assertStringNotContainsString('buffered-noise', $result['stdout']);
        } finally {
            self::remove($root);
        }
    }

    public function testDirectStdoutContaminationIsRejectedByParentProtocolBoundary(): void
    {
        $root = self::consumer();

        try {
            $input = self::verificationInput($root);

            \file_put_contents(
                $root . '/config/app.php',
                "<?php\n\n"
                . "fwrite(STDOUT, 'protocol-noise');\n\n"
                . "return [];\n",
            );

            self::assertSame(
                DependencySyncErrorCodes::VERIFICATION_EXECUTION_FAILED,
                self::parentVerifierErrorCode($root, $input),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testStructurallyInvalidVerificationInputNeverEntersInstalledVerifier(): void
    {
        $root = self::consumer();
        $marker = $root . '/verification-entered';

        try {
            $validInput = self::verificationInput($root);
            $count = 0;
            $unsupportedSchema = \str_replace(
                '"schemaVersion":1',
                '"schemaVersion":2',
                $validInput,
                $count,
            );

            self::assertSame(1, $count);

            \file_put_contents(
                $root . '/config/app.php',
                "<?php\n\n"
                . "file_put_contents("
                . \var_export($marker, true)
                . ", 'entered');\n\n"
                . "return [];\n",
            );

            foreach (
                [
                    '{',
                    $unsupportedSchema,
                    \str_repeat(
                        'x',
                        ProjectDependencySync::MAX_VERIFICATION_INPUT_BYTES + 1,
                    ),
                ] as $input
            ) {
                $result = self::runInstalledVerifier($root, $input);

                self::assertSame(2, $result['exitCode']);
                self::assertFalse($result['timedOut']);
                self::assertSame(
                    [
                        'schemaVersion' => 1,
                        'status' => 'error',
                        'code' => DependencySyncErrorCodes::VERIFICATION_INPUT_INVALID,
                    ],
                    \json_decode(
                        $result['stdout'],
                        true,
                        512,
                        \JSON_THROW_ON_ERROR,
                    ),
                );
                self::assertFileDoesNotExist($marker);
            }
        } finally {
            self::remove($root);
        }
    }

    public function testValidInputWithInstalledMetadataDivergenceFailsWithPlanMismatch(): void
    {
        $root = self::consumer();

        try {
            $input = self::verificationInput($root);
            $path = $root . '/vendor/composer/installed.json';
            $document = \json_decode(
                (string) \file_get_contents($path),
                true,
                512,
                \JSON_THROW_ON_ERROR,
            );

            self::assertIsArray($document);
            self::assertIsArray($document['packages'] ?? null);

            $updated = false;

            foreach ($document['packages'] as &$package) {
                if (
                    !\is_array($package)
                    || ($package['name'] ?? null)
                    !== 'coretsia/core-kernel'
                ) {
                    continue;
                }

                self::assertIsArray($package['extra']['coretsia'] ?? null);

                $package['extra']['coretsia']
                ['requires'] = [];
                $updated = true;

                break;
            }

            unset($package);

            self::assertTrue($updated);

            \file_put_contents(
                $path,
                \json_encode(
                    $document,
                    \JSON_THROW_ON_ERROR
                    | \JSON_PRETTY_PRINT
                    | \JSON_UNESCAPED_SLASHES,
                ) . "\n",
            );

            self::assertSame(
                DependencySyncErrorCodes::INSTALLED_PLAN_MISMATCH,
                self::directVerifierErrorCode($root, $input),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testMalformedInstalledConsoleProvidersMetadataFailsWithInstalledMetadataInvalid(): void
    {
        $root = self::consumer();

        try {
            $input = self::verificationInput($root);

            self::assertSuccessfulInstalledVerification($root, $input);

            $path = $root . '/vendor/composer/installed.json';
            $document = \json_decode(
                (string) \file_get_contents($path),
                true,
                512,
                \JSON_THROW_ON_ERROR,
            );

            self::assertIsArray($document['packages'] ?? null);

            $index = \array_search(
                'coretsia/platform-http',
                \array_column($document['packages'], 'name'),
                true,
            );

            self::assertIsInt($index);
            self::assertSame(
                'installed-project',
                $document['packages'][$index]['extra']['coretsia']
                ['consoleProviders'][0]['availability'],
            );

            foreach (
                [
                    'enabled' => null,
                    'invalid-console-provider-availability' => DependencySyncErrorCodes::INSTALLED_METADATA_INVALID,
                ] as $availability => $expectedCode
            ) {
                $document['packages'][$index]['extra']['coretsia']
                ['consoleProviders'][0]['availability'] = $availability;

                self::assertIsInt(
                    \file_put_contents(
                        $path,
                        \json_encode(
                            $document,
                            \JSON_THROW_ON_ERROR
                            | \JSON_PRETTY_PRINT
                            | \JSON_UNESCAPED_SLASHES,
                        ) . "\n",
                    ),
                );

                if ($expectedCode === null) {
                    self::assertSuccessfulInstalledVerification($root, $input);

                    continue;
                }

                self::assertSame(
                    $expectedCode,
                    self::directVerifierErrorCode($root, $input),
                );
            }
        } finally {
            self::remove($root);
        }
    }

    public function testValidInputWithChangedPolicyFailsWithInstalledPlanMismatch(): void
    {
        $root = self::consumer();

        try {
            $input = self::verificationInput($root);
            $approved = DependencySyncVerificationCodec::decodeEnvelope($input)['plan'];
            $modulePlans = self::verificationInput($root, true);

            self::assertSame(
                ['console' => 'micro', 'web' => 'micro'],
                $approved->effectivePresetsByTarget(),
            );
            self::assertSuccessfulInstalledVerification($root, $input);

            self::assertIsInt(
                \file_put_contents(
                    $root . '/config/app.php',
                    "<?php\n\n"
                    . "return ['presets' => ['web' => 'hybrid']];\n",
                ),
            );

            $changed = self::runAdapter($root, ['plan'], 0)['result'];

            self::assertSame($approved->applications(), $changed['applications']);
            self::assertSame(
                ['console' => 'micro', 'web' => 'hybrid'],
                $changed['effectivePresetsByTarget'],
            );
            self::assertSame(
                $approved->enabledModuleIdsByTarget(),
                $changed['enabledModuleIdsByTarget'],
            );
            self::assertSame(
                $approved->unionModuleIds(),
                $changed['unionModuleIds'],
            );
            self::assertSame($modulePlans, self::verificationInput($root, true));

            self::assertSame(
                DependencySyncErrorCodes::INSTALLED_PLAN_MISMATCH,
                self::directVerifierErrorCode($root, $input),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testValidInputWithChangedWorkerPresetFailsWithInstalledPlanMismatch(): void
    {
        $root = self::consumer();

        try {
            $package = 'coretsia/platform-worker';

            $manifest = \json_decode(
                (string) \file_get_contents($root . '/composer.json'),
                true,
                512,
                \JSON_THROW_ON_ERROR,
            );

            self::assertArrayNotHasKey($package, $manifest['require']);
            self::assertDirectoryDoesNotExist($root . '/vendor/' . $package);
            self::assertFileExists($root . '/repository/coretsia-platform-worker/composer.json');

            $bootstrap = "<?php\n\n"
                . "return ['activeTargets' => ['web', 'worker'], "
                . "'presets' => ['worker' => '%s']];\n";

            self::assertIsInt(
                \file_put_contents(
                    $root . '/config/app.php',
                    \sprintf($bootstrap, 'hybrid'),
                ),
            );

            $planned = self::runAdapter($root, ['plan'], 0)['result'];
            $reviewed = self::runAdapter($root, ['review'], 0)['result'];

            self::assertSame(['console', 'web', 'worker'], $planned['applications']);
            self::assertSame(
                ['console' => 'micro', 'web' => 'micro', 'worker' => 'hybrid'],
                $planned['effectivePresetsByTarget'],
            );
            self::assertSame($planned, $reviewed['plan']);
            self::assertFalse($reviewed['changed']);
            self::assertSame(
                [$package => $planned['desiredRootRequirements'][$package]],
                $reviewed['managedRequireWrites'],
            );
            self::assertSame([], $reviewed['managedRequireRemovals']);

            $applied = self::runAdapter($root, ['apply'], 0)['result'];

            self::assertTrue($applied['changed']);
            self::assertSame($planned, $applied['plan']);
            self::assertSame(
                $reviewed['managedRequireWrites'],
                $applied['managedRequireWrites'],
            );
            self::assertSame([], $applied['managedRequireRemovals']);
            self::assertFileExists($root . '/vendor/' . $package . '/composer.json');
            self::assertNoRecoveryReceipts($root);

            $input = self::verificationInput($root);
            $approved = DependencySyncVerificationCodec::decodeEnvelope($input)['plan'];

            self::assertSame($planned['applications'], $approved->applications());
            self::assertSame(
                $planned['effectivePresetsByTarget'],
                $approved->effectivePresetsByTarget(),
            );
            self::assertSame(
                $planned['enabledModuleIdsByTarget'],
                $approved->enabledModuleIdsByTarget(),
            );
            self::assertSame(
                $planned['unionModuleIds'],
                $approved->unionModuleIds(),
            );
            self::assertSame(
                [
                    'core.foundation',
                    'core.kernel',
                    'platform.logging',
                    'platform.redaction',
                    'platform.worker',
                ],
                $approved->enabledModuleIdsByTarget()['worker'],
            );
            self::assertSame(
                $package,
                $approved->expectedModuleMetadataById()['platform.worker']['composerName'],
            );

            $before = \json_decode(
                self::verificationInput($root, true),
                true,
                512,
                \JSON_THROW_ON_ERROR,
            );

            self::assertInstalledModulePlansMatchApproval($before, $approved);
            self::assertSuccessfulInstalledVerification($root, $input);

            $installation = [];

            foreach (
                [
                    'composer.json',
                    'composer.lock',
                    'vendor/composer/installed.json',
                    'vendor/composer/installed.php',
                    'vendor/coretsia/platform-worker/composer.json',
                ] as $path
            ) {
                $bytes = \file_get_contents($root . '/' . $path);

                self::assertIsString($bytes);

                $installation[$path] = $bytes;
            }

            self::assertIsInt(
                \file_put_contents(
                    $root . '/config/app.php',
                    \sprintf($bootstrap, 'micro'),
                ),
            );

            $changed = self::runAdapter($root, ['plan'], 0)['result'];
            $expectedEnabled = $approved->enabledModuleIdsByTarget();

            $expectedEnabled['worker'] = [
                'core.foundation',
                'core.kernel',
                'platform.logging',
                'platform.redaction',
            ];

            self::assertSame($approved->applications(), $changed['applications']);
            self::assertSame(
                ['console' => 'micro', 'web' => 'micro', 'worker' => 'micro'],
                $changed['effectivePresetsByTarget'],
            );
            self::assertSame($expectedEnabled, $changed['enabledModuleIdsByTarget']);
            self::assertSame(
                \array_values(
                    \array_diff($approved->unionModuleIds(), ['platform.worker']),
                ),
                $changed['unionModuleIds'],
            );
            self::assertArrayNotHasKey($package, $changed['desiredRootRequirements']);

            $after = \json_decode(
                self::verificationInput($root, true),
                true,
                512,
                \JSON_THROW_ON_ERROR,
            );

            self::assertSame($approved->applications(), \array_keys($after));
            self::assertSame($before['console'], $after['console']);
            self::assertSame($before['web'], $after['web']);
            self::assertSame($expectedEnabled['worker'], $after['worker']['enabled']);
            self::assertSame(
                $expectedEnabled['worker'],
                \array_keys($after['worker']['modules']),
            );

            self::assertSame(
                DependencySyncErrorCodes::INSTALLED_PLAN_MISMATCH,
                self::directVerifierErrorCode($root, $input),
            );

            foreach ($installation as $path => $bytes) {
                self::assertSame($bytes, \file_get_contents($root . '/' . $path));
            }

            self::assertNoRecoveryReceipts($root);
        } finally {
            self::remove($root);
        }
    }

    public function testTrustedPolicyMutationDuringVerificationIsCaughtByFinalStateRecheck(): void
    {
        $root = self::consumer();

        try {
            $input = self::verificationInput($root);

            \file_put_contents(
                $root . '/config/app.php',
                <<<'PHP'
<?php

file_put_contents(
    dirname(__DIR__) . '/composer.json',
    " \n",
    FILE_APPEND,
);

return [];
PHP,
            );

            self::assertSame(
                DependencySyncErrorCodes::PROJECT_STATE_CHANGED,
                self::directVerifierErrorCode($root, $input),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testParentRejectsMalformedNonCanonicalAndExitCodeMismatchProtocol(): void
    {
        $cases = [
            ['not-json', 0],
            [
                '{"schemaVersion":1,"status":"ok"}',
                1,
            ],
            [
                ' {"schemaVersion":1,"status":"ok"}',
                0,
            ],
            [
                '{"status":"ok","schemaVersion":1}',
                0,
            ],
            [
                '{"schemaVersion":1,"status":"ok",'
                . '"status":"ok"}',
                0,
            ],
            [\str_repeat('x', 4097), 0],
        ];

        foreach ($cases as [$stdout, $exitCode]) {
            $root = self::consumer();

            try {
                $input = self::verificationInput($root);

                self::writeProtocolFixture(
                    $root,
                    $stdout,
                    $exitCode,
                );

                self::assertSame(
                    DependencySyncErrorCodes::VERIFICATION_EXECUTION_FAILED,
                    self::parentVerifierErrorCode($root, $input),
                );
            } finally {
                self::remove($root);
            }
        }
    }

    public function testMissingVerifierScriptFailsWithVerificationExecutionCode(): void
    {
        $root = self::consumer();

        try {
            $input = self::verificationInput($root);
            $script = self::installedVerifierPath($root);

            self::assertFileExists($script);
            self::assertTrue(\unlink($script));

            self::assertSame(
                DependencySyncErrorCodes::VERIFICATION_EXECUTION_FAILED,
                self::parentVerifierErrorCode($root, $input),
            );
            self::assertNoRecoveryReceipts($root);
        } finally {
            self::remove($root);
        }
    }

    public function testChangedActiveTargetsAreRejectedFromFreshConfiguration(): void
    {
        $root = self::consumer();

        try {
            $input = self::verificationInput($root);

            \file_put_contents(
                $root . '/config/app.php',
                '<?php return ["activeTargets" => ["web", "worker"]];',
            );

            self::assertSame(
                DependencySyncErrorCodes::INSTALLED_PLAN_MISMATCH,
                self::directVerifierErrorCode($root, $input),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testChangedActiveTargetModuleOverridesAreRejectedEvenWithSameComposerUnion(): void
    {
        $root = self::consumer();

        try {
            $input = self::verificationInput($root);

            \file_put_contents(
                $root . '/config/app.php',
                '<?php return ["moduleOverrides" => ["web" => ["include" => ["platform.logging"]]]];',
            );

            self::assertSame(
                DependencySyncErrorCodes::INSTALLED_PLAN_MISMATCH,
                self::directVerifierErrorCode($root, $input),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testMalformedBootstrapSourceMapsToPlanMismatchWithoutProtocolLeakage(): void
    {
        $root = self::consumer();

        try {
            $input = self::verificationInput($root);

            \file_put_contents(
                $root . '/.env',
                "CORETSIA_BOOT_ACTIVE_TARGETS=[\"invalid-secret-target\"]\n",
            );

            $result = self::runInstalledVerifier($root, $input);

            self::assertSame(2, $result['exitCode']);
            self::assertFalse($result['timedOut']);
            self::assertSame(
                '{"schemaVersion":1,"status":"error","code":"INSTALLED_PLAN_MISMATCH"}',
                $result['stdout'],
            );
            self::assertStringNotContainsString('invalid-secret-target', $result['stdout']);
            self::assertStringNotContainsString($root, $result['stdout']);
        } finally {
            self::remove($root);
        }
    }

    public function testNonInstallationBootstrapFieldsAndJsonObjectKeyOrderDoNotCauseFalseDrift(): void
    {
        $root = self::consumer();

        try {
            \file_put_contents(
                $root . '/.env',
                "CORETSIA_BOOT_PRESETS={\"web\":\"micro\",\"worker\":\"hybrid\"}\n"
                . "CORETSIA_BOOT_MODULE_OVERRIDES_INCLUDE={\"web\":[],\"worker\":[\"platform.worker\"]}\n",
            );

            $input = self::verificationInput($root);

            \file_put_contents(
                $root . '/.env',
                "CORETSIA_BOOT_PRESETS={\"worker\":\"hybrid\",\"web\":\"micro\"}\n"
                . "CORETSIA_BOOT_MODULE_OVERRIDES_INCLUDE={\"worker\":[\"platform.worker\"],\"web\":[]}\n",
            );
            \file_put_contents(
                $root . '/config/app.php',
                '<?php return ["debug" => true, "artifactsCacheDir" => "var/cache-alt"];',
            );

            $result = self::runInstalledVerifier($root, $input);

            self::assertSame(0, $result['exitCode'], $result['stderr']);
            self::assertSame(
                '{"schemaVersion":1,"status":"ok"}',
                $result['stdout'],
            );
        } finally {
            self::remove($root);
        }
    }

    public function testFreshVerificationIgnoresApplicationProvidersAndPreservesRuntimeModuleIdentity(): void
    {
        $root = self::consumer();

        try {
            $manifest = (string) \file_get_contents($root . '/composer.json');
            $lock = (string) \file_get_contents($root . '/composer.lock');
            $installedPath = $root . '/vendor/composer/installed.json';
            $installedBytes = (string) \file_get_contents($installedPath);

            $input = self::verificationInput($root);
            $decoded = DependencySyncVerificationCodec::decodeEnvelope($input);
            $plan = $decoded['plan'];

            $webModules = [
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
            $consoleModules = [
                'core.foundation',
                'core.kernel',
                'platform.cli',
                'platform.errors',
                'platform.logging',
                'platform.redaction',
            ];
            $expectedModules = \array_values(
                \array_unique([...$consoleModules, ...$webModules]),
            );

            \sort($expectedModules, \SORT_STRING);

            self::assertSame(['console', 'web'], $plan->applications());
            self::assertSame(
                ['console' => 'micro', 'web' => 'micro'],
                $plan->effectivePresetsByTarget(),
            );
            self::assertSame(
                [
                    'console' => $consoleModules,
                    'web' => $webModules,
                ],
                $plan->enabledModuleIdsByTarget(),
            );
            self::assertSame($expectedModules, $plan->unionModuleIds());
            self::assertSame(
                $expectedModules,
                \array_keys($plan->expectedModuleMetadataById()),
            );
            self::assertArrayNotHasKey(
                'nyholm/psr7',
                $plan->desiredRootRequirements(),
            );
            self::assertSame(
                ['nyholm/psr7'],
                \array_keys($decoded['protectedThirdPartyRootState']),
            );
            self::assertTrue(
                $decoded['protectedThirdPartyRootState']['nyholm/psr7']['installed'],
            );

            $installed = \json_decode(
                $installedBytes,
                true,
                512,
                \JSON_THROW_ON_ERROR,
            );
            $metadata = [];

            foreach ($installed['packages'] as $package) {
                $module = $package['extra']['coretsia'] ?? [];

                if (($module['kind'] ?? null) !== 'runtime') {
                    continue;
                }

                $requires = $module['requires'];
                $conflicts = $module['conflicts'];

                \sort($requires, \SORT_STRING);
                \sort($conflicts, \SORT_STRING);

                $metadata[$module['moduleId']] = [
                    'composerName' => $package['name'],
                    'requires' => $requires,
                    'conflicts' => $conflicts,
                ];
            }

            \ksort($metadata, \SORT_STRING);

            self::assertSame($plan->expectedModuleMetadataById(), $metadata);

            $modulePlans = self::verificationInput($root, true);
            $actualPlans = \json_decode(
                $modulePlans,
                true,
                512,
                \JSON_THROW_ON_ERROR,
            );

            self::assertInstalledModulePlansMatchApproval($actualPlans, $plan);

            self::assertTrue(\mkdir($root . '/apps/web/config', 0777, true));

            self::assertIsInt(
                \file_put_contents(
                    $root . '/src/VerificationProvider.php',
                    <<<'PHP'
<?php

declare(strict_types=1);

namespace App;

use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;

\file_put_contents(\dirname(__DIR__) . '/provider-autoloaded', 'loaded');

final class VerificationProvider implements ContainerDefinitionProviderInterface
{
    public function __construct()
    {
        \file_put_contents(\dirname(__DIR__) . '/provider-constructed', 'constructed');
    }

    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        \file_put_contents(\dirname(__DIR__) . '/provider-executed', 'executed');
    }
}
PHP,
                ),
            );

            self::assertIsInt(
                \file_put_contents(
                    $root . '/apps/web/config/http.php',
                    <<<'PHP'
<?php

file_put_contents(dirname(__DIR__, 3) . '/phase-b-read', 'read');

throw new RuntimeException('Dependency verification must not load Phase B.');
PHP,
                ),
            );

            $declarations = [
                "<?php\n"
                . "file_put_contents(dirname(__DIR__) . '/provider-declaration-read', 'read');\n"
                . "return ['web' => [\\App\\VerificationProvider::class]];\n",

                "<?php\n"
                . "file_put_contents(dirname(__DIR__) . '/provider-declaration-read', 'read');\n"
                . "return ['web' => ['requiredModules' => ['platform.worker']]];\n",

                "<?php\n"
                . "file_put_contents(dirname(__DIR__) . '/provider-declaration-read', 'read');\n"
                . "throw new RuntimeException('Application providers must not be evaluated.');\n",
            ];

            $providerPath = $root . '/apps/providers.php';

            foreach ($declarations as $declaration) {
                self::assertIsInt(\file_put_contents($providerPath, $declaration));

                self::assertSame($input, self::verificationInput($root));
                self::assertSame($modulePlans, self::verificationInput($root, true));

                $result = self::runInstalledVerifier($root, $input);

                self::assertSame(0, $result['exitCode'], $result['stderr']);
                self::assertFalse($result['timedOut']);
                self::assertSame(
                    '{"schemaVersion":1,"status":"ok"}',
                    $result['stdout'],
                );

                self::assertSame($declaration, \file_get_contents($providerPath));
                self::assertSame($manifest, \file_get_contents($root . '/composer.json'));
                self::assertSame($lock, \file_get_contents($root . '/composer.lock'));
                self::assertSame($installedBytes, \file_get_contents($installedPath));

                foreach (
                    [
                        'provider-declaration-read',
                        'provider-autoloaded',
                        'provider-constructed',
                        'provider-executed',
                        'phase-b-read',
                    ] as $marker
                ) {
                    self::assertFileDoesNotExist($root . '/' . $marker);
                }

                self::assertNoRecoveryReceipts($root);
            }
        } finally {
            self::remove($root);
        }
    }

    public function testReadOnlyAndNoOpApplyDoNotAllocateRecoveryMaterial(): void
    {
        $root = self::consumer();

        try {
            $manifest = (string) \file_get_contents($root . '/composer.json');
            $lock = (string) \file_get_contents($root . '/composer.lock');

            self::assertNoRecoveryReceipts($root);
            self::observeVerifierRecoveryStorage($root);

            $planned = self::runAdapter($root, ['plan'], 0);
            self::assertNoRecoveryReceipts($root);

            $reviewed = self::runAdapter($root, ['review'], 0);
            self::assertNoRecoveryReceipts($root);

            self::assertSame($planned['result'], $reviewed['result']['plan']);
            self::assertFalse($reviewed['result']['changed']);
            self::assertSame([], $reviewed['result']['managedRequireWrites']);
            self::assertSame([], $reviewed['result']['managedRequireRemovals']);
            self::assertFileDoesNotExist($root . '/verification-recovery-observations');

            $result = self::runAdapter($root, ['apply'], 0);

            self::assertFalse($result['result']['changed']);
            self::assertSame($planned['result'], $result['result']['plan']);
            self::assertSame(
                "absent\n",
                \file_get_contents($root . '/verification-recovery-observations'),
            );
            self::assertNoRecoveryReceipts($root);

            $recovery = $root . '/var/dependency-sync/recovery';

            self::assertTrue(\mkdir($recovery, 0777, true));

            self::runAdapter($root, ['plan'], 0);
            self::runAdapter($root, ['review'], 0);

            self::assertDirectoryExists($recovery);
            self::assertSame(
                [],
                new ComposerManifestStore()->inspectRecoveryStorage($root),
            );
            self::assertSame(
                "absent\n",
                \file_get_contents($root . '/verification-recovery-observations'),
            );

            $result = self::runAdapter($root, ['apply'], 0);

            self::assertFalse($result['result']['changed']);
            self::assertSame($planned['result'], $result['result']['plan']);
            self::assertSame(
                "absent\npresent\n",
                \file_get_contents($root . '/verification-recovery-observations'),
            );
            self::assertNoRecoveryReceipts($root);

            self::assertSame($manifest, \file_get_contents($root . '/composer.json'));
            self::assertSame($lock, \file_get_contents($root . '/composer.lock'));
            self::assertFileExists($root . '/var/locks/dependency-sync.lock');
        } finally {
            self::remove($root);
        }
    }

    public function testRealComposerRepairDiscardsRecoveryOnlyAfterSuccessfulVerification(): void
    {
        foreach ([false, true] as $failEffect) {
            $root = self::consumer();

            try {
                $manifest = (string) \file_get_contents($root . '/composer.json');
                $lock = (string) \file_get_contents($root . '/composer.lock');
                $input = self::verificationInput($root);
                $modulePlans = self::verificationInput($root, true);

                self::assertNoRecoveryReceipts($root);
                self::removeRoutingInstallation($root);

                self::assertSame(
                    DependencySyncErrorCodes::INSTALLED_VENDOR_INCOMPLETE,
                    self::directVerifierErrorCode($root, $input),
                );

                if ($failEffect) {
                    // The locked path package can no longer be installed.
                    self::remove($root . '/repository/coretsia-platform-routing');
                    self::assertDirectoryDoesNotExist(
                        $root . '/repository/coretsia-platform-routing',
                    );
                }

                self::observeVerifierRecoveryStorage($root);

                $result = self::runAdapter(
                    $root,
                    ['apply', '--allow-repair'],
                    $failEffect ? 1 : 0,
                );

                self::assertSame($manifest, \file_get_contents($root . '/composer.json'));
                self::assertSame($lock, \file_get_contents($root . '/composer.lock'));
                self::assertFileExists($root . '/var/locks/dependency-sync.lock');

                if ($failEffect) {
                    self::assertSame(
                        DependencySyncErrorCodes::RECOVERY_REQUIRED,
                        $result['code'],
                    );
                    self::assertSame(
                        DependencySyncErrorCodes::COMPOSER_EXECUTION_FAILED,
                        $result['context']['causeCode'] ?? null,
                    );

                    $receiptId = $result['context']['recoveryReceiptId'] ?? null;

                    self::assertIsString($receiptId);
                    self::assertNotSame('', $receiptId);
                    self::assertSame(
                        [$receiptId],
                        new ComposerManifestStore()->inspectRecoveryStorage($root),
                    );

                    $receipt = $root . '/var/dependency-sync/recovery/' . $receiptId;

                    self::assertSame(
                        $manifest,
                        \file_get_contents($receipt . '/composer.json.original'),
                    );
                    self::assertSame(
                        $lock,
                        \file_get_contents($receipt . '/composer.lock.original'),
                    );
                    self::assertSame(
                        "absent\n",
                        \file_get_contents($root . '/verification-recovery-observations'),
                    );

                    continue;
                }

                self::assertTrue($result['result']['changed']);
                self::assertSame([], $result['result']['managedRequireWrites']);
                self::assertSame([], $result['result']['managedRequireRemovals']);

                self::assertSame(
                    "absent\npresent\n",
                    \file_get_contents($root . '/verification-recovery-observations'),
                );
                self::assertNoRecoveryReceipts($root);

                self::assertFileExists(
                    $root . '/vendor/coretsia/platform-routing/composer.json',
                );
                self::assertSame($input, self::verificationInput($root));
                self::assertSame($modulePlans, self::verificationInput($root, true));

                $verified = self::runInstalledVerifier($root, $input);

                self::assertSame(0, $verified['exitCode'], $verified['stderr']);
                self::assertSame(
                    '{"schemaVersion":1,"status":"ok"}',
                    $verified['stdout'],
                );
                self::assertNoRecoveryReceipts($root);
            } finally {
                self::remove($root);
            }
        }
    }

    public function testConfigurationMembershipDriftUnderProjectLockStopsBeforeComposerEffects(): void
    {
        $root = self::consumer();

        try {
            $beforeManifest = (string) \file_get_contents($root . '/composer.json');
            $beforeLock = (string) \file_get_contents($root . '/composer.lock');

            \file_put_contents(
                $root . '/config/app.php',
                <<<'PHP'
<?php

$marker = dirname(__DIR__) . '/bootstrap-read-count';
$reads = is_file($marker)
    ? (int) file_get_contents($marker)
    : 0;

file_put_contents($marker, (string) ($reads + 1));

return [
    'activeTargets' => $reads === 0 ? ['web'] : ['web', 'worker'],
];
PHP,
            );

            $result = new DependencySyncProcessRunner()->runPhpScript(
                $root,
                $root . '/bin/dependency-sync.php',
                ['apply'],
                300,
            );

            self::assertSame(1, $result['exitCode'], $result['stderr']);
            self::assertFalse($result['timedOut']);

            $decoded = \json_decode(
                $result['stdout'],
                true,
                512,
                \JSON_THROW_ON_ERROR,
            );

            self::assertSame('error', $decoded['status'] ?? null);
            self::assertSame(
                DependencySyncErrorCodes::PROJECT_STATE_CHANGED,
                $decoded['code'] ?? null,
            );
            self::assertSame('2', \file_get_contents($root . '/bootstrap-read-count'));
            self::assertSame($beforeManifest, \file_get_contents($root . '/composer.json'));
            self::assertSame($beforeLock, \file_get_contents($root . '/composer.lock'));
            self::assertNoRecoveryReceipts($root);
        } finally {
            self::remove($root);
        }
    }

    /**
     * @param list<string> $arguments
     *
     * @return array<string, mixed>
     */
    private static function runAdapter(
        string $root,
        array $arguments,
        int $expectedExitCode,
    ): array {
        $process = new DependencySyncProcessRunner()->runPhpScript(
            $root,
            $root . '/bin/dependency-sync.php',
            $arguments,
            300,
        );

        self::assertFalse($process['timedOut']);
        self::assertSame(
            $expectedExitCode,
            $process['exitCode'],
            $process['stdout'] . $process['stderr'],
        );

        $payload = \json_decode(
            $process['stdout'],
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        self::assertIsArray($payload);
        self::assertSame(
            $expectedExitCode === 0 ? 'ok' : 'error',
            $payload['status'] ?? null,
        );

        return $payload;
    }

    private static function assertNoRecoveryReceipts(string $root): void
    {
        self::assertFileDoesNotExist($root . '/var/dependency-sync/recovery');
        self::assertDirectoryDoesNotExist($root . '/var/dependency-sync/recovery');
        self::assertFalse(\is_link($root . '/var/dependency-sync/recovery'));

        self::assertFileDoesNotExist($root . '/var/dependency-sync');
        self::assertDirectoryDoesNotExist($root . '/var/dependency-sync');
        self::assertFalse(\is_link($root . '/var/dependency-sync'));

        self::assertNull(new ComposerManifestStore()->inspectRecoveryStorage($root));
    }

    /** @param array<string, mixed> $actualPlans */
    private static function assertInstalledModulePlansMatchApproval(
        array $actualPlans,
        ProjectPackagePlan $plan,
    ): void {
        self::assertSame($plan->applications(), \array_keys($actualPlans));

        foreach ($plan->applications() as $target) {
            $enabled = $plan->enabledModuleIdsByTarget()[$target];

            self::assertSame($target, $actualPlans[$target]['app']);
            self::assertSame($enabled, $actualPlans[$target]['enabled']);
            self::assertSame(
                $plan->excludedModuleIdsByTarget()[$target],
                $actualPlans[$target]['excluded'],
            );
            self::assertSame($enabled, \array_keys($actualPlans[$target]['modules']));

            foreach ($enabled as $moduleId) {
                $metadata = $plan->expectedModuleMetadataById()[$moduleId];

                self::assertSame(
                    [
                        'composerName' => $metadata['composerName'],
                        'conflicts' => $metadata['conflicts'],
                        'moduleId' => $moduleId,
                        'requires' => $metadata['requires'],
                    ],
                    $actualPlans[$target]['modules'][$moduleId],
                );
            }
        }
    }

    private static function assertSuccessfulInstalledVerification(
        string $root,
        string $input,
    ): void {
        $result = self::runInstalledVerifier($root, $input);

        self::assertSame(0, $result['exitCode'], $result['stderr']);
        self::assertFalse($result['timedOut']);
        self::assertSame(
            '{"schemaVersion":1,"status":"ok"}',
            $result['stdout'],
        );
    }

    private static function verificationInput(
        string $root,
        bool $modulePlans = false,
    ): string {
        $script = $root . '/bin/build-verification-input.php';

        \file_put_contents(
            $script,
            <<<'PHP'
<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\DependencySync\Composer\ComposerManifestStore;
use Coretsia\Kernel\DependencySync\Composer\ComposerRootReconciler;
use Coretsia\Kernel\DependencySync\ProjectDependencySync;
use Coretsia\Kernel\DependencySync\Verification\DependencySyncVerificationCodec;

$root = dirname(__DIR__);

$sync = ProjectDependencySync::create();
$plan = $sync->planConfigured($root);

$verifier = new ReflectionProperty(
    $sync,
    'installedProjectVerifier',
)->getValue($sync);

if (($argv[1] ?? '') === 'module-plans') {
    $bootstrapResolver = new ReflectionProperty(
        $verifier,
        'bootstrapConfigResolver',
    )->getValue($verifier);

    $moduleResolver = new ReflectionProperty(
        $verifier,
        'moduleResolutionOrchestrator',
    )->getValue($verifier);

    $kernelConfig = new ReflectionProperty(
        $verifier,
        'kernelConfig',
    )->getValue($verifier);

    $plans = [];

    foreach ($plan->applications() as $target) {
        $bootstrap = $bootstrapResolver->resolve(
            new BootstrapInput(
                applicationRoot: $root,
                appTarget: AppTarget::fromString($target),
            ),
            $kernelConfig,
        );

        $plans[$target] = $moduleResolver->resolve($bootstrap)->plan()->toArray();
    }

    echo json_encode(
        $plans,
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
    );

    exit(0);
}

$store = new ComposerManifestStore();
$manifest = $store->readManifest($root);
$lock = $store->readLockState($root);

if ($lock === null) {
    exit(1);
}

$reconciliation = new ComposerRootReconciler()->reconcile(
    $manifest['document'],
    $store->copyManifestDocument($manifest['document']),
    $plan,
);

$protectedState = $verifier->captureProtectedThirdPartyRootState(
    $lock['document'],
    $reconciliation['protectedThirdPartyRoots'],
);

$planning = DependencySyncVerificationCodec::encodeApprovedPlanningPayload(
    $plan,
    $manifest['identity'],
);

echo DependencySyncVerificationCodec::encodeEnvelope(
    $planning,
    $protectedState,
    $lock['identity'],
);
PHP,
        );

        $result = new DependencySyncProcessRunner()
            ->runPhpScript(
                $root,
                $script,
                $modulePlans ? ['module-plans'] : [],
                60,
            );

        self::assertSame(
            0,
            $result['exitCode'],
            $result['stderr'],
        );
        self::assertFalse($result['timedOut']);
        self::assertNotSame('', $result['stdout']);

        return $result['stdout'];
    }

    /**
     * @return array{
     *     exitCode: int,
     *     timedOut: bool,
     *     stdout: string,
     *     stderr: string
     * }
     */
    private static function runInstalledVerifier(
        string $root,
        string $input,
    ): array {
        return new DependencySyncProcessRunner()
            ->runPhpScript(
                $root,
                self::installedVerifierPath($root),
                [],
                60,
                $input,
            );
    }

    private static function directVerifierErrorCode(
        string $root,
        string $input,
    ): string {
        $result = self::runInstalledVerifier($root, $input);

        self::assertSame(
            2,
            $result['exitCode'],
            $result['stderr'],
        );
        self::assertFalse($result['timedOut']);

        $decoded = \json_decode(
            $result['stdout'],
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        self::assertIsArray($decoded);
        self::assertSame('error', $decoded['status'] ?? null);
        self::assertIsString($decoded['code'] ?? null);

        return $decoded['code'];
    }

    private static function parentVerifierErrorCode(
        string $root,
        string $input,
    ): string {
        $script = $root . '/bin/run-parent-verifier.php';

        \file_put_contents(
            $script,
            <<<'PHP'
<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Coretsia\Kernel\DependencySync\Exception\DependencySyncException;
use Coretsia\Kernel\DependencySync\ProjectDependencySync;

$root = dirname(__DIR__);
$input = stream_get_contents(STDIN);

if (!is_string($input)) {
    exit(1);
}

try {
    $facade = ProjectDependencySync::create();

    $property = new ReflectionProperty($facade, 'syncCoordinator');
    $coordinator = $property->getValue($facade);

    $method = new ReflectionMethod($coordinator, 'runFreshVerifier');
    $method->invoke($coordinator, $root, $input);

    fwrite(STDOUT, 'ok');
    exit(0);
} catch (DependencySyncException $exception) {
    fwrite(STDOUT, $exception->errorCode());

    exit(2);
}
PHP,
        );

        $result = new DependencySyncProcessRunner()
            ->runPhpScript(
                $root,
                $script,
                [],
                70,
                $input,
            );

        self::assertSame(2, $result['exitCode'], $result['stderr']);
        self::assertFalse($result['timedOut']);

        return $result['stdout'];
    }

    private static function writeProtocolFixture(
        string $root,
        string $stdout,
        int $exitCode,
    ): void {
        \file_put_contents(
            self::installedVerifierPath($root),
            "<?php\n"
            . 'fwrite(STDOUT, '
            . \var_export($stdout, true)
            . ");\n"
            . 'exit('
            . $exitCode
            . ");\n",
        );
    }

    private static function removeRoutingInstallation(string $root): void
    {
        $packageName = 'coretsia/platform-routing';
        $installedJsonPath = $root . '/vendor/composer/installed.json';
        $installedPhpPath = $root . '/vendor/composer/installed.php';

        $metadata = \json_decode(
            (string) \file_get_contents($installedJsonPath),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );
        $installed = require $installedPhpPath;

        self::assertArrayHasKey($packageName, $installed['versions']);

        $count = \count($metadata['packages']);

        $metadata['packages'] = \array_values(
            \array_filter(
                $metadata['packages'],
                static fn (array $package): bool => $package['name'] !== $packageName,
            ),
        );

        self::assertCount($count - 1, $metadata['packages']);

        unset($installed['versions'][$packageName]);

        self::assertIsInt(
            \file_put_contents(
                $installedJsonPath,
                \json_encode(
                    $metadata,
                    \JSON_THROW_ON_ERROR
                    | \JSON_PRETTY_PRINT
                    | \JSON_UNESCAPED_SLASHES,
                ) . "\n",
            ),
        );
        self::assertIsInt(
            \file_put_contents(
                $installedPhpPath,
                "<?php\n\nreturn " . \var_export($installed, true) . ";\n",
            ),
        );

        $packageRoot = $root . '/vendor/' . $packageName;

        self::assertDirectoryExists($packageRoot);
        self::remove($packageRoot);
        self::assertDirectoryDoesNotExist($packageRoot);
    }

    private static function observeVerifierRecoveryStorage(string $root): void
    {
        $path = self::installedVerifierPath($root);
        $source = \file_get_contents($path);

        self::assertIsString($source);

        $anchor = <<<'PHP'
$autoload = \dirname(__DIR__, 3) . '/autoload.php';
PHP;

        $replacement = <<<'PHP'
\file_put_contents(
    \getcwd() . '/verification-recovery-observations',
    \is_dir(\getcwd() . '/var/dependency-sync/recovery')
        ? "present\n"
        : "absent\n",
    \FILE_APPEND,
);

$autoload = \dirname(__DIR__, 3) . '/autoload.php';
PHP;

        $instrumented = \str_replace(
            $anchor,
            $replacement,
            $source,
            $count,
        );

        self::assertSame(1, $count);
        self::assertIsInt(\file_put_contents($path, $instrumented));
    }

    private static function installedVerifierPath(
        string $root,
    ): string {
        return $root . '/vendor/coretsia/core-kernel/' . 'bin/dependency-sync-verify.php';
    }

    private static function consumer(): string
    {
        if (self::$consumerTemplate === null) {
            self::$consumerTemplate = self::createConsumerTemplate();
        }

        $root = \sys_get_temp_dir()
            . '/coretsia-fresh-verification-'
            . \bin2hex(\random_bytes(8));

        self::cloneConsumerTemplate(
            self::$consumerTemplate,
            $root,
        );

        return $root;
    }

    private static function createConsumerTemplate(): string
    {
        self::requireComposer();

        $root = \sys_get_temp_dir()
            . '/coretsia-fresh-verification-template-'
            . \bin2hex(\random_bytes(8));
        $repoRoot = \dirname(__DIR__, 3);
        $repositoryRoot = $root . '/repository';

        \mkdir($repositoryRoot, 0777, true);
        \mkdir($root . '/bin', 0777, true);
        \mkdir($root . '/config', 0777, true);
        \mkdir($root . '/src', 0777, true);

        \file_put_contents(
            $root . '/config/app.php',
            "<?php\n\nreturn [];\n",
        );

        $publicConstraint = ReleaseLine::fromFile(
            $repoRoot . '/tools/release/release-line.json',
        )->publicConstraint();
        $releaseVersion = \substr($publicConstraint, 1);

        $repositories = [];

        foreach (
            [
                [
                    'coretsia/core-contracts',
                    $repoRoot . '/packages/core/contracts',
                    $releaseVersion,
                ],
                [
                    'coretsia/core-foundation',
                    $repoRoot . '/packages/core/foundation',
                    $releaseVersion,
                ],
                [
                    'coretsia/core-kernel',
                    $repoRoot . '/packages/core/kernel',
                    $releaseVersion,
                ],
                [
                    'coretsia/framework',
                    $repoRoot . '/packages/framework',
                    $releaseVersion,
                ],
                [
                    'coretsia/platform-cli',
                    $repoRoot . '/packages/platform/cli',
                    $releaseVersion,
                ],
                [
                    'coretsia/platform-errors',
                    $repoRoot . '/packages/platform/errors',
                    $releaseVersion,
                ],
                [
                    'coretsia/platform-http',
                    $repoRoot . '/packages/platform/http',
                    $releaseVersion,
                ],
                [
                    'coretsia/platform-http-app',
                    $repoRoot . '/packages/platform/http-app',
                    $releaseVersion,
                ],
                [
                    'coretsia/platform-logging',
                    $repoRoot . '/packages/platform/logging',
                    $releaseVersion,
                ],
                [
                    'coretsia/platform-problem-details',
                    $repoRoot . '/packages/platform/problem-details',
                    $releaseVersion,
                ],
                [
                    'coretsia/platform-redaction',
                    $repoRoot . '/packages/platform/redaction',
                    $releaseVersion,
                ],
                [
                    'coretsia/platform-routing',
                    $repoRoot . '/packages/platform/routing',
                    $releaseVersion,
                ],
                [
                    'coretsia/platform-worker',
                    $repoRoot . '/packages/platform/worker',
                    $releaseVersion,
                ],
            ] as [$name, $source, $version]
        ) {
            $repositories[] = self::copyPackageRepository(
                $repositoryRoot,
                $name,
                $source,
                $version,
            );
        }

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

            self::assertIsString($source);
            self::assertIsString($version);

            $repositories[] = self::copyPackageRepository(
                $repositoryRoot,
                $name,
                $source,
                $version,
            );
        }

        \file_put_contents(
            $root . '/composer.json',
            \json_encode(
                [
                    'name' => 'coretsia/test-fresh-verification',
                    'type' => 'project',
                    'minimum-stability' => 'stable',
                    'prefer-stable' => true,
                    'repositories' => $repositories,
                    'require' => [
                        'php' => '^8.4',
                        'coretsia/framework' => $publicConstraint,
                        'coretsia/core-foundation' => $publicConstraint,
                        'coretsia/core-kernel' => $publicConstraint,
                        'nyholm/psr7' => '^1.8',
                    ],
                    'autoload' => [
                        'psr-4' => [
                            'App\\' => 'src/',
                        ],
                    ],
                    'config' => [
                        'sort-packages' => true,
                    ],
                ],
                \JSON_THROW_ON_ERROR
                | \JSON_PRETTY_PRINT
                | \JSON_UNESCAPED_SLASHES,
            ) . "\n",
        );

        $install = new DependencySyncProcessRunner()
            ->runComposer(
                $root,
                [
                    'install',
                    '--no-interaction',
                    '--no-plugins',
                    '--no-scripts',
                    '--no-ansi',
                    '--no-progress',
                ],
                300,
            );

        self::assertSame(
            0,
            $install['exitCode'],
            $install['stdout'] . $install['stderr'],
        );
        self::assertFalse($install['timedOut']);

        $adapter = \file_get_contents(
            $repoRoot . '/packages/applications/skeleton/bin/dependency-sync.php',
        );
        self::assertIsString($adapter);

        self::assertIsInt(
            \file_put_contents($root . '/bin/dependency-sync.php', $adapter),
        );

        $beforeManifest = (string) \file_get_contents($root . '/composer.json');
        $beforeLock = (string) \file_get_contents($root . '/composer.lock');

        $planned = self::runAdapter($root, ['plan'], 0);

        self::assertSame(['console', 'web'], $planned['result']['applications']);
        self::assertNoRecoveryReceipts($root);

        $reviewed = self::runAdapter($root, ['review'], 0);

        self::assertFalse($reviewed['result']['changed']);
        self::assertSame($planned['result'], $reviewed['result']['plan']);
        self::assertNotSame([], $reviewed['result']['managedRequireWrites']);
        self::assertSame($beforeManifest, \file_get_contents($root . '/composer.json'));
        self::assertSame($beforeLock, \file_get_contents($root . '/composer.lock'));
        self::assertNoRecoveryReceipts($root);

        $apply = new DependencySyncProcessRunner()->runPhpScript(
            $root,
            $root . '/bin/dependency-sync.php',
            ['apply'],
            300,
        );

        self::assertSame(
            0,
            $apply['exitCode'],
            $apply['stdout'] . $apply['stderr'],
        );
        self::assertFalse($apply['timedOut']);

        $payload = \json_decode(
            $apply['stdout'],
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        self::assertSame('ok', $payload['status'] ?? null);
        self::assertSame(['console', 'web'], $payload['result']['plan']['applications'] ?? null);
        self::assertTrue($payload['result']['changed']);
        self::assertSame($planned['result'], $payload['result']['plan']);
        self::assertNoRecoveryReceipts($root);
        self::assertFileExists($root . '/var/locks/dependency-sync.lock');

        return $root;
    }

    /** @return array<string, mixed> */
    private static function copyPackageRepository(
        string $repositoryRoot,
        string $name,
        string $source,
        string $version,
    ): array {
        $destination = $repositoryRoot
            . '/'
            . \str_replace('/', '-', $name);

        self::copyTree($source, $destination);

        return [
            'type' => 'path',
            'url' => 'repository/' . \str_replace('/', '-', $name),
            'options' => [
                'symlink' => false,
                'versions' => [
                    $name => $version,
                ],
            ],
        ];
    }

    private static function cloneConsumerTemplate(
        string $source,
        string $destination,
    ): void {
        self::assertDirectoryExists($source);

        if (!\is_dir($destination)) {
            \mkdir($destination, 0777, true);
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $source,
                \FilesystemIterator::SKIP_DOTS,
            ),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $item) {
            $relative = \substr(
                $item->getPathname(),
                \strlen(
                    \rtrim($source, '/\\'),
                ) + 1,
            );
            $target = $destination . \DIRECTORY_SEPARATOR . $relative;

            if ($item->isDir()) {
                if (!\is_dir($target)) {
                    \mkdir($target, 0777, true);
                }

                continue;
            }

            $normalized = \str_replace('\\', '/', $relative);

            $hardLinkAllowed = \PHP_OS_FAMILY === 'Windows'
                && (
                    \str_starts_with($normalized, 'repository/')
                    || (
                        \str_starts_with($normalized, 'vendor/coretsia/')
                        && !\str_starts_with($normalized, 'vendor/coretsia/core-kernel/')
                    )
                    || \str_starts_with($normalized, 'vendor/psr/')
                );

            if (
                $hardLinkAllowed
                && @\link(
                    $item->getPathname(),
                    $target,
                )
            ) {
                continue;
            }

            \copy(
                $item->getPathname(),
                $target,
            );
        }
    }

    private static function copyTree(
        string $source,
        string $destination,
    ): void {
        self::assertDirectoryExists($source);

        \mkdir($destination, 0777, true);

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $source,
                \FilesystemIterator::SKIP_DOTS,
            ),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $item) {
            $relative = \substr(
                $item->getPathname(),
                \strlen(
                    \rtrim($source, '/\\'),
                ) + 1,
            );
            $target = $destination . \DIRECTORY_SEPARATOR . $relative;

            if ($item->isDir()) {
                if (!\is_dir($target)) {
                    \mkdir(
                        $target,
                        0777,
                        true,
                    );
                }

                continue;
            }

            \copy(
                $item->getPathname(),
                $target,
            );
        }
    }

    private static function requireComposer(): void
    {
        if (self::$composerVerified) {
            return;
        }

        $root = \sys_get_temp_dir()
            . '/coretsia-composer-probe-'
            . \bin2hex(\random_bytes(8));

        \mkdir($root, 0777, true);

        try {
            $result = new DependencySyncProcessRunner()
                ->runComposer(
                    $root,
                    [
                        '--version',
                        '--no-ansi',
                    ],
                    30,
                );

            self::assertFalse(
                $result['timedOut'],
                'Bare Composer executable timed out during fresh verification acceptance probe.',
            );
            self::assertSame(
                0,
                $result['exitCode'],
                $result['stdout'] . $result['stderr'],
            );
            self::$composerVerified = true;
        } finally {
            @\rmdir($root);
        }
    }

    private static function remove(string $path): void
    {
        if (\is_link($path) || \is_file($path)) {
            @\unlink($path);

            return;
        }

        if (!\is_dir($path)) {
            return;
        }

        foreach (\scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::remove($path . '/' . $entry);
            }
        }

        @\rmdir($path);
    }
}
