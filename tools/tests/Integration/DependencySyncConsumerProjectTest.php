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
use Coretsia\Kernel\DependencySync\Exception\DependencySyncErrorCodes;
use Coretsia\Kernel\DependencySync\Process\DependencySyncProcessRunner;
use Coretsia\Tools\Support\ReleaseLine;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
final class DependencySyncConsumerProjectTest extends TestCase
{
    private static bool $composerVerified = false;

    /** @var array<string, string> */
    private static array $consumerTemplates = [];

    public static function tearDownAfterClass(): void
    {
        foreach (self::$consumerTemplates as $template) {
            self::remove($template);
        }

        self::$consumerTemplates = [];
    }

    public function testConsumerAdapterDelegatesConfigurationOwnedIntentWithoutTargetCliParsing(): void
    {
        $repoRoot = \dirname(__DIR__, 3);
        $source = \file_get_contents($repoRoot . '/packages/applications/skeleton/bin/dependency-sync.php');

        self::assertIsString($source);
        self::assertStringContainsString("['plan', 'review', 'apply']", $source);
        self::assertStringNotContainsString("'--target='", $source);
        self::assertStringContainsString("'--preset='", $source);
        self::assertStringNotContainsString('new ProjectApplicationSet($targets)', $source);
        self::assertStringContainsString('->planConfigured(', $source);
        self::assertStringContainsString('->synchronizeConfigured(', $source);
        self::assertStringContainsString('$sync = ProjectDependencySync::create();', $source);
        self::assertStringNotContainsString('glob(', $source);
        self::assertStringNotContainsString('scandir(', $source);
        self::assertStringNotContainsString('AppTarget::cases()', $source);
    }

    public function testRealConsumerMicroSyncProducesConsistentLockVendorAndPlan(): void
    {
        $root = self::consumer();

        try {
            $manifest = self::manifest($root);
            self::assertSame(
                [
                    'php' => '^8.4',
                    'coretsia/framework' => self::publicConstraint(),
                ],
                $manifest['require'],
            );

            self::assertInstalledModules(
                $root,
                [
                    'core.foundation',
                    'core.kernel',
                ],
            );
            self::assertArrayNotHasKey('coretsia/platform-errors', $manifest['require']);

            $cli = \json_decode(
                (string) \file_get_contents($root . '/repository/coretsia-platform-cli/composer.json'),
                true,
                flags: \JSON_THROW_ON_ERROR,
            );
            self::assertSame(
                self::publicConstraint(),
                $cli['require']['coretsia/platform-errors'] ?? null,
            );
            self::assertFalse(
                self::installedState($root, 'coretsia/platform-errors')['installed'],
            );

            \mkdir($root . '/apps/worker', 0777, true);

            self::assertConfiguredInstallation(
                $root,
                [
                    'console' => 'micro',
                    'web' => 'micro',
                ],
                [
                    'console' => self::microConsoleModules(),
                    'web' => self::microWebModules(),
                ],
            );

            self::assertSame(
                self::releaseVersion(),
                self::lockPackage($root, 'coretsia/platform-errors')['version'],
            );

            $validation = self::runComposer(
                $root,
                [
                    'validate',
                    '--no-check-publish',
                    '--check-lock',
                    '--no-interaction',
                    '--no-plugins',
                    '--no-scripts',
                    '--no-ansi',
                ],
            );

            self::assertSame(0, $validation['exitCode'], $validation['stderr']);
            self::assertTrue(
                self::installedState($root, 'coretsia/core-foundation')['installed'],
            );
            self::assertTrue(
                self::installedState($root, 'coretsia/core-kernel')['installed'],
            );
            self::assertTrue(
                self::installedState($root, 'coretsia/platform-errors')['installed'],
            );
            self::assertFalse(
                self::installedState($root, 'coretsia/platform-worker')['installed'],
            );
        } finally {
            self::remove($root);
        }
    }

    public function testShippedSkeletonSynchronizesWithoutApplicationProviderComposition(): void
    {
        $root = self::consumer(shippedSkeleton: true);

        try {
            $skeleton = \dirname(__DIR__, 3) . '/packages/applications/skeleton';
            $productionManifest = self::manifest($skeleton);
            $initialManifest = self::manifest($root);
            $autoload = $productionManifest['autoload'];

            unset($initialManifest['repositories']);

            self::assertSame($productionManifest, $initialManifest);

            foreach (
                [
                    'config/app.php',
                    'apps/providers.php',
                    'apps/web/config/http.php',
                    'apps/api/config/http.php',
                    'apps/console/config/cli.php',
                ] as $path
            ) {
                self::assertFileExists($root . '/' . $path);
                self::assertSame(
                    \file_get_contents($skeleton . '/' . $path),
                    \file_get_contents($root . '/' . $path),
                );
            }

            $providerPath = $root . '/apps/providers.php';
            $bootstrapPath = $root . '/config/app.php';

            $providers = (string) \file_get_contents($providerPath);
            $bootstrap = (string) \file_get_contents($bootstrapPath);
            $manifest = (string) \file_get_contents($root . '/composer.json');
            $lock = (string) \file_get_contents($root . '/composer.lock');

            $nyholm = self::installedState($root, 'nyholm/psr7');
            $nyholmLock = self::lockPackage($root, 'nyholm/psr7');

            self::assertTrue($nyholm['installed']);
            self::assertSame('^1.8', $productionManifest['require']['nyholm/psr7']);

            $planned = self::successfulAdapter($root, ['plan']);
            $reviewed = self::successfulAdapter($root, ['review']);
            $plan = $planned['result'];

            $webModules = self::microWebModules();
            $consoleModules = self::microConsoleModules();

            $desired = self::assertConfiguredPlan(
                $plan,
                [
                    'api' => 'micro',
                    'console' => 'micro',
                    'web' => 'micro',
                ],
                [
                    'api' => $webModules,
                    'console' => $consoleModules,
                    'web' => $webModules,
                ],
            );

            self::assertCount(9, $webModules);
            self::assertCount(6, $consoleModules);
            self::assertCount(10, $plan['unionModuleIds']);
            self::assertArrayNotHasKey('coretsia/skeleton', $desired);
            self::assertArrayNotHasKey('nyholm/psr7', $desired);
            self::assertFalse($reviewed['result']['changed']);
            self::assertSame($plan, $reviewed['result']['plan']);
            self::assertSame($desired, $reviewed['result']['managedRequireWrites']);
            self::assertSame([], $reviewed['result']['managedRequireRemovals']);

            self::assertSame($providers, \file_get_contents($providerPath));
            self::assertSame($manifest, \file_get_contents($root . '/composer.json'));
            self::assertSame($lock, \file_get_contents($root . '/composer.lock'));
            self::assertDirectoryDoesNotExist($root . '/var/dependency-sync');

            $declarations = self::writeApplicationProviderProbe($root);

            foreach ($declarations as $declaration) {
                self::assertIsInt(\file_put_contents($providerPath, $declaration));

                self::assertSame(
                    $planned,
                    self::successfulAdapter($root, ['plan']),
                );
                self::assertSame(
                    $reviewed,
                    self::successfulAdapter($root, ['review']),
                );
                self::assertSame($declaration, \file_get_contents($providerPath));
                self::assertSame($manifest, \file_get_contents($root . '/composer.json'));
                self::assertSame($lock, \file_get_contents($root . '/composer.lock'));
                self::assertDirectoryDoesNotExist($root . '/var/dependency-sync');
                self::assertApplicationProviderProbeUntouched($root);
            }

            // Initial installation uses the complete, unmodified shipped declaration.
            self::assertIsInt(\file_put_contents($providerPath, $providers));

            $applied = self::successfulAdapter($root, ['apply']);

            self::assertTrue($applied['result']['changed']);
            self::assertSame($plan, $applied['result']['plan']);
            self::assertSame($desired, $applied['result']['managedRequireWrites']);
            self::assertSame([], $applied['result']['managedRequireRemovals']);
            self::assertSame($providers, \file_get_contents($providerPath));
            self::assertSame($bootstrap, \file_get_contents($bootstrapPath));
            self::assertSame($nyholm, self::installedState($root, 'nyholm/psr7'));
            self::assertSame($nyholmLock, self::lockPackage($root, 'nyholm/psr7'));

            self::assertApplicationOwnedFactoryRequirement(
                $root,
                'nyholm/psr7',
                '^1.8',
                $autoload,
            );

            $managed = self::manifest($root)['extra']['coretsia']['dependencySync'];

            self::assertSame(\array_keys($desired), $managed['managedRequire']);
            self::assertSame($desired, $managed['lastAppliedRequire']);

            self::assertInstalledModules(
                $root,
                $plan['unionModuleIds'],
            );

            self::assertDirectoryDoesNotExist($root . '/var/dependency-sync');
            self::assertFileExists($root . '/var/locks/dependency-sync.lock');
            self::assertApplicationProviderProbeUntouched($root);

            $manifest = (string) \file_get_contents($root . '/composer.json');
            $lock = (string) \file_get_contents($root . '/composer.lock');
            $stableReview = self::successfulAdapter($root, ['review']);

            self::assertSame($plan, $stableReview['result']['plan']);
            self::assertSame([], $stableReview['result']['managedRequireWrites']);
            self::assertSame([], $stableReview['result']['managedRequireRemovals']);

            foreach ($declarations as $declaration) {
                self::assertIsInt(\file_put_contents($providerPath, $declaration));

                self::assertSame($planned, self::successfulAdapter($root, ['plan']));
                self::assertSame($stableReview, self::successfulAdapter($root, ['review']));

                self::assertStableSynchronization($root, $plan, $manifest, $lock);

                self::assertSame($declaration, \file_get_contents($providerPath));
                self::assertSame($nyholm, self::installedState($root, 'nyholm/psr7'));
                self::assertSame($nyholmLock, self::lockPackage($root, 'nyholm/psr7'));
                self::assertApplicationProviderProbeUntouched($root);

                self::assertApplicationOwnedFactoryRequirement(
                    $root,
                    'nyholm/psr7',
                    '^1.8',
                    $autoload,
                );
            }

            // Even an inadmissible declaration file type is outside DependencySync.
            self::assertTrue(\unlink($providerPath));
            self::assertTrue(\mkdir($providerPath));

            self::assertSame($planned, self::successfulAdapter($root, ['plan']));
            self::assertSame($stableReview, self::successfulAdapter($root, ['review']));
            self::assertStableSynchronization($root, $plan, $manifest, $lock);

            self::assertDirectoryExists($providerPath);
            self::assertApplicationProviderProbeUntouched($root);
            self::assertTrue(\rmdir($providerPath));

            // A real Bootstrap Phase A change still controls module selection.
            $configuration = require $bootstrapPath;

            foreach (['api', 'console', 'web'] as $target) {
                $configuration['moduleOverrides'][$target]['exclude'][] = 'platform.logging';
            }

            self::assertIsInt(
                \file_put_contents(
                    $bootstrapPath,
                    "<?php\n\nreturn " . \var_export($configuration, true) . ";\n",
                ),
            );
            self::assertIsInt(\file_put_contents($providerPath, $providers));

            $overridePlan = self::successfulAdapter($root, ['plan'])['result'];

            $expectedByTarget = [];

            foreach ($plan['enabledModuleIdsByTarget'] as $target => $modules) {
                $expectedByTarget[$target] = \array_values(
                    \array_diff($modules, ['platform.logging']),
                );
            }

            self::assertSame(
                $expectedByTarget,
                $overridePlan['enabledModuleIdsByTarget'],
            );

            $overrideDesired = $desired;
            unset($overrideDesired['coretsia/platform-logging']);

            self::assertSame($overrideDesired, $overridePlan['desiredRootRequirements']);

            $poison = $declarations[\array_key_last($declarations)];

            self::assertIsInt(\file_put_contents($providerPath, $poison));
            self::assertSame(
                $overridePlan,
                self::successfulAdapter($root, ['plan'])['result'],
            );

            $overrideReview = self::successfulAdapter($root, ['review']);

            self::assertSame($overridePlan, $overrideReview['result']['plan']);
            self::assertSame([], $overrideReview['result']['managedRequireWrites']);
            self::assertSame(
                ['coretsia/platform-logging'],
                $overrideReview['result']['managedRequireRemovals'],
            );

            $overrideApply = self::successfulAdapter($root, ['apply']);

            self::assertTrue($overrideApply['result']['changed']);
            self::assertSame($overridePlan, $overrideApply['result']['plan']);
            self::assertSame(
                ['coretsia/platform-logging'],
                $overrideApply['result']['managedRequireRemovals'],
            );
            self::assertArrayNotHasKey(
                'coretsia/platform-logging',
                self::manifest($root)['require'],
            );

            self::assertSame($poison, \file_get_contents($providerPath));
            self::assertApplicationProviderProbeUntouched($root);
            self::assertSame($nyholm, self::installedState($root, 'nyholm/psr7'));
            self::assertSame($nyholmLock, self::lockPackage($root, 'nyholm/psr7'));
            self::assertDirectoryDoesNotExist($root . '/var/dependency-sync');

            self::assertIsInt(\file_put_contents($bootstrapPath, $bootstrap));
            self::assertIsInt(\file_put_contents($providerPath, $providers));

            $restored = self::successfulAdapter($root, ['apply']);

            self::assertTrue($restored['result']['changed']);
            self::assertSame($plan, $restored['result']['plan']);
            self::assertSame(
                ['coretsia/platform-logging' => self::publicConstraint()],
                $restored['result']['managedRequireWrites'],
            );
            self::assertSame($providers, \file_get_contents($providerPath));

            self::assertApplicationOwnedFactoryRequirement(
                $root,
                'nyholm/psr7',
                '^1.8',
                $autoload,
            );

            self::assertStableSynchronization(
                $root,
                $plan,
                (string) \file_get_contents($root . '/composer.json'),
                (string) \file_get_contents($root . '/composer.lock'),
            );
            self::assertApplicationProviderProbeUntouched($root);
        } finally {
            self::remove($root);
        }
    }

    public function testShippedSkeletonPreservesReplacementFactoryAndSupportsLockedInstallation(): void
    {
        $root = self::consumer(shippedSkeleton: true);

        try {
            $providers = (string) \file_get_contents($root . '/apps/providers.php');
            $autoload = self::manifest($root)['autoload'];

            $initial = self::successfulAdapter($root, ['apply']);
            $plan = $initial['result']['plan'];

            self::assertTrue($initial['result']['changed']);

            self::assertApplicationOwnedFactoryRequirement(
                $root,
                'nyholm/psr7',
                '^1.8',
                $autoload,
            );

            $managed = self::manifest($root)['extra']['coretsia']['dependencySync'];

            foreach (
                [
                    ['remove', 'nyholm/psr7'],
                    ['require', 'guzzlehttp/psr7:^2.7'],
                ] as $arguments
            ) {
                $result = self::runComposer(
                    $root,
                    [
                        ...$arguments,
                        '--no-interaction',
                        '--no-plugins',
                        '--no-scripts',
                        '--no-ansi',
                    ],
                );

                self::assertFalse($result['timedOut']);
                self::assertSame(
                    0,
                    $result['exitCode'],
                    $result['stdout'] . $result['stderr'],
                );
            }

            foreach (['api', 'web'] as $target) {
                $path = $root . '/apps/' . $target . '/config/http.php';
                $config = require $path;

                self::assertSame('nyholm', $config['factory']);

                $config['factory'] = 'guzzlehttp';

                self::assertIsInt(
                    \file_put_contents(
                        $path,
                        "<?php\n\nreturn " . \var_export($config, true) . ";\n",
                    ),
                );
            }

            self::assertArrayNotHasKey('nyholm/psr7', self::manifest($root)['require']);
            self::assertFalse(self::installedState($root, 'nyholm/psr7')['installed']);

            $replacement = self::installedState($root, 'guzzlehttp/psr7');
            $replacementLock = self::lockPackage($root, 'guzzlehttp/psr7');

            self::assertTrue($replacement['installed']);
            self::assertSame($managed, self::manifest($root)['extra']['coretsia']['dependencySync']);

            self::assertApplicationOwnedFactoryRequirement(
                $root,
                'guzzlehttp/psr7',
                '^2.7',
                $autoload,
            );

            $manifest = (string) \file_get_contents($root . '/composer.json');
            $lock = (string) \file_get_contents($root . '/composer.lock');

            $planned = self::successfulAdapter($root, ['plan']);
            $reviewed = self::successfulAdapter($root, ['review']);

            self::assertSame($plan, $planned['result']);
            self::assertSame($plan, $reviewed['result']['plan']);
            self::assertFalse($reviewed['result']['changed']);
            self::assertSame([], $reviewed['result']['managedRequireWrites']);
            self::assertSame([], $reviewed['result']['managedRequireRemovals']);

            self::assertStableSynchronization($root, $plan, $manifest, $lock);
            self::assertStableSynchronization($root, $plan, $manifest, $lock);

            self::assertSame($replacement, self::installedState($root, 'guzzlehttp/psr7'));
            self::assertSame($replacementLock, self::lockPackage($root, 'guzzlehttp/psr7'));
            self::assertFalse(self::installedState($root, 'nyholm/psr7')['installed']);
            self::assertArrayNotHasKey('nyholm/psr7', self::manifest($root)['require']);

            // The verified consumer can be installed again from its ordinary lock.
            self::remove($root . '/vendor');
            self::assertDirectoryDoesNotExist($root . '/vendor');

            $installed = self::runComposer(
                $root,
                [
                    'install',
                    '--no-interaction',
                    '--no-plugins',
                    '--no-scripts',
                    '--no-ansi',
                    '--no-progress',
                ],
            );

            self::assertFalse($installed['timedOut']);
            self::assertSame(
                0,
                $installed['exitCode'],
                $installed['stdout'] . $installed['stderr'],
            );

            self::assertSame($manifest, \file_get_contents($root . '/composer.json'));
            self::assertSame($lock, \file_get_contents($root . '/composer.lock'));

            self::assertSame($replacement, self::installedState($root, 'guzzlehttp/psr7'));
            self::assertSame($replacementLock, self::lockPackage($root, 'guzzlehttp/psr7'));
            self::assertFalse(self::installedState($root, 'nyholm/psr7')['installed']);

            foreach (\array_keys($plan['desiredRootRequirements']) as $package) {
                self::assertTrue(self::installedState($root, $package)['installed']);
            }

            self::assertApplicationOwnedFactoryRequirement(
                $root,
                'guzzlehttp/psr7',
                '^2.7',
                $autoload,
            );

            self::assertStableSynchronization($root, $plan, $manifest, $lock);
            self::assertSame($providers, \file_get_contents($root . '/apps/providers.php'));
            self::assertSame($managed, self::manifest($root)['extra']['coretsia']['dependencySync']);
        } finally {
            self::remove($root);
        }
    }

    public function testRealConsumerHybridInstallsPlatformWorkerWhenCatalogProvidesIt(): void
    {
        self::assertWorkerOnlyConsumer('hybrid');
    }

    public function testRealConsumerEnterpriseInstallsPlatformWorkerWhenCatalogProvidesIt(): void
    {
        self::assertWorkerOnlyConsumer('enterprise');
    }

    public function testRealConsumerWebAndApiPresetsDoNotInstallPlatformWorker(): void
    {
        foreach (['hybrid', 'enterprise'] as $preset) {
            $root = self::consumer();

            try {
                self::writeBootstrapConfig(
                    $root,
                    ['api', 'web'],
                    [
                        'api' => $preset,
                        'web' => $preset,
                    ],
                );

                self::assertConfiguredInstallation(
                    $root,
                    [
                        'api' => $preset,
                        'console' => 'micro',
                        'web' => $preset,
                    ],
                    [
                        'api' => self::webModules($preset),
                        'console' => self::microConsoleModules(),
                        'web' => self::webModules($preset),
                    ],
                );

                $manifest = self::manifest($root);

                self::assertArrayNotHasKey(
                    'coretsia/platform-worker',
                    $manifest['require'],
                );
                self::assertNotContains(
                    'coretsia/platform-worker',
                    $manifest['extra']['coretsia']['dependencySync']['managedRequire'],
                );
            } finally {
                self::remove($root);
            }
        }
    }

    public function testTwoConfiguredTargetsShareOneComposerGraphButRetainSeparatePlans(): void
    {
        $root = self::consumer();

        try {
            self::writeBootstrapConfig($root, ['web', 'worker'], ['worker' => 'hybrid']);
            self::assertConfiguredInstallation(
                $root,
                [
                    'console' => 'micro',
                    'web' => 'micro',
                    'worker' => 'hybrid',
                ],
                [
                    'console' => self::microConsoleModules(),
                    'web' => self::microWebModules(),
                    'worker' => self::workerModules('hybrid'),
                ],
            );
            self::assertFileExists($root . '/composer.lock');
        } finally {
            self::remove($root);
        }
    }

    public function testPolicyChangeRemovesOnlyStaleManagedRoot(): void
    {
        $root = self::consumer('plain');

        try {
            self::writeBootstrapConfig($root, ['web', 'worker'], ['worker' => 'hybrid']);
            self::successfulAdapter(
                $root,
                [
                    'apply',
                ],
            );

            $before = self::manifest($root);

            self::writeBootstrapConfig($root, ['web', 'worker'], ['worker' => 'micro']);

            $micro = self::successfulAdapter(
                $root,
                [
                    'apply',
                ],
            );

            self::assertConfiguredPlan(
                $micro['result']['plan'],
                [
                    'console' => 'micro',
                    'web' => 'micro',
                    'worker' => 'micro',
                ],
                [
                    'console' => self::microConsoleModules(),
                    'web' => self::microWebModules(),
                    'worker' => self::workerModules('micro'),
                ],
            );
            self::assertSame(
                [],
                $micro['result']['managedRequireWrites'] ?? null,
            );
            self::assertSame(
                ['coretsia/platform-worker'],
                $micro['result']['managedRequireRemovals'] ?? null,
            );

            $validation = self::runComposer(
                $root,
                [
                    'validate',
                    '--no-check-publish',
                    '--check-lock',
                    '--no-interaction',
                    '--no-plugins',
                    '--no-scripts',
                    '--no-ansi',
                ],
            );

            self::assertSame(0, $validation['exitCode'], $validation['stderr']);

            $after = self::manifest($root);

            self::assertSame(
                $before['require']['acme/protected'] ?? null,
                $after['require']['acme/protected'] ?? null,
            );
            self::assertArrayNotHasKey('coretsia/platform-worker', $after['require']);
            self::assertNotContains(
                'coretsia/platform-worker',
                $after['extra']['coretsia']['dependencySync']['managedRequire'] ?? [],
            );
            self::assertFalse(
                self::installedState($root, 'coretsia/platform-worker')['installed'],
            );
        } finally {
            self::remove($root);
        }
    }

    public function testRemovedManagedRootMayRemainInstalledAsProjectOwnedTransitiveDependency(): void
    {
        $root = self::consumer('transitive-worker');

        try {
            self::writeBootstrapConfig($root, ['web', 'worker'], ['worker' => 'hybrid']);
            $beforeProtected = self::installedState($root, 'acme/protected');

            self::assertTrue(
                self::installedState($root, 'coretsia/platform-worker')['installed'],
            );

            self::successfulAdapter(
                $root,
                [
                    'apply',
                ],
            );

            $hybridManifest = self::manifest($root);

            self::assertArrayHasKey('coretsia/platform-worker', $hybridManifest['require']);
            self::assertContains(
                'coretsia/platform-worker',
                $hybridManifest['extra']['coretsia']
                ['dependencySync']['managedRequire'] ?? [],
            );

            self::writeBootstrapConfig($root, ['web', 'worker'], ['worker' => 'micro']);

            $micro = self::successfulAdapter(
                $root,
                [
                    'apply',
                ],
            );

            self::assertConfiguredPlan(
                $micro['result']['plan'],
                [
                    'console' => 'micro',
                    'web' => 'micro',
                    'worker' => 'micro',
                ],
                [
                    'console' => self::microConsoleModules(),
                    'web' => self::microWebModules(),
                    'worker' => self::workerModules('micro'),
                ],
            );
            self::assertSame([], $micro['result']['managedRequireWrites']);
            self::assertSame(
                ['coretsia/platform-worker'],
                $micro['result']['managedRequireRemovals'],
            );
            $microManifest = self::manifest($root);

            self::assertArrayNotHasKey('coretsia/platform-worker', $microManifest['require']);
            self::assertNotContains(
                'coretsia/platform-worker',
                $microManifest['extra']['coretsia']
                ['dependencySync']['managedRequire'] ?? [],
            );
            self::assertNotContains(
                'platform.worker',
                $micro['result']['plan']['unionModuleIds'] ?? [],
            );
            self::assertTrue(
                self::installedState($root, 'coretsia/platform-worker')['installed'],
            );
            self::assertSame(
                $beforeProtected,
                self::installedState($root, 'acme/protected'),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testIncompatiblePreservedRootPackageConstraintFailsVisibly(): void
    {
        $root = self::consumer('conflict');

        try {
            self::writeBootstrapConfig($root, ['web', 'worker'], ['worker' => 'hybrid']);
            $payload = self::failedAdapter(
                $root,
                [
                    'apply',
                ],
            );

            self::assertSame(
                DependencySyncErrorCodes::RECOVERY_REQUIRED,
                $payload['code'] ?? null,
            );
            self::assertSame(
                DependencySyncErrorCodes::COMPOSER_EXECUTION_FAILED,
                $payload['context']['causeCode'] ?? null,
            );
        } finally {
            self::remove($root);
        }
    }

    public function testSecondSyncFromFreshPhpProcessIsStableNoOp(): void
    {
        $root = self::consumer();

        try {
            self::successfulAdapter(
                $root,
                [
                    'apply',
                ],
            );

            $second = self::successfulAdapter(
                $root,
                [
                    'apply',
                ],
            );

            self::assertFalse($second['result']['changed'] ?? true);
        } finally {
            self::remove($root);
        }
    }

    public function testPostUpdateVerificationRunsFromFreshPhpProcess(): void
    {
        $root = self::consumer();

        try {
            self::writeFreshProcessPreset($root);
            self::writeBootstrapConfig($root, ['web'], ['web' => 'fresh-check']);

            self::successfulAdapter(
                $root,
                [
                    'apply',
                ],
            );

            $path = $root . '/var/fresh-verifier-pids.log';

            self::assertFileExists($path);

            $pids = \array_values(
                \array_unique(
                    \array_filter(
                        \array_map(
                            'intval',
                            \file(
                                $path,
                                \FILE_IGNORE_NEW_LINES
                                | \FILE_SKIP_EMPTY_LINES,
                            ) ?: [],
                        ),
                    ),
                ),
            );

            self::assertGreaterThanOrEqual(2, \count($pids));
        } finally {
            self::remove($root);
        }
    }

    public function testKernelReplacementUsesUpdatedImplementationForFreshVerification(): void
    {
        $root = self::consumer();

        try {
            $before = self::lockPackage($root, 'coretsia/core-kernel');

            self::assertSame(self::releaseVersion(), $before['version']);

            self::prepareKernelReplacement($root);

            self::successfulAdapter(
                $root,
                [
                    'apply',
                    '--allow-broad-update',
                ],
            );

            $after = self::lockPackage($root, 'coretsia/core-kernel');

            self::assertSame(self::replacementKernelVersion(), $after['version']);

            $marker = $root . '/var/replaced-kernel-verifier-pid';

            self::assertFileExists($marker);

            $pid = \trim(
                (string) \file_get_contents($marker),
            );

            self::assertMatchesRegularExpression('/\A[1-9][0-9]*\z/D', $pid);
        } finally {
            self::remove($root);
        }
    }

    public function testConsumerOutsideMonorepoReceivesNoRepositoryOrMonorepoPath(): void
    {
        $root = self::consumer();
        $repoRoot = \realpath(\dirname(__DIR__, 3));

        self::assertIsString($repoRoot);

        try {
            $canonicalRoot = \realpath($root);

            self::assertIsString($canonicalRoot);
            self::assertFalse(
                \str_starts_with(
                    $canonicalRoot,
                    \rtrim($repoRoot, '/\\') . \DIRECTORY_SEPARATOR,
                ),
            );

            $before = self::manifest($root)['repositories'] ?? [];

            self::successfulAdapter(
                $root,
                [
                    'apply',
                ],
            );

            $after = self::manifest($root)['repositories'] ?? [];

            self::assertSame($before, $after);

            foreach ($after as $repository) {
                self::assertIsArray($repository);

                $url = $repository['url'] ?? '';

                self::assertIsString($url);
                self::assertStringNotContainsString($repoRoot, $url);
            }
        } finally {
            self::remove($root);
        }
    }

    public function testInducedComposerFailureRetainsDocumentedRecoveryState(): void
    {
        $root = self::consumer('conflict');

        try {
            self::writeBootstrapConfig($root, ['web', 'worker'], ['worker' => 'hybrid']);
            $payload = self::failedAdapter(
                $root,
                [
                    'apply',
                ],
            );

            self::assertSame(
                DependencySyncErrorCodes::RECOVERY_REQUIRED,
                $payload['code'] ?? null,
            );

            $receipt = $payload['context']['recoveryReceiptId'] ?? null;

            self::assertIsString($receipt);
            self::assertMatchesRegularExpression('/\A[A-Za-z0-9_-]{1,128}\z/D', $receipt);
            self::assertDirectoryExists($root . '/var/dependency-sync/recovery/' . $receipt);
        } finally {
            self::remove($root);
        }
    }

    public function testTemporaryPlanningPresetAppliesOnlyToItsDeclaredTarget(): void
    {
        $root = self::consumer();

        try {
            self::writeBootstrapConfig($root, ['web', 'worker']);
            $bootstrap = \file_get_contents($root . '/config/app.php');
            $baseline = self::successfulAdapter($root, ['plan']);

            self::assertConfiguredPlan(
                $baseline['result'],
                [
                    'console' => 'micro',
                    'web' => 'micro',
                    'worker' => 'micro',
                ],
                [
                    'console' => self::microConsoleModules(),
                    'web' => self::microWebModules(),
                    'worker' => self::workerModules('micro'),
                ],
            );
            $payload = self::successfulAdapter(
                $root,
                [
                    'plan',
                    '--preset=worker=hybrid',
                ],
            );
            $plan = $payload['result'] ?? [];

            self::assertConfiguredPlan(
                $plan,
                [
                    'console' => 'micro',
                    'web' => 'micro',
                    'worker' => 'hybrid',
                ],
                [
                    'console' => self::microConsoleModules(),
                    'web' => self::microWebModules(),
                    'worker' => self::workerModules('hybrid'),
                ],
            );

            self::assertSame(
                ['platform.worker'],
                \array_values(
                    \array_diff(
                        $plan['unionModuleIds'],
                        $baseline['result']['unionModuleIds'],
                    ),
                ),
            );
            self::assertSame(
                ['worker' => 'hybrid'],
                $plan['fixedPresetByTarget'] ?? null,
            );
            self::assertSame($bootstrap, \file_get_contents($root . '/config/app.php'));
            self::assertSame(
                $baseline,
                self::successfulAdapter($root, ['plan']),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testProtectedThirdPartyRootKeepsExactLockedAndInstalledIdentity(): void
    {
        $root = self::consumer('plain');

        try {
            self::writeBootstrapConfig($root, ['web', 'worker'], ['worker' => 'hybrid']);
            $beforeLock = self::lockPackage($root, 'acme/protected');
            $beforeInstalled = self::installedState($root, 'acme/protected');

            $applied = self::successfulAdapter(
                $root,
                [
                    'apply',
                ],
            );

            self::assertTrue($applied['result']['changed']);

            self::assertConfiguredPlan(
                $applied['result']['plan'],
                [
                    'console' => 'micro',
                    'web' => 'micro',
                    'worker' => 'hybrid',
                ],
                [
                    'console' => self::microConsoleModules(),
                    'web' => self::microWebModules(),
                    'worker' => self::workerModules('hybrid'),
                ],
            );

            self::assertTrue(
                self::installedState($root, 'coretsia/platform-worker')['physicalPackageRoot'],
            );

            self::assertSame(
                $beforeLock,
                self::lockPackage($root, 'acme/protected'),
            );
            self::assertSame(
                $beforeInstalled,
                self::installedState($root, 'acme/protected'),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testInstalledProtectedDevelopmentRootKeepsExactIdentity(): void
    {
        $root = self::consumer('plain', true);

        try {
            self::writeBootstrapConfig($root, ['web', 'worker'], ['worker' => 'hybrid']);
            $beforeManifest = self::manifest($root);
            $beforeLock = self::lockPackage($root, 'acme/protected');
            $beforeInstalled = self::installedState($root, 'acme/protected');

            self::assertSame(
                '^1.0',
                $beforeManifest['require-dev']['acme/protected'] ?? null,
            );
            self::assertTrue(
                $beforeInstalled['physicalPackageRoot'] ?? false,
            );

            $applied = self::successfulAdapter(
                $root,
                [
                    'apply',
                ],
            );

            self::assertTrue($applied['result']['changed']);

            self::assertConfiguredPlan(
                $applied['result']['plan'],
                [
                    'console' => 'micro',
                    'web' => 'micro',
                    'worker' => 'hybrid',
                ],
                [
                    'console' => self::microConsoleModules(),
                    'web' => self::microWebModules(),
                    'worker' => self::workerModules('hybrid'),
                ],
            );

            self::assertTrue(
                self::installedState($root, 'coretsia/platform-worker')['physicalPackageRoot'],
            );

            $afterManifest = self::manifest($root);

            self::assertSame(
                '^1.0',
                $afterManifest['require-dev']['acme/protected'] ?? null,
            );
            self::assertSame(
                $beforeLock,
                self::lockPackage($root, 'acme/protected'),
            );
            self::assertSame(
                $beforeInstalled,
                self::installedState($root, 'acme/protected'),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testSolveRequiringProtectedRootChangeFailsInsteadOfUpdatingIt(): void
    {
        $root = self::consumer('conflict');

        try {
            self::writeBootstrapConfig($root, ['web', 'worker'], ['worker' => 'hybrid']);
            $beforeLock = self::lockPackage($root, 'acme/protected');
            $beforeInstalled = self::installedState($root, 'acme/protected');

            self::writeProtectedPackage(
                self::protectedPackageRoot($root),
                '1.1.0',
                false,
            );

            $payload = self::failedAdapter(
                $root,
                [
                    'apply',
                ],
            );

            self::assertSame(
                DependencySyncErrorCodes::RECOVERY_REQUIRED,
                $payload['code'] ?? null,
            );
            self::assertSame(
                DependencySyncErrorCodes::COMPOSER_EXECUTION_FAILED,
                $payload['context']['causeCode'] ?? null,
            );
            self::assertSame(
                $beforeLock,
                self::lockPackage($root, 'acme/protected'),
            );
            self::assertSame(
                $beforeInstalled,
                self::installedState($root, 'acme/protected'),
            );
        } finally {
            self::remove($root);
        }
    }

    public function testPhpAndDotenvBootstrapMapsProduceEquivalentConfiguredInstallationPlans(): void
    {
        $root = self::consumer();

        try {
            self::writeBootstrapConfig(
                $root,
                ['web', 'worker'],
                ['worker' => 'hybrid'],
            );

            $fromPhp = self::successfulAdapter($root, ['plan']);

            \file_put_contents($root . '/config/app.php', "<?php return [];\n");
            \file_put_contents(
                $root . '/.env',
                "CORETSIA_BOOT_ACTIVE_TARGETS=[\"web\",\"worker\"]\n"
                . "CORETSIA_BOOT_PRESETS={\"worker\":\"hybrid\"}\n",
            );

            $fromDotenv = self::successfulAdapter($root, ['plan']);

            self::assertSame($fromPhp['result'], $fromDotenv['result']);

            self::assertConfiguredPlan(
                $fromDotenv['result'],
                [
                    'console' => 'micro',
                    'web' => 'micro',
                    'worker' => 'hybrid',
                ],
                [
                    'console' => self::microConsoleModules(),
                    'web' => self::microWebModules(),
                    'worker' => self::workerModules('hybrid'),
                ],
            );
        } finally {
            self::remove($root);
        }
    }

    public function testChangingOneTargetInHigherDotenvLayerPreservesAllActiveTargets(): void
    {
        $root = self::consumer();

        try {
            self::writeBootstrapConfig($root, ['web', 'worker']);

            \file_put_contents($root . '/.env', "CORETSIA_BOOT_PRESET=micro\n");
            \file_put_contents(
                $root . '/.env.local',
                "CORETSIA_BOOT_PRESETS={\"worker\":\"micro\"}\n",
            );

            $before = self::successfulAdapter($root, ['plan']);

            \file_put_contents(
                $root . '/.env.local',
                "CORETSIA_BOOT_PRESETS={\"worker\":\"hybrid\"}\n",
            );

            $after = self::successfulAdapter($root, ['plan']);

            self::assertConfiguredPlan(
                $before['result'],
                [
                    'console' => 'micro',
                    'web' => 'micro',
                    'worker' => 'micro',
                ],
                [
                    'console' => self::microConsoleModules(),
                    'web' => self::microWebModules(),
                    'worker' => self::workerModules('micro'),
                ],
            );

            self::assertConfiguredPlan(
                $after['result'],
                [
                    'console' => 'micro',
                    'web' => 'micro',
                    'worker' => 'hybrid',
                ],
                [
                    'console' => self::microConsoleModules(),
                    'web' => self::microWebModules(),
                    'worker' => self::workerModules('hybrid'),
                ],
            );

            foreach (['console', 'web'] as $target) {
                self::assertSame(
                    $before['result']['enabledModuleIdsByTarget'][$target],
                    $after['result']['enabledModuleIdsByTarget'][$target],
                );
            }

            self::assertSame(
                ['platform.worker'],
                \array_values(
                    \array_diff(
                        $after['result']['enabledModuleIdsByTarget']['worker'],
                        $before['result']['enabledModuleIdsByTarget']['worker'],
                    ),
                ),
            );
            self::assertSame(
                [],
                \array_values(
                    \array_diff(
                        $before['result']['enabledModuleIdsByTarget']['worker'],
                        $after['result']['enabledModuleIdsByTarget']['worker'],
                    ),
                ),
            );
            self::assertSame(
                ['platform.worker'],
                \array_values(
                    \array_diff(
                        $after['result']['unionModuleIds'],
                        $before['result']['unionModuleIds'],
                    ),
                ),
            );

            $applied = self::successfulAdapter($root, ['apply']);

            self::assertTrue($applied['result']['changed']);
            self::assertSame($after['result'], $applied['result']['plan']);

            self::assertInstalledModules(
                $root,
                self::expectedModuleUnion([
                    self::microConsoleModules(),
                    self::microWebModules(),
                    self::workerModules('hybrid'),
                ]),
            );
            self::assertTrue(
                self::installedState($root, 'coretsia/platform-worker')['installed'],
            );
        } finally {
            self::remove($root);
        }
    }

    public function testTargetFlagsAndApplyPresetsAreRejectedBeforeComposerEffects(): void
    {
        $root = self::consumer();

        try {
            $before = (string) \file_get_contents($root . '/composer.json');

            foreach (
                [
                    ['apply', '--target=web'],
                    ['apply', '--preset=web=hybrid'],
                ] as $arguments
            ) {
                $failure = self::failedAdapter($root, $arguments);

                self::assertSame(
                    DependencySyncErrorCodes::INSTALLATION_INTENT_INVALID,
                    $failure['code'],
                );
                self::assertSame($before, \file_get_contents($root . '/composer.json'));
            }

            self::assertDirectoryDoesNotExist($root . '/var/dependency-sync/recovery');
        } finally {
            self::remove($root);
        }
    }

    public function testInvalidBootstrapSourceFailsSafelyBeforeAnyComposerEffects(): void
    {
        $root = self::consumer();

        try {
            $beforeManifest = (string) \file_get_contents($root . '/composer.json');
            $beforeLock = (string) \file_get_contents($root . '/composer.lock');

            \file_put_contents(
                $root . '/.env',
                "CORETSIA_BOOT_ACTIVE_TARGETS=[\"private-invalid-target\"]\n",
            );

            $failure = self::failedAdapter($root, ['apply']);

            self::assertSame(
                DependencySyncErrorCodes::PRESET_POLICY_INVALID,
                $failure['code'],
            );
            self::assertStringNotContainsString(
                'private-invalid-target',
                \json_encode($failure, \JSON_THROW_ON_ERROR),
            );
            self::assertSame($beforeManifest, \file_get_contents($root . '/composer.json'));
            self::assertSame($beforeLock, \file_get_contents($root . '/composer.lock'));
            self::assertDirectoryDoesNotExist($root . '/var/dependency-sync/recovery');
        } finally {
            self::remove($root);
        }
    }

    public function testProgrammaticEffectfulIntentCannotOverrideConfigurationOwnedMembership(): void
    {
        $root = self::consumer();

        try {
            self::writeBootstrapConfig($root, ['web', 'worker']);

            $beforeManifest = (string) \file_get_contents($root . '/composer.json');
            $beforeLock = (string) \file_get_contents($root . '/composer.lock');
            $script = $root . '/bin/assert-programmatic-intent.php';

            \file_put_contents(
                $script,
                <<<'PHP'
<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\DependencySync\DependencySyncExecutionPolicy;
use Coretsia\Kernel\DependencySync\Exception\DependencySyncException;
use Coretsia\Kernel\DependencySync\ProjectApplicationSet;
use Coretsia\Kernel\DependencySync\ProjectDependencySync;
use Coretsia\Kernel\DependencySync\ProjectInstallationIntent;

$root = dirname(__DIR__);
$sync = ProjectDependencySync::create();

$webOnly = new ProjectInstallationIntent(
    new ProjectApplicationSet([AppTarget::Web]),
);

$readOnlyPlan = $sync->plan($root, $webOnly);
$errors = [];

foreach (
    [
        $webOnly,
        new ProjectInstallationIntent(
            new ProjectApplicationSet([AppTarget::Console, AppTarget::Web]),
        ),
        new ProjectInstallationIntent(
            new ProjectApplicationSet([AppTarget::Web, AppTarget::Worker]),
        ),
        new ProjectInstallationIntent(
            new ProjectApplicationSet([AppTarget::Console, AppTarget::Web, AppTarget::Worker]),
            ['worker' => 'hybrid'],
        ),
    ] as $intent
) {
    try {
        $sync->synchronize(
            $root,
            $intent,
            new DependencySyncExecutionPolicy(apply: true),
        );

        $errors[] = 'unexpected-success';
    } catch (DependencySyncException $exception) {
        $errors[] = $exception->errorCode();
    }
}

echo json_encode(
    [
        'readOnlyApplications' => $readOnlyPlan->applications(),
        'errors' => $errors,
    ],
    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
);
PHP,
            );

            $result = new DependencySyncProcessRunner()->runPhpScript(
                $root,
                $script,
                [],
                60,
            );

            self::assertSame(0, $result['exitCode'], $result['stderr']);
            self::assertFalse($result['timedOut']);

            $decoded = \json_decode(
                $result['stdout'],
                true,
                512,
                \JSON_THROW_ON_ERROR,
            );

            self::assertSame(['web'], $decoded['readOnlyApplications']);
            self::assertSame(
                [
                    DependencySyncErrorCodes::INSTALLATION_INTENT_INVALID,
                    DependencySyncErrorCodes::INSTALLATION_INTENT_INVALID,
                    DependencySyncErrorCodes::INSTALLATION_INTENT_INVALID,
                    DependencySyncErrorCodes::INSTALLATION_INTENT_INVALID,
                ],
                $decoded['errors'],
            );
            self::assertSame($beforeManifest, \file_get_contents($root . '/composer.json'));
            self::assertSame($beforeLock, \file_get_contents($root . '/composer.lock'));
            self::assertDirectoryDoesNotExist($root . '/var/dependency-sync/recovery');
        } finally {
            self::remove($root);
        }
    }

    /** @return list<string> */
    private static function writeApplicationProviderProbe(string $root): array
    {
        self::assertIsInt(
            \file_put_contents(
                $root . '/src/DependencySyncProbeProvider.php',
                <<<'PHP'
<?php

declare(strict_types=1);

namespace App;

use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;

\file_put_contents(\dirname(__DIR__) . '/provider-autoloaded', 'loaded');

final class DependencySyncProbeProvider implements ContainerDefinitionProviderInterface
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

        $prefix = "<?php\n\n"
            . "file_put_contents(dirname(__DIR__) . '/provider-declaration-read', 'read');\n";

        return [
            $prefix
            . "return ['web' => [\\App\\DependencySyncProbeProvider::class]];\n",
            $prefix
            . "return ['web' => ['requiredModules' => ['platform.worker']]];\n",
            $prefix
            . "throw new RuntimeException('Application provider declaration must not execute.');\n",
        ];
    }

    private static function assertApplicationProviderProbeUntouched(string $root): void
    {
        foreach (
            [
                'provider-declaration-read',
                'provider-autoloaded',
                'provider-constructed',
                'provider-executed',
            ] as $marker
        ) {
            self::assertFileDoesNotExist($root . '/' . $marker);
        }
    }

    /** @param array<string, mixed> $autoload */
    private static function assertApplicationOwnedFactoryRequirement(
        string $root,
        string $package,
        string $constraint,
        array $autoload,
    ): void {
        $manifest = self::manifest($root);
        $managed = $manifest['extra']['coretsia']['dependencySync'];

        self::assertSame($constraint, $manifest['require'][$package]);
        self::assertSame($autoload, $manifest['autoload']);
        self::assertArrayNotHasKey('coretsia/skeleton', $manifest['require']);
        self::assertNotContains($package, $managed['managedRequire']);
        self::assertArrayNotHasKey($package, $managed['lastAppliedRequire']);
        self::assertNotContains('coretsia/skeleton', $managed['managedRequire']);
        self::assertArrayNotHasKey('coretsia/skeleton', $managed['lastAppliedRequire']);
        self::assertTrue(self::installedState($root, $package)['installed']);
    }

    /** @return list<string> */
    private static function microWebModules(): array
    {
        return [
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
    }

    /** @return list<string> */
    private static function microConsoleModules(): array
    {
        return [
            'core.foundation',
            'core.kernel',
            'platform.cli',
            'platform.errors',
            'platform.logging',
            'platform.redaction',
        ];
    }

    /** @return list<string> */
    private static function workerModules(string $preset): array
    {
        $modules = [
            'core.foundation',
            'core.kernel',
            'platform.logging',
            'platform.redaction',
        ];

        if (\in_array($preset, ['hybrid', 'enterprise'], true)) {
            $modules[] = 'platform.worker';
        }

        if ($preset === 'enterprise') {
            $modules[] = 'platform.metrics';
            $modules[] = 'platform.tracing';
        }

        \sort($modules, \SORT_STRING);

        return $modules;
    }

    /** @return list<string> */
    private static function webModules(string $preset): array
    {
        $modules = self::microWebModules();

        if ($preset === 'enterprise') {
            $modules[] = 'platform.metrics';
            $modules[] = 'platform.tracing';
        }

        \sort($modules, \SORT_STRING);

        return $modules;
    }

    /**
     * @param array<string, list<string>> $modulesByTarget
     *
     * @return list<string>
     */
    private static function expectedModuleUnion(array $modulesByTarget): array
    {
        $modules = \array_values(
            \array_unique(
                \array_merge(...\array_values($modulesByTarget)),
            ),
        );

        \sort($modules, \SORT_STRING);

        return $modules;
    }

    /**
     * @param list<string> $modules
     *
     * @return array<string, string>
     */
    private static function expectedRootRequirements(array $modules): array
    {
        $desired = [];

        foreach ($modules as $moduleId) {
            $desired['coretsia/' . \str_replace('.', '-', $moduleId)] = self::publicConstraint();
        }

        \ksort($desired, \SORT_STRING);

        return $desired;
    }

    /**
     * @param array<string, mixed> $plan
     * @param array<string, string> $presets
     * @param array<string, list<string>> $modulesByTarget
     *
     * @return array<string, string>
     */
    private static function assertConfiguredPlan(
        array $plan,
        array $presets,
        array $modulesByTarget,
    ): array {
        $union = self::expectedModuleUnion($modulesByTarget);
        $desired = self::expectedRootRequirements($union);

        self::assertSame(\array_keys($presets), $plan['applications']);
        self::assertSame($presets, $plan['effectivePresetsByTarget']);
        self::assertSame($modulesByTarget, $plan['enabledModuleIdsByTarget']);
        self::assertSame($union, $plan['unionModuleIds']);
        self::assertSame($desired, $plan['desiredRootRequirements']);

        return $desired;
    }

    /** @param list<string> $expectedModules */
    private static function assertInstalledModules(
        string $root,
        array $expectedModules,
    ): void {
        $knownModules = self::expectedModuleUnion([
            self::webModules('enterprise'),
            self::microConsoleModules(),
            self::workerModules('enterprise'),
        ]);

        foreach ($knownModules as $moduleId) {
            $package = 'coretsia/' . \str_replace('.', '-', $moduleId);
            $installed = self::installedState($root, $package);

            if (!\in_array($moduleId, $expectedModules, true)) {
                self::assertFalse($installed['installed'], $package);
                self::assertFalse($installed['physicalPackageRoot'], $package);
                self::assertDirectoryDoesNotExist($root . '/vendor/' . $package);

                continue;
            }

            $locked = self::lockPackage($root, $package);

            self::assertTrue($installed['installed'], $package);
            self::assertTrue($installed['physicalPackageRoot'], $package);
            self::assertSame(self::releaseVersion(), $locked['version']);
            self::assertSame($locked['version'], $installed['version']);
            self::assertSame(
                $locked['distReference'] ?? $locked['sourceReference'],
                $installed['reference'],
            );
            self::assertFileExists($root . '/vendor/' . $package . '/composer.json');
        }
    }

    /**
     * @param array<string, string> $presets
     * @param array<string, list<string>> $modulesByTarget
     */
    private static function assertConfiguredInstallation(
        string $root,
        array $presets,
        array $modulesByTarget,
    ): void {
        $manifest = \file_get_contents($root . '/composer.json');
        $lock = \file_get_contents($root . '/composer.lock');
        $bootstrap = \file_get_contents($root . '/config/app.php');

        $plan = self::successfulAdapter($root, ['plan'])['result'];
        $desired = self::assertConfiguredPlan($plan, $presets, $modulesByTarget);

        $reviewed = self::successfulAdapter($root, ['review']);

        self::assertFalse($reviewed['result']['changed']);
        self::assertSame($plan, $reviewed['result']['plan']);
        self::assertSame($desired, $reviewed['result']['managedRequireWrites']);
        self::assertSame([], $reviewed['result']['managedRequireRemovals']);
        self::assertSame($manifest, \file_get_contents($root . '/composer.json'));
        self::assertSame($lock, \file_get_contents($root . '/composer.lock'));

        $applied = self::successfulAdapter($root, ['apply']);

        self::assertTrue($applied['result']['changed']);
        self::assertSame($plan, $applied['result']['plan']);
        self::assertSame($desired, $applied['result']['managedRequireWrites']);
        self::assertSame([], $applied['result']['managedRequireRemovals']);
        self::assertSame($bootstrap, \file_get_contents($root . '/config/app.php'));

        $manifest = self::manifest($root);
        $managed = $manifest['extra']['coretsia']['dependencySync'];

        self::assertSame(\array_keys($desired), $managed['managedRequire']);
        self::assertSame($desired, $managed['lastAppliedRequire']);
        self::assertSame(
            $desired,
            \array_intersect_key($manifest['require'], $desired),
        );

        self::assertInstalledModules(
            $root,
            self::expectedModuleUnion($modulesByTarget),
        );
    }

    private static function assertWorkerOnlyConsumer(string $preset): void
    {
        $root = self::consumer();
        $cleanupComplete = true;

        try {
            self::writeBootstrapConfig(
                $root,
                ['worker'],
                ['worker' => $preset],
            );

            self::assertConfiguredInstallation(
                $root,
                [
                    'console' => 'micro',
                    'worker' => $preset,
                ],
                [
                    'console' => self::microConsoleModules(),
                    'worker' => self::workerModules($preset),
                ],
            );

            self::assertWorkerConsumerExecution($root, $preset, $cleanupComplete);

            self::assertInstalledModules(
                $root,
                self::expectedModuleUnion([
                    self::microConsoleModules(),
                    self::workerModules($preset),
                ]),
            );
        } finally {
            if ($cleanupComplete) {
                self::remove($root);
            }
        }
    }

    private static function writeWorkerConsumerFixture(
        string $root,
        int $controlPort,
    ): void {
        self::assertTrue(\mkdir($root . '/src/ConsumerWorker', 0777, true));
        self::assertTrue(\mkdir($root . '/apps/worker/config', 0777, true));

        self::assertIsInt(
            \file_put_contents(
                $root . '/apps/worker/config/worker.php',
                "<?php\n\nreturn " . \var_export(
                    [
                        'workers' => 1,
                        'max_requests' => 100,
                        'task_type' => 'queue',
                        'driver' => 'auto',
                        'control' => [
                            'transport' => 'tcp',
                        ],
                        'tcp' => [
                            'host' => '127.0.0.1',
                            'port' => $controlPort,
                        ],
                        'start_timeout_ms' => 20_000,
                        'stop_timeout_ms' => 10_000,
                        'force_kill_timeout_ms' => 2_000,
                    ],
                    true,
                ) . ";\n",
            ),
        );

        self::assertIsInt(
            \file_put_contents(
                $root . '/apps/providers.php',
                <<<'PHP'
<?php

declare(strict_types=1);

use App\ConsumerWorker\QueueServiceProvider;

return [
    'worker' => [
        QueueServiceProvider::class,
    ],
];
PHP,
            ),
        );

        self::assertIsInt(
            \file_put_contents(
                $root . '/src/ConsumerWorker/QueueServiceProvider.php',
                <<<'PHP'
<?php

declare(strict_types=1);

namespace App\ConsumerWorker;

use Coretsia\Contracts\Worker\WorkerTaskType;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Tag\ReservedTags;

final class QueueServiceProvider implements ContainerDefinitionProviderInterface
{
    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        $definitions
            ->classService(
                QueueTaskSource::class,
                QueueTaskSource::class,
            )
            ->tag(
                tag: ReservedTags::WORKER_TASK_SOURCE,
                serviceId: QueueTaskSource::class,
                meta: [
                    'task_type' => WorkerTaskType::Queue->value,
                ],
            );
    }
}
PHP,
            ),
        );

        self::assertIsInt(
            \file_put_contents(
                $root . '/src/ConsumerWorker/QueueTaskSource.php',
                <<<'PHP'
<?php

declare(strict_types=1);

namespace App\ConsumerWorker;

use Coretsia\Contracts\Worker\WorkerTaskInterface;
use Coretsia\Contracts\Worker\WorkerTaskSourceContextInterface;
use Coretsia\Contracts\Worker\WorkerTaskSourceInterface;
use Coretsia\Contracts\Worker\WorkerTaskType;

final class QueueTaskSource implements WorkerTaskSourceInterface
{
    /** @var resource|null */
    private mixed $connection = null;

    private bool $taskReceived = false;

    public function taskType(): WorkerTaskType
    {
        return WorkerTaskType::Queue;
    }

    public function assertReady(
        WorkerTaskSourceContextInterface $context,
    ): void {
        $endpoint = \file_get_contents(
            \dirname(__DIR__, 2) . '/var/consumer-queue-endpoint',
        );

        if (!\is_string($endpoint) || $endpoint === '') {
            throw new \RuntimeException('consumer-queue-endpoint-unavailable');
        }

        $connection = \stream_socket_client(
            'tcp://' . $endpoint,
            $errorCode,
            $errorMessage,
            5.0,
        );

        if (!\is_resource($connection)) {
            throw new \RuntimeException('consumer-queue-connection-failed');
        }

        if (!\stream_set_blocking($connection, false)) {
            \fclose($connection);

            throw new \RuntimeException('consumer-queue-blocking-policy-failed');
        }

        $this->connection = $connection;
    }

    public function receive(
        WorkerTaskSourceContextInterface $context,
    ): ?WorkerTaskInterface {
        if (!\is_resource($this->connection)) {
            throw new \RuntimeException('consumer-queue-not-ready');
        }

        if ($this->taskReceived) {
            $waiting = "waiting\n";

            if (\fwrite($this->connection, $waiting) !== \strlen($waiting)) {
                throw new \RuntimeException('consumer-queue-wait-notification-failed');
            }
        }

        while (!$context->cancellationRequested()) {
            $read = [$this->connection];
            $write = null;
            $except = null;
            $waitMs = $context->maxBlockingWaitMs();

            $selected = @\stream_select(
                $read,
                $write,
                $except,
                \intdiv($waitMs, 1000),
                ($waitMs % 1000) * 1000,
            );

            if ($context->cancellationRequested()) {
                break;
            }

            if ($selected === false) {
                throw new \RuntimeException('consumer-queue-wait-failed');
            }

            if ($selected === 0) {
                continue;
            }

            $payload = \fread($this->connection, 1);

            if ($payload === false || $payload === '') {
                if (\feof($this->connection)) {
                    throw new \RuntimeException('consumer-queue-closed');
                }

                continue;
            }

            if (!\ctype_digit($payload)) {
                throw new \RuntimeException('consumer-queue-task-invalid');
            }

            $this->taskReceived = true;

            return new QueueTask(
                (int) $payload,
                $this->connection,
            );
        }

        $cancelled = "cancelled\n";

        if (\fwrite($this->connection, $cancelled) !== \strlen($cancelled)) {
            throw new \RuntimeException('consumer-queue-cancellation-notification-failed');
        }

        return null;
    }
}

final readonly class QueueTask implements WorkerTaskInterface
{
    /** @param resource $connection */
    public function __construct(
        private int $value,
        private mixed $connection,
    ) {
    }

    public function execute(): mixed
    {
        $result = $this->value * $this->value;

        if (
            \file_put_contents(
                \dirname(__DIR__, 2) . '/var/consumer-queue-executed',
                (string) $result,
                \LOCK_EX,
            ) === false
        ) {
            throw new \RuntimeException('consumer-queue-execution-failed');
        }

        return $result;
    }

    public function complete(mixed $result): void
    {
        if (!\is_int($result)) {
            throw new \RuntimeException('consumer-queue-result-invalid');
        }

        $response = 'completed:' . $result . "\n";

        if (\fwrite($this->connection, $response) !== \strlen($response)) {
            throw new \RuntimeException('consumer-queue-settlement-failed');
        }
    }

    public function fail(\Throwable $failure): void
    {
        \fwrite($this->connection, "failed\n");
    }
}
PHP,
            ),
        );
    }

    private static function assertWorkerConsumerExecution(
        string $root,
        string $preset,
        bool &$cleanupComplete,
    ): void {
        foreach (
            [
                'proc_open',
                'proc_get_status',
                'proc_terminate',
                'proc_close',
                'stream_socket_server',
                'stream_socket_client',
                'stream_socket_accept',
                'stream_select',
            ] as $function
        ) {
            self::assertTrue(
                \function_exists($function),
                $function . ' is required by the Worker consumer fixture.',
            );
        }

        if (\PHP_OS_FAMILY === 'Windows') {
            self::assertTrue(\function_exists('sapi_windows_set_ctrl_handler'));
            self::assertTrue(\extension_loaded('sockets'));
        } else {
            foreach (
                [
                    'pcntl_signal',
                    'pcntl_async_signals',
                    'posix_kill',
                ] as $function
            ) {
                self::assertTrue(\function_exists($function));
            }
        }

        $queue = \stream_socket_server(
            'tcp://127.0.0.1:0',
            $errorCode,
            $errorMessage,
        );

        self::assertIsResource($queue);

        $connection = null;
        $process = null;

        try {
            $queueEndpoint = \stream_socket_get_name($queue, false);

            self::assertIsString($queueEndpoint);

            $control = \stream_socket_server(
                'tcp://127.0.0.1:0',
                $errorCode,
                $errorMessage,
            );

            self::assertIsResource($control);

            try {
                $controlEndpoint = \stream_socket_get_name($control, false);

                self::assertIsString($controlEndpoint);

                $controlPort = (int) \substr(
                    $controlEndpoint,
                    \strrpos($controlEndpoint, ':') + 1,
                );

                self::assertGreaterThan(0, $controlPort);
            } finally {
                \fclose($control);
            }

            self::writeWorkerConsumerFixture($root, $controlPort);

            self::assertIsInt(
                \file_put_contents(
                    $root . '/var/consumer-queue-endpoint',
                    $queueEndpoint,
                ),
            );

            $compiled = self::successfulConsumerCli(
                $root,
                ['config:compile', '--target=worker'],
            );

            self::assertSame('worker', $compiled['app_target']);
            self::assertSame($preset, $compiled['preset']);
            self::assertSame('config.compile', $compiled['operation']);
            self::assertSame('success', $compiled['outcome']);

            $generationId = $compiled['data']['generation_id'];

            self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/D', $generationId);

            $verified = self::successfulConsumerCli(
                $root,
                ['cache:verify', '--target=worker'],
            );

            self::assertSame('worker', $verified['app_target']);
            self::assertSame($preset, $verified['preset']);
            self::assertSame('cache.verify', $verified['operation']);
            self::assertSame('success', $verified['outcome']);
            self::assertSame('clean', $verified['data']['state']);
            self::assertSame($generationId, $verified['data']['expected_generation_id']);
            self::assertSame($generationId, $verified['data']['current_generation_id']);
            self::assertCount(4, $verified['data']['artifacts']);

            self::assertFileDoesNotExist($root . '/var/consumer-queue-executed');

            $stdoutPath = $root . '/var/consumer-worker-start.stdout';
            $stderrPath = $root . '/var/consumer-worker-start.stderr';

            $process = \proc_open(
                [
                    \PHP_BINARY,
                    $root . '/vendor/bin/coretsia',
                    'worker:start',
                    '--format=json',
                ],
                [
                    0 => ['pipe', 'r'],
                    1 => ['file', $stdoutPath, 'w'],
                    2 => ['file', $stderrPath, 'w'],
                ],
                $pipes,
                $root,
                null,
                ['bypass_shell' => true],
            );

            self::assertIsResource($process);

            $cleanupComplete = false;

            \fclose($pipes[0]);

            $connection = @\stream_socket_accept($queue, 30);

            self::assertIsResource(
                $connection,
                (string) \file_get_contents($stderrPath),
            );

            self::assertTrue(\stream_set_timeout($connection, 20));
            self::assertSame(1, \fwrite($connection, '6'));
            self::assertSame("completed:36\n", \fgets($connection));
            self::assertSame("waiting\n", \fgets($connection));
            self::assertSame(
                '36',
                \file_get_contents($root . '/var/consumer-queue-executed'),
            );

            $deadline = \hrtime(true) + 20_000_000_000;
            $state = null;

            do {
                $status = \proc_get_status($process);

                self::assertTrue(
                    $status['running'],
                    (string) \file_get_contents($stderrPath),
                );

                $stateBytes = @\file_get_contents(
                    $root . '/var/tmp/worker.state.json',
                );

                $state = \is_string($stateBytes)
                    ? \json_decode($stateBytes, true)
                    : null;

                if (
                    ($state['status'] ?? null) === 'running'
                    && ($state['ready_worker_count'] ?? null) === 1
                ) {
                    break;
                }

                \usleep(20_000);
            } while (\hrtime(true) < $deadline);

            self::assertSame('running', $state['status'] ?? null);
            self::assertSame(1, $state['worker_count'] ?? null);
            self::assertSame(1, $state['ready_worker_count'] ?? null);

            $stopped = self::successfulConsumerCli($root, ['worker:stop']);

            self::assertSame('stopped', $stopped['status']);
            self::assertSame(1, $stopped['worker_count']);
            self::assertSame(0, $stopped['ready_worker_count']);
            self::assertSame("cancelled\n", \fgets($connection));

            self::assertSame(
                0,
                self::waitForConsumerProcessExit($process, 20_000),
                (string) \file_get_contents($stderrPath),
            );

            $started = self::consumerCliPayload(
                (string) \file_get_contents($stdoutPath),
                'worker:start',
            );

            self::assertSame('running', $started['status']);
            self::assertSame(1, $started['worker_count']);
            self::assertSame(1, $started['ready_worker_count']);

            self::assertFileDoesNotExist($root . '/var/tmp/worker.lifecycle.json');
            self::assertFileDoesNotExist($root . '/var/tmp/worker.state.json');
            self::assertFileDoesNotExist($root . '/var/tmp/worker.stop');
        } finally {
            try {
                if (\is_resource($process)) {
                    self::closeConsumerWorker($root, $process);

                    $cleanupComplete = true;
                }
            } finally {
                if (\is_resource($connection)) {
                    \fclose($connection);
                }

                \fclose($queue);
            }
        }
    }

    /**
     * @param list<string> $arguments
     *
     * @return array<string, mixed>
     */
    private static function successfulConsumerCli(
        string $root,
        array $arguments,
    ): array {
        $result = new DependencySyncProcessRunner()->runPhpScript(
            $root,
            $root . '/vendor/bin/coretsia',
            [...$arguments, '--format=json'],
            60,
        );

        self::assertFalse($result['timedOut']);
        self::assertSame(
            0,
            $result['exitCode'],
            $result['stdout'] . $result['stderr'],
        );

        return self::consumerCliPayload(
            $result['stdout'],
            $arguments[0],
        );
    }

    /** @return array<string, mixed> */
    private static function consumerCliPayload(
        string $bytes,
        string $command,
    ): array {
        $document = \json_decode(
            $bytes,
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        self::assertSame('coretsia.cli-output@1', $document['schema']);
        self::assertSame($command, $document['meta']['command']);
        self::assertSame('success', $document['meta']['outcome']);
        self::assertSame(0, $document['meta']['exit_code']);

        $records = $document['data']['records'];

        self::assertCount(1, $records);
        self::assertSame('json', $records[0]['type']);
        self::assertIsArray($records[0]['payload']);

        return $records[0]['payload'];
    }

    /** @param resource $process */
    private static function waitForConsumerProcessExit(
        mixed $process,
        int $timeoutMs,
    ): ?int {
        $deadline = \hrtime(true) + ($timeoutMs * 1_000_000);

        do {
            $status = \proc_get_status($process);

            if (!$status['running']) {
                return $status['exitcode'];
            }

            \usleep(20_000);
        } while (\hrtime(true) < $deadline);

        return null;
    }

    /** @param resource $process */
    private static function closeConsumerWorker(
        string $root,
        mixed $process,
    ): void {
        $status = \proc_get_status($process);

        if ($status['running']) {
            try {
                new DependencySyncProcessRunner()->runPhpScript(
                    $root,
                    $root . '/vendor/bin/coretsia',
                    ['worker:stop', '--format=json'],
                    30,
                );
            } catch (\Throwable) {
                // Continue with bounded process cleanup.
            }

            if (self::waitForConsumerProcessExit($process, 5_000) === null) {
                @\proc_terminate($process, 9);

                self::assertNotNull(
                    self::waitForConsumerProcessExit($process, 10_000),
                    'The Worker supervisor did not terminate; consumer retained: ' . $root,
                );
            }
        }

        \proc_close($process);

        $lockPath = $root . '/var/tmp/worker.lock';

        if (!\is_file($lockPath)) {
            return;
        }

        $lock = \fopen($lockPath, 'r+b');

        self::assertIsResource(
            $lock,
            'The Worker lifecycle lock could not be inspected; consumer retained: ' . $root,
        );

        try {
            $deadline = \hrtime(true) + 30_000_000_000;

            do {
                if (@\flock($lock, \LOCK_EX | \LOCK_NB)) {
                    \flock($lock, \LOCK_UN);

                    return;
                }

                \usleep(20_000);
            } while (\hrtime(true) < $deadline);

            self::fail(
                'The Worker generation guardian did not release its lifecycle lock; consumer retained: ' . $root,
            );
        } finally {
            \fclose($lock);
        }
    }

    /** @param array<string, mixed> $plan */
    private static function assertStableSynchronization(
        string $root,
        array $plan,
        string $manifest,
        string $lock,
    ): void {
        $result = self::successfulAdapter($root, ['apply']);

        self::assertFalse($result['result']['changed']);
        self::assertSame($plan, $result['result']['plan']);
        self::assertSame([], $result['result']['managedRequireWrites']);
        self::assertSame([], $result['result']['managedRequireRemovals']);
        self::assertSame($manifest, \file_get_contents($root . '/composer.json'));
        self::assertSame($lock, \file_get_contents($root . '/composer.lock'));
        self::assertDirectoryDoesNotExist($root . '/var/dependency-sync/recovery');
        self::assertDirectoryDoesNotExist($root . '/var/dependency-sync');
        self::assertFileExists($root . '/var/locks/dependency-sync.lock');
    }

    /**
     * @param list<string> $activeTargets
     * @param array<string, non-empty-string> $presets
     */
    private static function writeBootstrapConfig(
        string $root,
        array $activeTargets,
        array $presets = [],
    ): void {
        $values = ['activeTargets' => $activeTargets];

        if ($presets !== []) {
            $values['presets'] = $presets;
        }

        self::assertIsInt(
            \file_put_contents(
                $root . '/config/app.php',
                "<?php\n\nreturn " . \var_export($values, true) . ";\n",
            ),
        );
    }

    private static function publicConstraint(): string
    {
        return ReleaseLine::fromFile(
            \dirname(__DIR__, 3) . '/tools/release/release-line.json',
        )->publicConstraint();
    }

    private static function releaseVersion(): string
    {
        return \substr(self::publicConstraint(), 1);
    }

    private static function replacementKernelVersion(): string
    {
        return \substr(self::releaseVersion(), 0, -1) . '1';
    }

    private static function consumer(
        ?string $protectedMode = null,
        bool $protectedDevelopment = false,
        bool $shippedSkeleton = false,
    ): string {
        $templateKey = ($protectedMode ?? 'none')
            . ':' . ($protectedDevelopment ? 'dev' : 'runtime')
            . ':' . ($shippedSkeleton ? 'shipped' : 'minimal');

        if (!isset(self::$consumerTemplates[$templateKey])) {
            self::$consumerTemplates[$templateKey] = self::createConsumerTemplate(
                $protectedMode,
                $protectedDevelopment,
                $shippedSkeleton,
            );
        }

        $root = \sys_get_temp_dir() . '/coretsia-real-consumer-' . \bin2hex(\random_bytes(8));

        self::cloneConsumerTemplate(
            self::$consumerTemplates[$templateKey],
            $root,
        );

        return $root;
    }

    private static function createConsumerTemplate(
        ?string $protectedMode,
        bool $protectedDevelopment,
        bool $shippedSkeleton,
    ): string {
        self::requireComposer();

        $root = \sys_get_temp_dir()
            . '/coretsia-real-consumer-template-'
            . \bin2hex(\random_bytes(8));
        $repoRoot = \dirname(__DIR__, 3);
        $repositoryRoot = $root . '/repository';

        \mkdir($repositoryRoot, 0777, true);
        \mkdir($root . '/bin', 0777, true);
        \mkdir($root . '/config', 0777, true);

        self::copyTree(
            $repoRoot . '/packages/applications/skeleton/bin',
            $root . '/bin',
        );
        self::copyTree(
            $repoRoot . '/packages/applications/skeleton/config',
            $root . '/config',
        );

        if ($shippedSkeleton) {
            foreach (['apps', 'src', 'bootstrap'] as $directory) {
                self::copyTree(
                    $repoRoot . '/packages/applications/skeleton/' . $directory,
                    $root . '/' . $directory,
                );
            }

            self::assertTrue(
                \copy(
                    $repoRoot . '/packages/applications/skeleton/coretsia',
                    $root . '/coretsia',
                ),
            );
        } else {
            self::assertIsInt(
                \file_put_contents(
                    $root . '/config/app.php',
                    "<?php\n\nreturn ['activeTargets' => ['web'], 'preset' => 'micro'];\n",
                ),
            );
        }

        $releaseVersion = self::releaseVersion();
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
                    'coretsia/platform-metrics',
                    $repoRoot . '/packages/platform/metrics',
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
                    'coretsia/platform-tracing',
                    $repoRoot . '/packages/platform/tracing',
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

        $require = [
            'php' => '^8.4',
            'coretsia/framework' => self::publicConstraint(),
        ];
        $requireDev = [];

        if ($protectedMode !== null) {
            $protectedRoot = self::protectedPackageRoot($root);

            self::writeProtectedPackage(
                $protectedRoot,
                '1.0.0',
                $protectedMode === 'conflict',
                $protectedMode === 'transitive-worker',
            );

            $repositories[] = [
                'type' => 'path',
                'url' => 'repository/acme-protected',
                'options' => [
                    'symlink' => false,
                ],
            ];

            if ($protectedDevelopment) {
                $requireDev['acme/protected'] = '^1.0';
            } else {
                $require['acme/protected'] = '^1.0';
            }
        }

        $manifest = [
            'name' => 'coretsia/test-consumer',
            'type' => 'project',
            'minimum-stability' => 'stable',
            'prefer-stable' => true,
            'repositories' => $repositories,
            'require' => $require,
            'autoload' => [
                'psr-4' => [
                    'App\\' => 'src/',
                ],
            ],
        ];

        if ($requireDev !== []) {
            $manifest['require-dev'] = $requireDev;
        }

        $manifest['config'] = [
            'sort-packages' => true,
        ];

        if ($shippedSkeleton) {
            self::assertNull($protectedMode);
            self::assertFalse($protectedDevelopment);

            $manifest = \json_decode(
                (string) \file_get_contents(
                    $repoRoot . '/packages/applications/skeleton/composer.json',
                ),
                true,
                512,
                \JSON_THROW_ON_ERROR,
            );

            self::assertIsArray($manifest);
            self::assertArrayNotHasKey('repositories', $manifest);

            $manifest['repositories'] = $repositories;
        }

        \file_put_contents(
            $root . '/composer.json',
            \json_encode(
                $manifest,
                \JSON_THROW_ON_ERROR
                | \JSON_PRETTY_PRINT
                | \JSON_UNESCAPED_SLASHES,
            ) . "\n",
        );

        $install = self::runComposer(
            $root,
            [
                'install',
                '--no-interaction',
                '--no-plugins',
                '--no-scripts',
                '--no-ansi',
                '--no-progress',
            ],
        );

        self::assertSame(
            0,
            $install['exitCode'],
            $install['stdout'] . $install['stderr'],
        );

        self::writeInstalledProbe($root);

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

    private static function writeProtectedPackage(
        string $root,
        string $version,
        bool $conflictsWithWorker,
        bool $requiresWorker = false,
    ): void {
        if (!\is_dir($root . '/src')) {
            \mkdir($root . '/src', 0777, true);
        }

        $composer = [
            'name' => 'acme/protected',
            'version' => $version,
            'type' => 'library',
            'require' => [
                'php' => '^8.4',
            ],
            'autoload' => [
                'psr-4' => [
                    'Acme\\Protected\\' => 'src/',
                ],
            ],
        ];

        if ($requiresWorker) {
            $composer['require']['coretsia/platform-worker'] = self::publicConstraint();
        }

        if ($conflictsWithWorker) {
            $composer['conflict'] = [
                'coretsia/platform-worker' => '*',
            ];
        }

        \file_put_contents(
            $root . '/composer.json',
            \json_encode(
                $composer,
                \JSON_THROW_ON_ERROR
                | \JSON_PRETTY_PRINT
                | \JSON_UNESCAPED_SLASHES,
            ) . "\n",
        );
        \file_put_contents(
            $root . '/src/ProtectedPackage.php',
            "<?php\n\n"
            . "declare(strict_types=1);\n\n"
            . "namespace Acme\\Protected;\n\n"
            . "final class ProtectedPackage {}\n",
        );
    }

    private static function protectedPackageRoot(
        string $consumerRoot,
    ): string {
        return $consumerRoot . '/repository/acme-protected';
    }

    private static function prepareKernelReplacement(
        string $root,
    ): void {
        $kernelRoot = $root . '/repository/coretsia-core-kernel';
        $sourcePath = $kernelRoot . '/src/DependencySync/ProjectDependencySync.php';
        $source = \file_get_contents($sourcePath);

        self::assertIsString($source);

        $needle = <<<'PHP'
    public function verifyInstalled(
        string $projectRoot,
        string $verificationInput,
    ): void {
        $projectRoot = $this->requireActiveConsumerProjectRoot($projectRoot);
PHP;

        $replacement = <<<'PHP'
    public function verifyInstalled(
        string $projectRoot,
        string $verificationInput,
    ): void {
        $projectRoot = $this->requireActiveConsumerProjectRoot($projectRoot);

        \file_put_contents(
            $projectRoot . '/var/replaced-kernel-verifier-pid',
            (string) \getmypid(),
        );
PHP;

        self::assertSame(
            1,
            \substr_count($source, $needle),
        );

        \file_put_contents(
            $sourcePath,
            \str_replace($needle, $replacement, $source),
        );

        $manifest = self::manifest($root);
        $updated = false;

        foreach ($manifest['repositories'] as &$repository) {
            if (
                ($repository['options']['versions']['coretsia/core-kernel'] ?? null)
                !== self::releaseVersion()
            ) {
                continue;
            }

            $repository['options']['versions']['coretsia/core-kernel'] = self::replacementKernelVersion();
            $updated = true;

            break;
        }

        unset($repository);

        self::assertTrue($updated);

        \file_put_contents(
            $root . '/composer.json',
            \json_encode(
                $manifest,
                \JSON_THROW_ON_ERROR
                | \JSON_PRETTY_PRINT
                | \JSON_UNESCAPED_SLASHES,
            ) . "\n",
        );
    }

    private static function writeFreshProcessPreset(
        string $root,
    ): void {
        $directory = $root . '/config/modes';

        \mkdir($directory, 0777, true);
        \file_put_contents(
            $directory . '/fresh-check.php',
            <<<'PHP'
<?php

declare(strict_types=1);

$root = \dirname(__DIR__, 2);
$var = $root . '/var';

if (!\is_dir($var)) {
    \mkdir($var, 0777, true);
}

\file_put_contents(
    $var . '/fresh-verifier-pids.log',
    (string) \getmypid() . "\n",
    \FILE_APPEND | \LOCK_EX,
);

return [
    'schemaVersion' => 1,
    'name' => 'fresh-check',
    'description' => null,
    'required' => [
        'core.kernel',
    ],
    'modules' => [],
    'targetModules' => [
        'api' => [],
        'console' => [],
        'web' => [],
        'worker' => [],
    ],
    'featureBundles' => [],
    'metadata' => [],
];
PHP,
        );
    }

    /** @return array<string, mixed> */
    private static function successfulAdapter(
        string $root,
        array $arguments,
    ): array {
        $result = self::runAdapter($root, $arguments);

        self::assertSame(
            0,
            $result['process']['exitCode'],
            $result['process']['stderr'],
        );
        self::assertSame(
            'ok',
            $result['payload']['status'] ?? null,
        );

        return $result['payload'];
    }

    /** @return array<string, mixed> */
    private static function failedAdapter(
        string $root,
        array $arguments,
    ): array {
        $result = self::runAdapter($root, $arguments);

        self::assertNotSame(
            0,
            $result['process']['exitCode'],
        );
        self::assertSame(
            'error',
            $result['payload']['status'] ?? null,
        );

        return $result['payload'];
    }

    private static function runAdapter(
        string $root,
        array $arguments,
    ): array {
        $process = new DependencySyncProcessRunner()->runPhpScript(
            $root,
            $root . '/bin/dependency-sync.php',
            $arguments,
            300,
        );
        $payload = \json_decode(
            \trim($process['stdout']),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        self::assertIsArray($payload);

        return [
            'process' => $process,
            'payload' => $payload,
        ];
    }

    private static function runComposer(
        string $root,
        array $arguments,
    ): array {
        return new DependencySyncProcessRunner()->runComposer(
            $root,
            $arguments,
            300,
        );
    }

    /** @return array<string, mixed> */
    private static function manifest(string $root): array
    {
        $decoded = \json_decode(
            (string) \file_get_contents($root . '/composer.json'),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        self::assertIsArray($decoded);

        return $decoded;
    }

    /** @return array<string, mixed> */
    private static function lockPackage(
        string $root,
        string $packageName,
    ): array {
        $lock = \json_decode(
            (string) \file_get_contents($root . '/composer.lock'),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        self::assertIsArray($lock);

        foreach (
            [
                ...($lock['packages'] ?? []),
                ...($lock['packages-dev'] ?? []),
            ] as $record
        ) {
            if (
                \is_array($record)
                && ($record['name'] ?? null) === $packageName
            ) {
                return [
                    'name' => $packageName,
                    'type' => $record['type'] ?? null,
                    'version' => $record['version'] ?? null,
                    'sourceReference' => $record['source']['reference'] ?? null,
                    'distReference' => $record['dist']['reference'] ?? null,
                ];
            }
        }

        self::fail('Package missing from composer.lock: ' . $packageName);
    }

    /** @return array<string, mixed> */
    private static function installedState(
        string $root,
        string $packageName,
    ): array {
        $result = new DependencySyncProcessRunner()->runPhpScript(
            $root,
            $root . '/bin/test-installed-state.php',
            [$packageName],
            60,
        );

        self::assertSame(
            0,
            $result['exitCode'],
            $result['stderr'],
        );

        $decoded = \json_decode(
            $result['stdout'],
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        self::assertIsArray($decoded);

        return $decoded;
    }

    private static function writeInstalledProbe(
        string $root,
    ): void {
        \file_put_contents(
            $root . '/bin/test-installed-state.php',
            <<<'PHP'
<?php

declare(strict_types=1);

require \dirname(__DIR__) . '/vendor/autoload.php';

$name = $argv[1] ?? '';
$installed = \Composer\InstalledVersions::isInstalled($name);
$payload = [
    'installed' => $installed,
    'version' => null,
    'reference' => null,
    'installPath' => null,
    'physicalPackageRoot' => false,
];

if ($installed) {
    $installPath = \Composer\InstalledVersions::getInstallPath($name);

    $payload['version'] = \Composer\InstalledVersions::getPrettyVersion($name);
    $payload['reference'] = \Composer\InstalledVersions::getReference($name);
    $payload['installPath'] = $installPath;
    $payload['physicalPackageRoot'] = \is_string($installPath) && \is_dir($installPath);
}

\fwrite(
    STDOUT,
    \json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES),
);
PHP,
        );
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
                    (
                        \str_starts_with($normalized, 'repository/')
                        && !\str_starts_with($normalized, 'repository/coretsia-core-kernel/')
                        && !\str_starts_with($normalized, 'repository/acme-protected/')
                    )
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
                \strlen(\rtrim($source, '/\\')) + 1,
            );
            $target = $destination
                . \DIRECTORY_SEPARATOR
                . $relative;

            if ($item->isDir()) {
                if (!\is_dir($target)) {
                    \mkdir($target, 0777, true);
                }

                continue;
            }

            \copy($item->getPathname(), $target);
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
                    ['--version', '--no-ansi'],
                    30,
                );

            self::assertFalse(
                $result['timedOut'],
                'Bare Composer executable timed out during real process acceptance probe.',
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
