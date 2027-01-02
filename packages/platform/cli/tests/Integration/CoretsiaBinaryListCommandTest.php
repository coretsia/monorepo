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

use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Platform\Cli\Catalog\CommandAvailabilityResolver;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Catalog\CommandOverrides;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Command\DoctorCommand;
use Coretsia\Platform\Cli\Command\HelpCommand;
use Coretsia\Platform\Cli\Command\ListCommand;
use Coretsia\Platform\Cli\Input\ArgvInput;
use Coretsia\Platform\Cli\Output\Ansi\AnsiDecorator;
use Coretsia\Platform\Cli\Output\CommandOutputBuffer;
use Coretsia\Platform\Cli\Output\Formatter\TableFormatter;
use Coretsia\Platform\Cli\Provider\CliServiceProvider;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalCommandServiceProvider;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalModeCommand;
use Coretsia\Platform\Cli\Tests\Integration\Support\CliIntegrationTestCase;

final class CoretsiaBinaryListCommandTest extends CliIntegrationTestCase
{
    public function testComposerProxyAndSkeletonWrapperProduceIdenticalJsonAndTableOutput(): void
    {
        $root = self::consumer();
        try {
            foreach ([['--format=json'], ['--format=table', '--color=never']] as $arguments) {
                $argv = ['list', ...$arguments];
                $proxy = self::execute($root . '/vendor/bin/coretsia', $argv);
                $wrapper = self::execute($root . '/coretsia', $argv, self::repositoryRoot());
                self::assertSame(0, $proxy['exit'], $proxy['stderr']);
                self::assertSame($proxy['exit'], $wrapper['exit']);
                self::assertSame($proxy['stdout'], $wrapper['stdout']);

                $records = self::assertEquivalentJsonlDiagnostics(
                    $proxy['stderr'],
                    $wrapper['stderr'],
                );
                self::assertNotEmpty($records);

                foreach ([$proxy['stderr'], $wrapper['stderr']] as $diagnostics) {
                    self::assertStringNotContainsString($root, $diagnostics);
                    self::assertStringNotContainsString('Stack trace', $diagnostics);
                }
                if ($arguments[0] === '--format=json') {
                    $record = self::jsonRecord($proxy['stdout']);
                    $groups = $record['data']['records'][0]['payload']['groups'];
                    self::assertArrayHasKey('core', $groups);
                    self::assertArrayHasKey('config', $groups);
                    self::assertArrayHasKey('routes', $groups);

                    foreach ($groups as $entries) {
                        foreach ($entries as $entry) {
                            self::assertSame(
                                ['name', 'owner', 'scope', 'selector', 'summary', 'targets'],
                                \array_keys($entry),
                            );
                        }
                    }

                    $core = \array_column($groups['core'], null, 'name');

                    foreach ([DoctorCommand::class, HelpCommand::class, ListCommand::class] as $class) {
                        self::assertSame([
                            'name' => $class::NAME,
                            'owner' => 'platform.cli',
                            'scope' => 'project',
                            'selector' => null,
                            'summary' => $class::SUMMARY,
                            'targets' => [],
                        ], $core[$class::NAME]);
                    }

                    $config = \array_column($groups['config'], null, 'name');
                    self::assertSame([
                        'name' => 'config:compile',
                        'owner' => 'platform.cli',
                        'scope' => 'target',
                        'selector' => 'target',
                        'summary' => 'Compile and atomically publish one runtime artifact generation.',
                        'targets' => ['console', 'web'],
                    ], $config['config:compile']);

                    $routes = \array_column($groups['routes'], null, 'name');
                    self::assertSame([
                        'name' => 'routes:compile',
                        'owner' => 'platform.routing',
                        'scope' => 'target',
                        'selector' => 'app',
                        'summary' => 'Compile and publish a target-local routes artifact.',
                        'targets' => ['web'],
                    ], $routes['routes:compile']);
                } else {
                    self::assertStringNotContainsString("\x1B", $proxy['stdout']);
                    foreach (\explode("\n", \rtrim($proxy['stdout'], "\n")) as $line) {
                        self::assertLessThanOrEqual(120, \strlen($line), $line);
                    }
                    foreach (['doctor', 'help', 'list', 'config:compile', 'cache:verify'] as $command) {
                        self::assertStringContainsString($command, $proxy['stdout']);
                    }
                }
            }
            self::assertNoArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    public function testListFiltersEffectiveProjectTargetsWithoutBootingDestinationApplications(): void
    {
        $root = self::consumer();

        try {
            foreach ([false, true] as $invalidWeb) {
                $config = ['activeTargets' => ['web']];

                if ($invalidWeb) {
                    $config['moduleOverrides'] = [
                        'web' => [
                            'include' => ['test.missing'],
                            'exclude' => [],
                        ],
                    ];
                }

                self::write(
                    $root . '/config/app.php',
                    '<?php return ' . \var_export($config, true) . ';',
                );

                $result = self::execute(
                    $root . '/vendor/bin/coretsia',
                    ['list', '--format=json'],
                );

                self::assertSame(0, $result['exit'], $result['stderr']);

                $groups = self::jsonRecord($result['stdout'])['data']['records'][0]['payload']['groups'];
                $configCommands = \array_column($groups['config'], null, 'name');

                self::assertSame(
                    ['console', 'web'],
                    $configCommands['config:compile']['targets'],
                );

                if ($invalidWeb) {
                    self::assertArrayNotHasKey('routes', $groups);
                } else {
                    $routes = \array_column($groups['routes'], null, 'name');
                    self::assertSame(['web'], $routes['routes:compile']['targets']);
                }

                foreach (['console', 'web'] as $target) {
                    $arguments = ['list', '--target=' . $target, '--format=json'];
                    $proxy = self::execute($root . '/vendor/bin/coretsia', $arguments);
                    $wrapper = self::execute($root . '/coretsia', $arguments, self::repositoryRoot());

                    self::assertSame(0, $proxy['exit'], $proxy['stderr']);
                    self::assertSame($proxy['exit'], $wrapper['exit']);
                    self::assertSame($proxy['stdout'], $wrapper['stdout']);

                    $filtered = self::jsonRecord($proxy['stdout'])['data']['records'][0]['payload']['groups'];
                    $expected = [];

                    foreach ($groups as $group => $entries) {
                        $applicable = \array_values(
                            \array_filter(
                                $entries,
                                static fn (array $entry): bool => \in_array($target, $entry['targets'], true),
                            ),
                        );

                        if ($applicable !== []) {
                            $expected[$group] = $applicable;
                        }
                    }

                    self::assertSame($expected, $filtered);
                    self::assertArrayNotHasKey('core', $filtered);

                    $filteredConfig = \array_column($filtered['config'], null, 'name');
                    self::assertSame(
                        ['console', 'web'],
                        $filteredConfig['config:compile']['targets'],
                    );
                }

                foreach (['api', 'worker', 'unknown'] as $target) {
                    $rejected = self::execute(
                        $root . '/vendor/bin/coretsia',
                        ['list', '--target=' . $target, '--format=plain', '--color=never'],
                    );

                    self::assertSame(1, $rejected['exit']);
                    self::assertSame('', $rejected['stdout']);

                    $diagnostic = 'CORETSIA_CLI_INPUT_INVALID: cli-target-invalid' . "\n";
                    self::assertStringEndsWith($diagnostic, $rejected['stderr']);

                    $diagnostics = \substr($rejected['stderr'], 0, -\strlen($diagnostic));
                    $records = $diagnostics === '' ? [] : self::jsonlDiagnostics($diagnostics);

                    self::assertNotContains('cli.command', \array_column($records, 'message'));
                    self::assertStringNotContainsString($root, $rejected['stderr']);
                }

                self::assertSame($config, require $root . '/config/app.php');
                self::assertNoArtifacts($root);
                self::assertDirectoryDoesNotExist($root . '/var/cache/web');
                self::assertDirectoryDoesNotExist($root . '/var/cache/api');
                self::assertDirectoryDoesNotExist($root . '/var/cache/worker');
            }
        } finally {
            self::removeTree($root);
        }
    }

    public function testBinaryListDoesNotConstructRegisteredApplicationCommand(): void
    {
        $root = self::consumer();

        try {
            foreach (
                [
                    'ExternalOwnerService.php',
                    'ExternalOwnerCommand.php',
                    'ExternalOwnerServiceProvider.php',
                ] as $fixture
            ) {
                self::write(
                    $root . '/apps/' . $fixture,
                    (string) \file_get_contents(__DIR__ . '/Support/' . $fixture),
                );
            }

            self::write(
                $root . '/apps/providers.php',
                <<<'PHP'
<?php

use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalOwnerCommand;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalOwnerServiceProvider;

require_once __DIR__ . '/ExternalOwnerService.php';
require_once __DIR__ . '/ExternalOwnerCommand.php';
require_once __DIR__ . '/ExternalOwnerServiceProvider.php';

\register_shutdown_function(static function (): void {
    \file_put_contents(
        __DIR__ . '/command-calls.txt',
        ExternalOwnerCommand::$constructed . ':' . ExternalOwnerCommand::$executed,
    );
});

return ['console' => [ExternalOwnerServiceProvider::class]];
PHP,
            );

            $result = self::execute(
                $root . '/vendor/bin/coretsia',
                ['list', '--format=json'],
            );

            self::assertSame(0, $result['exit'], $result['stderr']);

            $groups = self::jsonRecord($result['stdout'])['data']['records'][0]['payload']['groups'];

            self::assertSame([
                [
                    'name' => 'external:service',
                    'owner' => 'application',
                    'scope' => 'console',
                    'selector' => null,
                    'summary' => 'Dispatch an external owner service.',
                    'targets' => ['console'],
                ],
            ], $groups['external']);

            self::assertSame('0:0', \file_get_contents($root . '/apps/command-calls.txt'));

            self::assertNoArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    public function testListFailsClosedWhenConsoleModuleIsExplicitlyExcluded(): void
    {
        $root = self::consumer();
        try {
            self::excludeCli($root);
            $result = self::execute($root . '/vendor/bin/coretsia', ['list']);
            self::assertSafeFailure($result, 'CORETSIA_CLI_HOST_BOOT_FAILED: host-boot-failed');
            self::assertNoArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    public function testExternalCommandsKeepCatalogOrderAndCompleteSummariesInWrappedTables(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(new CliServiceProvider());
        $meta = [
            'name' => ExternalModeCommand::NAME,
            'summary' => ExternalModeCommand::SUMMARY,
            'group' => ExternalModeCommand::GROUP,
            'hidden' => ExternalModeCommand::HIDDEN,
            'arguments' => ExternalModeCommand::ARGUMENTS,
            'options' => ExternalModeCommand::OPTIONS,
            'scope' => ExternalModeCommand::SCOPE,
        ];
        $builder->tagRegistry()->add(ReservedTags::CLI_COMMAND, ExternalModeCommand::class, meta: $meta);
        $longSummary = \str_repeat('COMPLETE-SUMMARY-PART-', 5);
        $origins = [];

        foreach ($builder->tagRegistry()->all(ReservedTags::CLI_COMMAND) as $tag) {
            $external = $tag->id() === ExternalModeCommand::class;

            $origins[] = [
                'serviceId' => $tag->id(),
                'kind' => 'native',
                'moduleId' => $external ? 'test.external' : 'platform.cli',
                'providerClass' => $external
                    ? ExternalCommandServiceProvider::class
                    : CliServiceProvider::class,
                'enabledTargets' => [['app' => 'console']],
            ];
        }

        $context = new ConsoleCommandAvailabilityContext(
            projectTargets: [['app' => 'console'], ['app' => 'web']],
            serviceOrigins: $origins,
        );
        $catalog = new CommandCatalog(
            $builder->tagRegistry(),
            new CommandTagSchema(),
            new CommandOverrides(),
            [
                'external:mode' => ['summary' => $longSummary, 'group' => 'utilities'],
                'debug:modules' => ['hidden' => true],
            ],
            CommandAvailabilityResolver::reservedBuiltInServiceIds(),
            new CommandAvailabilityResolver($context),
        );
        $before = $catalog->descriptors();
        $buffer = new CommandOutputBuffer();
        $code = new ListCommand($catalog)->run(new ArgvInput(['list'], 'list', [], []), $buffer);
        self::assertSame(0, $code);
        $record = $buffer->finalize()->records()[0]['payload']['groups'];
        self::assertArrayHasKey('utilities', $record);
        self::assertSame([
            [
                'name' => 'external:mode',
                'owner' => 'test.external',
                'scope' => 'console',
                'selector' => null,
                'summary' => $longSummary,
                'targets' => ['console'],
            ],
        ], $record['utilities']);
        self::assertNotContains(
            'debug:modules',
            \array_merge(
                ...\array_map(
                    static fn (array $entries): array => \array_column($entries, 'name'),
                    \array_values($record),
                ),
            ),
        );
        foreach ($record as $group => $entries) {
            $canonical = [];
            foreach ($catalog->descriptors() as $descriptor) {
                if (!$descriptor->hidden() && $descriptor->group() === $group) {
                    $canonical[] = $descriptor->name();
                }
            }
            self::assertSame($canonical, \array_column($entries, 'name'));
        }
        $output = new CommandOutputBuffer();
        $output->json(['groups' => $record]);
        $table = new TableFormatter(60, new AnsiDecorator())->format($output->finalize(), false)->stdoutBytes();
        foreach (\explode("\n", $table) as $line) {
            self::assertLessThanOrEqual(60, \strlen($line), $line);
        }
        $summary = '';
        foreach (\explode("\n", $table) as $line) {
            if (\str_starts_with($line, '|')) {
                $cells = \explode('|', \trim($line, '|'));
                $summary .= \trim($cells[1] ?? '');
            }
        }
        self::assertStringContainsString($longSummary, $summary);
        self::assertSame(1, \substr_count($summary, $longSummary));
        self::assertStringNotContainsString('...', $summary);
        self::assertSame($before, $catalog->descriptors());
    }
}
