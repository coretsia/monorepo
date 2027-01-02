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

use Coretsia\Contracts\Cli\Command\CommandInterface;
use Coretsia\Contracts\Cli\Input\InputInterface;
use Coretsia\Contracts\Cli\Output\OutputInterface;
use Coretsia\Foundation\Tag\TaggedService;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Command\ConfigCompileCommand;
use Coretsia\Platform\Cli\Command\DoctorCommand;
use Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CommandTagSchemaTest extends TestCase
{
    public function testAcceptsExactSevenKeyMetadataWithArgumentsOptionsAndScope(): void
    {
        $metadata = self::metadata();
        $schema = new CommandTagSchema();
        $tagged = new TaggedService(
            id: CommandTagSchemaRichFixture::class,
            meta: $metadata,
        );
        $descriptor = $schema->validate($tagged);

        self::assertSame(
            ['arguments', 'group', 'hidden', 'name', 'options', 'scope', 'summary'],
            \array_keys($schema->canonicalMetadata($tagged)),
        );

        self::assertSame(CommandTagSchemaRichFixture::class, $descriptor->serviceId());
        self::assertSame(CommandTagSchemaRichFixture::NAME, $descriptor->name());
        self::assertSame(CommandTagSchemaRichFixture::SUMMARY, $descriptor->summary());
        self::assertSame('owner-tools', $descriptor->group());
        self::assertFalse($descriptor->hidden());
        self::assertSame(
            CommandTagSchema::normalize(['arguments' => CommandTagSchemaRichFixture::ARGUMENTS])['arguments'],
            $descriptor->arguments(),
        );
        self::assertSame(
            CommandTagSchema::normalize(['options' => CommandTagSchemaRichFixture::OPTIONS])['options'],
            $descriptor->options(),
        );
        self::assertSame(
            ['name', 'summary', 'group', 'hidden', 'arguments', 'options', 'scope'],
            \array_keys($metadata),
        );
        self::assertSame(
            [
                'kind' => 'console',
                'selector' => null,
                'targets' => [['app' => 'console']],
            ],
            $descriptor->scope()->toArray(),
        );
        self::assertSame(['mode', 'preset', 'item', 'verbose'], \array_column($descriptor->options(), 'name'));
        self::assertSame(['required', 'optional', 'required', 'none'], \array_column($descriptor->options(), 'value'));
    }

    /**
     * @param class-string $class
     * @param list<string> $targets
     */
    #[DataProvider('validScopeProvider')]
    public function testAcceptsCanonicalScopesMatchingPublicTypedDeclarations(
        string $class,
        string $kind,
        array $targets,
        ?string $selector,
        ?string $fixedTarget,
    ): void {
        $constant = new \ReflectionClassConstant($class, 'SCOPE');
        $type = $constant->getType();

        self::assertTrue($constant->isPublic());
        self::assertInstanceOf(\ReflectionNamedType::class, $type);
        self::assertSame('array', $type->getName());
        self::assertFalse($type->allowsNull());

        $metadata = self::metadata($class);
        $metadata['scope']['targets'] = \array_reverse($metadata['scope']['targets']);

        $descriptor = new CommandTagSchema()->validate(
            new TaggedService(id: $class, meta: $metadata),
        );

        $scope = $descriptor->scope();

        self::assertSame($class, $descriptor->serviceId());
        self::assertSame($kind, $scope->kind());
        self::assertSame($targets, $scope->targets());
        self::assertSame($selector, $scope->selector());
        self::assertSame($fixedTarget, $scope->fixedTarget());
        self::assertSame(
            [
                'kind' => $kind,
                'selector' => $selector,
                'targets' => \array_map(
                    static fn (string $target): array => ['app' => $target],
                    $targets,
                ),
            ],
            $scope->toArray(),
        );
    }

    /** @return iterable<string, array{class-string, string, list<string>, string|null, string|null}> */
    public static function validScopeProvider(): iterable
    {
        yield 'project' => [
            DoctorCommand::class,
            'project',
            [],
            null,
            null,
        ];
        yield 'console' => [
            CommandTagSchemaRichFixture::class,
            'console',
            ['console'],
            null,
            null,
        ];
        yield 'fixed-target' => [
            CommandTagSchemaFixedTargetFixture::class,
            'target',
            ['worker'],
            null,
            'worker',
        ];
        yield 'single-target-with-selector' => [
            CommandTagSchemaSelectedTargetFixture::class,
            'target',
            ['web'],
            'mode',
            null,
        ];
        yield 'multiple-targets-with-selector' => [
            ConfigCompileCommand::class,
            'target',
            ['api', 'console', 'web', 'worker'],
            'target',
            null,
        ];
        yield 'unordered-static-targets-with-selector' => [
            CommandTagSchemaUnorderedTargetsFixture::class,
            'target',
            ['api', 'web', 'worker'],
            'mode',
            null,
        ];
    }

    #[DataProvider('invalidScopeProvider')]
    public function testRejectsInvalidScopeShapesAndSelectors(mixed $scope): void
    {
        $metadata = self::metadata();
        $metadata['scope'] = $scope;

        self::assertInvalid($metadata);
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidScopeProvider(): iterable
    {
        $project = [
            'kind' => 'project',
            'targets' => [],
            'selector' => null,
        ];
        $console = [
            'kind' => 'console',
            'targets' => [['app' => 'console']],
            'selector' => null,
        ];
        $target = [
            'kind' => 'target',
            'targets' => [['app' => 'web']],
            'selector' => null,
        ];

        yield 'null-scope' => [null];
        yield 'scalar-scope' => ['target'];
        yield 'empty-scope' => [[]];
        yield 'missing-kind' => [\array_diff_key($target, ['kind' => true])];
        yield 'missing-targets' => [\array_diff_key($target, ['targets' => true])];
        yield 'missing-selector' => [\array_diff_key($target, ['selector' => true])];
        yield 'unknown-scope-key' => [\array_merge($target, ['owner' => 'test.owner'])];
        yield 'unknown-scope-kind' => [\array_replace($target, ['kind' => 'runtime'])];
        yield 'uppercase-scope-kind' => [\array_replace($target, ['kind' => 'Target'])];

        yield 'project-with-console-target' => [
            \array_replace($project, ['targets' => [['app' => 'console']]]),
        ];
        yield 'project-with-web-target' => [
            \array_replace($project, ['targets' => [['app' => 'web']]]),
        ];
        yield 'project-with-selector' => [
            \array_replace($project, ['selector' => 'mode']),
        ];
        yield 'project-with-target-and-selector' => [
            \array_replace($project, [
                'targets' => [['app' => 'web']],
                'selector' => 'mode',
            ]),
        ];

        yield 'console-without-target' => [
            \array_replace($console, ['targets' => []]),
        ];
        yield 'console-with-foreign-target' => [
            \array_replace($console, ['targets' => [['app' => 'web']]]),
        ];
        yield 'console-with-multiple-targets' => [
            \array_replace($console, ['targets' => [['app' => 'console'], ['app' => 'web']]]),
        ];
        yield 'console-with-selector' => [
            \array_replace($console, ['selector' => 'mode']),
        ];

        yield 'target-without-targets' => [
            \array_replace($target, ['targets' => []]),
        ];
        yield 'multiple-targets-without-selector' => [
            \array_replace($target, ['targets' => [['app' => 'api'], ['app' => 'web']]]),
        ];
        yield 'duplicate-target' => [
            \array_replace($target, ['targets' => [['app' => 'web'], ['app' => 'web']]]),
        ];
        yield 'unknown-target' => [
            \array_replace($target, ['targets' => [['app' => 'runtime']]]),
        ];
        yield 'uppercase-target' => [
            \array_replace($target, ['targets' => [['app' => 'Web']]]),
        ];
        yield 'scalar-target-record' => [
            \array_replace($target, ['targets' => ['web']]),
        ];
        yield 'non-list-targets' => [
            \array_replace($target, ['targets' => ['web' => ['app' => 'web']]]),
        ];
        yield 'unknown-target-record-key' => [
            \array_replace($target, ['targets' => [['app' => 'web', 'owner' => 'test.owner']]]),
        ];
        yield 'non-string-target' => [
            \array_replace($target, ['targets' => [['app' => true]]]),
        ];

        yield 'empty-selector' => [\array_replace($target, ['selector' => ''])];
        yield 'invalid-selector-token' => [\array_replace($target, ['selector' => 'Bad Name'])];
        yield 'non-string-selector' => [\array_replace($target, ['selector' => true])];
        yield 'undeclared-selector' => [\array_replace($target, ['selector' => 'missing'])];
        yield 'optional-value-selector' => [\array_replace($target, ['selector' => 'preset'])];
        yield 'repeatable-selector' => [\array_replace($target, ['selector' => 'item'])];
        yield 'flag-selector' => [\array_replace($target, ['selector' => 'verbose'])];
    }

    public function testRejectsMatchingInvalidProjectScopeDeclarations(): void
    {
        foreach (
            [
                CommandTagSchemaInvalidProjectTargetsFixture::class,
                CommandTagSchemaInvalidProjectSelectorFixture::class,
            ] as $class
        ) {
            $metadata = self::metadata($class);

            self::assertInvalid($metadata, $class);

            $metadata['scope'] = [
                'kind' => 'project',
                'targets' => [],
                'selector' => null,
            ];

            self::assertInvalid($metadata, $class);
        }
    }

    public function testRejectsMissingUntypedNonPublicAndNullableScopeConstants(): void
    {
        foreach (
            [
                CommandTagSchemaMissingScopeFixture::class,
                CommandTagSchemaUntypedScopeFixture::class,
                CommandTagSchemaNonPublicScopeFixture::class,
                CommandTagSchemaNullableScopeFixture::class,
            ] as $class
        ) {
            self::assertInvalid(self::metadata(), $class);
        }
    }

    /**
     * @param class-string $class
     * @param array<string, mixed> $scope
     */
    #[DataProvider('mismatchedScopeProvider')]
    public function testRejectsValidScopeMetadataThatDoesNotMatchStaticDeclaration(
        string $class,
        array $scope,
    ): void {
        $metadata = self::metadata($class);
        $metadata['scope'] = $scope;

        self::assertInvalid(
            $metadata,
            $class,
            InvalidCommandTagMetaException::REASON_IDENTITY_MISMATCH,
        );
    }

    /** @return iterable<string, array{class-string, array<string, mixed>}> */
    public static function mismatchedScopeProvider(): iterable
    {
        yield 'kind-and-targets' => [
            CommandTagSchemaRichFixture::class,
            [
                'kind' => 'target',
                'targets' => [['app' => 'worker']],
                'selector' => null,
            ],
        ];
        yield 'kind-only' => [
            CommandTagSchemaRichFixture::class,
            [
                'kind' => 'target',
                'targets' => [['app' => 'console']],
                'selector' => null,
            ],
        ];
        yield 'targets-only' => [
            CommandTagSchemaFixedTargetFixture::class,
            [
                'kind' => 'target',
                'targets' => [['app' => 'web']],
                'selector' => null,
            ],
        ];
        yield 'selector-removed' => [
            CommandTagSchemaSelectedTargetFixture::class,
            [
                'kind' => 'target',
                'targets' => [['app' => 'web']],
                'selector' => null,
            ],
        ];
        yield 'selector-replaced' => [
            CommandTagSchemaUnorderedTargetsFixture::class,
            [
                'kind' => 'target',
                'targets' => [
                    ['app' => 'api'],
                    ['app' => 'web'],
                    ['app' => 'worker'],
                ],
                'selector' => 'target',
            ],
        ];
    }

    /** @param mixed $value */
    #[DataProvider('invalidGroupProvider')]
    public function testRejectsInvalidGroupTokens(mixed $value): void
    {
        $metadata = self::metadata();
        $metadata['group'] = $value;
        self::assertInvalid($metadata);
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidGroupProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Owner'];
        yield 'whitespace' => ['owner tools'];
        yield 'newline' => ["owner\ntools"];
        yield 'tab' => ["owner\ttools"];
        yield 'nul' => ["owner\0tools"];
        yield 'colon' => ['owner:tools'];
        yield 'leading-hyphen' => ['-owner'];
        yield 'non-string' => [false];
    }

    /** @param mixed $value */
    #[DataProvider('invalidSummaryProvider')]
    public function testRejectsInvalidSummaryAndHiddenFields(mixed $value): void
    {
        $metadata = self::metadata();
        $metadata['summary'] = $value;
        self::assertInvalid($metadata);
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidSummaryProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace-only' => ['   '];
        yield 'control-character' => ["Unsafe\nsummary"];
        yield 'absolute-path' => ['/private/run/worker.sock'];
        yield 'runtime-url' => ['https://example.invalid/endpoint'];
        yield 'environment-expression' => ['${APP_SECRET}'];
        yield 'source-snippet' => ['<?php echo 1;'];
        yield 'non-string' => [42];
    }

    #[DataProvider('invalidHiddenProvider')]
    public function testRejectsNonBooleanHidden(mixed $value): void
    {
        $metadata = self::metadata();
        $metadata['hidden'] = $value;
        self::assertInvalid($metadata);
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidHiddenProvider(): iterable
    {
        yield 'integer' => [1];
        yield 'string' => ['false'];
        yield 'null' => [null];
    }

    /**
     * @param list<mixed>|array<string, mixed> $arguments
     */
    #[DataProvider('invalidArgumentProvider')]
    public function testRejectsInvalidArgumentDescriptors(array $arguments): void
    {
        $metadata = self::metadata();
        $metadata['arguments'] = $arguments;
        self::assertInvalid($metadata);
    }

    /** @return iterable<string, array{array<mixed>}> */
    public static function invalidArgumentProvider(): iterable
    {
        $required = ['name' => 'first', 'summary' => 'First argument.', 'required' => true, 'variadic' => false];
        $optional = ['name' => 'second', 'summary' => 'Second argument.', 'required' => false, 'variadic' => false];
        $variadic = ['name' => 'rest', 'summary' => 'Remaining arguments.', 'required' => false, 'variadic' => true];

        yield 'argument-missing-key' => [[['name' => 'first', 'summary' => 'First.', 'required' => true]]];
        yield 'argument-unknown-key' => [[\array_merge($required, ['default' => 'file'])]];
        yield 'argument-duplicate-name' => [[$required, $required]];
        yield 'required-after-optional' => [[$optional, $required]];
        yield 'non-final-variadic' => [[$variadic, $optional]];
        yield 'invalid-name' => [[\array_replace($required, ['name' => 'Bad Name'])]];
        yield 'invalid-summary' => [[\array_replace($required, ['summary' => ''])]];
        yield 'invalid-required-type' => [[\array_replace($required, ['required' => 1])]];
        yield 'invalid-variadic-type' => [[\array_replace($required, ['variadic' => 'yes'])]];
        yield 'argument-not-map' => [['bad']];
        yield 'arguments-not-list' => [['first' => $required]];
    }

    /** @param array<mixed> $options */
    #[DataProvider('invalidOptionProvider')]
    public function testRejectsInvalidOptionDescriptors(array $options): void
    {
        $metadata = self::metadata();
        $metadata['options'] = $options;
        self::assertInvalid($metadata);
    }

    /** @return iterable<string, array{array<mixed>}> */
    public static function invalidOptionProvider(): iterable
    {
        $required = ['name' => 'item', 'summary' => 'Item value.', 'value' => 'required', 'repeatable' => true];
        $optional = ['name' => 'mode', 'summary' => 'Mode value.', 'value' => 'optional', 'repeatable' => false];
        $none = ['name' => 'verbose', 'summary' => 'Verbose output.', 'value' => 'none', 'repeatable' => false];

        yield 'option-missing-key' => [[['name' => 'item', 'summary' => 'Item.', 'value' => 'required']]];
        yield 'option-unknown-key' => [[\array_merge($required, ['default' => 'a'])]];
        yield 'duplicate-options' => [[$required, $required]];
        yield 'unknown-value-token' => [[\array_replace($required, ['value' => 'many'])]];
        yield 'none-repeatable' => [[\array_replace($none, ['repeatable' => true])]];
        yield 'optional-repeatable' => [[\array_replace($optional, ['repeatable' => true])]];
        yield 'invalid-option-name' => [[\array_replace($required, ['name' => 'Bad Name'])]];
        yield 'reserved-format' => [[\array_replace($required, ['name' => 'format'])]];
        yield 'reserved-color' => [[\array_replace($required, ['name' => 'color'])]];
        yield 'invalid-option-summary' => [[\array_replace($required, ['summary' => ''])]];
        yield 'invalid-repeatable-type' => [[\array_replace($required, ['repeatable' => 1])]];
        yield 'non-string-value' => [[\array_replace($required, ['value' => true])]];
        yield 'option-not-map' => [['bad']];
        yield 'options-not-list' => [['item' => $required]];
    }

    public function testRejectsNonJsonLikeMetadata(): void
    {
        foreach ([new \stdClass(), static fn (): int => 1, 1.5] as $value) {
            $metadata = self::metadata();
            $metadata['summary'] = $value;
            self::assertInvalid($metadata);
        }

        $stream = \fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        try {
            $metadata = self::metadata();
            $metadata['summary'] = $stream;
            self::assertInvalid($metadata);
        } finally {
            \fclose($stream);
        }
    }

    /**
     * @param class-string $class
     * @return array<string, mixed>
     */
    private static function metadata(string $class = CommandTagSchemaRichFixture::class): array
    {
        return [
            'name' => $class::NAME,
            'summary' => $class::SUMMARY,
            'group' => $class::GROUP,
            'hidden' => $class::HIDDEN,
            'arguments' => $class::ARGUMENTS,
            'options' => $class::OPTIONS,
            'scope' => $class::SCOPE,
        ];
    }

    /**
     * @param array<string, mixed> $metadata
     * @param class-string $class
     */
    private static function assertInvalid(
        array $metadata,
        string $class = CommandTagSchemaRichFixture::class,
        string $reason = InvalidCommandTagMetaException::REASON_SCHEMA_INVALID,
    ): void {
        try {
            new CommandTagSchema()->validate(
                new TaggedService(
                    id: $class,
                    meta: $metadata,
                ),
            );
        } catch (InvalidCommandTagMetaException $exception) {
            self::assertSame($reason, $exception->reason());
            self::assertSame(InvalidCommandTagMetaException::ERROR_CODE, $exception->errorCode());
            self::assertSame(
                InvalidCommandTagMetaException::ERROR_CODE . ': ' . $reason,
                $exception->getMessage(),
            );

            return;
        }

        self::fail('Expected invalid command metadata to be rejected.');
    }
}

/** Rich metadata fixture with no constructor invocation during tag validation. */
abstract class CommandTagSchemaFixtureBase implements CommandInterface
{
    public const string NAME = 'owner:run';
    public const string SUMMARY = 'Run the owner package workflow.';
    public const string GROUP = 'owner-tools';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [
        ['name' => 'source', 'summary' => 'Required source.', 'required' => true, 'variadic' => false],
        ['name' => 'filter', 'summary' => 'Optional filter.', 'required' => false, 'variadic' => false],
        ['name' => 'paths', 'summary' => 'Optional paths.', 'required' => false, 'variadic' => true],
    ];
    public const array OPTIONS = [
        ['name' => 'mode', 'summary' => 'Owner mode.', 'value' => 'required', 'repeatable' => false],
        ['name' => 'preset', 'summary' => 'Owner preset.', 'value' => 'optional', 'repeatable' => false],
        ['name' => 'item', 'summary' => 'Ordered items.', 'value' => 'required', 'repeatable' => true],
        ['name' => 'verbose', 'summary' => 'Verbose output.', 'value' => 'none', 'repeatable' => false],
    ];

    public function __construct()
    {
        throw new \LogicException('schema-fixture-must-not-be-instantiated');
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        return 0;
    }
}

final class CommandTagSchemaRichFixture extends CommandTagSchemaFixtureBase
{
    public const array SCOPE = [
        'kind' => 'console',
        'targets' => [['app' => 'console']],
        'selector' => null,
    ];
}

final class CommandTagSchemaFixedTargetFixture extends CommandTagSchemaFixtureBase
{
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [['app' => 'worker']],
        'selector' => null,
    ];
}

final class CommandTagSchemaSelectedTargetFixture extends CommandTagSchemaFixtureBase
{
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [['app' => 'web']],
        'selector' => 'mode',
    ];
}

final class CommandTagSchemaUnorderedTargetsFixture extends CommandTagSchemaFixtureBase
{
    public const array OPTIONS = [
        ...parent::OPTIONS,
        [
            'name' => 'target',
            'summary' => 'Application target.',
            'value' => 'required',
            'repeatable' => false,
        ],
    ];
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [
            ['app' => 'worker'],
            ['app' => 'api'],
            ['app' => 'web'],
        ],
        'selector' => 'mode',
    ];
}

final class CommandTagSchemaInvalidProjectTargetsFixture extends CommandTagSchemaFixtureBase
{
    public const array SCOPE = [
        'kind' => 'project',
        'targets' => [['app' => 'web']],
        'selector' => null,
    ];
}

final class CommandTagSchemaInvalidProjectSelectorFixture extends CommandTagSchemaFixtureBase
{
    public const array SCOPE = [
        'kind' => 'project',
        'targets' => [],
        'selector' => 'mode',
    ];
}

final class CommandTagSchemaMissingScopeFixture extends CommandTagSchemaFixtureBase
{
}

final class CommandTagSchemaUntypedScopeFixture extends CommandTagSchemaFixtureBase
{
    public const SCOPE = CommandTagSchemaRichFixture::SCOPE;
}

final class CommandTagSchemaNonPublicScopeFixture extends CommandTagSchemaFixtureBase
{
    protected const array SCOPE = CommandTagSchemaRichFixture::SCOPE;
}

final class CommandTagSchemaNullableScopeFixture extends CommandTagSchemaFixtureBase
{
    public const ?array SCOPE = CommandTagSchemaRichFixture::SCOPE;
}
