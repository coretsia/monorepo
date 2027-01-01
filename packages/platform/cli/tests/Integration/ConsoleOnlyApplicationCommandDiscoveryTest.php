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

namespace Coretsia\Platform\Cli\Tests\Integration;

use Composer\InstalledVersions;
use Coretsia\Platform\Cli\Tests\Integration\Support\CliIntegrationTestCase;

final class ConsoleOnlyApplicationCommandDiscoveryTest extends CliIntegrationTestCase
{
    private const array MODULES = [
        'core.foundation',
        'core.kernel',
        'platform.cli',
        'platform.errors',
        'platform.logging',
        'platform.redaction',
    ];

    private const array COMMANDS = [
        'cache:verify',
        'config:compile',
        'config:debug',
        'config:hash',
        'config:validate',
        'debug:modules',
        'doctor',
        'help',
        'list',
        'report:generate',
        'workflow:list',
        'workflow:run',
    ];

    public function testMinimalConsoleDiscoversAndExecutesApplicationOwnedBusinessCommand(): void
    {
        $root = self::installation();
        try {
            self::phpFile($root . '/config/app.php', [
                'appEnv' => 'test',
                'preset' => 'micro',
                'activeTargets' => ['console'],
            ]);
            self::phpFile($root . '/apps/console/config/logging.php', ['driver' => 'null']);
            self::write($root . '/apps/ReportCommands.php', self::applicationSource());
            self::write(
                $root . '/apps/providers.php',
                <<<'PHP'
<?php
require_once __DIR__ . '/ReportCommands.php';

return ['console' => [\Fixture\Console\ConsoleServiceProvider::class]];
PHP,
            );

            $probe = self::execute($root . '/catalog-probe.php', cwd: $root);
            self::assertSame(0, $probe['exit'], $probe['stderr']);
            self::assertSame('', $probe['stderr']);
            $actual = \json_decode($probe['stdout'], true, flags: \JSON_THROW_ON_ERROR);
            self::assertSame(1, $actual['datasets']);
            self::assertTrue($actual['isolated']);
            self::assertSame(['console'], $actual['targets']);
            self::assertSame(self::MODULES, $actual['plan']['enabled']);
            self::assertSame(self::MODULES, $actual['physicalModules']);
            self::assertSame(
                ['kind' => 'console', 'selector' => null, 'targets' => [['app' => 'console']]],
                $actual['scope'],
            );
            self::assertSame([], $actual['plan']['excluded']);
            self::assertSame([], $actual['foreignConfig']);
            self::assertSame([], $actual['foreignServices']);
            self::assertSame([], $actual['foreignTags']);
            self::assertSame([], $actual['foreignPackages']);
            self::assertSame([], $actual['eager']);
            self::assertSame(self::COMMANDS, $actual['commands']);
            self::assertSame(self::COMMANDS, $actual['tagNames']);
            self::assertSame([
                'kind' => 'application',
                'moduleId' => null,
                'providerClass' => 'Fixture\\Console\\ConsoleServiceProvider',
                'enabledTargets' => ['console'],
            ], $actual['origin']);
            foreach (
                [
                    'platform-http',
                    'platform-http-app',
                    'platform-problem-details',
                    'platform-routing',
                    'platform-worker',
                ] as $package
            ) {
                self::assertDirectoryDoesNotExist($root . '/vendor/coretsia/' . $package);
            }

            $list = self::cli($root, ['list']);
            $rows = \array_merge([], ...\array_values($list['groups']));
            $names = \array_column($rows, 'name');
            \sort($names, \SORT_STRING);
            self::assertSame(self::COMMANDS, $names);
            self::assertCount(12, $rows);
            $report = \array_column($rows, null, 'name')['report:generate'];
            self::assertSame('application', $report['owner']);
            self::assertSame('console', $report['scope']);
            self::assertSame(['console'], $report['targets']);
            self::assertNull($report['selector']);

            $help = self::cli($root, ['help', 'report:generate']);
            foreach (['name', 'owner', 'scope', 'targets', 'selector', 'summary'] as $key) {
                self::assertSame($report[$key], $help[$key]);
            }
            self::assertSame([], $help['arguments']);
            self::assertSame([], $help['options']);
            $allHelp = self::cli($root, ['help']);
            $helpNames = \array_column($allHelp['commands'], 'name');
            \sort($helpNames, \SORT_STRING);
            self::assertSame(self::COMMANDS, $helpNames);
            self::assertFileDoesNotExist($root . '/report-generated');
            self::assertDirectoryDoesNotExist($root . '/var/cache');

            self::assertSame(['count' => 3, 'total' => 42], self::cli($root, ['report:generate']));
            self::assertSame('42', \file_get_contents($root . '/report-generated'));
            self::assertDirectoryDoesNotExist($root . '/var/cache');
        } finally {
            self::removeTree($root);
        }
    }

    /**
     * @param list<string> $tokens
     * @return array<string, mixed>
     */
    private static function cli(string $root, array $tokens): array
    {
        $result = self::execute($root . '/vendor/bin/coretsia', [...$tokens, '--format=json'], cwd: $root);
        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('', $result['stderr']);
        $records = self::jsonRecord($result['stdout'])['data']['records'];
        self::assertCount(1, $records);
        self::assertSame('json', $records[0]['type']);

        return $records[0]['payload'];
    }

    private static function phpFile(string $path, array $value): void
    {
        self::write($path, '<?php return ' . \var_export($value, true) . ';' . "\n");
    }

    /**
     * Materialize an exact installed-metadata fixture, not the monorepo's
     * Composer installation. Resolve only the selected packages' actual
     * Composer requirements and copy their runtime files into this consumer.
     * No monorepo loader or installed dataset is loaded by either subprocess.
     *
     */
    private static function installation(): string
    {
        $root = self::temporaryRoot('console-only');
        try {
            $vendor = $root . '/vendor';
            $packages = [];
            $versions = [];
            $autoload = [];
            $files = [];
            $queue = [];
            foreach (self::MODULES as $module) {
                $queue[] = 'coretsia/' . \str_replace('.', '-', $module);
            }
            while ($queue !== []) {
                $name = \array_shift($queue);
                if (isset($packages[$name])) {
                    continue;
                }
                $destination = $vendor . '/' . $name;
                $source = InstalledVersions::getInstallPath($name);
                self::assertIsString($source, $name);
                $bytes = \file_get_contents($source . '/composer.json');
                self::assertIsString($bytes, $name);
                $metadata = \json_decode($bytes, true, flags: \JSON_THROW_ON_ERROR);
                self::assertSame($name, $metadata['name']);
                self::write($destination . '/composer.json', $bytes);
                $directories = ['src', 'config', 'resources', 'bin'];
                foreach ($metadata['autoload']['psr-4'] ?? [] as $paths) {
                    foreach ((array) $paths as $path) {
                        $directories[] = \rtrim($path, '/\\');
                    }
                }
                foreach (\array_unique($directories) as $directory) {
                    if (\is_dir($source . '/' . $directory)) {
                        self::copyDirectory($source . '/' . $directory, $destination . '/' . $directory);
                    }
                }
                foreach ($metadata['autoload']['files'] ?? [] as $file) {
                    $bytes = \file_get_contents($source . '/' . $file);
                    self::assertIsString($bytes);
                    self::write($destination . '/' . $file, $bytes);
                }
                $version = InstalledVersions::getVersion($name);
                $prettyVersion = InstalledVersions::getPrettyVersion($name);
                $reference = InstalledVersions::getReference($name);
                self::assertIsString($version, $name);
                self::assertIsString($prettyVersion, $name);

                foreach (\array_keys($metadata['require'] ?? []) as $dependency) {
                    if (\str_contains($dependency, '/')) {
                        $queue[] = $dependency;
                    }
                }
                foreach ($metadata['autoload']['psr-4'] ?? [] as $prefix => $paths) {
                    foreach ((array) $paths as $path) {
                        $relative = $name . '/' . $path;
                        self::assertDirectoryExists($vendor . '/' . $relative);
                        $autoload[$prefix][] = $relative;
                    }
                }
                foreach ($metadata['autoload']['files'] ?? [] as $file) {
                    $relative = $name . '/' . $file;
                    self::assertFileExists($vendor . '/' . $relative);
                    $files[] = $relative;
                }
                $packages[$name] = \array_replace($metadata, [
                    'version' => $prettyVersion,
                    'type' => $metadata['type'] ?? 'library',
                    'dev_requirement' => false,
                ]);
                $versions[$name] = [
                    'pretty_version' => $prettyVersion,
                    'version' => $version,
                    'reference' => $reference,
                    'type' => $metadata['type'] ?? 'library',
                    'install_path' => $destination,
                    'aliases' => [],
                    'dev_requirement' => false,
                ];
            }
            \ksort($packages, \SORT_STRING);
            \ksort($versions, \SORT_STRING);

            $name = 'fixture/console-only';
            $rootVersion = [
                'name' => $name,
                'pretty_version' => '0.0.0',
                'version' => '0.0.0.0',
                'reference' => null,
                'type' => 'project',
                'install_path' => $root,
                'aliases' => [],
                'dev' => false,
            ];
            $versions[$name] = $rootVersion + ['dev_requirement' => false];
            self::write(
                $root . '/composer.json',
                \json_encode(['name' => $name, 'type' => 'project'], \JSON_THROW_ON_ERROR),
            );
            self::phpFile($vendor . '/composer/installed.php', ['root' => $rootVersion, 'versions' => $versions]);
            self::write($vendor . '/composer/installed.json', \json_encode([
                'packages' => \array_values($packages),
                'dev' => false,
                'dev-package-names' => [],
            ], \JSON_THROW_ON_ERROR));
            $runtime = new \ReflectionClass(InstalledVersions::class)->getFileName();
            self::assertIsString($runtime);
            foreach (['InstalledVersions.php', 'ClassLoader.php'] as $file) {
                $bytes = \file_get_contents(\dirname($runtime) . '/' . $file);
                self::assertIsString($bytes);
                self::write($vendor . '/composer/' . $file, $bytes);
            }
            self::phpFile($vendor . '/composer/fixture-autoload.php', ['psr4' => $autoload, 'files' => $files]);
            self::write(
                $vendor . '/autoload.php',
                <<<'AUTOLOAD'
<?php

require_once __DIR__ . '/composer/InstalledVersions.php';
require_once __DIR__ . '/composer/ClassLoader.php';

$loader = new \Composer\Autoload\ClassLoader();
$metadata = require __DIR__ . '/composer/fixture-autoload.php';
foreach ($metadata['psr4'] as $prefix => $paths) {
    $loader->setPsr4($prefix, \array_map(static fn (string $path): string => __DIR__ . '/' . $path, $paths));
}
$loader->register();
foreach ($metadata['files'] as $file) {
    require_once __DIR__ . '/' . $file;
}

return $loader;
AUTOLOAD,
            );
            // Only the documented Composer proxy variables are provided.
            self::write(
                $vendor . '/bin/coretsia',
                <<<'PROXY'
<?php
$_composer_autoload_path = __DIR__ . '/../autoload.php';
$_composer_bin_dir = __DIR__;

return include __DIR__ . '/../coretsia/platform-cli/bin/coretsia';
PROXY,
            );
            self::write($root . '/catalog-probe.php', self::probeSource());

            return $root;
        } catch (\Throwable $exception) {
            self::removeTree($root);

            throw $exception;
        }
    }

    private static function copyDirectory(string $source, string $destination): void
    {
        foreach (
            new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            ) as $entry
        ) {
            if (!$entry->isFile()) {
                continue;
            }
            $path = $entry->getPathname();
            $bytes = \file_get_contents($path);
            self::assertIsString($bytes);
            self::write($destination . '/' . \substr($path, \strlen($source) + 1), $bytes);
        }
    }

    private static function probeSource(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Module\ComposerInstalledMetadataProvider;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;

require __DIR__ . '/vendor/autoload.php';

$host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput(__DIR__));
$context = $host->get(CommandAvailabilityContextInterface::class);
$config = $host->get(ConfigRepositoryInterface::class);
$registry = $host->get(TagRegistry::class);
$catalog = $host->get(CommandCatalog::class);
$foreign = static fn (string $id): bool => preg_match(
    '/(?:Coretsia\\\\(?:Platform|Contracts)\\\\(?:Http|HttpApp|ProblemDetails|Routing|Worker)\\\\|Psr\\\\Http\\\\|platform\.(?:http|http-app|problem-details|routing|worker)(?:\.|$))/',
    $id,
) === 1;
$foreignTags = [];
foreach ($registry->tagNames() as $tag) {
    foreach ($registry->all($tag) as $service) {
        if (
            $foreign($service->id())
            || preg_match('/^(?:http|http_app|problem_details|routing|worker)\./', $tag) === 1
        ) {
            $foreignTags[] = $tag . ':' . $service->id();
        }
    }
}
$tags = $registry->all(ReservedTags::CLI_COMMAND);
$tagNames = array_map(static fn ($tag): string => $tag->meta()['name'], $tags);
sort($tagNames, SORT_STRING);
$commands = array_keys($catalog->descriptors());
sort($commands, SORT_STRING);
$resolved = new ReflectionProperty(Container::class, 'resolved')->getValue($host);
$foreignPackages = array_values(array_filter(
    ['platform-http', 'platform-http-app', 'platform-problem-details', 'platform-routing', 'platform-worker'],
    static fn (string $package): bool => InstalledVersions::isInstalled('coretsia/' . $package),
));
$physicalModules = [];
foreach (InstalledVersions::getInstalledPackages() as $package) {
    $path = InstalledVersions::getInstallPath($package);
    if ($path === null || !is_file($path . '/composer.json')) {
        continue;
    }
    $metadata = json_decode((string) file_get_contents($path . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $module = $metadata['extra']['coretsia'] ?? [];
    if (($module['kind'] ?? null) === 'runtime') {
        $physicalModules[] = $module['moduleId'];
    }
}
sort($physicalModules, SORT_STRING);
echo json_encode([
    'physicalModules' => $physicalModules,
    'scope' => $catalog->require('report:generate')->scope()->toArray(),
    'datasets' => count(InstalledVersions::getAllRawData()),
    'isolated' => realpath(ComposerInstalledMetadataProvider::activeComposerRuntimeDirectory()) === realpath(__DIR__ . '/vendor/composer'),
    'targets' => $context->projectTargets(),
    'plan' => $host->get(ModulePlan::class)->toArray(),
    'foreignConfig' => array_values(array_filter(['http', 'http_app', 'problem_details', 'routing', 'worker'], $config->has(...))),
    'foreignServices' => array_values(array_filter($host->serviceIds(), $foreign)),
    'foreignTags' => $foreignTags,
    'foreignPackages' => $foreignPackages,
    'eager' => array_values(array_intersect(array_map(static fn ($tag): string => $tag->id(), $tags), array_keys($resolved))),
    'commands' => $commands,
    'tagNames' => $tagNames,
    'origin' => $context->originForService(\Fixture\Console\ReportCommand::class),
], JSON_THROW_ON_ERROR);
PHP;
    }

    private static function applicationSource(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

namespace Fixture\Console;

use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Contracts\Cli\Output\OutputInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Runtime\RuntimePathContext;

final readonly class ReportService
{
    public function __construct(private RuntimePathContext $paths)
    {
    }

    public function generate(): array
    {
        $values = [10, 12, 20];
        $total = \array_sum($values);
        if (\file_put_contents($this->paths->applicationRoot() . '/report-generated', (string) $total) !== 2) {
            throw new \RuntimeException('report-write-failed');
        }

        return ['count' => \count($values), 'total' => $total];
    }
}

final readonly class ReportCommand implements CommandInterface
{
    public const string NAME = 'report:generate';
    public const string SUMMARY = 'Generate a report.';
    public const string GROUP = 'reports';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [];
    public const array SCOPE = ['kind' => 'console', 'targets' => [['app' => 'console']], 'selector' => null];

    public function __construct(private ReportService $reports)
    {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        $output->json($this->reports->generate());

        return 0;
    }
}

final class ConsoleServiceProvider implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions
            ->classService(ReportService::class, ReportService::class, [ContainerValueReference::service(RuntimePathContext::class)])
            ->classService(ReportCommand::class, ReportCommand::class, [ContainerValueReference::service(ReportService::class)])
            ->tag(ReservedTags::CLI_COMMAND, ReportCommand::class, priority: 0, meta: [
                'name' => ReportCommand::NAME,
                'summary' => ReportCommand::SUMMARY,
                'group' => ReportCommand::GROUP,
                'hidden' => ReportCommand::HIDDEN,
                'arguments' => ReportCommand::ARGUMENTS,
                'options' => ReportCommand::OPTIONS,
                'scope' => ReportCommand::SCOPE,
            ]);
    }
}
PHP;
    }
}
