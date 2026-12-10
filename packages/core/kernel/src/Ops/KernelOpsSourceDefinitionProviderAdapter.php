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
 * Application-owned contributions are admitted before the shared definition
 * batch is applied. Module-owned providers retain their existing delegation
 * semantics; provider order and descriptor operation order are unchanged.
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
        $builder->registerDefinitionProvider($this);
    }

    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        if (!$this->applicationOwned) {
            $this->provider->define(
                $definitions,
                $context,
            );

            return;
        }

        $operationCount = \count($definitions->build()->toDescriptorStream());

        try {
            $this->provider->define(
                $definitions,
                $context,
            );

            $this->completenessValidator->validateApplicationContribution(
                definitions: $definitions->build(),
                operationOffset: $operationCount,
            );
        } catch (ContainerDefinitionInvalidException $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw ContainerDefinitionInvalidException::withReason(
                ContainerDefinitionInvalidException::REASON_PROVIDER_INVALID,
            );
        }
    }
}
