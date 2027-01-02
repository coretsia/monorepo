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

use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Kernel\Boot\AppTarget;

/**
 * Immutable result of one Kernel module-resolution run.
 *
 * The installed manifest and resolved ModulePlan belong to the same discovery
 * snapshot. This value is compile-time orchestration state only and must not be
 * exported into generated artifacts or retained by runtime services.
 *
 * Console container composition additionally carries complete project target
 * membership and the successfully resolved target-local ModulePlans.
 * Membership remains independent of resolution success. A missing projected
 * plan does not represent an empty successful module graph.
 *
 * Target-local resolution carries no cross-target composition inputs.
 *
 * @internal Kernel compile-time module-resolution value.
 */
final readonly class ModuleResolution
{
    /** @var list<string> */
    private array $projectTargets;

    /** @var array<string, ModulePlan> */
    private array $projectModulePlans;

    /**
     * @param list<string> $projectTargets
     * @param array<string, ModulePlan> $projectModulePlans
     */
    public function __construct(
        private ModuleManifest $manifest,
        private ModulePlan $plan,
        array $projectTargets,
        array $projectModulePlans,
    ) {
        if (!\array_is_list($projectTargets)) {
            throw new \InvalidArgumentException('module-resolution-project-targets-invalid');
        }

        $targets = [];

        foreach ($projectTargets as $target) {
            if (
                !\is_string($target)
                || !AppTarget::isKnown($target)
                || isset($targets[$target])
            ) {
                throw new \InvalidArgumentException('module-resolution-project-targets-invalid');
            }

            $targets[$target] = true;
        }

        $plans = [];

        foreach ($projectModulePlans as $target => $projectPlan) {
            if (
                !\is_string($target)
                || !isset($targets[$target])
                || !$projectPlan instanceof ModulePlan
                || $projectPlan->app() !== $target
            ) {
                throw new \InvalidArgumentException('module-resolution-project-module-plans-invalid');
            }

            $plans[$target] = $projectPlan;
        }

        if (
            ($targets !== [] || $plans !== [])
            && (
                $plan->app() !== AppTarget::Console->value
                || ($plans[AppTarget::Console->value] ?? null) !== $plan
            )
        ) {
            throw new \InvalidArgumentException('module-resolution-project-console-plan-invalid');
        }

        \ksort($targets, \SORT_STRING);
        \ksort($plans, \SORT_STRING);

        $this->projectTargets = \array_keys($targets);
        $this->projectModulePlans = $plans;
    }

    public function manifest(): ModuleManifest
    {
        return $this->manifest;
    }

    public function plan(): ModulePlan
    {
        return $this->plan;
    }

    /**
     * Returns complete effective project membership for Console composition.
     *
     * @return list<string>
     */
    public function projectTargets(): array
    {
        return $this->projectTargets;
    }

    /**
     * Returns successfully resolved target-local ModulePlans for Console
     * composition, indexed by canonical target token.
     *
     * @return array<string, ModulePlan>
     */
    public function projectModulePlans(): array
    {
        return $this->projectModulePlans;
    }
}
