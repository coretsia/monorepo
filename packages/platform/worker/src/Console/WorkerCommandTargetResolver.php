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

namespace Coretsia\Platform\Worker\Console;

use Coretsia\Contracts\Kernel\Ops\Exception\KernelOpsFailedException;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Worker\Exception\WorkerStartFailedException;
use Coretsia\Platform\Worker\Internal\WorkerCommandTargetResolverInterface;
use Coretsia\Platform\Worker\Module\WorkerModule;
use Psr\Container\ContainerInterface;

/**
 * Resolves the admitted Worker source host for worker:start.
 *
 * Kernel owns destination admission and target-local composition. Startup
 * service resolution and runtime-entrypoint validation remain the command's
 * responsibility and occur only after the admitted host has been returned.
 *
 * @internal
 */
final readonly class WorkerCommandTargetResolver implements WorkerCommandTargetResolverInterface
{
    public function __construct(
        private RuntimePathContext $paths,
        private KernelOpsHostBooter $hostBooter,
    ) {
    }

    public function resolve(): ContainerInterface
    {
        try {
            return $this->hostBooter->bootForCommandTarget(
                input: new KernelOpsHostInput($this->paths->applicationRoot()),
                target: AppTarget::Worker,
                ownerModuleId: WorkerModule::MODULE_ID,
            );
        } catch (KernelOpsFailedException $exception) {
            if ($exception->reason() === KernelOpsFailedException::REASON_COMMAND_TARGET_INELIGIBLE) {
                throw WorkerStartFailedException::targetInvalid();
            }

            if ($exception->reason() === KernelOpsFailedException::REASON_COMMAND_OWNER_NOT_ENABLED) {
                throw WorkerStartFailedException::moduleNotEnabled();
            }

            throw $exception;
        }
    }
}
