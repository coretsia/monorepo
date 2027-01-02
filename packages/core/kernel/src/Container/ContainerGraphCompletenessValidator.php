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
use Coretsia\Contracts\Env\EnvRepositoryInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Module\ManifestReaderInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionKind;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionSet;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Artifacts\ArtifactEnvelopeFactory;
use Coretsia\Kernel\Artifacts\ArtifactWriter;
use Coretsia\Kernel\Artifacts\Builders\CompiledConfigBuilder;
use Coretsia\Kernel\Artifacts\Builders\CompiledContainerBuilder;
use Coretsia\Kernel\Artifacts\Builders\ModuleManifestBuilder;
use Coretsia\Kernel\Artifacts\Compiler\ArtifactCompiler;
use Coretsia\Kernel\Artifacts\Fingerprint\ConfigFingerprintInputBuilder;
use Coretsia\Kernel\Artifacts\Fingerprint\ContainerGraphFingerprintBucketBuilder;
use Coretsia\Kernel\Artifacts\Fingerprint\DeterministicFileLister;
use Coretsia\Kernel\Artifacts\Fingerprint\FingerprintCalculator;
use Coretsia\Kernel\Artifacts\Fingerprint\FingerprintExplainer;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationLocator;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationLock;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationManifestBuilder;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationManifestValidator;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationPathResolver;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationPublisher;
use Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationValidator;
use Coretsia\Kernel\Artifacts\Operation\KernelArtifactOperation;
use Coretsia\Kernel\Artifacts\Paths\ArtifactPathResolver;
use Coretsia\Kernel\Artifacts\PayloadNormalizer;
use Coretsia\Kernel\Artifacts\Php\PhpArtifactReader;
use Coretsia\Kernel\Artifacts\Php\StablePhpArrayDumper;
use Coretsia\Kernel\Artifacts\Verifier\ArtifactSchemaValidator;
use Coretsia\Kernel\Artifacts\Verifier\CacheVerifier;
use Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver;
use Coretsia\Kernel\Boot\BootstrapConfig;
use Coretsia\Kernel\Boot\BootstrapConfigResolver;
use Coretsia\Kernel\Boot\BootstrapOverridesLoader;
use Coretsia\Kernel\Boot\BootstrapSourceResolver;
use Coretsia\Kernel\Boot\DotenvLoader;
use Coretsia\Kernel\Boot\EnvRepositoryBuilder;
use Coretsia\Kernel\Config\ConfigKernel;
use Coretsia\Kernel\Config\ConfigMerger;
use Coretsia\Kernel\Config\ConfigRulesLoader;
use Coretsia\Kernel\Config\ConfigValidator;
use Coretsia\Kernel\Config\DirectiveProcessor;
use Coretsia\Kernel\Config\Explain\ConfigExplainer;
use Coretsia\Kernel\Config\Loaders\ApplicationConfigLoader;
use Coretsia\Kernel\Config\Loaders\EnvironmentOverlayLoader;
use Coretsia\Kernel\Config\Loaders\PackageDefaultsConfigLoader;
use Coretsia\Kernel\Config\Source\ComposerPackageInstallPathResolver;
use Coretsia\Kernel\Config\Source\ConfigSourceLocationBuilder;
use Coretsia\Kernel\Config\Validation\ConfigNamespaceGuard;
use Coretsia\Kernel\Container\Definition\DefinitionGraph;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlan;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlanResolver;
use Coretsia\Kernel\Module\ComposerManifestReader;
use Coretsia\Kernel\Module\ModePresetLoaderFactory;
use Coretsia\Kernel\Module\ModePresetSchemaValidator;
use Coretsia\Kernel\Module\ModuleGraphResolver;
use Coretsia\Kernel\Module\ModuleIdSetNormalizer;
use Coretsia\Kernel\Module\ModulePlanResolver;
use Coretsia\Kernel\Module\ModuleResolutionOrchestrator;
use Coretsia\Kernel\Module\ModuleSelectionFactory;
use Coretsia\Kernel\Module\Preset\PresetNamespaceResolver;
use Coretsia\Kernel\Module\TopologicalSorter;
use Coretsia\Kernel\Ops\KernelOpsExecutionServices;
use Coretsia\Kernel\Ops\KernelOpsFacade;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Ops\KernelOpsHostSeedConfigLoader;
use Coretsia\Kernel\Ops\KernelOpsSourceDefinitionProviderAdapter;

/**
 * Validates that one compiled runtime container graph is production-complete.
 *
 * The validator accepts only references satisfied by graph bindings or by the
 * canonical runtime seed allowlist. Runtime seed ids and compile-host services
 * must never be defined by the compiled runtime graph.
 *
 * Application and Console provider contributions are admitted before merging.
 * They must not replace protected runtime seed or host-owned bindings,
 * contribute forbidden host implementation classes, or tag protected
 * service identities.
 *
 * Console command ownership is validated against actual provider-local
 * tag claims and service binding operations before generic collision and
 * tag deduplication policies are applied.
 *
 * @internal Kernel compiled-container completeness policy.
 */
final class ContainerGraphCompletenessValidator
{
    private const string FACTORY_SERVICE_METHOD = 'service-method';

    public const string PARAM_CONSOLE_PROJECT_TARGETS = 'kernel.console.project_targets';
    public const string PARAM_CONSOLE_SERVICE_ORIGINS = 'kernel.console.service_origins';
    public const string PARAM_CONSOLE_PROVIDER_PLAN = 'kernel.console.provider_plan';

    /** @var array<string, true> */
    private const array AVAILABILITY_SERVICE_IDS = [
        CommandAvailabilityContextInterface::class => true,
        ConsoleCommandAvailabilityContext::class => true,
    ];

    /** @var array<string, true> */
    private const array AVAILABILITY_PARAMETER_NAMES = [
        self::PARAM_CONSOLE_PROJECT_TARGETS => true,
        self::PARAM_CONSOLE_SERVICE_ORIGINS => true,
        self::PARAM_CONSOLE_PROVIDER_PLAN => true,
    ];

    /**
     * Includes protected pre-runtime-only identities that are not registered
     * source-host services.
     *
     * @var list<class-string>
     */
    private const array COMPILE_HOST_SERVICE_IDS = [
        ArtifactRuntimeInputResolver::class,
        BootstrapOverridesLoader::class,
        BootstrapConfigResolver::class,
        BootstrapSourceResolver::class,
        DotenvLoader::class,
        EnvRepositoryBuilder::class,
        ModePresetSchemaValidator::class,
        ModuleIdSetNormalizer::class,
        PresetNamespaceResolver::class,
        ModuleSelectionFactory::class,
        ModuleResolutionOrchestrator::class,
        TopologicalSorter::class,
        ComposerManifestReader::class,
        ManifestReaderInterface::class,
        ModePresetLoaderFactory::class,
        ModuleGraphResolver::class,
        ModulePlanResolver::class,
        ContainerProviderPlanResolver::class,
        ConfigNamespaceGuard::class,
        DirectiveProcessor::class,
        ConfigMerger::class,
        ConfigRulesLoader::class,
        ConfigValidator::class,
        ConfigExplainer::class,
        PackageDefaultsConfigLoader::class,
        ApplicationConfigLoader::class,
        EnvironmentOverlayLoader::class,
        ConfigKernel::class,
        ComposerPackageInstallPathResolver::class,
        ConfigSourceLocationBuilder::class,
        PayloadNormalizer::class,
        StablePhpArrayDumper::class,
        ArtifactEnvelopeFactory::class,
        ArtifactGenerationPathResolver::class,
        ArtifactGenerationManifestBuilder::class,
        ArtifactGenerationManifestValidator::class,
        ArtifactGenerationLock::class,
        ArtifactGenerationValidator::class,
        ArtifactGenerationPublisher::class,
        ArtifactGenerationLocator::class,
        ArtifactPathResolver::class,
        DeterministicFileLister::class,
        ContainerGraphFingerprintBucketBuilder::class,
        ConfigFingerprintInputBuilder::class,
        FingerprintExplainer::class,
        FingerprintCalculator::class,
        ArtifactWriter::class,
        ModuleManifestBuilder::class,
        CompiledConfigBuilder::class,
        CompiledContainerBuilder::class,
        PhpArtifactReader::class,
        ArtifactSchemaValidator::class,
        CompiledContainerFactory::class,
        ContainerCompiler::class,
        ContainerGraphCompletenessValidator::class,
        RuntimeContainerGraphCompiler::class,
        ArtifactCompiler::class,
        CacheVerifier::class,
        KernelArtifactOperation::class,
    ];

    /**
     * @var list<class-string>
     */
    private const array SOURCE_OPERATIONS_HOST_SERVICE_IDS = [
        KernelOpsHostBooter::class,
        KernelOpsHostInput::class,
        KernelOpsHostSeedConfigLoader::class,
        KernelOpsExecutionServices::class,
        KernelOpsSourceDefinitionProviderAdapter::class,
        KernelOpsFacade::class,
        KernelOpsInterface::class,
    ];

    /**
     * Admits one application-owned definition contribution before merging.
     *
     * Only operations from the supplied offset belong to the current provider.
     * Protected service references and required-service identities are rejected
     * here so source-host application contributions cannot consume host state.
     * Final graph binding existence, alias-chain resolution, and complete
     * required-service validation remain in validate().
     */
    public function validateApplicationContribution(
        ContainerDefinitionSet $definitions,
        int $operationOffset,
    ): void {
        $operations = $definitions->toDescriptorStream();

        if ($operationOffset < 0 || $operationOffset > \count($operations)) {
            throw self::invalidDefinition();
        }

        $forbiddenRuntimeServiceIds = self::forbiddenRuntimeServiceIdSet();
        $protectedServiceIds = $forbiddenRuntimeServiceIds + self::serviceIdSet([
                ...RuntimeContainerSeedIds::all(),
                BootstrapConfig::class,
                EnvRepositoryInterface::class,
            ]);
        $forbiddenReferenceServiceIds = $forbiddenRuntimeServiceIds + self::serviceIdSet([
                BootstrapConfig::class,
                EnvRepositoryInterface::class,
            ]);
        $forbiddenClassIds = \array_change_key_case($forbiddenRuntimeServiceIds, \CASE_LOWER);

        foreach (\array_slice($operations, $operationOffset) as $operation) {
            self::assertAvailabilityOperationAllowed($operation);

            switch ($operation['kind']) {
                case ContainerDefinitionKind::SERVICE_CLASS->value:
                case ContainerDefinitionKind::SERVICE_FACTORY_CLASS_METHOD->value:
                case ContainerDefinitionKind::SERVICE_FACTORY_SERVICE_METHOD->value:
                    if (isset($protectedServiceIds[$operation['id']])) {
                        throw self::invalidDefinition();
                    }

                    $class = match ($operation['kind']) {
                        ContainerDefinitionKind::SERVICE_CLASS->value => $operation['class'],
                        ContainerDefinitionKind::SERVICE_FACTORY_CLASS_METHOD->value => $operation['factoryClass'],
                        default => null,
                    };

                    if ($class !== null && isset($forbiddenClassIds[\strtolower($class)])) {
                        throw self::invalidDefinition();
                    }

                    self::assertApplicationServiceReferencesAllowed(
                        value: $operation['arguments'],
                        forbiddenServiceIds: $forbiddenReferenceServiceIds,
                    );

                    if (
                        $operation['kind'] === ContainerDefinitionKind::SERVICE_FACTORY_SERVICE_METHOD->value
                        && isset($protectedServiceIds[$operation['factoryServiceId']])
                    ) {
                        throw self::invalidReference();
                    }
                    break;

                case ContainerDefinitionKind::ALIAS->value:
                    if (isset($protectedServiceIds[$operation['alias']])) {
                        throw self::invalidDefinition();
                    }

                    if (isset($protectedServiceIds[$operation['serviceId']])) {
                        throw self::invalidReference();
                    }
                    break;

                case ContainerDefinitionKind::TAG->value:
                    if (isset($protectedServiceIds[$operation['serviceId']])) {
                        throw self::invalidReference();
                    }
                    break;
            }
        }

        foreach ($definitions->requiredServiceIds() as $serviceId) {
            if (isset($forbiddenReferenceServiceIds[$serviceId])) {
                throw ContainerDefinitionInvalidException::withReason(
                    ContainerDefinitionInvalidException::REASON_REQUIRED_SERVICE_INVALID,
                );
            }
        }
    }

    /**
     * Admits actual registration evidence against the canonical provider plan.
     *
     * Immediate source operations precede application of the shared definition
     * stream; both streams retain the original provider indexes.
     *
     * @param list<array{
     *     definitions: ContainerDefinitionSet,
     *     imperativeOperations: list<array<string, mixed>>
     * }> $registrations
     *
     * @return list<array{
     *     serviceId: string,
     *     kind: 'native'|'contribution'|'project-contribution'|'application',
     *     moduleId: string|null,
     *     providerClass: string,
     *     enabledTargets: list<array{app: string}>
     * }>
     */
    public function validateProviderRegistrations(
        ContainerProviderPlan $providerPlan,
        array $registrations,
        bool $console,
    ): array {
        $entries = $providerPlan->entries();

        if (!\array_is_list($registrations) || \count($registrations) !== \count($entries)) {
            throw self::invalidDefinition();
        }

        $contributions = [];
        $bindings = [];
        $bindingClaims = [];
        $parameterClaims = [];
        $commandOwners = [];

        foreach ($registrations as $index => $registration) {
            $kind = $entries[$index]['kind'];

            if ($kind !== 'native') {
                if ($registration['imperativeOperations'] !== []) {
                    throw self::invalidDefinition();
                }

                $this->validateApplicationContribution($registration['definitions'], 0);
            }

            if ($kind === 'contribution' || $kind === 'project-contribution') {
                if (!$console) {
                    throw self::invalidDefinition();
                }

                $contributions[$index] = true;
            }
        }

        foreach ([true, false] as $imperative) {
            foreach ($registrations as $index => $registration) {
                $operations = $imperative
                    ? $registration['imperativeOperations']
                    : $registration['definitions']->toDescriptorStream();

                foreach ($operations as $operation) {
                    self::assertAvailabilityOperationAllowed($operation);

                    if (!$console) {
                        continue;
                    }

                    $contribution = isset($contributions[$index]);

                    switch ($operation['kind']) {
                        case 'binding':
                        case ContainerDefinitionKind::SERVICE_CLASS->value:
                        case ContainerDefinitionKind::SERVICE_FACTORY_CLASS_METHOD->value:
                        case ContainerDefinitionKind::SERVICE_FACTORY_SERVICE_METHOD->value:
                        case ContainerDefinitionKind::ALIAS->value:
                            $id = $operation['kind'] === ContainerDefinitionKind::ALIAS->value
                                ? $operation['alias']
                                : $operation['id'];

                            if ($contribution && self::isCoreServiceIdentity($id)) {
                                throw self::invalidDefinition();
                            }

                            $previous = $bindings[$id] ?? null;
                            $alias = $operation['kind'] === ContainerDefinitionKind::ALIAS->value;

                            $bindings[$id] = [
                                'provider' => $index,
                                'operation' => $operation,
                                'conflictingKinds' => $previous !== null
                                    && (
                                        $previous['conflictingKinds']
                                        || (
                                            $previous['operation']['kind'] !== 'binding'
                                            && ($previous['operation']['kind'] === ContainerDefinitionKind::ALIAS->value) !== $alias
                                        )
                                    ),
                            ];

                            $bindingClaims[$id][$index] = true;
                            break;

                        case ContainerDefinitionKind::PARAMETER->value:
                            $name = $operation['name'];

                            if (
                                $contribution
                                && (
                                    $name === 'kernel'
                                    || $name === 'foundation'
                                    || \str_starts_with($name, 'kernel.')
                                    || \str_starts_with($name, 'foundation.')
                                )
                            ) {
                                throw self::invalidDefinition();
                            }

                            $parameterClaims[$name][$index] = true;
                            break;

                        case ContainerDefinitionKind::TAG->value:
                            if ($operation['tag'] !== ReservedTags::CLI_COMMAND) {
                                if ($contribution) {
                                    throw self::invalidDefinition();
                                }

                                break;
                            }

                            $id = $operation['serviceId'];

                            $previousOwner = $commandOwners[$id] ?? null;

                            if ($previousOwner !== null && $previousOwner['provider'] !== $index) {
                                throw self::invalidDefinition();
                            }

                            $commandOwners[$id] = [
                                'provider' => $index,
                                'declarative' => !$imperative || ($previousOwner['declarative'] ?? false),
                            ];
                            break;

                        default:
                            throw self::invalidDefinition();
                    }
                }
            }
        }

        if (!$console) {
            return [];
        }

        $origins = [];

        foreach ($commandOwners as $id => $owner) {
            $index = $owner['provider'];

            self::assertRegistrationBindingResolvable(
                serviceId: $id,
                bindings: $bindings,
                bindingClaims: $bindingClaims,
                runtimeSeedIds: [],
                expectedOwner: $index,
                allowSourceOnlyBinding: !$owner['declarative'],
            );

            $entry = $entries[$index];

            $origins[] = [
                'serviceId' => $id,
                'kind' => $entry['kind'],
                'moduleId' => $entry['moduleId'],
                'providerClass' => $entry['providerClass'],
                'enabledTargets' => self::targetRecords($entry['enabledTargets']),
            ];
        }

        if ($contributions !== []) {
            self::assertContributionDependencies(
                registrations: $registrations,
                contributions: $contributions,
                bindings: $bindings,
                bindingClaims: $bindingClaims,
                parameterClaims: $parameterClaims,
                commandIds: \array_keys($commandOwners),
            );
        }

        return $origins;
    }

    /**
     * @param list<string> $targets
     *
     * @return list<array{app: string}>
     */
    public static function targetRecords(array $targets): array
    {
        return \array_map(
            static fn (string $target): array => ['app' => $target],
            $targets,
        );
    }

    public function validate(
        DefinitionGraph $graph,
        ContainerDefinitionSet $definitions,
    ): void {
        $payload = $graph->toArray();
        $services = $payload['services'];
        $aliases = $payload['aliases'];
        $parameters = $payload['parameters'];
        $tags = $payload['tags'];
        $parameterNames = self::parameterNameSet($parameters);
        $runtimeSeedIds = self::serviceIdSet(
            RuntimeContainerSeedIds::all(),
        );
        $forbiddenRuntimeServiceIds = self::forbiddenRuntimeServiceIdSet();

        self::assertForbiddenBindingsAbsent(
            services: $services,
            aliases: $aliases,
            forbiddenServiceIds: $runtimeSeedIds,
        );

        self::assertForbiddenBindingsAbsent(
            services: $services,
            aliases: $aliases,
            forbiddenServiceIds: $forbiddenRuntimeServiceIds,
        );

        self::assertServiceAndAliasBindingIdsDistinct(
            services: $services,
            aliases: $aliases,
        );

        foreach ($aliases as $alias => $_target) {
            self::assertGraphAliasResolves(
                alias: $alias,
                services: $services,
                aliases: $aliases,
                forbiddenRuntimeServiceIds: $forbiddenRuntimeServiceIds,
                path: [],
            );
        }

        foreach ($services as $service) {
            self::assertServiceComplete(
                service: $service,
                services: $services,
                aliases: $aliases,
                parameterNames: $parameterNames,
                runtimeSeedIds: $runtimeSeedIds,
                forbiddenRuntimeServiceIds: $forbiddenRuntimeServiceIds,
            );
        }

        foreach ($tags as $taggedServices) {
            foreach ($taggedServices as $taggedService) {
                self::assertGraphBindingResolvable(
                    serviceId: $taggedService['id'],
                    services: $services,
                    aliases: $aliases,
                    forbiddenRuntimeServiceIds: $forbiddenRuntimeServiceIds,
                );
            }
        }

        foreach ($definitions->requiredServiceIds() as $serviceId) {
            self::assertExternalReferenceResolvable(
                serviceId: $serviceId,
                services: $services,
                aliases: $aliases,
                runtimeSeedIds: $runtimeSeedIds,
                forbiddenRuntimeServiceIds: $forbiddenRuntimeServiceIds,
                reason: ContainerDefinitionInvalidException::REASON_REQUIRED_SERVICE_INVALID,
            );
        }
    }

    /**
     * @param array<string, mixed> $operation
     */
    private static function assertAvailabilityOperationAllowed(array $operation): void
    {
        switch ($operation['kind']) {
            case 'binding':
            case ContainerDefinitionKind::SERVICE_CLASS->value:
            case ContainerDefinitionKind::SERVICE_FACTORY_CLASS_METHOD->value:
            case ContainerDefinitionKind::SERVICE_FACTORY_SERVICE_METHOD->value:
                $class = $operation['class'] ?? $operation['factoryClass'] ?? null;

                if (
                    isset(self::AVAILABILITY_SERVICE_IDS[$operation['id']])
                    || isset(self::AVAILABILITY_SERVICE_IDS[$operation['factoryServiceId'] ?? ''])
                    || (
                        \is_string($class)
                        && (
                            \strcasecmp($class, ConsoleCommandAvailabilityContext::class) === 0
                            || \strcasecmp($class, CommandAvailabilityContextInterface::class) === 0
                        )
                    )
                ) {
                    throw self::invalidDefinition();
                }
                break;

            case ContainerDefinitionKind::ALIAS->value:
                if (isset(self::AVAILABILITY_SERVICE_IDS[$operation['alias']])) {
                    throw self::invalidDefinition();
                }

                if (isset(self::AVAILABILITY_SERVICE_IDS[$operation['serviceId']])) {
                    throw self::invalidReference();
                }
                break;

            case ContainerDefinitionKind::TAG->value:
                if (isset(self::AVAILABILITY_SERVICE_IDS[$operation['serviceId']])) {
                    throw self::invalidReference();
                }
                break;

            case ContainerDefinitionKind::PARAMETER->value:
                if (isset(self::AVAILABILITY_PARAMETER_NAMES[$operation['name']])) {
                    throw self::invalidDefinition();
                }
                break;
        }
    }

    private static function isCoreServiceIdentity(string $id): bool
    {
        $id = \strtolower($id);

        return \str_starts_with($id, 'coretsia\\contracts\\')
            || \str_starts_with($id, 'coretsia\\foundation\\')
            || \str_starts_with($id, 'coretsia\\kernel\\')
            || \str_starts_with($id, 'psr\\');
    }

    /**
     * @param array<string, array{
     *     provider: int,
     *     operation: array<string, mixed>,
     *     conflictingKinds: bool
     * }> $bindings
     * @param array<string, array<int, true>> $bindingClaims
     * @param array<string, true> $runtimeSeedIds
     */
    private static function assertRegistrationBindingResolvable(
        string $serviceId,
        array $bindings,
        array $bindingClaims,
        array $runtimeSeedIds,
        ?int $expectedOwner,
        bool $allowSourceOnlyBinding = false,
    ): void {
        if ($expectedOwner === null && isset($runtimeSeedIds[$serviceId])) {
            return;
        }

        $path = [];
        $forbidden = self::forbiddenRuntimeServiceIdSet() + self::serviceIdSet([
                BootstrapConfig::class,
                EnvRepositoryInterface::class,
            ]);

        if ($expectedOwner !== null) {
            $forbidden += self::serviceIdSet(RuntimeContainerSeedIds::all());
        }

        while (true) {
            if (isset($path[$serviceId]) || isset($forbidden[$serviceId])) {
                throw self::invalidReference();
            }

            $path[$serviceId] = true;
            $binding = $bindings[$serviceId] ?? null;

            if ($binding === null) {
                throw self::invalidReference();
            }

            if ($binding['conflictingKinds']) {
                throw self::invalidDefinition();
            }

            if (
                $expectedOwner !== null
                && (
                    $binding['provider'] !== $expectedOwner
                    || \count($bindingClaims[$serviceId]) !== 1
                )
            ) {
                throw self::invalidDefinition();
            }

            if ($binding['operation']['kind'] !== ContainerDefinitionKind::ALIAS->value) {
                // Only a directly tagged imperative command may rely on an
                // imperative-only binding. A declarative tag or alias must
                // remain satisfiable by the compiled graph.
                if (
                    $binding['operation']['kind'] === 'binding'
                    && (
                        $expectedOwner === null
                        || !$allowSourceOnlyBinding
                        || \count($path) !== 1
                    )
                ) {
                    throw self::invalidReference();
                }

                return;
            }

            $serviceId = $binding['operation']['serviceId'];
        }
    }

    /**
     * Verifies imported bindings against actual declarative command dependencies,
     * without building another container or resolving service instances.
     *
     * @param list<array{
     *     definitions: ContainerDefinitionSet,
     *     imperativeOperations: list<array<string, mixed>>
     * }> $registrations
     * @param array<int, true> $contributions
     * @param array<string, array{
     *     provider: int,
     *     operation: array<string, mixed>,
     *     conflictingKinds: bool
     * }> $bindings
     * @param array<string, array<int, true>> $bindingClaims
     * @param array<string, array<int, true>> $parameterClaims
     * @param list<string> $commandIds
     */
    private static function assertContributionDependencies(
        array $registrations,
        array $contributions,
        array $bindings,
        array $bindingClaims,
        array $parameterClaims,
        array $commandIds,
    ): void {
        $runtimeSeedIds = self::serviceIdSet(RuntimeContainerSeedIds::all())
            + self::AVAILABILITY_SERVICE_IDS;

        // Imported declarations cannot replace separately owned bindings.
        foreach ([$bindingClaims, $parameterClaims] as $claimsById) {
            foreach ($claimsById as $claims) {
                if (\count($claims) > 1 && \array_intersect_key($claims, $contributions) !== []) {
                    throw self::invalidDefinition();
                }
            }
        }

        foreach ($contributions as $index => $_true) {
            foreach ($registrations[$index]['definitions']->requiredServiceIds() as $id) {
                try {
                    self::assertRegistrationBindingResolvable(
                        $id,
                        $bindings,
                        $bindingClaims,
                        $runtimeSeedIds,
                        null,
                    );
                } catch (ContainerDefinitionInvalidException) {
                    throw ContainerDefinitionInvalidException::withReason(
                        ContainerDefinitionInvalidException::REASON_REQUIRED_SERVICE_INVALID,
                    );
                }
            }
        }

        $pending = \array_map(
            static fn (string $id): array => [$id, false],
            $commandIds,
        );

        $reachableServices = [];
        $reachableParameters = [];

        while ($pending !== []) {
            [$id, $strict] = \array_pop($pending);

            $binding = $bindings[$id] ?? null;
            $strict = $strict || (
                $binding !== null
                    && isset($contributions[$binding['provider']])
            );

            if (isset($reachableServices[$id]) && ($reachableServices[$id] || !$strict)) {
                continue;
            }

            $reachableServices[$id] = $strict;

            if ($binding === null) {
                continue;
            }

            $operation = $binding['operation'];
            $references = [];
            $parameters = [];

            if ($operation['kind'] === ContainerDefinitionKind::ALIAS->value) {
                $references[] = $operation['serviceId'];

                if ($strict) {
                    self::assertRegistrationBindingResolvable(
                        serviceId: $operation['serviceId'],
                        bindings: $bindings,
                        bindingClaims: $bindingClaims,
                        runtimeSeedIds: [],
                        expectedOwner: null,
                    );
                }
            } else {
                if ($operation['kind'] === ContainerDefinitionKind::SERVICE_FACTORY_SERVICE_METHOD->value) {
                    $references[] = $operation['factoryServiceId'];

                    if ($strict) {
                        self::assertRegistrationBindingResolvable(
                            serviceId: $operation['factoryServiceId'],
                            bindings: $bindings,
                            bindingClaims: $bindingClaims,
                            runtimeSeedIds: [],
                            expectedOwner: null,
                        );
                    }
                }

                self::collectRegistrationReferences(
                    $operation['arguments'] ?? [],
                    $references,
                    $parameters,
                );
            }

            foreach ($references as $reference) {
                if ($strict) {
                    self::assertRegistrationBindingResolvable(
                        serviceId: $reference,
                        bindings: $bindings,
                        bindingClaims: $bindingClaims,
                        runtimeSeedIds: $runtimeSeedIds,
                        expectedOwner: null,
                    );
                }

                $pending[] = [$reference, $strict];
            }

            foreach ($parameters as $name) {
                if ($strict && !isset($parameterClaims[$name])) {
                    throw self::invalidReference();
                }

                $reachableParameters[$name] = true;
            }
        }

        foreach ($bindingClaims as $id => $claims) {
            if (
                \array_intersect_key($claims, $contributions) !== []
                && !isset($reachableServices[$id])
            ) {
                throw self::invalidDefinition();
            }
        }

        foreach ($parameterClaims as $name => $claims) {
            if (\array_intersect_key($claims, $contributions) !== [] && !isset($reachableParameters[$name])) {
                throw self::invalidDefinition();
            }
        }
    }

    /**
     * @param list<string> $services
     * @param list<string> $parameters
     */
    private static function collectRegistrationReferences(
        mixed $value,
        array &$services,
        array &$parameters,
    ): void {
        if (!\is_array($value)) {
            return;
        }

        if (self::isServiceReference($value) && \is_string($value['id'])) {
            $services[] = $value['id'];

            return;
        }

        if (self::isParameterReference($value) && \is_string($value['name'])) {
            $parameters[] = $value['name'];

            return;
        }

        foreach ($value as $item) {
            self::collectRegistrationReferences(
                $item,
                $services,
                $parameters,
            );
        }
    }

    /**
     * @param array<string, array<string, mixed>> $services
     * @param array<string, string> $aliases
     * @param array<string, true> $forbiddenServiceIds
     */
    private static function assertForbiddenBindingsAbsent(
        array $services,
        array $aliases,
        array $forbiddenServiceIds,
    ): void {
        foreach ($forbiddenServiceIds as $serviceId => $_true) {
            if (isset($services[$serviceId]) || isset($aliases[$serviceId])) {
                throw self::invalidDefinition();
            }
        }
    }

    /**
     * @param array<string, array<string, mixed>> $services
     * @param array<string, string> $aliases
     */
    private static function assertServiceAndAliasBindingIdsDistinct(
        array $services,
        array $aliases,
    ): void {
        foreach ($aliases as $alias => $_target) {
            if (\array_key_exists($alias, $services)) {
                throw self::invalidDefinition();
            }
        }
    }

    /**
     * @param array<string, mixed> $service
     * @param array<string, array<string, mixed>> $services
     * @param array<string, string> $aliases
     * @param array<string, true> $parameterNames
     * @param array<string, true> $runtimeSeedIds
     * @param array<string, true> $forbiddenRuntimeServiceIds
     */
    private static function assertServiceComplete(
        array $service,
        array $services,
        array $aliases,
        array $parameterNames,
        array $runtimeSeedIds,
        array $forbiddenRuntimeServiceIds,
    ): void {
        $construction = $service['construction'] ?? null;
        $arguments = $service['arguments'] ?? null;

        if (!\is_array($construction) || !\is_array($arguments)) {
            throw self::invalidDefinition();
        }

        $class = $construction['class'] ?? null;

        if (\is_string($class) && isset($forbiddenRuntimeServiceIds[$class])) {
            throw self::invalidDefinition();
        }

        $factory = $construction['factory'] ?? null;

        if (\is_array($factory)) {
            $factoryKind = $factory['kind'] ?? null;

            if ($factoryKind === self::FACTORY_SERVICE_METHOD) {
                $factoryServiceId = $factory['service'] ?? null;

                if (!\is_string($factoryServiceId)) {
                    throw self::invalidReference();
                }

                self::assertGraphBindingResolvable(
                    serviceId: $factoryServiceId,
                    services: $services,
                    aliases: $aliases,
                    forbiddenRuntimeServiceIds: $forbiddenRuntimeServiceIds,
                );
            }
        }

        self::assertValueReferencesResolvable(
            value: $arguments,
            services: $services,
            aliases: $aliases,
            parameterNames: $parameterNames,
            runtimeSeedIds: $runtimeSeedIds,
            forbiddenRuntimeServiceIds: $forbiddenRuntimeServiceIds,
        );
    }

    /**
     * @param array<string, array<string, mixed>> $services
     * @param array<string, string> $aliases
     * @param array<string, true> $forbiddenRuntimeServiceIds
     * @param array<string, true> $path
     */
    private static function assertGraphAliasResolves(
        string $alias,
        array $services,
        array $aliases,
        array $forbiddenRuntimeServiceIds,
        array $path,
    ): void {
        if (isset($path[$alias])) {
            throw self::invalidReference();
        }

        $path[$alias] = true;
        $target = $aliases[$alias] ?? null;

        if (!\is_string($target)) {
            throw self::invalidReference();
        }

        if (isset($forbiddenRuntimeServiceIds[$target])) {
            throw self::invalidReference();
        }

        if (isset($services[$target])) {
            return;
        }

        if (isset($aliases[$target])) {
            self::assertGraphAliasResolves(
                alias: $target,
                services: $services,
                aliases: $aliases,
                forbiddenRuntimeServiceIds: $forbiddenRuntimeServiceIds,
                path: $path,
            );

            return;
        }

        throw self::invalidReference();
    }

    /**
     * @param array<string, array<string, mixed>> $services
     * @param array<string, string> $aliases
     * @param array<string, true> $forbiddenRuntimeServiceIds
     */
    private static function assertGraphBindingResolvable(
        string $serviceId,
        array $services,
        array $aliases,
        array $forbiddenRuntimeServiceIds,
    ): void {
        if (isset($forbiddenRuntimeServiceIds[$serviceId])) {
            throw self::invalidReference();
        }

        if (isset($services[$serviceId])) {
            return;
        }

        if (isset($aliases[$serviceId])) {
            self::assertGraphAliasResolves(
                alias: $serviceId,
                services: $services,
                aliases: $aliases,
                forbiddenRuntimeServiceIds: $forbiddenRuntimeServiceIds,
                path: [],
            );

            return;
        }

        throw self::invalidReference();
    }

    /**
     * @param array<string, array<string, mixed>> $services
     * @param array<string, string> $aliases
     * @param array<string, true> $runtimeSeedIds
     * @param array<string, true> $forbiddenRuntimeServiceIds
     */
    private static function assertExternalReferenceResolvable(
        string $serviceId,
        array $services,
        array $aliases,
        array $runtimeSeedIds,
        array $forbiddenRuntimeServiceIds,
        string $reason,
    ): void {
        if (isset($forbiddenRuntimeServiceIds[$serviceId])) {
            throw ContainerDefinitionInvalidException::withReason($reason);
        }

        if (isset($services[$serviceId]) || isset($runtimeSeedIds[$serviceId])) {
            return;
        }

        if (isset($aliases[$serviceId])) {
            try {
                self::assertGraphAliasResolves(
                    alias: $serviceId,
                    services: $services,
                    aliases: $aliases,
                    forbiddenRuntimeServiceIds: $forbiddenRuntimeServiceIds,
                    path: [],
                );
            } catch (ContainerDefinitionInvalidException) {
                throw ContainerDefinitionInvalidException::withReason($reason);
            }

            return;
        }

        throw ContainerDefinitionInvalidException::withReason($reason);
    }

    /**
     * @param array<string, true> $forbiddenServiceIds
     */
    private static function assertApplicationServiceReferencesAllowed(
        mixed $value,
        array $forbiddenServiceIds,
    ): void {
        if (!\is_array($value)) {
            return;
        }

        if (self::isServiceReference($value)) {
            if (isset($forbiddenServiceIds[$value['id']])) {
                throw self::invalidReference();
            }

            return;
        }

        foreach ($value as $item) {
            self::assertApplicationServiceReferencesAllowed(
                value: $item,
                forbiddenServiceIds: $forbiddenServiceIds,
            );
        }
    }

    /**
     * @param array<string, array<string, mixed>> $services
     * @param array<string, string> $aliases
     * @param array<string, true> $parameterNames
     * @param array<string, true> $runtimeSeedIds
     * @param array<string, true> $forbiddenRuntimeServiceIds
     */
    private static function assertValueReferencesResolvable(
        mixed $value,
        array $services,
        array $aliases,
        array $parameterNames,
        array $runtimeSeedIds,
        array $forbiddenRuntimeServiceIds,
    ): void {
        if (!\is_array($value)) {
            return;
        }

        if (self::isServiceReference($value)) {
            self::assertExternalReferenceResolvable(
                serviceId: $value['id'],
                services: $services,
                aliases: $aliases,
                runtimeSeedIds: $runtimeSeedIds,
                forbiddenRuntimeServiceIds: $forbiddenRuntimeServiceIds,
                reason: ContainerDefinitionInvalidException::REASON_REFERENCE_INVALID,
            );

            return;
        }

        if (self::isParameterReference($value)) {
            if (!isset($parameterNames[$value['name']])) {
                throw self::invalidReference();
            }

            return;
        }

        foreach ($value as $item) {
            self::assertValueReferencesResolvable(
                value: $item,
                services: $services,
                aliases: $aliases,
                parameterNames: $parameterNames,
                runtimeSeedIds: $runtimeSeedIds,
                forbiddenRuntimeServiceIds: $forbiddenRuntimeServiceIds,
            );
        }
    }

    /**
     * @param array<array-key, mixed> $value
     */
    private static function isServiceReference(array $value): bool
    {
        return \array_keys($value) === [
                'id',
                'type',
            ]
            && \is_string($value['id'])
            && $value['type'] === ContainerValueReference::TYPE_SERVICE;
    }

    /**
     * @param array<array-key, mixed> $value
     */
    private static function isParameterReference(array $value): bool
    {
        return \array_keys($value) === [
                'name',
                'type',
            ]
            && \is_string($value['name'])
            && $value['type'] === ContainerValueReference::TYPE_PARAMETER;
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return array<string, true>
     */
    private static function parameterNameSet(array $parameters): array
    {
        $set = [];

        foreach ($parameters as $parameterName => $_value) {
            $set[$parameterName] = true;
        }

        return $set;
    }

    /**
     * @return array<string, true>
     */
    private static function forbiddenRuntimeServiceIdSet(): array
    {
        $set = [];

        foreach (self::COMPILE_HOST_SERVICE_IDS as $serviceId) {
            $set[$serviceId] = true;
        }

        foreach (self::SOURCE_OPERATIONS_HOST_SERVICE_IDS as $serviceId) {
            $set[$serviceId] = true;
        }

        return $set;
    }

    /**
     * @param list<string> $serviceIds
     *
     * @return array<string, true>
     */
    private static function serviceIdSet(array $serviceIds): array
    {
        $set = [];

        foreach ($serviceIds as $serviceId) {
            $set[$serviceId] = true;
        }

        return $set;
    }

    private static function invalidDefinition(): ContainerDefinitionInvalidException
    {
        return ContainerDefinitionInvalidException::withReason(
            ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID,
        );
    }

    private static function invalidReference(): ContainerDefinitionInvalidException
    {
        return ContainerDefinitionInvalidException::withReason(
            ContainerDefinitionInvalidException::REASON_REFERENCE_INVALID,
        );
    }
}
