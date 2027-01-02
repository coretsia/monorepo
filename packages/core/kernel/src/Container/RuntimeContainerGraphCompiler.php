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

namespace Coretsia\Kernel\Container;

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionSet;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Container\Definition\DefinitionGraph;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlanResolver;
use Coretsia\Kernel\Module\ModuleResolution;

/**
 * Compiles the production runtime container graph from module and application providers.
 *
 * Provider discovery and ordering consume one ModuleResolution snapshot. The
 * compiler instantiates providers only for the duration of one compile
 * operation, collects immutable definition sets in provider-plan order, and
 * admits their registration evidence before descriptor normalization.
 *
 * Console composition additionally records authoritative project membership,
 * trusted command service origins and ordered admitted provider identities
 * through the existing canonical graph definition model.
 *
 * @internal Kernel production runtime graph compilation service.
 */
final readonly class RuntimeContainerGraphCompiler
{
    public function __construct(
        private ContainerProviderPlanResolver $providerPlanResolver,
        private ContainerCompiler $containerCompiler,
        private ContainerGraphCompletenessValidator $completenessValidator,
    ) {
    }

    /**
     * @param array<string, mixed> $compiledConfig
     */
    public function compile(
        ModuleResolution $moduleResolution,
        array $compiledConfig,
        string $applicationRoot,
    ): DefinitionGraph {
        $context = new ContainerDefinitionContext($compiledConfig);
        $providerPlan = $this->providerPlanResolver->resolve(
            $moduleResolution,
            $applicationRoot,
        );

        $console = $moduleResolution->plan()->app() === AppTarget::Console->value;

        /**
         * @var list<array{
         *     definitions: ContainerDefinitionSet,
         *     imperativeOperations: list<array<string, mixed>>
         * }> $registrations
         */
        $registrations = [];

        foreach ($providerPlan->entries() as $entry) {
            $providerClass = $entry['providerClass'];

            /** @var class-string<ContainerDefinitionProviderInterface> $providerClass */
            $provider = self::instantiateProvider($providerClass);
            $definitions = new ContainerDefinitionBuilder();

            try {
                $provider->define($definitions, $context);
                $definitionSet = $definitions->build();

                if ($entry['kind'] === 'application') {
                    $this->completenessValidator->validateApplicationContribution($definitionSet, 0);
                }

                $registrations[] = [
                    'definitions' => $definitionSet,
                    'imperativeOperations' => [],
                ];
            } catch (ContainerDefinitionInvalidException $exception) {
                throw $exception;
            } catch (\Throwable $exception) {
                throw self::providerInvalid($exception);
            }
        }

        $serviceOrigins = $this->completenessValidator->validateProviderRegistrations(
            providerPlan: $providerPlan,
            registrations: $registrations,
            console: $console,
        );

        $definitionSets = \array_column($registrations, 'definitions');

        if ($console) {
            $projectTargets = ContainerGraphCompletenessValidator::targetRecords(
                $moduleResolution->projectTargets(),
            );

            $providerProjection = [];

            foreach ($providerPlan->entries() as $entry) {
                $providerProjection[] = [
                    'moduleId' => $entry['moduleId'],
                    'providerClass' => $entry['providerClass'],
                    'moduleOrder' => $entry['moduleOrder'],
                    'providerOrder' => $entry['providerOrder'],
                    'kind' => $entry['kind'],
                    'enabledTargets' => ContainerGraphCompletenessValidator::targetRecords($entry['enabledTargets']),
                ];
            }

            try {
                // Validate the exact constructor representation before publishing
                // any generation; hydration uses the same immutable value.
                new ConsoleCommandAvailabilityContext($projectTargets, $serviceOrigins);

                $availabilityDefinitions = new ContainerDefinitionBuilder();

                $availabilityDefinitions
                    ->parameter(
                        ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROJECT_TARGETS,
                        $projectTargets,
                    )
                    ->parameter(
                        ContainerGraphCompletenessValidator::PARAM_CONSOLE_SERVICE_ORIGINS,
                        $serviceOrigins,
                    )
                    ->parameter(
                        ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROVIDER_PLAN,
                        $providerProjection,
                    )
                    ->classService(
                        id: ConsoleCommandAvailabilityContext::class,
                        class: ConsoleCommandAvailabilityContext::class,
                        arguments: [
                            ContainerValueReference::parameter(
                                ContainerGraphCompletenessValidator::PARAM_CONSOLE_PROJECT_TARGETS,
                            ),
                            ContainerValueReference::parameter(
                                ContainerGraphCompletenessValidator::PARAM_CONSOLE_SERVICE_ORIGINS,
                            ),
                        ],
                    )
                    ->alias(
                        CommandAvailabilityContextInterface::class,
                        ConsoleCommandAvailabilityContext::class,
                    );

                $definitionSets[] = $availabilityDefinitions->build();
            } catch (\InvalidArgumentException) {
                throw ContainerDefinitionInvalidException::withReason(
                    ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID,
                );
            }
        }

        $definitions = ContainerDefinitionSet::merge(...$definitionSets);
        $graph = $this->containerCompiler->compile($definitions);

        $this->completenessValidator->validate(
            graph: $graph,
            definitions: $definitions,
        );

        return $graph;
    }

    /**
     * @param class-string<ContainerDefinitionProviderInterface> $providerClass
     */
    private static function instantiateProvider(
        string $providerClass,
    ): ContainerDefinitionProviderInterface {
        try {
            $provider = new $providerClass();
        } catch (\Throwable $exception) {
            throw self::providerInvalid($exception);
        }

        if (!$provider instanceof ContainerDefinitionProviderInterface) {
            throw self::providerInvalid();
        }

        return $provider;
    }

    private static function providerInvalid(
        ?\Throwable $previous = null,
    ): ContainerDefinitionInvalidException {
        return ContainerDefinitionInvalidException::withReason(
            reason: ContainerDefinitionInvalidException::REASON_PROVIDER_INVALID,
            previous: $previous,
        );
    }
}
