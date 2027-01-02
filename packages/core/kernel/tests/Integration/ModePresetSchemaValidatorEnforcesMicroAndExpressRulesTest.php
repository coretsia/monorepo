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

use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Kernel\Module\Exception\ModePresetInvalidException;
use Coretsia\Kernel\Module\ModePresetSchemaValidator;
use Coretsia\Kernel\Tests\Support\ModeInfrastructureTestSupport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModePresetSchemaValidatorEnforcesMicroAndExpressRulesTest extends TestCase
{
    public function testCanonicalResourcesExposeOnlyImplementedRuntimeModules(): void
    {
        foreach (['micro', 'express', 'hybrid', 'enterprise'] as $name) {
            $file = \dirname(__DIR__, 2) . '/resources/modes/' . $name . '.php';
            $payload = require $file;
            self::assertIsArray($payload);
            $preset = new ModePresetSchemaValidator()->validate($name, $payload);
            self::assertSame(1, $preset->schemaVersion());
            self::assertSame($name, $preset->name());
            self::assertSame(
                ['core.foundation', 'core.kernel'],
                \array_map(static fn (ModuleId $id): string => $id->value(), $preset->required()),
            );
            self::assertSame(
                match ($name) {
                    'enterprise' => [
                        'platform.logging',
                        'platform.metrics',
                        'platform.tracing',
                    ],
                    default => [
                        'platform.logging',
                    ],
                },
                \array_map(static fn (ModuleId $id): string => $id->value(), $preset->modules()),
            );

            $httpModules = [
                'platform.http',
                'platform.http-app',
                'platform.problem-details',
                'platform.routing',
            ];

            self::assertSame(
                [
                    'api' => $httpModules,
                    'console' => [],
                    'web' => $httpModules,
                    'worker' => \in_array($name, ['hybrid', 'enterprise'], true)
                        ? ['platform.worker']
                        : [],
                ],
                $preset->toArray()['targetModules'],
            );

            $required = \array_map(static fn (ModuleId $id): string => $id->value(), $preset->required());
            $modules = \array_map(static fn (ModuleId $id): string => $id->value(), $preset->modules());

            self::assertSame([], \array_values(\array_intersect($required, $modules)));

            foreach ($preset->toArray()['targetModules'] as $targetModules) {
                self::assertSame([], \array_values(\array_intersect($required, $targetModules)));
                self::assertSame([], \array_values(\array_intersect($modules, $targetModules)));
            }

            self::assertSame(
                [
                    'schemaVersion',
                    'name',
                    'description',
                    'required',
                    'modules',
                    'targetModules',
                    'featureBundles',
                    'metadata',
                ],
                \array_keys($preset->toArray()),
            );
            self::assertSame($payload, $preset->toArray());
            self::assertSame(['observability' => 'minimal'], $preset->featureBundles());
            self::assertSame([], $preset->metadata());
        }
    }

    public function testMicroAndExpressResourcesHaveSameCurrentlyImplementedSelection(): void
    {
        $validator = new ModePresetSchemaValidator();
        $micro = $validator->validate(
            'micro',
            require \dirname(__DIR__, 2) . '/resources/modes/micro.php',
        );
        $express = $validator->validate(
            'express',
            require \dirname(__DIR__, 2) . '/resources/modes/express.php',
        );
        self::assertSame($micro->toArray()['required'], $express->toArray()['required']);
        self::assertSame(
            ['platform.logging'],
            $micro->toArray()['modules'],
        );
        self::assertSame($micro->toArray()['modules'], $express->toArray()['modules']);
        self::assertSame($micro->toArray()['targetModules'], $express->toArray()['targetModules']);
        self::assertSame([], $express->toArray()['targetModules']['console']);
        self::assertSame([], $express->toArray()['targetModules']['worker']);
        self::assertNotContains('platform.http', $express->toArray()['required']);
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('invalidTargetModulesPayloads')]
    public function testRejectsMalformedTargetModulesWithExactReason(
        array $payload,
        string $reason,
    ): void {
        try {
            new ModePresetSchemaValidator()->validate('micro', $payload);

            self::fail('Expected invalid targetModules payload.');
        } catch (ModePresetInvalidException $exception) {
            self::assertSame($reason, $exception->reason());
            self::assertSame(['preset' => 'micro'], $exception->context());
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidTargetModulesPayloads(): iterable
    {
        $targetModules = [
            'api' => ['platform.http'],
            'console' => [],
            'web' => ['platform.http'],
            'worker' => [],
        ];

        $payload = ModeInfrastructureTestSupport::payload(
            'micro',
            ['core.foundation', 'core.kernel'],
            ['platform.logging'],
            $targetModules,
        );

        $legacyPayload = $payload;
        unset($legacyPayload['targetModules']);

        yield 'missing-targetModules-old-flat-shape' => [
            $legacyPayload,
            ModePresetInvalidException::REASON_PRESET_INVALID,
        ];

        foreach (
            [
                'non-map-targetModules' => [
                    'web',
                    ModePresetInvalidException::REASON_PRESET_INVALID,
                ],
                'list-instead-of-map' => [
                    [[], [], [], []],
                    ModePresetInvalidException::REASON_PRESET_INVALID,
                ],
                'missing-target-key' => [
                    \array_diff_key($targetModules, ['worker' => true]),
                    ModePresetInvalidException::REASON_PRESET_INVALID,
                ],
                'unknown-target-key' => [
                    $targetModules + ['unknown' => []],
                    ModePresetInvalidException::REASON_PRESET_INVALID,
                ],
                'noncanonical-target-key' => [
                    \array_diff_key($targetModules, ['web' => true]) + ['Web' => []],
                    ModePresetInvalidException::REASON_PRESET_INVALID,
                ],
                'non-list-target-collection' => [
                    \array_replace($targetModules, ['web' => ['http' => 'platform.http']]),
                    ModePresetInvalidException::REASON_LIST_INVALID,
                ],
                'non-array-target-collection' => [
                    \array_replace($targetModules, ['web' => 'platform.http']),
                    ModePresetInvalidException::REASON_LIST_INVALID,
                ],
                'malformed-module-id' => [
                    \array_replace($targetModules, ['web' => ['platform worker']]),
                    ModePresetInvalidException::REASON_MODULE_ID_INVALID,
                ],
                'noncanonical-module-id' => [
                    \array_replace($targetModules, ['web' => ['Platform.Worker']]),
                    ModePresetInvalidException::REASON_MODULE_ID_INVALID,
                ],
                'non-string-module-id' => [
                    \array_replace($targetModules, ['web' => [123]]),
                    ModePresetInvalidException::REASON_MODULE_ID_INVALID,
                ],
                'path-like-module-id' => [
                    \array_replace($targetModules, ['web' => ['../platform.worker']]),
                    ModePresetInvalidException::REASON_MODULE_ID_INVALID,
                ],
                'duplicate-target-module-id' => [
                    \array_replace($targetModules, ['web' => ['platform.http', 'platform.http']]),
                    ModePresetInvalidException::REASON_MODULE_IDS_DUPLICATE,
                ],
            ] as $case => [$value, $reason]
        ) {
            yield $case => [
                \array_replace($payload, ['targetModules' => $value]),
                $reason,
            ];
        }
    }

    public function testNormalizesRawTargetMapAndModuleListOrdering(): void
    {
        $payload = ModeInfrastructureTestSupport::payload(
            'hybrid',
            ['core.kernel', 'core.foundation'],
            ['platform.tracing', 'platform.logging'],
            [
                'worker' => ['platform.worker'],
                'web' => ['platform.routing', 'platform.http'],
                'console' => [],
                'api' => ['platform.routing', 'platform.http'],
            ],
        );

        $preset = new ModePresetSchemaValidator()->validate('hybrid', $payload);

        self::assertSame(
            [
                'core.foundation',
                'core.kernel',
            ],
            $preset->toArray()['required'],
        );
        self::assertSame(
            [
                'platform.logging',
                'platform.tracing',
            ],
            $preset->toArray()['modules'],
        );
        self::assertSame(
            [
                'api' => ['platform.http', 'platform.routing'],
                'console' => [],
                'web' => ['platform.http', 'platform.routing'],
                'worker' => ['platform.worker'],
            ],
            $preset->toArray()['targetModules'],
        );
    }
}
