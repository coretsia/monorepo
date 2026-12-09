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

use Coretsia\Contracts\Env\EnvRepositoryInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Module\ManifestReaderInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionKind;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionSet;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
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
 * Application-owned definition contributions are admitted before merging.
 * They must not replace protected runtime seed or host-owned bindings,
 * contribute forbidden host implementation classes, or tag protected
 * service identities.
 *
 * @internal Kernel compiled-container completeness policy.
 */
final class ContainerGraphCompletenessValidator
{
    private const string FACTORY_SERVICE_METHOD = 'service-method';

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
        $forbiddenClassIds = \array_change_key_case(
            $forbiddenRuntimeServiceIds,
            \CASE_LOWER,
        );

        foreach (\array_slice($operations, $operationOffset) as $operation) {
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

                    if (
                        $class !== null
                        && isset($forbiddenClassIds[\strtolower($class)])
                    ) {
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
            if (
                isset($services[$serviceId])
                || isset($aliases[$serviceId])
            ) {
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

        if (
            !\is_array($construction)
            || !\is_array($arguments)
        ) {
            throw self::invalidDefinition();
        }

        $class = $construction['class'] ?? null;

        if (
            \is_string($class)
            && isset($forbiddenRuntimeServiceIds[$class])
        ) {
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
            throw ContainerDefinitionInvalidException::withReason(
                reason: $reason,
            );
        }

        if (
            isset($services[$serviceId])
            || isset($runtimeSeedIds[$serviceId])
        ) {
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
                throw ContainerDefinitionInvalidException::withReason(
                    reason: $reason,
                );
            }

            return;
        }

        throw ContainerDefinitionInvalidException::withReason(
            reason: $reason,
        );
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
            reason: ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID,
        );
    }

    private static function invalidReference(): ContainerDefinitionInvalidException
    {
        return ContainerDefinitionInvalidException::withReason(
            reason: ContainerDefinitionInvalidException::REASON_REFERENCE_INVALID,
        );
    }
}
