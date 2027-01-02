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

use Coretsia\Kernel\Module\Exception\ModePresetInvalidException;
use Coretsia\Kernel\Module\ModePresetSchemaValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModePresetSchemaValidatorRejectsOverlappingRequiredModulesTest extends TestCase
{
    private const array EMPTY_TARGET_MODULES = [
        'api' => [],
        'console' => [],
        'web' => [],
        'worker' => [],
    ];

    /**
     * @param list<string> $required
     * @param list<string> $modules
     * @param array<string, list<string>> $targetModules
     */
    #[DataProvider('invalidCollections')]
    public function testRequiredAndModulesOverlapOrSourceDuplicatesAreRejected(
        array $required,
        array $modules,
        string $reason,
        array $targetModules,
    ): void {
        $payload = [
            'schemaVersion' => 1,
            'name' => 'micro',
            'description' => null,
            'required' => $required,
            'modules' => $modules,
            'targetModules' => $targetModules,
            'featureBundles' => [],
            'metadata' => [],
        ];
        try {
            new ModePresetSchemaValidator()->validate('micro', $payload);
            self::fail('Expected invalid preset module-id collection.');
        } catch (ModePresetInvalidException $exception) {
            self::assertSame($reason, $exception->reason());
            self::assertSame(['preset' => 'micro'], $exception->context());
            self::assertStringNotContainsString('/', $exception->getMessage());
        }
    }

    public function testSameModuleIsAllowedInIndependentTargetLists(): void
    {
        $payload = [
            'schemaVersion' => 1,
            'name' => 'micro',
            'description' => null,
            'required' => ['core.kernel'],
            'modules' => ['platform.logging'],
            'targetModules' => [
                'api' => ['platform.http'],
                'console' => [],
                'web' => ['platform.http'],
                'worker' => ['platform.http'],
            ],
            'featureBundles' => [],
            'metadata' => [],
        ];

        $preset = new ModePresetSchemaValidator()->validate('micro', $payload);

        self::assertSame($payload, $preset->toArray());
    }

    /**
     * @return iterable<string, array{
     *     list<string>,
     *     list<string>,
     *     string,
     *     array<string, list<string>>
     * }>
     */
    public static function invalidCollections(): iterable
    {
        yield 'required-modules-overlap' => [
            ['core.kernel'],
            ['core.kernel'],
            ModePresetInvalidException::REASON_SETS_OVERLAP,
            self::EMPTY_TARGET_MODULES,
        ];
        yield 'duplicate-required' => [
            ['core.kernel', 'core.kernel'],
            [],
            ModePresetInvalidException::REASON_MODULE_IDS_DUPLICATE,
            self::EMPTY_TARGET_MODULES,
        ];
        yield 'duplicate-modules' => [
            [],
            ['platform.worker', 'platform.worker'],
            ModePresetInvalidException::REASON_MODULE_IDS_DUPLICATE,
            self::EMPTY_TARGET_MODULES,
        ];
        yield 'non-canonical-required' => [
            ['CORE.KERNEL'],
            [],
            ModePresetInvalidException::REASON_MODULE_ID_INVALID,
            self::EMPTY_TARGET_MODULES,
        ];
        yield 'non-canonical-modules' => [
            [],
            ['Platform.Worker'],
            ModePresetInvalidException::REASON_MODULE_ID_INVALID,
            self::EMPTY_TARGET_MODULES,
        ];
        yield 'required-target-modules-overlap' => [
            ['core.kernel'],
            ['platform.logging'],
            ModePresetInvalidException::REASON_SETS_OVERLAP,
            \array_replace(self::EMPTY_TARGET_MODULES, ['web' => ['core.kernel']]),
        ];
        yield 'common-target-modules-overlap' => [
            ['core.kernel'],
            ['platform.logging'],
            ModePresetInvalidException::REASON_SETS_OVERLAP,
            \array_replace(self::EMPTY_TARGET_MODULES, ['worker' => ['platform.logging']]),
        ];
        yield 'duplicate-module-within-same-target' => [
            ['core.kernel'],
            ['platform.logging'],
            ModePresetInvalidException::REASON_MODULE_IDS_DUPLICATE,
            \array_replace(
                self::EMPTY_TARGET_MODULES,
                ['api' => ['platform.http', 'platform.http']],
            ),
        ];
    }
}
