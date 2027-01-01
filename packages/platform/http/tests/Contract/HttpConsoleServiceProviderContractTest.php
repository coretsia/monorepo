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

namespace Coretsia\Platform\Http\Tests\Contract;

use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Contracts\Cli\Output\OutputInterface;
use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsRequest;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionSet;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Filesystem\ScopedFileLock;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Module\Exception\ModuleRequiredMissingException;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Http\Console\MaintenanceDisableCommand;
use Coretsia\Platform\Http\Console\MaintenanceEnableCommand;
use Coretsia\Platform\Http\Console\MaintenanceStatusCommand;
use Coretsia\Platform\Http\HttpKernel;
use Coretsia\Platform\Http\Maintenance\MaintenanceStateStore;
use Coretsia\Platform\Http\Provider\HttpConsoleServiceProvider;
use Coretsia\Platform\Http\Provider\HttpServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;

final class HttpConsoleServiceProviderContractTest extends TestCase
{
    private const string STATE_STORE_ID = 'platform.http.console.maintenance-state-store';

    /** @var list<class-string<MaintenanceEnableCommand|MaintenanceDisableCommand|MaintenanceStatusCommand>> */
    private const array COMMANDS = [
        MaintenanceEnableCommand::class,
        MaintenanceDisableCommand::class,
        MaintenanceStatusCommand::class,
    ];

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $base = \realpath(\sys_get_temp_dir());
        self::assertIsString($base);
        $this->root = $base . '/coretsia-http-console-provider-' . \bin2hex(\random_bytes(8));
        self::assertTrue(\mkdir($this->root, 0700));
    }

    protected function tearDown(): void
    {
        if (isset($this->root)) {
            self::remove($this->root);
        }

        parent::tearDown();
    }

    public function testCanonicalCommandDefinitionsAreIndependentOfHttpConfiguration(): void
    {
        $source = \file_get_contents(__DIR__ . '/../../composer.json');
        self::assertIsString($source);
        $manifest = \json_decode($source, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([
            ['providerClass' => HttpConsoleServiceProvider::class, 'availability' => 'installed-project'],
        ], $manifest['extra']['coretsia']['consoleProviders']);

        $definitions = new ContainerDefinitionBuilder();
        new HttpConsoleServiceProvider()->define($definitions, new ContainerDefinitionContext([]));
        $commandSide = $definitions->build();

        self::assertSame(
            [ScopedFileLock::class, RuntimePathContext::class],
            $commandSide->requiredServiceIds(),
        );

        $bindings = self::bindings($commandSide);
        self::assertSame([self::STATE_STORE_ID, ...self::COMMANDS], \array_keys($bindings));
        self::assertSame(MaintenanceStateStore::class, $bindings[self::STATE_STORE_ID]['class']);
        self::assertSame(
            [
                ContainerValueReference::service(RuntimePathContext::class)->toArray(),
                ContainerValueReference::service(ScopedFileLock::class)->toArray(),
            ],
            $bindings[self::STATE_STORE_ID]['arguments'],
        );

        $expected = [];
        foreach (self::COMMANDS as $class) {
            $scope = ['kind' => 'project', 'targets' => [], 'selector' => null];
            self::assertSame($scope, $class::SCOPE);
            $constant = new \ReflectionClassConstant($class, 'SCOPE');
            self::assertTrue($constant->isPublic());
            self::assertSame('array', (string) $constant->getType());

            self::assertSame($class, $bindings[$class]['class']);
            self::assertSame(
                [ContainerValueReference::service(self::STATE_STORE_ID)->toArray()],
                $bindings[$class]['arguments'],
            );

            $options = $class::OPTIONS;
            foreach ($options as &$option) {
                \ksort($option, \SORT_STRING);
            }
            unset($option);
            \ksort($scope, \SORT_STRING);
            $expected[$class] = [
                'arguments' => $class::ARGUMENTS,
                'group' => $class::GROUP,
                'hidden' => $class::HIDDEN,
                'name' => $class::NAME,
                'options' => $options,
                'scope' => $scope,
                'summary' => $class::SUMMARY,
            ];
        }

        self::assertSame($expected, self::commandTags($commandSide));
        self::assertSame(
            ['maintenance:enable', 'maintenance:disable', 'maintenance:status'],
            \array_column($expected, 'name')
        );

        $config = ['http' => require __DIR__ . '/../../config/http.php'];
        $withDefaults = new ContainerDefinitionBuilder();
        new HttpConsoleServiceProvider()->define($withDefaults, new ContainerDefinitionContext($config));
        self::assertSame($commandSide->toDescriptorStream(), $withDefaults->build()->toDescriptorStream());

        $container = $this->container($commandSide);
        self::assertInstanceOf(MaintenanceStateStore::class, $container->get(self::STATE_STORE_ID));
        $expectedIds = [RuntimePathContext::class, ScopedFileLock::class, self::STATE_STORE_ID, ...self::COMMANDS];
        \sort($expectedIds, \SORT_STRING);
        self::assertSame($expectedIds, $container->serviceIds());
        self::assertNoHttpRuntime($container);
        $this->exerciseCommands($container);
        self::assertNoHttpRuntime($container);
    }

    public function testNativeAndConsoleProvidersUseDistinctBindingsAndOnePhysicalState(): void
    {
        $context = new ContainerDefinitionContext(['http' => require __DIR__ . '/../../config/http.php']);
        $native = new ContainerDefinitionBuilder();
        new HttpServiceProvider()->define($native, $context);
        $nativeSet = $native->build();
        self::assertSame([], self::commandTags($nativeSet));

        $commandSide = new ContainerDefinitionBuilder();
        new HttpConsoleServiceProvider()->define($commandSide, $context);
        $commandSet = $commandSide->build();
        $nativeBindings = self::bindings($nativeSet);
        $commandBindings = self::bindings($commandSet);
        self::assertSame([], \array_intersect_key($nativeBindings, $commandBindings));
        self::assertArrayHasKey(MaintenanceStateStore::class, $nativeBindings);

        $nativeStore = $nativeBindings[MaintenanceStateStore::class];
        $consoleStore = $commandBindings[self::STATE_STORE_ID];
        $nativeStore['id'] = self::STATE_STORE_ID;
        self::assertSame($nativeStore, $consoleStore);

        $combined = new ContainerDefinitionBuilder();
        new HttpServiceProvider()->define($combined, $context);
        new HttpConsoleServiceProvider()->define($combined, $context);
        $set = $combined->build();
        self::assertSame($nativeBindings + $commandBindings, self::bindings($set));
        self::assertSame(self::commandTags($commandSet), self::commandTags($set));

        $container = $this->container($set);
        $runtime = $container->get(MaintenanceStateStore::class);
        $command = $container->get(self::STATE_STORE_ID);
        self::assertInstanceOf(MaintenanceStateStore::class, $runtime);
        self::assertInstanceOf(MaintenanceStateStore::class, $command);
        self::assertNotSame($runtime, $command);
        foreach (['paths', 'locks'] as $property) {
            $reflection = new \ReflectionProperty(MaintenanceStateStore::class, $property);
            self::assertSame($reflection->getValue($runtime), $reflection->getValue($command));
        }
        self::assertSame($runtime, $container->get(MaintenanceStateStore::class));
        self::assertSame($command, $container->get(self::STATE_STORE_ID));
        self::assertFalse($runtime->read()['enabled']);

        $this->assertCommandJson(
            $container->get(MaintenanceEnableCommand::class),
            ['message' => 'Planned maintenance', 'retry-after' => '60'],
            ['enabled' => true],
        );
        $directory = $this->root . '/var/maintenance';
        self::assertFileExists($directory . '/enabled');
        self::assertFileExists($directory . '/message.json');
        self::assertFileExists($directory . '/maintenance.lock');

        $snapshot = $runtime->read();
        self::assertTrue($snapshot['enabled']);
        self::assertSame('valid', $snapshot['messageState']);
        self::assertSame('Planned maintenance', $snapshot['message']?->message());
        self::assertSame(60, $snapshot['message']?->retryAfterSeconds());
        self::assertEquals($snapshot, $command->read());

        $runtime->disable();
        $this->assertCommandJson(
            $container->get(MaintenanceStatusCommand::class),
            [],
            ['enabled' => false, 'message_state' => 'ignored'],
        );
        self::assertFileDoesNotExist($directory . '/enabled');
        self::assertFileExists($directory . '/message.json');
        self::assertFileExists($directory . '/maintenance.lock');

        $this->assertCommandJson($container->get(MaintenanceEnableCommand::class), [], ['enabled' => true]);
        self::assertTrue($runtime->read()['enabled']);
        self::assertFileDoesNotExist($directory . '/message.json');
        $this->assertCommandJson($container->get(MaintenanceDisableCommand::class), [], ['enabled' => false]);
        self::assertFalse($runtime->read()['enabled']);
        self::assertFileExists($directory . '/maintenance.lock');

        $resolved = new \ReflectionProperty(Container::class, 'resolved')->getValue($container);
        foreach ([HttpKernel::class, ResponseFactoryInterface::class, StreamFactoryInterface::class] as $id) {
            self::assertArrayNotHasKey($id, $resolved);
        }
        self::assertDirectoryDoesNotExist($this->root . '/var/cache');
    }

    /**
     * @param list<string> $activeTargets
     * @param array<string, array<string, list<string>>> $overrides
     * @param list<string> $enabledTargets
     */
    #[DataProvider('projectCompositions')]
    public function testInstalledProjectContributionExecutesWithoutHttpRuntime(
        array $activeTargets,
        array $overrides,
        array $enabledTargets,
    ): void {
        self::assertTrue(\mkdir($this->root . '/config', 0700));
        self::assertNotFalse(
            \file_put_contents(
                $this->root . '/config/app.php',
                '<?php file_put_contents(' . \var_export($this->root . '/bootstrap-reads', true)
                . ', "1", FILE_APPEND); return ' . \var_export([
                    'appEnv' => 'local',
                    'preset' => 'micro',
                    'activeTargets' => $activeTargets,
                    'moduleOverrides' => $overrides,
                ], true) . ';' . "\n",
            ),
        );
        self::assertNotFalse(
            \file_put_contents(
                $this->root . '/config/logging.php',
                "<?php return ['driver' => 'null'];\n",
            ),
        );

        foreach (['web', 'api'] as $target) {
            $directory = $this->root . '/apps/' . $target . '/config';
            self::assertTrue(\mkdir($directory, 0700, true));
            self::assertNotFalse(
                \file_put_contents(
                    $directory . '/http.php',
                    "<?php\nfile_put_contents(__DIR__ . '/booted', 'unexpected');\n"
                    . "throw new \\LogicException('unexpected HTTP runtime boot');\n",
                ),
            );
        }

        $container = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($this->root));
        self::assertInstanceOf(Container::class, $container);
        $plan = $container->get(ModulePlan::class);
        self::assertInstanceOf(ModulePlan::class, $plan);
        self::assertSame('console', $plan->app());
        self::assertFalse($plan->hasEnabledModule('platform.http'));
        self::assertSame(
            \in_array('platform.http', $overrides['console']['exclude'] ?? [], true),
            $plan->hasExcludedModule('platform.http'),
        );
        $config = $container->get(ConfigRepositoryInterface::class);
        self::assertInstanceOf(ConfigRepositoryInterface::class, $config);
        self::assertFalse($config->has('http'));

        $context = $container->get(CommandAvailabilityContextInterface::class);
        self::assertInstanceOf(CommandAvailabilityContextInterface::class, $context);
        $targets = \array_values(\array_unique([...$activeTargets, 'console']));
        \sort($targets, \SORT_STRING);
        self::assertSame($targets, $context->projectTargets());

        $catalog = $container->get(CommandCatalog::class);
        self::assertInstanceOf(CommandCatalog::class, $catalog);
        foreach (self::COMMANDS as $class) {
            self::assertSame([
                'kind' => 'project-contribution',
                'moduleId' => 'platform.http',
                'providerClass' => HttpConsoleServiceProvider::class,
                'enabledTargets' => $enabledTargets,
            ], $context->originForService($class));
            $descriptor = $catalog->require($class::NAME);
            self::assertSame($class, $descriptor->serviceId());
            self::assertSame('platform.http', $descriptor->owner());
            self::assertSame('project', $descriptor->scope()->kind());
            self::assertSame([], $descriptor->scope()->targets());
            self::assertSame([], $descriptor->effectiveTargets());
            self::assertNull($descriptor->scope()->selector());
        }
        self::assertSame('1', \file_get_contents($this->root . '/bootstrap-reads'));

        // Module diagnostics resolve only the requested target plan, not its
        // runtime graph. Prove that the negative fixture actually fails.
        $ops = $container->get(KernelOpsInterface::class);
        self::assertInstanceOf(KernelOpsInterface::class, $ops);
        foreach (\array_intersect(['api', 'web'], $targets) as $target) {
            $diagnostic = $ops->debugModules(new KernelOpsRequest($target));
            if (\in_array($target, $enabledTargets, true)) {
                self::assertSame('success', $diagnostic->outcome(), (string) $diagnostic->reason());
                self::assertContains('platform.http', $diagnostic->data()['enabled']);
            } else {
                self::assertSame('handled_error', $diagnostic->outcome());
                self::assertSame(
                    ModuleRequiredMissingException::REASON_SELECTED_ROOT_MODULE_MISSING,
                    $diagnostic->reason(),
                );
            }
        }

        $bootstrapReads = \file_get_contents($this->root . '/bootstrap-reads');
        self::assertIsString($bootstrapReads);
        self::assertSame(
            \str_repeat('1', 1 + \count(\array_intersect(['api', 'web'], $targets))),
            $bootstrapReads,
        );

        self::assertNoHttpRuntime($container);
        $this->exerciseCommands($container);
        self::assertNoHttpRuntime($container);
        self::assertSame($bootstrapReads, \file_get_contents($this->root . '/bootstrap-reads'));
        foreach (['web', 'api'] as $target) {
            self::assertFileDoesNotExist($this->root . '/apps/' . $target . '/config/booted');
        }
    }

    public static function projectCompositions(): iterable
    {
        yield 'installed-only' => [['console'], [], []];
        yield 'eligible-http-targets' => [['api', 'web'], [], ['api', 'web']];
        yield 'explicit-console-exclusion' => [
            ['api', 'web'],
            ['console' => ['exclude' => ['platform.http']]],
            ['api', 'web'],
        ];
        yield 'one-invalid-http-target' => [
            ['api', 'web'],
            ['api' => ['include' => ['fixture.missing-module']]],
            ['web'],
        ];
        yield 'invalid-http-targets' => [
            ['api', 'web'],
            [
                'api' => ['include' => ['fixture.missing-module']],
                'web' => ['include' => ['fixture.missing-module']],
                'console' => ['exclude' => ['platform.http']],
            ],
            [],
        ];
    }

    private function container(ContainerDefinitionSet $definitions): Container
    {
        return new ContainerBuilder()
            ->instance(
                RuntimePathContext::class,
                new RuntimePathContext($this->root, $this->root . '/var/cache/console'),
            )
            ->instance(ScopedFileLock::class, new ScopedFileLock())
            ->applyDefinitions($definitions)
            ->build();
    }

    private function exerciseCommands(Container $container): void
    {
        $status = $container->get(MaintenanceStatusCommand::class);
        $enable = $container->get(MaintenanceEnableCommand::class);
        $disable = $container->get(MaintenanceDisableCommand::class);

        $this->assertCommandJson($status, [], ['enabled' => false, 'message_state' => 'ignored']);
        $this->assertCommandJson($enable, [], ['enabled' => true]);
        $this->assertCommandJson($status, [], ['enabled' => true, 'message_state' => 'absent']);
        $this->assertCommandJson($disable, [], ['enabled' => false]);
        $this->assertCommandJson($status, [], ['enabled' => false, 'message_state' => 'ignored']);
        self::assertDirectoryDoesNotExist($this->root . '/var/cache');
    }

    private static function assertNoHttpRuntime(Container $container): void
    {
        $native = new ContainerDefinitionBuilder();
        new HttpServiceProvider()->define(
            $native,
            new ContainerDefinitionContext(['http' => require __DIR__ . '/../../config/http.php']),
        );
        $runtimeIds = [
            ...\array_keys(self::bindings($native->build())),
            ResponseFactoryInterface::class,
            ServerRequestFactoryInterface::class,
            StreamFactoryInterface::class,
            UriFactoryInterface::class,
        ];

        $resolved = new \ReflectionProperty(Container::class, 'resolved')->getValue($container);
        foreach (\array_unique($runtimeIds) as $id) {
            self::assertNotContains($id, $container->serviceIds());
            self::assertArrayNotHasKey($id, $resolved);
        }
    }

    /** @param array<string, string> $options */
    private function assertCommandJson(CommandInterface $command, array $options, array $payload): void
    {
        $input = $this->createStub(InputInterface::class);
        $input->method('commandName')->willReturn($command->name());
        $input->method('arguments')->willReturn([]);
        $input->method('options')->willReturn($options);
        $input->method('hasOption')->willReturnCallback(
            static fn (string $key): bool => \array_key_exists($key, $options),
        );
        $input->method('option')->willReturnCallback(
            static fn (string $key): ?string => $options[$key] ?? null,
        );
        $output = $this->createMock(OutputInterface::class);
        $output->expects(self::never())->method('text');
        $output->expects(self::never())->method('error');
        $output->expects(self::once())->method('json')->with(self::identicalTo($payload));

        self::assertSame(0, $command->run($input, $output));
    }

    /** @return array<string, array<string, mixed>> */
    private static function bindings(ContainerDefinitionSet $definitions): array
    {
        $bindings = [];
        foreach ($definitions->toDescriptorStream() as $operation) {
            $id = $operation['id'] ?? $operation['alias'] ?? null;
            if ($id !== null) {
                self::assertArrayNotHasKey($id, $bindings);
                $bindings[$id] = $operation;
            }
        }

        return $bindings;
    }

    /** @return array<string, array<string, mixed>> */
    private static function commandTags(ContainerDefinitionSet $definitions): array
    {
        $tags = [];
        foreach ($definitions->toDescriptorStream() as $operation) {
            if ($operation['kind'] !== 'tag' || $operation['tag'] !== ReservedTags::CLI_COMMAND) {
                continue;
            }

            self::assertSame(0, $operation['priority']);
            self::assertArrayNotHasKey($operation['serviceId'], $tags);
            $tags[$operation['serviceId']] = $operation['meta'];
        }

        return $tags;
    }

    private static function remove(string $path): void
    {
        if (\is_link($path) || !\is_dir($path)) {
            \unlink($path);
            return;
        }

        $entries = \scandir($path);
        self::assertIsArray($entries);
        foreach ($entries as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::remove($path . '/' . $entry);
            }
        }
        \rmdir($path);
    }
}
