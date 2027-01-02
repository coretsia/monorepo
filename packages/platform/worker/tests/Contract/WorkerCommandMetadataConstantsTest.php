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

namespace Coretsia\Platform\Worker\Tests\Contract;

use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Platform\Worker\Console\WorkerHealthCommand;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Console\WorkerStatusCommand;
use Coretsia\Platform\Worker\Console\WorkerStopCommand;
use Coretsia\Platform\Worker\Provider\WorkerConsoleServiceProvider;
use Coretsia\Platform\Worker\Provider\WorkerLifecycleConsoleServiceProvider;
use PHPUnit\Framework\TestCase;

final class WorkerCommandMetadataConstantsTest extends TestCase
{
    public function testAllWorkerCommandsExposeCanonicalMetadata(): void
    {
        $commands = [
            WorkerStartCommand::class => 'worker:start',
            WorkerStopCommand::class => 'worker:stop',
            WorkerStatusCommand::class => 'worker:status',
            WorkerHealthCommand::class => 'worker:health',
        ];
        $expectedTags = [];

        foreach ($commands as $class => $name) {
            $reflection = new \ReflectionClass($class);
            $constants = \array_values(
                \array_filter(
                    $reflection->getReflectionConstants(\ReflectionClassConstant::IS_PUBLIC),
                    static fn (
                        \ReflectionClassConstant $constant,
                    ): bool => $constant->getDeclaringClass()->getName() === $class,
                ),
            );
            self::assertSame(
                ['NAME', 'SUMMARY', 'GROUP', 'HIDDEN', 'ARGUMENTS', 'OPTIONS', 'SCOPE'],
                \array_map(
                    static fn (\ReflectionClassConstant $constant): string => $constant->getName(),
                    $constants,
                ),
            );

            foreach (
                [
                    'NAME' => 'string',
                    'SUMMARY' => 'string',
                    'GROUP' => 'string',
                    'HIDDEN' => 'bool',
                    'ARGUMENTS' => 'array',
                    'OPTIONS' => 'array',
                    'SCOPE' => 'array',
                ] as $constant => $expectedType
            ) {
                $definition = $reflection->getReflectionConstant($constant);
                self::assertInstanceOf(\ReflectionClassConstant::class, $definition);
                $type = $definition->getType();
                self::assertInstanceOf(\ReflectionNamedType::class, $type);
                self::assertSame($expectedType, $type->getName());
                self::assertFalse($type->allowsNull());
            }

            self::assertFalse($reflection->hasConstant('MODE'));
            self::assertSame($name, $class::NAME);
            self::assertIsString($class::SUMMARY);
            self::assertNotSame('', $class::SUMMARY);
            self::assertSame('worker', $class::GROUP);
            self::assertFalse($class::HIDDEN);
            self::assertSame([], $class::ARGUMENTS);
            self::assertSame([], $class::OPTIONS);

            $scope = $class === WorkerStartCommand::class
                ? [
                    'kind' => 'target',
                    'targets' => [['app' => 'worker']],
                    'selector' => null,
                ]
                : [
                    'kind' => 'project',
                    'targets' => [],
                    'selector' => null,
                ];
            self::assertSame($scope, $class::SCOPE);

            \ksort($scope, \SORT_STRING);
            $expectedTags[$class] = [
                'arguments' => $class::ARGUMENTS,
                'group' => $class::GROUP,
                'hidden' => $class::HIDDEN,
                'name' => $class::NAME,
                'options' => $class::OPTIONS,
                'scope' => $scope,
                'summary' => $class::SUMMARY,
            ];
        }

        $definitions = new ContainerDefinitionBuilder();
        $context = new ContainerDefinitionContext([]);

        new WorkerConsoleServiceProvider()->define($definitions, $context);
        new WorkerLifecycleConsoleServiceProvider()->define($definitions, $context);

        $actual = [];
        foreach ($definitions->build()->toDescriptorStream() as $operation) {
            if (
                ($operation['kind'] ?? null) !== 'tag'
                || ($operation['tag'] ?? null) !== ReservedTags::CLI_COMMAND
            ) {
                continue;
            }

            $id = $operation['serviceId'];
            self::assertArrayHasKey($id, $expectedTags);
            self::assertArrayNotHasKey($id, $actual);
            self::assertSame(0, $operation['priority']);
            self::assertSame(
                ['arguments', 'group', 'hidden', 'name', 'options', 'scope', 'summary'],
                \array_keys($operation['meta']),
            );
            $actual[$id] = $operation['meta'];
        }

        self::assertCount(4, $actual);
        \ksort($expectedTags, \SORT_STRING);
        \ksort($actual, \SORT_STRING);
        self::assertSame($expectedTags, $actual);
    }
}
