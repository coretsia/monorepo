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

namespace Coretsia\Kernel\Tests\Integration;

use Coretsia\Contracts\Module\ModuleDescriptor;
use Coretsia\Kernel\Module\ComposerInstalledMetadataProvider;
use Coretsia\Kernel\Module\ComposerManifestReader;
use Coretsia\Kernel\Module\Exception\ModuleManifestInvalidException;
use PHPUnit\Framework\TestCase;

final class ComposerManifestReaderReadsOnlyComposerMetadataTest extends TestCase
{
    public function testReadsRuntimeModulesOnlyFromInjectedComposerInstalledMetadata(): void
    {
        $manifest = self::readerForInstalledData([
            [
                'root' => [
                    'name' => 'coretsia/test-app',
                    'type' => 'project',
                    'extra' => [],
                ],
                'versions' => [
                    /*
                     * This package intentionally looks like a normal installed
                     * Composer package but has no extra.coretsia metadata. It
                     * must not become a runtime module.
                     */
                    'acme/not-a-coretsia-module' => [
                        'type' => 'library',
                        'install_path' => '/tmp/must-not-be-read',
                        'extra' => [
                            'unrelated' => [
                                'ratio' => 1.25,
                                'nestedEmptyObject' => new \stdClass(),
                            ],
                        ],
                    ],
                    'coretsia/core-kernel' => [
                        'type' => 'library',
                        'install_path' => '/tmp/must-not-be-exported',
                        'extra' => [
                            'coretsia' => [
                                'moduleId' => 'core.kernel',
                                'kind' => 'runtime',
                                'requires' => [
                                    'platform.cli',
                                    'core.foundation',
                                    'core.foundation',
                                ],
                                'conflicts' => [
                                    'platform.http',
                                    'platform.routing',
                                    'platform.http',
                                ],
                                'providers' => [
                                    'Coretsia\Kernel\Provider\KernelServiceProvider',
                                ],
                                'defaultsConfigPath' => 'config/kernel.php',
                            ],
                        ],
                        'dev_requirement' => false,
                    ],
                    'coretsia/core-foundation' => [
                        'type' => 'library',
                        'extra' => [
                            'coretsia' => [
                                'moduleId' => 'core.foundation',
                                'kind' => 'runtime',
                            ],
                        ],
                        'dev_requirement' => false,
                    ],
                    'coretsia/platform-cli' => [
                        'type' => 'library',
                        'extra' => [
                            'coretsia' => [
                                'moduleId' => 'platform.cli',
                                'kind' => 'runtime',
                            ],
                        ],
                        'dev_requirement' => false,
                    ],
                ],
            ],
        ])->read();

        self::assertSame(
            [
                'core.foundation',
                'core.kernel',
                'platform.cli',
            ],
            $manifest->ids(),
        );

        self::assertFalse($manifest->has('acme.not-a-coretsia-module'));

        $kernel = $manifest->get('core.kernel');

        self::assertInstanceOf(ModuleDescriptor::class, $kernel);
        self::assertSame('core.kernel', $kernel->moduleId());
        self::assertSame('coretsia/core-kernel', $kernel->composerName());
        self::assertSame('runtime', $kernel->packageKind());

        self::assertSame(
            [
                'core.foundation',
                'platform.cli',
            ],
            $kernel->metadata()['requires'] ?? null,
        );

        self::assertSame(
            [
                'platform.http',
                'platform.routing',
            ],
            $kernel->metadata()['conflicts'] ?? null,
        );

        self::assertSame(
            [
                'Coretsia\Kernel\Provider\KernelServiceProvider',
            ],
            $kernel->metadata()['providers'] ?? null,
        );

        /*
         * defaultsConfigPath may be read as descriptor metadata, but it must
         * not be used as diagnostics or discovery identity.
         */
        self::assertSame(
            'config/kernel.php',
            $kernel->metadata()['defaultsConfigPath'] ?? null,
        );
    }

    public function testReadsConsoleProvidersWithoutLoadingClassesOrAccessingPackageSources(): void
    {
        $autoloadAttempts = [];
        $guard = static function (string $class) use (&$autoloadAttempts): void {
            if (\str_starts_with(\strtolower($class), 'fixture\\manifestmetadata\\')) {
                $autoloadAttempts[] = $class;
            }
        };

        self::assertTrue(
            \stream_wrapper_register(
                'coretsia-manifest-source-probe',
                ManifestSourceAccessProbe::class,
            ),
        );

        try {
            ManifestSourceAccessProbe::$accesses = 0;
            \spl_autoload_register($guard, prepend: true);

            try {
                $manifest = self::readerForInstalledData([
                    [
                        'root' => [],
                        'versions' => [
                            'coretsia/core-kernel' => [
                                'type' => 'library',
                                'install_path' => 'coretsia-manifest-source-probe://core-kernel',
                                'extra' => [
                                    'coretsia' => [
                                        'moduleId' => 'core.kernel',
                                        'kind' => 'runtime',
                                        'moduleClass' => 'Fixture\\ManifestMetadata\\KernelModule',
                                        'providers' => [
                                            'Fixture\\ManifestMetadata\\RuntimeProvider',
                                        ],
                                        'consoleProviders' => [
                                            [
                                                'providerClass' => 'Fixture\\ManifestMetadata\\ZuluConsoleProvider',
                                                'availability' => 'enabled',
                                            ],
                                            [
                                                'providerClass' => 'Fixture\\ManifestMetadata\\AlphaConsoleProvider',
                                                'availability' => 'installed-project',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ])->read();
            } finally {
                \spl_autoload_unregister($guard);
            }

            $kernel = $manifest->get('core.kernel');

            self::assertSame(['core.kernel'], $manifest->ids());
            self::assertInstanceOf(ModuleDescriptor::class, $kernel);
            self::assertSame('Fixture\\ManifestMetadata\\KernelModule', $kernel->moduleClass());
            self::assertSame(
                ['Fixture\\ManifestMetadata\\RuntimeProvider'],
                $kernel->metadata()['providers'] ?? null,
            );
            self::assertSame(
                [
                    [
                        'availability' => 'enabled',
                        'providerClass' => 'Fixture\\ManifestMetadata\\ZuluConsoleProvider',
                    ],
                    [
                        'availability' => 'installed-project',
                        'providerClass' => 'Fixture\\ManifestMetadata\\AlphaConsoleProvider',
                    ],
                ],
                $kernel->metadata()['consoleProviders'] ?? null,
            );
            self::assertSame([], $autoloadAttempts);
            self::assertSame(0, ManifestSourceAccessProbe::$accesses);
        } finally {
            ManifestSourceAccessProbe::$accesses = 0;
            self::assertTrue(\stream_wrapper_unregister('coretsia-manifest-source-probe'));
        }
    }

    public function testMalformedCoretsiaMetadataRemainsRejected(): void
    {
        $reader = self::readerForInstalledData([
            [
                'root' => [
                    'name' => 'coretsia/test-app',
                    'type' => 'project',
                    'extra' => [],
                ],
                'versions' => [
                    'coretsia/broken-runtime' => [
                        'type' => 'library',
                        'extra' => [
                            'coretsia' => [
                                'kind' => 'runtime',
                                'moduleId' => 123,
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $this->expectException(ModuleManifestInvalidException::class);
        $reader->read();
    }

    /**
     * @param list<array<string, mixed>> $installedData
     */
    private static function readerForInstalledData(array $installedData): ComposerManifestReader
    {
        return new ComposerManifestReader(
            new ComposerInstalledMetadataProvider($installedData),
        );
    }
}

final class ManifestSourceAccessProbe
{
    public mixed $context = null;

    public static int $accesses = 0;

    public function url_stat(string $path, int $flags): array|false
    {
        ++self::$accesses;

        return false;
    }

    public function stream_open(
        string $path,
        string $mode,
        int $options,
        ?string &$openedPath,
    ): bool {
        ++self::$accesses;

        return false;
    }

    public function dir_opendir(string $path, int $options): bool
    {
        ++self::$accesses;

        return false;
    }
}
