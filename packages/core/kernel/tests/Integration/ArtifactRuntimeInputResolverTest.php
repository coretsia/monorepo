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

use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Provider\FoundationServiceProvider;
use Coretsia\Kernel\Artifacts\Paths\ArtifactPathResolver;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\ArtifactRuntimeBooter;
use Coretsia\Kernel\Boot\ArtifactRuntimeInput;
use Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver;
use Coretsia\Kernel\Boot\BootstrapEnvSourcePolicy;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\Boot\Exception\ArtifactRuntimeBootException;
use Coretsia\Kernel\Boot\Exception\BootstrapException;
use Coretsia\Kernel\Config\Source\ConfigSourceSet;
use Coretsia\Kernel\Container\RuntimeContainerSeedIds;
use Coretsia\Kernel\Ops\KernelOpsHostSeedConfigLoader;
use Coretsia\Kernel\Provider\KernelServiceFactory;
use Coretsia\Kernel\Provider\KernelServiceProvider;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Kernel\Tests\Fixtures\ContainerDefinitionProviderFixture;
use Coretsia\Kernel\Tests\Support\FilesystemLinkTestSupport;
use PHPUnit\Framework\TestCase;

final class ArtifactRuntimeInputResolverTest extends TestCase
{
    private string $root;
    private string $applicationRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = ArtifactPipelineTestSupport::temporaryRoot('configured-runtime-input');
        $this->applicationRoot = \str_replace('\\', '/', $this->root . '/app');
        self::assertTrue(\mkdir($this->applicationRoot));
    }

    protected function tearDown(): void
    {
        ArtifactPipelineTestSupport::removeTree($this->root);
        parent::tearDown();
    }

    public function testResolvesDefaultAndConfiguredRootsForEveryExplicitTargetWithoutArtifacts(): void
    {
        $resolver = new ArtifactRuntimeInputResolver();
        $kernelConfig = self::kernelConfig();
        $default = $kernelConfig['boot']['default_artifacts_cache_dir'];

        self::assertSame('var/cache', $default);
        self::assertFileDoesNotExist($this->applicationRoot . '/config/app.php');
        self::assertFileDoesNotExist($this->applicationRoot . '/.env');
        $before = self::tree($this->applicationRoot);

        foreach (AppTarget::cases() as $target) {
            $this->assertResolvedRoot(
                $resolver,
                new BootstrapInput($this->applicationRoot, $target),
                $default,
                $kernelConfig,
            );
        }

        self::assertSame($before, self::tree($this->applicationRoot));
        self::assertIsInt(\file_put_contents($this->applicationRoot . '/.env', ''));
        $before = self::tree($this->applicationRoot);

        foreach (AppTarget::cases() as $target) {
            $this->assertResolvedRoot(
                $resolver,
                new BootstrapInput($this->applicationRoot, $target),
                $default,
                $kernelConfig,
            );
        }

        self::assertSame($before, self::tree($this->applicationRoot));
        ArtifactPipelineTestSupport::writePhpReturn($this->applicationRoot . '/config/app.php', [
            'activeTargets' => ['console'],
            'artifactsCacheDir' => 'var/configured-cache',
        ]);
        $before = self::tree($this->applicationRoot);

        foreach (AppTarget::cases() as $target) {
            $this->assertResolvedRoot($resolver, $this->input($target), 'var/configured-cache', $kernelConfig);
        }

        self::assertSame($before, self::tree($this->applicationRoot));
        self::assertDirectoryDoesNotExist($this->applicationRoot . '/var');
    }

    public function testConsumesPackageSeedDefaultsOnEveryInvocation(): void
    {
        $path = $this->root . '/package-seed/config/kernel.php';

        self::assertTrue(\mkdir(\dirname($path), 0777, true));
        self::assertIsInt(
            \file_put_contents(
                $path,
                "<?php\n\ndeclare(strict_types=1);\n\n\$config = "
                . \var_export(self::kernelConfig(), true)
                . ";\n"
                . <<<'PHP_SOURCE'
$GLOBALS['configuredRuntimeSeedReads'] = ($GLOBALS['configuredRuntimeSeedReads'] ?? 0) + 1;
$config['boot']['default_artifacts_cache_dir'] = 'var/package-cache-' . $GLOBALS['configuredRuntimeSeedReads'];
return $config;
PHP_SOURCE
                . "\n",
            ),
        );

        $this->writeSource(
            'config/app.php',
            'return $GLOBALS["configuredRuntimeApplicationOverrides"] ?? [];',
        );

        $before = self::tree($this->applicationRoot);

        $this->runIsolated('package-defaults', 'default', 'coretsia/core-kernel');

        self::assertSame($before, self::tree($this->applicationRoot));
        self::assertDirectoryDoesNotExist($this->applicationRoot . '/var');
    }

    public function testAppliesCanonicalDotenvSystemAndExplicitInputPrecedence(): void
    {
        $resolver = new ArtifactRuntimeInputResolver();
        $kernelConfig = self::kernelConfig();
        ArtifactPipelineTestSupport::writePhpReturn($this->applicationRoot . '/config/app.php', [
            'appEnv' => 'local',
            'artifactsCacheDir' => 'var/application-cache',
        ]);
        self::assertIsInt(
            \file_put_contents(
                $this->applicationRoot . '/.env',
                "CORETSIA_BOOT_ARTIFACTS_CACHE_DIR=var/dotenv-cache\n",
            ),
        );
        self::assertIsInt(
            \file_put_contents(
                $this->applicationRoot . '/.env.local',
                "CORETSIA_BOOT_ARTIFACTS_CACHE_DIR=var/local-cache\n",
            ),
        );
        $name = 'CORETSIA_BOOT_ARTIFACTS_CACHE_DIR';
        $previousEnv = $_ENV;
        $previousServer = $_SERVER;
        $previousSystem = [];
        $names = \array_unique([
            ...\array_keys(\getenv()),
            ...\array_keys($_ENV),
            ...\array_keys($_SERVER),
            $name,
        ]);

        try {
            foreach ($names as $candidate) {
                if (!\is_string($candidate) || !\str_starts_with($candidate, 'CORETSIA_BOOT_')) {
                    continue;
                }

                $previousSystem[$candidate] = \getenv($candidate);
                self::assertTrue(\putenv($candidate));
                unset($_ENV[$candidate], $_SERVER[$candidate]);
            }
            self::assertTrue(\putenv($name . '=var/system-cache'));
            $_ENV[$name] = 'var/system-cache';
            $_SERVER[$name] = 'var/system-cache';
            $before = self::tree($this->applicationRoot);
            $this->assertResolvedRoot($resolver, $this->input(AppTarget::Api), 'var/local-cache', $kernelConfig);
            $this->assertResolvedRoot(
                $resolver,
                new BootstrapInput(
                    applicationRoot: $this->applicationRoot,
                    appTarget: AppTarget::Api,
                    envSourcePolicy: BootstrapEnvSourcePolicy::AllowSystem,
                ),
                'var/system-cache',
                $kernelConfig,
            );

            foreach (BootstrapEnvSourcePolicy::cases() as $policy) {
                $this->assertResolvedRoot(
                    $resolver,
                    new BootstrapInput(
                        applicationRoot: $this->applicationRoot,
                        appTarget: AppTarget::Api,
                        envSourcePolicy: $policy,
                        artifactsCacheDir: 'var/explicit-cache',
                    ),
                    'var/explicit-cache',
                    $kernelConfig,
                );
            }

            self::assertSame($before, self::tree($this->applicationRoot));
            self::assertTrue(\unlink($this->applicationRoot . '/.env.local'));
            $this->assertResolvedRoot($resolver, $this->input(AppTarget::Api), 'var/dotenv-cache', $kernelConfig);
            self::assertTrue(\unlink($this->applicationRoot . '/.env'));
            $this->assertResolvedRoot($resolver, $this->input(AppTarget::Api), 'var/application-cache', $kernelConfig);
        } finally {
            foreach ($previousSystem as $candidate => $value) {
                \putenv($value === false ? $candidate : $candidate . '=' . $value);
            }
            $_ENV = $previousEnv;
            $_SERVER = $previousServer;
        }

        self::assertDirectoryDoesNotExist($this->applicationRoot . '/var');
    }

    public function testResolvesEachInvocationOnceWithoutDiscoveryOrRuntimeComposition(): void
    {
        $this->writeSource(
            'config/app.php',
            <<<'PHP_SOURCE'
$GLOBALS['configuredRuntimeInputReads'] = ($GLOBALS['configuredRuntimeInputReads'] ?? 0) + 1;
return [
    'activeTargets' => ['console'],
    'preset' => 'fixture-only',
    'artifactsCacheDir' => 'var/cache-' . $GLOBALS['configuredRuntimeInputReads'],
];
PHP_SOURCE,
        );

        foreach (
            [
                'config/modes/fixture-only.php',
                'config/roots.php',
                'apps/web/config/roots.php',
                'apps/providers.php',
            ] as $path
        ) {
            $this->writeSource(
                $path,
                '$GLOBALS["configuredRuntimeUnexpectedSources"][] = __FILE__; '
                . 'throw new \\LogicException("unexpected-source-evaluation");',
            );
        }

        $before = self::tree($this->applicationRoot);
        $this->runIsolated('once');
        self::assertSame($before, self::tree($this->applicationRoot));
        self::assertDirectoryDoesNotExist($this->applicationRoot . '/var');
    }

    public function testPreservesCanonicalRejectionOfInvalidPhaseAInputs(): void
    {
        $resolver = new ArtifactRuntimeInputResolver();

        foreach (
            [
                ['artifactsCacheDir' => '../outside'],
                ['artifactsCacheDir' => 42],
                ['artifactsCacheDir' => '/absolute'],
                ['activeTargets' => ['not-a-target']],
                ['debug' => 'not-a-boolean'],
                ['moduleOverrides' => ['web' => ['include' => ['core.kernel'], 'exclude' => ['core.kernel']]]],
            ] as $overrides
        ) {
            ArtifactPipelineTestSupport::writePhpReturn($this->applicationRoot . '/config/app.php', $overrides);
            $before = self::tree($this->applicationRoot);
            self::assertBootstrapFailure(
                fn () => $resolver->resolve(new BootstrapInput($this->applicationRoot, AppTarget::Web)),
                BootstrapException::REASON_OVERRIDES_INVALID,
            );
            self::assertSame($before, self::tree($this->applicationRoot));
        }

        ArtifactPipelineTestSupport::writePhpReturn($this->applicationRoot . '/config/app.php', []);
        self::assertIsInt(
            \file_put_contents(
                $this->applicationRoot . '/.env',
                "CORETSIA_BOOT_ARTIFACTS_CACHE_DIR=../outside\n",
            ),
        );
        self::assertBootstrapFailure(
            fn () => $resolver->resolve($this->input(AppTarget::Web)),
            BootstrapException::REASON_OVERRIDES_INVALID,
        );
        self::assertTrue(\unlink($this->applicationRoot . '/.env'));
        self::assertBootstrapFailure(
            fn () => $resolver->resolve(
                new BootstrapInput(
                    applicationRoot: $this->applicationRoot,
                    appTarget: AppTarget::Web,
                    artifactsCacheDir: '../outside',
                ),
            ),
            BootstrapException::REASON_ARTIFACTS_CACHE_DIR_INVALID,
        );
        self::assertDirectoryDoesNotExist($this->applicationRoot . '/var');
    }

    public function testSeparatesPackageSeedAndApplicationConfigurationFailuresAndRestoresCallerHandlers(): void
    {
        foreach (
            [
                'output' => 'echo "private-config-output"; return [];',
                'disabled-handler-warning' => '\\restore_error_handler(); '
                    . '\\file_get_contents(__DIR__ . "/private-missing-config-file"); return [];',
                'changed-handler' => '\\set_error_handler(static fn (): bool => true); '
                    . 'throw new \\RuntimeException("private-config-exception");',
            ] as $case => $source
        ) {
            $this->writeSource('config/app.php', $source);
            foreach (['stacked', 'default'] as $handler) {
                $this->runIsolated('application-failure', $handler);
            }
            self::assertTrue(\unlink($this->applicationRoot . '/config/app.php'));

            foreach (['core-foundation' => 'foundation', 'core-kernel' => 'kernel'] as $package => $config) {
                $path = $this->root . '/package-seed/config/' . $config . '.php';
                if (!\is_dir(\dirname($path))) {
                    self::assertTrue(\mkdir(\dirname($path), 0777, true));
                }
                self::assertIsInt(\file_put_contents($path, "<?php\n\ndeclare(strict_types=1);\n\n" . $source . "\n"));
                foreach (['stacked', 'default'] as $handler) {
                    $this->runIsolated('package-failure', $handler, 'coretsia/' . $package);
                }
                self::assertTrue(\unlink($path), $case);
            }
        }

        self::assertDirectoryDoesNotExist($this->applicationRoot . '/var');
    }

    public function testRestrictedAndDanglingSourcesFailClosedWithoutDiagnostics(): void
    {
        ArtifactPipelineTestSupport::writePhpReturn($this->applicationRoot . '/config/app.php', []);
        self::assertIsInt(\file_put_contents($this->applicationRoot . '/.env', ''));
        self::assertTrue(\mkdir($this->root . '/allowed'));
        $before = self::tree($this->applicationRoot);

        foreach (['restricted-config', 'restricted-dotenv'] as $mode) {
            foreach (['stacked', 'default'] as $handler) {
                $this->runIsolated($mode, $handler);
            }
        }

        self::assertSame($before, self::tree($this->applicationRoot));
        self::assertTrue(\unlink($this->applicationRoot . '/.env'));
        $target = $this->root . '/dotenv-target';
        self::assertIsInt(\file_put_contents($target, ''));
        FilesystemLinkTestSupport::symlink($target, $this->applicationRoot . '/.env');
        self::assertTrue(\unlink($target));
        self::assertTrue(\is_link($this->applicationRoot . '/.env'));
        self::assertFileDoesNotExist($target);
        $before = self::tree($this->applicationRoot);
        $this->runIsolated('dangling-dotenv');
        self::assertSame($before, self::tree($this->applicationRoot));
        self::assertDirectoryDoesNotExist($this->applicationRoot . '/var');
    }

    public function testPreparationAndArtifactOnlyBootUseTheConfiguredRootWithoutFallback(): void
    {
        $resolver = new ArtifactRuntimeInputResolver();
        $input = $this->input(AppTarget::Web);
        $default = $resolver->resolve($input);
        $defaultGeneration = $this->publishGeneration($input, 'default-generation');
        self::assertFileExists($default->artifactRoot() . '/current');
        self::assertFileExists($default->artifactRoot() . '/generation.lock');

        ArtifactPipelineTestSupport::writePhpReturn($this->applicationRoot . '/config/app.php', [
            'artifactsCacheDir' => 'var/custom-cache',
        ]);
        $before = self::tree($this->applicationRoot);
        $custom = $resolver->resolve($input);
        self::assertSame($this->applicationRoot . '/var/custom-cache/web', $custom->artifactRoot());
        self::assertSame($before, self::tree($this->applicationRoot));
        self::assertDirectoryDoesNotExist($custom->artifactRoot());

        try {
            new ArtifactRuntimeBooter()->boot($custom);
            self::fail('Missing configured generation must not fall back to the default generation.');
        } catch (ArtifactRuntimeBootException $exception) {
            self::assertSame(ArtifactRuntimeBootException::ERROR_CODE, $exception->errorCode());
            self::assertSame(ArtifactRuntimeBootException::REASON_GENERATION_INVALID, $exception->reason());
        }

        $customGeneration = $this->publishGeneration($input, 'custom-generation');
        self::assertNotSame($defaultGeneration, $customGeneration);
        self::assertSame($defaultGeneration . "\n", \file_get_contents($default->artifactRoot() . '/current'));
        self::assertSame($customGeneration . "\n", \file_get_contents($custom->artifactRoot() . '/current'));
        $before = self::tree($this->applicationRoot);
        self::assertSame($custom->artifactRoot(), $resolver->resolve($input)->artifactRoot());
        self::assertSame($before, self::tree($this->applicationRoot));
        $this->assertBootedGeneration($custom, 'custom-generation');
        $this->assertBootedGeneration($default, 'default-generation');

        foreach (['config/app.php', 'config/roots.php', 'apps/providers.php'] as $path) {
            $this->writeSource(
                $path,
                '$GLOBALS["artifactOnlyUnexpectedSources"][] = __FILE__; '
                . 'throw new \\LogicException("artifact-only-source-read");',
            );
        }
        self::assertIsInt(
            \file_put_contents(
                $this->applicationRoot . '/.env',
                "CORETSIA_BOOT_ARTIFACTS_CACHE_DIR=../invalid\n",
            ),
        );
        $GLOBALS['artifactOnlyUnexpectedSources'] = [];

        try {
            self::assertBootstrapFailure(
                fn () => $resolver->resolve($input),
                BootstrapException::REASON_OVERRIDES_INVALID,
            );
            self::assertCount(1, $GLOBALS['artifactOnlyUnexpectedSources']);

            $GLOBALS['artifactOnlyUnexpectedSources'] = [];

            $this->assertBootedGeneration(
                new ArtifactRuntimeInput($this->applicationRoot, $custom->artifactRoot()),
                'custom-generation',
            );
            self::assertSame([], $GLOBALS['artifactOnlyUnexpectedSources']);

            $this->assertBootedGeneration(
                new ArtifactRuntimeInput($this->applicationRoot, $default->artifactRoot()),
                'default-generation',
            );
            self::assertSame([], $GLOBALS['artifactOnlyUnexpectedSources']);
        } finally {
            unset($GLOBALS['artifactOnlyUnexpectedSources']);
        }
    }

    private function publishGeneration(BootstrapInput $input, string $marker): string
    {
        $seedConfig = new KernelOpsHostSeedConfigLoader(
            installPathResolver: KernelServiceFactory::composerPackageInstallPathResolver(),
        )->load();
        $kernelConfig = $seedConfig['kernel'];
        $bootstrapResolver = KernelServiceFactory::standaloneBootstrapConfigResolver();
        $snapshot = $bootstrapResolver->sourceResolver()->resolve($input, $kernelConfig);
        $bootstrapConfig = $bootstrapResolver->resolve($input, $kernelConfig, $snapshot);
        $artifactRoot = new ArtifactPathResolver()->artifactRoot($bootstrapConfig);
        self::assertSame($artifactRoot, new ArtifactRuntimeInputResolver()->resolve($input)->artifactRoot());
        ArtifactPipelineTestSupport::writeRootConfig(
            $this->applicationRoot,
            \array_replace_recursive($seedConfig, ArtifactPipelineTestSupport::defaultConfig($marker)),
        );

        $result = ArtifactPipelineTestSupport::artifactCompiler($this)->compile(
            bootstrapConfig: $bootstrapConfig,
            moduleResolution: ArtifactPipelineTestSupport::moduleResolution([
                FoundationServiceProvider::class,
                KernelServiceProvider::class,
                ContainerDefinitionProviderFixture::class,
            ]),
            env: $snapshot->envRepository(),
            kernelConfig: $kernelConfig,
            configSources: ConfigSourceSet::empty(),
        );
        self::assertFileExists($artifactRoot . '/current');
        $generation = ArtifactPipelineTestSupport::currentGeneration(
            applicationRoot: $this->applicationRoot,
            artifactsCacheDir: $bootstrapConfig->artifactsCacheDir(),
        );
        self::assertSame($result['generationId'], $generation->generationId()->value());
        $envelope = ArtifactPipelineTestSupport::readArtifactEnvelope($generation->containerPath());
        self::assertArrayNotHasKey(ArtifactRuntimeInputResolver::class, $envelope['payload']['services']);
        self::assertArrayNotHasKey(ArtifactRuntimeInputResolver::class, $envelope['payload']['aliases']);
        self::assertStringNotContainsString(ArtifactRuntimeInputResolver::class, \serialize($envelope['payload']));

        return $result['generationId'];
    }

    private function assertBootedGeneration(ArtifactRuntimeInput $input, string $marker): void
    {
        $container = new ArtifactRuntimeBooter()->boot($input);
        self::assertInstanceOf(Container::class, $container);
        $paths = $container->get(RuntimePathContext::class);
        self::assertInstanceOf(RuntimePathContext::class, $paths);
        self::assertSame($input->applicationRoot(), $paths->applicationRoot());
        self::assertSame($input->artifactRoot(), $paths->artifactRoot());
        $repository = $container->get(ConfigRepositoryInterface::class);
        self::assertInstanceOf(ConfigRepositoryInterface::class, $repository);
        self::assertSame($marker, $repository->get('custom.feature.value'));
        self::assertNotContains(ArtifactRuntimeInputResolver::class, RuntimeContainerSeedIds::all());
        self::assertNotContains(ArtifactRuntimeInputResolver::class, $container->serviceIds());
    }

    /** @param array<string, mixed> $kernelConfig */
    private function assertResolvedRoot(
        ArtifactRuntimeInputResolver $resolver,
        BootstrapInput $input,
        string $cacheDir,
        array $kernelConfig,
    ): void {
        $resolved = $resolver->resolve($input);
        self::assertInstanceOf(ArtifactRuntimeInput::class, $resolved);
        self::assertSame($this->applicationRoot, $resolved->applicationRoot());
        self::assertSame(
            $this->applicationRoot . '/' . $cacheDir . '/' . $input->appTarget()->value,
            $resolved->artifactRoot(),
        );
        $bootstrapConfig = KernelServiceFactory::standaloneBootstrapConfigResolver()->resolve($input, $kernelConfig);
        self::assertSame($cacheDir, $bootstrapConfig->artifactsCacheDir());
        self::assertSame($input->appTarget(), $bootstrapConfig->appTarget());
        self::assertSame(new ArtifactPathResolver()->artifactRoot($bootstrapConfig), $resolved->artifactRoot());
        self::assertDirectoryDoesNotExist($resolved->artifactRoot());
    }

    private function input(AppTarget $target): BootstrapInput
    {
        return new BootstrapInput(
            applicationRoot: $this->applicationRoot,
            appTarget: $target,
            envSourcePolicy: BootstrapEnvSourcePolicy::StrictDotenv,
        );
    }

    /** @return array<string, mixed> */
    private static function kernelConfig(): array
    {
        return new KernelOpsHostSeedConfigLoader(
            installPathResolver: KernelServiceFactory::composerPackageInstallPathResolver(),
        )->load()['kernel'];
    }

    private static function assertBootstrapFailure(callable $operation, string $reason): void
    {
        try {
            $operation();
            self::fail('Expected Bootstrap Phase A rejection.');
        } catch (BootstrapException $exception) {
            self::assertSame(BootstrapException::ERROR_CODE, $exception->errorCode());
            self::assertSame($reason, $exception->reason());
            self::assertSame(BootstrapException::ERROR_CODE . ': ' . $reason, $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }

    private function writeSource(string $relativePath, string $source): void
    {
        $path = $this->applicationRoot . '/' . $relativePath;
        if (!\is_dir(\dirname($path))) {
            self::assertTrue(\mkdir(\dirname($path), 0777, true));
        }
        self::assertIsInt(\file_put_contents($path, "<?php\n\ndeclare(strict_types=1);\n\n" . $source . "\n"));
    }

    /** @return array<string, mixed> */
    private static function tree(string $root): array
    {
        $entries = \scandir($root);
        self::assertIsArray($entries);
        $tree = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $root . '/' . $entry;
            \clearstatcache(true, $path);
            if (\is_link($path)) {
                $tree[$entry] = ['link', \readlink($path)];
            } elseif (\is_dir($path)) {
                $tree[$entry] = ['directory', self::tree($path)];
            } else {
                $bytes = \file_get_contents($path);
                self::assertIsString($bytes);
                $tree[$entry] = ['file', $bytes];
            }
        }

        return $tree;
    }

    private function runIsolated(string $mode, string $handler = 'stacked', string $package = 'none'): void
    {
        $repoRoot = \dirname(__DIR__, 5);
        $autoload = $repoRoot . '/vendor/autoload.php';
        self::assertFileExists($autoload);
        $script = $this->root . '/scenario.php';
        self::assertIsInt(
            \file_put_contents(
                $script,
                <<<'PHP_CHILD'
<?php

declare(strict_types=1);

require $argv[1];
require_once $argv[2];

\Coretsia\Kernel\Tests\Integration\ArtifactRuntimeInputResolverTest::exerciseIsolated(
    $argv[3], $argv[4], $argv[5], $argv[6], $argv[7],
);
\fwrite(STDOUT, "configured-runtime-input-ok\n");
PHP_CHILD,
            ),
        );
        $stdout = $this->root . '/stdout.txt';
        $stderr = $this->root . '/stderr.txt';
        $process = \proc_open(
            [
                \PHP_BINARY,
                '-d',
                'display_errors=stderr',
                '-d',
                'log_errors=1',
                '-d',
                'error_log=',
                '-d',
                'error_reporting=-1',
                $script,
                $autoload,
                __FILE__,
                $this->applicationRoot,
                $repoRoot,
                $mode,
                $handler,
                $package,
            ],
            [0 => ['pipe', 'r'], 1 => ['file', $stdout, 'w'], 2 => ['file', $stderr, 'w']],
            $pipes,
            $this->root,
            null,
            ['bypass_shell' => true],
        );
        self::assertIsResource($process);
        \fclose($pipes[0]);
        try {
            $deadline = \hrtime(true) + 15_000_000_000;
            do {
                $status = \proc_get_status($process);
                if (!$status['running']) {
                    break;
                }
                \usleep(10_000);
            } while (\hrtime(true) < $deadline);

            self::assertFalse($status['running'], 'Configured runtime input subprocess timed out: ' . $mode);
            $exitCode = $status['exitcode'];
        } finally {
            if (\proc_get_status($process)['running']) {
                \proc_terminate($process, 9);
            }
            \proc_close($process);
        }
        $diagnostics = (string) \file_get_contents($stderr);
        $output = (string) \file_get_contents($stdout);
        self::assertSame(0, $exitCode, $mode . ': ' . $diagnostics . $output);
        self::assertSame('', $diagnostics, $mode);
        self::assertSame("configured-runtime-input-ok\n", $output, $mode);
    }

    public static function exerciseIsolated(
        string $applicationRoot,
        string $repoRoot,
        string $mode,
        string $handler,
        string $package,
    ): void {
        $resolver = new ArtifactRuntimeInputResolver();
        $input = new BootstrapInput(
            applicationRoot: $applicationRoot,
            appTarget: AppTarget::Web,
            envSourcePolicy: BootstrapEnvSourcePolicy::StrictDotenv,
        );

        if ($mode === 'once') {
            $forbidden = [
                'Coretsia\\Kernel\\Module\\ComposerManifestReader',
                'Coretsia\\Kernel\\Module\\ComposerInstalledMetadataProvider',
                'Coretsia\\Kernel\\Module\\ModuleResolutionOrchestrator',
                'Coretsia\\Kernel\\Module\\ModePresetLoaderFactory',
                'Coretsia\\Kernel\\Module\\FilesystemModePresetLoader',
                'Coretsia\\Kernel\\Module\\ModulePlanResolver',
                'Coretsia\\Kernel\\Module\\ModuleGraphResolver',
                'Coretsia\\Kernel\\Config\\ConfigKernel',
                'Coretsia\\Kernel\\Container\\Provider\\ContainerProviderPlanResolver',
                'Coretsia\\Kernel\\Ops\\KernelOpsHostBooter',
                'Coretsia\\Kernel\\Ops\\KernelOpsFacade',
                'Coretsia\\Kernel\\Container\\RuntimeContainerGraphCompiler',
                'Coretsia\\Kernel\\Boot\\ArtifactRuntimeSeedFactory',
                'Coretsia\\Foundation\\Container\\ContainerBuilder',
                'Coretsia\\Kernel\\Artifacts\\Compiler\\ArtifactCompiler',
                'Coretsia\\Kernel\\Artifacts\\Generation\\ArtifactGenerationLocator',
                'Coretsia\\Kernel\\Container\\CompiledContainerFactory',
                Container::class,
                ArtifactRuntimeBooter::class,
            ];
            foreach ($forbidden as $class) {
                self::assertFalse(\class_exists($class, false), $class);
            }
            $attempts = [];

            $guard = static function (string $class) use ($forbidden, &$attempts): void {
                if (\in_array($class, $forbidden, true)) {
                    $attempts[] = $class;

                    throw new \LogicException('Unexpected pre-runtime dependency: ' . $class);
                }
            };
            \spl_autoload_register($guard, true, true);
            try {
                for ($index = 1; $index <= 2; ++$index) {
                    $resolved = $resolver->resolve($input);
                    self::assertSame($index, $GLOBALS['configuredRuntimeInputReads'] ?? null);
                    self::assertSame($applicationRoot . '/var/cache-' . $index . '/web', $resolved->artifactRoot());
                }
                self::assertSame([], $attempts);
                self::assertSame([], $GLOBALS['configuredRuntimeUnexpectedSources'] ?? []);

                foreach ($forbidden as $class) {
                    self::assertFalse(\class_exists($class, false), $class);
                }
            } finally {
                \spl_autoload_unregister($guard);

                unset(
                    $GLOBALS['configuredRuntimeInputReads'],
                    $GLOBALS['configuredRuntimeUnexpectedSources'],
                );
            }

            return;
        }

        if ($mode === 'package-failure' || $mode === 'package-defaults') {
            $installedPath = $repoRoot . '/vendor/composer/installed.php';

            self::assertFileExists($installedPath);

            $installed = require $installedPath;

            self::assertIsArray($installed);
            self::assertArrayHasKey('versions', $installed);
            self::assertArrayHasKey($package, $installed['versions']);

            $packagePath = \dirname($applicationRoot) . '/package-seed';
            $installed['versions'][$package]['install_path'] = $packagePath;

            // Preserve class autoloading without discovering real vendor metadata.
            foreach (ClassLoader::getRegisteredLoaders() as $loader) {
                $loader->unregister();

                self::assertTrue(
                    \spl_autoload_register([$loader, 'loadClass']),
                );
            }

            self::assertSame([], ClassLoader::getRegisteredLoaders());

            InstalledVersions::reload($installed);

            self::assertSame([$installed], InstalledVersions::getAllRawData());
            self::assertSame($packagePath, InstalledVersions::getInstallPath($package));
        }

        if ($mode === 'package-defaults') {
            for ($index = 1; $index <= 2; ++$index) {
                $resolved = $resolver->resolve($input);

                self::assertSame(
                    $index,
                    $GLOBALS['configuredRuntimeSeedReads'] ?? null,
                );
                self::assertSame(
                    $applicationRoot . '/var/package-cache-' . $index . '/web',
                    $resolved->artifactRoot(),
                );
            }

            $GLOBALS['configuredRuntimeApplicationOverrides'] = [
                'artifactsCacheDir' => 'var/application-cache',
            ];

            $resolved = $resolver->resolve($input);

            self::assertSame(
                3,
                $GLOBALS['configuredRuntimeSeedReads'] ?? null,
            );
            self::assertSame(
                $applicationRoot . '/var/application-cache/web',
                $resolved->artifactRoot(),
            );

            return;
        }

        if ($mode === 'restricted-config' || $mode === 'restricted-dotenv') {
            $allowed = [$repoRoot, \dirname($applicationRoot) . '/allowed'];
            $restricted = $applicationRoot . '/config/app.php';
            if ($mode === 'restricted-dotenv') {
                $allowed[] = $applicationRoot . '/config';
                $restricted = $applicationRoot . '/.env';
            }
            self::assertFileExists($restricted);
            self::assertNotFalse(\ini_set('open_basedir', \implode(\PATH_SEPARATOR, $allowed)));
            $warnings = 0;
            \set_error_handler(static function () use (&$warnings): bool {
                ++$warnings;
                return true;
            });
            try {
                \clearstatcache(true);
                self::assertFalse(\file_exists($restricted));
            } finally {
                \restore_error_handler();
            }
            self::assertGreaterThan(0, $warnings);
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
        $reporting = E_ALL & ~E_USER_DEPRECATED;
        \error_reporting($reporting);
        if ($handler === 'stacked') {
            \set_error_handler($lower, E_USER_WARNING);
            \set_error_handler($upper, E_USER_NOTICE);
        }
        $currentHandler = static function (): ?callable {
            $current = \set_error_handler(static fn (): bool => true);
            \restore_error_handler();
            return $current;
        };
        $initialLevel = \ob_get_level();
        \ob_start();
        echo 'caller-owned-content';

        if ($mode === 'package-failure') {
            try {
                $resolver->resolve($input);
                self::fail('Expected package seed configuration rejection.');
            } catch (\RuntimeException $exception) {
                self::assertSame(\RuntimeException::class, $exception::class);
                self::assertSame('kernel-ops-host-seed-config-load-failed', $exception->getMessage());
                self::assertNull($exception->getPrevious());
            }
        } else {
            self::assertBootstrapFailure(
                static fn () => $resolver->resolve($input),
                match ($mode) {
                    'application-failure', 'restricted-config' => BootstrapException::REASON_OVERRIDES_INVALID,
                    'restricted-dotenv', 'dangling-dotenv' => BootstrapException::REASON_DOTENV_LOAD_FAILED,
                    default => throw new \LogicException('Unknown isolated scenario.'),
                },
            );
        }

        self::assertSame($initialLevel + 1, \ob_get_level());
        self::assertSame('caller-owned-content', \ob_get_contents());
        \ob_end_clean();
        self::assertSame($initialLevel, \ob_get_level());
        self::assertSame([], $captured);
        self::assertSame($reporting, \error_reporting());
        if ($handler === 'stacked') {
            self::assertSame($upper, $currentHandler());
            \error_reporting(0);
            \trigger_error('mask-probe', E_USER_WARNING);
            \trigger_error('mask-probe', E_USER_NOTICE);
            self::assertSame([['upper', E_USER_NOTICE]], $captured);
            \restore_error_handler();
            self::assertSame($lower, $currentHandler());
            \trigger_error('mask-probe', E_USER_NOTICE);
            \trigger_error('mask-probe', E_USER_WARNING);
            self::assertSame([['upper', E_USER_NOTICE], ['lower', E_USER_WARNING]], $captured);
            \restore_error_handler();
            \error_reporting($reporting);
        }
        self::assertNull($currentHandler());
        \restore_error_handler();
        self::assertNull($currentHandler());
    }
}
