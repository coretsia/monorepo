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

use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Platform\Cli\Catalog\CommandAvailabilityResolver;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Catalog\CommandOverrides;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalCommandServiceProvider;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalModeCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CommandCatalogRejectsMetadataConstantMismatchTest extends TestCase
{
    #[DataProvider('mismatchedMetadata')]
    public function testRejectsValidButMismatchedClassMetadata(string $field, mixed $replacement): void
    {
        $metadata = self::metadata();
        $metadata[$field] = $replacement;

        $registry = new TagRegistry();
        $registry->add(ReservedTags::CLI_COMMAND, ExternalModeCommand::class, meta: $metadata);

        foreach ([true, false] as $available) {
            try {
                self::catalog($registry, $available);
            } catch (InvalidCommandTagMetaException $exception) {
                self::assertSame(InvalidCommandTagMetaException::REASON_IDENTITY_MISMATCH, $exception->reason());
                self::assertSame(InvalidCommandTagMetaException::ERROR_CODE, $exception->errorCode());
                continue;
            }

            self::fail('Tagged metadata must match static command constants before service instantiation.');
        }
    }

    public function testMalformedMetadataCannotBeDiscardedAsUnavailable(): void
    {
        $validRegistry = new TagRegistry();
        $validRegistry->add(
            ReservedTags::CLI_COMMAND,
            ExternalModeCommand::class,
            meta: self::metadata(),
        );

        self::assertNotNull(self::catalog($validRegistry, available: true)->find(ExternalModeCommand::NAME));
        self::assertNull(self::catalog($validRegistry, available: false)->find(ExternalModeCommand::NAME));

        $metadata = self::metadata();
        $metadata['scope']['targets'] = [['app' => 'worker']];

        $registry = new TagRegistry();
        $registry->add(
            ReservedTags::CLI_COMMAND,
            ExternalModeCommand::class,
            meta: $metadata,
        );

        try {
            self::catalog($registry, available: false);
        } catch (InvalidCommandTagMetaException $exception) {
            self::assertSame(InvalidCommandTagMetaException::REASON_SCHEMA_INVALID, $exception->reason());
            self::assertSame(InvalidCommandTagMetaException::ERROR_CODE, $exception->errorCode());
            return;
        }

        self::fail('Unavailable registrations must not bypass command metadata validation.');
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function mismatchedMetadata(): iterable
    {
        yield 'name' => ['name', 'external:changed'];
        yield 'summary' => ['summary', 'An alternative safe summary.'];
        yield 'group' => ['group', 'other'];
        yield 'hidden' => ['hidden', true];
        yield 'arguments' => [
            'arguments',
            [
                ['name' => 'source', 'summary' => 'Source argument.', 'required' => true, 'variadic' => false],
            ],
        ];
        yield 'options' => ['options', []];
        yield 'scope-kind' => [
            'scope',
            [
                'kind' => 'target',
                'targets' => [['app' => 'console']],
                'selector' => null,
            ],
        ];
        yield 'scope-target' => [
            'scope',
            [
                'kind' => 'target',
                'targets' => [['app' => 'worker']],
                'selector' => null,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function metadata(): array
    {
        return [
            'name' => ExternalModeCommand::NAME,
            'summary' => ExternalModeCommand::SUMMARY,
            'group' => ExternalModeCommand::GROUP,
            'hidden' => ExternalModeCommand::HIDDEN,
            'arguments' => ExternalModeCommand::ARGUMENTS,
            'options' => ExternalModeCommand::OPTIONS,
            'scope' => ExternalModeCommand::SCOPE,
        ];
    }

    private static function catalog(TagRegistry $registry, bool $available): CommandCatalog
    {
        $context = new ConsoleCommandAvailabilityContext(
            projectTargets: [
                ['app' => 'console'],
                ['app' => 'web'],
                ['app' => 'worker'],
            ],
            serviceOrigins: [
                [
                    'serviceId' => ExternalModeCommand::class,
                    'kind' => $available ? 'native' : 'contribution',
                    'moduleId' => 'test.external',
                    'providerClass' => ExternalCommandServiceProvider::class,
                    'enabledTargets' => [
                        ['app' => $available ? 'console' : 'web'],
                    ],
                ],
            ],
        );

        return new CommandCatalog(
            $registry,
            new CommandTagSchema(),
            new CommandOverrides(),
            [],
            [],
            new CommandAvailabilityResolver($context),
        );
    }
}
