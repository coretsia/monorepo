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

namespace Coretsia\Kernel\Ops;

use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Foundation\Container\ServiceProviderInterface;
use Coretsia\Kernel\Container\ContainerGraphCompletenessValidator;

/**
 * Source-host registration adapter for a canonical definition-only provider.
 *
 * Canonical registration captures provider-local declarations through the
 * shared ContainerBuilder boundary. Admission associates the resulting evidence
 * with the corresponding provider-plan entry before definition application.
 * Application-owned contributions are admitted immediately after definition,
 * including during capture, before the remaining providers register.
 *
 * @internal Kernel source-operations-host provider adapter.
 */
final readonly class KernelOpsSourceDefinitionProviderAdapter implements
    ServiceProviderInterface,
    ContainerDefinitionProviderInterface
{
    public function __construct(
        private ContainerDefinitionProviderInterface $provider,
        private bool $applicationOwned,
        private ContainerGraphCompletenessValidator $completenessValidator,
    ) {
    }

    public function register(ContainerBuilder $builder): void
    {
        $builder->registerDefinitionProvider(
            provider: $this,
            admitContribution: $this->applicationOwned
                ? $this->completenessValidator->validateApplicationContribution(...)
                : null,
        );
    }

    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        if (!$this->applicationOwned) {
            $this->provider->define($definitions, $context);

            return;
        }

        try {
            $this->provider->define($definitions, $context);
        } catch (ContainerDefinitionInvalidException $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw ContainerDefinitionInvalidException::withReason(
                ContainerDefinitionInvalidException::REASON_PROVIDER_INVALID,
            );
        }
    }
}
