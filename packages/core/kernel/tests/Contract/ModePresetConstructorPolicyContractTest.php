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

namespace Coretsia\Kernel\Tests\Contract;

use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Kernel\Module\ModePreset;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModePresetConstructorPolicyContractTest extends TestCase
{
    private const array EMPTY_TARGET_MODULES = [
        'api' => [],
        'console' => [],
        'web' => [],
        'worker' => [],
    ];

    /**
     * @param array<string, mixed> $featureBundles
     * @param array<string, mixed> $metadata
     */
    #[DataProvider('unsafeDirectConstructionProvider')]
    public function testModePresetDirectConstructionRejectsSchemaWeakerValues(
        string $name,
        ?string $description,
        array $featureBundles,
        array $metadata,
        string $expectedReason,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedReason);

        new ModePreset(
            schemaVersion: 1,
            name: $name,
            description: $description,
            required: [
                self::moduleId('core.kernel'),
            ],
            modules: [],
            targetModules: self::EMPTY_TARGET_MODULES,
            featureBundles: $featureBundles,
            metadata: $metadata,
        );
    }

    /**
     * @return iterable<string, array{
     *     name: string,
     *     description: string|null,
     *     featureBundles: array<string, mixed>,
     *     metadata: array<string, mixed>,
     *     expectedReason: string
     * }>
     */
    public static function unsafeDirectConstructionProvider(): iterable
    {
        yield 'preset-name-too-long' => [
            'name' => \str_repeat('a', 65),
            'description' => 'Safe preset description.',
            'featureBundles' => [],
            'metadata' => [],
            'expectedReason' => 'mode-preset-name-invalid',
        ];
        yield 'description-path-like' => [
            'name' => 'micro',
            'description' => '../secret',
            'featureBundles' => [],
            'metadata' => [],
            'expectedReason' => 'mode-preset-description-invalid',
        ];
        yield 'feature-bundles-path-like-key' => [
            'name' => 'micro',
            'description' => 'Safe preset description.',
            'featureBundles' => [
                '../secret' => true,
            ],
            'metadata' => [],
            'expectedReason' => 'mode-preset-featureBundles-map-key-invalid',
        ];
        yield 'metadata-path-like-string' => [
            'name' => 'micro',
            'description' => 'Safe preset description.',
            'featureBundles' => [],
            'metadata' => [
                'safe' => '../secret',
            ],
            'expectedReason' => 'mode-preset-metadata-string-invalid',
        ];
        yield 'metadata-string-too-long' => [
            'name' => 'micro',
            'description' => 'Safe preset description.',
            'featureBundles' => [],
            'metadata' => [
                'safe' => \str_repeat('a', 1025),
            ],
            'expectedReason' => 'mode-preset-metadata-string-invalid',
        ];
    }

    public function testModePresetDirectConstructionAcceptsSchemaEquivalentSafeValues(): void
    {
        $preset = new ModePreset(
            schemaVersion: 1,
            name: \str_repeat('a', 64),
            description: 'Safe preset description.',
            required: [
                self::moduleId('core.kernel'),
            ],
            modules: [
                self::moduleId('platform.http'),
            ],
            targetModules: self::EMPTY_TARGET_MODULES,
            featureBundles: [
                'profile' => [
                    'level' => 'standard',
                ],
            ],
            metadata: [
                'owner' => [
                    'package' => 'core.kernel',
                ],
            ],
        );

        self::assertSame(\str_repeat('a', 64), $preset->name());
        self::assertSame('Safe preset description.', $preset->description());
    }

    public function testDirectModuleCollectionsRejectAssociativeDuplicatesAndOverlapBeforeSorting(): void
    {
        $kernel = self::moduleId('core.kernel');
        $foundation = self::moduleId('core.foundation');

        foreach (
            [
                [
                    'required' => ['kernel' => $kernel],
                    'modules' => [],
                    'reason' => 'mode-preset-required-module-ids-must-be-list',
                ],
                [
                    'required' => [$kernel, $kernel],
                    'modules' => [],
                    'reason' => 'mode-preset-required-module-id-duplicate',
                ],
                [
                    'required' => [$kernel],
                    'modules' => ['foundation' => $foundation],
                    'reason' => 'mode-preset-modules-module-ids-must-be-list',
                ],
                [
                    'required' => [],
                    'modules' => [$foundation, $foundation],
                    'reason' => 'mode-preset-modules-module-id-duplicate',
                ],
                [
                    'required' => [$kernel],
                    'modules' => [$kernel],
                    'reason' => 'mode-preset-required-modules-overlap',
                ],
            ] as $case
        ) {
            try {
                new ModePreset(
                    schemaVersion: 1,
                    name: 'micro',
                    description: null,
                    required: $case['required'],
                    modules: $case['modules'],
                    targetModules: self::EMPTY_TARGET_MODULES,
                );

                self::fail('Malformed direct module collection must be rejected.');
            } catch (\InvalidArgumentException $exception) {
                self::assertSame($case['reason'], $exception->getMessage());
            }
        }
    }

    public function testTargetModulesIsAnExplicitRequiredConstructorArgument(): void
    {
        $parameter = new \ReflectionParameter(
            [ModePreset::class, '__construct'],
            'targetModules',
        );

        self::assertSame('array', (string) $parameter->getType());
        self::assertFalse($parameter->isOptional());
        self::assertFalse($parameter->isDefaultValueAvailable());
        self::assertTrue(new \ReflectionClass(ModePreset::class)->isReadOnly());
    }

    public function testDirectTargetModuleCollectionsRejectInvalidMapsListsAndOverlaps(): void
    {
        $kernel = self::moduleId('core.kernel');
        $logging = self::moduleId('platform.logging');
        $http = self::moduleId('platform.http');

        foreach (
            [
                'unknown-target' => [
                    self::EMPTY_TARGET_MODULES + ['unknown' => []],
                    'mode-preset-targetModules-map-invalid',
                ],
                'missing-target' => [
                    \array_diff_key(self::EMPTY_TARGET_MODULES, ['worker' => true]),
                    'mode-preset-targetModules-map-invalid',
                ],
                'noncanonical-target' => [
                    \array_diff_key(self::EMPTY_TARGET_MODULES, ['web' => true]) + ['Web' => []],
                    'mode-preset-targetModules-map-invalid',
                ],
                'list-instead-of-map' => [
                    [[], [], [], []],
                    'mode-preset-targetModules-map-invalid',
                ],
                'non-list-target-modules' => [
                    \array_replace(self::EMPTY_TARGET_MODULES, ['web' => ['http' => $http]]),
                    'mode-preset-targetModules-module-ids-must-be-list',
                ],
                'non-array-target-modules' => [
                    \array_replace(self::EMPTY_TARGET_MODULES, ['web' => 'platform.http']),
                    'mode-preset-targetModules-module-ids-must-be-list',
                ],
                'invalid-module-id-entry' => [
                    \array_replace(self::EMPTY_TARGET_MODULES, ['web' => ['platform.http']]),
                    'mode-preset-targetModules-module-id-invalid',
                ],
                'duplicate-target-module' => [
                    \array_replace(self::EMPTY_TARGET_MODULES, ['web' => [$http, $http]]),
                    'mode-preset-targetModules-module-id-duplicate',
                ],
                'required-target-overlap' => [
                    \array_replace(self::EMPTY_TARGET_MODULES, ['web' => [$kernel]]),
                    'mode-preset-required-target-modules-overlap',
                ],
                'common-target-overlap' => [
                    \array_replace(self::EMPTY_TARGET_MODULES, ['web' => [$logging]]),
                    'mode-preset-modules-target-modules-overlap',
                ],
            ] as $case => [$targetModules, $reason]
        ) {
            try {
                new ModePreset(
                    schemaVersion: 1,
                    name: 'micro',
                    description: null,
                    required: [$kernel],
                    modules: [$logging],
                    targetModules: $targetModules,
                );

                self::fail('Malformed target module collection must be rejected: ' . $case);
            } catch (\InvalidArgumentException $exception) {
                self::assertSame($reason, $exception->getMessage(), $case);
            }
        }
    }

    public function testIndependentTargetListsNormalizeToTheSameCanonicalExport(): void
    {
        $kernel = self::moduleId('core.kernel');
        $logging = self::moduleId('platform.logging');
        $http = self::moduleId('platform.http');
        $routing = self::moduleId('platform.routing');
        $worker = self::moduleId('platform.worker');

        $first = new ModePreset(
            schemaVersion: 1,
            name: 'hybrid',
            description: null,
            required: [$kernel],
            modules: [$logging],
            targetModules: [
                'worker' => [$worker],
                'web' => [$routing, $http],
                'console' => [],
                'api' => [$routing, $http],
            ],
        );

        $second = new ModePreset(
            schemaVersion: 1,
            name: 'hybrid',
            description: null,
            required: [$kernel],
            modules: [$logging],
            targetModules: [
                'api' => [$http, $routing],
                'console' => [],
                'web' => [$http, $routing],
                'worker' => [$worker],
            ],
        );

        self::assertSame(
            [
                'api' => ['platform.http', 'platform.routing'],
                'console' => [],
                'web' => ['platform.http', 'platform.routing'],
                'worker' => ['platform.worker'],
            ],
            $first->toArray()['targetModules'],
        );
        self::assertSame($first->toArray(), $second->toArray());
    }

    private static function moduleId(string $value): ModuleId
    {
        return ModuleId::fromString($value);
    }
}
