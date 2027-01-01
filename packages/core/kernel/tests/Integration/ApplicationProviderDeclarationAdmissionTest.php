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
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlanResolver;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModuleResolution;
use Coretsia\Kernel\Tests\Support\FilesystemLinkTestSupport;
use PHPUnit\Framework\TestCase;

final class ApplicationProviderDeclarationAdmissionTest extends TestCase
{
    private string $root;
    private string $applicationRoot;
    private string $declaration;
    private ContainerProviderPlanResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = ArtifactPipelineTestSupport::temporaryRoot('application-provider-admission');
        $this->applicationRoot = $this->root . '/app';
        self::assertTrue(\mkdir($this->applicationRoot));
        $this->declaration = $this->applicationRoot . '/apps/providers.php';
        $this->resolver = new ContainerProviderPlanResolver();
        AdmissionProviderFixture::$constructed = 0;
        AdmissionSecondProviderFixture::$constructed = 0;
    }

    protected function tearDown(): void
    {
        ArtifactPipelineTestSupport::removeTree($this->root);
        parent::tearDown();
    }

    public function testCanonicalRootAndEveryDeclarationSubsetPreserveModuleSelection(): void
    {
        $targets = AppTarget::cases();
        $base = [AdmissionModuleProviderFixture::class];
        $otherRoot = $this->root . '/other';
        ArtifactPipelineTestSupport::writePhpReturn($otherRoot . '/apps/providers.php', [
            'web' => [AdmissionOrdinaryServiceFixture::class],
        ]);
        $cwd = \getcwd();
        self::assertIsString($cwd);
        self::assertTrue(\chdir($otherRoot));
        try {
            self::assertSame($base, $this->classes(AppTarget::Web));
            self::assertTrue(\mkdir($this->applicationRoot . '/apps'));
            self::assertSame($base, $this->classes(AppTarget::Web));
            for ($mask = 0; $mask < 16; ++$mask) {
                $declaration = [];
                foreach ($targets as $index => $target) {
                    if (($mask & (1 << $index)) !== 0) {
                        $declaration[$target->value] = [
                            AdmissionProviderFixture::class,
                            AdmissionSecondProviderFixture::class,
                        ];
                    }
                }
                ArtifactPipelineTestSupport::writePhpReturn($this->declaration, $declaration);
                foreach ($targets as $target) {
                    self::assertSame([...$base, ...($declaration[$target->value] ?? [])], $this->classes($target));
                }
            }
            ArtifactPipelineTestSupport::writePhpReturn($this->declaration, ['web' => []]);
            self::assertSame($base, $this->classes(AppTarget::Web));
            ArtifactPipelineTestSupport::writePhpReturn($this->declaration, [
                'web' => [AdmissionSecondProviderFixture::class, AdmissionProviderFixture::class],
            ]);
            self::assertSame(
                [...$base, AdmissionSecondProviderFixture::class, AdmissionProviderFixture::class],
                $this->classes(AppTarget::Web),
            );
        } finally {
            \chdir($cwd);
        }
        self::assertSame(0, AdmissionProviderFixture::$constructed);
    }

    public function testCompleteShapeIsValidatedBeforeSelectedSemanticAdmission(): void
    {
        $unavailable = 'Fixture\\Unselected\\UnavailableProvider';
        $attempts = [];
        $guard = static function (string $class) use (&$attempts, $unavailable): void {
            if ($class === $unavailable) {
                $attempts[] = $class;
            }
        };
        \spl_autoload_register($guard, true, true);
        try {
            ArtifactPipelineTestSupport::writePhpReturn($this->declaration, [
                'web' => [AdmissionProviderFixture::class],
                'api' => [
                    $unavailable,
                    AdmissionOrdinaryServiceFixture::class,
                    AdmissionAbstractProviderFixture::class,
                ],
                'console' => [AdmissionSecondProviderFixture::class],
            ]);
            self::assertSame(
                [AdmissionModuleProviderFixture::class, AdmissionProviderFixture::class],
                $this->classes(AppTarget::Web),
            );
            self::assertSame([], $attempts);
            self::assertSame(0, AdmissionProviderFixture::$constructed);
            self::assertSame(0, AdmissionSecondProviderFixture::$constructed);
            $this->assertRejected($this->applicationRoot, AppTarget::Api);
            self::assertSame([$unavailable], $attempts);
            $attempts = [];
            ArtifactPipelineTestSupport::writePhpReturn($this->declaration, [
                'web' => [$unavailable],
                'api' => [null],
            ]);
            $this->assertRejected($this->applicationRoot);
            self::assertSame([], $attempts, 'Complete shape admission must precede selected class autoloading.');
            foreach (
                [
                    null,
                    false,
                    'invalid',
                    42,
                    [AdmissionProviderFixture::class],
                    ['unknown' => []],
                    ['WEB' => []],
                ] as $value
            ) {
                $this->writeSource('return ' . \var_export($value, true) . ';');
                $this->assertRejected($this->applicationRoot);
            }

            foreach (
                [
                    null,
                    'invalid',
                    [1 => AdmissionProviderFixture::class],
                    ['providers' => [AdmissionProviderFixture::class], 'requiredModules' => []],
                    [['class' => AdmissionProviderFixture::class]],
                    [null],
                    [''],
                    ['Unqualified'],
                    ['\\Fixture\\Provider'],
                    ['Fixture\\Provider::define'],
                    ['Fixture\\Provider '],
                    ['Fixture\\' . \str_repeat('A', 513)],
                ] as $providers
            ) {
                foreach (AppTarget::cases() as $target) {
                    $this->writeSource(
                        'return ' . \var_export([
                            'web' => [AdmissionProviderFixture::class],
                            $target->value => $providers,
                        ], true) . ';',
                    );
                    $this->assertRejected($this->applicationRoot);
                }
            }
            foreach (
                [
                    [$unavailable],
                    [AdmissionOrdinaryServiceFixture::class],
                    [AdmissionAbstractProviderFixture::class],
                    [AdmissionRequiredConstructorFixture::class],
                    [AdmissionModuleProviderFixture::class],
                    [AdmissionProviderFixture::class, AdmissionProviderFixture::class],
                    [AdmissionProviderFixture::class, \strtolower(AdmissionProviderFixture::class)],
                ] as $providers
            ) {
                ArtifactPipelineTestSupport::writePhpReturn($this->declaration, ['web' => $providers]);
                $this->assertRejected($this->applicationRoot);
            }
        } finally {
            \spl_autoload_unregister($guard);
        }
        self::assertSame(0, AdmissionProviderFixture::$constructed);
    }

    public function testOnlyCanonicalDeclarationIsEvaluatedAndNoImplicitDiscoveryOccurs(): void
    {
        $GLOBALS['applicationAdmissionUnexpectedReads'] = [];
        $candidate = 'Fixture\\Discovery\\AutoProvider';
        $sourcePath = $this->applicationRoot . '/src/AutoProvider.php';
        $loader = new ClassLoader($this->applicationRoot . '/vendor');
        $attempts = [];
        $guard = static function (string $class) use ($candidate, &$attempts): void {
            if ($class === $candidate) {
                $attempts[] = $class;
            }
        };
        try {
            foreach (
                [
                    'config/providers.php',
                    'config/roots.php',
                    'apps/web/providers.php',
                    'apps/web/config/providers.php',
                    'apps/web/config/roots.php',
                    'vendor/composer/autoload_classmap.php',
                ] as $file
            ) {
                $path = $this->applicationRoot . '/' . $file;
                if (!\is_dir(\dirname($path))) {
                    self::assertTrue(\mkdir(\dirname($path), 0777, true));
                }
                self::assertIsInt(
                    \file_put_contents(
                        $path,
                        '<?php $GLOBALS["applicationAdmissionUnexpectedReads"][] = __FILE__; return [];',
                    ),
                );
            }
            self::assertTrue(\mkdir(\dirname($sourcePath)));
            self::assertIsInt(
                \file_put_contents(
                    $sourcePath,
                    <<<'PHP_SOURCE'
<?php

declare(strict_types=1);

namespace Fixture\Discovery;

use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;

$GLOBALS['applicationAdmissionUnexpectedReads'][] = __FILE__;

final class AutoProvider implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions->parameter('fixture.discovered', true);
    }
}
PHP_SOURCE,
                ),
            );
            self::assertIsInt(\file_put_contents($this->applicationRoot . '/composer.json', \json_encode([
                'extra' => ['coretsia' => ['providers' => [$candidate]]],
                'autoload' => ['classmap' => ['src/'], 'psr-4' => ['Fixture\\Discovery\\' => 'src/']],
            ], \JSON_THROW_ON_ERROR)));
            $loader->addClassMap([$candidate => $sourcePath]);
            $loader->addPsr4('Fixture\\Discovery\\', $this->applicationRoot . '/src');
            $loader->register(true);
            \spl_autoload_register($guard, true, true);
            self::assertFalse(\class_exists($candidate, false));
            self::assertSame([AdmissionModuleProviderFixture::class], $this->classes(AppTarget::Web));
            $GLOBALS['applicationAdmissionReads'] = 0;
            $this->writeSource(
                '++$GLOBALS["applicationAdmissionReads"]; return ["web" => [' . \var_export(
                    AdmissionProviderFixture::class,
                    true,
                ) . ']];',
            );
            foreach ([1, 2] as $count) {
                self::assertSame(
                    [AdmissionModuleProviderFixture::class, AdmissionProviderFixture::class],
                    $this->classes(AppTarget::Web),
                );
                self::assertSame($count, $GLOBALS['applicationAdmissionReads']);
            }
            self::assertSame([], $GLOBALS['applicationAdmissionUnexpectedReads']);
            $graph = ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
                moduleResolution: self::resolution(AppTarget::Web),
                compiledConfig: [],
                applicationRoot: $this->applicationRoot,
            )->toArray();
            self::assertArrayHasKey('fixture.admission.ordinary', $graph['services']);
            self::assertArrayNotHasKey('fixture.discovered', $graph['parameters']);
            self::assertSame([], $GLOBALS['applicationAdmissionUnexpectedReads']);
            self::assertSame([], $attempts);
            self::assertFalse(\class_exists($candidate, false));
        } finally {
            \spl_autoload_unregister($guard);
            $loader->unregister();
            unset($GLOBALS['applicationAdmissionUnexpectedReads'], $GLOBALS['applicationAdmissionReads']);
        }
    }

    public function testInvalidFilesystemLocationsFailClosed(): void
    {
        foreach (['', ' ' . $this->applicationRoot, $this->root . '/missing', $this->applicationRoot . "\n"] as $root) {
            $this->assertRejected($root);
        }
        self::assertIsInt(\file_put_contents($this->applicationRoot . '/apps', 'not a directory'));
        $this->assertRejected($this->applicationRoot);
        self::assertTrue(\unlink($this->applicationRoot . '/apps'));
        self::assertTrue(\mkdir($this->declaration, 0777, true));
        $this->assertRejected($this->applicationRoot);
        self::assertTrue(\rmdir($this->declaration));
        $outside = $this->root . '/outside';
        $marker = $outside . '/evaluated';
        $source = '<?php \file_put_contents(' . \var_export($marker, true) . ', "unexpected"); return [];';
        self::assertTrue(\mkdir($outside));
        self::assertIsInt(\file_put_contents($outside . '/providers.php', $source));

        FilesystemLinkTestSupport::symlink($outside . '/providers.php', $this->declaration);
        $this->assertRejected($this->applicationRoot);
        self::assertFileDoesNotExist($marker);
        self::assertTrue(\unlink($outside . '/providers.php'));
        self::assertTrue(\is_link($this->declaration));
        $this->assertRejected($this->applicationRoot);
        self::assertTrue(\unlink($this->declaration));
        self::assertTrue(\rmdir($this->applicationRoot . '/apps'));

        self::assertIsInt(\file_put_contents($outside . '/providers.php', $source));
        FilesystemLinkTestSupport::symlink($outside, $this->applicationRoot . '/apps', true);
        $this->assertRejected($this->applicationRoot);
        self::assertFileDoesNotExist($marker);
    }

    public function testExistingUnreadableDeclarationIsInvalidRatherThanMissing(): void
    {
        ArtifactPipelineTestSupport::writePhpReturn($this->declaration, ['web' => [AdmissionProviderFixture::class]]);
        $windowsReadDenied = false;

        try {
            if (\PHP_OS_FAMILY === 'Windows') {
                $output = [];
                $exitCode = -1;
                \exec(
                    'icacls ' . \escapeshellarg($this->declaration)
                    . ' /deny ' . \escapeshellarg('*S-1-1-0:(RD)') . ' 2>&1',
                    $output,
                    $exitCode,
                );
                self::assertSame(0, $exitCode, 'Applying declaration read-deny ACL failed: ' . \implode("\n", $output));
                $windowsReadDenied = true;
            } else {
                self::assertTrue(@\chmod($this->declaration, 0000));
                \clearstatcache(true, $this->declaration);
            }

            \clearstatcache(true, $this->declaration);
            self::assertFileExists($this->declaration);
            self::assertFalse(\is_readable($this->declaration), 'The existing declaration must be unreadable.');
            $this->assertRejected($this->applicationRoot);
        } finally {
            if ($windowsReadDenied) {
                $output = [];
                $exitCode = -1;
                \exec(
                    'icacls ' . \escapeshellarg($this->declaration)
                    . ' /remove:d ' . \escapeshellarg('*S-1-1-0') . ' 2>&1',
                    $output,
                    $exitCode,
                );
                self::assertSame(0, $exitCode, 'Restoring declaration ACL failed: ' . \implode("\n", $output));
            }
            @\chmod($this->declaration, 0600);
        }

        self::assertSame(
            [AdmissionModuleProviderFixture::class, AdmissionProviderFixture::class],
            $this->classes(AppTarget::Web),
        );
    }

    public function testEvaluationFailuresPreserveCallerOutputAndErrorHandler(): void
    {
        $warnings = [];
        $caller = static function (int $severity) use (&$warnings): bool {
            $warnings[] = $severity;
            return true;
        };
        $level = \ob_get_level();
        $reporting = \error_reporting();
        \set_error_handler($caller, E_USER_NOTICE);
        \ob_start();
        echo 'caller-owned-output';

        $assertCallerState = static function () use ($level, $reporting, $caller, &$warnings): void {
            self::assertSame($level + 1, \ob_get_level());
            self::assertSame('caller-owned-output', \ob_get_contents());
            self::assertSame($reporting, \error_reporting());
            $active = \set_error_handler(static fn (): bool => true);
            \restore_error_handler();
            self::assertSame($caller, $active);
            self::assertSame([], $warnings);

            \error_reporting(0);
            try {
                \trigger_error('caller-mask-warning-probe', E_USER_WARNING);
                \trigger_error('caller-mask-notice-probe', E_USER_NOTICE);
            } finally {
                \error_reporting($reporting);
            }

            self::assertSame([E_USER_NOTICE], $warnings);
            $warnings = [];
        };

        try {
            foreach (
                [
                    'echo "private-output"; return [];',
                    'throw new \\RuntimeException(__FILE__ . " private-diagnostic");',
                    '\\file_get_contents(__DIR__ . "/private-missing-file"); return [];',
                    'return [;',
                    '\\ob_start(); echo "private-nested-output"; throw new \\RuntimeException(__FILE__);',
                    '\\ob_end_clean(); echo "private-output-after-capture-close"; return [];',
                    '\\ob_end_clean(); \\ob_start(); return [];',
                    '\\set_error_handler(static fn (): bool => true); return [];',
                    '\\set_error_handler(null); return [];',
                    '\\set_error_handler(null); \\trigger_error("private-disabled-handler-warning", E_USER_WARNING); return [];',
                    '\\restore_error_handler(); return [];',
                    '\\restore_error_handler(); \\restore_error_handler(); return [];',
                    'for ($i = 0; $i < 40; ++$i) { \\set_error_handler(static fn (): bool => true); } return [];',
                    '\\error_reporting(0); throw new \\RuntimeException(__FILE__ . " private-diagnostic");',
                ] as $source
            ) {
                $this->writeSource($source);
                $this->assertRejected($this->applicationRoot);
                $assertCallerState();
            }
            $this->writeSource('\\error_reporting(0); return [];');
            self::assertSame([AdmissionModuleProviderFixture::class], $this->classes(AppTarget::Web));
            $assertCallerState();
        } finally {
            while (\ob_get_level() > $level) {
                \ob_end_clean();
            }
            \restore_error_handler();
        }
    }

    public function testSelectedProviderAutoloadPreservesCallerOutputAndErrorHandler(): void
    {
        $providerClass = 'Fixture\\ApplicationAdmission\\AutoloadSideEffectProvider';
        $providerPath = $this->applicationRoot . '/src/AutoloadSideEffectProvider.php';
        self::assertTrue(\mkdir(\dirname($providerPath), 0777, true));
        self::assertIsInt(
            \file_put_contents(
                $providerPath,
                <<<'PHP_SOURCE'
<?php

declare(strict_types=1);

namespace Fixture\ApplicationAdmission;

use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;

\set_error_handler(static fn (): bool => true);
\ob_end_clean();
echo 'private-provider-autoload-output';

final class AutoloadSideEffectProvider implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
    }
}
PHP_SOURCE,
            ),
        );

        $loader = new ClassLoader($this->applicationRoot . '/vendor');
        $loader->addClassMap([$providerClass => $providerPath]);
        $loader->register(true);

        $warnings = [];
        $caller = static function (int $severity) use (&$warnings): bool {
            $warnings[] = $severity;
            return true;
        };
        $level = \ob_get_level();
        $reporting = \error_reporting();
        \set_error_handler($caller, E_USER_NOTICE);
        \ob_start();
        echo 'caller-owned-output';

        try {
            ArtifactPipelineTestSupport::writePhpReturn($this->declaration, ['web' => [$providerClass]]);
            $this->assertRejected($this->applicationRoot);
            self::assertSame($level + 1, \ob_get_level());
            self::assertSame('caller-owned-output', \ob_get_contents());
            self::assertSame($reporting, \error_reporting());

            $active = \set_error_handler(static fn (): bool => true);
            \restore_error_handler();
            self::assertSame($caller, $active);

            \error_reporting(0);
            try {
                \trigger_error('caller-mask-warning-probe', E_USER_WARNING);
                \trigger_error('caller-mask-notice-probe', E_USER_NOTICE);
            } finally {
                \error_reporting($reporting);
            }

            self::assertSame([E_USER_NOTICE], $warnings);
        } finally {
            while (\ob_get_level() > $level) {
                \ob_end_clean();
            }

            \restore_error_handler();
            $loader->unregister();
        }
    }

    public function testDeclarationFailuresDoNotCorruptCanonicalCliOutput(): void
    {
        $excluded = [
            'platform.cli',
            'platform.http',
            'platform.http-app',
            'platform.logging',
            'platform.problem-details',
            'platform.routing',
        ];
        ArtifactPipelineTestSupport::writePhpReturn($this->applicationRoot . '/config/app.php', [
            'preset' => 'micro',
            'moduleOverrides' => [
                'web' => ['include' => [], 'exclude' => $excluded],
                'console' => ['include' => [], 'exclude' => \array_values(\array_diff($excluded, ['platform.cli']))],
            ],
        ]);
        $autoload = \dirname(__DIR__, 5) . '/vendor/autoload.php';
        self::assertFileExists($autoload);
        $script = $this->root . '/source-host.php';
        self::assertIsInt(
            \file_put_contents(
                $script,
                <<<'PHP_CHILD'
<?php

declare(strict_types=1);

require $argv[1];

use Coretsia\Contracts\Kernel\Ops\Exception\KernelOpsFailedException;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Cli\Bootstrap\CliHostBootstrap;
use Coretsia\Platform\Cli\Output\ConsoleOutputWriter;
use Coretsia\Platform\Cli\Output\TerminalCapabilities;

if ($argv[3] === 'cli') {
    exit(new CliHostBootstrap()->run(
        $argv[2],
        ['coretsia', 'list'],
        new TerminalCapabilities(false, false),
        new ConsoleOutputWriter(STDOUT, STDERR),
    ));
}

try {
    new KernelOpsHostBooter()->bootForTarget(new KernelOpsHostInput($argv[2]), AppTarget::Console);
    exit(91);
} catch (KernelOpsFailedException $exception) {
    if (
        $exception->reason() !== 'provider-invalid'
        || $exception->getMessage() !== 'CORETSIA_KERNEL_OPS_FAILED: provider-invalid'
        || $exception->getPrevious() !== null
    ) {
        exit(92);
    }
}
\fwrite(STDOUT, "application-provider-rejected\n");
PHP_CHILD,
            ),
        );

        foreach (
            [
                'echo "private-declaration-output"; return [];',
                'throw new \\RuntimeException(__FILE__ . " private-declaration-diagnostic");',
                '\\file_get_contents(__DIR__ . "/private-missing-file"); return [];',
                'return [;',
                '\\ob_end_clean(); echo "private-declaration-output-after-capture-close"; return [];',
                '\\ob_end_clean(); \\ob_start(); return [];',
                '\\set_error_handler(null); \\trigger_error("private-disabled-handler-warning", E_USER_WARNING); return [];',
            ] as $source
        ) {
            $this->writeSource($source);
            $this->assertSilentSubprocess($script, $autoload, false);
            $this->assertSilentSubprocess($script, $autoload, true);
        }
    }

    private function assertSilentSubprocess(string $script, string $autoload, bool $cli): void
    {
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
                $this->applicationRoot,
                $cli ? 'cli' : 'host',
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
            self::assertFalse($status['running'], 'Source-host declaration subprocess timed out.');
            $exitCode = $status['exitcode'];
        } finally {
            if (\proc_get_status($process)['running']) {
                \proc_terminate($process, 9);
            }
            \proc_close($process);
        }
        $output = \file_get_contents($stdout);
        $diagnostics = \file_get_contents($stderr);
        self::assertSame($cli ? 1 : 0, $exitCode, (string) $diagnostics . (string) $output);
        self::assertSame($cli ? '' : "application-provider-rejected\n", $output);
        self::assertSame($cli ? "CORETSIA_CLI_HOST_BOOT_FAILED: host-boot-failed\n" : '', $diagnostics);
    }

    /** @return list<string> */
    private function classes(AppTarget $target): array
    {
        $resolution = self::resolution($target);
        $plan = $resolution->plan()->toArray();
        $manifest = $resolution->manifest()->toArray();
        $classes = $this->resolver->resolve($resolution, $this->applicationRoot)->providerClasses();
        self::assertSame($plan, $resolution->plan()->toArray());
        self::assertSame($manifest, $resolution->manifest()->toArray());
        return $classes;
    }

    private static function resolution(AppTarget $target): ModuleResolution
    {
        $base = ArtifactPipelineTestSupport::moduleResolution([AdmissionModuleProviderFixture::class]);
        $basePlan = $base->plan();
        $plan = new ModulePlan(
            app: $target->value,
            enabled: $basePlan->enabled(),
            excluded: [ModuleId::fromString('platform.http')],
            topologicalOrder: $basePlan->topologicalOrder(),
            modules: \array_values($basePlan->modules()),
        );

        return new ModuleResolution(
            manifest: $base->manifest(),
            plan: $plan,
            projectTargets: $target === AppTarget::Console ? ['console'] : [],
            projectModulePlans: $target === AppTarget::Console ? ['console' => $plan] : [],
        );
    }

    private function assertRejected(string $root, AppTarget $target = AppTarget::Web): void
    {
        try {
            $this->resolver->resolve(self::resolution($target), $root);
            self::fail('Expected canonical application provider rejection.');
        } catch (ContainerDefinitionInvalidException $exception) {
            self::assertSame('provider-invalid', $exception->reason());
            self::assertSame(
                'CORETSIA_CONTAINER_DEFINITION_INVALID: container-definition-invalid',
                $exception->getMessage(),
            );
        }
    }

    private function writeSource(string $source): void
    {
        if (!\is_dir(\dirname($this->declaration))) {
            self::assertTrue(\mkdir(\dirname($this->declaration), 0777, true));
        }
        self::assertIsInt(
            \file_put_contents($this->declaration, "<?php\n\ndeclare(strict_types=1);\n\n" . $source . "\n"),
        );
    }
}

class AdmissionModuleProviderFixture implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
    }
}

final class AdmissionProviderFixture implements ContainerDefinitionProviderInterface
{
    public static int $constructed = 0;

    public function __construct()
    {
        ++self::$constructed;
    }

    /** @return list<string> */
    public static function requiredModules(): array
    {
        throw new \LogicException('not part of the provider SPI');
    }

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions->classService('fixture.admission.ordinary', AdmissionOrdinaryServiceFixture::class);
    }
}

final class AdmissionSecondProviderFixture extends AdmissionModuleProviderFixture
{
    public static int $constructed = 0;

    public function __construct()
    {
        ++self::$constructed;
    }
}

abstract class AdmissionAbstractProviderFixture extends AdmissionModuleProviderFixture
{
}

final class AdmissionRequiredConstructorFixture extends AdmissionModuleProviderFixture
{
    public function __construct(string $required)
    {
    }
}

final class AdmissionOrdinaryServiceFixture
{
}
