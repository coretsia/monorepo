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

namespace Coretsia\Platform\Routing\Tests\Contract;

use Coretsia\Contracts\Routing\RouterInterface;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionSet;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Routing\Compile\RoutesCompiler;
use Coretsia\Platform\Routing\Console\RoutesCommandTargetResolver;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Coretsia\Platform\Routing\Console\RoutesValidateCommand;
use Coretsia\Platform\Routing\Provider\RoutingConsoleServiceProvider;
use Coretsia\Platform\Routing\Provider\RoutingServiceFactory;
use Coretsia\Platform\Routing\Provider\RoutingServiceProvider;
use Coretsia\Platform\Routing\Runtime\CompiledRouter;
use PHPUnit\Framework\TestCase;

final class RoutingConsoleServiceProviderContractTest extends TestCase
{
    /** @var array<class-string<RoutesCompileCommand|RoutesValidateCommand>, string> */
    private const array COMMANDS = [
        RoutesCompileCommand::class => 'compileCommand',
        RoutesValidateCommand::class => 'validateCommand',
    ];

    public function testCanonicalDefinitionsContainOnlyLazyCommandWiring(): void
    {
        $set = self::consoleDefinitions();
        $required = [RuntimePathContext::class, RuntimeDiagnosticsInput::class, ModulePlan::class];
        \sort($required, \SORT_STRING);
        self::assertSame($required, $set->requiredServiceIds());

        $expected = [
            RoutesCommandTargetResolver::class => [
                'arguments' => [
                    ContainerValueReference::service(RuntimePathContext::class)->toArray(),
                    ContainerValueReference::service(RuntimeDiagnosticsInput::class)->toArray(),
                    ContainerValueReference::service(ModulePlan::class)->toArray(),
                ],
                'factoryClass' => RoutingServiceFactory::class,
                'id' => RoutesCommandTargetResolver::class,
                'kind' => 'service.factory.class-method',
                'method' => 'commandTargetResolver',
                'shared' => true,
            ],
        ];
        $tags = [];
        foreach (self::COMMANDS as $class => $method) {
            $scope = [
                'kind' => 'target',
                'targets' => [['app' => 'api'], ['app' => 'web']],
                'selector' => 'app',
            ];
            self::assertSame($scope, $class::SCOPE);
            $constant = new \ReflectionClassConstant($class, 'SCOPE');
            self::assertTrue($constant->isPublic());
            self::assertSame('array', (string) $constant->getType());

            $expected[$class] = [
                'arguments' => [ContainerValueReference::service(RoutesCommandTargetResolver::class)->toArray()],
                'factoryClass' => RoutingServiceFactory::class,
                'id' => $class,
                'kind' => 'service.factory.class-method',
                'method' => $method,
                'shared' => true,
            ];
            $options = $class::OPTIONS;
            foreach ($options as &$option) {
                \ksort($option, \SORT_STRING);
            }
            unset($option);
            self::assertSame(['app'], \array_column($options, 'name'));
            self::assertSame('required', $options[0]['value']);
            self::assertFalse($options[0]['repeatable']);
            \ksort($scope, \SORT_STRING);

            $tags[$class] = [
                'arguments' => $class::ARGUMENTS,
                'group' => $class::GROUP,
                'hidden' => $class::HIDDEN,
                'name' => $class::NAME,
                'options' => $options,
                'scope' => $scope,
                'summary' => $class::SUMMARY,
            ];
        }

        self::assertSame($expected, self::bindings($set));
        self::assertSame($tags, self::commandTags($set));
        self::assertSame(['routes:compile', 'routes:validate'], \array_column($tags, 'name'));

        $native = new ContainerDefinitionBuilder();
        new RoutingServiceProvider()->define(
            $native,
            new ContainerDefinitionContext(['routing' => require __DIR__ . '/../../config/routing.php']),
        );
        $nativeSet = $native->build();
        self::assertSame([], self::commandTags($nativeSet));
        self::assertSame([], \array_intersect_key($expected, self::bindings($nativeSet)));
        self::assertArrayHasKey(RoutesCompiler::class, self::bindings($nativeSet));
        self::assertArrayHasKey(RouterInterface::class, self::bindings($nativeSet));
    }

    public function testMinimalConsoleResolvesCommandsWithoutBootingTheirDestination(): void
    {
        // Any attempted destination boot must read this shared Bootstrap
        // configuration. Observe even an attempted boot whose error is caught.
        $base = \realpath(\sys_get_temp_dir());
        self::assertIsString($base);
        $root = $base . '/coretsia-routing-console-provider-' . \bin2hex(\random_bytes(8));
        self::assertTrue(\mkdir($root, 0700));
        try {
            self::assertTrue(\mkdir($root . '/config', 0700));
            self::assertNotFalse(
                \file_put_contents(
                    $root . '/config/app.php',
                    "<?php\nfile_put_contents(__DIR__ . '/booted', 'unexpected');\n"
                    . "throw new \\LogicException('unexpected target boot');\n",
                ),
            );

            $plan = new ModulePlan('console', [], [], [], []);
            $builder = new ContainerBuilder();
            $container = $builder
                ->instance(RuntimePathContext::class, new RuntimePathContext($root, $root . '/var/cache/console'))
                ->instance(RuntimeDiagnosticsInput::class, new RuntimeDiagnosticsInput('local', false))
                ->instance(ModulePlan::class, $plan)
                ->applyDefinitions(self::consoleDefinitions())
                ->build();

            $resolver = $container->get(RoutesCommandTargetResolver::class);
            self::assertInstanceOf(RoutesCommandTargetResolver::class, $resolver);
            foreach (\array_keys(self::COMMANDS) as $class) {
                $command = $container->get($class);
                self::assertInstanceOf($class, $command);
                self::assertSame($class::NAME, $command->name());
                self::assertSame($resolver, new \ReflectionProperty($class, 'targets')->getValue($command));
                self::assertSame($command, $container->get($class));
            }

            self::assertSame([], $container->config());
            self::assertFalse($plan->hasEnabledModule('platform.routing'));
            foreach ([RouterInterface::class, CompiledRouter::class, RoutesCompiler::class] as $id) {
                self::assertNotContains($id, $container->serviceIds());
            }
            self::assertFileDoesNotExist($root . '/config/booted');
            self::assertDirectoryDoesNotExist($root . '/var');
        } finally {
            self::remove($root);
        }
    }

    public function testCommandSideUsesNoConcreteCliPackageDependency(): void
    {
        foreach (
            [
                RoutingConsoleServiceProvider::class,
                RoutesCommandTargetResolver::class,
                ...\array_keys(self::COMMANDS),
            ] as $class
        ) {
            $path = new \ReflectionClass($class)->getFileName();
            self::assertIsString($path);
            $source = \file_get_contents($path);
            self::assertIsString($source);
            self::assertStringNotContainsString('Coretsia\\Platform\\Cli\\', $source);
        }
        $source = \file_get_contents(__DIR__ . '/../../composer.json');
        self::assertIsString($source);
        $manifest = \json_decode($source, true, flags: \JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('coretsia/platform-cli', $manifest['require']);
        self::assertSame([
            ['providerClass' => RoutingConsoleServiceProvider::class, 'availability' => 'enabled'],
        ], $manifest['extra']['coretsia']['consoleProviders']);
    }

    private static function consoleDefinitions(): ContainerDefinitionSet
    {
        $definitions = new ContainerDefinitionBuilder();
        new RoutingConsoleServiceProvider()->define($definitions, new ContainerDefinitionContext([]));

        return $definitions->build();
    }

    /** @return array<string, array<string, mixed>> */
    private static function bindings(ContainerDefinitionSet $set): array
    {
        $result = [];
        foreach ($set->toDescriptorStream() as $operation) {
            $id = $operation['id'] ?? $operation['alias'] ?? null;
            if ($id !== null) {
                self::assertArrayNotHasKey($id, $result);
                $result[$id] = $operation;
            }
        }

        return $result;
    }

    /** @return array<string, array<string, mixed>> */
    private static function commandTags(ContainerDefinitionSet $set): array
    {
        $result = [];
        foreach ($set->toDescriptorStream() as $operation) {
            if ($operation['kind'] !== 'tag' || $operation['tag'] !== ReservedTags::CLI_COMMAND) {
                continue;
            }

            self::assertSame(0, $operation['priority']);
            self::assertArrayNotHasKey($operation['serviceId'], $result);
            $result[$operation['serviceId']] = $operation['meta'];
        }

        return $result;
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
