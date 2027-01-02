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

namespace Coretsia\Platform\Cli\Tests\Integration\Support;

use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Module\ModePresetSchemaValidator;
use Coretsia\Platform\Cli\Catalog\CommandAvailabilityResolver;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Catalog\CommandOverrides;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Command\HelpCommand;
use Coretsia\Platform\Cli\Command\ListCommand;
use Coretsia\Platform\Cli\Provider\CliServiceProvider;
use Coretsia\Platform\Cli\Tests\Fixture\ExternalCommand\ExternalCommandServiceProvider;
use Coretsia\Platform\Redaction\Redaction\DefaultSensitiveDataRedactor;
use Coretsia\Platform\Redaction\Redaction\SensitiveKeyClassifier;
use Coretsia\Platform\Redaction\Redaction\SensitiveValueClassifier;
use Coretsia\Platform\Redaction\Redaction\StableRedactionHasher;

/** An enabled test package contributes through its provider and Foundation DI tags. */
final class ExternalPackageCliFixture
{
    public readonly TaggedCommandApplicationFixture $cli;
    public readonly Container $container;
    public readonly CommandCatalog $catalog;

    public function __construct()
    {
        ExternalOwnerCommand::reset();
        $builder = new ContainerBuilder();
        $preset = new ModePresetSchemaValidator()->validate('micro', [
            'schemaVersion' => 1,
            'name' => 'micro',
            'description' => 'External package composition fixture.',
            'required' => ['core.foundation', 'core.kernel'],
            'modules' => [],
            'targetModules' => [
                'api' => [],
                'console' => ['platform.test-cli-external'],
                'web' => [],
                'worker' => ['platform.test-cli-unavailable'],
            ],
            'featureBundles' => [],
            'metadata' => [],
        ]);
        $availabilityContext = TaggedCommandApplicationFixture::registerProjectProviders(
            builder: $builder,
            applicationRoot: __DIR__,
            projectTargets: ['console', 'web'],
            preset: $preset,
            installedData: self::installedData(),
            nativeOrigins: [
                [
                    'serviceId' => ListCommand::class,
                    'kind' => 'native',
                    'moduleId' => 'platform.cli',
                    'providerClass' => CliServiceProvider::class,
                    'enabledTargets' => [['app' => 'console']],
                ],
                [
                    'serviceId' => HelpCommand::class,
                    'kind' => 'native',
                    'moduleId' => 'platform.cli',
                    'providerClass' => CliServiceProvider::class,
                    'enabledTargets' => [['app' => 'console']],
                ],
            ],
        );
        $builder->tag(
            ReservedTags::CLI_COMMAND,
            ListCommand::class,
            meta: self::meta(ListCommand::class),
        );
        $builder->tag(
            ReservedTags::CLI_COMMAND,
            HelpCommand::class,
            meta: self::meta(HelpCommand::class),
        );
        $this->catalog = new CommandCatalog(
            $builder->tagRegistry(),
            new CommandTagSchema(),
            new CommandOverrides(),
            [],
            CommandAvailabilityResolver::reservedBuiltInServiceIds(),
            new CommandAvailabilityResolver($availabilityContext),
        );
        $catalog = $this->catalog;
        $builder->factory(
            ListCommand::class,
            static fn (Container $container): ListCommand => new ListCommand($catalog),
        );
        $builder->factory(
            HelpCommand::class,
            static fn (Container $container): HelpCommand => new HelpCommand($catalog),
        );
        $this->container = $builder->build();
        $this->cli = new TaggedCommandApplicationFixture(
            $catalog,
            $this->container,
            new DefaultSensitiveDataRedactor(
                new SensitiveKeyClassifier(),
                new SensitiveValueClassifier(),
                new StableRedactionHasher(),
            ),
            $availabilityContext,
        );
    }

    /** @return list<array<string, mixed>> */
    private static function installedData(): array
    {
        return [
            [
                'root' => ['name' => 'coretsia/test-cli-consumer'],
                'versions' => [
                    'coretsia/core-foundation' => [
                        'type' => 'library',
                        'extra' => ['coretsia' => ['kind' => 'runtime', 'moduleId' => 'core.foundation']],
                    ],
                    'coretsia/core-kernel' => [
                        'type' => 'library',
                        'extra' => ['coretsia' => ['kind' => 'runtime', 'moduleId' => 'core.kernel']],
                    ],
                    'coretsia/platform-cli' => [
                        'type' => 'library',
                        'extra' => ['coretsia' => ['kind' => 'runtime', 'moduleId' => 'platform.cli']],
                    ],
                    'coretsia/test-cli-external' => [
                        'type' => 'library',
                        'extra' => [
                            'coretsia' => [
                                'kind' => 'runtime',
                                'moduleId' => 'platform.test-cli-external',
                                'consoleProviders' => [
                                    [
                                        'providerClass' => ExternalOwnerServiceProvider::class,
                                        'availability' => 'enabled',
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'coretsia/test-cli-unavailable' => [
                        'type' => 'library',
                        'extra' => [
                            'coretsia' => [
                                'kind' => 'runtime',
                                'moduleId' => 'platform.test-cli-unavailable',
                                'consoleProviders' => [
                                    [
                                        'providerClass' => ExternalCommandServiceProvider::class,
                                        'availability' => 'enabled',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function meta(string $command): array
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
}
