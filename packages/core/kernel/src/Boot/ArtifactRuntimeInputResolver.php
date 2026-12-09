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

namespace Coretsia\Kernel\Boot;

use Coretsia\Kernel\Boot\Exception\BootstrapException;
use Coretsia\Kernel\Module\KernelModule;
use Coretsia\Kernel\Ops\KernelOpsHostSeedConfigLoader;
use Coretsia\Kernel\Provider\KernelServiceFactory;

/**
 * Public facade for configured artifact runtime input resolution.
 *
 * Resolves the runtime location through the canonical Bootstrap Phase A and
 * artifact path policies before artifact-only runtime hydration.
 *
 * This facade performs no module resolution, provider composition, artifact
 * inspection, or runtime boot. It does not create or repair artifacts and
 * never falls back to an alternative artifact root.
 */
final readonly class ArtifactRuntimeInputResolver
{
    /**
     * Resolves the artifact runtime input for the explicitly selected target.
     *
     * Existing resolution and runtime path admission failures propagate unchanged.
     *
     * @throws BootstrapException
     * @throws \InvalidArgumentException
     * @throws \RuntimeException
     */
    public function resolve(BootstrapInput $input): ArtifactRuntimeInput
    {
        $seedConfig = new KernelOpsHostSeedConfigLoader(
            installPathResolver: KernelServiceFactory::composerPackageInstallPathResolver(),
        )->load();

        $bootstrapConfig = KernelServiceFactory::standaloneBootstrapConfigResolver()->resolve(
            input: $input,
            kernelConfig: $seedConfig[KernelModule::CONFIG_ROOT],
        );

        return new ArtifactRuntimeInput(
            applicationRoot: $bootstrapConfig->applicationRoot(),
            artifactRoot: KernelServiceFactory::artifactPathResolver()->artifactRoot($bootstrapConfig),
        );
    }
}
