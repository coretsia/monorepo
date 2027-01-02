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

# ADR-0024: Kernel module plan resolution

```yaml
status: accepted
owner: core/kernel
```

## Context

Kernel module compilation must separate preset policy, effective target-local module selection, installed-module discovery, the resolved executable graph, and compile-host Console contribution admission. Bootstrap Phase A supplies the selected preset name, immutable app-target-specific module overrides, and canonical project membership through its source snapshot.

Module resolution produces one requested-target `ModulePlan` against one installed manifest snapshot. Console container composition additionally projects successfully resolved project target plans from the same source and manifest without merging their runtime graphs. No artifact-runtime boot operation reloads presets or re-discovers Composer packages.

Application dependency synchronization introduces an earlier installation-planning stage for an explicit set of application targets. Before optional Coretsia packages are materialized in `vendor/`, DependencySync reuses Phase A target-local selection and resolves that selection against the versioned release installation catalog. After Composer effects, installed verification returns to the existing installed `ModuleManifest` + `ModuleGraphResolver` path in a fresh PHP process.

Pre-install installation metadata and post-install installed metadata are different sources and MUST NOT be collapsed into one discovery mechanism.

## Decision

The ownership values are distinct:

```text
BootstrapConfig = resolved bootstrap name/state + ResolvedModuleOverrides
ModePreset = namespace-owned preset policy source
ModuleSelection = immutable effective target-local module-selection intent (compile host)
ReleaseInstallationCatalog = versioned consumer-safe pre-install module/package graph
ProjectPackagePlan = immutable explicit multi-target physical installation plan
ModuleManifest = installed-module discovery snapshot (contracts)
ModulePlan = resolved executable runtime graph for one target
ModuleResolution = one installed ModuleManifest + requested-target ModulePlan + Console composition membership and successful project plans where applicable
```

`ModePreset != ModuleSelection != ProjectPackagePlan != ModulePlan`. `ModuleSelection` remains Kernel-internal compile-host state; it is not a public contracts export, Composer package list, runtime seed, or artifact payload.

The contracts `ModuleManifest` snapshot is **not** the generated `module-manifest@1` artifact. `ReleaseInstallationCatalog` is likewise not installed-state discovery.

## Phase A: bootstrap and namespace-bound preset policy

`BootstrapConfigResolver` resolves preset-name precedence from the explicit `BootstrapInput` and the approved `BootstrapSourceSnapshot`: explicit `BootstrapInput::preset()`, merged `presets[appTarget]`, merged global `preset`, then `kernel.boot.default_preset`. It validates the selected app-target `moduleOverrides` into `ResolvedModuleOverrides` with unique sorted `include`/`exclude` `ModuleId` lists; absent overrides are empty. Malformed external input fails with `BootstrapException::REASON_OVERRIDES_INVALID`, before module-resolution observability begins.

`PresetNamespaceResolver` classifies by name only. Kernel-owned `micro`, `express`, `hybrid`, and `enterprise` are bound to `CanonicalPresetSource`, which reads `<kernelPackageRoot>/<kernel.modes.defaults_path>/<name>.php`. All other safe names are bound to application-owned `CustomPresetSource`, which reads `<applicationRoot>/<kernel.modes.overrides_path>/<name>.php`. Neither source searches the other or derives ownership from file presence. A canonical filename in the application source is forbidden for every selected preset and fails with `CanonicalPresetOverrideException` even if represented by a dangling symlink.

`ModePresetLoaderFactory::createFor(BootstrapConfig, PresetNamespace)` binds exactly one source to `FilesystemModePresetLoader`. Through `ModePresetSchemaValidator`, the loader validates schema `1` against precisely `schemaVersion`, `name`, `description`, `required`, `modules`, `targetModules`, `featureBundles`, and `metadata`; all eight fields are mandatory and no other top-level fields are valid. Files must stay within their configured namespace and owning-root boundaries. An existing unreadable or escaping file is invalid rather than missing. An actually absent selected file fails `ModePresetNotFoundException` without a cross-namespace fallback.

`ModePreset` is an immutable Kernel-owned representation of validated preset policy. Direct construction MUST enforce the same stored-value safety requirements as construction through `ModePresetSchemaValidator` and the namespace-bound loader. It MUST NOT provide a weaker path for creating preset state.

Preset names MUST satisfy the canonical safe-name grammar and the 64-byte limit. Descriptions, `featureBundles`, and `metadata` MUST satisfy their respective length, depth, collection-shape, and path-safety restrictions. Preset state MUST NOT contain filesystem paths, application roots, service instances, closures, resources, or loader state.

`required` and `modules` MUST each be a list of valid `ModuleId` values representing common mandatory roots and common selectable roots respectively.

`targetModules` MUST be a map containing exactly `api`, `console`, `web`, and `worker`, each associated with a selectable list of valid module ids. Empty lists are valid.

Duplicate ids within any individual source list are invalid. The common collections MUST be disjoint, and each target-local collection MUST be disjoint from both common collections. Different target-local collections MAY contain the same module id.

Valid module-id collections and target map keys are exported in deterministic byte-order `strcmp` order. The `featureBundles` value remains an `array<string,mixed>` JSON-like map, not a module-id list.

Preset validation does not inspect the installed `ModuleManifest`, resolve dependencies, or determine the effective runtime graph. Those responsibilities belong to subsequent selection and graph-resolution stages.

`ModePresetLoaderFactory::sourceCandidateFor()` describes one namespace-owned source independently of whether its file exists; ConfigSourceLocationBuilder supplies only this candidate to the fingerprint pipeline. Canonical `sourceId` begins `core/kernel:` with precedence `10`; custom `sourceId` begins `application:` with precedence `20`. The candidate has `path`, `filesystemPath`, `sourceId`, `precedence`; candidate inspection does not execute PHP. Canonical shadowing and existing invalid paths fail before fingerprinting.

`ModuleSelectionFactory` combines loaded preset policy, the explicitly selected `AppTarget`, and resolved target-local overrides:

```text
RequiredRoots = preset.required ∪ roleRequired(appTarget)
SelectableRoots = preset.modules ∪ preset.targetModules[appTarget]
RequiredRoots ∩ exclude -> InvalidModuleSelectionException
roots = (RequiredRoots ∪ SelectableRoots ∪ include) − exclude
excluded = exclude
```

The canonical application-role policy defines:

```text
roleRequired(console) = [platform.cli]
roleRequired(api) = []
roleRequired(web) = []
roleRequired(worker) = []
```

`platform.cli` MUST be required for Console and MUST NOT participate in any non-Console runtime plan. Excluding a required root fails with `module-selection-required-excluded`.

`ModuleSelectionFactory::assertTargetModuleRole()` MUST reject role-incompatible selected roots before installed-manifest reading and role-incompatible modules introduced by the resolved transitive closure. Role-incompatible participation fails with `module-selection-roots-invalid`.

HTTP and Worker default module selection belongs to canonical target-local preset data. Standard Web/API presets select their HTTP roots, while Worker presets select `platform.worker` under Hybrid and Enterprise. Console has no preset-owned target-local HTTP defaults.

These preset policies MUST NOT become additional Kernel application-role prohibitions. Explicit target-local inclusion or exclusion remains governed by canonical selection and dependency rules.

Both selection outputs are immutable unique `strcmp`-sorted `ModuleId` lists. `ModuleSelectionFactory` has no `ModuleManifest` dependency and does not resolve graph dependencies.

The selected application target determines target-local preset roots, mandatory role policy, and applicable overrides. Dependency-graph traversal remains target-agnostic.

For configuration-driven DependencySync, the application set is derived from `BootstrapSourceSnapshot::effectiveProjectTargets()`. Explicit application sets remain supported for read-only planning intent.

The planner invokes the same Phase A and target-local selection path independently for every planned target. It MUST NOT infer target membership from application directories, preset-map keys, installed packages, or filesystem layout.

An explicitly declared installation-only fixed preset for one selected target uses the existing `BootstrapInput::preset()` seam. It does not create another persistent preset source and does not mutate application configuration.

## Pre-install installation closure

Before optional Coretsia packages are installed, DependencySync resolves each target's `ModuleSelection` against validated entries from the versioned `ReleaseInstallationCatalog`.

The catalog is distributed with `coretsia/core-kernel` and contains consumer-safe `ModuleId` → Composer identity plus module `requires` / `conflicts` data for the release line. It is not the repository-only tooling package index and MUST NOT expose monorepo source paths.

`ModuleGraphResolver` remains the single Kernel owner of dependency, exclusion, conflict, cycle, failure-precedence, and deterministic topological-order semantics. Its validated-entry resolution path applies the same graph-policy law to installation-catalog entries without pretending that the packages are already installed.

Pre-install planning MUST apply the canonical application-role admission policy to the resolved target-local dependency closure through `ModuleSelectionFactory::assertTargetModuleRole()`. Composer installation planning MUST NOT admit a non-Console runtime plan containing `platform.cli`.

Each selected target retains its own enabled/excluded installation closure. Only the enabled module ids are unioned to derive one project-wide physical package plan.

`ProjectPackagePlan` records the approved planning expectations and desired Coretsia root requirements for the explicit target set. It represents intended physical installation state, not installed runtime state, and it MUST NOT be used as a runtime `ModulePlan`.

## Phase B: installed discovery and pure graph coordination

`ModuleResolutionOrchestrator::resolve(BootstrapConfig $bootstrapConfig, ?ModuleManifest $manifest = null)` is the canonical target-local compile-host resolution entrypoint.

It first validates the configured discovery source (only the configured allowed Composer source), resolves and loads the namespace-owned preset, and creates the target-local `ModuleSelection`. When no manifest is supplied, it reads `ManifestReaderInterface::read()` exactly once into `ModuleManifest`; an explicitly supplied manifest MUST be reused without another installed-metadata discovery run.

It then invokes:

```php
$plan = $modulePlanResolver->resolve(
    app: $bootstrapConfig->appTarget()->value,
    manifest: $manifest,
    selection: $selection,
);
```

The resolved dependency closure MUST pass canonical target-role admission before the result is returned.

Ordinary target-local resolution returns:

```php
new ModuleResolution(
    manifest: $manifest,
    plan: $plan,
    projectTargets: [],
    projectModulePlans: [],
);
```

The pure `ModulePlanResolver` only coordinates already supplied `app`, `ModuleManifest`, and `ModuleSelection` with `ModuleGraphResolver`; it does not load presets, discover packages, or own observability.

Only metadata under installed Composer `extra.coretsia` supplies installed module descriptors; package-index tooling, the release installation catalog, Composer package `require`/`conflict` edges and application `config/modules.php` do not select the runtime graph.

The installation catalog may be used before Composer for installation planning, but it MUST NOT replace the installed `ModuleManifest` during Phase B or runtime verification.

### Console container-composition resolution

`ModuleResolutionOrchestrator` provides the canonical composition operation:

```php
public function resolveForContainerComposition(
    BootstrapConfig $bootstrapConfig,
    BootstrapSourceSnapshot $snapshot,
    BootstrapConfigResolver $bootstrapConfigResolver,
    array $kernelConfig,
): ModuleResolution
```

For non-Console composition, this operation delegates to ordinary target-local `resolve()` and supplies empty project membership and project plan collections.

For Console composition, it MUST:

1. Validate the supplied snapshot against the selected application root, frozen appEnv, and environment source policy.
2. Invoke ordinary `resolve()` exactly once for the requested Console target.
3. Reuse the resulting installed `ModuleManifest` and Console `ModulePlan`.
4. Obtain complete effective project membership through `BootstrapSourceSnapshot::effectiveProjectTargets()`.
5. Resolve independent target-local bootstrap configurations for the remaining project targets from the same snapshot.
6. Resolve their module selections and dependency closures against the same installed manifest without initiating another installed-metadata discovery run.
7. Retain the requested Console plan and only successfully resolved additional target plans in the resulting `ModuleResolution`.

An expected invalid non-Console target-local bootstrap override selection or a target-local preset-not-found, preset-invalid, module-selection-invalid, module-conflict, required-module-missing, or module-cycle failure MUST omit the affected target plan without removing its membership from effective project targets.

Unrelated bootstrap failures, unexpected throwables, and requested Console resolution failures MUST remain fail-closed.

Additional target plans MUST NOT be merged into the Console `ModulePlan`, supply foreign configuration defaults, instantiate foreign runtime providers, or determine another runtime target.

The successful-plan projection is compile-host input for Kernel-owned Console contribution admission. CLI does not own or reproduce module selection, dependency traversal, project target plan resolution, or provider admission.

### Installed module discovery

The installed discovery boundary consists of `ComposerInstalledMetadataProvider`, `ComposerManifestReader`, and the contracts-level `ManifestReaderInterface`. The only supported discovery source is Composer installed metadata, selected through `kernel.modules.discovery.source = composer` and validated against `kernel.modules.discovery.allowed_sources`.

Discovery MUST NOT scan `packages/**`, `vendor/**` for package classes, package source trees, application directories, or filesystem layout to infer runtime modules. It MUST NOT instantiate module classes or require package filesystem paths to derive module identity.

A Composer package contributes a runtime `ModuleDescriptor` only when `extra.coretsia.moduleId` is present and valid and `extra.coretsia.kind` is exactly `runtime`. Module identity is represented by `Coretsia\Contracts\Module\ModuleId`.

Runtime dependency and conflict edges are read exclusively from `extra.coretsia.requires` and `extra.coretsia.conflicts` and stored in the corresponding `ModuleDescriptor::metadata()` lists. Missing lists are empty. These lists are deterministic module-id sets; they do not inherit Composer package declaration order.

Compile-time container provider declarations are read from `extra.coretsia.providers`. A missing declaration represents an empty list. A present declaration MUST be a list of safe, non-empty provider FQCN strings without a leading backslash, each no longer than 512 bytes. Duplicate provider classes within one declaration are rejected using case-insensitive ASCII class-name identity.

Provider declaration order is semantic and MUST be preserved in `ModuleDescriptor::metadata()['providers']`. Provider FQCNs MUST NOT be alphabetically sorted or normalized as an unordered set. Provider metadata is available to compile-time provider planning through the installed manifest; it is not exported as part of `ModulePlan`.

Console contribution declarations are independently read from optional installed Composer metadata:

```text
extra.coretsia.consoleProviders
```

Each declaration MUST contain exactly `providerClass` and `availability`, with availability equal to `enabled` or `installed-project`.

Declaration order MUST be preserved in `ModuleDescriptor::metadata()['consoleProviders']`. Missing declarations represent an empty list. Invalid declaration shapes, unsupported availability values, invalid provider class names, duplicate classes, and collisions with the same module's runtime provider declarations MUST fail through the canonical manifest provider-validation boundary.

Console provider metadata MUST NOT affect module identity, runtime-module roots, dependency closure, conflict detection, physical installation retention, or the exported `ModulePlan`.

`ModuleGraphResolver` validates all installed descriptors, including unselected descriptors, **before** graph-policy failure selection. It rejects missing selected roots, expands the transitive dependency closure, rejects excluded dependencies including excluded modules absent from the installed manifest, detects conflicts among enabled modules, and detects cycles. Failure precedence and deterministic candidate ordering are specified in ADR-0025. Topological order puts dependencies first and deterministically breaks ties; it is not a final alphabetical sort.

## Fresh post-install verification

After an effectful Composer operation, DependencySync verifies the approved installation plan in a fresh PHP process using the consumer project's current autoload and current Composer-installed metadata.

Every explicit application target is resolved independently:

```text
approved ProjectPackagePlan expectation
    + current target policy
    + installed ModuleManifest
    -> ModuleGraphResolver
    -> target-local ModulePlan
```

The resulting target-local installed graph is compared with the approved planning expectations. A package physically present in `vendor/` because another target selected it or because Composer installed it transitively does not become enabled unless that target's own `ModuleSelection` and graph resolution reach it.

The parent process that executed or initiated a Composer update MUST NOT reuse previously loaded Kernel/package classes or stale installed metadata as post-update verification authority.

## Compile-time operation snapshot and consumer boundary

`KernelArtifactOperation` owns the canonical module-resolution invocation for one artifact compile or verify operation. After resolving the Bootstrap source snapshot, target-local `BootstrapConfig`, and environment input, it MUST invoke `ModuleResolutionOrchestrator::resolveForContainerComposition()` for Console or `ModuleResolutionOrchestrator::resolve()` for a non-Console target.

Each artifact operation MUST perform exactly one requested-target resolution and retain the resulting `ModuleResolution`. Additional Console project target resolution MUST reuse the same installed manifest and requested Console plan.

The same snapshot MUST be passed to `ConfigSourceLocationBuilder` and then to `ArtifactCompiler` or `CacheVerifier` together with the resulting `ConfigSourceSet`:

```text
one compile / verify operation
    -> one BootstrapSourceSnapshot
    -> one target-local BootstrapConfig
    -> Console: resolveForContainerComposition()
    -> non-Console: resolve()
    -> one ModuleResolution
    -> ConfigSourceLocationBuilder
    -> ArtifactCompiler / CacheVerifier
```

Configuration hashing MUST use the same canonical composition policy when deriving the provider graph fingerprint for the selected target.

`ArtifactCompiler`, `CacheVerifier`, `ConfigFingerprintInputBuilder`, and `ConfigKernel` MUST consume their supplied operation inputs. They MUST NOT independently invoke module-resolution orchestration, read the installed manifest again, reconstruct `ModuleResolution`, or rediscover module providers or configuration-source locations.

`RuntimeContainerGraphCompiler` passes the already-supplied `ModuleResolution` and the authoritative application root to `ContainerProviderPlanResolver`; this does not create another installed-manifest discovery or module-resolution run.

CLI commands, HTTP runtime code, database runtime code, and other transport or adapter layers MUST NOT invoke compile-host module-resolution services as alternative orchestration entrypoints.

Every downstream consumer belonging to one compile or verify operation MUST use the `ModuleManifest` and `ModulePlan` from that operation's single `ModuleResolution` snapshot. Production runtime container-definition compilation follows ADR-0030.

## ModulePlan contract and artifact boundary

`ModulePlan::SCHEMA_VERSION = 1` and the canonical `toArray()` payload keys are exactly:

```text
app
enabled
excluded
modules
schemaVersion
topologicalOrder
```

`app` is one of `api`, `console`, `web`, `worker`; `enabled` and `excluded` are disjoint unique sorted runtime ModuleId lists. `topologicalOrder` contains each enabled module once in dependency-first order. `modules` is a canonical map of exactly the enabled module entries (with safe `moduleId`, `composerName`, `requires`, and `conflicts` data). The plan contains no source paths, raw preset or Composer payloads, provider class lists, or installed-manifest snapshot.

`ModulePlan` construction MUST reject contradictory resolved graph state. `enabled` and `excluded` MUST be disjoint; `topologicalOrder` MUST contain every enabled module exactly once and MUST NOT reference a non-enabled module. Every enabled module MUST have exactly one corresponding `ModulePlanEntry`, and no entry may represent a non-enabled module.

Each `ModulePlanEntry` exports exactly these keys in this order:

```text
composerName
conflicts
moduleId
requires
```

The `modules` map is keyed by module id and exported in byte-order `strcmp` order. Its `requires` and `conflicts` values are deterministic module-id lists. Every required dependency of an enabled entry MUST have a corresponding enabled entry; an enabled entry MUST NOT conflict with another enabled entry.

`topologicalOrder` preserves dependency order and MUST NOT be alphabetically sorted during `ModulePlan` normalization. Its order must remain independent of filesystem traversal, installed-package ordering, incidental PHP array insertion order, process locale, and operating-system path representation.

`ModulePlan` MUST NOT store or export application or package installation roots, preset source paths, absolute filesystem paths, provider class lists, provider-order indexes, `ContainerProviderPlan`, `ModuleResolution`, raw Composer or configuration payloads, service instances, containers, closures, resources, or filesystem handles.

`ModuleManifestBuilder` serializes this plan as the payload of the **existing** `module-manifest@1` envelope. The envelope `_meta.schemaVersion` remains `1`; `payload.schemaVersion` remains `ModulePlan::SCHEMA_VERSION == 1`. The exact payload key contract is enforced on read, and `ModulePlanArtifactHydrator` creates the immutable runtime `ModulePlan` from the validated artifact. `config@1`, `container@1`, and `artifact-generation@1` identities remain unchanged.

`ModuleResolution` remains compile-host context.

`ContainerProviderPlanResolver` combines the requested target's native runtime providers, admitted Console contributions where applicable, and selected-target application-owned providers from `<applicationRoot>/apps/providers.php`.

Neither descriptor provider declarations, application provider declarations, effective project membership, additional project plans, nor the installed `ModuleManifest` snapshot are runtime seeds or fields of `ModulePlan`.

`ModuleResolution` is an immutable compile-host value exposing the canonical accessors:

- `manifest(): ModuleManifest` — the authoritative installed manifest snapshot;
- `plan(): ModulePlan` — the requested target's resolved runtime graph;
- `projectTargets(): array` — the complete effective project target membership as a canonical sorted list of AppTarget tokens;
- `projectModulePlans(): array` — the successfully resolved `ModulePlan` values keyed by canonical project target token.

The project membership and project plan collections MUST both be empty for ordinary target-local resolution and non-Console composition.

For Console composition, project membership MUST include Console, and the project plan map MUST contain the same Console `ModulePlan` instance returned by `plan()`. Additional project plans MUST belong to declared project targets and identify their corresponding target. Expected failed targets remain in membership without a corresponding plan entry.

Both project collections MUST retain deterministic target ordering.

The installed manifest MUST be the same snapshot supplied to `ModuleGraphResolver` for the requested plan and all additional project plans. `ModuleResolution` MUST NOT introduce a second discovery run, be serialized into an artifact, become part of `ModulePlan`, be retained by runtime services, or enter the compiled runtime container-definition graph.

Only the validated, artifact-hydrated `ModulePlan` crosses the module-resolution boundary into artifact-runtime boot. Canonical source-host composition uses the requested target's freshly resolved `ModulePlan`. The installed `ModuleManifest` and compile-time provider metadata remain composition-time state.

`ProjectPackagePlan` remains an installation-planning value and MUST NOT cross into runtime boot, replace `ModulePlan`, or be serialized as the runtime module-plan artifact.

## Compile-time container provider plan

`Coretsia\Kernel\Container\Provider\ContainerProviderPlanResolver` consumes one already-resolved `ModuleResolution` and the authoritative application root:

```php
public function resolve(
    ModuleResolution $resolution,
    string $applicationRoot,
): ContainerProviderPlan
```

The application-root argument is mandatory and MUST be supplied explicitly by the owning compile-time operation. It MUST NOT be inferred through an independent root-discovery mechanism or supplied through a compatibility default.

The resolver MUST preserve the single `ModuleResolution` snapshot. It MUST NOT initiate preset loading, module selection, installed-manifest discovery, or graph resolution.

Native runtime providers MUST be selected exclusively from the requested target's `ModulePlan`, processed in its exact `topologicalOrder()`, and retain declaration order within each enabled module.

For each enabled module, the resolver retrieves its `ModuleDescriptor` from the same installed manifest snapshot and reads `ModuleDescriptor::metadata()['providers']`.

For Console composition only, the resolver additionally processes `ModuleDescriptor::metadata()['consoleProviders']` in canonical installed owner ModuleId order using byte-order `strcmp`.

An `enabled` declaration MUST be admitted only when its owner module participates in at least one successfully resolved project target plan and is not explicitly excluded from the Console runtime plan.

An `installed-project` declaration MUST be admitted through its validated installed metadata independently of runtime-module enablement and Console runtime-module exclusion.

Both declaration kinds belong to one Console contribution tier. Admitted declarations MUST retain their original relative order within each owner module, including mixed enabled and installed-project declarations. Owners with no admitted declarations produce no contribution group.

Non-Console composition MUST NOT admit Console contribution providers.

Contribution admission MUST NOT add foreign runtime-module roots, dependency edges, configuration defaults, foreign application providers, or installation requirements.

For every admitted provider class, the resolver MUST:

- validate the safe provider FQCN;
- require the class to exist;
- require its reflected class name to match the declaration exactly;
- require the class to be instantiable;
- require implementation of `ContainerDefinitionProviderInterface`;
- reject a constructor requiring arguments.

Provider class admission MUST NOT instantiate providers or resolve runtime services.

Application-owned provider declarations are read exclusively from:

```
<applicationRoot>/apps/providers.php
```

The declaration returns a plain associative PHP array keyed exclusively by canonical `AppTarget` values.

Each declared target contains an ordered list of application-owned container-definition provider class names.

The declaration is independent of Composer metadata, Bootstrap Phase A configuration, and Phase B configuration roots.

The declaration contract is:

- the application provider file MAY be absent;
- the `apps/` directory MAY be absent;
- any canonical application target MAY be omitted;
- an omitted target or an empty provider list contributes no application providers;
- omission of a target MUST NOT disable that application target;
- an existing invalid or unreadable declaration file MUST fail closed;
- every declared target key and provider-list shape MUST be validated;
- application-owned provider classes declared exclusively for unselected targets MUST NOT be autoloaded or semantically admitted through the application provider declaration.

The selected application target is obtained exclusively from `ModulePlan::app()` belonging to the supplied `ModuleResolution`.

Only the selected target's application-owned provider declarations participate in application provider class admission and the terminal application provider group.

Selected application provider classes MUST satisfy the same canonical provider class requirements as module-owned providers, including class existence, exact reflected class identity, instantiability, and `ContainerDefinitionProviderInterface` implementation.

Application-owned providers form one terminal ordering group after native runtime providers and admitted Console contribution providers.

The resulting canonical provider order is:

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

`ContainerProviderPlan` contains an immutable ordered list of entries with exactly these fields in canonical order:

```php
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

`moduleId` is the canonical owner ModuleId for module-owned entries. `null` is reserved exclusively for application-owned entries.

`enabledTargets` MUST contain canonical, duplicate-free AppTarget tokens sorted by byte-order `strcmp`.

For Console composition, module-owned entries MUST retain actual owner-enabled target membership derived from successfully resolved project target plans. Entries belonging to the same owner module MUST retain identical enabled-target membership.

Native and ordinary contribution entries require non-empty enabled-target membership. Installed-project contribution entries MAY retain empty enabled-target membership.

For non-Console native entries and application-owned entries, `enabledTargets` contains exactly the selected application target. For application-owned entries, this denotes actual provider composition, not runtime-module enablement.

The ordering invariants are:

- `moduleOrder` and `providerOrder` MUST be non-negative integers;
- native `moduleOrder` is the owning module's zero-based position in the complete `ModulePlan::topologicalOrder()`;
- native modules declaring no providers retain their topological positions without producing provider entries;
- native `providerOrder` is the zero-based index in the owning module's declared provider list;
- the first admitted Console contribution owner group starts at `count(ModulePlan::topologicalOrder())`;
- each subsequent admitted contribution owner group increments `moduleOrder` by one;
- contribution `providerOrder` is contiguous and zero-based across all admitted declarations within the owner group, independently of contribution kind;
- application `moduleOrder` equals `count(ModulePlan::topologicalOrder())` plus the number of admitted Console contribution owner groups;
- application `providerOrder` is the contiguous zero-based index in the selected target's declared provider list.

Provider classes MUST be rejected on case-insensitive ASCII duplicate identity across the complete selected provider plan, including collisions between native runtime, Console contribution, and application-owned providers.

`ContainerProviderPlan::providerClasses()` MUST preserve the exact canonical entry order.

The resolver MUST NOT:

- sort providers by FQCN;
- reorder module-declared providers;
- reorder application-declared providers;
- infer application provider order from module metadata;
- introduce an application module identity;
- instantiate providers while constructing the plan;
- retain provider instances;
- extend `ModulePlan` with provider class lists;
- introduce a separate application provider registry;
- introduce runtime provider discovery;
- make application provider declarations participate in runtime module selection or dependency closure.

Application-owned providers do not add runtime module prerequisites, module graph edges, installation requirements, or Composer root requirements.

Provider planning remains compile-host-only and consumes one authoritative `ModuleResolution` snapshot plus its explicitly supplied application root.

Provider class-validation failures and invalid `ContainerProviderPlan` construction MUST surface through the safe container-definition failure reason `provider-invalid`.

`RuntimeContainerGraphCompiler` consumes this plan during compile-time container-definition compilation.

It instantiates providers for that compilation operation, collects their definition sets in provider-plan order, and produces the canonical runtime definition graph.

Provider instances and `ContainerProviderPlan` are not artifact payloads or runtime services.

## Observability and failure precedence

For each requested-target `resolve()` operation, `ModuleResolutionOrchestrator`, not `ModulePlanResolver`, owns the single `kernel.modules_resolve` span, `kernel.modules_resolve_total` counter, `kernel.modules_resolve_duration_ms` observation and safe failure logging. Only `operation=resolve` and one bounded `outcome` token are allowed as span/metric attributes. Allowed outcomes: `success`, `preset_not_found`, `preset_invalid`, `selection_invalid`, `manifest_invalid`, `discovery_source_unsupported`, `conflict`, `required_missing`, `cycle`, `unexpected_failure`. Canonical shadowing is `preset_invalid`; selection policy failure is `selection_invalid`. No filesystem paths, raw payloads, module ids or preset names enter span/metric labels; safe ids in logs are validated and sorted. Span finalization occurs exactly once after a successful start, even if attribute updating or stopwatch access fails; observability failure never replaces the primary exception.

The `kernel.modules_resolve` span lifecycle is:

```text
ModuleResolutionOrchestrator::resolve()
    -> attempt span start
    -> perform module resolution
    -> classify the stable outcome
    -> attempt final safe span attributes
    -> attempt span end
    -> return the result or rethrow the primary exception
```

If span start succeeds, the initial attributes contain only `operation = resolve`. Completion attempts final attributes containing `operation = resolve` and the bounded `outcome` token, then attempts to end the span exactly once. Failure to update attributes MUST NOT prevent the attempt to end the span.

`SpanInterface::recordException()` MUST NOT be called at this resolution boundary. Failure classification is represented by the bounded outcome token.

Known `ModuleResolutionException` failures emit their mapped deterministic outcome. Unexpected throwables emit `unexpected_failure` and MUST be rethrown unchanged; they MUST NOT enter the deterministic module-resolution failure logger.

These span, metric, and outcome requirements apply exclusively to the requested-target `resolve()` operation.

`resolveForContainerComposition()` MUST delegate requested Console target resolution to `resolve()` exactly once. Additional project target plan resolution MUST reuse the shared target-local resolution mechanisms without invoking another observed `resolve()` operation.

An expected non-Console target-local `ModuleResolutionException` isolated during Console composition MUST emit only the canonical safe module-resolution warning:

```text
coretsia.kernel.modules.resolve_failed
```

The warning MUST preserve the canonical safe failure context and filtering policy.

An isolated target-local bootstrap override selection failure does not constitute a `ModuleResolutionException` warning.

Additional target resolution MUST NOT emit another module-resolution span, counter increment, duration observation, or outcome token. Isolated target failures MUST NOT replace or modify the requested Console resolution outcome. Failure to emit an isolated target warning MUST NOT prevent valid Console composition.

Tracer, meter, logger, and stopwatch failures MUST NOT change the module-resolution result or replace its primary exception. When duration measurement is unavailable, the duration metric uses `0` or is omitted according to the observability policy.

Module-resolution exceptions retain the safe message format:

```text
ERROR_CODE: reason-token
```

Exception messages MUST NOT include context values or previous-throwable messages. Safe logging MAY contain a stable error code, reason token, validated safe preset name, and canonical module ids extracted from documented exception-context fields. Module ids MUST be validated, deduplicated, and sorted by byte-order `strcmp`.

Logs, span attributes, and metric labels MUST NOT expose filesystem paths, raw Composer metadata, raw preset or configuration payloads, graph dumps, exception messages, stack traces, secrets, PII, or environment-specific values. Module ids, preset names, and app targets MUST NOT appear in span attributes or metric labels.

Discovery-source validation precedes preset loading and manifest read. Installed descriptor validation precedes graph-policy failures. Within graph policy ADR-0025 defines excluded dependency, enabled conflict, selected-root missing, dependency missing, and cycle precedence. A failed requested-target resolution MUST NOT return a partially resolved `ModulePlan`. An isolated additional project target failure MUST contribute no partial plan; only completely and successfully resolved target-local plans participate in the Console composition projection.

## Provider and factory wiring

`KernelServiceProvider` registers module-resolution, preset-source, and container-provider-planning dependencies as compile-host factories. Factory registration MUST NOT resolve `BootstrapConfig`, `ModuleResolution`, `ModulePlan`, or `ContainerProviderPlan`; load preset files; read Composer installed metadata; scan application directories; load provider classes; instantiate definition providers; or collect container definitions.

Compile-host factory wiring includes `ManifestReaderInterface`, `ComposerManifestReader`, `ModePresetLoaderFactory`, `PresetNamespaceResolver`, `ModuleSelectionFactory`, `ModuleGraphResolver`, `ModulePlanResolver`, `ModuleResolutionOrchestrator`, and `ContainerProviderPlanResolver`.

`FilesystemModePresetLoader` is bound to one selected namespace and the current `BootstrapConfig`. It MUST be created through `ModePresetLoaderFactory::createFor()` during module-resolution orchestration and MUST NOT be registered as a global loader service.

Stateless compile-host resolver and factory services MUST NOT retain operation-specific `BootstrapConfig`, loaded preset objects, installed manifest snapshots, resolved module selections, `ModulePlan`, `ModuleResolution`, `ContainerProviderPlan`, or provider instances.

Per-operation freshness applies to the namespace-bound preset loader, loaded preset policy, effective `ModuleSelection`, installed `ModuleManifest`, resolved `ModulePlan`, `ModuleResolution`, and `ContainerProviderPlan`.

`ContainerProviderPlanResolver` construction performs no module resolution, installed-metadata read, application filesystem access, provider class loading, validation, or provider instantiation.

Those operations belong to its explicit `resolve(ModuleResolution $resolution, string $applicationRoot)` invocation and the subsequent compile-time container-definition compilation boundary.

## Compile-host/runtime boundary

`ModuleResolutionOrchestrator`, `ModulePlanResolver`, `ModuleGraphResolver`, `ModuleSelectionFactory`, `PresetNamespaceResolver`, `ResolvedModuleOverrides`, `ModuleSelection`, preset sources, the preset loader, and Composer metadata discovery remain compile-host-only. They are not runtime graph definitions or runtime seeds. Only an immutable, artifact-hydrated `ModulePlan` (along with the approved runtime config and path seeds) crosses into artifact-runtime boot. Worker runtime consumers read that plan without re-running Phase A selection, preset loading or installed discovery.

DependencySync planning, installation-catalog loading, Composer reconciliation/execution, and post-install verification are explicit consumer tooling operations. They MUST NOT execute as part of HTTP, CLI application, worker, or other runtime boot, and runtime boot MUST NOT consume `ProjectPackagePlan` or the release installation catalog.

## Consequences

The preset name remains a resolved bootstrap selection input; the preset source never becomes runtime intent by itself. Per-target overrides are validated at bootstrap, runtime graph selection is explicit, and no file's incidental presence changes namespace ownership. Artifact identity remains stable while its strict payload contract is the one defined above.

One Kernel graph-policy owner now serves both validated pre-install catalog entries and installed runtime descriptors without merging their source semantics. Pre-install planning does not pretend optional packages are already installed; installed resolution never treats the release catalog as installed state.

Each explicit application target retains its own `ModulePlan` even though DependencySync forms one project-wide Composer graph. Physical installation of a package does not automatically enable its runtime module for unrelated targets.

## Non-goals

This ADR defines the module-resolution boundary used by installation planning and post-install verification, but it does not define Composer root ownership, solver policy, manifest reconciliation, subprocess recovery, package publication, or the DependencySync execution protocol. Those rules are owned by ADR-0033 and `docs/ssot/application-dependency-sync.md`.

It does not define module boot lifecycle, runtime service-provider lifecycle, provider instance construction, execution of provider `define()` methods, collection or merging of provider-produced definition sets, or the internal compilation rules for canonical runtime container definitions. The production container-definition boundary is specified by ADR-0030.

It does not define configuration Phase B merge, artifact writing, CLI command output, HTTP routing or middleware selection, or platform-specific runtime behavior.

It does not introduce application-local module-selection files, automatic runtime module discovery from application or package filesystem layout, or an alternative module-resolution orchestration entrypoint.

It does not introduce new artifact identities or schema versions, runtime preset loading, runtime installed-manifest discovery, or runtime graph recomputation.

## Related SSoT

- `docs/ssot/application-dependency-sync.md`
- `docs/ssot/modes.md`
- `docs/ssot/modules-and-manifests.md`
- `docs/ssot/config-roots.md`
- `docs/ssot/runtime-container-definitions.md`
- `docs/ssot/artifacts.md`
- `docs/ssot/observability.md`

## Related ADRs

- `docs/adr/ADR-0001-module-descriptor-manifest-modepreset-ports.md`
- `docs/adr/ADR-0023-kernel-bootstrap-phase-a.md`
- `docs/adr/ADR-0025-kernel-conflicts-exclusion-policy.md`
- `docs/adr/ADR-0028-kernel-artifacts-fingerprint-cache-verify.md`
- `docs/adr/ADR-0029-kernel-container-compile-artifact.md`
- `docs/adr/ADR-0030-canonical-runtime-container-definitions.md`
- `docs/adr/ADR-0033-application-dependency-sync-installation-intent.md`
