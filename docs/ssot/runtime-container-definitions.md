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

# Runtime Container Definitions (SSoT)

```yaml
owner: core/foundation
```

This document is the Single Source of Truth for the Foundation-owned canonical in-memory runtime container-definition model, declarative definition-provider SPI, ordered operation stream, deterministic value and reference law, source-runtime application semantics, and safe definition-validation failures.

This document also defines the declarative runtime contribution rules used by Foundation, Kernel, Routing, and Worker providers.

It does not define the Kernel-owned `container@1` payload schema or artifact-only runtime boot policy. Those remain owned by `docs/ssot/compiled-container.md`.

## Normative language

The words MUST, MUST NOT, SHOULD, SHOULD NOT, and MAY are normative.

## Goal

Coretsia needs one canonical deterministic representation of runtime DI wiring.

The current integration state is:

```text
Foundation source runtime application
    -> actively consumes provider-owned canonical definitions
    -> uses caller-supplied declarative provider order
    -> applies one shared definition set once

Kernel source operations host
    -> resolves one authoritative module-resolution snapshot for the selected target
    -> includes successful project target plans only for Console composition
    -> compiles and validates target-local Phase-B configuration
    -> resolves the selected target's canonical provider plan
    -> adapts selected providers through KernelOpsSourceDefinitionProviderAdapter where required
    -> captures actual ordered provider registration evidence
    -> admits provider contributions and command origins
    -> applies one canonical source definition batch
    -> installs the protected Console availability context when composing Console

Kernel production container compilation
    -> consumes one ModuleResolution and authoritative application root
    -> compiles and validates one target-local Phase-B configuration snapshot
    -> resolves one ContainerProviderPlan
    -> collects native runtime providers
    -> collects admitted Console contribution providers only for Console
    -> collects selected-target application providers
    -> validates actual provider registration evidence and contribution ownership
    -> contributes canonical Console availability definitions when composing Console
    -> merges ordered provider definition sets
    -> compiles and validates one DefinitionGraph

Kernel configuration hashing and cache verification
    -> rebuild the expected graph through the same canonical production graph path

artifact-only runtime boot
    -> consumes the approved compiled artifact
    -> does not read apps/providers.php
    -> does not execute source definition providers as fallback
```

The canonical model is the active production graph input model.

Production callers do not manually assemble or pass raw descriptor streams.

Artifact-only runtime boot must not execute definition providers or use the source model as a production fallback.

When compilation orchestration consumes provider-produced definitions, the model must preserve source-runtime semantics across the compiled path in:

- service construction;
- factory construction;
- alias behavior;
- parameter binding;
- tag registration;
- provider order;
- collision behavior;
- shared and non-shared lifecycle;
- deterministic value validation;
- typed argument references.

## Authority boundary (MUST)

This document owns:

- the Foundation declarative definition-provider SPI;
- definition context shape and access rules;
- canonical operation kinds;
- canonical operation shapes;
- operation-order preservation;
- deterministic definition values and limits;
- typed value-reference shapes;
- immutable definition-set semantics;
- required runtime service-id collection semantics;
- source-runtime application semantics;
- one-complete-set application policy;
- declarative provider batch aggregation semantics;
- consumption of an externally resolved provider order during declarative definition collection;
- production collection of ordered provider definition sets;
- the canonical definition-model side of final graph-completeness validation;
- declarative provider adapter semantics;
- Foundation, Kernel, Routing, and Worker runtime contribution boundaries;
- the Kernel compile-host/runtime-graph separation law;
- definition-validation exception taxonomy;
- the canonical application-root `apps/providers.php` declaration contract;
- application provider declaration path provenance and fail-closed admission;
- complete application declaration shape validation and selected-target provider class admission;
- canonical provider-plan entry semantics for native, Console contribution, and application-owned providers;
- actual provider registration evidence and trusted command origin association;
- Console and application-owned definition contribution ownership admission;
- the distinction between target-local runtime contributions, Console command contributions, and application-owned contributions;
- the protected Console command availability context definition boundary;
- the boundary between provider contribution admission and final graph completeness validation;
- application composition-root delegation through the existing declarative definition model;
- the boundary between the canonical model and artifacts.

This document does not own:

- the global artifact envelope;
- artifact header fields;
- the `container@1` artifact payload schema;
- Kernel `DefinitionGraph` shape;
- artifact-only boot failure taxonomy;
- artifact production orchestration;
- module resolution;
- installed manifest discovery;
- `ModuleResolution` construction;
- module-owned provider metadata discovery and class admission;
- canonical module-provider ordering policy and `ContainerProviderPlan` construction, which remain owned by `docs/adr/ADR-0024-kernel-module-plan-resolution.md`;
- fingerprint behavior;
- cache verification behavior;
- global config merge semantics;
- tag identifier ownership rows;
- middleware slot ownership;
- reset orchestration;
- provider implementation policy outside the Foundation, Kernel, Routing, and Worker providers named by this document.

## Ownership boundary (MUST)

The canonical model is owned by:

```text
core/foundation
```

It MUST NOT be moved to `core/contracts`.

The model is coupled to Foundation DI semantics and is not a technology-neutral port suitable for `core/contracts`.

It MUST NOT be moved to `core/kernel`.

Foundation source providers must be able to describe Foundation DI wiring without depending on Kernel.

Kernel MAY depend on and consume the Foundation canonical model.

The exported descriptor stream is an internal normalization adapter and is not a production caller API.

Foundation MUST NOT depend on Kernel to define or apply the canonical model.

## Canonical implementation points

The canonical public model is:

```text
packages/core/foundation/src/Container/Definition/ContainerDefinitionProviderInterface.php
packages/core/foundation/src/Container/Definition/ContainerDefinitionContext.php
packages/core/foundation/src/Container/Definition/ContainerDefinitionBuilder.php
packages/core/foundation/src/Container/Definition/ContainerDefinitionSet.php
packages/core/foundation/src/Container/Definition/ContainerDefinitionKind.php
packages/core/foundation/src/Container/Definition/ContainerServiceDefinition.php
packages/core/foundation/src/Container/Definition/ContainerValueReference.php
```

The source-runtime adapter is:

```text
packages/core/foundation/src/Container/Definition/ContainerDefinitionApplier.php
```

The canonical validation and shared identifier policies include:

```text
packages/core/foundation/src/Container/Internal/ContainerDefinitionPolicy.php
packages/core/foundation/src/Container/Internal/ContainerServiceIdPolicy.php
packages/core/foundation/src/Tag/Internal/TagNamePolicy.php
```

The canonical definition-validation exception is:

```text
packages/core/foundation/src/Container/Exception/ContainerDefinitionInvalidException.php
```

The Kernel production definition-collection and completeness integration points are:

```text
packages/core/kernel/src/Container/RuntimeContainerGraphCompiler.php
packages/core/kernel/src/Container/ContainerGraphCompletenessValidator.php
packages/core/kernel/src/Container/Provider/ConsoleCommandAvailabilityContext.php
packages/core/contracts/src/Cli/Discovery/CommandAvailabilityContextInterface.php
packages/core/kernel/src/Container/RuntimeContainerSeedIds.php
packages/core/kernel/src/Container/ContainerCompiler.php
```

These implementation points do not change this document's authority boundary.

## Kernel compile-time provider-planning boundary

The Foundation canonical definition model does not discover or order providers.

Kernel-owned compile-time provider planning is represented by:

```text
packages/core/kernel/src/Module/ModuleResolution.php
packages/core/kernel/src/Container/Provider/ContainerProviderPlan.php
packages/core/kernel/src/Container/Provider/ContainerProviderPlanResolver.php
```

These classes are not part of the Foundation canonical model.

The canonical provider-planning entrypoint is:

```php
public function resolve(
    ModuleResolution $resolution,
    string $applicationRoot,
): ContainerProviderPlan
```

The application-root argument is mandatory and MUST be supplied explicitly. It MUST NOT be inferred through an independent root-discovery mechanism or supplied through a compatibility default.

The canonical production graph compilation entrypoint is:

```php
public function compile(
    ModuleResolution $moduleResolution,
    array $compiledConfig,
    string $applicationRoot,
): DefinitionGraph
```

Both entrypoints use the same authoritative application root.

The selected application target is obtained exclusively from the `ModulePlan` belonging to the supplied `ModuleResolution`.

The canonical provider plan contains three ordered contribution tiers:

```text
target-local native runtime providers
    -> ModulePlan::topologicalOrder()
    -> declared provider order within each enabled module

Console contribution providers, only for Console composition
    -> owner ModuleId ascending by byte-order strcmp
    -> admitted declaration order within each owner module

selected-target application providers
    -> exact selected-target application provider declaration order
```

Native runtime providers are selected exclusively from the target-local `ModulePlan`.

Console contribution admission uses the installed manifest and successful project target plan projection belonging to the same `ModuleResolution`.

An `enabled` Console provider declaration is admitted only when its owner module participates in at least one successfully resolved project target plan and is not explicitly excluded from the Console runtime plan.

An `installed-project` Console provider declaration is admitted independently of runtime-module enablement and Console runtime-module exclusion.

Contribution admission MUST NOT add foreign runtime modules, dependency edges, package defaults, application providers, or foreign target configuration to the selected target.

Non-Console composition MUST NOT admit Console contribution providers.

Application-owned providers form one terminal ordering group after all native runtime providers and all admitted Console contribution providers.

Every `ContainerProviderPlan::entries()` record MUST contain exactly the following six keys in canonical order:

```text
moduleId
providerClass
moduleOrder
providerOrder
kind
enabledTargets
```

The canonical entry shape is:

```text
array{
    moduleId: non-empty-string|null,
    providerClass: non-empty-string,
    moduleOrder: int,
    providerOrder: int,
    kind: 'native'|'contribution'|'project-contribution'|'application',
    enabledTargets: list<string>
}
```

The origin kinds identify:

- `native`: a provider declared by an enabled target-local runtime module;
- `contribution`: an admitted `enabled` Console provider declaration;
- `project-contribution`: an admitted `installed-project` Console provider declaration;
- `application`: a provider declared by the selected application's provider list.

`moduleId = null` is reserved exclusively for application-owned provider entries.

Module-owned entries MUST retain their canonical owner ModuleId.

`enabledTargets` MUST be normalized to canonical AppTarget tokens, duplicate-free and sorted by byte-order `strcmp`.

For Console composition, module-owned entries retain the actual owner-enabled membership derived from successfully resolved project target plans. Entries belonging to the same owner module MUST retain the same enabled-target membership.

Native entries and ordinary contribution entries require non-empty enabled-target membership. An installed-project contribution MAY retain empty enabled-target membership.

For non-Console native entries, `enabledTargets` contains only the selected application target.

For application-owned entries, `enabledTargets` contains exactly the selected application target. It identifies actual provider composition, not module enablement.

Ordering invariants are:

- `moduleOrder` and `providerOrder` MUST be non-negative integers;
- native `moduleOrder` is the owning module's zero-based position in the complete `ModulePlan::topologicalOrder()`;
- native modules declaring no providers retain their topological positions without producing provider entries;
- native `providerOrder` is the zero-based position in the module's declared provider list;
- the first admitted Console contribution owner group starts at `count(ModulePlan::topologicalOrder())`;
- every subsequent admitted Console contribution owner group increments `moduleOrder` by one;
- declaration order is preserved within each contribution owner group, including mixed `contribution` and `project-contribution` entries;
- contribution `providerOrder` is contiguous and zero-based across admitted declarations within the owner group;
- the terminal application `moduleOrder` equals `count(ModulePlan::topologicalOrder())` plus the number of admitted Console contribution owner groups;
- application `providerOrder` is the contiguous zero-based selected-target declaration index.

All admitted provider classes MUST have exact reflected class identity, be instantiable without required constructor arguments, and implement `ContainerDefinitionProviderInterface`.

Duplicate provider classes MUST fail case-insensitively across the complete selected provider plan, including collisions between different contribution tiers.

Provider planning MUST NOT instantiate providers or resolve runtime services.

`ContainerProviderPlan::providerClasses()` preserves the exact entry order and is a class-name projection of the canonical entry list.

The plan contains scalar provider identity, ordering and origin data. It never stores provider instances or definition operations.

`ModuleResolution` and `ContainerProviderPlan` remain Kernel compile-time values. Their objects and complete cross-target plans MUST NOT become runtime services, runtime seeds, artifact payload fields, or independent fingerprint inputs.

For Console compilation, normalized provider identity and trusted command origin data participate in the canonical `DefinitionGraph` through the protected availability-context definition contribution. The provider plan object itself is not serialized.

The canonical module-resolution snapshot and provider-plan ordering policy remain owned by:

```text
docs/adr/ADR-0024-kernel-module-plan-resolution.md
docs/ssot/modules-and-manifests.md
```

This document defines the application-owned declaration and contribution contracts consumed by that plan.

## Application-owned provider declaration (MUST)

The canonical application-owned provider declaration is:

```text
<applicationRoot>/apps/providers.php
```

The supplied `applicationRoot` is authoritative. Provider planning MUST NOT search the current working directory, Composer metadata, package manifests, configuration roots, or alternative application paths for provider declarations.

The `apps/` directory and `apps/providers.php` file MAY be absent.

An absent directory or declaration file contributes no application-owned providers and preserves module-only application composition.

An existing invalid, unreadable, non-regular, or symlinked declaration path MUST fail closed.

The declaration file MUST return a plain PHP array keyed exclusively by canonical `AppTarget` values:

```text
web
api
console
worker
```

Each declared target MUST contain an ordered list of application-owned provider class names.

The complete declaration shape MUST be validated independently of selected-target provider class admission:

- every declared target key MUST be a canonical `AppTarget` value;
- every target value MUST be an ordered PHP list;
- every provider entry MUST be a valid fully qualified provider class name;
- provider class-name length MUST NOT exceed 512 bytes;
- the complete declaration MUST be validated before selected-target class admission.

Provider classes belonging exclusively to unselected targets MUST NOT be autoloaded or semantically admitted.

The selected target is obtained exclusively from `ModulePlan::app()` belonging to the supplied `ModuleResolution`.

Only selected-target application provider classes participate in semantic class admission and provider-plan construction.

Each selected application provider class MUST:

- exist through the application's normal Composer autoloading;
- have exact reflected class identity matching the declared class name;
- be instantiable;
- have no required constructor arguments;
- implement `ContainerDefinitionProviderInterface`.

Provider planning MUST NOT instantiate providers.

Composer autoloading is only a class-loading mechanism. It does not establish provider admission, provider discovery, or provider registration.

The application provider declaration is independent of:

- Composer manifest provider metadata;
- Bootstrap Phase A configuration;
- Phase-B configuration roots;
- runtime module selection;
- module dependency closure;
- installation planning;
- managed Composer requirements.

An omitted target or an empty provider list contributes no application providers and MUST NOT disable the target.

The same provider class MAY be declared independently in multiple target lists. Duplicate provider identities MUST be rejected case-insensitively within the complete selected provider plan, including native runtime providers, admitted Console contribution providers, and selected-target application providers.

Application-owned provider entries MUST follow all native runtime providers and, for Console composition, all admitted Console contribution providers in exact selected-target declaration order.

Applications without an application provider declaration MUST use the same canonical planning and graph compilation contracts.

Application providers are not runtime modules. They MUST NOT appear in:

- `ModuleManifest`;
- `ModulePlan`;
- preset roots;
- `moduleOverrides`;
- release installation catalogs;
- runtime module dependency declarations.

No application-specific required-module declaration, secondary provider registry, registration DSL, Composer provider metadata, or independent application configuration loader is permitted.

Application-owned providers MAY act as application composition roots.

A composition root MAY contribute multiple application-owned service definitions, aliases, parameters, tags, and required service references.

Related declarative contributions MAY be delegated to ordinary application-owned PHP classes through the existing `ContainerDefinitionBuilder` and `ContainerDefinitionContext`.

Delegated classes do not require independent provider-plan entries unless they are independently declared as providers.

Nested provider registration and nested provider execution are forbidden.

Kernel source-host composition adapts application-owned definition providers through the existing:

```text
Coretsia\Kernel\Ops\KernelOpsSourceDefinitionProviderAdapter
```

The adapter preserves the selected provider order and delegates the canonical definition contribution. It does not introduce a secondary provider registry, nested execution lifecycle, or additional definition source.

## Canonical provider SPI (MUST)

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

A provider MUST produce the same contribution for the same:

- provider implementation state;
- already-compiled Phase-B config snapshot.

The complete combined definition result additionally depends on the exact orchestration-supplied provider sequence.

A provider MUST NOT:

- return closures;
- return runtime objects;
- place runtime objects into the builder;
- read filesystem sources;
- read environment sources;
- read dotenv files;
- read generated artifacts;
- resolve container services;
- instantiate runtime services;
- start UnitOfWork;
- invoke reset orchestration;
- run runtime lifecycle;
- emit stdout or stderr.

Provider implementations MAY be invoked by source-mode and compile-mode orchestration.

Source-mode orchestration supplies provider order directly through the registration call.

Compile-mode orchestration that uses module composition supplies provider order through `ContainerProviderPlan`.

Neither path may sort provider FQCNs.

The declarative SPI requirement for `ContainerProviderPlan` admission is `ContainerDefinitionProviderInterface`. Implementing `ServiceProviderInterface` is not a production provider-plan eligibility requirement.

Provider classes remain subject to canonical selected-target admission, contribution availability, duplicate-identity rejection, and class validation.

The same provider implementation MUST be used by both modes whenever the provider implements the declarative SPI.

The following providers MUST use their `define()` methods as their only runtime wiring sources:

```text
Coretsia\Foundation\Provider\FoundationServiceProvider
Coretsia\Kernel\Provider\KernelServiceProvider
Coretsia\Platform\Worker\Provider\WorkerServiceProvider
```

Other `ServiceProviderInterface` implementations MAY remain imperative when they do not implement `ContainerDefinitionProviderInterface`.

## Declarative provider adapter law (MUST)

A declarative provider MAY implement both:

```text
ServiceProviderInterface
ContainerDefinitionProviderInterface
```

Its `register()` method remains the normal source-container provider entrypoint.

Its `define()` method is the canonical runtime wiring source.

`register()` MUST NOT maintain an imperative copy of runtime definitions already present in `define()`.

Source registration MUST delegate the runtime contribution through:

```php
$builder->registerDefinitionProvider($this);
```

A declarative provider MAY perform deterministic source-host prevalidation before delegation.

`KernelServiceProvider::register()` MAY also register Kernel compile-host factories before delegating its runtime contribution.

`CliServiceProvider::register()` additionally owns the source-only Kernel Ops command registration boundary.

It registers `KernelOpsRequestResolver` and the six Kernel Ops command services:

- `DebugModulesCommand`;
- `ConfigValidateCommand`;
- `ConfigDebugCommand`;
- `ConfigCompileCommand`;
- `ConfigHashCommand`;
- `CacheVerifyCommand`.

Their direct imperative service bindings and `cli.command` claims participate in actual provider-origin admission during Console source-host composition.

These registrations consume the protected source-host `KernelOpsInterface` binding. They MUST NOT enter `CliServiceProvider::define()`, the canonical compiled runtime graph, or generated container artifacts.

The source-only exception MUST NOT authorize Console contribution providers, application-owned providers, declaratively tagged command services, or command alias chains to depend exclusively on imperative source-host bindings.

All declarative CLI runtime definitions remain owned by the canonical `define()` contribution.

`WorkerServiceProvider::register()` MUST delegate its complete runtime contribution through:

```php
$builder->registerDefinitionProvider($this);
```

It must not register Worker runtime services, aliases, or tags through a parallel imperative path.

Worker has no provider-owned source-host runtime wiring outside `define()`.

No separate parallel descriptor-provider class may duplicate the provider definition source.

## Foundation runtime contribution (MUST)

`FoundationServiceProvider::define()` is the canonical source for:

```text
SystemClock
ClockInterface alias
Stopwatch
UlidGenerator
UuidGenerator
IdGeneratorInterface alias
ContextStore
ContextAccessorInterface alias
ContextWriterInterface alias
CorrelationIdGenerator
CorrelationIdProvider
CorrelationIdProviderInterface alias
noop logging and observability ports
PriorityResetOrchestrator
ResetOrchestrator
Foundation reset tags
kernel.stateful tag
```

The default ID-generator alias target is selected from the already-compiled Foundation config snapshot.

Correlation-id generation remains ULID-backed independently of the selected default `IdGeneratorInterface` target.

`ContextAccessorInterface` and `ContextWriterInterface` MUST alias the same shared Foundation-owned `ContextStore` service in both source and compiled containers. Only that concrete shared service participates in its existing effective reset discovery and `kernel.stateful` tags. The aliases MUST NOT create separate instances, introduce reset/stateful registrations, or become external runtime seeds. Consumers MUST use the port appropriate to their semantic read or mutation boundary. See `docs/ssot/context-store.md`.

Noop implementations are defined directly under their public interface or port service ids.

Reset orchestrators are represented through public static class-method factories.

Their config input is passed through a canonical parameter reference.

Dependencies resolved internally through `ContainerInterface` MUST have matching `requireService()` declarations.

The Foundation provider MUST NOT maintain a parallel imperative registration of these runtime services.

## Kernel runtime contribution and compile-host boundary (MUST)

`KernelServiceProvider::define()` is the canonical source for:

```text
AppTargetProviderInterface
RuntimeDriverResolver
HookInvoker
KernelRuntime
KernelRuntimeInterface alias
```

Kernel UnitOfWork attribute limits are represented as canonical parameter operations.

`KernelRuntime` may be constructed by a public static class-method factory that receives:

```text
ContainerInterface
validated scalar parameter values
```

The factory may resolve required runtime services through `ContainerInterface` to preserve deterministic resolution and failure order.

Every service resolved in this way MUST also be declared through `requireService()`.

The required Kernel runtime dependency set includes:

```text
ContainerInterface
TagRegistry
ContextWriterInterface
ResetOrchestrator
Stopwatch
IdGeneratorInterface
CorrelationIdProviderInterface
CorrelationIdGenerator
HookInvoker
LoggerInterface
TracerPortInterface
MeterPortInterface
```

`KernelServiceProvider` declares the contracts-level `ContextWriterInterface` as a required service for `KernelRuntime`; it MUST NOT define or replace the binding. `KernelServiceFactory` resolves that port and validates the result against `ContextWriterInterface`, retaining `kernel-runtime-dependency-invalid` for an invalid runtime dependency. It MUST NOT resolve or downcast to concrete `ContextStore` when constructing `KernelRuntime`.

`ModulePlan` remains required for the separate `AppTargetProviderInterface` factory. The source-host-only `KernelOpsFacade` continues to consume `ContextAccessorInterface` for read-only diagnostics; this does not add an accessor requirement to `KernelRuntime` or an external runtime seed.

The existing registered Kernel compile-host services MUST remain in `KernelServiceProvider::register()` and MUST NOT be contributed by `define()`. This registration requirement applies only to actual registered source-host services and does not require every protected compile-host identity to be registered.

The explicit law is:

```text
Kernel compile-host services are not part of the compiled runtime
container definition graph.
```

Compile-host services include:

```text
Bootstrap Phase A services
dotenv loaders
Composer metadata readers
ModulePlanResolver
ContainerProviderPlanResolver
ComposerPackageInstallPathResolver
ConfigSourceLocationBuilder
ConfigKernel
artifact builders
ArtifactCompiler
fingerprint services
CacheVerifier
KernelArtifactOperation
artifact readers and writers
CompiledContainerFactory
ContainerCompiler
ContainerGraphCompletenessValidator
RuntimeContainerGraphCompiler
```

Compile-host services MUST NOT appear in the Kernel runtime definition operations or compiled runtime graph.

`ModuleResolution`, `ContainerProviderPlan`, and `ConfigSourceSet` are per-operation compile-time values produced or consumed by those services.

`ArtifactRuntimeInputResolver` is included in the canonical forbidden compile-host runtime-definition identity policy.

It is a protected pre-runtime-only facade, not an additional registered Kernel compile-host service.

The resolver MUST NOT be:

- registered through `KernelServiceProvider::register()`;
- contributed through `KernelServiceProvider::define()`;
- constructed through a compiled runtime service definition;
- included in the canonical runtime seed set.

Configured consumer startup constructs the facade explicitly before artifact-only runtime boot.

Its exclusion from application-owned compiled runtime definitions is enforced by the existing `ContainerGraphCompletenessValidator`. Protection does not depend on registering the facade in the source operations host.

`ConfigSourceSet` specifically is:

```text
per-operation value
not a DI service
not a runtime seed
not a runtime definition
```

These values MUST NOT appear in the Kernel runtime definition operations or compiled runtime graph.

### Kernel source-operations-host-only boundary (MUST)

`KernelOpsHostBooter::boot()`, `KernelOpsHostBooter::bootForTarget()`, and `KernelOpsHostBooter::bootForCommandTarget()` share one internal source-host composition pipeline.

`KernelOpsHostBooter::boot(KernelOpsHostInput $input): ContainerInterface` selects `AppTarget::Console` and enables authoritative project-target admission for normal Kernel Ops execution. The effective project membership includes the mandatory Console source host.

`KernelOpsHostBooter::bootForTarget(KernelOpsHostInput $input, AppTarget $target): ContainerInterface` builds the explicitly selected source host without imposing normal CLI project-target admission on unrestricted programmatic Kernel Ops composition.

`KernelOpsHostBooter::bootForCommandTarget(KernelOpsHostInput $input, AppTarget $target, string $ownerModuleId): ContainerInterface` performs authoritative destination admission for a module-owned command.

Command destination admission MUST use the canonical Bootstrap source snapshot to:

- validate destination membership in the effective project target set;
- validate the applicable Console owner-module exclusion;
- resolve the destination's target-local module graph;
- require actual owner-module participation in that graph.

Destination admission MUST precede destination Phase-B configuration compilation and runtime provider registration. Kernel MUST NOT reconstruct the CLI catalog or independently repeat CLI command applicability calculation.

The shared source-host pipeline resolves the selected target through canonical Bootstrap Phase A, module resolution, ConfigKernel Phase B, provider planning, and source definition application.

Console composition uses `ModuleResolutionOrchestrator::resolveForContainerComposition()` with the authoritative Bootstrap source snapshot. The selected Console plan and successful project target plan projection supply one provider-planning input.

Other target compositions use ordinary target-local module resolution.

Only the selected target's Phase-B configuration and application providers participate in source-host construction. Resolving Console contribution eligibility MUST NOT boot other target runtime containers or import their configuration roots.

Source hosting MUST NOT infer an execution target, inherit the Console provider plan for another target, or read a current artifact generation.

The final source host contains the selected target's effective configuration, `ModulePlan`, `RuntimePathContext`, and `RuntimeDiagnosticsInput`. Host-owned metadata and operations services remain source-host-only. Boot preserves host-owned service/tag restrictions and translates failures through `KernelOpsFailedException`. Source hosting MUST NOT invoke a Kernel operation, perform owner-artifact operations, or start another UnitOfWork.

The existing registered Kernel compile-host service inventory remains unchanged. The canonical forbidden runtime-definition identity policy also protects non-registered pre-runtime facade identities.

The following symbols/service ids are source-operations-host-only:

```text
Coretsia\Kernel\Ops\KernelOpsHostBooter
Coretsia\Kernel\Ops\KernelOpsHostInput
Coretsia\Kernel\Ops\KernelOpsHostSeedConfigLoader
Coretsia\Kernel\Ops\KernelOpsExecutionServices
Coretsia\Kernel\Ops\KernelOpsSourceDefinitionProviderAdapter
Coretsia\Kernel\Ops\KernelOpsFacade
Coretsia\Contracts\Kernel\Ops\KernelOpsInterface
```

These ids are not compile-host classification entries and are not production runtime seed ids.

`KernelOpsHostSeedConfigLoader` remains a protected source-operations-host helper identity.

`KernelOpsHostBooter` constructs it locally for source operations hosting. `ArtifactRuntimeInputResolver` also constructs it locally for configured artifact runtime input resolution.

This shared helper usage does not introduce a registered runtime service, canonical runtime definition, or runtime seed. The existing source-operations-host protection remains authoritative.

They MUST NOT appear as:

- canonical runtime service or alias definitions;
- service construction classes in a compiled runtime graph;
- alias targets in a compiled runtime graph;
- service-method factory service ids;
- tagged service ids;
- required service ids;
- nested service-value references;
- generated compiled-runtime references.

The production `RuntimeContainerSeedIds` set MUST NOT include any source-operations-host-only id.

Source-operations hosting consumes the same canonical provider-plan admission policy and declarative SPI as production graph compilation.

For one-batch source registration, the source-operations host uses the existing native provider registration entrypoint when the admitted native provider implements `ServiceProviderInterface`.

Native definition-only providers, admitted Console contribution providers, and selected application-owned providers are adapted to `ServiceProviderInterface` through `KernelOpsSourceDefinitionProviderAdapter` where required.

Console contribution and application-owned providers MUST contribute through their canonical declarative definitions rather than independent imperative source registration.

That adapter MUST:

- wrap exactly the already-selected canonical `ContainerDefinitionProviderInterface`;
- delegate its canonical `define()` contribution unchanged;
- preserve the resolved provider order;
- introduce no service, alias, parameter, or tag contribution of its own;
- leave production `ContainerProviderPlan` eligibility unchanged.

The source-host adaptation MUST NOT introduce a second provider-discovery path, provider-plan resolution path, provider order, or production definition source.

Kernel source-host orchestration MAY additionally register factories for:

```text
RuntimePathContext
RuntimeDiagnosticsInput
```

These factories:

- consume an already-resolved `BootstrapConfig`;
- construct runtime-only path context and diagnostics input respectively;
- do not execute Bootstrap Phase A;
- do not belong to `KernelServiceProvider::define()`;
- do not enter the Kernel runtime descriptor stream;
- do not enter generated artifacts;
- do not enter fingerprint input.

`RuntimePathContext` and `RuntimeDiagnosticsInput` are allowed entrypoint-owned external runtime seeds, not compile-host service ids or canonical definition values.

Source-host diagnostics construction uses the frozen `BootstrapConfig::appEnv()` and supplies `false` for the loaded-generation state. The source-host factory does not inspect artifacts. In artifact-only runtime, Kernel boot constructs the same immutable input from validated `config@1` payload metadata and the successfully loaded-generation state; it MUST NOT resolve `BootstrapConfig` or invoke the source-host factory. Runtime hydration is owned by `docs/ssot/compiled-container.md`.

`KernelOpsHostBooter` owns the source-operations-host wiring of these seeds and MUST reject provider-contributed tags targeting them.

`ModuleResolutionOrchestrator` owns the compile-host preset/selection/installed-discovery flow. Pure `ModulePlanResolver` consumes only precomputed `ModuleSelection` and `ModuleManifest`. `ModuleSelection`, `ResolvedModuleOverrides`, `ModuleSelectionFactory`, `PresetNamespaceResolver`, `CanonicalPresetSource`, `CustomPresetSource`, and the orchestrator MUST NOT become compiled runtime definitions, source-independent runtime seeds, runtime provider outputs, or Worker runtime dependencies. The validated `module-manifest@1` artifact hydrates `ModulePlan` as the approved immutable module-graph seed; Worker startup consumes it without preset loading, Composer discovery, or graph re-resolution.

## Routing runtime contribution and runtime-seed boundary (MUST)

`RoutingServiceProvider::define()` is the sole canonical closure-free contribution for the native Routing runtime graph in source and compiled containers. It consumes the validated `routing` config root and MUST contribute the shared services and aliases for:

- route provider aggregation, template and reserved-domain admission, and `RoutesCompiler`;
- Foundation `StablePhpArrayDumper`, `StablePhpArrayParser`, and `AtomicFileWriter` as shared stateless services;
- `RoutesArtifactSchema`, `RoutesArtifactPath`, `RoutesArtifactWriter`, and `RoutesArtifactReader`;
- `CompiledRouteTable`, `CompiledRouter`, and `RoutingArtifactReadiness`;
- `RoutingMatchObserver` through `RoutingServiceFactory::matchObserver()`.

The aliases are:

```text
RouterInterface
    -> CompiledRouter

RoutingArtifactReadinessInterface
    -> RoutingArtifactReadiness
```

The required service ids are:

```text
ContainerInterface
ConfigRepositoryInterface
TagRegistry
ModulePlan
RuntimePathContext
RuntimeDiagnosticsInput
ContextWriterInterface
TracerPortInterface
MeterPortInterface
Stopwatch
ScopedFileLock
SensitiveDataRedactorInterface
SensitiveKeyClassifierInterface
LoggerInterface
```

Routing MUST consume the existing bindings through canonical service references. It MUST NOT register or replace runtime seeds, context port bindings, or concrete context storage. The observer reads its independent flags from the effective config repository. The path service derives artifact paths from the authoritative runtime path context; resolved paths and route payloads MUST NOT be embedded in definition values.

Provider definition production MUST NOT resolve route providers, read artifacts, hydrate the route table, instantiate commands, or boot a source host. The router and readiness service MUST consume the same shared lazily hydrated validated immutable table. Route provider resolution occurs only during explicit target-local source compilation. The compiler MUST reject artifact-runtime invocation.

`RoutingConsoleServiceProvider::define()` is the canonical owner of the Routing command-side definitions.

It is admitted exclusively through the `enabled` Console provider declaration of `platform.routing`.

Its contribution contains:

- `RoutesCommandTargetResolver`;
- `RoutesCompileCommand`;
- `RoutesValidateCommand`;
- the two canonical `cli.command` tags with priority `0`.

The command metadata and static execution scope MUST follow `docs/ssot/tags.md`. Both commands require explicit selection of an applicable Web or API target through the declared `app` option.

The contribution requires the existing `RuntimePathContext`, `RuntimeDiagnosticsInput`, and `ModulePlan` services.

`RoutingServiceFactory::commandTargetResolver()` explicitly constructs the stateless public `KernelOpsHostBooter` without registering it in the graph.

Only command execution from a Console source host MAY invoke the canonical `bootForCommandTarget()` boundary for the explicitly selected Web or API destination.

`RoutesCommandTargetResolver` MUST reject a non-Console host or a host with `RuntimeDiagnosticsInput::artifactGenerationLoaded() === true` before destination source-host composition. The presence of declarative Routing command definitions in a compiled Console graph does not authorize source boot or Routing artifact operations from that graph.

The Console contribution MUST NOT define `RoutesCompiler`, `CompiledRouter`, route-table hydration services, or require the Console `routing` config root solely for command discovery or construction.

Native Routing runtime providers MUST NOT register these command definitions or their `cli.command` tags.

`KernelOpsHostBooter`, `KernelOpsHostInput`, `KernelOpsInterface`, and `BootstrapConfig` MUST NOT enter the Routing runtime or Console contribution service definitions, required ids, or external runtime seed set.

Routing uses the same provider-plan resolution, ordered definition collection, graph merge, and completeness validation as other declarative providers. Artifact-only boot MUST NOT execute Routing providers as fallback. Owner artifact production and readiness remain governed by `docs/ssot/routing-artifact.md`, outside Kernel generation publication and verification.

## Worker runtime contribution and runtime-seed boundary (MUST)

`WorkerServiceProvider::define()` is the sole canonical source for the complete native Worker runtime contribution in source and compiled containers.

It MUST define the Worker orchestration graph, including:

```text
WorkerServiceFactory

WorkerPoolSpec
WorkerRuntimeEntrypointGuard
WorkerStateStore
WorkerLifecycleLock
WorkerLifecycleLocatorStore
WorkerStopSignal
WorkerTaskSourceResolver
WorkerTaskSourceInterface
ApplicationWorker

WorkerControlTransport
WorkerControlProtocol
WorkerControlServer
WorkerChildReadinessChannel

WorkerChildTable
WorkerSignalController
WorkerProcessGuardianProtocol
WorkerProcessGuardianClient
WorkerProcessGuardianInterface alias
WorkerChildCommandBuilder

PcntlWorkerProcessDriver
ProcWorkerProcessDriver
ContainerWorkerProcessDriverResolver

WorkerSupervisor
ContainerWorkerSupervisorResolver
```

It MUST define the aliases:

```text
WorkerProcessDriverResolverInterface
    -> ContainerWorkerProcessDriverResolver

WorkerSupervisorInterface
    -> WorkerSupervisor

WorkerSupervisorResolverInterface
    -> ContainerWorkerSupervisorResolver
```

It MUST require the external/core runtime dependencies needed by the graph, including:

```text
ConfigRepositoryInterface
ModulePlan
RuntimePathContext
TagRegistry
WorkerPoolSpec
WorkerRuntimeEntrypointGuard
WorkerTaskSourceResolver
WorkerTaskSourceInterface
WorkerProcessDriverResolverInterface
ApplicationWorker
WorkerSupervisorInterface
```

`ConfigRepositoryInterface`, `ModulePlan`, `RuntimePathContext`, and `TagRegistry` MAY be supplied by the surrounding runtime graph. `WorkerTaskSourceInterface` is a lazy selected runtime dependency resolved through `WorkerTaskSourceResolver` from `worker.task_source` contributions.

`StableJsonEncoder` and `StableJsonDecoder` are Foundation-owned stateless deterministic primitives consumed through their canonical static API. Their package ownership does not require runtime-container service definitions. The Worker contribution MUST NOT define or require either Stable JSON primitive, and Foundation MUST NOT register them as runtime services solely for Worker process bootstrap.

`WorkerProcessBootstrapProtocol`, `WorkerProcessBootstrapEndpoint`, `WorkerProcessBootstrapClient`, `WorkerProcessBootstrapLauncher`, and `WorkerProcessBootstrapFailure` are package-internal construction and process-bootstrap infrastructure. They MUST NOT be added to the Worker runtime container contribution or required-service set.

The Worker contribution MUST NOT register a built-in queue, HTTP, synthetic, or no-op task source.

`WorkerTaskSourceResolver` MUST use `ReservedTags::WORKER_TASK_SOURCE`, match exact `task_type` metadata, resolve only the selected source, reject zero/multiple/invalid sources deterministically, and avoid first-wins priority selection.

Graph compilation MUST remain possible when no external source contribution exists. Missing selected-source capability is a child runtime startup failure before readiness, not a compile-host graph failure.

`WorkerProcessDriverResolverInterface` is required because `WorkerSupervisor` performs a deferred exact lookup of the selected process driver. `WorkerSupervisorInterface` is required because `ContainerWorkerSupervisorResolver` resolves it lazily.

The native Worker runtime graph owns `WorkerControlServer`, `WorkerControlTransport`, `WorkerControlProtocol`, `WorkerLifecycleLock`, and `WorkerLifecycleLocatorStore`.

The command-side `WorkerControlClient` service and `WorkerControlClientInterface` alias are not native Worker runtime prerequisites.

`WorkerControlCredential` MUST NOT be declared as a container service, alias, tagged service, factory output, or runtime seed. `WorkerProcProcessHostTransport` remains proc-host-executable-owned infrastructure rather than a runtime-container service.

The complete Worker contribution MUST contain no closure values. Task execution callbacks are not part of Worker container wiring; real application execution is represented by `WorkerTaskInterface::execute()` after task acquisition.

### Worker Console command contributions (MUST)

Worker command definitions are owned by two independently admitted Console providers.

`WorkerConsoleServiceProvider::define()` is the canonical owner of the fixed-target Worker startup command contribution.

It is admitted through the `enabled` Console provider declaration of `platform.worker`.

Its contribution contains:

```text
WorkerCommandTargetResolver

WorkerCommandTargetResolverInterface
    -> WorkerCommandTargetResolver

WorkerStartCommand
```

The provider requires `RuntimePathContext` and constructs the target resolver through `WorkerServiceFactory::workerCommandTargetResolver()`.

It registers exactly the `WorkerStartCommand` command tag with canonical priority `0` and the declared fixed Worker target scope.

Command discovery and construction MUST NOT resolve the Worker target host, `WorkerPoolSpec`, supervisor, process driver, or selected task source.

`WorkerStartCommand` MUST obtain its startup resources from the destination admitted through `WorkerCommandTargetResolver` and the canonical Kernel `bootForCommandTarget()` boundary.

Worker startup MUST consume the destination Worker configuration, actual Worker `ModulePlan`, authoritative Worker `RuntimePathContext`, and Worker artifact root.

The startup runtime guard MUST precede supervisor, task-source, and child-process construction where applicable.

Resolving `WorkerStartCommand` MUST NOT resolve the selected task source. Source resolution/readiness occurs in the child only after `WorkerRuntimeEntrypointGuard` passes.

`WorkerLifecycleConsoleServiceProvider::define()` is the canonical owner of project-wide Worker lifecycle command definitions.

It is admitted through the `installed-project` Console provider declaration of `platform.worker`.

Its command-side service identities are:

```text
platform.worker.console.service-factory
platform.worker.console.control-transport
platform.worker.console.control-protocol
platform.worker.console.lifecycle-lock
platform.worker.console.lifecycle-locator-store

WorkerControlClient

WorkerControlClientInterface
    -> WorkerControlClient

WorkerStopCommand
WorkerStatusCommand
WorkerHealthCommand
```

The provider MUST reuse the canonical lifecycle construction operations of `WorkerServiceFactory` through its own command-side factory identity.

The Console-side transport, protocol, lifecycle-lock, and locator-store definitions MUST use distinct service identities from the native Worker runtime graph while preserving the canonical physical project lifecycle resources.

`WorkerLifecycleConsoleServiceProvider` exclusively owns:

- the canonical `WorkerControlClient` service definition;
- the `WorkerControlClientInterface` alias;
- the corresponding `WorkerControlClientInterface` required-service declaration;
- the three lifecycle command definitions and their canonical `cli.command` tags with priority `0`.

Its required external services are `RuntimePathContext`, `TracerPortInterface`, `MeterPortInterface`, `LoggerInterface`, and `Stopwatch`.

All three lifecycle commands declare general project scope and consume `WorkerControlClientInterface`.

Their contribution MUST remain independently composable without Worker target membership, the native Worker runtime provider, the native WorkerServiceFactory service identity, Worker runtime configuration, or a current Worker artifact generation.

Lifecycle command execution consumes the canonical project-local lifecycle lock and authoritative locator without booting the Worker destination runtime container or constructing startup resources.

Native Worker runtime definitions MUST NOT register the four command services, their command tags, or the command-side control-client binding.

When native Worker runtime and Worker Console contribution providers participate in the same Console composition, their service identities MUST NOT replace each other. Exactly one canonical `WorkerControlClient` binding and corresponding `WorkerControlClientInterface` alias MUST exist.

All command metadata and scope semantics remain governed by `docs/ssot/tags.md`.

## Definition context (MUST)

`ContainerDefinitionContext` is an immutable input context for definition production.

It contains only an already-compiled Phase-B config snapshot:

```text
array<string, mixed>
```

The top-level config snapshot MUST be an empty array or a string-keyed map.

It MUST NOT be a non-empty list.

It MUST NOT contain top-level integer keys.

The context MUST NOT expose:

- `BootstrapConfig`;
- an env repository;
- dotenv state;
- filesystem paths;
- source config locations;
- generated artifacts;
- a container;
- service instances;
- `RuntimePathContext`;
- `RuntimeDiagnosticsInput`;
- application runtime roots;
- artifact runtime roots;
- absolute runtime filesystem paths;
- runtime lifecycle objects.

The context validates the supplied snapshot shape.

The caller remains responsible for supplying an actual already-compiled Phase-B snapshot.

### Config-root access (MUST)

The canonical config-root API is:

```php
public function configRoot(string $root): array;
```

A config-root name MUST:

- be non-empty;
- have no leading or trailing whitespace;
- contain no whitespace;
- be valid UTF-8.

The requested root MUST exist and MUST be an empty array or string-keyed map.

A non-empty list root is invalid.

A map with an integer key is invalid.

`configRoot()` MUST fail closed through `ContainerDefinitionInvalidException` and MUST NOT expose the root name or root value in its public message.

The source `ContainerBuilder::configRoot()` path and declarative `ContainerDefinitionContext::configRoot()` path MUST preserve equivalent root-shape semantics.

## Canonical model lifecycle (MUST)

`ContainerDefinitionBuilder` is mutable while provider contributions are being collected.

`ContainerDefinitionBuilder::build()` returns an immutable `ContainerDefinitionSet`.

The builder MUST NOT instantiate runtime services.

The immutable set MUST contain only:

- an ordered operation stream;
- a canonical required runtime service-id set.

The immutable set MUST NOT contain:

- closures;
- runtime services;
- container instances;
- resolved factory objects;
- reflection objects;
- resources;
- provider objects;
- config repositories;
- env repositories;
- filesystem handles.

`ContainerDefinitionSet::fromValidatedState(...)` MUST fully revalidate supplied state.

It MUST NOT trust:

- the method name;
- `@internal` documentation;
- the caller type;
- prior builder validation;
- prior normalization.

`ContainerDefinitionSet::empty()` returns an immutable empty set.

## Operation-stream law (MUST)

The canonical operation kinds are:

```text
service.class
service.factory.class-method
service.factory.service-method
alias
parameter
tag
```

They are represented by:

```text
Coretsia\Foundation\Container\Definition\ContainerDefinitionKind
```

Operation order is semantic.

The builder MUST preserve call order exactly.

`ContainerDefinitionSet::toDescriptorStream()` MUST preserve that exact semantic operation order.

The model MUST NOT globally sort operations before source application or compiler consumption.

The operation stream MUST be a list.

Each operation MUST be a string-keyed map with the exact keys defined for its kind.

Unknown operation kinds are invalid.

Missing keys are invalid.

Unknown extra keys are invalid.

Integer operation keys are invalid.

## Service class operation (MUST)

The canonical `service.class` operation is:

```php
[
    'arguments' => <argument-list>,
    'class' => '<class-reference>',
    'id' => '<service-id>',
    'kind' => 'service.class',
    'shared' => <bool>,
]
```

The operation MUST contain exactly:

```text
arguments
class
id
kind
shared
```

`arguments` MUST be a list.

`class` MUST be a valid class reference under the canonical Foundation definition policy.

`id` MUST be a valid Foundation service id.

`shared` MUST be boolean.

Source application resolves arguments and then creates the class through reflection.

The class MUST be instantiable at runtime.

## Class-method factory operation (MUST)

The canonical `service.factory.class-method` operation is:

```php
[
    'arguments' => <argument-list>,
    'factoryClass' => '<factory-class-reference>',
    'id' => '<service-id>',
    'kind' => 'service.factory.class-method',
    'method' => '<method-name>',
    'shared' => <bool>,
]
```

The operation MUST contain exactly:

```text
arguments
factoryClass
id
kind
method
shared
```

The factory class method MUST exist at definition validation time.

It MUST be:

- public;
- static;
- non-abstract.

The canonical model MUST NOT represent a class-method factory through a Closure, callable object, callable string, or PHP callable array.

## Service-method factory operation (MUST)

The canonical `service.factory.service-method` operation is:

```php
[
    'arguments' => <argument-list>,
    'factoryServiceId' => '<factory-service-id>',
    'id' => '<service-id>',
    'kind' => 'service.factory.service-method',
    'method' => '<method-name>',
    'shared' => <bool>,
]
```

The operation MUST contain exactly:

```text
arguments
factoryServiceId
id
kind
method
shared
```

The method name is validated lexically at definition time.

Method existence, visibility, staticness, and compatibility cannot be fully validated until the factory service is resolved or the final graph has identified its concrete type.

At source-runtime invocation time, the factory service result MUST be an object and the method MUST be:

- public;
- non-static;
- non-abstract.

A missing factory service MUST remain distinguishable from a factory service that exists but fails while resolving a nested dependency.

## Alias operation (MUST)

The canonical `alias` operation is:

```php
[
    'alias' => '<alias-service-id>',
    'kind' => 'alias',
    'serviceId' => '<target-service-id>',
]
```

The operation MUST contain exactly:

```text
alias
kind
serviceId
```

Both ids MUST be valid Foundation service ids.

An alias MUST NOT target itself.

Later alias registration for the same alias id overrides an earlier alias definition when the operation stream is applied.

### Alias lifecycle (MUST)

A source-runtime alias MUST be registered as a non-shared delegation wrapper.

The alias wrapper MUST NOT cache the target independently.

Therefore:

- an alias to a shared target returns the target's shared result;
- an alias to a non-shared target preserves repeated target resolution;
- an alias MUST NOT convert a non-shared target into a shared target.

This rule aligns with the compiled alias lifecycle rule in `docs/ssot/compiled-container.md`.

## Parameter operation (MUST)

The canonical `parameter` operation is:

```php
[
    'kind' => 'parameter',
    'name' => '<parameter-name>',
    'value' => <deterministic-value>,
]
```

The operation MUST contain exactly:

```text
kind
name
value
```

Later parameter registration for the same name wins.

The source adapter MUST compute the final parameter map from the complete operation stream before registering runtime service factories.

Every parameter reference in the complete set MUST therefore resolve against the final later-binding value, regardless of whether the parameter operation appears before or after the service operation that references it.

Parameter values MUST NOT contain typed service, parameter, or class references.

Parameter values are deterministic data only.

## Tag operation (MUST)

The canonical `tag` operation is:

```php
[
    'kind' => 'tag',
    'meta' => <string-keyed-meta-map>,
    'priority' => <int>,
    'serviceId' => '<service-id>',
    'tag' => '<tag-name>',
]
```

The operation MUST contain exactly:

```text
kind
meta
priority
serviceId
tag
```

Tag names MUST use the same canonical Foundation tag-name policy as imperative `TagRegistry` registration.

The tag-name policy is owned by:

```text
Coretsia\Foundation\Tag\Internal\TagNamePolicy
```

`meta` MUST be an empty array or string-keyed deterministic map.

`meta` MUST NOT be a non-empty list.

Typed service, parameter, and class references are not allowed in tag metadata.

When canonical definitions are compiled into Kernel `DefinitionGraph` / REAL `container@1`, deterministic tag metadata MUST be preserved and MUST be restored into the artifact-runtime `TagRegistry`. Compile-time-to-runtime transport MUST NOT reinterpret owner-defined metadata keys.

Tag application MUST delegate to `TagRegistry`.

For duplicate `(tag, serviceId)` registrations:

```text
first wins
```

Tag discovery ordering remains:

```text
priority DESC, id ASC by strcmp
```

The complete tag discovery and consumer policy remains owned by `docs/ssot/di-tags-and-middleware-ordering.md`.

## Service-definition lifecycle (MUST)

Service definitions default to:

```text
shared = true
```

A definition MAY explicitly use:

```text
shared = false
```

A shared definition is resolved once per container instance after the first successful resolution and is cached by service id.

A non-shared definition is resolved on every `Container::get($id)` call and MUST NOT be stored in the resolved-instance cache.

When a later definition replaces an earlier definition for the same service id, the later `shared` flag replaces the earlier lifecycle state.

Definition lifecycle does not alter tag dedupe, tag priority, or tag discovery ordering.

## Collision and dedupe law (MUST)

For admitted provider contributions, the canonical operation application semantics are:

```text
service definition collision -> later wins
alias collision              -> later wins
parameter collision          -> later wins
tag duplicate pair           -> first wins
```

Provider order is orchestration-supplied and significant.

For source registration, it is the exact caller-supplied registration order.

For module-aware compile-time collection, it is the exact `ContainerProviderPlan` order.

The Foundation model MUST NOT infer provider order from provider FQCNs, manifest map order, Composer package order, or filesystem order.

The model MUST NOT globally sort providers or operations.

Consumers MUST NOT reconstruct provider order after operation application.

Kernel provider-origin admission MUST consume actual provider-local registration evidence before definition merging or source definition application can conceal ownership conflicts.

This admission does not alter Foundation later-binding-wins or first-wins semantics for admitted operations and does not introduce command-specific collision policy into the Foundation definition model.

## Deterministic value law (MUST)

Allowed deterministic value forms are:

```text
null
bool
int
string
list<value>
map<string, value>
```

Typed references are allowed only in service constructor/factory arguments and are normalized to exact deterministic maps.

The canonical model MUST reject:

- floats;
- objects other than input `ContainerValueReference` objects at the builder argument boundary;
- runtime service instances;
- closures;
- anonymous functions;
- callable objects;
- resources;
- reflection objects;
- invalid UTF-8 strings;
- absolute paths;
- source snippets;
- env-like references;
- sensitive-looking raw strings;
- maps with invalid or integer keys;
- values that exceed deterministic limits.

Callable-shaped string lists are ordinary deterministic list data.

For example:

```php
[
    ExampleFactory::class,
    'create',
]
```

MAY be stored as list data.

The canonical model MUST NOT execute that list as a PHP callable.

Executable behavior must be represented by an explicit service construction kind.

### Deterministic limits (MUST)

The current canonical limits are:

```text
service/class/parameter identifier maximum: 256 bytes
generic schema string maximum:           1024 bytes
nested value maximum depth:               16
normalized value maximum nodes:           4096
map maximum keys:                         256
list maximum items:                       512
operation stream maximum operations:      100000
required service maximum entries:         10000
tag-name maximum:                         256 bytes
```

A producing or validating component MUST fail closed when a limit is exceeded.

Limits apply before state can enter an immutable `ContainerDefinitionSet`.

## Service-id policy linkage (MUST)

Declarative definitions MUST use the same Foundation service-id policy as:

- `Container`;
- `ContainerBuilder`;
- `NotFoundException`;
- `TaggedService`.

The canonical policy is:

```text
Coretsia\Foundation\Container\Internal\ContainerServiceIdPolicy
```

The declarative model MUST NOT introduce a second stricter service-id regex.

A valid service id MUST:

- be non-empty;
- be at most 256 bytes;
- be valid UTF-8 under the canonical whitespace check;
- contain no whitespace;
- not be an integer-like decimal string that PHP may coerce to an integer array key.

Diagnostic readability and redaction are separate from syntactic service-id validity.

A syntactically valid but diagnostic-unsafe service id MUST still be redacted according to the Foundation diagnostics policy.

## Parameter-name policy (MUST)

A parameter name MUST:

- be non-empty;
- be at most 256 bytes;
- match the canonical parameter-name pattern;
- have no leading or trailing whitespace;
- contain no control characters;
- not look like an absolute path;
- not look like source code;
- not look like an env reference;
- not look like a sensitive value.

The canonical parameter-name pattern is equivalent to:

```text
[A-Za-z_][A-Za-z0-9_.-]*
```

## Class-reference policy (MUST)

A class reference MUST be a non-leading-backslash class-like name using namespace separators.

It MUST NOT contain `::`.

It MUST NOT be an absolute path or source snippet.

It MUST NOT be one of the reserved pseudo-types or contextual names, including:

```text
array
bool
callable
false
float
int
iterable
mixed
never
null
object
parent
resource
self
static
string
true
void
```

A class reference does not by itself require the class to exist, except where class-method factory validation requires reflection of the factory method.

## Method-name policy (MUST)

A method name MUST use the canonical method pattern:

```text
[A-Za-z_][A-Za-z0-9_]*
```

The current maximum method-name length is 128 bytes.

A method name MUST NOT contain control characters.

## Map-key policy (MUST)

Definition-owned deterministic maps MUST use string keys.

Map keys MUST match the canonical map-key pattern equivalent to:

```text
[A-Za-z_][A-Za-z0-9_.-]*
```

The current maximum map-key length is 128 bytes.

Map keys MUST NOT look like:

- absolute paths;
- source snippets;
- env references;
- sensitive values.

Definition-owned maps MUST be normalized recursively using `strcmp` byte-order key sorting.

List order MUST be preserved.

## Typed value references (MUST)

Typed references are represented in provider code by:

```text
Coretsia\Foundation\Container\Definition\ContainerValueReference
```

The only supported reference constructors are:

```php
ContainerValueReference::service(string $serviceId)
ContainerValueReference::parameter(string $parameterName)
ContainerValueReference::class(string $className)
```

### Service reference

The canonical exported shape is:

```php
[
    'id' => '<service-id>',
    'type' => 'service',
]
```

At source runtime, the reference resolves through `Container::get($id)`.

The following service references resolve to the current Foundation container instance:

```text
Coretsia\Foundation\Container\Container
Psr\Container\ContainerInterface
```

The following service reference resolves to the builder-owned Foundation runtime tag registry in source mode:

```text
Coretsia\Foundation\Tag\TagRegistry
```

`TagRegistry` is a container-owned runtime support seed, not an entrypoint-owned seed.

A provider that references it MUST also declare:

```php
$definitions->requireService(
    TagRegistry::class,
);
```

The provider MUST NOT define or replace the runtime seed through a canonical service operation.

### Parameter reference

The canonical exported shape is:

```php
[
    'name' => '<parameter-name>',
    'type' => 'parameter',
]
```

At source runtime, the reference resolves from the final parameter map for the complete definition set.

A missing parameter reference fails deterministically.

### Class reference

The canonical exported shape is:

```php
[
    'class' => '<class-name>',
    'type' => 'class',
]
```

At source runtime, the reference resolves to the class-name string.

It does not instantiate the class.

### Reference boundary

Provider builder input MUST use `ContainerValueReference` objects.

Raw reference maps supplied through the normal builder argument API are invalid.

An already exported descriptor stream MUST use exact reference maps and MUST NOT contain `ContainerValueReference` objects.

Malformed reference-shaped maps are invalid.

Unknown keys in a reference map are invalid.

Unknown reference types are invalid when the map has an exact reserved reference shape.

References MUST NOT appear in parameter values or tag metadata.

## Definition-set semantics (MUST)

`ContainerDefinitionSet` is immutable.

The operation list is preserved exactly.

`requiredServiceIds()` returns a canonical set represented as a list:

- duplicates removed;
- sorted by byte-order `strcmp`;
- valid Foundation service ids only.

`ContainerDefinitionSet::merge(self ...$sets)` MUST:

- concatenate operation streams in caller-supplied set order;
- preserve operation order within every set;
- deduplicate required service ids;
- reapply all operation and required-service validation;
- reapply global operation and required-service limits.

`merge()` MUST NOT apply service, alias, parameter, or tag semantics eagerly.

Those semantics remain operation-consumer responsibilities.

## Required runtime service ids (MUST)

Providers MAY declare runtime prerequisites through:

```php
ContainerDefinitionBuilder::requireService(string $serviceId)
```

Required ids are declarative completeness requirements.

They are not service operations.

They do not register a service.

They do not alter operation order.

They do not imply autowire.

A provider contribution MUST declare through `requireService()` every canonical service id that may be resolved through `ContainerInterface` as a mandatory or possible edge of the container-owned runtime graph.

This includes deferred resolver and selector lookups whose target is expected to exist in every complete graph supporting that resolution path.

A mode-dependent capability or preflight dependency that is intentionally allowed to be absent is not an unconditional required service id.

Such an optional lookup MUST be explicitly documented by its owner package and MUST fail only at its approved runtime boundary.

This requirement preserves graph topology without adding hidden service-construction operations or expanding the canonical value-reference vocabulary.

A required service id MAY refer to:

- a service defined in the same complete definition set;
- a service defined by another provider contribution in the complete set;
- an allowed external runtime seed.

The canonical production external runtime-seed service-id allowlist is:

```text
Coretsia\Foundation\Container\Container
Psr\Container\ContainerInterface
Coretsia\Foundation\Tag\TagRegistry
Coretsia\Contracts\Config\ConfigRepositoryInterface
Coretsia\Kernel\Module\ModulePlan
Coretsia\Kernel\Runtime\RuntimePathContext
Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput
```

The first three ids are container-owned runtime support ids; the remaining four are the exact entrypoint-owned seed ids supplied by Kernel artifact-only boot.

The Worker contribution requires this subset of entrypoint-owned runtime seeds:

```text
ConfigRepositoryInterface
ModulePlan
RuntimePathContext
```

The Routing contribution requires all four entrypoint-owned runtime seeds: `ConfigRepositoryInterface`, `ModulePlan`, `RuntimePathContext`, and `RuntimeDiagnosticsInput`, together with the existing container-owned `ContainerInterface` and `TagRegistry`. Context ports remain provider-defined aliases, not runtime seeds. No new external runtime seed is introduced.

External-runtime-seed status does not authorize placing seed values into provider output.

A provider consuming `RuntimeDiagnosticsInput` MUST declare `requireService(RuntimeDiagnosticsInput::class)` and use the canonical `ContainerValueReference::service(RuntimeDiagnosticsInput::class)` when supplying it as a service argument. It MUST NOT define or replace the seed, serialize its instance or properties into definition values, or resolve it during definition production. The consuming runtime service reads the authoritative environment and loaded-generation status from the supplied immutable instance.

`ContainerDefinitionContext` remains limited to the compiled Phase B config snapshot. It MUST NOT expose `BootstrapConfig` or the diagnostics input as an additional definition-production input.

A required service id records graph completeness only.

It does not permit eager resolution, hidden fallback construction, or serialization of the runtime seed.

`requireService()` declarations do not prescribe runtime resolution order.

Runtime resolution order remains owned by the consuming factory.

The source `ContainerDefinitionApplier` does not validate final required-service completeness.

Completeness validation belongs to a final graph/runtime-seed-aware validator.

Compiler or orchestration code MUST NOT silently discard required ids.

### Production graph-completeness integration (MUST)

The source `ContainerDefinitionApplier` does not validate final graph completeness.

Kernel production graph compilation MUST validate completeness after all provider definition sets have been merged and normalized into one `DefinitionGraph`.

The final validator is:

```text
Coretsia\Kernel\Container\ContainerGraphCompletenessValidator
```

Service argument references and required-service declarations MAY resolve to:

- a graph-defined service;
- a graph-defined alias terminating in a graph-defined service;
- a canonical external runtime-seed service id.

Alias targets, service-method factory service ids, and tagged service ids MUST resolve only to graph-owned services or aliases terminating in graph-owned services.

Runtime seeds MUST NOT be used as alias targets, service-method factory services, or tagged services.

The final validator MUST additionally reject:

- missing parameter references;
- alias cycles;
- service and alias bindings using the same id;
- runtime-seed overrides;
- compile-host service leakage.

Incomplete provider graphs MUST fail before artifact write or expected-artifact comparison.

## Application-owned definition contribution admission (MUST)

Application-owned definition contribution ownership admission is owned exclusively by the existing:

```text
Coretsia\Kernel\Container\ContainerGraphCompletenessValidator
```

The canonical entrypoint is:

```php
public function validateApplicationContribution(
    ContainerDefinitionSet $definitions,
    int $operationOffset,
): void
```

Application contribution admission MUST occur before definition merging or source definition application.

The production graph compiler MUST validate each application-owned provider definition set before appending it to the ordered provider-set merge.

The source operations host MUST reuse the same admission policy through:

```text
Coretsia\Kernel\Ops\KernelOpsSourceDefinitionProviderAdapter
```

The source adapter MUST preserve the complete shared operation stream.

During captured provider registration, immediate application contribution admission MUST receive only the current provider's declarative operations and provider-local required-service declarations, with `operationOffset = 0`.

Required-service declarations made by preceding providers MUST NOT appear in the local admission input unless explicitly declared again by the current provider.

Provider-local validation MUST NOT remove shared declarations, alter operation order, or execute the provider more than once.

Application ownership admission MUST NOT mutate, canonicalize, normalize, or rewrite admitted descriptor values.

The ownership admission policy examines every contributed descriptor operation.

Service-bearing operations include:

- `service.class`;
- `service.factory.class-method`;
- `service.factory.service-method`;
- `alias`;
- `tag`.

Parameter operations remain subject to the existing Foundation parameter-name and deterministic-value policies.

The admission policy MUST protect:

- canonical runtime seed service identities;
- `BootstrapConfig`;
- `EnvRepositoryInterface`;
- registered Kernel compile-host service identities;
- protected source-operations-host identities;
- forbidden compile-host and source-operations-host implementation class identities.

`ArtifactRuntimeInputResolver` is included in the protected compile-host identity policy as a non-registered pre-runtime-only facade.

Service identity comparison and PHP class identity comparison have distinct semantics:

- service ids, service-definition ids, alias ids, and tagged service ids are compared exactly and case-sensitively;
- PHP implementation class identities and class-method factory class identities are compared using case-insensitive class-name identity.

Application-owned service definitions MUST NOT bind or shadow protected service identities.

Application-owned aliases MUST NOT define protected alias identities or terminate at protected identities.

Application-owned tags MUST NOT target protected service identities.

Application-owned class-service definitions and class-method factory definitions MUST NOT use forbidden compile-host or source-operations-host implementation classes.

Application contribution admission MUST reject direct protected alias targets and protected service-method factory service identities before source definition application.

Application-owned nested service argument references and required-service declarations MUST NOT name `BootstrapConfig`, `EnvRepositoryInterface`, registered Kernel compile-host service identities, or protected source-operations-host identities.

Canonical runtime seed ids remain permitted in service argument references and required-service declarations. They MUST NOT be used as alias targets or service-method factory services.

Every contributed operation MUST pass ownership admission before binding collision semantics are applied. A later service, alias, or parameter contribution MUST NOT hide an inadmissible earlier application contribution.

Foundation later-binding-wins semantics remain authoritative exclusively for admitted service, alias, and parameter binding contributions.

Foundation first-wins tag deduplication remains authoritative for admitted tag contributions.

Application-owned providers MAY declare legitimate references to canonical runtime seed services through existing service argument references and `requireService()` declarations.

Such references do not authorize defining, replacing, aliasing, tagging, or using runtime seeds as service-method factory targets.

Application contribution ownership admission and final compiled graph completeness validation are separate responsibilities.

Final graph completeness remains responsible for graph-owned binding existence, alias-chain resolution, and complete required-service validation.

After all provider definition sets have been merged and normalized, `ContainerGraphCompletenessValidator::validate()` remains authoritative for:

- service-reference completeness;
- parameter-reference completeness;
- alias target completeness and cycle rejection;
- service-method factory target completeness;
- tagged service target completeness;
- required-service completeness;
- runtime-seed override rejection;
- compile-host leakage rejection.

Native module-owned provider definitions and protected Kernel compile-host source-host wiring remain subject to their respective canonical ownership boundaries.

No additional protected-service registry, application-specific validator, or independent graph compilation mechanism is permitted.

## Console provider registration and contribution admission (MUST)

Kernel owns actual provider registration admission through the existing `ContainerGraphCompletenessValidator`.

`validateProviderRegistrations()` consumes the exact ordered `ContainerProviderPlan`, corresponding provider-local registration evidence, and the selected composition's Console state.

Each registration evidence record contains:

```text
definitions
imperativeOperations
```

`definitions` is the provider-local immutable `ContainerDefinitionSet`, including that provider's required-service declarations.

`imperativeOperations` contains the actual immediate registration operations captured by Foundation source registration. Production compiled definition collection supplies an empty imperative operation list.

Every evidence record MUST correspond to exactly one provider-plan entry by its ordered position.

### Source and compiled registration provenance

Source-host composition MUST capture actual registrations through `ContainerBuilder::registerProviders()` before applying the complete shared declarative definition set.

Immediate registrations and declarative operations MUST retain their actual provider association.

Immediate source tag claims MUST be captured before `TagRegistry` duplicate collapse can discard their evidence.

The admission policy evaluates immediate operations in provider order before the declarative operation stream, preserving canonical source application semantics.

Direct mutable access to the tag registry MUST NOT bypass observed provider registration.

Production graph compilation MUST obtain the equivalent registration evidence directly from each provider's actual canonical definition set before merging.

For each actual `cli.command` registration, Kernel MUST derive trusted origin from the corresponding admitted provider-plan entry.

Provider origin MUST NOT be supplied by command tag metadata or inferred from service-id naming conventions.

Console composition MUST reject:

- the same command service id claimed by different providers;
- replacement of a claimed command binding by a different provider, including replacement without repeating the command tag;
- command alias chains that cross conflicting provider ownership;
- command bindings that resolve to protected runtime seeds or source-host identities;
- invalid declarative service/alias binding collisions;
- declarative command tags or aliases depending exclusively on imperative source-host bindings.

The directly registered source-only Kernel Ops command bindings are admitted through actual native provider evidence without introducing their definitions into the compiled graph.

Repeated admitted tag claims within the same provider origin retain Foundation first-wins behavior.

Admission MUST preserve unrelated native and application-owned service override semantics.

### Console contribution definition ownership

Both `contribution` and `project-contribution` entries MUST use declarative provider definitions and pass the canonical contribution ownership restrictions.

Console contributions MUST NOT:

- register imperative operations;
- define or replace Core contracts, Foundation, Kernel, or PSR service identities;
- define or replace reserved Kernel or Foundation parameter namespaces;
- replace service bindings or parameters owned by another provider;
- register non-`cli.command` tags;
- import foreign runtime configuration or unrelated runtime service graphs.

Every contributed service, alias, and parameter MUST belong to the actual command dependency topology.

Required-service declarations and command dependency references MUST be satisfiable by canonical declarative bindings or explicitly permitted runtime seeds.

Graph-owned alias targets and service-method factory services MUST terminate in valid declarative graph bindings.

Console contributions MUST NOT satisfy their dependency requirements through source-only imperative bindings.

Contribution ownership admission MUST occur before definition merging or source definition application.

Final compiled graph completeness validation remains mandatory and MUST NOT be replaced by registration-origin or contribution admission.

Non-Console composition MUST NOT admit Console contribution entries or calculate a Console command origin projection.

### Protected command availability context

The read-only availability port is:

```text
Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface
```

Kernel-owned Console composition supplies:

```text
Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext
```

The context exposes effective project membership through `projectTargets()` and trusted origin through `originForService(string $serviceId)`.

Its membership comes from the authoritative `ModuleResolution`; its service origins come exclusively from actual admitted registration evidence.

A provider MUST NOT define, replace, alias, tag, or construct either protected availability-context service identity through its own provider definitions.

Provider operations MUST NOT use either protected identity as a service-method factory service or alias target.

Providers MAY consume the canonical context through permitted service argument references and required-service declarations.

The following parameter identities are reserved exclusively for the canonical Kernel Console availability definition contribution:

```text
kernel.console.project_targets
kernel.console.service_origins
kernel.console.provider_plan
```

Provider contributions MUST NOT define or replace these parameters.

Source-host composition validates the canonical target and origin records and installs the immutable context under both the concrete implementation identity and the public Contracts port.

Production graph compilation validates the same constructor record representation and contributes the context service, port alias, and normalized identity parameters through the canonical definition model.

The context is not an external artifact-runtime seed.

Source and compiled composition MUST preserve equivalent declarative command registration, trusted origin, effective project membership, and owner-enabled target membership. The source-only Kernel Ops registrations remain separate from compiled declarative command definitions.

The context does not discover commands, execute providers, or calculate CLI catalog presentation or command applicability.

CLI scope validation, effective command availability, and public command descriptor semantics are owned by `docs/ssot/tags.md`.

Foundation MUST NOT interpret trusted command origins, Console contribution policy, or command applicability.

## Source-runtime adapter (MUST)

The source-runtime adapter is:

```text
Coretsia\Foundation\Container\Definition\ContainerDefinitionApplier
```

It is an internal Foundation adapter.

External runtime code SHOULD call:

```php
$containerBuilder->applyDefinitions($completeSet);
```

External code SHOULD NOT invoke `ContainerDefinitionApplier` directly.

The adapter converts the canonical set into Foundation source-container calls through:

```text
ContainerBuilder::factory(...)
ContainerBuilder::set(...)
ContainerBuilder::tag(...)
```

Source-container factory closures created by the adapter are implementation details.

They MUST NOT be written back into the canonical set or descriptor stream.

This rule does not prohibit runtime factories or services from creating execution callbacks during runtime service construction or execution, after canonical definition production has completed.

Such callbacks remain runtime behavior and must never be copied back into canonical definitions.

### One-complete-set rule (MUST)

One `ContainerBuilder` may apply exactly one complete declarative definition set.

Repeated calls to `applyDefinitions()` on the same builder MUST fail deterministically.

Multiple provider contributions MUST first be aggregated through:

- one shared `ContainerDefinitionBuilder`; or
- `ContainerDefinitionSet::merge(...)`.

This is required so final parameter values do not depend on per-provider application grouping.

For source provider registration, `ContainerBuilder::register()` and `registerProviders()` MUST aggregate a declarative batch through one shared definition builder and one shared definition context.

Providers MUST execute in exact caller-supplied order.

The owner of the shared collection MUST finalize one complete definition set and apply it once through `applyDefinitions()`.

Captured provider registration MAY build immutable intermediate snapshots solely to extract provider-local registration evidence for admission.

Provider-local snapshots MUST NOT be applied independently.

Immediate contribution admission and complete batch admission MUST preserve the shared definition builder, the complete ordered descriptor stream, and the final deduplicated required-service set.

A declarative registration batch MUST NOT contain imperative-only providers.

An imperative-only registration batch MUST NOT contain declarative providers.

A mixed batch MUST fail before any provider executes.

A second declarative batch or standalone declarative provider application on the same builder MUST fail before provider or compile-host registration mutates the builder.

### Source application order (MUST)

The adapter MUST:

1. read the complete ordered descriptor stream;
2. calculate the final later-wins parameter map;
3. iterate operations in semantic order;
4. register service factories, aliases, and tags;
5. skip parameter operations during the registration pass because their final values were already collected.

The adapter MUST NOT globally sort operations.

## Source runtime factory semantics (MUST)

### Class service

The adapter resolves argument references and instantiates the configured class through reflection.

The class must be instantiable.

### Class-method factory

The adapter resolves argument references and invokes the validated public non-abstract static method.

### Service-method factory

The adapter resolves the factory service through the Foundation container.

If the requested factory service id itself is missing, runtime failure uses the missing-factory-service classification.

If the factory service exists but fails because one of its nested dependencies is missing or another resolution failure occurs, runtime failure uses the factory-service-resolution-failed classification.

The resolved factory service must be an object.

The invoked method must be public, non-static, and non-abstract.

### Service-reference failures

A service-reference resolution failure must use a safe Foundation container reason token and preserve the causal throwable through `previous`.

The public reason token MUST NOT include the referenced service id or previous throwable message.

## Definition-validation failures (MUST)

Invalid canonical definitions use:

```text
Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException
```

The stable error code is:

```text
CORETSIA_CONTAINER_DEFINITION_INVALID
```

The stable public message token is:

```text
container-definition-invalid
```

The allowed reasons are:

```text
definition-invalid
reference-invalid
provider-invalid
required-service-invalid
```

The public exception message MUST be:

```text
CORETSIA_CONTAINER_DEFINITION_INVALID: container-definition-invalid
```

The public message and reason MUST NOT contain:

- service ids;
- class names;
- method names;
- raw arguments;
- parameter values;
- tag metadata;
- config values;
- filesystem paths;
- source snippets;
- environment values;
- secrets;
- throwable messages;
- previous throwable messages.

A causal throwable MAY be retained through `previous` for in-process debugging, but its message MUST NOT be copied into the public token or reason.

## Security and redaction (MUST)

Definition production, normalization, application, and diagnostics MUST prefer safe tokens, bounded counts, safe ids, and omission over raw values.

The canonical model and its public failures MUST NOT expose:

- raw config values;
- raw env values;
- dotenv values;
- credentials;
- tokens;
- private keys;
- cookies;
- authorization headers;
- request or response bodies;
- raw queue payloads;
- raw SQL;
- absolute paths;
- local usernames;
- hostnames;
- process ids;
- stack traces;
- throwable messages;
- private customer data;
- PII.

Service-id diagnostic redaction remains owned by the Foundation diagnostics policy in `docs/ssot/di-tags-and-middleware-ordering.md`.

Syntactic service-id validity MUST NOT be confused with diagnostic readability.

## Production-path boundary (MUST)

The canonical model and source adapter define source-runtime application.

Foundation, Kernel, Routing, Worker, and target-local application composition use provider-owned canonical definitions.

Production artifact compilation, configuration hashing, and cache verification consume provider-produced canonical definitions through the same graph-production mechanism.

The active production path is:

```text
one compile / hash / verify operation
    -> one ModuleResolution
    -> one compiled and validated Phase-B configuration
    -> authoritative BootstrapConfig::applicationRoot()
    -> RuntimeContainerGraphCompiler::compile()
        -> ContainerProviderPlanResolver::resolve()
        -> one ordered ContainerProviderPlan
        -> ordered native runtime provider definition collection
        -> ordered admitted Console contribution definition collection, only for Console
        -> ordered selected-target application provider definition collection
        -> provider-local contribution ownership admission
        -> actual provider registration and command origin admission
        -> canonical Console availability definition contribution, only for Console
        -> ordered ContainerDefinitionSet merge
        -> ContainerCompiler
        -> DefinitionGraph
        -> ContainerGraphCompletenessValidator
```

`ContainerProviderPlanResolver` consumes the same `ModuleResolution` snapshot and the authoritative application root.

The selected application target is obtained from the same `ModulePlan` snapshot.

Application provider declarations are evaluated only after successful Phase-B configuration validation by the owning production operation.

`ArtifactCompiler`, `CacheVerifier`, and the configuration-hashing operation MUST use the same canonical graph-production policy.

Kernel source operations hosting MUST resolve the same canonical provider plan after successful selected-target Phase-B validation.

It MUST preserve native runtime provider order, admitted Console contribution order for Console composition, and exact selected-target application provider order.

Source and compiled collection MUST reuse the same declarative provider definitions, contribution admission policy, and trusted command origin association.

Neither source-host composition nor production graph compilation may introduce a second provider discovery or registration mechanism.

No operation may reread Composer installed metadata independently to reconstruct the module provider plan.

Other `ServiceProviderInterface` implementations MAY remain imperative when they do not implement `ContainerDefinitionProviderInterface`, but an imperative-only provider cannot enter a production `ContainerProviderPlan`.

The canonical model is not a second production runtime boot path.

Production artifact-only runtime boot MUST continue to follow `docs/ssot/compiled-container.md`.

Production boot MUST NOT read `apps/providers.php`, execute declarative providers, or use the source model as a fallback when a compiled artifact is missing or invalid.

A resolved `ContainerProviderPlan`:

- identifies and orders native runtime providers, admitted Console contribution providers, and selected-target application providers;
- retains canonical provider origin and enabled-target membership;
- contains no provider instances;
- contains no definition operations;
- does not authorize a second Composer metadata read;
- does not become a runtime service or an independent artifact payload.

`RuntimeContainerGraphCompiler` owns provider instantiation and definition collection after provider planning.

Collection MUST consume the exact plan entry order and the same `ModuleResolution` snapshot.

Each provider MUST be instantiated only at its ordered production definition-collection step.

Provider declarations influence the canonical graph through admitted provider-produced definitions and, for Console composition, the normalized provider and trusted command-origin identity represented by the canonical availability definition contribution.

Provider-plan objects, complete project module plans, independent provider inventories, and declaration file paths MUST NOT become separate fingerprint inputs.

Console availability identity participates in the existing canonical graph fingerprint through deterministic definition values, not a second graph or fingerprint mechanism.

### Active Worker compilation boundary (MUST)

`WorkerServiceProvider::define()` provides the canonical closure-free Worker runtime contribution.

When `WorkerServiceProvider` is declared by an enabled module, production artifact compilation MUST:

- resolve it through `ContainerProviderPlanResolver`;
- instantiate it only at its ordered collection step;
- invoke its canonical `define()` implementation;
- merge its definition set with the other enabled provider sets;
- validate the final graph before artifact write.

The active boundary is:

- source mode applies the Worker provider contribution;
- production compile mode consumes the same Worker provider contribution;
- provider-plan resolution itself does not instantiate providers;
- `RuntimeContainerGraphCompiler` performs ordered provider execution;
- artifact-only boot does not execute Worker providers as fallback;
- no parallel Worker descriptor source is allowed.

## Non-goals / Clarifications (MUST)

- This document does not define `container@1` payload fields.
- This document does not define the global artifact envelope.
- This document does not define Kernel `DefinitionGraph` internals.
- This document does not require every `ServiceProviderInterface` implementation to implement `ContainerDefinitionProviderInterface`.
- This document does not make provider execution part of artifact-only runtime boot.
- The Foundation source adapter does not validate final required-service completeness; Kernel production graph compilation does.
- This document does not own module-provider ordering; it consumes the order resolved under ADR-0024 when compile-time orchestration supplies one.
- This document does not own installed manifest discovery or `ModuleResolution` construction; it defines the canonical provider-plan consumption, entry semantics, and contribution admission boundaries.
- This document does not instantiate providers during provider-plan resolution.
- This document does not define config merge order.
- This document does not define config provenance.
- This document does not define tag identifier ownership rows.
- This document does not define middleware slot contents.
- This document does not define reset orchestration.
- This document does not allow runtime object references in definition values.
- This document does not treat callable-shaped list data as executable behavior.
- This document does not allow closures to cross into descriptor streams or artifacts.

## Correct usage examples

### Producing one definition set

```php
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;

$context = new ContainerDefinitionContext($compiledConfig);
$definitions = new ContainerDefinitionBuilder();

$definitions
    ->parameter('app.name', 'Coretsia')
    ->classService(
        id: AppService::class,
        class: AppService::class,
        arguments: [
            ContainerValueReference::parameter('app.name'),
        ],
    )
    ->tag(
        tag: 'app.service',
        serviceId: AppService::class,
    );

$set = $definitions->build();
```

The builder preserves call order and returns an immutable set.

### Applying one complete set in source mode

```php
$container = new ContainerBuilder($compiledConfig)
    ->applyDefinitions($set)
    ->build();
```

The complete set is applied once.

### Registering declarative providers in source mode

```php
$container = new ContainerBuilder($compiledConfig)
    ->register(
        new FoundationServiceProvider(),
        new KernelServiceProvider(),
        new WorkerServiceProvider(),
    )
    ->build();
```

All three providers contribute to one shared definition builder in deterministic caller-supplied order.

The complete definition set is built and applied once.

### Consuming an ordered provider plan in compile mode

Production compilation receives one `ModuleResolution`, one validated compiled Phase-B configuration snapshot, and the authoritative application root.

The canonical entrypoint is:

```php
$graph = $runtimeContainerGraphCompiler->compile(
    moduleResolution: $moduleResolution,
    compiledConfig: $compiledConfig,
    applicationRoot: $applicationRoot,
);
```

The compiler resolves exactly one provider plan:

```text
ModuleResolution + authoritative application root
    -> ContainerProviderPlanResolver
    -> ContainerProviderPlan
```

The plan contains native runtime providers, admitted Console contribution providers when composing Console, and selected-target application providers.

For every planned provider entry, orchestration MUST:

1. instantiate the provider only at its ordered collection step;
2. create one fresh `ContainerDefinitionBuilder`;
3. invoke the canonical `define()` contribution with the shared compiled-config context;
4. build one immutable provider definition set;
5. validate application-owned contribution ownership when the plan entry is application-owned;
6. retain the definition set as ordered provider-local registration evidence.

After all planned providers contribute, orchestration validates the complete registration evidence through `ContainerGraphCompletenessValidator::validateProviderRegistrations()`.

For Console composition, orchestration appends the canonical availability-context definition set containing normalized effective project membership, trusted command origins, and ordered admitted provider identity.

Orchestration then merges the complete admitted definition sets:

```php
$completeSet = ContainerDefinitionSet::merge(
    ...$providerDefinitionSets,
);
```

It then delegates:

```text
complete ContainerDefinitionSet
    -> ContainerCompiler
    -> DefinitionGraph
    -> ContainerGraphCompletenessValidator
```

It MUST NOT:

- sort `ContainerProviderPlan::providerClasses()`;
- reorder native module-declared providers;
- reorder admitted Console contribution owner groups or their provider declarations;
- reorder selected-target application providers;
- reorder provider definition sets before merge;
- apply provider sets independently;
- reread Composer metadata;
- reread application provider declaration metadata as an independent fingerprint input;
- re-run `ModuleResolutionOrchestrator` or pure `ModulePlanResolver`;
- place provider objects into `ContainerDefinitionSet`;
- bypass application or Console contribution ownership admission;
- bypass actual provider registration and trusted command origin admission;
- bypass final completeness validation.

### Combining already-built definition sets

```php
$completeSet = ContainerDefinitionSet::merge(
    $firstProviderSet,
    $secondProviderSet,
    $thirdProviderSet,
);

$containerBuilder->applyDefinitions($completeSet);
```

Set order and operation order are preserved.

Source provider registration SHOULD prefer one shared builder. Production compile orchestration intentionally builds one immutable set per planned provider and merges those sets in plan order.

### Preserving alias target lifecycle

```php
$definitions
    ->classService(
        id: RequestScopedService::class,
        class: RequestScopedService::class,
        shared: false,
    )
    ->alias(
        alias: 'request.service',
        serviceId: RequestScopedService::class,
    );
```

Repeated alias resolution delegates repeatedly to the non-shared target.

## Incorrect usage examples

### Returning a runtime closure from a declarative provider

```php
$definitions->parameter(
    'factory',
    static fn (): object => new Service(),
);
```

This is forbidden.

Executable behavior must use an explicit service construction kind.

### Passing a raw reference map through the builder API

```php
$definitions->classService(
    id: Consumer::class,
    class: Consumer::class,
    arguments: [
        ['id' => Dependency::class, 'type' => 'service'],
    ],
);
```

This is forbidden at the provider builder boundary.

Provider code must use:

```php
ContainerValueReference::service(Dependency::class)
```

### Applying one set per provider

```php
$containerBuilder->applyDefinitions($firstProviderSet);
$containerBuilder->applyDefinitions($secondProviderSet);
```

This is forbidden.

Provider contributions must be combined before one application.

### Sorting descriptor operations

```php
$operations = $set->toDescriptorStream();

usort(
    $operations,
    static fn (array $left, array $right): int =>
        strcmp((string) $left['kind'], (string) $right['kind']),
);
```

This is forbidden.

Sorting changes collision, parameter, and tag semantics.

## Test evidence

The canonical model SHOULD be locked by tests covering:

```text
packages/core/foundation/tests/Contract/ContainerDefinitionSetRejectsRuntimeValuesContractTest.php
packages/core/foundation/tests/Contract/ContainerDefinitionSetIsDeterministicContractTest.php
packages/core/foundation/tests/Integration/ContainerDefinitionApplierPreservesLaterBindingTest.php
packages/core/foundation/tests/Integration/ContainerDefinitionApplierPreservesTagFirstWinsTest.php
packages/core/foundation/tests/Integration/ContainerDefinitionApplierPreservesSharedLifecycleTest.php
```

Kernel module-resolution and provider-plan behavior MUST additionally be locked by:

```text
packages/core/kernel/tests/Contract/ComposerManifestReaderPreservesProviderOrderContractTest.php
packages/core/kernel/tests/Integration/ModuleResolutionContainsManifestAndPlanTest.php
packages/core/kernel/tests/Integration/ContainerProviderPlanUsesTopologicalModuleOrderTest.php
packages/core/kernel/tests/Integration/ContainerProviderPlanPreservesDeclaredProviderOrderTest.php
packages/core/kernel/tests/Integration/ContainerProviderPlanRejectsDuplicateProviderTest.php
packages/core/kernel/tests/Integration/ContainerProviderPlanRejectsNonDefinitionProviderTest.php
```

Application provider declaration and source/compiled parity:

```text
packages/core/kernel/tests/Integration/ApplicationProviderDeclarationAdmissionTest.php
packages/core/kernel/tests/Integration/ContainerProviderPlanIncludesApplicationProvidersTest.php
packages/core/kernel/tests/Integration/ApplicationProviderSourceCompiledParityTest.php
```

Console provider planning, registration admission, composition, and source/compiled parity:

```text
packages/core/kernel/tests/Unit/ContainerProviderPlanConsoleContributionTest.php
packages/core/kernel/tests/Contract/ConsoleProviderOriginAdmissionContractTest.php
packages/core/kernel/tests/Integration/ConsoleContributionProviderCompositionTest.php
packages/core/kernel/tests/Integration/ConsoleContributionSourceCompiledParityTest.php
packages/core/kernel/tests/Integration/ConsoleContributionFingerprintTest.php
packages/platform/http/tests/Contract/HttpConsoleServiceProviderContractTest.php
packages/platform/routing/tests/Contract/RoutingConsoleServiceProviderContractTest.php
packages/platform/worker/tests/Contract/WorkerConsoleServiceProviderContractTest.php
packages/platform/worker/tests/Integration/WorkerCommandUsesWorkerTargetHostTest.php
```

Configured artifact runtime input resolution:

```text
packages/core/kernel/tests/Integration/ArtifactRuntimeInputResolverTest.php
```

Kernel production runtime-graph compilation MUST additionally be locked by:

```text
packages/core/kernel/tests/Integration/RuntimeContainerGraphCompilerUsesProviderPlanTest.php
packages/core/kernel/tests/Integration/RuntimeContainerGraphCompilerRejectsMissingRequiredServiceTest.php
packages/core/kernel/tests/Integration/RuntimeContainerGraphCompilerAcceptsRuntimeSeedReferencesTest.php
packages/core/kernel/tests/Integration/RuntimeContainerGraphCompilerRejectsRuntimeSeedOverrideTest.php
packages/core/kernel/tests/Integration/ArtifactCompilerUsesProductionContainerGraphTest.php
packages/core/kernel/tests/Integration/CacheVerifierUsesSameContainerGraphAsCompilerTest.php
```

Foundation, Kernel, and Worker provider integration SHOULD additionally be locked by:

```text
packages/core/foundation/tests/Integration/FoundationProviderSourceDefinitionsParityTest.php
packages/core/kernel/tests/Integration/KernelProviderSourceDefinitionsParityTest.php
packages/platform/worker/tests/Contract/WorkerProviderDefinitionsContainNoClosuresContractTest.php
packages/platform/worker/tests/Integration/WorkerProviderSourceDefinitionsParityTest.php
packages/platform/worker/tests/Integration/CompiledWorkerGraphContainsRequiredRuntimeServicesTest.php
packages/core/kernel/tests/Contract/KernelCompileHostServicesAreNotRuntimeDefinitionsContractTest.php
```

Worker lazy-resolution and runtime-seed behavior SHOULD additionally be locked by:

```text
packages/platform/worker/tests/Integration/WorkerStartCommandResolvesSupervisorLazilyTest.php
packages/platform/worker/tests/Integration/WorkerTaskSourceResolverSelectsServiceLazilyTest.php
packages/core/kernel/tests/Unit/RuntimePathContextValidationTest.php
```

Parity tests MUST compare:

```text
service ids
aliases
tags
shared flags
```

between source registration and canonical provider definitions.

Additional tests SHOULD cover:

- exact operation shapes;
- unknown operation rejection;
- malformed reference rejection;
- raw reference-map rejection at the builder boundary;
- descriptor reference-map acceptance at the validated-state boundary;
- deterministic nested map sorting;
- operation-order preservation after merge;
- required-service-id sorting and dedupe;
- one-complete-set application;
- parameter references using final later-wins values;
- alias preservation of non-shared target lifecycle;
- class-method factory validation;
- service-method factory runtime validation;
- missing factory service versus nested dependency failure;
- safe deterministic public exceptions;
- shared service-id and tag-name policy parity between imperative and declarative paths;
- declarative providers sharing one builder and context;
- one final build and application for a provider batch;
- mixed provider-registration mode rejection before execution;
- second declarative application rejection before mutation;
- one installed-manifest read per module-resolution run;
- `ModuleResolution` manifest/plan snapshot identity;
- topological module order in `ContainerProviderPlan`;
- declared provider order within each module;
- no provider FQCN sorting;
- no provider instances in `ContainerProviderPlan`;
- duplicate provider rejection;
- non-definition-provider rejection;
- `ContainerProviderPlanResolver` remaining outside runtime definitions;
- `ModulePlan` remaining free of provider metadata;
- Foundation runtime service parity;
- Kernel runtime service parity;
- Worker runtime service parity;
- absence of Worker Bootstrap classes and Worker-owned Stable JSON services from the Worker runtime graph and required-service set;
- Worker provider output containing no closures;
- `WorkerSupervisorInterface` lazy-resolution ordering;
- Worker runtime definitions containing only canonical lifecycle services and no duplicate control-server abstractions;
- presence of the native `WorkerSupervisorInterface` alias and native supervisor-resolution dependencies;
- absence of command-side control-client definitions, aliases, and required-service declarations from the native Worker provider;
- absence of Routing and Worker command registrations from their respective native runtime providers;
- presence of the actual admitted Routing command definitions and tags through `RoutingConsoleServiceProvider`;
- rejection of Routing command execution from non-Console and artifact-runtime hosts before destination source-host composition, while preserving lazy command construction and source/compiled definition parity;
- presence of the actual admitted Worker startup command through `WorkerConsoleServiceProvider`;
- presence of the actual admitted Worker lifecycle commands through `WorkerLifecycleConsoleServiceProvider`;
- exclusive lifecycle-provider ownership of `WorkerControlClient`, `WorkerControlClientInterface`, and its required-service declaration;
- independent lifecycle command composition without the native Worker runtime graph;
- non-conflicting native Worker runtime and Console lifecycle service identities;
- canonical Worker destination configuration, module participation, runtime paths, and child artifact root;
- exact lazy selected-driver resolution without process-driver tags;
- lazy exact-one selection of only the matching task-source service;
- `RuntimePathContext::class` remaining visible as a required service id;
- `RuntimeDiagnosticsInput::class` being accepted as an external required service id and service argument reference without becoming a canonical definition;
- runtime context path values remaining absent from definition values, artifact payload values, and fingerprint input;
- production artifact compilation consuming complete provider-produced definition sets;
- compile and verify using the same graph-production path;
- incomplete graphs failing before artifact write or expected-artifact comparison;
- runtime seed overrides failing deterministically;
- missing service, parameter, factory-service, alias, tag, and required-service edges failing deterministically;
- Kernel compile-host ids being absent from runtime definition operations and compiled graph topology;
- mandatory and possible container-owned graph lookups resolved through `ContainerInterface` having matching required-service declarations;
- external task-source implementations remaining lazy and absent from canonical built-in Worker definitions;
- authoritative application-root provider declaration provenance;
- absent application provider declaration preserving module-only composition;
- invalid and unreadable application provider declaration failure;
- complete declaration shape validation before selected-target class admission;
- no autoloading of unselected-target provider classes;
- selected-target provider class identity and instantiability validation;
- exact selected-target application provider declaration order;
- exact six-key provider-plan entry shape and canonical origin kinds;
- actual successful owner-enabled target membership;
- canonical Console contribution owner-group ordering and provider declaration order;
- exact contribution and application `moduleOrder` values when native modules declare no providers;
- terminal application provider ordering after native runtime and admitted Console contribution providers;
- contiguous application provider ordering metadata;
- case-insensitive provider identity uniqueness across all selected provider tiers;
- independent provider-local required-service capture and complete shared definition-set application;
- cross-origin command claim and binding replacement rejection before catalog construction;
- rejection of provider definitions or tags targeting protected availability-context identities;
- preservation of source-only Kernel Ops registrations outside the compiled graph;
- source/compiled equivalence of declarative command origin and availability;
- canonical graph identity changes when normalized Console provider or origin inputs change;
- absence of foreign target runtime or configuration imports through Console contributions;
- provider class sharing across independent application targets;
- no provider instances in `ContainerProviderPlan`;
- application provider source/compiled definition parity;
- application contribution ownership validation before source application and compile-time merging;
- exact service identity comparison and case-insensitive PHP class identity admission;
- forbidden compile-host and source-operations-host implementation identities;
- protection of `ArtifactRuntimeInputResolver` without source-host service registration;
- `KernelOpsHostSeedConfigLoader` reuse without runtime registration or runtime seed creation;
- no application declaration path or provider-plan metadata in independent fingerprint inputs;
- artifact-only boot without application provider declaration loading or source provider execution.

## Runtime acceptance scenario

When a declarative runtime provider contributes canonical container definitions:

1. source orchestration supplies an already-compiled Phase-B config snapshot;
2. source orchestration creates one shared `ContainerDefinitionContext`;
3. declarative providers run in deterministic caller-supplied or resolved provider order;
4. Foundation, Kernel, Routing, and Worker providers contribute through the canonical definition model;
5. application composition roots contribute their selected target-local definitions through the same canonical provider SPI;
6. ordinary application-owned helper classes may contribute definitions through the existing builder and context;
7. the shared source definition batch is applied once;
8. Kernel compile-host services and runtime-only seeds remain outside runtime definition contributions;
9. service, alias, and parameter collisions use later-wins behavior for admitted operations;
10. admitted duplicate tag pairs use first-wins behavior;
11. source-container factory closures created for definition application exist only inside the Foundation adapter;
12. runtime execution callbacks remain outside canonical definition values and generated artifacts;
13. canonical source-host composition captures provider-local registration evidence and admits application-owned and Console contributions before shared definition application, then installs the protected availability context for Console;
14. production compile-time orchestration obtains one `ModuleResolution`, one validated compiled Phase-B configuration, and the authoritative application root;
15. `ContainerProviderPlanResolver` resolves one ordered provider plan from that snapshot and root;
16. native runtime providers retain target-local module topological order and declared provider order;
17. admitted Console contribution providers follow native providers in canonical owner-module and declaration order; selected-target application providers form the terminal group;
18. provider entries retain canonical origin, enabled-target membership, and ordering metadata; application-owned entries use `moduleId = null`;
19. provider planning creates no provider instances;
20. `RuntimeContainerGraphCompiler` instantiates providers in exact plan order and invokes the same canonical declarative contributions;
21. application-owned and Console contributions pass ownership admission, and actual provider registration evidence is validated before definition merging;
22. one immutable definition set is built per provider; the canonical availability definition set is appended for Console composition, and all sets are merged in exact order;
23. `ContainerCompiler` produces one deterministic `DefinitionGraph`;
24. `ContainerGraphCompletenessValidator` rejects incomplete runtime topology before artifact write or expected-artifact comparison;
25. `ArtifactCompiler`, configuration hashing, and `CacheVerifier` consume the same canonical graph-production path;
26. production artifact-only boot consumes approved compiled artifacts without reading application provider declarations or running source providers as fallback.

Steps 1–13 describe source-runtime definition application and application composition.

Steps 14–25 describe the active production graph-compilation flow.

Step 26 describes the separate artifact-only runtime boot boundary.

## Cross-references

- [SSoT Index](./INDEX.md)
- [DI Container, Tags, and Middleware Ordering](./di-tags-and-middleware-ordering.md)
- [Compiled Container Payload and Artifact-Only Boot Semantics](./compiled-container.md)
- [Routing Artifact SSoT](./routing-artifact.md)
- [Context Store SSoT](./context-store.md)
- [Process-Exec Descriptor Safety](./process-exec-descriptor-safety.md)
- [Worker Process Bootstrap SSoT](./worker-process-bootstrap.md)
- [JSON-like Runtime Values](./json-like-runtime-values.md)
- [Artifact Header and Schema Registry](./artifacts.md)
- [Config Merge Order](./config-merge-order.md)
- [Kernel Bootstrap Phase A](../adr/ADR-0023-kernel-bootstrap-phase-a.md)
- [ADR-0030: Canonical Runtime Container Definitions](../adr/ADR-0030-canonical-runtime-container-definitions.md)
- [ADR-0032: Process-Exec Descriptor Safety](../adr/ADR-0032-process-exec-descriptor-safety.md)
- [ADR-0017: Persistent worker supervisor and application worker](../adr/ADR-0017-persistent-worker-supervisor-application-worker.md)
- [Worker Architecture](../architecture/worker.md)
- [Modules and Manifests](./modules-and-manifests.md)
- [ADR-0024: Kernel Module Plan Resolution](../adr/ADR-0024-kernel-module-plan-resolution.md)
