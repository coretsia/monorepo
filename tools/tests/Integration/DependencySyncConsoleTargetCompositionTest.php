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

use Coretsia\Kernel\DependencySync\Exception\DependencySyncErrorCodes;
use Coretsia\Kernel\DependencySync\Process\DependencySyncProcessRunner;
use Coretsia\Tools\Tests\Integration\Support\SkeletonHttpConsumerFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
final class DependencySyncConsoleTargetCompositionTest extends TestCase
{
    private const array CONSOLE_MODULES = [
        'core.foundation',
        'core.kernel',
        'platform.cli',
        'platform.errors',
        'platform.logging',
        'platform.redaction',
    ];

    private const array HTTP_MODULES = [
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

    private const array WORKER_MODULES = [
        'core.foundation',
        'core.kernel',
        'platform.logging',
        'platform.redaction',
    ];

    /** @var list<string> */
    private array $consumers = [];

    protected function tearDown(): void
    {
        foreach ($this->consumers as $root) {
            SkeletonHttpConsumerFixture::remove($root);
        }
        $this->consumers = [];
        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        SkeletonHttpConsumerFixture::removeTemplate();
        parent::tearDownAfterClass();
    }

    #[DataProvider('configuredMemberships')]
    public function testIndependentKernelOnlyConsumersSynchronizeMandatoryConsoleAndTargetLocalPlans(
        ?array $configured,
        array $expected,
        bool $shipped = false,
    ): void {
        $root = $this->createConsumer($configured, $shipped);
        $plan = $this->synchronize($root, $expected);
        $approved = $this->probe($root, 'approval');
        $this->assertVerification($root, $approved);
        $before = self::installationBytes($root);

        $this->withoutRuntimeComposer($root, function () use ($root, $expected): void {
            foreach (['doctor', 'list', 'help'] as $command) {
                self::assertNotSame('', $this->launcher($root, [$command]));
            }
            $commands = $this->launcher($root, ['list', '--format=json']);
            self::assertStringContainsString('config:compile', $commands);
            self::assertStringContainsString('workflow:run', $commands);

            if (isset($expected['web'])) {
                self::assertStringContainsString('routes:compile', $commands);
                $help = $this->launcher($root, ['help', 'routes:compile', '--format=json']);
                self::assertStringContainsString('routes:compile', $help);
                self::assertStringContainsString('web', $help);
                $workflows = $this->launcher($root, ['workflow:list', '--format=json']);
                self::assertStringContainsString('prepare-web', $workflows);
                if (!isset($expected['api'])) {
                    self::assertStringNotContainsString('prepare-api', $workflows);
                    self::assertDirectoryDoesNotExist($root . '/var/cache/api');
                }
                $this->prepareAndBootHttp($root, 'web');
            } else {
                self::assertStringNotContainsString('routes:compile', $commands);
                self::assertDirectoryDoesNotExist($root . '/vendor/coretsia/platform-http');
            }

            if (isset($expected['api'])) {
                $this->prepareAndBootHttp($root, 'api');
            }
            self::assertDirectoryDoesNotExist($root . '/var/cache/console');
        });
        self::assertSame($before, self::installationBytes($root));
        self::assertSame($plan, $this->adapter($root, ['plan'])['result']);
        $this->assertVerification($root, $approved);
        $this->assertInstalledGraph($root, $expected);
    }

    public static function configuredMemberships(): iterable
    {
        yield 'console-only' => [
            ['console'],
            ['console' => self::CONSOLE_MODULES],
        ];
        yield 'web-only' => [
            ['web'],
            ['console' => self::CONSOLE_MODULES, 'web' => self::HTTP_MODULES],
        ];
        yield 'absent-membership' => [
            null,
            ['console' => self::CONSOLE_MODULES, 'web' => self::HTTP_MODULES],
        ];
        yield 'web-api-worker' => [
            ['web', 'worker', 'api'],
            [
                'api' => self::HTTP_MODULES,
                'console' => self::CONSOLE_MODULES,
                'web' => self::HTTP_MODULES,
                'worker' => self::WORKER_MODULES,
            ],
        ];
        yield 'shipped-skeleton' => [
            ['api', 'console', 'web'],
            [
                'api' => self::HTTP_MODULES,
                'console' => self::CONSOLE_MODULES,
                'web' => self::HTTP_MODULES,
            ],
            true,
        ];
    }

    public function testApprovedMembershipAndOverrideDriftFailsWithoutComposerMutation(): void
    {
        $root = $this->createConsumer(['web']);
        $expected = ['console' => self::CONSOLE_MODULES, 'web' => self::HTTP_MODULES];
        $plan = $this->synchronize($root, $expected);
        $approved = $this->probe($root, 'approval');
        $this->assertVerification($root, $approved);
        $before = self::installationBytes($root);
        $configuration = SkeletonHttpConsumerFixture::readPhpArray($root . '/config/app.php');

        // API has the same physical dependency closure as Web. Changing
        // membership alone must invalidate the approved target-local plan.
        SkeletonHttpConsumerFixture::writePhpArray($root . '/config/app.php', [
            ...$configuration,
            'activeTargets' => ['web', 'api'],
        ]);
        $changed = $this->adapter($root, ['plan'])['result'];
        self::assertSame($plan['unionModuleIds'], $changed['unionModuleIds']);
        self::assertSame($plan['desiredRootRequirements'], $changed['desiredRootRequirements']);
        self::assertSame(['api', 'console', 'web'], $changed['applications']);
        $this->assertVerification($root, $approved, DependencySyncErrorCodes::INSTALLED_PLAN_MISMATCH);

        // An explicit local include of an already selected module changes
        // approved bootstrap identity, not the installed package closure.
        SkeletonHttpConsumerFixture::writePhpArray($root . '/config/app.php', [
            ...$configuration,
            'moduleOverrides' => ['web' => ['include' => ['platform.logging']]],
        ]);
        $changed = $this->adapter($root, ['plan'])['result'];
        self::assertSame($plan['enabledModuleIdsByTarget'], $changed['enabledModuleIdsByTarget']);
        self::assertSame($plan['desiredRootRequirements'], $changed['desiredRootRequirements']);
        self::assertSame($plan, $changed);
        self::assertNotSame($approved, $this->probe($root, 'approval'));
        $this->assertVerification($root, $approved, DependencySyncErrorCodes::INSTALLED_PLAN_MISMATCH);

        SkeletonHttpConsumerFixture::writePhpArray($root . '/config/app.php', $configuration);
        $this->assertVerification($root, $approved);
        self::assertSame($before, self::installationBytes($root));
        $this->assertInstalledGraph($root, $expected);
    }

    public function testValidConsoleProviderDeclarationsAffectGraphButNotApprovedInstallation(): void
    {
        $root = $this->createConsumer(['web']);
        $expected = ['console' => self::CONSOLE_MODULES, 'web' => self::HTTP_MODULES];
        $plan = $this->synchronize($root, $expected);
        $approved = $this->probe($root, 'approval');
        $this->assertVerification($root, $approved);
        $this->writeContributionFixture($root);
        $initial = $this->graph($root);
        $installation = self::installationBytes($root);
        $path = $root . '/vendor/composer/installed.json';
        $installed = self::jsonFile($path);
        $index = \array_search('coretsia/platform-routing', \array_column($installed['packages'], 'name'), true);
        self::assertIsInt($index);
        $metadata = $installed['packages'][$index]['extra']['coretsia'];
        self::assertCount(1, $metadata['consoleProviders']);
        self::assertSame('enabled', $metadata['consoleProviders'][0]['availability']);

        // Keep the original Routing definitions but admit one additional
        // genuine, consumer-local declarative command provider.
        $declarations = [
            ...$metadata['consoleProviders'],
            ['providerClass' => 'App\\ConsoleComposition\\Provider', 'availability' => 'enabled'],
        ];
        $previous = $initial;
        foreach ([$declarations, \array_reverse($declarations)] as $providers) {
            $installed['packages'][$index]['extra']['coretsia']['consoleProviders'] = $providers;
            self::assertIsInt(
                \file_put_contents(
                    $path,
                    \json_encode(
                        $installed,
                        \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES,
                    ) . "\n",
                ),
            );

            self::assertSame($plan, $this->adapter($root, ['plan'])['result']);
            self::assertSame($approved, $this->probe($root, 'approval'));
            $this->assertVerification($root, $approved);
            $changed = $this->graph($root);
            self::assertNotSame($previous['generation'], $changed['generation']);
            self::assertNotSame($previous['graph'], $changed['graph']);
            self::assertSame(['web'], $changed['probeOrigin']['enabledTargets']);
            self::assertSame('platform.routing', $changed['probeOrigin']['moduleId']);
            self::assertSame('App\\ConsoleComposition\\Provider', $changed['probeOrigin']['providerClass']);
            if ($previous['probeOrigin'] !== null) {
                self::assertSame($previous['services'], $changed['services']);
                self::assertSame($previous['probeOrigin'], $changed['probeOrigin']);
            }
            $previous = $changed;
        }

        // Only the deliberately edited installed provider declarations may
        // differ: no runtime dependency synchronization or lock mutation.
        $after = self::installationBytes($root);
        unset($installation['vendor/composer/installed.json'], $after['vendor/composer/installed.json']);
        self::assertSame($installation, $after);
        $this->assertInstalledGraph($root, $expected);
    }

    private function createConsumer(?array $configured, bool $shipped = false): string
    {
        $root = SkeletonHttpConsumerFixture::createUninstalled();
        $this->consumers[] = $root;
        self::assertDirectoryDoesNotExist($root . '/vendor');

        if (!$shipped) {
            $configuration = SkeletonHttpConsumerFixture::readPhpArray($root . '/config/app.php');
            if ($configured === null) {
                unset($configuration['activeTargets']);
            } else {
                $configuration['activeTargets'] = $configured;
            }
            SkeletonHttpConsumerFixture::writePhpArray($root . '/config/app.php', $configuration);
        }

        $result = SkeletonHttpConsumerFixture::runComposer($root, [
            'install',
            '--prefer-dist',
            '--no-interaction',
            '--no-plugins',
            '--no-scripts',
            '--no-ansi',
            '--no-progress',
        ]);
        self::assertFalse($result['timedOut']);
        self::assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        self::assertFileExists($root . '/vendor/coretsia/core-kernel/composer.json');
        self::assertDirectoryDoesNotExist($root . '/vendor/coretsia/platform-cli');
        self::assertFileDoesNotExist($root . '/vendor/bin/coretsia');

        $this->writeProbe($root);
        $baseline = self::decode($this->probe($root, 'installed'));
        self::assertSame(['core.foundation', 'core.kernel'], $baseline['modules']);
        self::assertTrue($baseline['localAutoload']);
        return $root;
    }

    private function synchronize(string $root, array $expected): array
    {
        $before = self::installationBytes($root);
        $configuration = \file_get_contents($root . '/config/app.php');
        $plan = $this->adapter($root, ['plan'])['result'];
        $union = self::union($expected);
        $release = self::jsonFile(\dirname(__DIR__, 3) . '/tools/release/release-line.json')['publicConstraint'];
        $desired = [];
        foreach ($union as $moduleId) {
            $desired['coretsia/' . \str_replace('.', '-', $moduleId)] = $release;
        }
        \ksort($desired, \SORT_STRING);

        self::assertSame(\array_keys($expected), $plan['applications']);
        self::assertSame(\array_fill_keys(\array_keys($expected), 'micro'), $plan['effectivePresetsByTarget']);
        self::assertSame($expected, $plan['enabledModuleIdsByTarget']);
        self::assertSame($union, $plan['unionModuleIds']);
        self::assertSame($desired, $plan['desiredRootRequirements']);
        $review = $this->adapter($root, ['review'])['result'];
        self::assertFalse($review['changed']);
        self::assertSame($plan, $review['plan']);
        self::assertSame($desired, $review['managedRequireWrites']);
        self::assertSame([], $review['managedRequireRemovals']);
        self::assertSame($before, self::installationBytes($root));

        $apply = $this->adapter($root, ['apply'])['result'];
        self::assertTrue($apply['changed']);
        self::assertSame($plan, $apply['plan']);
        self::assertSame($desired, $apply['managedRequireWrites']);
        self::assertSame($configuration, \file_get_contents($root . '/config/app.php'));
        $manifest = self::jsonFile($root . '/composer.json');
        self::assertSame(\array_keys($desired), $manifest['extra']['coretsia']['dependencySync']['managedRequire']);
        self::assertSame($desired, $manifest['extra']['coretsia']['dependencySync']['lastAppliedRequire']);
        self::assertSame($desired, \array_intersect_key($manifest['require'], $desired));
        $this->assertInstalledGraph($root, $expected);
        self::assertFileExists($root . '/vendor/bin/coretsia');
        self::assertDirectoryDoesNotExist($root . '/var/cache');
        $applied = self::installationBytes($root);
        $stable = $this->adapter($root, ['apply'])['result'];
        self::assertFalse($stable['changed']);
        self::assertSame($plan, $stable['plan']);
        self::assertSame($applied, self::installationBytes($root));

        return $plan;
    }

    private function assertInstalledGraph(string $root, array $expected): void
    {
        $actual = self::decode($this->probe($root, 'installed'));
        self::assertTrue($actual['localAutoload']);
        self::assertSame(self::union($expected), $actual['modules']);
        foreach ($actual['packages'] as $package => $identity) {
            self::assertTrue($identity['physical'], $package);
            self::assertSame($identity['lockedVersion'], $identity['installedVersion'], $package);
            self::assertSame($identity['lockedReference'], $identity['installedReference'], $package);
        }

        $plans = self::decode($this->probe($root, 'plans'));
        self::assertSame(\array_keys($expected), \array_keys($plans));
        foreach ($expected as $target => $modules) {
            self::assertSame($target, $plans[$target]['app']);
            self::assertSame($modules, $plans[$target]['enabled']);
        }
    }

    private function prepareAndBootHttp(string $root, string $target): void
    {
        $workflow = $this->command($root, ['workflow:run', 'prepare-' . $target]);
        self::assertSame('prepare-' . $target, $workflow['workflow']);
        self::assertSame('success', $workflow['outcome']);
        self::assertSame(
            ['config:compile', 'routes:validate', 'routes:compile', 'cache:verify'],
            \array_column($workflow['steps'], 'command'),
        );
        self::assertSame([0, 0, 0, 0], \array_column($workflow['steps'], 'exit_code'));
        self::assertSame('clean', $workflow['steps'][3]['records'][0]['data']['data']['state'] ?? null);

        $response = SkeletonHttpConsumerFixture::requestOverHttp($root, $target, 'GET');
        self::assertSame(200, $response['status'], $response['diagnostics']);
        self::assertStringContainsString(
            $target === 'web' ? '<h1>Hello <span>Coretsia</span>.</h1>' : '"message":"Hello Coretsia"',
            $response['body'],
        );

        $compile = $this->command($root, ['config:compile', '--target=' . $target]);
        $id = $compile['data']['generation_id'];
        self::assertSame($target, $compile['app_target']);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $id);
        self::assertSame(
            $id,
            $workflow['steps'][0]['records'][0]['data']['data']['generation_id'] ?? null,
        );
        $routes = $this->command($root, ['routes:validate', '--app=' . $target]);
        self::assertSame($target, $routes['app']);
        self::assertTrue($routes['valid']);
        $routes = $this->command($root, ['routes:compile', '--app=' . $target]);
        self::assertSame($target, $routes['app']);
        self::assertSame('routes.php', $routes['artifact']);
        $verify = $this->command($root, ['cache:verify', '--target=' . $target]);
        self::assertSame('clean', $verify['data']['state']);
        self::assertSame($id, $verify['data']['expected_generation_id']);
        self::assertSame($id, $verify['data']['current_generation_id']);
        $generation = $root . '/var/cache/' . $target . '/generations/' . $id;
        self::assertFileExists($generation . '/container.php');
        self::assertFileExists($generation . '/module-manifest.php');
        self::assertSame($id . "\n", \file_get_contents($root . '/var/cache/' . $target . '/current'));
    }

    private function withoutRuntimeComposer(string $root, \Closure $operation): void
    {
        $directory = $root . '/bin/composer-probe';
        self::assertTrue(\mkdir($directory, 0777, true));
        $probe = $directory . '/composer.php';
        $marker = $directory . '/invoked';
        self::assertIsInt(
            \file_put_contents(
                $probe,
                "<?php\n\n\\file_put_contents(__DIR__ . '/invoked', 'invoked');\nexit(1);\n",
            ),
        );

        if (\PHP_OS_FAMILY === 'Windows') {
            self::assertIsInt(
                \file_put_contents(
                    $directory . '/composer.cmd',
                    '@"' . \PHP_BINARY . '" "%~dp0composer.php" %*' . "\r\n",
                ),
            );
        } else {
            $launcher = $directory . '/composer';
            self::assertIsInt(
                \file_put_contents(
                    $launcher,
                    "#!/bin/sh\nexec " . \escapeshellarg(\PHP_BINARY) . ' ' . \escapeshellarg($probe)
                    . ' "$@"' . "\n",
                ),
            );
            self::assertTrue(\chmod($launcher, 0755));
        }

        $previousBinary = \getenv('COMPOSER_BINARY');
        $previousPath = \getenv('PATH');

        try {
            self::assertTrue(\putenv('COMPOSER_BINARY=' . $probe));
            self::assertTrue(
                \putenv('PATH=' . $directory . \PATH_SEPARATOR . ($previousPath === false ? '' : $previousPath)),
            );

            $result = new DependencySyncProcessRunner()->runComposer($root, ['--version'], 15);
            self::assertFalse($result['timedOut']);
            self::assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
            self::assertFileExists($marker);
            self::assertTrue(\unlink($marker));

            $operation();
            self::assertFileDoesNotExist($marker);
        } finally {
            \putenv($previousBinary === false ? 'COMPOSER_BINARY' : 'COMPOSER_BINARY=' . $previousBinary);
            \putenv($previousPath === false ? 'PATH' : 'PATH=' . $previousPath);
        }
    }

    private function command(string $root, array $arguments): array
    {
        $document = self::decode($this->launcher($root, [...$arguments, '--format=json']));
        self::assertSame('coretsia.cli-output@1', $document['schema']);
        self::assertSame($arguments[0], $document['meta']['command']);
        self::assertSame('success', $document['meta']['outcome']);
        self::assertSame(0, $document['meta']['exit_code']);
        self::assertCount(1, $document['data']['records']);
        self::assertSame('json', $document['data']['records'][0]['type']);

        return $document['data']['records'][0]['payload'];
    }

    private function adapter(string $root, array $arguments): array
    {
        $payload = self::decode($this->launcher($root, $arguments));
        self::assertSame('ok', $payload['status']);

        return $payload;
    }

    private function launcher(string $root, array $arguments): string
    {
        $result = SkeletonHttpConsumerFixture::runPhpScript($root, $root . '/coretsia', $arguments, 300);
        self::assertSame(
            0,
            $result['exitCode'],
            \implode(' ', $arguments) . ': ' . $result['stdout'] . $result['stderr'],
        );

        return $result['stdout'];
    }

    private function probe(string $root, string $operation): string
    {
        $result = SkeletonHttpConsumerFixture::runPhpScript(
            $root,
            $root . '/bin/console-composition-probe.php',
            [$operation],
        );
        self::assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);

        return $result['stdout'];
    }

    private function graph(string $root): array
    {
        return self::decode($this->probe($root, 'graph'));
    }

    private function assertVerification(string $root, string $approved, ?string $error = null): void
    {
        $result = new DependencySyncProcessRunner()->runPhpScript(
            $root,
            $root . '/vendor/coretsia/core-kernel/bin/dependency-sync-verify.php',
            [],
            60,
            $approved,
        );
        self::assertFalse($result['timedOut']);
        self::assertSame($error === null ? 0 : 2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        self::assertSame(
            $error === null
                ? ['schemaVersion' => 1, 'status' => 'ok']
                : ['schemaVersion' => 1, 'status' => 'error', 'code' => $error],
            self::decode($result['stdout']),
        );
    }

    private static function union(array $expected): array
    {
        $union = \array_values(\array_unique(\array_merge(...\array_values($expected))));
        \sort($union, \SORT_STRING);

        return $union;
    }

    private static function installationBytes(string $root): array
    {
        $bytes = [];
        foreach (
            [
                'composer.json',
                'composer.lock',
                'vendor/composer/installed.json',
                'vendor/composer/installed.php',
            ] as $path
        ) {
            $bytes[$path] = \file_get_contents($root . '/' . $path);
            self::assertIsString($bytes[$path]);
        }

        return $bytes;
    }

    private static function jsonFile(string $path): array
    {
        return self::decode((string) \file_get_contents($path));
    }

    private static function decode(string $json): array
    {
        $value = \json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($value);

        return $value;
    }

    private function writeContributionFixture(string $root): void
    {
        $directory = $root . '/src/ConsoleComposition';
        self::assertTrue(\mkdir($directory, 0777, true));
        self::assertIsInt(
            \file_put_contents(
                $directory . '/Command.php',
                <<<'PHP_SOURCE'
<?php

declare(strict_types=1);

namespace App\ConsoleComposition;

use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Contracts\Cli\Output\OutputInterface;

final class Command implements CommandInterface
{
    public const string NAME = 'fixture:composition';
    public const string SUMMARY = 'Inspect consumer Console composition.';
    public const string GROUP = 'fixture';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [];
    public const array SCOPE = ['kind' => 'project', 'targets' => [], 'selector' => null];

    public function name(): string
    {
        return self::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        return 0;
    }
}
PHP_SOURCE,
            ),
        );
        self::assertIsInt(
            \file_put_contents(
                $directory . '/Provider.php',
                <<<'PHP_SOURCE'
<?php

declare(strict_types=1);

namespace App\ConsoleComposition;

use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Tag\ReservedTags;

final class Provider implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions
            ->classService(Command::class, Command::class)
            ->tag(ReservedTags::CLI_COMMAND, Command::class, meta: [
                'name' => Command::NAME,
                'summary' => Command::SUMMARY,
                'group' => Command::GROUP,
                'hidden' => Command::HIDDEN,
                'arguments' => Command::ARGUMENTS,
                'options' => Command::OPTIONS,
                'scope' => Command::SCOPE,
            ]);
    }
}
PHP_SOURCE,
            ),
        );
    }

    private function writeProbe(string $root): void
    {
        self::assertIsInt(
            \file_put_contents(
                $root . '/bin/console-composition-probe.php',
                <<<'PHP_SOURCE'
<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Composer\InstalledVersions;
use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsRequest;
use Coretsia\Foundation\Serialization\StableJsonEncoder;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationId;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationPathResolver;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\ArtifactRuntimeBooter;
use Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\DependencySync\Composer\ComposerManifestStore;
use Coretsia\Kernel\DependencySync\Composer\ComposerRootReconciler;
use Coretsia\Kernel\DependencySync\ProjectDependencySync;
use Coretsia\Kernel\DependencySync\Verification\DependencySyncVerificationCodec;
use Coretsia\Kernel\Module\ComposerInstalledMetadataProvider;
use Coretsia\Kernel\Module\ComposerManifestReader;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;

$root = dirname(__DIR__);
$operation = $argv[1];
$emit = static function (array $payload): never {
    echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    exit(0);
};

if ($operation === 'installed') {
    $manifest = new ComposerManifestReader(new ComposerInstalledMetadataProvider())->read();
    $modules = array_map(static fn ($id): string => (string) $id, $manifest->ids());
    sort($modules, SORT_STRING);
    $lock = json_decode(file_get_contents($root . '/composer.lock'), true, 512, JSON_THROW_ON_ERROR);
    $locked = array_column($lock['packages'], null, 'name');
    $packages = [];
    foreach ($modules as $module) {
        $name = 'coretsia/' . str_replace('.', '-', $module);
        $path = InstalledVersions::getInstallPath($name);
        $packages[$name] = [
            'physical' => is_string($path)
                && realpath($path) === realpath($root . '/vendor/' . $name)
                && is_file($path . '/composer.json'),
            'installedVersion' => InstalledVersions::getPrettyVersion($name),
            'lockedVersion' => $locked[$name]['version'],
            'installedReference' => InstalledVersions::getReference($name),
            'lockedReference' => $locked[$name]['dist']['reference'] ?? $locked[$name]['source']['reference'] ?? null,
        ];
    }
    $emit([
        'modules' => $modules,
        'packages' => $packages,
        'localAutoload' => str_starts_with(
            str_replace('\\', '/', (string) realpath(new ReflectionClass(KernelOpsHostBooter::class)->getFileName())),
            str_replace('\\', '/', (string) realpath($root . '/vendor/coretsia/core-kernel')) . '/',
        ),
    ]);
}

if ($operation === 'graph') {
    $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
    $ops = $host->get(KernelOpsInterface::class);
    $request = new KernelOpsRequest('console');
    $hash = $ops->hashConfig($request);
    $compiled = $ops->compileConfig($request);
    $verified = $ops->verifyCache($request);
    if (
        $hash->outcome() !== 'success'
        || $compiled->outcome() !== 'success'
        || $verified->outcome() !== 'success'
        || $hash->data()['generation_id'] !== $compiled->data()['generation_id']
        || $verified->data()['state'] !== 'clean'
    ) {
        throw new RuntimeException('console-composition-artifact-invalid');
    }
    $id = $hash->data()['generation_id'];
    $generation = new ArtifactGenerationPathResolver()->generation(
        $root . '/var/cache/console',
        ArtifactGenerationId::fromString($id),
    );
    $graph = (require $generation->containerPath())['payload'];
    unset($graph['compiled'], $graph['kind']);
    $container = new ArtifactRuntimeBooter()->boot(
        new ArtifactRuntimeInputResolver()->resolve(new BootstrapInput($root, AppTarget::Console)),
    );
    $context = $container->get(CommandAvailabilityContextInterface::class);
    $origin = $context->originForService(App\ConsoleComposition\Command::class);
    if ($origin !== null) {
        $descriptor = $container->get(CommandCatalog::class)->require('fixture:composition');
        if ($descriptor->owner() !== 'platform.routing' || $descriptor->effectiveTargets() !== []) {
            throw new RuntimeException('console-composition-probe-invalid');
        }
    }
    $emit([
        'generation' => $id,
        'graph' => hash('sha256', StableJsonEncoder::encodeStable($graph)),
        'services' => array_keys($graph['services']),
        'probeOrigin' => $origin,
    ]);
}

$sync = ProjectDependencySync::create();
$plan = $sync->planConfigured($root);
$verifier = new ReflectionProperty($sync, 'installedProjectVerifier')->getValue($sync);

if ($operation === 'plans') {
    $bootstrapResolver = new ReflectionProperty($verifier, 'bootstrapConfigResolver')->getValue($verifier);
    $moduleResolver = new ReflectionProperty($verifier, 'moduleResolutionOrchestrator')->getValue($verifier);
    $kernelConfig = new ReflectionProperty($verifier, 'kernelConfig')->getValue($verifier);
    $plans = [];
    foreach ($plan->applications() as $target) {
        $bootstrap = $bootstrapResolver->resolve(
            new BootstrapInput(applicationRoot: $root, appTarget: AppTarget::fromString($target)),
            $kernelConfig,
        );
        $plans[$target] = $moduleResolver->resolve($bootstrap)->plan()->toArray();
    }
    $emit($plans);
}

if ($operation !== 'approval') {
    throw new RuntimeException('console-composition-probe-operation-invalid');
}

$store = new ComposerManifestStore();
$manifest = $store->readManifest($root);
$lock = $store->readLockState($root);
if ($lock === null) {
    throw new RuntimeException('console-composition-lock-missing');
}

$reconciliation = new ComposerRootReconciler()->reconcile(
    $manifest['document'],
    $store->copyManifestDocument($manifest['document']),
    $plan,
);
$protectedState = $verifier->captureProtectedThirdPartyRootState($lock['document'], $reconciliation['protectedThirdPartyRoots']);
$planning = DependencySyncVerificationCodec::encodeApprovedPlanningPayload($plan, $manifest['identity']);

echo DependencySyncVerificationCodec::encodeEnvelope($planning, $protectedState, $lock['identity']);
PHP_SOURCE,
            ),
        );
    }
}
