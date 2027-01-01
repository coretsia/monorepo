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

namespace Coretsia\Kernel\Module;

use Coretsia\Contracts\Module\ModePresetInterface;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Module\Exception\InvalidModuleSelectionException;

/**
 * Applies preset policy and resolved overrides without inspecting dependencies.
 *
 * @internal
 */
final readonly class ModuleSelectionFactory
{
    /**
     * Role-exclusive modules are mandatory for their declared target
     * and forbidden for every other target.
     *
     * @var array<string, AppTarget>
     */
    private const array ROLE_EXCLUSIVE_MODULES = [
        'platform.cli' => AppTarget::Console,
    ];

    public function __construct(private ModuleIdSetNormalizer $normalizer)
    {
    }

    public function create(
        ModePresetInterface $preset,
        ResolvedModuleOverrides $overrides,
        AppTarget $target,
    ): ModuleSelection {
        $required = $preset->required();

        foreach (self::ROLE_EXCLUSIVE_MODULES as $moduleId => $requiredTarget) {
            if ($requiredTarget === $target) {
                $required[] = ModuleId::fromString($moduleId);
            }
        }

        $excluded = \array_fill_keys(
            \array_map(static fn (ModuleId $id): string => $id->value(), $overrides->exclude()),
            true,
        );

        foreach ($required as $id) {
            if (isset($excluded[$id->value()])) {
                throw InvalidModuleSelectionException::withReason(
                    InvalidModuleSelectionException::REASON_REQUIRED_EXCLUDED,
                    ['moduleId' => $id->value()],
                );
            }
        }

        $roots = [];

        foreach (
            [
                $required,
                $preset->modules(),
                $preset->targetModules()[$target->value],
                $overrides->include(),
            ] as $source
        ) {
            foreach ($source as $id) {
                if (!isset($excluded[$id->value()])) {
                    $roots[] = $id;
                }
            }
        }

        $roots = $this->normalizer->normalize($roots);

        self::assertTargetModuleRole($target, $roots);

        return new ModuleSelection($roots, $overrides->exclude());
    }

    /**
     * Rejects modules whose declared application role differs from the
     * selected target.
     *
     * Applies equally to selected roots and resolved dependency closures.
     *
     * @param list<ModuleId> $moduleIds
     *
     * @throws InvalidModuleSelectionException
     */
    public static function assertTargetModuleRole(AppTarget $target, array $moduleIds): void
    {
        foreach ($moduleIds as $moduleId) {
            $requiredTarget = self::ROLE_EXCLUSIVE_MODULES[$moduleId->value()] ?? null;

            if ($requiredTarget !== null && $requiredTarget !== $target) {
                throw InvalidModuleSelectionException::withReason(
                    InvalidModuleSelectionException::REASON_ROOTS_INVALID,
                    ['moduleId' => $moduleId->value()],
                );
            }
        }
    }
}
