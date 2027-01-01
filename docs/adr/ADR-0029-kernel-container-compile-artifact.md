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

# ADR-0029: Kernel compiled container artifact

```yaml
status: accepted
owner: core/kernel
```

## Context

This decision defines the Kernel-owned compiled-container payload for the `container@1` artifact identity.

The global artifact registry contains the Kernel-owned `container@1` artifact identity. That registry, the canonical artifact envelope, canonical header fields, and deterministic serialization law are owned by:

```text
docs/ssot/artifacts.md
```

Kernel-produced `container@1` artifacts use compiled-container semantics:

```text
kind = compiled
compiled = true
```

The payload law and artifact-only runtime boot semantics are owned by:

```text
docs/ssot/compiled-container.md
```

Kernel artifact production, fingerprint behavior, artifact writing, and cache verification linkage remain owned by:

```text
docs/ssot/artifacts-and-fingerprint.md
docs/ssot/cache-verify.md
```

Foundation container ordering, binding collision behavior, tag ordering, and tag dedupe semantics remain Foundation-owned and are referenced by compiled-container semantics rather than redefined here.

The canonical compiled `DefinitionGraph` is also part of Kernel artifact fingerprint identity.

Graph-to-fingerprint construction remains owned by `docs/ssot/artifacts-and-fingerprint.md`; this ADR records the required linkage between the compiled graph, the shared artifact fingerprint, and the REAL `container@1` envelope.

## Decision

### Decision 1: Use the canonical `container@1` artifact identity

The canonical compiled-container artifact identity is:

```text
container@1
```

### Decision 2: Require the compiled-container payload

Kernel-produced `container@1` artifacts use exactly:

```text
kind = compiled
compiled = true
```

Production artifact-only runtime boot MUST reject any other `kind` or `compiled` value.

### Decision 3: Define the canonical `container@1` payload schema in SSoT

The canonical `container@1` payload schema is defined by:

```text
docs/ssot/compiled-container.md
```

This ADR records the architectural contract for that payload.

It does not duplicate the full payload schema.

The SSoT owns:

- top-level payload fields;
- service definition schema;
- service definition lifecycle semantics;
- compiled alias lifecycle semantics;
- parameter bag schema;
- alias schema;
- tag schema;
- closure/callable rejection semantics;
- artifact-only runtime boot inputs;
- missing/invalid artifact failure semantics;
- rejection of noncanonical payloads.

### Decision 4: Compile the production graph from canonical provider definitions

Production compiled-container input is provider-produced, canonical, and closure-free.

The selected production compile model is:

```text
ModuleResolution
+ compiled Phase-B config
+ authoritative application root
  -> RuntimeContainerGraphCompiler
      -> ContainerProviderPlanResolver
      -> target-local native runtime provider tier
      -> admitted Console contribution provider tier, for Console only
      -> selected-target application provider tier
      -> provider instances in ContainerProviderPlan order
      -> one ContainerDefinitionBuilder per provider
      -> one ordered ContainerDefinitionSet per provider
      -> application contribution ownership admission
      -> actual provider registration origin admission
      -> canonical Console availability definitions, for Console only
      -> ContainerDefinitionSet::merge(...)
      -> ContainerCompiler
      -> DefinitionGraph
      -> ContainerGraphCompletenessValidator
  -> CompiledContainerBuilder
  -> container@1 artifact envelope
```

After completeness validation, the resulting `DefinitionGraph` has two required consumers:

```text
DefinitionGraph
  -> ContainerGraphFingerprintBucketBuilder
  -> ConfigFingerprintInputBuilder
  -> FingerprintCalculator

DefinitionGraph
  -> CompiledContainerBuilder
  -> container@1 artifact envelope
```

Both consumers MUST receive the same canonical graph produced for the current operation.

`ArtifactCompiler` and `CacheVerifier` MUST accept one `ModuleResolution` snapshot and MUST NOT accept a raw descriptor iterable.

Both production operations MUST propagate the authoritative `BootstrapConfig::applicationRoot()` to `RuntimeContainerGraphCompiler`.

The canonical production graph compilation entrypoint is:

```php
public function compile(
    ModuleResolution $moduleResolution,
    array $compiledConfig,
    string $applicationRoot,
): DefinitionGraph
```

The application-root argument is mandatory and MUST NOT have a compatibility default.

`RuntimeContainerGraphCompiler` owns production provider-plan resolution, ordered provider instantiation, definition collection, application contribution admission, actual provider registration admission, canonical Console availability definition contribution where applicable, ordered set merging, low-level graph compilation, and final graph-completeness validation.

The provider plan contains three canonical ordered provider tiers:

- target-local native runtime providers in canonical module topological order and module-declared provider order;
- admitted Console contribution providers, exclusively for Console composition, in canonical owner ModuleId order and admitted declaration order;
- selected-target application providers in their exact `apps/providers.php` declaration order after all native runtime and admitted Console contribution providers.

Enabled and installed-project Console provider declarations share one Console contribution tier.

Console contribution admission consumes the installed manifest and successfully resolved project target plans from the same `ModuleResolution`. It MUST NOT extend the selected target's runtime-module graph or import foreign runtime configuration.

Non-Console provider composition remains exclusively target-local.

The exact provider-plan entry shape, origin kinds, enabled-target membership, ordering invariants, and provider identity admission rules are defined by ADR-0024, ADR-0030, and `docs/ssot/runtime-container-definitions.md`.

Each planned provider is instantiated only at its ordered collection step and contributes through the same `define()` implementation used by source mode.

Application-owned definition contributions MUST pass the existing application ownership admission policy before their definition sets participate in merging. Final graph completeness remains owned by `ContainerGraphCompletenessValidator`.

For canonical Console composition, actual provider-local definition operations MUST be associated with their ordered provider-plan entries before definition-set merging and generic compiled tag normalization.

Kernel-owned provider registration admission MUST reject conflicting cross-origin command registrations, conflicting command service binding replacements, and protected binding overrides before canonical duplicate handling can conceal conflicting ownership claims.

Enabled and installed-project Console contributions MUST pass the canonical contribution ownership and command dependency topology admission defined by ADR-0030 and `docs/ssot/runtime-container-definitions.md`, separately from final graph completeness validation.

The admitted registration evidence determines trusted command service origins. Command metadata MUST NOT supply or override provider origin or effective owner-enabled target membership.

`RuntimeContainerGraphCompiler` appends the canonical Console availability definition set after the ordered provider contributions.

The definition set contains the protected parameters:

```text
kernel.console.project_targets
kernel.console.service_origins
kernel.console.provider_plan
```

These parameters contain normalized effective project membership, actual trusted command service origins, and the ordered admitted provider identity projection respectively.

Target membership is represented through descriptor-safe ordered records:

```text
list<array{app: string}>
```

The exact service-origin and provider-identity record shapes are defined by `docs/ssot/compiled-container.md`.

The availability context MUST be contributed as the canonical `ConsoleCommandAvailabilityContext` class service using parameter references to effective project membership and trusted command service origins.

`CommandAvailabilityContextInterface` MUST be a canonical graph-owned alias targeting that context service.

`RuntimeContainerGraphCompiler` MUST validate the actual context constructor representation before the compiled graph is returned.

The canonical availability context MUST be hydrated through existing compiled-container definition semantics. It MUST NOT require an additional external runtime seed, provider-plan artifact, command artifact, or persisted command registry.

Provider contributions MUST NOT define or replace protected availability-context identities or reserved Console availability parameters.

Non-Console compiled graphs MUST NOT contain imported Console contribution providers or the canonical Console availability definition contribution.

Source-host and compiled Console composition MUST preserve equivalent canonical declarative command definitions, effective project membership, and trusted declarative command service origins.

The source-only Kernel Ops command registrations and `KernelOpsRequestResolver` owned by `CliServiceProvider::register()` remain outside its declarative `define()` contribution. Their actual imperative bindings, command tags, and trusted origin records participate only in source-host composition.

Compiled Console composition MUST NOT introduce synthetic definitions, command tags, or origin records for these source-only services.

Artifact-only runtime boot MUST NOT repeat provider admission, reconstruct project module plans, execute source providers, or recreate source-only Kernel Ops registrations.

`ContainerCompiler` remains the low-level deterministic normalizer. Its public input is one ordered `ContainerDefinitionSet`. Conversion through `ContainerDefinitionSet::toDescriptorStream()` is a private normalization detail.

Provider-plan order, merged definition-operation order, and set order are semantically significant.

Neither `RuntimeContainerGraphCompiler` nor `ContainerCompiler` may globally sort providers, modules, definition sets, or definition operations before applying binding collision semantics.

The compiled graph must preserve Foundation-aligned semantics:

- later service binding overrides earlier service binding for the same service id;
- later alias binding overrides earlier alias binding for the same alias;
- later parameter binding overrides earlier parameter binding for the same parameter name;
- tag duplicate handling remains first-wins per `(tag, serviceId)`;
- tag discovery order remains `priority DESC, id ASC`;
- deterministic owner-defined tag metadata survives graph compilation and artifact-only runtime hydration unchanged;
- Kernel transports tag metadata generically and does not interpret owner-specific metadata keys;
- Kernel-owned Console provider-origin admission validates actual reserved command tag ownership and service binding evidence without interpreting CLI metadata semantics or calculating command applicability.

Before the graph can be written or used as expected cache state, `ContainerGraphCompletenessValidator` must reject:

- unresolved service references;
- unresolved parameter references;
- unresolved factory-service references;
- aliases that are cyclic or do not terminate in a graph-defined service;
- tagged service ids that do not resolve to graph-defined services;
- unsatisfied required service ids;
- service and alias bindings that use the same id;
- runtime-seed ids defined or shadowed by graph services or aliases;
- compile-host service ids present in runtime graph topology.

The canonical external runtime-seed service-id allowlist and its ownership categories remain unchanged.

Runtime seeds may satisfy service argument references and required-service declarations.

They MUST NOT be alias targets, service-method factory services, or tagged services.

The compiled graph must contain deterministic schema data only.

It must not contain:

- closures;
- anonymous functions;
- callable objects;
- raw PHP callable arrays as runtime payload data;
- object instances;
- resources;
- reflection objects;
- source snippets;
- absolute paths;
- raw env values;
- raw config values;
- secrets;
- timestamps;
- process-specific bytes.

Factory behavior is represented through deterministic schema data such as class references, service ids, method names, service references, parameter references, and scalar/list/map arguments.

Factory behavior is not represented by serialized PHP callables or closures.

The compiled graph must enter fingerprint input through `ContainerGraphFingerprintBucketBuilder`.

The builder hashes the canonical `DefinitionGraph::toArray()` representation through stable JSON encoding and SHA-256, and exposes only safe bounded structural counts.

Provider-plan objects, independent provider class inventories, complete project module plans, and application provider declaration paths MUST NOT be added as separate fingerprint fields.

For Console composition, effective project membership, trusted command service origins, actual owner-enabled target membership, and ordered admitted provider identity participate in the existing canonical graph fingerprint through the protected availability definition parameters.

Static command scope participates through canonical command tag metadata.

Class and factory identities already present in canonical graph service definitions remain covered by the graph hash.

Changes to admitted provider identity, provider order, trusted origin, effective owner-enabled target membership, or static command scope MUST affect the expected Console graph fingerprint when they change the canonical `DefinitionGraph`.

No independent Console contribution fingerprint field, fingerprint bucket, artifact identity, or command registry is introduced.

Filesystem paths, runtime instances, provider instances, and runtime seeds must not enter the graph fingerprint bucket.

The exact graph used to calculate the artifact fingerprint must also be passed to `CompiledContainerBuilder`; production compilation must not compile a second graph after fingerprint calculation.

Producer acceptance of an external runtime-seed reference establishes graph completeness only.

Artifact-only runtime boot materializes the entrypoint-owned seed objects through the canonical artifact hydration boundary before compiled graph services are registered.

Runtime seed objects remain outside the compiled graph, generated artifact payloads, and fingerprint input.

### Decision 5: Use one selected artifact generation for production runtime boot

Production runtime boot uses one immutable generation selected from the Kernel artifact root.

The public boot API is:

```php
public function boot(
    ArtifactRuntimeInput $input,
): ContainerInterface;
```

`ArtifactRuntimeInput` contains only:

```text
applicationRoot
artifactRoot
```

It MUST NOT contain individual artifact paths.

Configured consumer startup MAY resolve this input through the canonical public Kernel facade:

```php
public function resolve(
    BootstrapInput $input,
): ArtifactRuntimeInput
```

The facade is:

```text
Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver
```

`ArtifactRuntimeInputResolver` is a final stateless public facade with no constructor dependencies. Configured consumer startup constructs it explicitly outside container registration.

The resolver:

- reuses the existing Kernel package seed configuration loader;
- reuses canonical Bootstrap Phase A resolution;
- obtains the effective artifact cache directory through the resolved `BootstrapConfig`;
- delegates target-specific artifact root construction to the existing `ArtifactPathResolver`;
- returns the existing `ArtifactRuntimeInput` with its unchanged `applicationRoot` and `artifactRoot` fields.

The configured location-resolution policy remains owned by:

```text
docs/ssot/artifacts-and-fingerprint.md
docs/adr/ADR-0023-kernel-bootstrap-phase-a.md
```

Configured input resolution is a separate pre-runtime operation. It MUST NOT execute ConfigKernel Phase B, module discovery, module resolution, provider planning, provider execution, artifact inspection, generation selection, or runtime hydration.

`ArtifactRuntimeInputResolver` MUST NOT construct or register a runtime container service, add a runtime seed, or contribute a compiled runtime definition.

Hosts that already own resolved application and artifact roots MAY construct `ArtifactRuntimeInput` explicitly without using `ArtifactRuntimeInputResolver`.

Both configured resolution and explicit caller-owned input converge at the same canonical `ArtifactRuntimeBooter::boot(ArtifactRuntimeInput)` boundary.

`ArtifactRuntimeBooter` MUST NOT invoke `ArtifactRuntimeInputResolver` or repeat configured location resolution.

The selected production boot policy is:

```text
ArtifactRuntimeInput
  -> ArtifactGenerationLocator
  -> current
  -> one validated ArtifactGeneration
  -> exact read of module-manifest.php
  -> exact read of config.php
  -> exact read of container.php
  -> exact read of generation-manifest.php
  -> validate artifact schemas and generation manifest
  -> validate envelope fingerprints and generation-manifest byte lengths and hashes
  -> hydrate config repository with canonical source records
  -> hydrate ModulePlan
  -> create RuntimeDiagnosticsInput
  -> create RuntimePathContext
  -> create RuntimeContainerSeedSet
  -> build the Foundation container from the already-read container envelope
```

Production runtime boot MUST use:

```text
ArtifactRuntimeBooter
ArtifactRuntimeSeedFactory
CompiledContainerFactory
```

`ArtifactRuntimeSeedFactory` is an internal artifact-runtime helper instantiated by `ArtifactRuntimeBooter`.

It is not a provider-registered runtime service, is not a runtime provider definition, and MUST NOT be added to the compiled graph.

Production runtime boot MUST NOT:

- accept caller-selected `module-manifest.php`, `config.php`, `container.php`, or `generation-manifest.php` paths;
- silently fall back to provider-based container construction;
- compile a new container;
- run Bootstrap Phase A;
- resolve configured artifact runtime input;
- read source config files;
- run source config discovery;
- run module discovery;
- calculate fingerprints;
- write artifacts;
- mutate or repair finalized generations.

### ModulePlan-derived module-manifest payload

The existing `module-manifest@1` artifact has envelope `_meta.schemaVersion = 1` and an exact `ModulePlan`-derived `payload.schemaVersion = 1`. Its only payload keys are:

```text
app
enabled
excluded
modules
schemaVersion
topologicalOrder
```

`enabled` and `excluded` are disjoint unique sorted module-id lists; `topologicalOrder` preserves dependency-first order, not alphabetical order. `modules` contains exactly enabled module entries. `ModulePlanArtifactHydrator` validates and restores this payload as the immutable runtime `ModulePlan`; the contracts `ModuleManifest` remains a distinct compile-host installed-discovery snapshot. No compile-host selection or namespace-source object enters the payload or runtime seeds. `config@1`, `container@1`, and `artifact-generation@1` retain their identities and schema versions.

### Decision 6: Artifact-only runtime boot hydrates exact entrypoint-owned runtime seeds

The canonical `config@1` payload contains exactly `appEnv`, `config`, `configSourceFiles`, `envOverlayMappings`, `owners`, `sources`, `validation`, and `validationSubjects` as defined by `docs/ssot/artifacts-and-fingerprint.md`. The mandatory `appEnv` metadata preserves the frozen `BootstrapConfig::appEnv()` value and is separate from the merged configuration.

After one generation is selected and validated, artifact-only runtime boot hydrates these exact runtime objects:

```text
config@1 payload.sources
  -> ConfigValueSourceArtifactHydrator
  -> canonical source records

config@1 payload.config + canonical source records
  -> ArrayConfigRepository
  -> ConfigRepositoryInterface

module-manifest@1 payload
  -> ModulePlanArtifactHydrator
  -> ModulePlan

config@1 payload.appEnv + successfully validated and loaded generation state
  -> RuntimeDiagnosticsInput

ArtifactRuntimeInput
  -> RuntimePathContext
```

The final entrypoint-owned seed set is exactly:

```text
ConfigRepositoryInterface
ModulePlan
RuntimePathContext
RuntimeDiagnosticsInput
```

These objects are carried by:

```text
RuntimeContainerSeedSet
```

`ArtifactRuntimeSeedFactory` constructs the immutable `RuntimeDiagnosticsInput` from the validated payload environment and the loaded-generation state explicitly supplied by `ArtifactRuntimeBooter` after successful generation validation. The successfully constructed artifact-only runtime reports `artifactGenerationLoaded() = true`. Source-host construction uses the already-resolved bootstrap environment and supplies `false`.

The runtime input MUST NOT resolve `BootstrapConfig`, consult process environment, inspect artifact payloads or files, or rediscover generations. Subsequent process environment or `current` changes MUST NOT change the existing runtime input.

The runtime repository consumes the canonical source records without repeating config formation or inferring provenance from values. Its `sourceOf()` and `explain()` semantics remain owned by `docs/ssot/config-and-env.md`.

The seed set MUST reject:

- missing seed ids;
- additional seed ids;
- arbitrary seed ids;
- list-shaped input;
- non-object values;
- object values that do not satisfy their corresponding service ids.

`CompiledContainerFactory` receives:

```php
public function buildFromEnvelope(
    array $containerEnvelope,
    RuntimeContainerSeedSet $seeds,
): Container;
```

`CompiledContainerFactory` MUST NOT read artifacts from the filesystem.

It receives the already-read `container@1` envelope and the exact runtime seed set.

It obtains the Foundation container config snapshot from the seeded `ConfigRepositoryInterface`.

It MUST NOT receive a separate config payload or container path.

The runtime container construction order is:

```text
already-read container@1 envelope + RuntimeContainerSeedSet
  -> validate compiled payload
  -> obtain config snapshot from ConfigRepositoryInterface seed
  -> validate runtime graph references and exact seeds
  -> create TagRegistry from compiled tags
  -> create ContainerBuilder with config snapshot and TagRegistry
  -> register entrypoint-owned runtime seed instances
  -> register compiled service factories
  -> register compiled aliases as non-shared delegation factories
  -> register TagRegistry instance
  -> ContainerBuilder::build()
```

The compiled graph MUST NOT define or shadow any canonical runtime seed id.

Compiled aliases MUST NOT define or shadow runtime seed ids.

Entrypoint-owned runtime seed instances MUST NOT appear in:

- provider definitions;
- `DefinitionGraph`;
- `container@1`;
- `module-manifest@1`;
- `config@1`;
- graph fingerprint buckets;
- complete fingerprint input.

Absolute runtime paths carried by `ArtifactRuntimeInput` or `RuntimePathContext` MUST NOT be serialized into graph or artifact state.

The caller resolves only the artifact root. `ArtifactRuntimeBooter` owns current-generation selection and generation-specific path resolution.

### Decision 7: Keep provider-based construction outside production artifact-only boot

Provider-based container construction remains allowed only for:

- compile-time artifact production;
- test scaffolding;
- explicitly documented non-production paths.

It is not a production runtime fallback for a missing or invalid selected generation.

Developer-mode fallback is outside the production artifact-only runtime boot contract. Missing or invalid compiled artifacts MUST NOT authorize source-provider execution or container recompilation during production runtime boot.

### Decision 8: Artifact-runtime boot failures are deterministic

The public artifact-runtime failure boundary is:

```text
CORETSIA_ARTIFACT_RUNTIME_BOOT_FAILED: reason-token
```

The stable reasons are:

```text
artifact-runtime-boot-generation-invalid
artifact-runtime-boot-module-manifest-artifact-invalid
artifact-runtime-boot-container-artifact-invalid
artifact-runtime-boot-runtime-container-invalid
```

`artifact-runtime-boot-generation-invalid` covers:

- absent or malformed `current`;
- invalid selected generation paths;
- missing, unreadable, or symlinked generation files;
- invalid generation manifest;
- byte-length or SHA-256 mismatch;
- artifact schema failure before runtime hydration;
- a schema-valid `config@1` payload that cannot hydrate `ArrayConfigRepository`;
- any artifact envelope fingerprint that differs from the selected generation id.

`artifact-runtime-boot-module-manifest-artifact-invalid` covers a schema-valid module manifest that cannot hydrate one canonical `ModulePlan`.

`artifact-runtime-boot-container-artifact-invalid` covers an already-read, generation-valid `container@1` envelope that cannot produce a valid runtime Foundation container.

`artifact-runtime-boot-runtime-container-invalid` covers unexpected failure while assembling the exact runtime seed set.

`CompiledContainerFactory` MAY use `ContainerArtifactInvalidException` internally, but `ArtifactRuntimeBooter` exposes only the public artifact-runtime failure boundary.

Failure diagnostics MUST NOT expose:

- artifact roots or generation paths;
- configured path strings;
- raw artifact bytes or payloads;
- raw config values;
- raw env values;
- PHP warning text;
- OS error messages;
- closure dumps;
- source snippets;
- stack traces;
- throwable messages;
- previous throwable messages.

## Consequences

### Positive consequences

- `container@1` has one canonical compiled-container payload under its registered artifact identity.
- Production runtime boot becomes explicit and deterministic.
- `ConfigRepositoryInterface` is restored from `config@1` with canonical source records without ConfigKernel Phase B.
- `ModulePlan` is restored from `module-manifest@1` without Composer discovery.
- `RuntimePathContext` is created from explicit entrypoint-owned runtime input.
- `RuntimeDiagnosticsInput` preserves the authoritative environment and boot-selected generation status without runtime source resolution or generation rediscovery.
- Compiled services can resolve all canonical external runtime dependencies without provider fallback.
- Runtime seed objects and absolute runtime paths remain outside graph, artifact, and fingerprint identity.
- A missing or invalid selected generation fails hard instead of silently switching to a different runtime construction mode.
- Production graph input is collected automatically from target-local native runtime providers, admitted Console contribution providers where applicable, and selected application-owned providers through one `ModuleResolution` snapshot.
- Provider registration origins are validated before canonical definition merging and tag deduplication.
- Console contribution identity and availability context participate in the existing canonical graph fingerprint through protected canonical definitions.
- Non-Console compilation remains target-local.
- Source-only Kernel Ops bindings, tags, and origin records remain outside the compiled graph.
- Artifact compilation and cache verification use the same production runtime-graph compiler.
- The canonical production runtime graph is included in the shared Kernel artifact fingerprint.
- The same `DefinitionGraph` supplies the canonical container-graph fingerprint bucket and determines the REAL `container@1` payload.
- Semantic graph changes cannot leave `module-manifest.php`, `config.php`, or `container.php` falsely fingerprint-clean.
- Repeated compilation of the same canonical graph produces the same graph bucket. The complete artifact fingerprint remains identical when all canonical fingerprint inputs remain identical.
- Incomplete runtime graphs fail before artifact write or expected-artifact comparison.
- Service definitions, aliases, parameters, and tags are represented as artifact schema data.
- The compiled container can be validated by schema semantics rather than PHP object identity.
- The compiled container remains compatible with the global artifact envelope and registry law.
- The REAL payload law is centralized in `docs/ssot/compiled-container.md`.

### Trade-offs

- Production runtime boot requires one complete valid selected generation containing all four generation files.
- Configured consumer startup resolves `ArtifactRuntimeInput` through the canonical Kernel facade, while hosts that already own resolved locations retain explicit `ArtifactRuntimeInput` construction.
- Artifact-only runtime boot always consumes one explicit immutable input containing the application root and artifact root.
- A cold cache without a valid `current` selection is not a valid production runtime boot state.
- Provider-based fallback is intentionally unavailable in production artifact-only boot.
- Developer-mode fallback, if ever needed, must be designed explicitly in a separate ADR.
- Every enabled provider selected for production graph compilation must implement `ContainerDefinitionProviderInterface` and produce definitions that pass final graph-completeness validation.
- Descriptor export is an internal low-level normalization detail, not a production caller responsibility.
- Runtime closures and raw PHP callable arrays cannot cross into the compiled graph.
- Any semantic graph change invalidates the complete Kernel-owned artifact set through the shared graph-bound fingerprint.
- Changes to canonical graph serialization or graph-bucket schema intentionally change fingerprint identity and require corresponding golden-hash updates.

### Operational consequences

Artifact production must run before production artifact-only runtime boot.

Cache verification reports each expected generation file with status `clean`, `dirty`, or `invalid`. When `current` is absent, every expected file is reported as `dirty` with reason `missing`. Verification itself must not repair or write artifacts.

Artifact production writes artifacts.

Artifact-only runtime boot reads artifacts.

Those responsibilities are intentionally separate.

## Rejected Alternatives

### Alternative 1: Introduce another compiled-container artifact identity

Rejected.

The canonical artifact registry and compiled-container SSoT define one production compiled-container contract under `container@1`. A second identity would introduce unnecessary competing artifact selection and schema semantics.

### Alternative 2: Accept a noncompiled container payload

Rejected.

A noncompiled payload cannot build a runtime container from compiled service definitions, aliases, parameters, and tags. The selected design requires `kind = compiled` and `compiled = true` for artifact-only runtime boot.

### Alternative 3: Serialize provider closures or PHP callables into the artifact

Rejected.

Closures, anonymous functions, callable objects, raw callable arrays, reflection metadata, source snippets, and runtime callable payloads are not deterministic compiled-container schema data.

They are not suitable for stable artifact bytes, schema validation, or safe diagnostics.

The selected design uses provider-produced canonical definition sets. Descriptor export remains an internal closure-free normalization detail of `ContainerCompiler`.

### Alternative 4: Re-run providers as a production runtime fallback

Rejected.

Provider fallback would make production runtime behavior depend on non-artifact source state and would blur the boundary between compile-time artifact production and production runtime boot.

The selected design requires production boot to use the compiled artifact and fail deterministically when the artifact is missing or invalid.

### Alternative 5: Let `CompiledContainerFactory` read source config files

Rejected.

Runtime config snapshot input is `config@1`.

Reading source config files during compiled-container runtime boot would violate artifact-only boot and duplicate config compilation responsibilities.

The selected design requires the artifact-runtime facade to read and validate `config@1`, hydrate `ConfigRepositoryInterface` with canonical source records, and construct `RuntimeDiagnosticsInput` from the authoritative environment and loaded-generation state. Both objects belong to the exact runtime seed set.

`CompiledContainerFactory` receives the seed set and uses the seeded repository as the Foundation container config snapshot without running ConfigKernel Phase B.

## Validation and Testing Expectations

This decision should be locked by tests covering:

- identical compiled-container inputs produce identical `container.php` bytes;
- REAL `container@1` payload uses `kind = compiled` and `compiled = true`;
- noncanonical `kind` or `compiled` values are rejected for production runtime boot;
- absent or invalid current generation fails with `artifact-runtime-boot-generation-invalid`;
- semantic module-manifest hydration failure fails with `artifact-runtime-boot-module-manifest-artifact-invalid`;
- invalid compiled-container hydration fails with `artifact-runtime-boot-container-artifact-invalid`;
- `CompiledContainerFactory` builds a runtime Foundation container from an already-read REAL `container@1` envelope and an exact `RuntimeContainerSeedSet`;
- `RuntimeContainerSeedSet` rejects missing, additional, arbitrary, and type-invalid seeds;
- `RuntimeContainerGraphCompiler` receives the authoritative application root;
- production graph compilation consumes one `ModuleResolution` and one compiled Phase-B configuration snapshot;
- native runtime providers are collected in target-local module topological order and module-declared provider order;
- admitted Console contribution providers are collected after native runtime providers in canonical owner and declaration order;
- selected application providers are collected after all native runtime and admitted Console contribution providers;
- non-Console compilation does not admit Console contribution providers;
- application provider declaration order is preserved;
- application provider definitions pass ownership admission before merging;
- source-host and compiled graph composition use the same canonical declarative provider definitions and admitted provider ordering;
- actual command registration origins are captured before conflicting ownership claims can be concealed by duplicate handling;
- conflicting cross-origin command registration claims and protected availability binding overrides fail closed;
- compiled Console availability context is constructed through canonical class-service and alias definitions using descriptor-safe target records;
- source and compiled Console composition preserve equivalent declarative command metadata and effective target membership;
- source-only Kernel Ops service definitions, tags, and origin records remain absent from the compiled graph;
- provider-plan objects and application provider declaration paths do not introduce independent fingerprint inputs;
- changes to normalized admitted provider identity, provider order, owner-enabled target membership, or static command scope affect the existing graph fingerprint when canonical graph data changes;
- configured `ArtifactRuntimeInputResolver` uses canonical Bootstrap Phase A and artifact-root resolution;
- `ArtifactRuntimeInputResolver` does not execute ConfigKernel Phase B or provider composition;
- configured input resolution and artifact-only runtime hydration remain separate;
- explicitly constructed `ArtifactRuntimeInput` remains supported;
- `ArtifactRuntimeBooter` does not run Bootstrap Phase A, read Composer metadata, or resolve configured artifact input;
- artifact-only runtime boot does not evaluate application provider declarations;
- no additional runtime seed or compiled-container payload field is introduced.
- compiled services resolve `ConfigRepositoryInterface`, `ModulePlan`, `RuntimePathContext`, and `RuntimeDiagnosticsInput`;
- runtime config provenance is restored from the canonical artifact source records;
- artifact-only runtime diagnostics preserve the frozen environment and loaded-generation state across process environment and `current` changes;
- absent or invalid authoritative environment metadata fails generation validation;
- runtime graph services and aliases cannot define or shadow runtime seed ids;
- `ModulePlanArtifactHydrator` rejects invalid dependency closure, enabled conflicts, cycles, and non-canonical topological order;
- `ModulePlan` hydration does not read Composer metadata;
- `ConfigRepositoryInterface` hydration does not run ConfigKernel Phase B;
- runtime seed objects and absolute runtime paths do not enter artifacts or fingerprint input;
- production artifact boot accepts only an artifact root and selects `current` through `ArtifactGenerationLocator`;
- production artifact boot reads all four files from one selected generation;
- the public boot API cannot accept mixed-generation artifact paths;
- runtime boot does not read source config files;
- runtime boot does not run module discovery;
- runtime boot does not run provider fallback;
- runtime boot does not compile a new container;
- at least one canonical end-to-end integration acceptance test uses a
  package-shaped fixture that declares a module dependency,
  `defaultsConfigPath`, a container-definition provider, a validated
  ruleset-owned config root, and a shared `ResetInterface` service; the test
  starts from `BootstrapInput`, performs Composer-backed module resolution,
  compiles package defaults and rules plus provider-produced runtime
  definitions, publishes and clean-verifies one immutable generation, boots
  that generation through `ArtifactRuntimeBooter`, resolves the fixture
  service from the compiled container, and proves reset isolation across two
  sequential KernelRuntime UnitOfWork lifecycles without source-config,
  mode-resolution, provider-execution, or container-compilation fallback;
- production compilation resolves all applicable native, Console contribution, and selected application-owned providers from one `ModuleResolution`;
- Console graph compilation consumes the canonical successful-project-plan contribution projection without additional installed-metadata discovery;
- ordinary non-Console compilation retains target-local module resolution and provider composition;
- provider definitions are collected in exact provider-plan order and merged without re-sorting;
- `ArtifactCompiler` and `CacheVerifier` use `RuntimeContainerGraphCompiler` and expose no raw descriptor iterable;
- `ArtifactCompiler` and `CacheVerifier` include the graph produced by `RuntimeContainerGraphCompiler` in fingerprint input;
- compiler and verifier produce the same graph-bound fingerprint for the same resolved inputs;
- repeated canonical graph compilation produces the same graph SHA-256;
- identical complete canonical fingerprint inputs produce the same artifact fingerprint;
- the exact graph used for fingerprint construction is also used to build the expected REAL `container@1` envelope;
- service class changes change the fingerprint;
- factory class changes change the fingerprint;
- factory method changes change the fingerprint;
- service reference changes change the fingerprint;
- parameter changes change the fingerprint;
- alias target changes change the fingerprint;
- effective tag priority changes change the fingerprint;
- deterministic tag metadata changes change the fingerprint;
- artifact-only runtime `TagRegistry` preserves deterministic owner-defined tag metadata without provider fallback;
- shared lifecycle flag changes change the fingerprint;
- incomplete graphs fail before artifact write or expected-artifact comparison;
- canonical definition input rejects closures and callable payloads before artifact write;
- unresolved service, parameter, factory-service, alias, tag, and required-service edges fail deterministically;
- runtime seed overrides and compile-host leakage fail before artifact write;
- compiled aliases remain non-shared delegation wrappers;
- service definition `shared` lifecycle is preserved;
- Foundation tag ordering and first-wins dedupe are preserved;
- compiled Console availability-context hydration does not introduce an additional runtime seed or compiled-container payload field;
- artifact-only runtime boot does not repeat Console contribution admission or execute source providers;
- descriptor-safe target membership records preserve existing raw callable-array rejection;
- canonical Console graph identity requires no separate command artifact or provider-plan fingerprint bucket.

## Related SSoT

- `docs/ssot/compiled-container.md`
- `docs/ssot/runtime-container-definitions.md`
- `docs/ssot/artifacts.md`
- `docs/ssot/artifacts-and-fingerprint.md`
- `docs/ssot/cache-verify.md`
- `docs/ssot/observability.md`
- `docs/ssot/di-tags-and-middleware-ordering.md`
- `docs/ssot/reset-tags.md`

## Related ADR

- `docs/adr/ADR-0014-di-container-tags-deterministic-order-reset-orchestration.md`
- `docs/adr/ADR-0019-enhanced-reset-long-running.md`
- `docs/adr/ADR-0020-kernel-runtime-uow-spi.md`
- `docs/adr/ADR-0023-kernel-bootstrap-phase-a.md`
- `docs/adr/ADR-0028-kernel-artifacts-fingerprint-cache-verify.md`
- `docs/adr/ADR-0030-canonical-runtime-container-definitions.md`
