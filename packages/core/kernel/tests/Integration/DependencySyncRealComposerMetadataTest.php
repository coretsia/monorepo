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

use Composer\InstalledVersions;
use Coretsia\Kernel\DependencySync\Process\DependencySyncProcessRunner;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
final class DependencySyncRealComposerMetadataTest extends TestCase
{
    public function testKernelOnlyComposerBootstrapPlansCatalogDerivedMicroWithoutInstallingCli(): void
    {
        $repoRoot = \dirname(__DIR__, 5);
        $publicConstraint = self::kernelPublicConstraint();

        $root = self::consumer(kernelOnly: true);

        try {
            $script = $root . '/bin/read-micro-installation-plan.php';

            \file_put_contents(
                $script,
                <<<'PHP'
<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Composer\InstalledVersions;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Module\FoundationModule;
use Coretsia\Foundation\Provider\FoundationServiceProvider;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\BootstrapConfigResolver;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\DependencySync\ProjectDependencySync;
use Coretsia\Kernel\Module\ComposerInstalledMetadataProvider;
use Coretsia\Kernel\Module\ComposerManifestReader;
use Coretsia\Kernel\Module\KernelModule;
use Coretsia\Kernel\Module\ModuleResolutionOrchestrator;
use Coretsia\Kernel\Provider\KernelServiceProvider;

$root = dirname(__DIR__);
$plan = ProjectDependencySync::create()->planConfigured($root);

$installedEnabled = null;
$installedExcluded = null;
$installedMetadata = null;

if (InstalledVersions::isInstalled('coretsia/platform-cli')) {
    $foundationRoot = InstalledVersions::getInstallPath(FoundationModule::COMPOSER_PACKAGE);
    $kernelRoot = InstalledVersions::getInstallPath(KernelModule::COMPOSER_PACKAGE);

    $foundationConfig = require $foundationRoot . '/config/foundation.php';
    $kernelConfig = require $kernelRoot . '/config/kernel.php';

    $builder = new ContainerBuilder(
        config: [
            FoundationModule::CONFIG_ROOT => $foundationConfig,
            KernelModule::CONFIG_ROOT => $kernelConfig,
        ],
    );
    $builder->register(
        new FoundationServiceProvider(),
        new KernelServiceProvider(),
    );
    $container = $builder->build();

    $configResolver = $container->get(BootstrapConfigResolver::class);
    $orchestrator = $container->get(ModuleResolutionOrchestrator::class);
    $snapshot = $configResolver->sourceResolver()->resolveApplicationRoot($root, $kernelConfig);
    $manifest = new ComposerManifestReader(
        new ComposerInstalledMetadataProvider(),
    )->read();

    $installedEnabled = [];
    $installedExcluded = [];
    $installedMetadata = [];

    foreach ([AppTarget::Console, AppTarget::Web] as $target) {
        $config = $configResolver->resolve(
            new BootstrapInput(
                applicationRoot: $root,
                appTarget: $target,
            ),
            $kernelConfig,
            $snapshot,
        );
        $runtimePlan = $orchestrator->resolve($config, $manifest)->plan();

        $installedEnabled[$target->value] = array_map(
            static fn (ModuleId $id): string => $id->value(),
            $runtimePlan->enabled(),
        );
        $installedExcluded[$target->value] = array_map(
            static fn (ModuleId $id): string => $id->value(),
            $runtimePlan->excluded(),
        );

        foreach ($runtimePlan->modules() as $moduleId => $entry) {
            $installedMetadata[$moduleId] = [
                'composerName' => $entry->composerName(),
                'requires' => array_map(
                    static fn (ModuleId $id): string => $id->value(),
                    $entry->requires(),
                ),
                'conflicts' => array_map(
                    static fn (ModuleId $id): string => $id->value(),
                    $entry->conflicts(),
                ),
            ];
        }
    }

    ksort($installedMetadata, SORT_STRING);
}

echo json_encode(
    [
        'frameworkInstalled' => InstalledVersions::isInstalled('coretsia/framework'),
        'cliInstalled' => InstalledVersions::isInstalled('coretsia/platform-cli'),
        'loggingInstalled' => InstalledVersions::isInstalled('coretsia/platform-logging'),
        'applications' => $plan->applications(),
        'presets' => $plan->effectivePresetsByTarget(),
        'modules' => $plan->unionModuleIds(),
        'enabledByTarget' => $plan->enabledModuleIdsByTarget(),
        'excludedByTarget' => $plan->excludedModuleIdsByTarget(),
        'requirements' => $plan->desiredRootRequirements(),
        'metadata' => $plan->expectedModuleMetadataById(),
        'installedEnabled' => $installedEnabled,
        'installedExcluded' => $installedExcluded,
        'installedMetadata' => $installedMetadata,
    ],
    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
);
PHP,
            );

            $result = new DependencySyncProcessRunner()->runPhpScript($root, $script, [], 60);
            self::assertSame(0, $result['exitCode'], $result['stderr']);
            self::assertFalse($result['timedOut']);

            $decoded = \json_decode($result['stdout'], true, 512, \JSON_THROW_ON_ERROR);
            self::assertIsArray($decoded);
            self::assertTrue($decoded['frameworkInstalled']);
            self::assertFalse($decoded['cliInstalled']);
            self::assertFalse($decoded['loggingInstalled']);
            self::assertSame(['console', 'web'], $decoded['applications']);
            self::assertSame(
                [
                    'console' => 'micro',
                    'web' => 'micro',
                ],
                $decoded['presets'],
            );
            self::assertSame(
                [
                    'console' => [
                        'core.foundation',
                        'core.kernel',
                        'platform.cli',
                        'platform.errors',
                        'platform.logging',
                        'platform.redaction',
                    ],
                    'web' => [
                        'core.foundation',
                        'core.kernel',
                        'platform.errors',
                        'platform.http',
                        'platform.http-app',
                        'platform.logging',
                        'platform.problem-details',
                        'platform.redaction',
                        'platform.routing',
                    ],
                ],
                $decoded['enabledByTarget'],
            );
            self::assertSame(
                [
                    'console' => [],
                    'web' => [],
                ],
                $decoded['excludedByTarget'],
            );
            self::assertNull($decoded['installedEnabled']);
            self::assertNull($decoded['installedExcluded']);
            self::assertNull($decoded['installedMetadata']);
            self::assertSame(
                [
                    'core.foundation',
                    'core.kernel',
                    'platform.cli',
                    'platform.errors',
                    'platform.http',
                    'platform.http-app',
                    'platform.logging',
                    'platform.problem-details',
                    'platform.redaction',
                    'platform.routing',
                ],
                $decoded['modules'],
            );
            self::assertSame(
                [
                    'coretsia/core-foundation' => $publicConstraint,
                    'coretsia/core-kernel' => $publicConstraint,
                    'coretsia/platform-cli' => $publicConstraint,
                    'coretsia/platform-errors' => $publicConstraint,
                    'coretsia/platform-http' => $publicConstraint,
                    'coretsia/platform-http-app' => $publicConstraint,
                    'coretsia/platform-logging' => $publicConstraint,
                    'coretsia/platform-problem-details' => $publicConstraint,
                    'coretsia/platform-redaction' => $publicConstraint,
                    'coretsia/platform-routing' => $publicConstraint,
                ],
                $decoded['requirements'],
            );
            self::assertFileDoesNotExist($root . '/config/app.php');
            self::assertFileDoesNotExist($root . '/.env');

            $launcher = \file_get_contents($repoRoot . '/packages/applications/skeleton/coretsia');
            $adapter = \file_get_contents($repoRoot . '/packages/applications/skeleton/bin/dependency-sync.php');

            self::assertIsString($launcher);
            self::assertIsString($adapter);
            self::assertSame(\strlen($launcher), \file_put_contents($root . '/coretsia', $launcher));
            self::assertSame(\strlen($adapter), \file_put_contents($root . '/bin/dependency-sync.php', $adapter));

            $runner = new DependencySyncProcessRunner();

            $unavailable = $runner->runPhpScript($root, $root . '/coretsia', ['list'], 60);

            self::assertSame(1, $unavailable['exitCode']);
            self::assertFalse($unavailable['timedOut']);
            self::assertSame('', $unavailable['stdout']);
            self::assertSame(
                "CORETSIA_CLI_BOOTSTRAP_FAILED: autoload-unavailable\n",
                $unavailable['stderr'],
            );

            $preApplyPlan = $runner->runPhpScript($root, $root . '/coretsia', ['plan'], 60);

            self::assertSame(0, $preApplyPlan['exitCode'], $preApplyPlan['stderr']);
            self::assertFalse($preApplyPlan['timedOut']);
            self::assertSame('', $preApplyPlan['stderr']);

            $planResponse = \json_decode($preApplyPlan['stdout'], true, 512, \JSON_THROW_ON_ERROR);

            self::assertSame(1, $planResponse['schemaVersion']);
            self::assertSame('ok', $planResponse['status']);
            self::assertSame('plan', $planResponse['operation']);
            self::assertSame($decoded['applications'], $planResponse['result']['applications']);
            self::assertSame($decoded['presets'], $planResponse['result']['effectivePresetsByTarget']);
            self::assertSame($decoded['modules'], $planResponse['result']['unionModuleIds']);
            self::assertSame(
                $decoded['enabledByTarget'],
                $planResponse['result']['enabledModuleIdsByTarget'],
            );
            self::assertSame(
                $decoded['excludedByTarget'],
                $planResponse['result']['excludedModuleIdsByTarget'],
            );
            self::assertSame($decoded['requirements'], $planResponse['result']['desiredRootRequirements']);

            $applied = $runner->runPhpScript($root, $root . '/coretsia', ['apply'], 300);

            self::assertSame(0, $applied['exitCode'], $applied['stderr']);
            self::assertFalse($applied['timedOut']);

            $applyResponse = \json_decode($applied['stdout'], true, 512, \JSON_THROW_ON_ERROR);

            self::assertSame('ok', $applyResponse['status']);
            self::assertSame('apply', $applyResponse['operation']);
            self::assertTrue($applyResponse['result']['changed']);

            $afterApply = $runner->runPhpScript($root, $script, [], 60);

            self::assertSame(0, $afterApply['exitCode'], $afterApply['stderr']);

            $installed = \json_decode($afterApply['stdout'], true, 512, \JSON_THROW_ON_ERROR);

            self::assertTrue($installed['cliInstalled']);
            self::assertTrue($installed['loggingInstalled']);
            self::assertSame($decoded['modules'], $installed['modules']);
            self::assertSame($decoded['applications'], $installed['applications']);
            self::assertSame($decoded['presets'], $installed['presets']);
            self::assertSame($decoded['requirements'], $installed['requirements']);

            self::assertSame(
                $decoded['enabledByTarget'],
                $installed['installedEnabled'],
            );
            self::assertSame(
                $decoded['excludedByTarget'],
                $installed['installedExcluded'],
            );
            self::assertSame(
                $decoded['metadata'],
                $installed['installedMetadata'],
            );
            self::assertContains(
                'platform.cli',
                $installed['installedEnabled']['console'],
            );
            self::assertNotContains(
                'platform.cli',
                $installed['installedEnabled']['web'],
            );

            $cli = $runner->runPhpScript($root, $root . '/coretsia', ['list', '--format=json'], 60);

            self::assertSame(0, $cli['exitCode'], $cli['stderr']);
            self::assertFalse($cli['timedOut']);

            $cliOutput = \json_decode($cli['stdout'], true, 512, \JSON_THROW_ON_ERROR);

            self::assertSame('coretsia.cli-output@1', $cliOutput['schema']);
        } finally {
            self::remove($root);
        }
    }

    public function testIsolatedComposerInstallProvidesRuntimeMetadataBeforeGraphResolution(): void
    {
        $root = self::consumer();

        try {
            $script = $root . '/bin/read-installed-metadata.php';

            \file_put_contents(
                $script,
                <<<'PHP'
<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Kernel\Module\ComposerInstalledMetadataProvider;
use Coretsia\Kernel\Module\ComposerManifestReader;
use Coretsia\Kernel\Module\ModuleGraphResolver;
use Coretsia\Kernel\Module\ModuleSelection;
use Coretsia\Kernel\Module\TopologicalSorter;

$manifest = new ComposerManifestReader(
    new ComposerInstalledMetadataProvider(),
)->read();

$expected = [
    'core.foundation' => 'coretsia/core-foundation',
    'core.kernel' => 'coretsia/core-kernel',
    'platform.worker' => 'coretsia/platform-worker',
];

$beforeResolve = [];

foreach (
    $expected as $moduleId => $composerName
) {
    $descriptor = $manifest->get($moduleId);

    if (
        $descriptor === null
        || $descriptor->composerName() !== $composerName
    ) {
        exit(2);
    }

    $beforeResolve[$moduleId] = $descriptor->composerName();
}

$plan = new ModuleGraphResolver(
    new TopologicalSorter(),
)->resolve(
    'worker',
    $manifest,
    new ModuleSelection(
        [
            ModuleId::fromString('platform.worker'),
        ],
        [],
    ),
);

$enabled = array_map(
    static fn (ModuleId $moduleId): string =>
        $moduleId->value(),
    $plan->enabled(),
);

sort($enabled, SORT_STRING);

echo json_encode(
    [
        'beforeResolve' => $beforeResolve,
        'enabled' => $enabled,
    ],
    JSON_THROW_ON_ERROR
    | JSON_UNESCAPED_SLASHES,
);
PHP,
            );

            $result = new DependencySyncProcessRunner()
                ->runPhpScript(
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

            self::assertSame(
                [
                    'core.foundation' => 'coretsia/core-foundation',
                    'core.kernel' => 'coretsia/core-kernel',
                    'platform.worker' => 'coretsia/platform-worker',
                ],
                $decoded['beforeResolve'] ?? null,
            );

            self::assertSame(
                [
                    'core.foundation',
                    'core.kernel',
                    'platform.worker',
                ],
                $decoded['enabled'] ?? null,
            );
        } finally {
            self::remove($root);
        }
    }

    private static function consumer(bool $kernelOnly = false): string
    {
        self::requireComposer();

        $root = \sys_get_temp_dir()
            . '/coretsia-real-metadata-'
            . \bin2hex(\random_bytes(8));

        $repoRoot = \dirname(__DIR__, 5);
        $repositoryRoot = $root . '/repository';

        \mkdir($repositoryRoot, 0777, true);
        \mkdir($root . '/bin', 0777, true);

        $publicConstraint = self::kernelPublicConstraint();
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
                    $kernelOnly ? 'coretsia/framework' : 'coretsia/platform-worker',
                    $repoRoot . ($kernelOnly ? '/packages/framework' : '/packages/platform/worker'),
                    $releaseVersion,
                ],
                ...($kernelOnly ? [
                    ['coretsia/platform-cli', $repoRoot . '/packages/platform/cli', $releaseVersion],
                    ['coretsia/platform-errors', $repoRoot . '/packages/platform/errors', $releaseVersion],
                    ['coretsia/platform-http', $repoRoot . '/packages/platform/http', $releaseVersion],
                    ['coretsia/platform-http-app', $repoRoot . '/packages/platform/http-app', $releaseVersion],
                    ['coretsia/platform-logging', $repoRoot . '/packages/platform/logging', $releaseVersion],
                    [
                        'coretsia/platform-problem-details',
                        $repoRoot . '/packages/platform/problem-details',
                        $releaseVersion,
                    ],
                    ['coretsia/platform-redaction', $repoRoot . '/packages/platform/redaction', $releaseVersion],
                    ['coretsia/platform-routing', $repoRoot . '/packages/platform/routing', $releaseVersion],
                ] : []),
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
                    'name' => 'coretsia/test-real-metadata',
                    'type' => 'project',
                    'minimum-stability' => 'stable',
                    'prefer-stable' => true,
                    'repositories' => $repositories,
                    'require' => [
                        'php' => '^8.4',
                        ($kernelOnly ? 'coretsia/framework' : 'coretsia/platform-worker') => $publicConstraint,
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
        self::assertFileExists($root . '/vendor/composer/installed.json');

        return $root;
    }

    private static function kernelPublicConstraint(): string
    {
        $repoRoot = \dirname(__DIR__, 5);
        $kernelManifest = \json_decode(
            (string) \file_get_contents($repoRoot . '/packages/core/kernel/composer.json'),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($kernelManifest);

        $publicConstraint = $kernelManifest['require']['coretsia/core-contracts'] ?? null;
        self::assertIsString($publicConstraint);
        self::assertMatchesRegularExpression(
            '/\A\^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.0\z/D',
            $publicConstraint,
        );

        return $publicConstraint;
    }

    /** @return array<string, mixed> */
    private static function copyPackageRepository(
        string $repositoryRoot,
        string $name,
        string $source,
        string $version,
    ): array {
        $destination = $repositoryRoot . '/' . \str_replace('/', '-', $name);

        self::copyTree($source, $destination);

        return [
            'type' => 'path',
            'url' => \str_replace('\\', '/', $destination),
            'options' => [
                'symlink' => false,
                'versions' => [
                    $name => $version,
                ],
            ],
        ];
    }

    private static function copyTree(
        string $source,
        string $destination,
    ): void {
        self::assertDirectoryExists($source);

        \mkdir($destination, 0777, true);

        $iterator =
            new \RecursiveIteratorIterator(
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

            \copy($item->getPathname(), $target);
        }
    }

    private static function requireComposer(): void
    {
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
                'Bare Composer executable timed out during real metadata acceptance probe.',
            );
            self::assertSame(
                0,
                $result['exitCode'],
                $result['stdout'] . $result['stderr'],
            );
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
