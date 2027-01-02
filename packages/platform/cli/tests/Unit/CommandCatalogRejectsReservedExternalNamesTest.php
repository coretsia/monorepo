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
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Platform\Cli\Catalog\CommandAvailabilityResolver;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Catalog\CommandOverrides;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Command\ConfigCompileCommand;
use Coretsia\Platform\Cli\Command\DoctorCommand;
use Coretsia\Platform\Cli\Command\HelpCommand;
use Coretsia\Platform\Cli\Command\ListCommand;
use Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException;
use Coretsia\Platform\Cli\Provider\CliServiceProvider;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalCommandServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CommandCatalogRejectsReservedExternalNamesTest extends TestCase
{
    #[DataProvider('externalReservedNames')]
    public function testExternalServiceCannotOwnAReservedName(string $serviceId): void
    {
        $registry = new TagRegistry();
        $registry->add(ReservedTags::CLI_COMMAND, $serviceId, meta: self::metadata($serviceId));

        foreach (
            [
                self::origin($serviceId),
                self::origin(
                    $serviceId,
                    moduleId: 'platform.cli',
                    providerClass: CliServiceProvider::class,
                ),
            ] as $origin
        ) {
            try {
                self::catalog($registry, [$origin]);
            } catch (InvalidCommandTagMetaException $exception) {
                self::assertSame(InvalidCommandTagMetaException::REASON_RESERVED_NAME, $exception->reason());
                self::assertSame(InvalidCommandTagMetaException::ERROR_CODE, $exception->errorCode());
                continue;
            }

            self::fail('An external class must not own a reserved built-in command name.');
        }
    }

    /** @return iterable<string, array{class-string}> */
    public static function externalReservedNames(): iterable
    {
        yield 'doctor' => [ExternalDoctorIdentity::class];
        yield 'help' => [ExternalHelpIdentity::class];
        yield 'list' => [ExternalListIdentity::class];
        yield 'unavailable-help' => [ExternalUnavailableHelpIdentity::class];
        yield 'protected-target-command' => [ExternalConfigCompileIdentity::class];
    }

    public function testExactlyCanonicalBuiltinIdsAreAccepted(): void
    {
        $registry = new TagRegistry();
        $origins = [];

        foreach (
            [
                ListCommand::class,
                DoctorCommand::class,
                HelpCommand::class,
                ConfigCompileCommand::class,
            ] as $class
        ) {
            $registry->add(ReservedTags::CLI_COMMAND, $class, meta: self::metadata($class));
            $origins[] = self::origin(
                $class,
                moduleId: 'platform.cli',
                providerClass: CliServiceProvider::class,
            );
        }

        $catalog = self::catalog($registry, $origins);
        self::assertSame(
            ['config:compile', 'doctor', 'help', 'list'],
            \array_keys($catalog->descriptors()),
        );
        self::assertSame(DoctorCommand::class, $catalog->require('doctor')->serviceId());
        self::assertSame(HelpCommand::class, $catalog->require('help')->serviceId());
        self::assertSame(ListCommand::class, $catalog->require('list')->serviceId());

        $compile = $catalog->require(ConfigCompileCommand::NAME);
        self::assertSame(ConfigCompileCommand::class, $compile->serviceId());
        self::assertSame('platform.cli', $compile->owner());
        self::assertSame('target', $compile->scope()->kind());
        self::assertSame(['console', 'web', 'worker'], $compile->effectiveTargets());
    }

    public function testCanonicalBuiltinIdsCannotUseExternalOrContributionOrigins(): void
    {
        foreach ([DoctorCommand::class, ConfigCompileCommand::class] as $class) {
            $registry = new TagRegistry();
            $registry->add(ReservedTags::CLI_COMMAND, $class, meta: self::metadata($class));

            foreach (
                [
                    self::origin($class),
                    self::origin(
                        $class,
                        kind: 'contribution',
                        moduleId: 'platform.cli',
                        providerClass: CliServiceProvider::class,
                        enabledTargets: [['app' => 'web']],
                    ),
                    self::origin(
                        $class,
                        kind: 'application',
                        moduleId: null,
                        providerClass: self::class,
                    ),
                ] as $origin
            ) {
                try {
                    self::catalog($registry, [$origin]);
                } catch (InvalidCommandTagMetaException $exception) {
                    self::assertSame(
                        InvalidCommandTagMetaException::REASON_RESERVED_NAME,
                        $exception->reason(),
                    );
                    self::assertSame(InvalidCommandTagMetaException::ERROR_CODE, $exception->errorCode());
                    continue;
                }

                self::fail('A protected built-in requires the canonical native CLI origin.');
            }
        }
    }

    public function testNonCanonicalReservedServiceIdMapIsRejected(): void
    {
        $registry = new TagRegistry();
        foreach (
            [
                ['doctor' => ExternalDoctorIdentity::class],
                ['help' => ExternalHelpIdentity::class],
                ['list' => ExternalListIdentity::class],
                ['config:compile' => ExternalConfigCompileIdentity::class],
                ['unknown' => DoctorCommand::class],
            ] as $invalidMap
        ) {
            try {
                new CommandCatalog(
                    $registry,
                    new CommandTagSchema(),
                    new CommandOverrides(),
                    [],
                    $invalidMap,
                    new CommandAvailabilityResolver(
                        new ConsoleCommandAvailabilityContext(
                            projectTargets: [['app' => 'console']],
                            serviceOrigins: [],
                        ),
                    ),
                );
            } catch (InvalidCommandTagMetaException $exception) {
                self::assertSame(InvalidCommandTagMetaException::REASON_RESERVED_NAME, $exception->reason());
                continue;
            }
            self::fail('The reserved built-in identity map must be immutable and canonical.');
        }
    }

    /** @param class-string $class @return array<string, mixed> */
    private static function metadata(string $class): array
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
     * @param list<array{
     *     serviceId: string,
     *     kind: 'native'|'contribution'|'application',
     *     moduleId: string|null,
     *     providerClass: string,
     *     enabledTargets: list<array{app: string}>
     * }> $origins
     */
    private static function catalog(TagRegistry $registry, array $origins): CommandCatalog
    {
        return new CommandCatalog(
            $registry,
            new CommandTagSchema(),
            new CommandOverrides(),
            [],
            CommandAvailabilityResolver::reservedBuiltInServiceIds(),
            new CommandAvailabilityResolver(
                new ConsoleCommandAvailabilityContext(
                    projectTargets: [
                        ['app' => 'console'],
                        ['app' => 'web'],
                        ['app' => 'worker'],
                    ],
                    serviceOrigins: $origins,
                ),
            ),
        );
    }

    /**
     * @param 'native'|'contribution'|'application' $kind
     * @param list<array{app: string}> $enabledTargets
     * @return array{
     *     serviceId: string,
     *     kind: 'native'|'contribution'|'application',
     *     moduleId: string|null,
     *     providerClass: string,
     *     enabledTargets: list<array{app: string}>
     * }
     */
    private static function origin(
        string $serviceId,
        string $kind = 'native',
        ?string $moduleId = 'test.external',
        string $providerClass = ExternalCommandServiceProvider::class,
        array $enabledTargets = [['app' => 'console']],
    ): array {
        return [
            'serviceId' => $serviceId,
            'kind' => $kind,
            'moduleId' => $moduleId,
            'providerClass' => $providerClass,
            'enabledTargets' => $enabledTargets,
        ];
    }
}

abstract class ExternalReservedIdentity implements CommandInterface
{
    public const string SUMMARY = 'External reserved identity fixture.';
    public const string GROUP = 'external';
    public const bool HIDDEN = false;
    public const array ARGUMENTS = [];
    public const array OPTIONS = [];
    public const array SCOPE = [
        'kind' => 'project',
        'targets' => [],
        'selector' => null,
    ];

    public function __construct()
    {
        throw new \LogicException('reserved-command-construction-forbidden');
    }

    public function name(): string
    {
        return static::NAME;
    }

    public function run(InputInterface $input, OutputInterface $output): int
    {
        return 0;
    }
}

final class ExternalDoctorIdentity extends ExternalReservedIdentity
{
    public const string NAME = 'doctor';
}

final class ExternalHelpIdentity extends ExternalReservedIdentity
{
    public const string NAME = 'help';
}

final class ExternalListIdentity extends ExternalReservedIdentity
{
    public const string NAME = 'list';
}

final class ExternalUnavailableHelpIdentity extends ExternalReservedIdentity
{
    public const string NAME = 'help';
    public const array SCOPE = [
        'kind' => 'target',
        'targets' => [['app' => 'worker']],
        'selector' => null,
    ];
}

final class ExternalConfigCompileIdentity extends ExternalReservedIdentity
{
    public const string NAME = ConfigCompileCommand::NAME;
    public const array OPTIONS = ConfigCompileCommand::OPTIONS;
    public const array SCOPE = ConfigCompileCommand::SCOPE;
}
