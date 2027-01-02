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

namespace Coretsia\Platform\Cli\Tests\Integration\Support;

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Module\ModePresetInterface;
use Coretsia\Contracts\Security\SensitiveDataRedactorInterface;
use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\ServiceProviderInterface;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Container\ContainerGraphCompletenessValidator;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlanResolver;
use Coretsia\Kernel\Module\ComposerInstalledMetadataProvider;
use Coretsia\Kernel\Module\ComposerManifestReader;
use Coretsia\Kernel\Module\ModuleGraphResolver;
use Coretsia\Kernel\Module\ModuleIdSetNormalizer;
use Coretsia\Kernel\Module\ModulePlanResolver;
use Coretsia\Kernel\Module\ModuleResolution;
use Coretsia\Kernel\Module\ModuleSelectionFactory;
use Coretsia\Kernel\Module\ResolvedModuleOverrides;
use Coretsia\Kernel\Module\TopologicalSorter;
use Coretsia\Kernel\Ops\KernelOpsSourceDefinitionProviderAdapter;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Psr\Container\ContainerInterface;

/** Real parser/catalog/UoW/render pipeline with interchangeable owner DI. */
final class TaggedCommandApplicationFixture
{
    public readonly BoundaryScenarioRuntime $runtime;
    public readonly CommandCatalog $catalog;
    private readonly CliApplicationFixtureHarness $application;

    public function __construct(
        CommandCatalog $catalog,
        ContainerInterface $container,
        SensitiveDataRedactorInterface $redactor,
        CommandAvailabilityContextInterface $availabilityContext,
    ) {
        $this->catalog = $catalog;
        $this->runtime = new BoundaryScenarioRuntime();
        $this->application = new CliApplicationFixtureHarness(
            $catalog,
            $this->runtime,
            $container,
            $redactor,
            $availabilityContext,
        );
    }

    /**
     * Compose installed-module fixtures against explicit effective project membership.
     * Native origins supplied separately describe only manually registered test services.
     *
     * @param list<string> $projectTargets
     * @param list<array<string, mixed>> $installedData
     * @param list<array{
     *     serviceId: string,
     *     kind: 'native',
     *     moduleId: string,
     *     providerClass: string,
     *     enabledTargets: list<array{app: string}>
     * }> $nativeOrigins
     */
    public static function registerProjectProviders(
        ContainerBuilder $builder,
        string $applicationRoot,
        array $projectTargets,
        ModePresetInterface $preset,
        array $installedData,
        array $nativeOrigins,
    ): CommandAvailabilityContextInterface {
        $manifest = new ComposerManifestReader(
            new ComposerInstalledMetadataProvider($installedData),
        )->read();
        $selectionFactory = new ModuleSelectionFactory(new ModuleIdSetNormalizer());
        $planResolver = new ModulePlanResolver(new ModuleGraphResolver(new TopologicalSorter()));
        $plans = [];

        foreach ($projectTargets as $app) {
            $selection = $selectionFactory->create(
                $preset,
                new ResolvedModuleOverrides([], []),
                AppTarget::fromString($app),
            );
            $plans[$app] = $planResolver->resolve($app, $manifest, $selection);
        }

        $resolution = new ModuleResolution(
            $manifest,
            $plans[AppTarget::Console->value] ?? throw new \LogicException('cli-fixture-console-plan-missing'),
            $projectTargets,
            $plans,
        );
        $providerPlan = new ContainerProviderPlanResolver()->resolve($resolution, $applicationRoot);
        $completenessValidator = new ContainerGraphCompletenessValidator();
        $providers = [];

        foreach ($providerPlan->entries() as $entry) {
            $providerClass = $entry['providerClass'];
            $provider = new $providerClass();

            if (!$provider instanceof ContainerDefinitionProviderInterface) {
                throw new \LogicException('cli-fixture-provider-invalid');
            }

            $providers[] = $entry['kind'] === 'native' && $provider instanceof ServiceProviderInterface
                ? $provider
                : new KernelOpsSourceDefinitionProviderAdapter(
                    provider: $provider,
                    applicationOwned: $entry['kind'] === 'application',
                    completenessValidator: $completenessValidator,
                );
        }

        $serviceOrigins = [];
        $builder->registerProviders(
            providers: $providers,
            admitRegistrations: static function (array $registrations) use (
                $completenessValidator,
                $providerPlan,
                &$serviceOrigins,
            ): void {
                $serviceOrigins = $completenessValidator->validateProviderRegistrations(
                    providerPlan: $providerPlan,
                    registrations: $registrations,
                    console: true,
                );
            },
        );

        $availabilityContext = new ConsoleCommandAvailabilityContext(
            projectTargets: ContainerGraphCompletenessValidator::targetRecords($resolution->projectTargets()),
            serviceOrigins: [...$serviceOrigins, ...$nativeOrigins],
        );
        $builder->instance(CommandAvailabilityContextInterface::class, $availabilityContext);

        return $availabilityContext;
    }

    /**
     * @param list<string> $tokens
     * @param (\Closure(resource,resource): void)|null $beforeRun
     * @return array{exit:int,stdout:string,stderr:string}
     */
    public function run(array $tokens, ?\Closure $beforeRun = null): array
    {
        return $this->application->run($tokens, beforeRun: $beforeRun);
    }

    /** @return array<string,mixed> */
    public static function document(array $result): array
    {
        return \json_decode($result['stdout'], true, flags: JSON_THROW_ON_ERROR);
    }
}
