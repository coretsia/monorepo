<!--
  Coretsia Framework (Monorepo)

  Project: Coretsia Framework (Monorepo)
  Authors: Vladyslav Mudrichenko and contributors
  Copyright (c) 2026 Vladyslav Mudrichenko

  SPDX-FileCopyrightText: 2026 Vladyslav Mudrichenko
  SPDX-License-Identifier: Apache-2.0

  For contributors list, see git history.
  See LICENSE and NOTICE in the project root for full license information.
-->

# ADR-0030: Canonical Runtime Container Definitions

```yaml
adrVersion: 1
status: pre-accepted
owner: core/foundation
```

## Context

Coretsia needs one deterministic representation of runtime DI wiring that can be produced once and consumed by more than one execution path.

The relevant paths are:

```text
source runtime
Kernel container compilation
artifact-only runtime boot
```

Foundation source runtime and Kernel container compilation MUST consume the same canonical runtime-definition model.

Independent imperative and descriptor-oriented runtime models are forbidden because they would allow the source runtime and compiled runtime to drift in:

- service construction semantics;
- factory semantics;
- alias lifecycle behavior;
- parameter override behavior;
- tag dedupe behavior;
- provider ordering;
- shared and non-shared lifecycle behavior;
- accepted argument value shapes;
- validation and failure semantics.

The canonical model must be available below Kernel so Foundation source providers do not depend on `core/kernel`.

The model must not be moved to `core/contracts`, because it is not a technology-neutral port suitable for `core/contracts`. It is coupled to Foundation DI semantics, including `ContainerBuilder`, service-definition lifecycle, tag registration, collision behavior, and source-runtime application.

The model must also remain distinct from the Kernel-owned `container@1` artifact schema.

The relevant live policies are owned by:

```text
docs/ssot/runtime-container-definitions.md
docs/ssot/di-tags-and-middleware-ordering.md
docs/ssot/compiled-container.md
```

The first document owns the canonical Foundation in-memory definition model.

The DI tags SSoT continues to own Foundation runtime tag discovery, first-wins tag dedupe, discovery ordering, definition lifecycle, and related consumer obligations.

The compiled-container SSoT continues to own the Kernel `container@1` payload and artifact-only boot semantics.

## Decision

### Decision 1: `core/foundation` owns the canonical model

Coretsia defines a Foundation-owned declarative runtime container-definition model under:

```text
packages/core/foundation/src/Container/Definition/
```

The canonical public model consists of:

```text
Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface
Coretsia\Foundation\Container\Definition\ContainerDefinitionContext
Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder
Coretsia\Foundation\Container\Definition\ContainerDefinitionSet
Coretsia\Foundation\Container\Definition\ContainerDefinitionKind
Coretsia\Foundation\Container\Definition\ContainerServiceDefinition
Coretsia\Foundation\Container\Definition\ContainerValueReference
```

The source-runtime adapter is:

```text
Coretsia\Foundation\Container\Definition\ContainerDefinitionApplier
```

The model is Foundation-owned because it describes Foundation runtime DI behavior.

It is not owned by `core/contracts`.

It is not owned by `core/kernel`.

### Decision 2: The model is canonical in-memory source data, not an artifact schema

`ContainerDefinitionSet` is the canonical immutable in-memory result of one or more declarative provider contributions.

It is not:

- an artifact envelope;
- a `container@1` payload;
- a generated PHP artifact;
- a serialized runtime container;
- a runtime service graph instance;
- a stable promise that every exported descriptor field is itself an artifact field.

The active source-runtime flow is:

```text
ContainerDefinitionProviderInterface
  -> ContainerDefinitionBuilder
  -> ContainerDefinitionSet
  -> ContainerDefinitionApplier
  -> ContainerBuilder
  -> Container
```

The active production artifact-compilation flow is:

```text
ModuleResolution + compiled Phase-B config + authoritative application root
  -> RuntimeContainerGraphCompiler
      -> ContainerProviderPlanResolver
      -> enabled module provider define() contributions
      -> selected-target application provider define() contributions
      -> ordered ContainerDefinitionSet values
      -> ContainerDefinitionSet::merge(...)
      -> ContainerCompiler
      -> DefinitionGraph
      -> ContainerGraphCompletenessValidator
  -> container@1 artifact
```

Production artifact compilation and cache verification consume provider-produced canonical definitions through `RuntimeContainerGraphCompiler`.

`ContainerDefinitionSet::toDescriptorStream()` remains an internal adapter between the canonical Foundation model and the low-level Kernel normalizer. It is not a raw production caller input.

Artifact-only runtime boot consumes the compiled artifact.

Artifact-only runtime boot does not read application provider declarations or execute definition providers as a production fallback.

### Decision 3: Use a closure-free definition-provider SPI

The canonical provider SPI is:

```php
interface ContainerDefinitionProviderInterface
{
    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void;
}
```

A definition provider must be deterministic for the same provider state and already-compiled config snapshot.

A definition provider must not:

- return closures;
- return runtime objects;
- read filesystem sources;
- read environment sources;
- read generated artifacts;
- resolve services;
- start runtime lifecycle;
- instantiate runtime services;
- emit stdout or stderr.

The closure prohibition applies to:

- provider output;
- canonical definition operations;
- canonical value references;
- descriptor streams;
- compiler input derived from those streams.

It does not prohibit a runtime service from producing an execution closure during normal runtime behavior.

Worker runtime factories and services may create execution callbacks during runtime service construction or execution, after canonical definition production has completed.

Examples include:

```text
PcntlWorkerProcessDriver child bootstrap callback
package-internal task-work run callback
```

They must never be embedded into provider output, canonical definition operations, canonical definition values, descriptor streams, compiled graphs, generated artifacts, or fingerprint input.

Source-mode orchestration consumes provider-owned definitions through the declarative SPI.

Any compilation orchestration that selects provider-produced definition sets must invoke the same provider `define()` implementation.

Foundation, Kernel, and Worker source-runtime wiring use provider-owned definitions through that SPI.

Providers that do not implement the declarative SPI remain imperative and are outside this decision.

### Decision 4: Limit provider context to compiled Phase-B config

`ContainerDefinitionContext` contains only an already-compiled Phase-B config snapshot.

It must not expose:

- `BootstrapConfig`;
- env repositories;
- filesystem paths;
- source config locations;
- generated artifacts;
- a container instance;
- runtime services.

`RuntimePathContext` and `RuntimeDiagnosticsInput` are not part of `ContainerDefinitionContext`. Neither the authoritative runtime environment nor the loaded-generation state may be supplied as an additional definition-production input.

Absolute application or artifact roots must not be passed through definition context config roots, parameters, literal values, provider state, or descriptor fields.

They are supplied separately as runtime seeds by source-mode or artifact-mode boot orchestration.

`configRoot()` provides fail-closed access to a string-keyed config-root map.

The context validates the shape of the supplied snapshot. The orchestration layer remains responsible for supplying an actual Phase-B compiled config snapshot.

### Decision 5: Use an ordered operation stream

The canonical operation kinds are:

```text
service.class
service.factory.class-method
service.factory.service-method
alias
parameter
tag
```

Operation order is semantic and must be preserved exactly.

The model must not globally sort service, alias, parameter, or tag operations before applying collision and dedupe behavior.

The selected semantics are:

- later service definition wins for the same service id;
- later alias definition wins for the same alias id;
- later parameter definition wins for the same parameter name;
- first tag registration wins for the same `(tag, serviceId)` pair;
- source-registration provider order remains caller-supplied and significant;
- compile-time provider order remains orchestration-supplied and significant;
- neither order may be inferred by sorting provider FQCNs.

`requiredServiceIds()` is not part of operation ordering. It is exported as a deduplicated `strcmp`-sorted set.

### Decision 6: Use deterministic values and typed references

Definition arguments, parameters, and tag metadata may contain only bounded deterministic scalar/list/map data accepted by the Foundation definition policy.

The model rejects:

- floats;
- closures;
- arbitrary objects;
- callable objects;
- resources;
- reflection objects;
- invalid UTF-8 strings;
- source snippets;
- absolute paths;
- env references;
- sensitive-looking raw values.

Runtime argument references use the typed Foundation value object:

```text
ContainerValueReference::service(...)
ContainerValueReference::parameter(...)
ContainerValueReference::class(...)
```

Their canonical exported shapes are:

```php
['id' => '<service-id>', 'type' => 'service']
['name' => '<parameter-name>', 'type' => 'parameter']
['class' => '<class-name>', 'type' => 'class']
```

Callable-shaped string lists remain ordinary deterministic list data. The declarative model never executes such lists as PHP callables.

### Decision 7: Preserve Foundation lifecycle and collision semantics

Service definitions are shared by default:

```text
shared = true
```

A service definition may explicitly use:

```text
shared = false
```

The source adapter must preserve the selected lifecycle when registering the runtime factory through `ContainerBuilder`.

Aliases are non-shared delegation wrappers.

An alias must not add an independent cache that changes the lifecycle of its target service.

Therefore:

- an alias to a shared target resolves the shared target instance;
- an alias to a non-shared target preserves repeated target resolution;
- alias registration does not make a non-shared target shared.

Tag registration continues to delegate to `TagRegistry`, where first registration wins for the same `(tag, serviceId)` pair.

### Decision 8: Aggregate declarative providers before one source application

`ContainerBuilder` exposes:

```php
public function register(
    ServiceProviderInterface ...$providers,
): self;

public function registerProviders(
    iterable $providers,
): self;

public function applyDefinitions(
    ContainerDefinitionSet $definitions,
): self;
```

A declarative provider-registration batch must contain only providers that implement:

```text
ContainerDefinitionProviderInterface
```

An imperative-only batch must contain only providers that do not implement that SPI.

A mixed declarative and imperative batch is rejected before any provider executes because deferred declarative application cannot preserve caller order relative to immediate imperative mutations.

For one declarative batch, `ContainerBuilder` must:

1. preserve the exact caller-supplied provider order;
2. create one shared `ContainerDefinitionBuilder`;
3. create one shared `ContainerDefinitionContext`;
4. invoke every provider through its normal `ServiceProviderInterface::register()` entrypoint;
5. let each declarative provider contribute through `registerDefinitionProvider($this)`;
6. invoke every provider `define()` against the same shared builder and context;
7. call `build()` exactly once;
8. call `applyDefinitions()` exactly once.

The selected source flow is:

```text
provider 1 register() -> define()
provider 2 register() -> define()
provider 3 register() -> define()
  -> one shared ContainerDefinitionBuilder
  -> one ContainerDefinitionSet
  -> one ContainerBuilder::applyDefinitions(...)
```

The following flow is forbidden:

```text
provider 1 -> build -> apply
provider 2 -> build -> apply
provider 3 -> build -> apply
```

A standalone declarative provider may apply one complete definition set when no declarative set has already been applied.

A second standalone or batched declarative application on the same `ContainerBuilder` must fail before provider execution or compile-host registration mutates the builder.

`ContainerDefinitionSet::merge(...)` remains available when orchestration already owns separate immutable sets, but source provider registration should normally contribute through one shared builder.

### Decision 9: Keep source-container factory closures inside the source adapter

`ContainerDefinitionApplier` may create source-container factory closures internally when adapting class and factory definitions to `ContainerBuilder::factory(...)`.

Those adapter-created closures are source-runtime implementation details.

They must never enter:

- `ContainerServiceDefinition`;
- `ContainerDefinitionSet`;
- descriptor streams;
- Kernel compiled graphs;
- generated artifacts.

Runtime factories and services may separately create execution callbacks during runtime service construction or execution, after canonical definition production has completed.

Such callbacks are outside the canonical definition model and are subject to the same non-serialization boundary.

### Decision 10: Use safe deterministic definition failures

Invalid declarative definitions use:

```text
Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException
```

The stable error code and public message token are:

```text
CORETSIA_CONTAINER_DEFINITION_INVALID
container-definition-invalid
```

The bounded reasons are:

```text
definition-invalid
reference-invalid
provider-invalid
required-service-invalid
```

Public definition-validation diagnostics must not contain raw service ids, class names, method names, argument values, config values, filesystem paths, source snippets, env values, secrets, or previous throwable messages.

Runtime source-adapter failures use safe `ContainerException` reason tokens and may retain the causal throwable through `previous` without embedding its message in the public reason token.

### Decision 11: Use canonical provider definitions as production artifact input

The canonical definition model and source adapter remain active for source-runtime wiring.

Foundation, Kernel, Routing, Worker, and target-local application composition use provider-owned canonical definitions.

Production artifact compilation and cache verification consume the same provider-produced canonical definitions through:

```text
RuntimeContainerGraphCompiler
```

`ArtifactCompiler` and `CacheVerifier` accept one `ModuleResolution` snapshot and propagate the authoritative `BootstrapConfig::applicationRoot()` to `RuntimeContainerGraphCompiler`. They MUST NOT accept a raw descriptor iterable.

For each production compilation or verification operation, `RuntimeContainerGraphCompiler`:

1. receives the already-compiled Phase-B configuration snapshot;
2. receives the authoritative application root;
3. resolves one ordered `ContainerProviderPlan` from the supplied `ModuleResolution` and application root;
4. instantiates each planned provider only at its ordered collection step;
5. invokes the same provider `define()` implementation used by source mode;
6. builds one immutable definition set per provider;
7. validates each application-owned definition contribution through the existing `ContainerGraphCompletenessValidator` before merging;
8. merges all provider definition sets in exact plan order;
9. delegates low-level deterministic normalization to `ContainerCompiler`;
10. validates final graph completeness.

Enabled module providers retain their canonical module ordering. Selected-target application providers form the terminal provider group and retain their exact application declaration order.

`ContainerProviderPlan` remains the only provider-plan representation. Application provider entries do not introduce module identities or alter `ModulePlan`.

Source-host composition and artifact compilation consume the same selected-target provider plan and the same canonical provider `define()` contributions. Definition-only source-host providers use the existing Kernel source-definition adapter.

`ArtifactCompiler`, `CacheVerifier`, and configuration hashing use the same canonical graph-production path.

Production artifact generation and artifact-only runtime boot remain governed by the compiled-container contracts.

Artifact-only runtime boot MUST NOT read `apps/providers.php`, instantiate application providers, or execute declarative providers as a fallback when the compiled container artifact is missing or invalid.

No new Composer dependency, application provider registry, or graph compilation mechanism is required.

### Decision 12: Foundation, Kernel, and Worker providers own their runtime definitions

The following providers MUST use their `define()` methods as their only runtime wiring sources:

```text
Coretsia\Foundation\Provider\FoundationServiceProvider
Coretsia\Kernel\Provider\KernelServiceProvider
Coretsia\Platform\Worker\Provider\WorkerServiceProvider
```

Their `register()` methods must not maintain parallel imperative copies of definitions contributed by `define()`.

Source registration delegates through:

```php
$builder->registerDefinitionProvider($this);
```

No parallel descriptor-provider classes may duplicate these provider contributions.

The following duplicate sources are forbidden:

```text
FoundationContainerDescriptorProvider
KernelContainerDescriptorProvider
WorkerContainerDescriptorProvider
```

#### Foundation contribution

`FoundationServiceProvider::define()` remains the canonical source for Foundation runtime services, aliases, parameters, and runtime tags defined by this ADR.

#### Kernel contribution

`KernelServiceProvider::define()` remains the canonical source for:

```text
RuntimeDriverResolver
HookInvoker
KernelRuntime
KernelRuntimeInterface alias
```

Kernel compile-host services remain outside this runtime contribution.

#### Worker contribution

`WorkerServiceProvider::define()` is the canonical source for Worker runtime orchestration definitions, including:

```text
WorkerServiceFactory
WorkerPoolSpec
WorkerRuntimeEntrypointGuard
WorkerTaskSourceResolver
WorkerTaskSourceInterface
ApplicationWorker
Worker process/control/guardian services
Worker commands and cli.command tags
```

The Worker contribution declares runtime requirements including `TagRegistry`, `WorkerTaskSourceResolver`, and `WorkerTaskSourceInterface` in addition to the existing Worker pool, process-driver, supervisor, and control boundaries.

Task-source implementations are external runtime contributions discovered by the reserved `worker.task_source` tag. The Worker provider does not contribute a built-in source.

Graph definition and compilation MUST NOT require a concrete task-source implementation to be installed. `WorkerTaskSourceInterface` is resolved lazily at child runtime through `WorkerTaskSourceResolver` after `WorkerPoolSpec` and the Worker runtime-entrypoint guard are available.

This preserves the closure-free canonical definition model: real task execution enters the runtime only after `WorkerTaskSourceInterface::receive()` returns a `WorkerTaskInterface`; no task callback, queue payload, HTTP request, or transport object enters canonical provider definitions or generated artifacts.

`WorkerProcessDriverResolverInterface` and `WorkerSupervisorInterface` remain deferred runtime lookup boundaries. Worker control and process-guardian ownership remain unchanged by the task-source SPI.

### Decision 13: Kernel compile-host wiring and runtime seeds remain outside the runtime definition graph

Kernel service-provider wiring is divided into two categories.

`KernelServiceProvider::register()` may register source-host services needed to perform bootstrap, configuration compilation, module planning, artifact compilation, fingerprinting, cache verification, artifact IO, and container compilation.

The compile-host execution path uses the following registered services and associated compile-time components or per-operation values:

```text
Bootstrap Phase A services
dotenv loaders
Composer metadata readers
ModuleResolutionOrchestrator
ModuleSelectionFactory
PresetNamespaceResolver
CanonicalPresetSource
CustomPresetSource
ModuleSelection
ResolvedModuleOverrides
ModuleGraphResolver
ModulePlanResolver
ContainerProviderPlanResolver
ConfigKernel
artifact builders
ArtifactCompiler
fingerprint calculators and explainers
CacheVerifier
artifact readers and writers
ContainerCompiler
```

The existing registered Kernel compile-host service inventory remains owned by `KernelServiceProvider::register()`. This registration requirement applies to actual source-host services registered by Kernel; it does not require every identity protected by the compiled-runtime definition policy to be registered as a source-host service.

`ArtifactRuntimeInputResolver` is a protected pre-runtime-only facade identity included in the canonical forbidden compile-host runtime-definition policy.

The resolver:

- is a public stateless Kernel facade;
- is constructed explicitly outside container registration;
- is not registered through `KernelServiceProvider::register()` or contributed through `KernelServiceProvider::define()`;
- is protected from application-owned compiled runtime definitions independently of source-host service registration;
- exposes `resolve(BootstrapInput $input): ArtifactRuntimeInput`;
- reuses the existing Bootstrap Phase A resolution and canonical `ArtifactPathResolver`;
- does not participate in runtime provider planning, definition collection, compiled runtime definitions, or runtime seeds;
- does not inspect artifacts, select generations, or hydrate a runtime container.

The exact configured artifact-location resolution policy remains owned by `docs/ssot/artifacts-and-fingerprint.md` and `docs/adr/ADR-0023-kernel-bootstrap-phase-a.md`.

`KernelOpsHostSeedConfigLoader` is constructed locally by `KernelOpsHostBooter` and reused locally by `ArtifactRuntimeInputResolver` for configured pre-runtime input resolution. It remains excluded from runtime definitions and runtime seeds. This reuse does not introduce a DI registration or additional runtime service.

`KernelServiceProvider::register()` and Kernel source-host orchestration may also register source-host factories for:

```text
RuntimePathContext
RuntimeDiagnosticsInput
```

These factories consume an already-resolved `BootstrapConfig`. The path-context factory constructs `RuntimePathContext`; the diagnostics factory constructs immutable `RuntimeDiagnosticsInput` with the frozen `BootstrapConfig::appEnv()` and loaded-generation state `false`. Neither factory executes Bootstrap Phase A or inspects artifacts for diagnostics.

These factories are source-host wiring, not Kernel runtime definition contributions. Kernel Ops host orchestration reserves both ids as host-owned wiring and rejects runtime participation tags targeting them.

`RuntimePathContext`:

- may contain normalized absolute runtime paths;
- is not a Bootstrap Phase A result;
- is not part of `ContainerDefinitionContext`;
- must not be represented as a literal, parameter, or runtime-object definition value;
- must not serialize its runtime object or path values into descriptors or generated artifact payload values;
- must not contribute its runtime path values to fingerprint input;
- must not be contributed as a service definition by `KernelServiceProvider::define()`;
- must not be resolved from `BootstrapConfig` by Worker definitions.

`RuntimeDiagnosticsInput` follows the same external runtime-seed boundary:

- it is immutable and carries only the authoritative environment and loaded-generation state;
- it is not part of `ContainerDefinitionContext`;
- it MUST NOT be defined or replaced by a runtime provider;
- its instance MUST NOT enter definition values, descriptors, artifact payloads, or fingerprint input;
- runtime diagnostics properties MUST NOT be exported from the seed into definition values, descriptors, artifact payloads, or fingerprint input;
- the loaded-generation state MUST NOT participate in artifact payloads or fingerprint input.

The authoritative `appEnv` is supplied independently by `BootstrapConfig::appEnv()` during artifact construction and fingerprint input construction. It MUST participate in `config@1` payload metadata and `bootstrap.appEnv` fingerprint input as defined by `docs/ssot/artifacts-and-fingerprint.md`. This compile-host metadata is not derived from `RuntimeDiagnosticsInput`.

The canonical external runtime-seed service-id allowlist is:

```text
Coretsia\Foundation\Container\Container
Psr\Container\ContainerInterface
Coretsia\Foundation\Tag\TagRegistry
Coretsia\Contracts\Config\ConfigRepositoryInterface
Coretsia\Kernel\Module\ModulePlan
Coretsia\Kernel\Runtime\RuntimePathContext
Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput
```

The first three ids are container-owned support ids. The remaining four ids constitute the exact entrypoint-owned runtime seed set. Providers may use external runtime seed ids in required-service declarations and canonical service argument references. They MUST NOT define or shadow those ids, use them as alias targets, service-method factory services, or tagged services.

A provider consuming `RuntimeDiagnosticsInput` declares `requireService(RuntimeDiagnosticsInput::class)` and passes `ContainerValueReference::service(RuntimeDiagnosticsInput::class)` as the canonical service argument reference. Definition production does not resolve the input.

Artifact representation of external runtime-seed service ids remains owned by the compiled-container SSoT.

Source mode constructs the path context and diagnostics input from already-resolved Phase A values. Artifact mode constructs the path context from explicit `ArtifactRuntimeInput` and the diagnostics input from validated `config@1` payload metadata and successfully loaded-generation state supplied by Kernel boot. Artifact mode does not resolve `BootstrapConfig`, invoke the source-host factories, or rediscover generations.

The complete Worker runtime graph consumes `RuntimePathContext` as an external runtime seed and must not depend on `BootstrapConfig`.

`KernelServiceProvider::define()` must not contribute compile-host services or either source-host runtime seed factory to the canonical runtime definition graph.

The explicit law is:

```text
Kernel compile-host services are not part of the compiled runtime
container definition graph.
```

Only Kernel runtime services belong in the Kernel provider contribution.

Compile-host services may produce or validate runtime artifacts, but they are not runtime graph definitions and must not appear as runtime service or alias bindings, required services, service references, factory-service targets, tagged services, or constructed service classes in the compiled graph.

`ModuleResolutionOrchestrator` owns the compile-host selection/discovery operation; `ModulePlanResolver` is a pure Phase B coordinator requiring an already built `ModuleSelection` and `ModuleManifest`. All preset sources, namespace resolution, module-override state, selection factory, graph resolver, and orchestrator are excluded from runtime definitions. The validated artifact hydrates only `ModulePlan` as the immutable module-graph runtime seed.

### Decision 14: Compile-time provider planning consumes one ModuleResolution and authoritative application root

Kernel compile-time provider planning uses:

```text
Coretsia\Kernel\Module\ModuleResolution
Coretsia\Kernel\Container\Provider\ContainerProviderPlanResolver
Coretsia\Kernel\Container\Provider\ContainerProviderPlan
```

`ModuleResolution` contains the installed `ModuleManifest` and resolved `ModulePlan` produced by one module-resolution run.

The canonical provider-planning entrypoint is:

```php
public function resolve(
    ModuleResolution $resolution,
    string $applicationRoot,
): ContainerProviderPlan
```

The application-root argument is mandatory and MUST be supplied explicitly by the owning compile-time operation. It MUST NOT have a compatibility default or be inferred through an independent root-discovery mechanism.

`ContainerProviderPlanResolver` MUST consume the supplied `ModuleResolution` directly.

The selected application target is obtained exclusively from the `ModulePlan` belonging to that resolution.

Application-owned provider declarations are read exclusively from:

```text
<applicationRoot>/apps/providers.php
```

The declaration is a plain associative PHP array keyed by canonical `AppTarget` values. Every declared target contains an ordered list of application-owned `ContainerDefinitionProviderInterface` class names.

The declaration is independent of Composer provider metadata, Bootstrap Phase A configuration roots, and Phase-B configuration roots.

The declaration file and its `apps/` directory MAY be absent. An omitted target or an empty provider list contributes no application providers and MUST NOT disable the target. An existing invalid, unreadable, or inadmissible declaration path MUST fail closed.

The complete declaration shape is validated before selected-target provider class admission. Every target key and provider-list shape MUST be valid. Provider class names belonging exclusively to unselected targets MUST NOT be autoloaded or semantically admitted.

Selected application provider classes MUST satisfy the canonical provider admission requirements:

- safe fully qualified class-name shape and length;
- class existence;
- exact reflected class identity;
- class instantiability;
- no required constructor arguments;
- implementation of `ContainerDefinitionProviderInterface`.

Composer autoloading provides class loading for explicitly declared selected providers. It does not establish provider admission or provider discovery.

The provider plan order is:

```text
ModulePlan::topologicalOrder()
    -> ModuleDescriptor::metadata()['providers'] declaration order
    -> selected-target apps/providers.php declaration order
```

Application-owned providers form one terminal ordering group after all enabled module providers.

Application-owned plan entries use:

```text
moduleId = null
moduleOrder = count(ModulePlan::topologicalOrder())
providerOrder = zero-based index in the selected target declaration
```

Application `providerOrder` values MUST be contiguous and MUST preserve the exact declared order.

`moduleId = null` is reserved exclusively for application-owned provider entries. Module-owned entries retain their existing module identity and ordering.

Provider identity uniqueness is validated case-insensitively across the complete selected module and application provider plan. The same provider class MAY be declared independently for different application targets because each plan admits only its selected target's provider list.

The provider plan stores class names and ordering metadata only. It never stores provider instances or definition operations.

Application providers are distinct from runtime modules. They MUST NOT introduce:

- synthetic module identities;
- `ModuleManifest` or `ModulePlan` provider metadata;
- module prerequisites or dependency edges;
- application-specific required-module declarations;
- installation requirements or Composer root requirements;
- secondary provider registries or runtime provider discovery.

Application-owned providers MAY act as application composition roots. A composition root may contribute multiple services, aliases, parameters, tags, and required-service references.

Related declarative definition contributions MAY be delegated to ordinary application-owned PHP classes through the existing `ContainerDefinitionBuilder` and `ContainerDefinitionContext`.

Delegated contribution classes do not require independent provider-plan registration unless they are independently declared as providers. Nested provider registration and nested provider execution are forbidden.

The canonical runtime graph compilation entrypoint is:

```php
public function compile(
    ModuleResolution $moduleResolution,
    array $compiledConfig,
    string $applicationRoot,
): DefinitionGraph
```

The application-root argument is mandatory. Applications without an application provider declaration use the same planning and compilation entrypoints, producing the existing module-only provider plan.

For one production graph compilation, `RuntimeContainerGraphCompiler` MUST:

1. consume the caller-supplied `ModuleResolution`;
2. consume the already-validated compiled Phase-B configuration;
3. resolve one `ContainerProviderPlan` using the authoritative application root;
4. create one `ContainerDefinitionContext`;
5. process provider classes in exact plan order;
6. instantiate no provider before its ordered collection step;
7. invoke the same `define()` implementations used by source mode;
8. create one `ContainerDefinitionBuilder` and one immutable `ContainerDefinitionSet` per provider;
9. validate application-owned contributions before adding their sets to the ordered merge;
10. merge all provider sets in exact plan order through `ContainerDefinitionSet::merge(...)`;
11. delegate the merged set to `ContainerCompiler`;
12. validate the resulting graph through `ContainerGraphCompletenessValidator`.

The per-provider sets are an orchestration detail. They MUST NOT be applied independently or reordered before merge.

Kernel source-host composition uses the same target-local provider plan. Definition-only providers are adapted through the existing `KernelOpsSourceDefinitionProviderAdapter`; no independent source-host provider discovery or registration mechanism is introduced.

`ModuleResolution` and `ContainerProviderPlan` remain Kernel compile-time values. They are not canonical definition operations, runtime services, runtime seeds, generated artifact payloads, or fingerprint inputs.

Provider planning and provider definition collection remain separate stages. Production artifact compilation connects them through the existing `RuntimeContainerGraphCompiler`.

The resolver MUST NOT:

- read Composer installed metadata independently;
- invoke `ManifestReaderInterface::read()`;
- rerun module graph resolution;
- add provider class lists to `ModulePlan`;
- infer provider order from FQCN sorting;
- create provider instances;
- invoke provider `define()` methods;
- introduce a separate application provider registry;
- introduce an independent application configuration loader;
- introduce another graph compilation mechanism.

## Consequences

### Positive consequences

- Source runtime wiring and production artifact compilation use the same provider-owned canonical semantic model.
- Foundation, Kernel, and Worker runtime wiring each use one provider-owned canonical semantic source; parallel imperative and declarative runtime graphs are forbidden.
- Existing Foundation, Kernel, and Worker service providers are the canonical definition providers.
- Kernel compile-host wiring remains explicitly separated from runtime graph wiring.
- Foundation remains independent from Kernel.
- `core/contracts` remains free from Foundation-specific DI semantics.
- Provider order and operation order remain explicit and testable.
- Source and compiled paths can share service, factory, alias, parameter, tag, and lifecycle semantics.
- Source-container factory closures remain isolated to the Foundation adapter, while runtime execution callbacks remain runtime construction or execution behavior outside the canonical definition model.
- Definition sets can be revalidated independently of their producer.
- Exact typed references replace ambiguous strings or runtime object references.
- Deterministic limits make hostile or accidental oversized definition state fail closed.
- Kernel production compilation consumes Foundation-owned canonical definition sets without Foundation depending on Kernel.
- Target-local application composition extends the canonical provider plan without becoming runtime module selection or installation planning.
- Application composition roots can delegate declarative definition contributions to ordinary application-owned classes without introducing nested provider execution.
- Source-host composition and production artifact compilation consume the same target-local provider plan and provider definition contributions.
- Configured artifact runtime input resolution remains a separate pre-runtime operation outside provider composition and compiled runtime definitions.

### Trade-offs

- Declarative providers are more constrained than imperative runtime providers.
- Definition strings and map keys use a deliberately narrow safety policy.
- Factory class-method definitions require a public non-abstract static method to exist at definition time.
- Service-method factory existence and compatibility cannot be fully validated until final graph or runtime resolution.
- All provider contributions must be collected before one source application.
- The source adapter does not validate final required-service completeness; production graph compilation performs that validation after all provider sets are merged.
- Factories that resolve services through `ContainerInterface` must keep matching `requireService()` declarations synchronized with their lookup behavior.
- `KernelServiceProvider::register()` owns registration of the existing source-host compile-host service inventory and delegates the Kernel runtime contribution; protected pre-runtime facade identities do not imply additional source-host service registration.
- Declarative and imperative-only providers cannot be mixed in one registration batch.
- Every provider selected by production module composition must satisfy the declarative provider SPI and final graph-completeness contract.

### Operational consequences

Source-mode orchestration should register the declarative Foundation, Kernel, and Worker providers in one batch:

```php
$builder->register(
    new FoundationServiceProvider(),
    new KernelServiceProvider(),
    new WorkerServiceProvider(),
);
```

`ContainerBuilder` owns creation of the shared definition builder and definition context for that batch.

In source registration, provider order remains caller-supplied and significant.

When target-aware compile-time composition invokes provider planning, provider order is supplied by `ContainerProviderPlan` and is significant: enabled module providers retain their canonical ordering, followed by selected-target application providers in their exact declaration order.

Foundation, Kernel, and Worker contributions are built into one complete definition set and applied once.

Kernel compile-host factories are registered by `KernelServiceProvider::register()` but do not enter the canonical runtime descriptor stream.

Compilation orchestration that selects provider-produced definitions MUST consume the same `define()` contributions used by source mode.

The active boundary is:

- Worker source mode consumes the Worker provider contribution;
- production artifact compilation resolves and consumes the Worker provider contribution when `WorkerServiceProvider` is declared by an enabled module;
- provider-plan resolution orders provider classes but does not instantiate them;
- `RuntimeContainerGraphCompiler` instantiates and invokes providers only during ordered definition collection;
- provider sets are merged before graph compilation;
- incomplete Worker graphs fail before artifact write or expected-artifact comparison;
- artifact-only boot does not execute Worker providers as a fallback;
- documentation and tests distinguish compile-time provider execution from artifact-only runtime boot.

Artifact-only runtime boot must consume the compiled artifact and must not run definition providers as a fallback.

## Rejected Alternatives

### Alternative 1: Put the model in `core/contracts`

Rejected.

The model is coupled to Foundation container APIs, collision semantics, lifecycle semantics, tag behavior, and source-runtime application.

It is not a technology-neutral port.

### Alternative 2: Put the model in `core/kernel`

Rejected.

Foundation source providers would need to depend upward on Kernel merely to describe Foundation DI wiring.

That would invert package boundaries.

### Alternative 3: Keep independent source and compile definition models

Rejected.

Independent models would allow source/runtime drift in lifecycle, alias, parameter, tag, ordering, value, and validation semantics.

### Alternative 4: Store closures or raw PHP callables in the canonical model

Rejected.

Runtime callables are not stable deterministic schema data and cannot safely cross into compiled graphs or artifacts.

The selected design represents factories through class/service identity, method names, typed references, and deterministic argument data.

### Alternative 5: Apply one definition set per provider

Rejected.

Per-provider application would make parameter-reference resolution depend on grouping and application timing.

The selected design aggregates all contributions before one source application.

### Alternative 6: Globally sort operations before application

Rejected.

Operation order carries provider order, later-binding behavior, and first-tag-registration behavior.

Sorting would change semantics rather than merely canonicalize representation.

### Alternative 7: Keep raw descriptor input as the production artifact API

Rejected.

A raw descriptor argument makes the production caller responsible for manually assembling container topology and allows artifact compilation to diverge from enabled module providers.

The selected design resolves enabled declarative providers from one `ModuleResolution`, collects their canonical definitions in plan order, merges them, and delegates descriptor normalization to the private low-level compiler boundary.

## Validation and Testing Expectations

This decision should be locked by tests covering:

- runtime objects, closures, resources, and floats are rejected;
- malformed and raw reference maps are rejected at the correct boundary;
- identical definitions produce identical descriptor streams;
- nested deterministic maps are `strcmp`-sorted;
- operation order is preserved;
- Composer-declared provider order is preserved;
- provider order is not derived from FQCN sorting;
- module order equals `ModulePlan::topologicalOrder()`;
- provider planning consumes the same manifest/plan resolution snapshot;
- provider-plan resolution creates no provider instances;
- duplicate provider classes fail deterministically;
- classes that do not implement `ContainerDefinitionProviderInterface` fail deterministically;
- required service ids are deduplicated and `strcmp`-sorted;
- later service, alias, and parameter definitions win;
- first duplicate tag registration wins;
- shared definitions are cached;
- non-shared definitions are resolved repeatedly;
- aliases preserve target lifecycle;
- class-method factories require public non-abstract static methods;
- service-method factories require public non-static runtime methods;
- one complete definition set may be applied only once;
- missing factory services and nested resolution failures remain distinguishable;
- Worker provider output contains no closure values;
- Worker `register()` delegates the same contribution produced by `define()`;
- Worker required-service declarations cover the deferred supervisor interface, live control client interface, task-source resolver, selected task-source interface, and canonical tag registry;
- Worker provider definitions contain only canonical lifecycle services and no duplicate control-server abstractions;
- Worker process drivers are resolved through the exact package-owned `WorkerProcessDriverResolverInterface` mapping, and only the selected concrete driver is constructed;
- `WorkerHealthCommand` is defined and tagged as a canonical CLI command;
- `WorkerSupervisorInterface` remains unresolved until after runtime entrypoint validation;
- only the selected matching task source is resolved;
- `RuntimePathContext::class` remains present as a required runtime service id;
- `RuntimeDiagnosticsInput::class` is accepted as an external required service id and service argument reference without entering canonical definitions;
- the exact entrypoint-owned runtime seed set preserves source-host and artifact-only hydration ownership;
- source-host diagnostics construction and host-owned tag protection do not leak into the compiled runtime graph;
- the runtime context object and its path values never become definition values, generated artifact payload values, or fingerprint input;
- production artifact compilation consumes complete provider-produced definition sets through `RuntimeContainerGraphCompiler`;
- cache verification uses the same graph-production path as artifact compilation;
- incomplete graphs fail before artifact write or expected-artifact comparison;
- runtime-seed overrides and compile-host leakage fail deterministically;
- Worker definitions do not depend on `BootstrapConfig`;
- definition-validation diagnostics do not leak raw definition data;
- application provider declarations are loaded exclusively from the authoritative application root;
- an absent declaration and an omitted target preserve module-only composition;
- invalid declaration paths fail closed;
- complete declaration shape validation precedes selected-target provider class admission;
- unselected provider classes are not autoloaded;
- selected provider classes satisfy exact reflection, instantiability, constructor, and SPI requirements;
- application provider declaration order is preserved after all enabled module providers;
- provider identities are unique across the complete selected module and application provider plan;
- one provider class may be shared between independent target declarations;
- application provider planning creates no provider instances;
- source-host and compiled application provider contributions produce equivalent canonical graph semantics;
- application contribution ownership validation precedes definition-set merging and source definition application;
- application contribution admission rejects protected alias targets, service-method factory service identities, nested service argument references, and protected required-service declarations before source definition application while preserving canonical runtime-seed references;
- protected pre-runtime facade identities remain excluded from application-owned runtime definitions without requiring source-host registration;
- configured artifact runtime input resolution does not create runtime definitions or runtime seeds;
- artifact-only runtime boot does not evaluate apps/providers.php or execute source providers.

The required canonical-model test files are:

```text
packages/core/foundation/tests/Contract/ContainerDefinitionSetRejectsRuntimeValuesContractTest.php
packages/core/foundation/tests/Contract/ContainerDefinitionSetIsDeterministicContractTest.php
packages/core/foundation/tests/Integration/ContainerDefinitionApplierPreservesLaterBindingTest.php
packages/core/foundation/tests/Integration/ContainerDefinitionApplierPreservesTagFirstWinsTest.php
packages/core/foundation/tests/Integration/ContainerDefinitionApplierPreservesSharedLifecycleTest.php
```

The required provider-integration test files are:

```text
packages/core/foundation/tests/Integration/FoundationProviderSourceDefinitionsParityTest.php
packages/core/kernel/tests/Integration/KernelProviderSourceDefinitionsParityTest.php
packages/core/kernel/tests/Integration/ApplicationProviderSourceCompiledParityTest.php
packages/platform/worker/tests/Contract/WorkerProviderDefinitionsContainNoClosuresContractTest.php
packages/platform/worker/tests/Integration/WorkerProviderSourceDefinitionsParityTest.php
packages/core/kernel/tests/Contract/KernelCompileHostServicesAreNotRuntimeDefinitionsContractTest.php
```

The required module-resolution and provider-plan test files are:

```text
packages/core/kernel/tests/Contract/ComposerManifestReaderPreservesProviderOrderContractTest.php
packages/core/kernel/tests/Integration/ModuleResolutionContainsManifestAndPlanTest.php
packages/core/kernel/tests/Integration/ContainerProviderPlanUsesTopologicalModuleOrderTest.php
packages/core/kernel/tests/Integration/ContainerProviderPlanPreservesDeclaredProviderOrderTest.php
packages/core/kernel/tests/Integration/ContainerProviderPlanRejectsDuplicateProviderTest.php
packages/core/kernel/tests/Integration/ContainerProviderPlanRejectsNonDefinitionProviderTest.php
packages/core/kernel/tests/Integration/ApplicationProviderDeclarationAdmissionTest.php
packages/core/kernel/tests/Integration/ContainerProviderPlanIncludesApplicationProvidersTest.php
```

The required production runtime-graph compilation test files are:

```text
packages/core/kernel/tests/Integration/RuntimeContainerGraphCompilerUsesProviderPlanTest.php
packages/core/kernel/tests/Integration/RuntimeContainerGraphCompilerRejectsMissingRequiredServiceTest.php
packages/core/kernel/tests/Integration/RuntimeContainerGraphCompilerAcceptsRuntimeSeedReferencesTest.php
packages/core/kernel/tests/Integration/RuntimeContainerGraphCompilerRejectsRuntimeSeedOverrideTest.php
packages/core/kernel/tests/Integration/ArtifactCompilerUsesProductionContainerGraphTest.php
packages/core/kernel/tests/Integration/CacheVerifierUsesSameContainerGraphAsCompilerTest.php
```

The required configured artifact runtime-input test files are:

```text
packages/core/kernel/tests/Integration/ArtifactRuntimeInputResolverTest.php
```

The required Worker lazy-resolution and runtime-seed test files are:

```text
packages/platform/worker/tests/Integration/WorkerStartCommandResolvesSupervisorLazilyTest.php
packages/platform/worker/tests/Integration/WorkerTaskSourceResolverSelectsServiceLazilyTest.php
packages/core/kernel/tests/Unit/RuntimePathContextValidationTest.php
```

Provider parity tests must compare:

```text
service ids
aliases
tags
shared flags
```

between source registration and the canonical definition set.

Tests must also prove:

- Foundation, Kernel, and Worker providers contribute through one shared builder;
- one complete set is applied once;
- mixed declarative and imperative provider batches fail before provider execution;
- a second declarative set fails before builder mutation;
- Kernel compile-host service ids do not appear in the Kernel runtime definition stream;
- mandatory and possible container-owned graph lookups resolved through `ContainerInterface` have matching required-service declarations;
- one module-resolution run reads the installed manifest exactly once;
- `ModuleResolutionOrchestrator::resolve()` returns one `ModuleResolution`, and provider planning consumes its `plan()` without repeating discovery;
- `ModuleResolution` contains the exact manifest supplied to graph resolution;
- `ContainerProviderPlan` contains class names and ordering metadata only;
- `ModulePlan` remains free of provider class lists;
- provider planning and production graph compilation consume the same `ModuleResolution` snapshot without a second manifest read;
- optional mode-dependent preflight lookups remain outside unconditional required-service declarations.

## Related SSoT

- `docs/ssot/runtime-container-definitions.md`
- `docs/ssot/di-tags-and-middleware-ordering.md`
- `docs/ssot/compiled-container.md`
- `docs/ssot/json-like-runtime-values.md`
- `docs/ssot/artifacts.md`
- `docs/ssot/modules-and-manifests.md`

## Related ADRs

- `docs/adr/ADR-0014-di-container-tags-deterministic-order-reset-orchestration.md`
- `docs/adr/ADR-0017-persistent-worker-supervisor-application-worker.md`
- `docs/adr/ADR-0023-kernel-bootstrap-phase-a.md`
- `docs/adr/ADR-0024-kernel-module-plan-resolution.md`
- `docs/adr/ADR-0029-kernel-container-compile-artifact.md`
