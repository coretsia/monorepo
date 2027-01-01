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

namespace Coretsia\Platform\Cli\Tests\Contract;

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionKind;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TaggedService;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Config\ArrayConfigRepository;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Platform\Cli\Catalog\CommandAvailabilityResolver;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Catalog\CommandOverrides;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Command\DoctorCommand;
use Coretsia\Platform\Cli\Command\HelpCommand;
use Coretsia\Platform\Cli\Command\ListCommand;
use Coretsia\Platform\Cli\Command\WorkflowListCommand;
use Coretsia\Platform\Cli\Command\WorkflowRunCommand;
use Coretsia\Platform\Cli\Exception\CliConfigInvalidException;
use Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException;
use Coretsia\Platform\Cli\Provider\CliServiceFactory;
use Coretsia\Platform\Cli\Provider\CliServiceProvider;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalOwnerCommand;
use Coretsia\Platform\Http\Console\MaintenanceDisableCommand;
use Coretsia\Platform\Http\Console\MaintenanceEnableCommand;
use Coretsia\Platform\Http\Console\MaintenanceStatusCommand;
use Coretsia\Platform\Http\Provider\HttpConsoleServiceProvider;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Coretsia\Platform\Routing\Console\RoutesValidateCommand;
use Coretsia\Platform\Routing\Provider\RoutingConsoleServiceProvider;
use Coretsia\Platform\Worker\Console\WorkerHealthCommand;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Console\WorkerStatusCommand;
use Coretsia\Platform\Worker\Console\WorkerStopCommand;
use Coretsia\Platform\Worker\Provider\WorkerConsoleServiceProvider;
use Coretsia\Platform\Worker\Provider\WorkerLifecycleConsoleServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CommandScopeAndAvailabilityContractTest extends TestCase
{
    /**
     * @param class-string<ContainerDefinitionProviderInterface> $providerClass
     * @param list<class-string> $commands
     */
    #[DataProvider('ownerProviders')]
    public function testActualOwnerProvidersDeclareOnlyCanonicalSevenKeyMetadata(
        string $providerClass,
        array $commands,
    ): void {
        $definitions = new ContainerDefinitionBuilder();
        $provider = new $providerClass();
        $provider->define($definitions, new ContainerDefinitionContext([]));

        $schema = new CommandTagSchema();
        $actual = [];

        foreach ($definitions->build()->toDescriptorStream() as $operation) {
            if (
                $operation['kind'] !== ContainerDefinitionKind::TAG->value
                || $operation['tag'] !== ReservedTags::CLI_COMMAND
            ) {
                continue;
            }

            $command = $operation['serviceId'];
            self::assertContains($command, $commands);
            self::assertNotContains($command, $actual);
            self::assertSame(0, $operation['priority']);
            self::assertSame(
                ['arguments', 'group', 'hidden', 'name', 'options', 'scope', 'summary'],
                \array_keys($operation['meta']),
            );
            $scopeConstant = new \ReflectionClassConstant($command, 'SCOPE');
            self::assertTrue($scopeConstant->isPublic());
            $type = $scopeConstant->getType();
            self::assertInstanceOf(\ReflectionNamedType::class, $type);
            self::assertSame('array', $type->getName());
            self::assertFalse($type->allowsNull());

            $descriptor = $schema->validate(
                new TaggedService(
                    id: $command,
                    priority: $operation['priority'],
                    meta: $operation['meta'],
                ),
            );
            $expected = CommandTagSchema::normalize(self::metadata($command));
            self::assertSame($expected, $operation['meta']);
            self::assertSame($expected['scope'], $descriptor->scope()->toArray());
            self::assertNull($descriptor->owner());
            self::assertSame([], $descriptor->effectiveTargets());

            self::assertNoConcreteCliDependency($command);
            $actual[] = $command;
        }

        self::assertEqualsCanonicalizing($commands, $actual);
        self::assertNoConcreteCliDependency($providerClass);

        $providerPath = new \ReflectionClass($providerClass)->getFileName();
        self::assertIsString($providerPath);
        $composer = \file_get_contents(\dirname($providerPath, 3) . '/composer.json');
        self::assertIsString($composer);
        $manifest = \json_decode($composer, true, 512, \JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('coretsia/platform-cli', $manifest['require']);
        self::assertNotContains('platform.cli', $manifest['extra']['coretsia']['requires']);
    }

    /** @return iterable<string, array{class-string, list<class-string>}> */
    public static function ownerProviders(): iterable
    {
        yield 'http' => [
            HttpConsoleServiceProvider::class,
            [
                MaintenanceEnableCommand::class,
                MaintenanceDisableCommand::class,
                MaintenanceStatusCommand::class,
            ],
        ];
        yield 'routing' => [
            RoutingConsoleServiceProvider::class,
            [RoutesCompileCommand::class, RoutesValidateCommand::class],
        ];
        yield 'worker-startup' => [WorkerConsoleServiceProvider::class, [WorkerStartCommand::class]];
        yield 'worker-lifecycle' => [
            WorkerLifecycleConsoleServiceProvider::class,
            [
                WorkerStopCommand::class,
                WorkerStatusCommand::class,
                WorkerHealthCommand::class,
            ],
        ];
    }

    public function testCanonicalProviderWiresExistingTagRegistryAndTrustedContext(): void
    {
        $definitions = new ContainerDefinitionBuilder();
        new CliServiceProvider()->define($definitions, new ContainerDefinitionContext([]));
        $set = $definitions->build();

        self::assertContains(TagRegistry::class, $set->requiredServiceIds());
        self::assertContains(CommandAvailabilityContextInterface::class, $set->requiredServiceIds());

        $bindings = [];
        $nativeCommands = [];
        foreach ($set->toDescriptorStream() as $operation) {
            $id = $operation['id'] ?? $operation['alias'] ?? null;
            if ($id !== null) {
                self::assertArrayNotHasKey($id, $bindings);
                $bindings[$id] = $operation;
            }

            if (
                $operation['kind'] === ContainerDefinitionKind::TAG->value
                && $operation['tag'] === ReservedTags::CLI_COMMAND
            ) {
                $command = $operation['serviceId'];
                self::assertNotContains($command, $nativeCommands);
                self::assertSame(0, $operation['priority']);
                self::assertSame(
                    ['arguments', 'group', 'hidden', 'name', 'options', 'scope', 'summary'],
                    \array_keys($operation['meta']),
                );
                self::assertSame(CommandTagSchema::normalize(self::metadata($command)), $operation['meta']);
                new CommandTagSchema()->validate(new TaggedService(id: $command, meta: $operation['meta']));
                $nativeCommands[] = $command;
            }
        }
        self::assertEqualsCanonicalizing([
            DoctorCommand::class,
            HelpCommand::class,
            ListCommand::class,
            WorkflowListCommand::class,
            WorkflowRunCommand::class,
        ], $nativeCommands);

        self::assertArrayNotHasKey(TagRegistry::class, $bindings);
        self::assertArrayNotHasKey(CommandAvailabilityContextInterface::class, $bindings);
        self::assertSame([
            'arguments' => [
                ContainerValueReference::service(ConfigRepositoryInterface::class)->toArray(),
                ContainerValueReference::service(TagRegistry::class)->toArray(),
                ContainerValueReference::service(CommandTagSchema::class)->toArray(),
                ContainerValueReference::service(CommandOverrides::class)->toArray(),
                ContainerValueReference::service(CommandAvailabilityResolver::class)->toArray(),
            ],
            'factoryClass' => CliServiceFactory::class,
            'id' => CommandCatalog::class,
            'kind' => ContainerDefinitionKind::SERVICE_FACTORY_CLASS_METHOD->value,
            'method' => 'commandCatalog',
            'shared' => true,
        ], $bindings[CommandCatalog::class]);
        self::assertSame([
            'arguments' => [ContainerValueReference::service(CommandAvailabilityContextInterface::class)->toArray()],
            'factoryClass' => CliServiceFactory::class,
            'id' => CommandAvailabilityResolver::class,
            'kind' => ContainerDefinitionKind::SERVICE_FACTORY_CLASS_METHOD->value,
            'method' => 'commandAvailabilityResolver',
            'shared' => true,
        ], $bindings[CommandAvailabilityResolver::class]);
    }

    public function testCatalogProjectsOnlyTrustedOwnerAndEffectiveTargetsWithoutChangingStaticMetadata(): void
    {
        $registry = self::registry();
        $context = self::context();
        $schema = new CommandTagSchema();
        $tagged = $registry->all(ReservedTags::CLI_COMMAND);
        $metadata = self::metadata(RoutesCompileCommand::class);

        $registry->add(ReservedTags::CLI_COMMAND, RoutesCompileCommand::class, meta: $metadata + ['owner' => 'forged']);
        $registry->add('other.tag', WorkerStartCommand::class, meta: self::metadata(WorkerStartCommand::class));

        self::assertSame($tagged, $registry->all(ReservedTags::CLI_COMMAND));

        $catalog = self::catalog($registry, $context);
        $routing = $catalog->require(RoutesCompileCommand::NAME);
        $application = $catalog->require(ExternalOwnerCommand::NAME);
        self::assertCount(2, $catalog->descriptors());
        self::assertNull($catalog->find(WorkerStartCommand::NAME));
        self::assertSame([
            'kind' => 'target',
            'selector' => 'app',
            'targets' => [['app' => 'api'], ['app' => 'web']],
        ], $routing->scope()->toArray());
        self::assertSame(['web'], $routing->effectiveTargets());
        self::assertSame('platform.routing', $routing->owner());
        self::assertSame('application', $application->owner());
        self::assertSame(['console'], $application->effectiveTargets());

        $overridden = self::catalog($registry, $context, [
            RoutesCompileCommand::NAME => [
                'summary' => 'Compile application routes.',
                'group' => 'operations',
                'hidden' => true,
            ],
        ])->require(RoutesCompileCommand::NAME);

        self::assertSame('Compile application routes.', $overridden->summary());
        self::assertSame('operations', $overridden->group());
        self::assertTrue($overridden->hidden());
        self::assertSame($routing->scope()->toArray(), $overridden->scope()->toArray());
        self::assertSame($routing->effectiveTargets(), $overridden->effectiveTargets());
        self::assertSame($routing->owner(), $overridden->owner());
        self::assertSame($routing->serviceId(), $overridden->serviceId());
        self::assertSame($routing->arguments(), $overridden->arguments());
        self::assertSame($routing->options(), $overridden->options());
        self::assertFalse($routing->hidden());
        self::assertSame($tagged, $registry->all(ReservedTags::CLI_COMMAND));
        self::assertSame(
            $routing->scope()->toArray(),
            $schema->validate(
                new TaggedService(id: RoutesCompileCommand::class, meta: $metadata),
            )->scope()->toArray(),
        );
    }

    #[DataProvider('forgedFields')]
    public function testRawTagCannotSupplyTrustedOriginOrEffectiveTargets(string $field, mixed $value): void
    {
        $registry = new TagRegistry();
        $registry->add(
            ReservedTags::CLI_COMMAND,
            RoutesCompileCommand::class,
            meta: self::metadata(
                RoutesCompileCommand::class,
            ) + [$field => $value],
        );
        $context = $this->createMock(CommandAvailabilityContextInterface::class);
        $context->expects(self::never())->method('originForService');

        $this->expectException(InvalidCommandTagMetaException::class);
        $this->expectExceptionMessage('CORETSIA_CLI_INVALID_COMMAND_META: command-meta-schema-invalid');

        self::catalog($registry, $context);
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function forgedFields(): iterable
    {
        yield 'origin' => ['origin', ['kind' => 'native', 'moduleId' => 'platform.cli']];
        yield 'owner' => ['owner', 'platform.cli'];
        yield 'provider' => ['providerClass', CliServiceProvider::class];
        yield 'enabled-targets' => ['enabledTargets', ['api', 'web']];
        yield 'effective-targets' => ['effectiveTargets', ['api', 'web']];
        yield 'targets' => ['targets', [['app' => 'api']]];
    }

    #[DataProvider('forbiddenOverrides')]
    public function testPresentationOverrideCannotChangeScopeOrAvailability(array $fields): void
    {
        $this->expectException(CliConfigInvalidException::class);
        $this->expectExceptionMessage('CORETSIA_CLI_CONFIG_INVALID: cli-command-overrides-invalid');

        self::catalog(self::registry(), self::context(), [RoutesCompileCommand::NAME => $fields]);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function forbiddenOverrides(): iterable
    {
        yield 'scope' => [['scope' => ['kind' => 'project', 'targets' => [], 'selector' => null]]];
        yield 'owner' => [['owner' => 'platform.cli']];
        yield 'effective-targets' => [['effectiveTargets' => ['api', 'web']]];
        yield 'targets' => [['targets' => ['api', 'web']]];
        yield 'selector' => [['selector' => null]];
        yield 'origin' => [['origin' => ['kind' => 'project-contribution']]];
    }

    private static function registry(): TagRegistry
    {
        $registry = new TagRegistry();
        foreach ([RoutesCompileCommand::class, ExternalOwnerCommand::class] as $command) {
            $registry->add(ReservedTags::CLI_COMMAND, $command, meta: self::metadata($command));
        }

        return $registry;
    }

    private static function context(): ConsoleCommandAvailabilityContext
    {
        return new ConsoleCommandAvailabilityContext(
            [['app' => 'api'], ['app' => 'console'], ['app' => 'web']],
            [
                [
                    'serviceId' => RoutesCompileCommand::class,
                    'kind' => 'contribution',
                    'moduleId' => 'platform.routing',
                    'providerClass' => RoutingConsoleServiceProvider::class,
                    'enabledTargets' => [['app' => 'web']],
                ],
                [
                    'serviceId' => ExternalOwnerCommand::class,
                    'kind' => 'application',
                    'moduleId' => null,
                    'providerClass' => 'Fixture\\Application\\Provider',
                    'enabledTargets' => [['app' => 'console']],
                ],
            ],
        );
    }

    private static function catalog(
        TagRegistry $registry,
        CommandAvailabilityContextInterface $context,
        array $overrides = [],
    ): CommandCatalog {
        return CliServiceFactory::commandCatalog(
            new ArrayConfigRepository(['cli' => ['commands' => ['overrides' => $overrides]]], []),
            $registry,
            new CommandTagSchema(),
            new CommandOverrides(),
            CliServiceFactory::commandAvailabilityResolver($context),
        );
    }

    /** @param class-string $command */
    private static function metadata(string $command): array
    {
        return [
            'name' => $command::NAME,
            'summary' => $command::SUMMARY,
            'group' => $command::GROUP,
            'hidden' => $command::HIDDEN,
            'arguments' => $command::ARGUMENTS,
            'options' => $command::OPTIONS,
            'scope' => $command::SCOPE,
        ];
    }

    /** @param class-string $class */
    private static function assertNoConcreteCliDependency(string $class): void
    {
        $path = new \ReflectionClass($class)->getFileName();
        self::assertIsString($path);
        $source = \file_get_contents($path);
        self::assertIsString($source);
        self::assertDoesNotMatchRegularExpression('~Coretsia\\\\+Platform\\\\+Cli\b~i', $source, $class);
    }
}
