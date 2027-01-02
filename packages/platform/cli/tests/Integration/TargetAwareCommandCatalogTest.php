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
use PHPUnit\Framework\Attributes\DataProvider;

final class TargetAwareCommandCatalogTest extends CliIntegrationTestCase
{
    private const array CONSOLE = [
        'core.foundation',
        'core.kernel',
        'platform.cli',
        'platform.errors',
        'platform.logging',
        'platform.redaction',
    ];
    private const array WEB = [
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
    private const array WORKER = ['core.foundation', 'core.kernel', 'platform.logging', 'platform.redaction'];
    private const array OBSERVABILITY = ['platform.metrics', 'platform.tracing'];
    private const array PROJECT_COMMANDS = ['doctor', 'help', 'list', 'workflow:list', 'workflow:run'];
    private const array KERNEL_COMMANDS = [
        'cache:verify',
        'config:compile',
        'config:debug',
        'config:hash',
        'config:validate',
        'debug:modules',
    ];

    /**
     * @param array<string, mixed> $config
     * @param array<string, list<string>|null> $plans
     * @param list<string> $routingTargets
     * @param array{array<string, mixed>, array<string, list<string>>}|null $previous
     */
    #[DataProvider('matrix')]
    public function testActualCatalogAvailabilityMatrix(
        array $config,
        array $plans,
        array $routingTargets,
        bool $workerStart,
        int $count,
        bool $application = false,
        ?array $previous = null,
    ): void {
        $installed = self::moduleUnion($previous[1] ?? $plans);
        $root = self::installation($installed);
        try {
            if ($application) {
                self::application($root);
            }
            if ($previous !== null) {
                self::configuration($root, $previous[0]);
                $before = self::probe($root);
                self::assertInstallationAndPlans($before, $installed, $previous[1]);
            }

            self::configuration($root, $config);
            $actual = self::probe($root);
            self::assertInstallationAndPlans($actual, $installed, $plans);
            $expected = self::expectedCatalog(
                self::sorted(\array_keys($plans)),
                $routingTargets,
                \in_array('platform.http', $installed, true),
                \in_array('platform.worker', $installed, true),
                $workerStart,
                $application,
            );
            self::assertCount($count, $expected);
            self::assertCatalog($expected, $actual);
            self::assertDiscovery($root, $actual['catalog']);
            self::assertNoRuntimeArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    /** Independently specified target-local closures; never read the preset under test for expectations. */
    public static function matrix(): iterable
    {
        $c = self::CONSOLE;
        $w = self::WEB;
        $j = self::WORKER;
        $h = [...$j, 'platform.worker'];
        $http = [
            ...$j,
            'platform.errors',
            'platform.http',
            'platform.http-app',
            'platform.problem-details',
            'platform.routing',
        ];
        $web = ['console' => $c, 'web' => $w];
        $httpTargets = ['api' => $w, 'console' => $c, 'web' => $w];
        $all = [...$httpTargets, 'worker' => $h];
        $hybrid = ['activeTargets' => ['api', 'console', 'web', 'worker'], 'preset' => 'hybrid'];

        yield 'console' => [['activeTargets' => ['console']], ['console' => $c], [], false, 11];
        yield 'web-only' => [['activeTargets' => ['web']], $web, ['web'], false, 16];
        yield 'omitted-membership' => [[], $web, ['web'], false, 16];
        yield 'console-web' => [['activeTargets' => ['console', 'web']], $web, ['web'], false, 16];
        yield 'api-console-web' => [
            ['activeTargets' => ['api', 'console', 'web']],
            $httpTargets,
            ['api', 'web'],
            false,
            16,
        ];
        yield 'console-routing-exclusion' => [
            [
                'activeTargets' => ['api', 'console', 'web'],
                'moduleOverrides' => ['console' => ['exclude' => ['platform.routing']]],
            ],
            $httpTargets,
            [],
            false,
            14,
        ];

        foreach (['micro', 'express', 'hybrid', 'enterprise'] as $preset) {
            $enterprise = $preset === 'enterprise' ? self::OBSERVABILITY : [];
            $start = \in_array($preset, ['hybrid', 'enterprise'], true);
            yield 'worker-' . $preset => [
                ['activeTargets' => ['worker'], 'preset' => $preset],
                ['console' => [...$c, ...$enterprise], 'worker' => [...($start ? $h : $j), ...$enterprise]],
                [],
                $start,
                $start ? 15 : 11,
            ];
            if (!$start) {
                yield 'explicit-worker-' . $preset => [
                    [
                        'activeTargets' => ['worker'],
                        'preset' => $preset,
                        'moduleOverrides' => ['worker' => ['include' => ['platform.worker']]],
                    ],
                    ['console' => $c, 'worker' => $h],
                    [],
                    true,
                    15,
                ];
                continue;
            }
            yield 'all-' . $preset => [
                \array_replace($hybrid, ['preset' => $preset]),
                [
                    'api' => [...$w, ...$enterprise],
                    'console' => [...$c, ...$enterprise],
                    'web' => [...$w, ...$enterprise],
                    'worker' => [...$h, ...$enterprise],
                ],
                ['api', 'web'],
                true,
                20,
            ];
            yield 'http-targets-' . $preset => [
                ['activeTargets' => ['api', 'console', 'web'], 'preset' => $preset],
                [
                    'api' => [...$w, ...$enterprise],
                    'console' => [...$c, ...$enterprise],
                    'web' => [...$w, ...$enterprise],
                ],
                ['api', 'web'],
                false,
                16,
            ];
        }

        yield 'worker-http-app' => [
            [
                'activeTargets' => ['worker'],
                'preset' => 'hybrid',
                'moduleOverrides' => ['worker' => ['include' => ['platform.http-app']]],
            ],
            ['console' => $c, 'worker' => [...$http, 'platform.worker']],
            [],
            true,
            18,
        ];
        foreach ([['web'], ['api'], ['api', 'web']] as $owners) {
            $plans = $httpTargets;
            $overrides = [];
            foreach ($owners as $owner) {
                $plans[$owner][] = 'platform.worker';
                $overrides[$owner] = ['include' => ['platform.worker']];
            }
            yield 'worker-in-' . \implode('-', $owners) => [
                [
                    'activeTargets' => ['api', 'console', 'web'],
                    'preset' => 'hybrid',
                    'moduleOverrides' => $overrides,
                ],
                $plans,
                ['api', 'web'],
                false,
                19,
            ];
        }

        yield 'application-report' => [['activeTargets' => ['console']], ['console' => $c], [], false, 12, true];
        $excluded = \array_replace($hybrid, ['moduleOverrides' => ['worker' => ['exclude' => ['platform.worker']]]]);
        yield 'worker-excluded-fresh' => [$excluded, [...$httpTargets, 'worker' => $j], ['api', 'web'], false, 16];
        yield 'worker-excluded-after-installation' => [
            $excluded,
            [...$httpTargets, 'worker' => $j],
            ['api', 'web'],
            false,
            19,
            false,
            [$hybrid, $all],
        ];
        yield 'mixed-presets' => [
            [
                'activeTargets' => ['api', 'console', 'web', 'worker'],
                'preset' => 'micro',
                'presets' => ['api' => 'hybrid', 'web' => 'hybrid', 'console' => 'micro', 'worker' => 'micro'],
            ],
            [...$httpTargets, 'worker' => $j],
            ['api', 'web'],
            false,
            16,
        ];
        yield 'console-worker-exclusion' => [
            \array_replace($hybrid, ['moduleOverrides' => ['console' => ['exclude' => ['platform.worker']]]]),
            $all,
            ['api', 'web'],
            false,
            19,
        ];
        yield 'invalid-worker-after-installation' => [
            \array_replace($hybrid, ['moduleOverrides' => ['worker' => ['include' => ['test.missing']]]]),
            [...$httpTargets, 'worker' => null],
            ['api', 'web'],
            false,
            19,
            false,
            [$hybrid, $all],
        ];
        $console = ['activeTargets' => ['console']];
        $worker = ['activeTargets' => ['worker'], 'preset' => 'hybrid'];
        $workerHttp = \array_replace($worker, ['moduleOverrides' => ['worker' => ['include' => ['platform.http']]]]);
        yield 'installed-only-worker' => [
            $console,
            ['console' => $c],
            [],
            false,
            14,
            false,
            [$worker, ['console' => $c, 'worker' => $h]],
        ];
        yield 'installed-only-worker-and-http' => [
            $console,
            ['console' => $c],
            [],
            false,
            17,
            false,
            [$workerHttp, ['console' => $c, 'worker' => [...$h, 'platform.http']]],
        ];
        yield 'invalid-web-after-installation' => [
            ['activeTargets' => ['web'], 'moduleOverrides' => ['web' => ['include' => ['test.missing']]]],
            ['console' => $c, 'web' => null],
            [],
            false,
            14,
            false,
            [['activeTargets' => ['web']], $web],
        ];
        $httpOnly = [
            ['activeTargets' => ['worker'], 'moduleOverrides' => ['worker' => ['include' => ['platform.http']]]],
            ['console' => $c, 'worker' => [...$j, 'platform.http']],
        ];
        yield 'installed-only-http' => [$console, ['console' => $c], [], false, 14, false, $httpOnly];
        yield 'installed-only-http-console-exclusion' => [
            $console + ['moduleOverrides' => ['console' => ['exclude' => ['platform.http']]]],
            ['console' => $c],
            [],
            false,
            14,
            false,
            $httpOnly,
        ];
    }

    public function testProjectScopeFilteringPresentationAndHiddenHelpUseTheSameCatalog(): void
    {
        $plans = [
            'api' => self::WEB,
            'console' => self::CONSOLE,
            'web' => [...self::WEB, 'platform.test-catalog-owner'],
            'worker' => [...self::WORKER, 'platform.worker'],
        ];
        $root = self::installation(self::moduleUnion($plans));
        try {
            self::application($root, project: true);
            self::configuration($root, [
                'activeTargets' => ['api', 'console', 'web', 'worker'],
                'preset' => 'hybrid',
                'moduleOverrides' => ['web' => ['include' => ['platform.test-catalog-owner']]],
            ]);
            $actual = self::probe($root);
            self::assertInstallationAndPlans($actual, self::moduleUnion($plans), $plans);
            $expected = self::expectedCatalog(
                ['api', 'console', 'web', 'worker'],
                ['api', 'web'],
                true,
                true,
                true,
                true
            );
            $expected['report:project'] = self::scope('project', [], [], null, 'application');
            $expected['owner:project'] = self::scope('project', [], [], null, 'platform.test-catalog-owner');
            \ksort($expected, \SORT_STRING);
            self::assertCatalog($expected, $actual);
            self::assertDiscovery($root, $actual['catalog'], allFormats: true);

            $projects = [];
            foreach ($actual['catalog'] as $name => $entry) {
                if ($entry['scope'] === 'project') {
                    self::assertSame([], $entry['targets']);
                    $projects[] = $name;
                }
            }
            self::assertContains('doctor', $projects);
            self::assertContains('owner:project', $projects);
            self::assertContains('report:project', $projects);
            self::assertContains('maintenance:status', $projects);
            self::assertContains('worker:status', $projects);

            foreach (\array_keys($plans) as $target) {
                $filtered = \array_filter(
                    $actual['catalog'],
                    static fn (array $entry): bool => \in_array($target, $entry['targets'], true),
                );
                foreach ($projects as $name) {
                    self::assertArrayNotHasKey($name, $filtered);
                }
                self::assertList($root, $filtered, ['--target=' . $target], allFormats: true);
            }

            self::cliConfig($root, [
                'report:generate' => ['hidden' => true, 'summary' => 'Hidden report operation.'],
            ]);
            $hidden = self::probe($root);
            self::assertCatalog($expected, $hidden);
            self::assertTrue($hidden['catalog']['report:generate']['hidden']);
            self::assertSame('Hidden report operation.', $hidden['catalog']['report:generate']['summary']);
            self::assertDiscovery($root, $hidden['catalog'], allFormats: true);
            $visibleConsole = \array_filter(
                $hidden['catalog'],
                static fn (array $entry): bool => !$entry['hidden']
                    && \in_array('console', $entry['targets'], true),
            );
            self::assertArrayNotHasKey('report:generate', $visibleConsole);
            self::assertList($root, $visibleConsole, ['--target=console'], allFormats: true);
            self::assertNoRuntimeArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    public function testUnavailableRoutingOverrideRemainsUnappliedUntilWebResolutionIsRestored(): void
    {
        $plans = ['console' => self::CONSOLE, 'web' => self::WEB];
        $root = self::installation(self::moduleUnion($plans));
        try {
            $valid = ['activeTargets' => ['web']];
            self::configuration($root, $valid);
            self::cliConfig(
                $root,
                ['routes:compile' => ['summary' => 'Publish selected routes.', 'group' => 'operations']],
            );
            $bytes = \file_get_contents($root . '/apps/console/config/cli.php');
            self::assertIsString($bytes);
            $initial = self::probe($root);
            self::assertSame('Publish selected routes.', $initial['catalog']['routes:compile']['summary']);
            self::configuration($root, $valid + ['moduleOverrides' => ['web' => ['include' => ['test.missing']]]]);
            $failed = self::probe($root);
            self::assertInstallationAndPlans(
                $failed,
                self::moduleUnion($plans),
                ['console' => self::CONSOLE, 'web' => null],
            );
            self::assertCatalog(self::expectedCatalog(['console', 'web'], [], true, false, false), $failed);
            self::assertDiscovery($root, $failed['catalog']);
            self::assertSafeFailure(
                self::cli($root, ['help', 'routes:compile', '--format=plain']),
                'CORETSIA_CLI_INPUT_INVALID: cli-command-unknown',
            );
            foreach (['api', 'worker', 'unknown'] as $target) {
                self::assertSafeFailure(
                    self::cli($root, ['list', '--target=' . $target, '--format=plain']),
                    'CORETSIA_CLI_INPUT_INVALID: cli-target-invalid',
                );
            }
            $diagnostic = self::cli($root, ['debug:modules', '--target=web', '--format=json']);
            self::assertSame(1, $diagnostic['exit'], $diagnostic['stderr']);
            $payload = self::jsonRecord($diagnostic['stdout'])['data']['records'][0]['payload'];
            self::assertSame('selected-root-module-missing', $payload['reason']);
            self::assertSame('web', $payload['app_target']);
            $console = self::cli($root, ['debug:modules', '--target=console', '--format=json']);
            self::assertSame(0, $console['exit'], $console['stderr']);
            self::assertSame(
                'success',
                self::jsonRecord($console['stdout'])['data']['records'][0]['payload']['outcome'],
            );

            self::configuration($root, $valid);
            $restored = self::probe($root);
            self::assertSame($initial['catalog'], $restored['catalog']);
            self::assertSame($bytes, \file_get_contents($root . '/apps/console/config/cli.php'));
            self::assertDiscovery($root, $restored['catalog']);
            self::assertNoRuntimeArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    public function testDuplicateAndMalformedCommandMetadataFailClosedBeforeConstruction(): void
    {
        $root = self::installation(self::CONSOLE);
        try {
            self::configuration($root, ['activeTargets' => ['console']]);
            self::application($root);
            self::assertCount(12, self::probe($root)['catalog']);
            foreach (
                [
                    'DuplicateProvider' => 'command-name-collision',
                    'InvalidProvider' => 'command-meta-schema-invalid',
                ] as $provider => $reason
            ) {
                self::application($root, provider: $provider);
                $actual = self::probe($root);
                self::assertSame(['error' => 'CORETSIA_CLI_INVALID_COMMAND_META', 'reason' => $reason], $actual);
                foreach (['list', 'help'] as $command) {
                    self::assertSafeFailure(
                        self::cli($root, [$command, '--format=json']),
                        'CORETSIA_CLI_HOST_BOOT_FAILED: host-boot-failed'
                    );
                }
                self::assertFileDoesNotExist($root . '/constructed.txt');
            }
            self::assertNoRuntimeArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    private static function scope(
        string $kind,
        array $static,
        array $effective,
        ?string $selector,
        string $owner,
    ): array {
        return [
            'scope' => $kind,
            'static' => $static,
            'targets' => $effective,
            'selector' => $selector,
            'owner' => $owner,
        ];
    }

    private static function expectedCatalog(
        array $targets,
        array $routing,
        bool $http,
        bool $worker,
        bool $startup,
        bool $application = false,
    ): array {
        $expected = [];
        foreach (self::PROJECT_COMMANDS as $name) {
            $expected[$name] = self::scope('project', [], [], null, 'platform.cli');
        }
        foreach (self::KERNEL_COMMANDS as $name) {
            $expected[$name] = self::scope(
                'target',
                ['api', 'console', 'web', 'worker'],
                $targets,
                'target',
                'platform.cli',
            );
        }
        if ($routing !== []) {
            foreach (['routes:compile', 'routes:validate'] as $name) {
                $expected[$name] = self::scope('target', ['api', 'web'], $routing, 'app', 'platform.routing');
            }
        }
        if ($http) {
            foreach (['maintenance:disable', 'maintenance:enable', 'maintenance:status'] as $name) {
                $expected[$name] = self::scope('project', [], [], null, 'platform.http');
            }
        }
        if ($worker) {
            foreach (['worker:health', 'worker:status', 'worker:stop'] as $name) {
                $expected[$name] = self::scope('project', [], [], null, 'platform.worker');
            }
        }
        if ($startup) {
            $expected['worker:start'] = self::scope('target', ['worker'], ['worker'], null, 'platform.worker');
        }
        if ($application) {
            $expected['report:generate'] = self::scope('console', ['console'], ['console'], null, 'application');
        }
        \ksort($expected, \SORT_STRING);

        return $expected;
    }

    private static function assertCatalog(array $expected, array $actual): void
    {
        self::assertSame([], $actual['eager']);
        self::assertSame($actual['tags'], \array_values(\array_unique($actual['tags'])));
        $scopes = [];
        foreach ($actual['catalog'] as $name => $entry) {
            $scopes[$name] = \array_intersect_key($entry, self::scope('', [], [], null, ''));
            self::assertContains($entry['service'], $actual['tags']);
        }
        self::assertSame($expected, $scopes);
    }

    private static function assertInstallationAndPlans(array $actual, array $installed, array $plans): void
    {
        self::assertSame($installed, $actual['manifest']);
        self::assertSame(self::sorted(\array_keys($plans)), $actual['projectTargets']);
        foreach (['platform.http', 'platform.routing', 'platform.worker'] as $owner) {
            $present = \in_array($owner, $installed, true);
            self::assertSame([$present, $present, $present], $actual['physical'][$owner]);
        }
        foreach ($plans as $target => $enabled) {
            self::assertSame(
                $enabled === null
                    ? ['outcome' => 'handled_error', 'reason' => 'selected-root-module-missing', 'enabled' => []]
                    : ['outcome' => 'success', 'reason' => null, 'enabled' => self::sorted($enabled)],
                $actual['plans'][$target],
                $target,
            );
        }
        self::assertSame(self::sorted($plans['console']), $actual['console']);
    }

    private static function assertDiscovery(string $root, array $catalog, bool $allFormats = false): void
    {
        $visible = \array_filter($catalog, static fn (array $entry): bool => !$entry['hidden']);
        self::assertList($root, $visible, [], $allFormats);
        $expected = self::rows($visible, withGroup: true);
        self::assertSame(
            $expected,
            self::byName(self::payload(self::cli($root, ['help', '--format=json']))['commands']),
        );
        if ($allFormats) {
            self::assertSame($expected, self::byName(self::plain($root, ['help'])['commands']));
            self::assertTable($root, ['help'], $expected, withGroup: true);
        }
        foreach ($catalog as $name => $entry) {
            // General help covers the full matrix; detailed help is exercised
            // for each owner kind and hidden commands without spawning a
            // process for every native command in every matrix case.
            if (!$allFormats && $name !== 'report:generate' && !$entry['hidden']) {
                continue;
            }
            $detail = self::payload(self::cli($root, ['help', $name, '--format=json']));
            $row = self::rows([$name => $entry], withGroup: true)[$name];
            self::assertSame($row, \array_intersect_key($detail, $row));
        }
    }

    private static function assertList(string $root, array $catalog, array $arguments, bool $allFormats): void
    {
        $tokens = ['list', ...$arguments];
        $expected = self::rows($catalog);
        $groups = self::payload(self::cli($root, [...$tokens, '--format=json']))['groups'];
        self::assertSame($expected, self::byName(\array_merge([], ...\array_values($groups))));
        foreach ($groups as $group => $entries) {
            foreach ($entries as $entry) {
                self::assertSame($catalog[$entry['name']]['group'], $group);
            }
        }
        if ($allFormats) {
            self::assertSame($groups, self::plain($root, $tokens)['groups']);
            self::assertTable($root, $tokens, $expected);
        }
    }

    private static function rows(array $catalog, bool $withGroup = false): array
    {
        $rows = [];
        foreach ($catalog as $name => $entry) {
            $rows[$name] = [
                ...($withGroup ? ['group' => $entry['group']] : []),
                'name' => $name,
                'owner' => $entry['owner'],
                'scope' => $entry['scope'],
                'selector' => $entry['selector'],
                'summary' => $entry['summary'],
                'targets' => $entry['targets'],
            ];
        }
        \ksort($rows, \SORT_STRING);

        return $rows;
    }

    private static function byName(array $rows): array
    {
        $byName = \array_column($rows, null, 'name');
        self::assertCount(\count($rows), $byName);
        \ksort($byName, \SORT_STRING);

        return $byName;
    }

    private static function assertTable(string $root, array $tokens, array $rows, bool $withGroup = false): void
    {
        $result = self::cli($root, [...$tokens, '--format=table']);
        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('', $result['stderr']);
        $actual = [];
        foreach (\explode("\n", $result['stdout']) as $line) {
            if (!\str_starts_with($line, '|')) {
                continue;
            }
            $cells = \array_map('trim', \explode('|', \substr($line, 1, -1)));
            $name = $cells[$withGroup ? 1 : 0];
            if ($name === 'name') {
                continue;
            }
            self::assertArrayHasKey($name, $rows);
            self::assertArrayNotHasKey($name, $actual);
            $actual[$name] = $cells;
        }
        self::assertEqualsCanonicalizing(\array_keys($rows), \array_keys($actual));
        foreach ($rows as $name => $row) {
            self::assertSame([
                ...($withGroup ? [$row['group']] : []),
                $name,
                $row['summary'],
                $row['scope'],
                $row['targets'] === [] ? '[]' : \implode(', ', $row['targets']),
                $row['selector'] === null ? ($row['scope'] === 'target' ? 'fixed' : 'none') : '--' . $row['selector'] . ' (required)',
                $row['owner'],
            ], $actual[$name]);
        }
    }

    private static function payload(array $result): array
    {
        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('', $result['stderr']);
        $records = self::jsonRecord($result['stdout'])['data']['records'];
        self::assertCount(1, $records);
        self::assertSame('json', $records[0]['type']);

        return $records[0]['payload'];
    }

    private static function plain(string $root, array $tokens): array
    {
        $result = self::cli($root, [...$tokens, '--format=plain']);
        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('', $result['stderr']);

        return \json_decode($result['stdout'], true, flags: \JSON_THROW_ON_ERROR);
    }

    private static function cli(string $root, array $tokens): array
    {
        return self::execute(
            $root . '/vendor/bin/coretsia',
            [...$tokens, '--color=never'],
            $root,
            ['CORETSIA_TEST_CATALOG_CONSTRUCTED' => $root . '/constructed.txt'],
        );
    }

    private static function sorted(array $values): array
    {
        \sort($values, \SORT_STRING);

        return $values;
    }

    private static function moduleUnion(array $plans): array
    {
        return self::sorted(\array_values(\array_unique(\array_merge([], ...\array_values(\array_filter($plans))))));
    }

    private static function configuration(string $root, array $config): void
    {
        self::phpFile($root . '/config/app.php', $config);
        self::phpFile($root . '/apps/console/config/logging.php', ['driver' => 'null']);
        if (!\is_file($root . '/apps/console/config/cli.php')) {
            self::cliConfig($root, []);
        }
    }

    private static function cliConfig(string $root, array $overrides): void
    {
        self::phpFile($root . '/apps/console/config/cli.php', [
            'commands' => ['overrides' => $overrides],
            'output' => ['table' => ['max_width' => 240]],
        ]);
    }

    private static function phpFile(string $path, array $value): void
    {
        self::write($path, '<?php return ' . \var_export($value, true) . ';' . "\n");
    }

    private static function assertNoRuntimeArtifacts(string $root): void
    {
        foreach (['api', 'console', 'web', 'worker'] as $target) {
            self::assertDirectoryDoesNotExist($root . '/var/cache/' . $target);
        }
        self::assertFileDoesNotExist($root . '/constructed.txt');
    }

    /**
     * Materialize an exact installed-metadata fixture, not the monorepo's
     * Composer installation. Resolve only the selected packages' actual
     * Composer requirements and copy their runtime files into this consumer.
     * No monorepo loader or installed dataset is loaded by either subprocess.
     *
     * @param list<string> $modules
     */
    private static function installation(array $modules): string
    {
        $root = self::temporaryRoot('target-catalog');
        try {
            $vendor = $root . '/vendor';
            $packages = [];
            $versions = [];
            $autoload = [];
            $files = [];
            $queue = [];
            foreach ($modules as $module) {
                $queue[] = 'coretsia/' . \str_replace('.', '-', $module);
            }
            while ($queue !== []) {
                $name = \array_shift($queue);
                if (isset($packages[$name])) {
                    continue;
                }
                $destination = $vendor . '/' . $name;
                if ($name === 'coretsia/platform-test-catalog-owner') {
                    $metadata = self::ownerPackage($destination);
                    $version = '0.0.0.0';
                    $prettyVersion = '0.0.0';
                    $reference = null;
                } else {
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
                }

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

            $name = 'fixture/target-catalog';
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

    private static function probe(string $root): array
    {
        $result = self::execute(
            $root . '/catalog-probe.php',
            cwd: $root,
            environment: ['CORETSIA_TEST_CATALOG_CONSTRUCTED' => $root . '/constructed.txt'],
        );
        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('', $result['stderr']);

        return \json_decode($result['stdout'], true, flags: \JSON_THROW_ON_ERROR);
    }

    private static function probeSource(): string
    {
        return <<<'PROBE'
<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsRequest;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Module\ComposerInstalledMetadataProvider;
use Coretsia\Kernel\Module\ComposerManifestReader;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException;

require __DIR__ . '/vendor/autoload.php';

if (\count(InstalledVersions::getAllRawData()) !== 1) {
    throw new \LogicException('test-installed-metadata-not-isolated');
}

try {
    $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput(__DIR__));
    if (!$host instanceof Container) {
        throw new \LogicException('test-expected-canonical-container');
    }
    $plan = $host->get(ModulePlan::class);
    if ($plan->app() !== 'console' || !$plan->hasEnabledModule('platform.cli')) {
        throw new \LogicException('test-console-role-missing');
    }
    $context = $host->get(CommandAvailabilityContextInterface::class);
    $tags = \array_map(
        static fn ($tag): string => $tag->id(),
        $host->get(TagRegistry::class)->all(ReservedTags::CLI_COMMAND),
    );
    $catalog = $host->get(CommandCatalog::class);
    $entries = [];
    foreach ($catalog->descriptors() as $name => $descriptor) {
        $entries[$name] = [
            'scope' => $descriptor->scope()->kind(),
            'static' => $descriptor->scope()->targets(),
            'targets' => $descriptor->effectiveTargets(),
            'selector' => $descriptor->scope()->selector(),
            'owner' => $descriptor->owner(),
            'group' => $descriptor->group(),
            'summary' => $descriptor->summary(),
            'hidden' => $descriptor->hidden(),
            'service' => $descriptor->serviceId(),
        ];
    }
    \ksort($entries, \SORT_STRING);

    // Inspect only the actual cached instances, not serviceIds() or get(),
    // which cannot prove that discovery did not construct a command.
    $resolved = new \ReflectionProperty(Container::class, 'resolved')->getValue($host);
    $eager = \array_values(\array_intersect($tags, \array_keys($resolved)));
    $ops = $host->get(KernelOpsInterface::class);
    $plans = [];
    foreach ($context->projectTargets() as $target) {
        $result = $ops->debugModules(new KernelOpsRequest($target));
        $plans[$target] = [
            'outcome' => $result->outcome(),
            'reason' => $result->reason(),
            'enabled' => $result->data()['enabled'] ?? [],
        ];
    }
    $physical = [];
    foreach ([
        'platform.http' => 'Coretsia\\Platform\\Http\\Console\\MaintenanceStatusCommand',
        'platform.routing' => 'Coretsia\\Platform\\Routing\\Console\\RoutesCompileCommand',
        'platform.worker' => 'Coretsia\\Platform\\Worker\\Console\\WorkerStartCommand',
    ] as $module => $command) {
        $package = 'coretsia/' . \str_replace('.', '-', $module);
        $path = __DIR__ . '/vendor/' . $package;
        $physical[$module] = [
            InstalledVersions::isInstalled($package),
            \is_file($path . '/composer.json')
                && \realpath(InstalledVersions::getInstallPath($package)) === \realpath($path),
            \class_exists($command),
        ];
    }
    $manifest = new ComposerManifestReader(new ComposerInstalledMetadataProvider())->read();
    echo \json_encode([
        'catalog' => $entries,
        'eager' => $eager,
        'tags' => $tags,
        'projectTargets' => $context->projectTargets(),
        'plans' => $plans,
        'console' => \array_map(static fn ($id): string => $id->value(), $plan->enabled()),
        'manifest' => $manifest->ids(),
        'physical' => $physical,
    ], \JSON_THROW_ON_ERROR);
} catch (\Throwable $exception) {
    for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
        if ($cause instanceof InvalidCommandTagMetaException) {
            echo \json_encode(['error' => $cause->errorCode(), 'reason' => $cause->reason()], \JSON_THROW_ON_ERROR);
            exit(0);
        }
    }

    throw $exception;
}
PROBE;
    }

    private static function application(string $root, bool $project = false, string $provider = 'ReportProvider'): void
    {
        self::write(
            $root . '/apps/ReportCommands.php',
            self::commandFixture('Fixture\\Report', 'report:generate', 'console'),
        );
        $providers = ['Fixture\\Report\\' . $provider];
        $requires = "require_once __DIR__ . '/ReportCommands.php';\n";
        if ($project) {
            self::write(
                $root . '/apps/ProjectCommands.php',
                self::commandFixture('Fixture\\Project', 'report:project', 'project'),
            );
            $requires .= "require_once __DIR__ . '/ProjectCommands.php';\n";
            $providers[] = 'Fixture\\Project\\ReportProvider';
        }
        self::write(
            $root . '/apps/providers.php',
            "<?php\n" . $requires . 'return ' . \var_export(['console' => $providers], true) . ";\n",
        );
    }

    private static function ownerPackage(string $destination): array
    {
        // Deliberate test-only owner: the real enabled-contribution admission
        // path, with a general project operation rather than a target selector.
        $metadata = [
            'name' => 'coretsia/platform-test-catalog-owner',
            'type' => 'library',
            'require' => ['coretsia/core-contracts' => '*', 'coretsia/core-foundation' => '*'],
            'autoload' => ['files' => ['src/Commands.php']],
            'extra' => [
                'coretsia' => [
                    'kind' => 'runtime',
                    'moduleId' => 'platform.test-catalog-owner',
                    'providers' => [],
                    'requires' => ['core.foundation'],
                    'conflicts' => [],
                    'consoleProviders' => [
                        ['providerClass' => 'Fixture\\Owner\\ReportProvider', 'availability' => 'enabled'],
                    ],
                ],
            ],
        ];
        self::write($destination . '/composer.json', \json_encode($metadata, \JSON_THROW_ON_ERROR));
        self::write(
            $destination . '/src/Commands.php',
            self::commandFixture('Fixture\\Owner', 'owner:project', 'project'),
        );

        return $metadata;
    }

    private static function commandFixture(string $namespace, string $name, string $kind): string
    {
        return \strtr(
            <<<'FIXTURE'
<?php

declare(strict_types=1);

namespace __NAMESPACE__;

use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Contracts\Cli\Output\OutputInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Tag\ReservedTags;

class ReportCommand implements CommandInterface
{
    public const string NAME = __NAME__;
    public const string SUMMARY = 'Generate a report.';
    public const string GROUP = 'reports';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [];
    public const array SCOPE = ['kind' => __KIND__, 'targets' => __TARGETS__, 'selector' => null];

    public function __construct()
    {
        $marker = \getenv('CORETSIA_TEST_CATALOG_CONSTRUCTED');
        if (\is_string($marker)) {
            \file_put_contents($marker, static::class . "\n", \FILE_APPEND);
        }

        throw new \LogicException('catalog-discovery-must-not-construct-report-command');
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        throw new \LogicException('catalog-discovery-must-not-execute-report-command');
    }
}

final class DuplicateReportCommand extends ReportCommand
{
}

class ReportProvider implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $this->command($definitions, ReportCommand::class);
    }

    /** @param class-string<ReportCommand> $command */
    protected function command(ContainerDefinitionBuilder $definitions, string $command, bool $invalid = false): void
    {
        $definitions->classService($command, $command)->tag(ReservedTags::CLI_COMMAND, $command, meta: [
            'name' => $command::NAME,
            'summary' => $command::SUMMARY,
            'group' => $command::GROUP,
            'hidden' => $command::HIDDEN,
            'arguments' => $command::ARGUMENTS,
            'options' => $command::OPTIONS,
            'scope' => $invalid ? ['kind' => 'project', 'targets' => [['app' => 'web']], 'selector' => null] : $command::SCOPE,
        ]);
    }
}

final class DuplicateProvider extends ReportProvider
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        parent::define($definitions, $context);
        $this->command($definitions, DuplicateReportCommand::class);
    }
}

final class InvalidProvider extends ReportProvider
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $this->command($definitions, ReportCommand::class, invalid: true);
    }
}
FIXTURE,
            [
                '__NAMESPACE__' => $namespace,
                '__NAME__' => \var_export($name, true),
                '__KIND__' => \var_export($kind, true),
                '__TARGETS__' => $kind === 'console' ? "[['app' => 'console']]" : '[]',
            ],
        );
    }
}
