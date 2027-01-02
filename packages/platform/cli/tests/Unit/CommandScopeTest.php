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

namespace Coretsia\Platform\Cli\Tests\Unit;

use Coretsia\Foundation\Tag\TaggedService;
use Coretsia\Platform\Cli\Catalog\CommandScope;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Command\ConfigCompileCommand;
use Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CommandScopeTest extends TestCase
{
    /** @param list<string> $targets */
    #[DataProvider('validScopes')]
    public function testNormalizesExactStaticScope(
        array $input,
        string $kind,
        array $targets,
        ?string $selector,
        ?string $fixedTarget,
    ): void {
        $scope = CommandScope::fromArray($input);

        self::assertSame($kind, $scope->kind());
        self::assertSame($targets, $scope->targets());
        self::assertSame($selector, $scope->selector());
        self::assertSame($fixedTarget, $scope->fixedTarget());
        self::assertSame([
            'kind' => $kind,
            'selector' => $selector,
            'targets' => \array_map(static fn (string $app): array => ['app' => $app], $targets),
        ], $scope->toArray());
        self::assertSame($scope->toArray(), CommandScope::fromArray($scope->toArray())->toArray());
    }

    /** @return iterable<string, array{array, string, list<string>, string|null, string|null}> */
    public static function validScopes(): iterable
    {
        yield 'project' => [['selector' => null, 'targets' => [], 'kind' => 'project'], 'project', [], null, null];
        yield 'console' => [
            ['kind' => 'console', 'targets' => [['app' => 'console']], 'selector' => null],
            'console',
            ['console'],
            null,
            null,
        ];
        yield 'selected' => [
            [
                'kind' => 'target',
                'targets' => [['app' => 'worker'], ['app' => 'web'], ['app' => 'api'], ['app' => 'console']],
                'selector' => 'target',
            ],
            'target',
            ['api', 'console', 'web', 'worker'],
            'target',
            null,
        ];
        yield 'selected-single' => [
            ['kind' => 'target', 'targets' => [['app' => 'web']], 'selector' => 'app'],
            'target',
            ['web'],
            'app',
            null,
        ];

        foreach (['api', 'console', 'web', 'worker'] as $target) {
            yield 'fixed-' . $target => [
                ['kind' => 'target', 'targets' => [['app' => $target]], 'selector' => null],
                'target',
                [$target],
                null,
                $target,
            ];
        }
    }

    #[DataProvider('invalidScopes')]
    public function testRejectsNonCanonicalScope(mixed $scope): void
    {
        $this->expectException(InvalidCommandTagMetaException::class);
        $this->expectExceptionMessage('CORETSIA_CLI_INVALID_COMMAND_META: command-meta-schema-invalid');

        CommandScope::fromArray($scope);
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidScopes(): iterable
    {
        $project = ['kind' => 'project', 'targets' => [], 'selector' => null];
        $console = ['kind' => 'console', 'targets' => [['app' => 'console']], 'selector' => null];
        $target = ['kind' => 'target', 'targets' => [['app' => 'api']], 'selector' => 'app'];

        yield 'null' => [null];
        yield 'scalar' => ['project'];
        foreach (\array_keys($project) as $key) {
            yield 'missing-' . $key => [\array_diff_key($project, [$key => true])];
        }
        yield 'extra-key' => [$project + ['owner' => 'platform.cli']];
        yield 'wrong-kind-type' => [\array_replace($project, ['kind' => 1])];
        yield 'unknown-kind' => [\array_replace($project, ['kind' => 'global'])];
        yield 'wrong-targets-type' => [\array_replace($target, ['targets' => 'api'])];
        yield 'non-list-targets' => [\array_replace($target, ['targets' => [1 => ['app' => 'api']]])];
        yield 'scalar-target' => [\array_replace($target, ['targets' => ['api']])];
        yield 'wrong-target-type' => [\array_replace($target, ['targets' => [['app' => false]]])];
        yield 'missing-app-key' => [\array_replace($target, ['targets' => [['target' => 'api']]])];
        yield 'extra-target-key' => [
            \array_replace(
                $target,
                ['targets' => [['app' => 'api', 'owner' => 'platform.cli']]],
            ),
        ];
        yield 'unknown-target' => [\array_replace($target, ['targets' => [['app' => 'other']]])];
        yield 'duplicate-target' => [\array_replace($target, ['targets' => [['app' => 'api'], ['app' => 'api']]])];
        yield 'project-with-target' => [\array_replace($project, ['targets' => [['app' => 'console']]])];
        yield 'project-with-selector' => [\array_replace($project, ['selector' => 'app'])];
        yield 'console-with-selector' => [\array_replace($console, ['selector' => 'app'])];
        yield 'console-without-target' => [\array_replace($console, ['targets' => []])];
        yield 'console-with-foreign-target' => [\array_replace($console, ['targets' => [['app' => 'web']]])];
        yield 'console-with-extra-target' => [
            \array_replace($console, ['targets' => [['app' => 'console'], ['app' => 'web']]]),
        ];
        yield 'empty-target-scope' => [\array_replace($target, ['targets' => []])];
        yield 'multiple-fixed-targets' => [
            \array_replace($target, ['targets' => [['app' => 'api'], ['app' => 'web']], 'selector' => null]),
        ];
        yield 'wrong-selector-type' => [\array_replace($target, ['selector' => true])];
        yield 'empty-selector' => [\array_replace($target, ['selector' => ''])];
        yield 'invalid-selector' => [\array_replace($target, ['selector' => '--app'])];
    }

    /** @param list<array<string, mixed>> $options */
    #[DataProvider('invalidSelectorOptions')]
    public function testOwningTagSchemaRejectsInvalidSelectorOptions(array $options): void
    {
        $schema = new CommandTagSchema();
        $metadata = [
            'name' => ConfigCompileCommand::NAME,
            'summary' => ConfigCompileCommand::SUMMARY,
            'group' => ConfigCompileCommand::GROUP,
            'hidden' => ConfigCompileCommand::HIDDEN,
            'arguments' => ConfigCompileCommand::ARGUMENTS,
            'options' => ConfigCompileCommand::OPTIONS,
            'scope' => ConfigCompileCommand::SCOPE,
        ];
        self::assertSame(
            'target',
            $schema->validate(new TaggedService(id: ConfigCompileCommand::class, meta: $metadata))->scope()->selector(),
        );

        $metadata['options'] = $options;
        self::assertSame('target', CommandScope::fromArray($metadata['scope'])->selector());

        $this->expectException(InvalidCommandTagMetaException::class);
        $this->expectExceptionMessage('CORETSIA_CLI_INVALID_COMMAND_META: command-meta-schema-invalid');

        $schema->validate(new TaggedService(id: ConfigCompileCommand::class, meta: $metadata));
    }

    /** @return iterable<string, array{list<array<string, mixed>>}> */
    public static function invalidSelectorOptions(): iterable
    {
        $option = ConfigCompileCommand::OPTIONS[0];

        yield 'undeclared' => [[]];
        yield 'optional-value' => [[\array_replace($option, ['value' => 'optional'])]];
        yield 'repeatable' => [[\array_replace($option, ['repeatable' => true])]];
        yield 'valueless' => [[\array_replace($option, ['value' => 'none'])]];
    }
}
