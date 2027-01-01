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

namespace Coretsia\Platform\Worker\Tests\Support;

use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Platform\Worker\Internal\WorkerCommandTargetResolverInterface;
use Coretsia\Platform\Worker\Internal\WorkerSupervisorResolverInterface;
use Coretsia\Platform\Worker\Provider\WorkerServiceFactory;
use Coretsia\Platform\Worker\Runtime\WorkerRuntimeEntrypointGuard;
use Psr\Container\ContainerInterface;

/**
 * Records startup host and service access without performing target admission
 * or constructing Worker startup resources.
 *
 * The supplied plan and configuration remain unchanged so tests can exercise
 * the actual WorkerStartCommand guard and factory failure boundaries.
 *
 * @internal
 */
final class RecordingCommandTargetResolver implements WorkerCommandTargetResolverInterface
{
    public int $calls = 0;
    public int $factoryCalls = 0;
    public int $supervisorResolverCalls = 0;

    /** @var list<string> */
    public array $events = [];

    public function __construct(
        private readonly ConfigRepositoryInterface $config,
        private readonly ModulePlan $modulePlan,
        private readonly WorkerRuntimeEntrypointGuard $runtimeEntrypointGuard,
        private readonly WorkerServiceFactory $factory,
        private readonly WorkerSupervisorResolverInterface $supervisorResolver,
    ) {
    }

    public function resolve(): ContainerInterface
    {
        ++$this->calls;
        $this->events[] = 'resolve';

        return new ContainerBuilder()
            ->instance(ConfigRepositoryInterface::class, $this->config)
            ->instance(ModulePlan::class, $this->modulePlan)
            ->instance(WorkerRuntimeEntrypointGuard::class, $this->runtimeEntrypointGuard)
            ->factory(
                WorkerServiceFactory::class,
                function (): WorkerServiceFactory {
                    ++$this->factoryCalls;
                    $this->events[] = 'factory';

                    return $this->factory;
                },
                shared: false,
            )
            ->factory(
                WorkerSupervisorResolverInterface::class,
                function (): WorkerSupervisorResolverInterface {
                    ++$this->supervisorResolverCalls;
                    $this->events[] = 'supervisor-resolver';

                    return $this->supervisorResolver;
                },
                shared: false,
            )
            ->build();
    }
}
