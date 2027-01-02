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

namespace Coretsia\Foundation\Container;

use Coretsia\Foundation\Container\Definition\ContainerDefinitionApplier;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionSet;
use Coretsia\Foundation\Container\Exception\ContainerException;
use Coretsia\Foundation\Container\Internal\ContainerServiceIdPolicy;
use Coretsia\Foundation\Tag\TagRegistry;

/**
 * Deterministic Foundation container builder.
 *
 * Provider order is caller-supplied and significant.
 *
 * This builder MUST NOT globally sort providers by FQCN. Upstream module/kernel
 * planning owns deterministic provider-list construction.
 *
 * Collision policy:
 *
 * - later container definitions override earlier definitions deterministically;
 * - this applies to container bindings/definitions only;
 * - tag dedupe remains independent and is owned by `TagRegistry`, where first
 *   occurrence per `(tag, serviceId)` wins.
 *
 * Definition lifecycle policy:
 *
 * - definitions are shared by default;
 * - shared definitions are cached by service id after first resolution;
 * - non-shared definitions are resolved on every Container::get($id);
 * - lifecycle flags apply only to definitions, not to tag registrations.
 */
final class ContainerBuilder
{
    /**
     * @var array<string, mixed>
     */
    private array $definitions = [];

    /**
     * @var array<string, mixed>
     */
    private array $instances = [];

    /**
     * @var array<string, mixed>
     */
    private array $config;

    /**
     * @var array<string, bool>
     */
    private array $definitionShared = [];

    private TagRegistry $tagRegistry;

    private bool $declarativeDefinitionsApplied = false;

    private ?ContainerDefinitionBuilder $definitionProviderBuilder = null;
    private ?ContainerDefinitionContext $definitionProviderContext = null;
    private ?bool $providerRegistrationDeclarativeMode = null;

    /**
     * Immediate operations of the active captured provider registration.
     *
     * @var list<array<string, mixed>>|null
     */
    private ?array $registrationOperations = null;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        array $config = [],
        ?TagRegistry $tagRegistry = null,
    ) {
        $this->config = $config;
        $this->tagRegistry = $tagRegistry ?? new TagRegistry();
    }

    /**
     * Registers providers in the exact caller-supplied order.
     *
     * One registration batch MUST contain either only providers implementing
     * ContainerDefinitionProviderInterface or only imperative-only providers.
     *
     * Mixed batches are rejected before any provider executes because deferred
     * declarative application cannot preserve operation order relative to
     * immediate imperative mutations.
     *
     * When provided, admission receives registration-local evidence in provider
     * order before the shared definition set is applied.
     *
     * @param iterable<ServiceProviderInterface> $providers
     * @param (callable(list<array{
     *     definitions: ContainerDefinitionSet,
     *     imperativeOperations: list<array<string, mixed>>
     * }>): void)|null $admitRegistrations
     */
    public function registerProviders(
        iterable $providers,
        ?callable $admitRegistrations = null,
    ): self {
        if (
            $this->registrationOperations !== null
            || ($admitRegistrations !== null && $this->providerRegistrationDeclarativeMode !== null)
        ) {
            throw new \LogicException('container-provider-registration-capture-nested');
        }

        /** @var list<ServiceProviderInterface> $providerList */
        $providerList = [];
        $declarativeMode = null;

        foreach ($providers as $provider) {
            if (!$provider instanceof ServiceProviderInterface) {
                throw new ContainerException('container-provider-invalid');
            }

            $providerIsDeclarative = $provider instanceof ContainerDefinitionProviderInterface;

            if ($declarativeMode !== null && $declarativeMode !== $providerIsDeclarative) {
                throw new ContainerException('container-provider-registration-mode-mixed');
            }

            $declarativeMode ??= $providerIsDeclarative;
            $providerList[] = $provider;
        }

        if ($providerList === []) {
            if ($admitRegistrations !== null) {
                $admitRegistrations([]);
            }

            return $this;
        }

        if (!\is_bool($declarativeMode)) {
            throw new \LogicException('container-provider-registration-mode-missing');
        }

        if ($declarativeMode) {
            $this->assertDefinitionProviderRegistrationAllowed();
        }

        $ownsRegistrationMode = $this->providerRegistrationDeclarativeMode === null;

        if (!$ownsRegistrationMode && $this->providerRegistrationDeclarativeMode !== $declarativeMode) {
            throw new ContainerException('container-provider-registration-mode-mixed');
        }

        if ($ownsRegistrationMode) {
            $this->providerRegistrationDeclarativeMode = $declarativeMode;
        }

        $registrationEvidence = [];
        $operationOffset = 0;

        try {
            if ($declarativeMode === false) {
                foreach ($providerList as $provider) {
                    if ($admitRegistrations === null) {
                        $provider->register($this);
                    } else {
                        $registrationEvidence[] = $this->captureProviderRegistration(
                            $provider,
                            $operationOffset,
                        );
                    }
                }

                if ($admitRegistrations !== null) {
                    $admitRegistrations($registrationEvidence);
                }
            } else {
                $ownsDefinitionCollection = $this->definitionProviderBuilder === null;

                $definitionSet = null;

                if ($ownsDefinitionCollection) {
                    $this->definitionProviderBuilder = new ContainerDefinitionBuilder();
                    $this->definitionProviderContext = new ContainerDefinitionContext($this->config);
                }

                try {
                    foreach ($providerList as $provider) {
                        if ($admitRegistrations === null) {
                            $provider->register($this);
                        } else {
                            $registrationEvidence[] = $this->captureProviderRegistration(
                                $provider,
                                $operationOffset,
                            );
                        }
                    }

                    if ($ownsDefinitionCollection) {
                        $definitionProviderBuilder = $this->definitionProviderBuilder;

                        if (!$definitionProviderBuilder instanceof ContainerDefinitionBuilder) {
                            throw new \LogicException('container-definition-provider-builder-missing');
                        }

                        $definitionSet = $definitionProviderBuilder->build();
                    }
                } finally {
                    if ($ownsDefinitionCollection) {
                        $this->definitionProviderBuilder = null;
                        $this->definitionProviderContext = null;
                    }
                }

                if ($admitRegistrations !== null) {
                    $admitRegistrations($registrationEvidence);
                }

                if ($definitionSet !== null && !$definitionSet->isEmpty()) {
                    $this->instance(TagRegistry::class, $this->tagRegistry);
                    $this->applyDefinitions($definitionSet);
                }
            }
        } finally {
            if ($ownsRegistrationMode) {
                $this->providerRegistrationDeclarativeMode = null;
            }
        }

        return $this;
    }

    /**
     * Registers providers in the exact caller-supplied order.
     */
    public function register(ServiceProviderInterface ...$providers): self
    {
        return $this->registerProviders($providers);
    }

    /**
     * Fails before a standalone declarative provider can produce definitions
     * after one complete definition set has already been applied.
     *
     * Active shared collection is allowed so provider contributions can be
     * aggregated by register() or registerProviders().
     */
    public function assertDefinitionProviderRegistrationAllowed(): void
    {
        if ($this->definitionProviderBuilder === null && $this->declarativeDefinitionsApplied) {
            throw new ContainerException('container-definition-set-already-applied');
        }
    }

    /**
     * Contributes one declarative provider to the active provider-registration
     * batch or applies it as one complete standalone definition set.
     *
     * This is the supported cross-package adapter for service providers that
     * implement both ServiceProviderInterface and
     * ContainerDefinitionProviderInterface.
     *
     * Application orchestration SHOULD normally call register() or
     * registerProviders() so multiple provider contributions can be aggregated
     * into one complete definition set.
     *
     * TagRegistry is a builder-owned source-runtime seed. It is not a provider
     * definition and does not enter canonical descriptor streams.
     *
     * An optional contribution admission callback runs immediately after define().
     * During capture it receives the provider-local definition set with offset
     * zero; otherwise it receives the shared set and the provider's operation
     * offset. Batch admission remains responsible for cross-provider evidence.
     *
     * @param (callable(ContainerDefinitionSet, int): void)|null $admitContribution
     */
    public function registerDefinitionProvider(
        ContainerDefinitionProviderInterface $provider,
        ?callable $admitContribution = null,
    ): self {
        if ($this->providerRegistrationDeclarativeMode === false) {
            throw new ContainerException('container-provider-registration-mode-mixed');
        }

        $this->assertDefinitionProviderRegistrationAllowed();

        if ($this->definitionProviderBuilder !== null) {
            $context = $this->definitionProviderContext;

            if (!$context instanceof ContainerDefinitionContext) {
                throw new \LogicException('container-definition-provider-context-missing');
            }

            $operationOffset = $admitContribution !== null
                ? \count($this->definitionProviderBuilder->build()->toDescriptorStream())
                : null;

            $provider->define($this->definitionProviderBuilder, $context);

            if ($operationOffset !== null && $admitContribution !== null) {
                if ($this->registrationOperations !== null) {
                    $admitContribution(
                        $this->definitionProviderBuilder->buildCapturedContribution($operationOffset),
                        0,
                    );
                } else {
                    $admitContribution($this->definitionProviderBuilder->build(), $operationOffset);
                }
            }

            return $this;
        }

        $definitions = new ContainerDefinitionBuilder();

        $provider->define(
            $definitions,
            new ContainerDefinitionContext($this->config),
        );

        $definitionSet = $definitions->build();

        if ($admitContribution !== null) {
            $admitContribution($definitionSet, 0);
        }

        if ($definitionSet->isEmpty()) {
            return $this;
        }

        $this->instance(TagRegistry::class, $this->tagRegistry);

        return $this->applyDefinitions($definitionSet);
    }

    /**
     * Registers or replaces a service definition.
     *
     * Later calls for the same id override earlier definitions
     * deterministically.
     */
    public function set(
        string $id,
        mixed $definition,
        bool $shared = true,
    ): self {
        ContainerServiceIdPolicy::assertValid($id);

        if ($this->registrationOperations !== null) {
            $this->registrationOperations[] = [
                'kind' => 'binding',
                'id' => $id,
            ];
        }

        $this->definitions[$id] = $definition;
        $this->definitionShared[$id] = $shared;
        unset($this->instances[$id]);

        return $this;
    }

    /**
     * Alias for `set()` for provider readability.
     */
    public function bind(
        string $id,
        mixed $definition,
        bool $shared = true,
    ): self {
        return $this->set($id, $definition, $shared);
    }

    /**
     * Registers or replaces a shared concrete instance.
     *
     * Later calls for the same id override earlier definitions or instances
     * deterministically.
     */
    public function instance(
        string $id,
        mixed $instance,
    ): self {
        ContainerServiceIdPolicy::assertValid($id);

        if ($this->registrationOperations !== null) {
            $this->registrationOperations[] = [
                'kind' => 'binding',
                'id' => $id,
            ];
        }

        unset($this->definitions[$id], $this->definitionShared[$id]);
        $this->instances[$id] = $instance;

        return $this;
    }

    /**
     * Registers or replaces an imperative source-runtime factory definition.
     *
     * This API is a runtime registration mechanism, not a canonical declarative
     * production service-definition API.
     *
     * Canonical production runtime-graph services MUST be declared through
     * ContainerDefinitionProviderInterface and its closure-free definition model.
     * Runtime factories remain permitted for internal definition application,
     * compiled-container hydration, compile-host wiring, and source-only services.
     *
     * The callable is wrapped into a Closure so runtime resolution never treats
     * callable strings as factories by accident.
     *
     * Runtime factory Closures MUST NOT enter canonical definition sets,
     * descriptor streams, compiled graphs, or generated artifacts.
     *
     * @param callable(Container): mixed $factory
     */
    public function factory(
        string $id,
        callable $factory,
        bool $shared = true,
    ): self {
        return $this->set(
            id: $id,
            definition: static fn (Container $container): mixed => $factory($container),
            shared: $shared,
        );
    }

    /**
     * Registers a tagged service.
     *
     * Tag duplicate handling is intentionally delegated to `TagRegistry`.
     *
     * @param array<string, mixed> $meta
     */
    public function tag(
        string $tag,
        string $serviceId,
        int $priority = 0,
        array $meta = [],
    ): self {
        if ($this->registrationOperations !== null) {
            $this->registrationOperations[] = [
                'kind' => 'tag',
                'tag' => $tag,
                'serviceId' => $serviceId,
            ];
        }

        try {
            $this->tagRegistry->add($tag, $serviceId, $priority, $meta);
        } catch (\Throwable $exception) {
            if ($this->registrationOperations !== null) {
                \array_pop($this->registrationOperations);
            }

            throw $exception;
        }

        return $this;
    }

    /**
     * Applies exactly one complete canonical definition set in semantic
     * operation order.
     *
     * Multiple provider contributions MUST be aggregated through one shared
     * ContainerDefinitionBuilder or ContainerDefinitionSet::merge() before this
     * method is called.
     */
    public function applyDefinitions(
        ContainerDefinitionSet $definitions,
    ): self {
        if ($this->registrationOperations !== null) {
            throw new ContainerException('container-provider-registration-capture-active');
        }

        if ($this->declarativeDefinitionsApplied) {
            throw new ContainerException('container-definition-set-already-applied');
        }

        new ContainerDefinitionApplier()->apply(
            builder: $this,
            definitions: $definitions,
        );

        $this->declarativeDefinitionsApplied = true;

        return $this;
    }

    public function build(): Container
    {
        if ($this->registrationOperations !== null) {
            throw new ContainerException('container-provider-registration-capture-active');
        }

        return new Container(
            definitions: $this->definitions,
            instances: $this->instances,
            config: $this->config,
            definitionShared: $this->definitionShared,
        );
    }

    public function tagRegistry(): TagRegistry
    {
        if ($this->registrationOperations !== null) {
            throw new ContainerException('container-provider-registration-capture-active');
        }

        return $this->tagRegistry;
    }

    public function __clone(): void
    {
        if ($this->registrationOperations !== null) {
            throw new ContainerException('container-provider-registration-capture-active');
        }
    }

    /**
     * Returns known definition and instance ids without exposing definitions,
     * instances, constructor arguments, factories, or reflection data.
     *
     * @return list<string>
     */
    public function serviceIds(): array
    {
        $ids = \array_values(\array_unique([
            ...\array_keys($this->definitions),
            ...\array_keys($this->instances),
        ]));

        \usort(
            $ids,
            static fn (string $left, string $right): int => \strcmp($left, $right),
        );

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return $this->config;
    }

    /**
     * Returns a strict global config root for provider/factory wiring.
     *
     * @return array<string, mixed>
     */
    public function configRoot(string $root): array
    {
        if ($root === '' || \trim($root) !== $root || \preg_match('/\s/u', $root) !== 0) {
            throw new ContainerException('container-config-root-invalid');
        }

        if (!\array_key_exists($root, $this->config)) {
            throw new ContainerException('container-config-root-missing');
        }

        $value = $this->config[$root];

        if (!\is_array($value) || ($value !== [] && \array_is_list($value))) {
            throw new ContainerException('container-config-root-invalid');
        }

        foreach ($value as $key => $_value) {
            if (!\is_string($key)) {
                throw new ContainerException('container-config-root-invalid');
            }
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * Captures only the current provider's declarations and immediate mutations.
     *
     * Required-service declarations are captured independently of the shared
     * builder's deduplicated required-service set.
     *
     * @return array{
     *     definitions: ContainerDefinitionSet,
     *     imperativeOperations: list<array<string, mixed>>
     * }
     */
    private function captureProviderRegistration(
        ServiceProviderInterface $provider,
        int &$operationOffset,
    ): array {
        $this->registrationOperations = [];

        try {
            $requiredServiceIds = [];
            $definitionBuilder = $this->definitionProviderBuilder;

            if ($definitionBuilder === null) {
                $provider->register($this);
            } else {
                $requiredServiceIds = $definitionBuilder->captureRequiredServiceIds(
                    function () use ($provider): void {
                        $provider->register($this);
                    },
                );
            }

            $definitions = $definitionBuilder?->build() ?? ContainerDefinitionSet::empty();
            $operations = $definitions->toDescriptorStream();

            $localDefinitions = ContainerDefinitionSet::fromValidatedState(
                operations: \array_slice($operations, $operationOffset),
                requiredServiceIds: $requiredServiceIds,
            );

            $operationOffset = \count($operations);

            return [
                'definitions' => $localDefinitions,
                'imperativeOperations' => $this->registrationOperations,
            ];
        } finally {
            $this->registrationOperations = null;
        }
    }
}
