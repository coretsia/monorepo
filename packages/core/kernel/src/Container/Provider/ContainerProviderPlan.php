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

namespace Coretsia\Kernel\Container\Provider;

use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Kernel\Boot\AppTarget;

/**
 * Immutable ordered compile-time container provider plan.
 *
 * Native module-owned entries retain ModulePlan topological order and each
 * module's declared provider order. Admitted Console contributions follow in
 * canonical owner-module order and retain declaration order across both kinds.
 * Application-owned entries form one terminal group with a null moduleId
 * and retain their declared provider order.
 *
 * Entries retain class names and scalar origin data, never provider instances.
 *
 * @internal Kernel compile-time provider planning value.
 */
final readonly class ContainerProviderPlan
{
    private const int MAX_PROVIDER_CLASS_BYTES = 512;

    /**
     * @var list<array{
     *     moduleId: non-empty-string|null,
     *     providerClass: non-empty-string,
     *     moduleOrder: int<0, max>,
     *     providerOrder: int<0, max>,
     *     kind: 'native'|'contribution'|'project-contribution'|'application',
     *     enabledTargets: list<string>
     * }>
     */
    private array $entries;

    /**
     * @param list<array{
     *     moduleId: string|null,
     *     providerClass: string,
     *     moduleOrder: int,
     *     providerOrder: int,
     *     kind: 'native'|'contribution'|'project-contribution'|'application',
     *     enabledTargets: list<string>
     * }> $entries
     */
    public function __construct(array $entries)
    {
        if (!\array_is_list($entries)) {
            throw new \InvalidArgumentException('container-provider-plan-entries-invalid');
        }

        $normalized = [];
        $providerClasses = [];
        $previousModuleOrder = -1;
        $previousProviderOrder = -1;
        $previousModuleId = null;
        $previousKindOrder = -1;
        $previousEnabledTargets = [];
        $ownerEnabledTargets = [];

        foreach ($entries as $entry) {
            if (
                !\is_array($entry)
                || \array_keys($entry) !== [
                    'moduleId',
                    'providerClass',
                    'moduleOrder',
                    'providerOrder',
                    'kind',
                    'enabledTargets',
                ]
            ) {
                throw new \InvalidArgumentException('container-provider-plan-entry-invalid');
            }

            $moduleId = $entry['moduleId'];
            $providerClass = $entry['providerClass'];
            $moduleOrder = $entry['moduleOrder'];
            $providerOrder = $entry['providerOrder'];
            $kind = $entry['kind'];

            if ($moduleId !== null) {
                if (!\is_string($moduleId)) {
                    throw new \InvalidArgumentException('container-provider-plan-module-id-invalid');
                }

                try {
                    $moduleId = ModuleId::fromString($moduleId)->value();
                } catch (\InvalidArgumentException $exception) {
                    throw new \InvalidArgumentException('container-provider-plan-module-id-invalid', 0, $exception);
                }
            }

            if (
                !\is_string($providerClass)
                || !self::isProviderClassName($providerClass)
            ) {
                throw new \InvalidArgumentException('container-provider-plan-provider-class-invalid');
            }

            if (!\is_int($moduleOrder) || $moduleOrder < 0) {
                throw new \InvalidArgumentException('container-provider-plan-module-order-invalid');
            }

            if (!\is_int($providerOrder) || $providerOrder < 0) {
                throw new \InvalidArgumentException('container-provider-plan-provider-order-invalid');
            }

            $kindOrder = match ($kind) {
                'native' => 0,
                'contribution', 'project-contribution' => 1,
                'application' => 2,
                default => throw new \InvalidArgumentException('container-provider-plan-kind-invalid'),
            };

            if (($kind === 'application') !== ($moduleId === null)) {
                throw new \InvalidArgumentException('container-provider-plan-module-id-invalid');
            }

            $enabledTargets = self::normalizeEnabledTargets($entry['enabledTargets']);

            if (
                (($kind === 'native' || $kind === 'contribution') && $enabledTargets === [])
                || ($kind === 'application' && \count($enabledTargets) !== 1)
            ) {
                throw new \InvalidArgumentException('container-provider-plan-enabled-targets-invalid');
            }

            if (
                $moduleOrder < $previousModuleOrder
                || $kindOrder < $previousKindOrder
            ) {
                throw new \InvalidArgumentException('container-provider-plan-order-invalid');
            }

            if ($moduleOrder === $previousModuleOrder) {
                if (
                    $moduleId !== $previousModuleId
                    || $kindOrder !== $previousKindOrder
                    || $enabledTargets !== $previousEnabledTargets
                    || $providerOrder !== $previousProviderOrder + 1
                ) {
                    throw new \InvalidArgumentException('container-provider-plan-order-invalid');
                }
            } else {
                if (
                    $providerOrder !== 0
                    || $previousKindOrder === 2
                    || ($previousKindOrder === 1 && $moduleOrder !== $previousModuleOrder + 1)
                    || (
                        $kindOrder === 1
                        && $previousKindOrder === 1
                        && (
                            $previousModuleId === null
                            || $moduleId === null
                            || \strcmp($previousModuleId, $moduleId) >= 0
                        )
                    )
                    || (
                        $kindOrder === 0
                        && $moduleId !== null
                        && isset($ownerEnabledTargets[$moduleId])
                    )
                ) {
                    throw new \InvalidArgumentException('container-provider-plan-order-invalid');
                }
            }

            if ($moduleId !== null) {
                if (isset($ownerEnabledTargets[$moduleId]) && $ownerEnabledTargets[$moduleId] !== $enabledTargets
                ) {
                    throw new \InvalidArgumentException('container-provider-plan-enabled-targets-invalid');
                }

                $ownerEnabledTargets[$moduleId] = $enabledTargets;
            }

            $providerKey = \strtolower($providerClass);

            if (isset($providerClasses[$providerKey])) {
                throw new \InvalidArgumentException('container-provider-plan-provider-duplicate');
            }

            $providerClasses[$providerKey] = true;
            $normalized[] = [
                'moduleId' => $moduleId,
                'providerClass' => $providerClass,
                'moduleOrder' => $moduleOrder,
                'providerOrder' => $providerOrder,
                'kind' => $kind,
                'enabledTargets' => $enabledTargets,
            ];

            $previousModuleId = $moduleId;
            $previousModuleOrder = $moduleOrder;
            $previousProviderOrder = $providerOrder;
            $previousKindOrder = $kindOrder;
            $previousEnabledTargets = $enabledTargets;
        }

        $this->entries = $normalized;
    }

    /**
     * @return list<array{
     *     moduleId: non-empty-string|null,
     *     providerClass: non-empty-string,
     *     moduleOrder: int<0, max>,
     *     providerOrder: int<0, max>,
     *     kind: 'native'|'contribution'|'project-contribution'|'application',
     *     enabledTargets: list<string>
     * }>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    /**
     * @return list<non-empty-string>
     */
    public function providerClasses(): array
    {
        return \array_map(
            static fn (array $entry): string => $entry['providerClass'],
            $this->entries,
        );
    }

    /**
     * @return list<string>
     */
    private static function normalizeEnabledTargets(mixed $enabledTargets): array
    {
        if (!\is_array($enabledTargets) || !\array_is_list($enabledTargets)) {
            throw new \InvalidArgumentException('container-provider-plan-enabled-targets-invalid');
        }

        $targets = [];

        foreach ($enabledTargets as $target) {
            if (!\is_string($target) || !AppTarget::isKnown($target)) {
                throw new \InvalidArgumentException('container-provider-plan-enabled-targets-invalid');
            }

            $targets[$target] = true;
        }

        \ksort($targets, \SORT_STRING);

        return \array_keys($targets);
    }

    private static function isProviderClassName(
        string $providerClass,
    ): bool {
        if (
            $providerClass === ''
            || \strlen($providerClass) > self::MAX_PROVIDER_CLASS_BYTES
        ) {
            return false;
        }

        return \preg_match(
            '/\A(?:[A-Za-z_][A-Za-z0-9_]*\\\\)+' . '[A-Za-z_][A-Za-z0-9_]*\z/D',
            $providerClass,
        ) === 1;
    }
}
