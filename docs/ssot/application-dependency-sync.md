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

# Application Dependency Sync SSoT

```yaml
owner: core/kernel
```

## Scope

This document is the Single Source of Truth for configuration-owned consumer installation intent, Kernel package planning, managed Composer root reconciliation, Composer execution policy, fresh installed verification, recovery semantics, and the shipped consumer dependency-sync adapter.

It governs the consumer-side DependencySync subsystem for one consumer project and its effective configuration-owned application set. Explicit programmatic installation intent remains available for read-only planning but MUST NOT override configuration-owned membership during effectful synchronization.

## Normative language

The words MUST, MUST NOT, SHOULD, SHOULD NOT, and MAY are normative.

## Goal

Coretsia needs one deterministic consumer-side path from configuration-owned application installation intent to a physically compatible Composer graph without turning runtime boot, preset selection, or installed module discovery into package-management mechanisms.

The subsystem therefore exists to:

- derive the effective application set from canonical Bootstrap Phase A configuration and resolve installation policy independently for every selected target;
- map validated runtime `ModuleId` values to materialized Coretsia Composer package identities only through the release installation catalog;
- derive one deterministic project-wide physical package union while preserving target-local runtime policy;
- reconcile only DependencySync-owned Coretsia root requirements and preserve project-owned state;
- execute Composer effects only after explicit authorization;
- verify the resulting installed state in a fresh process and produce one valid target-local `ModulePlan` per selected target;
- fail closed with stable machine codes and truthful recovery semantics.

## Authority and ownership

The Kernel owns application dependency synchronization policy and orchestration.

The governed Kernel implementation is under:

```text
packages/core/kernel/src/DependencySync/**
packages/core/kernel/bin/dependency-sync-verify.php
packages/core/kernel/resources/packaging/installation-catalog.php
```

The shipped consumer integration seam is:

```text
packages/applications/skeleton/bin/dependency-sync.php
```

Repository authoring owns generation of the distributed installation catalog through:

```text
tools/build/installation_catalog.php
```

Repository tooling is not a consumer/runtime dependency.

Foundation may provide domain-neutral lower-level primitives such as `ScopedFileLock` and stable JSON decoding.

Reuse of those primitives does not transfer DependencySync ownership out of Kernel.

## Source-of-truth boundaries

This SSoT owns configuration-owned installation intent, package planning, managed Composer root ownership, effect policy, project locking, recovery, fresh installed verification, machine failure codes, and the shipped consumer workflow.

Adjacent contracts remain owned by their dedicated sources:

- `docs/ssot/modes.md` owns `ModePreset`, effective preset policy, target-local overrides, and the `ModePreset` → `ModuleSelection` boundary;
- `docs/ssot/modules-and-manifests.md` owns installed `ModuleManifest` and target-local `ModulePlan` semantics;
- `docs/ssot/runtime-container-definitions.md` owns canonical application-owned provider declarations and runtime container composition; these declarations do not participate in DependencySync installation planning;
- `docs/architecture/PACKAGING.md` owns package identity, distribution, and release-line packaging policy;
- `docs/architecture/DEPENDENCIES.md` owns package and implementation dependency direction;
- ADR-0033 owns the architectural decision to derive consumer Composer state from configuration-owned installation intent.

This SSoT MUST NOT be interpreted as redefining those contracts.

## Core invariants

- The effectful installation application set is the canonical effective project membership derived from configuration-owned application membership and the mandatory Console source host.
- One Bootstrap Phase A source snapshot supplies configured `activeTargets`. `BootstrapSourceSnapshot::effectiveActiveTargets()` uses `['web']` when membership is absent; an explicitly empty value is invalid.
- `BootstrapSourceSnapshot::effectiveProjectTargets()` derives the unique, byte-order-sorted effective project target set, including `console`, without modifying configured `activeTargets`.
- Application directories, preset-map keys, module-override keys, installed packages, and runtime metadata MUST NOT infer target membership.
- An explicit `ProjectInstallationIntent` MAY select another application set for read-only planning or review, but effectful synchronization MUST use the configuration-derived effective project target set.
- Temporary fixed presets MAY affect read-only planning and review only. Effectful synchronization MUST reject them before Composer effects.
- `BootstrapSourceSnapshot` is project-wide; `BootstrapConfig` and `ModuleSelection` remain target-local.
- Every selected target resolves its effective preset and `ModuleSelection` independently through the existing Kernel Phase A path.
- `ModuleId` and Composer package identity are distinct; package identity is obtained only from the release installation catalog.
- The project-wide module/package union is physical installation intent only; runtime exclusion and conflict semantics remain target-local.
- One consumer project has one `composer.json`, one `composer.lock`, and one `vendor/` graph for all selected targets.
- Only tracked DependencySync-managed Coretsia root requirements may be rewritten or removed.
- Untracked roots are project-owned, including untracked `coretsia/*` roots.
- Explicit non-Coretsia roots are protected project state and MUST retain their root, lock, and installed identities across synchronization.
- DependencySync planning and Composer effects MUST NOT run during runtime boot.
- Composer effects require explicit apply authorization; review remains non-effectful.
- Successful effectful synchronization requires current lock/vendor state, an approved configuration-derived installation identity, and fresh installed verification for every effective project target.
- Effectful synchronization MUST re-resolve the configuration-owned application set and installation-relevant bootstrap state under the project lock before Composer effects.
- A repeated unchanged synchronization from a fresh process is a stable no-op.
- Recovery semantics MUST remain truthful: DependencySync does not promise atomic rollback of `composer.json`, `composer.lock`, and `vendor/`.

## Installation intent

Configuration-driven DependencySync operations MUST derive their application membership from one canonical `BootstrapSourceSnapshot` produced by `BootstrapSourceResolver::resolveApplicationRoot()` for the consumer project root.

The project-wide bootstrap-only `activeTargets` value is defined through `config/app.php` or permitted `CORETSIA_BOOT_ACTIVE_TARGETS` environment sources. It is not a field of target-local `BootstrapConfig`.

The canonical AppTarget tokens are:

```text
api
console
web
worker
```

The configured and effective installation membership rules are:

- A configured `activeTargets` MUST contain a non-empty list of unique canonical AppTarget values.
- If `activeTargets` is absent from every permitted bootstrap source, `BootstrapSourceSnapshot::effectiveActiveTargets()` supplies `['web']`.
- An explicitly empty `activeTargets` MUST fail validation instead of representing an empty installation.
- Each valid higher-priority `activeTargets` list replaces the entire lower-priority list.
- Preset-map keys, module-override keys, application directories, installed packages, and runtime metadata MUST NOT add or remove application membership implicitly.
- Configuration-driven installation MUST derive its application set through `BootstrapSourceSnapshot::effectiveProjectTargets()`.
- The effective project target set MUST include `console` independently of explicit configured Console membership.
- The mandatory Console membership MUST NOT mutate configured `activeTargets` or enable CLI in any non-Console runtime plan.

Kernel-owned `ProjectApplicationSet` validates canonical application membership, uniqueness, non-emptiness, and deterministic ordering.

`ProjectInstallationIntent` retains one immutable `ProjectApplicationSet` and an optional `fixedPresetByTarget` map. A fixed preset MUST refer to an application already in the selected set.

`ProjectDependencySync::planConfigured()` derives the effective project application set from the current Bootstrap source snapshot and MAY accept temporary target-qualified fixed presets for read-only planning.

`ProjectDependencySync::synchronizeConfigured()` derives the effective project application set from current configuration through the same canonical membership policy. A non-effectful review MAY use temporary fixed presets; effectful synchronization MUST reject any non-empty fixed-preset map.

The existing programmatic `ProjectDependencySync::plan()` and non-effectful `synchronize()` MAY accept an explicit `ProjectInstallationIntent` for read-only analysis.

For effectful `ProjectDependencySync::synchronize()`, the explicit application set MUST exactly equal the `ProjectApplicationSet` derived from current effective project membership, including mandatory Console membership. A mismatch MUST fail with `INSTALLATION_INTENT_INVALID` before Composer effects. Any non-empty `fixedPresetByTarget` MUST also fail, regardless of whether its values match persistent configuration.

Normal target-local preset precedence is:

```text
BootstrapInput::preset()
    -> merged presets[appTarget]
    -> merged global preset
    -> kernel.boot.default_preset
```

A temporary fixed preset is passed through the existing explicit `BootstrapInput::preset()` seam for the selected target only. It MUST NOT be persisted to `config/app.php`, dotenv files, Composer metadata, or an independent preset registry.

During effectful synchronization, temporary fixed presets are forbidden; the resolved target-local presets come exclusively from effective persistent bootstrap configuration and Kernel defaults.

`moduleOverrides[target].include` and `moduleOverrides[target].exclude` remain target-local runtime selection policy. Excluding a module from one target MUST NOT remove a physical package still required by another target.

Neither configured `activeTargets` nor derived effective project membership may change `BootstrapInput::appTarget()` or implicitly select the runtime target of any application entrypoint.

## Installation planning

Configuration-driven planning MUST resolve one immutable `BootstrapSourceSnapshot` for the complete planning attempt before constructing the effective `ProjectApplicationSet`.

The same snapshot and immutable environment repository MUST be reused for every selected target. Neither `config/app.php`, dotenv layers, nor process environment values may be independently reloaded for each target.

The canonical pipeline is:

```text
consumer application root
    -> BootstrapSourceResolver
    -> one BootstrapSourceSnapshot
    -> BootstrapSourceSnapshot::effectiveProjectTargets()
    -> ProjectApplicationSet
    -> ProjectInstallationIntent
    -> BootstrapConfigResolver per target (same snapshot)
    -> target-local namespace-bound ModePreset
    -> target-local ModuleSelection
    -> ReleaseInstallationCatalog
    -> ModuleGraphResolver::resolveEntries() per target
    -> target-local module role validation
    -> project-wide enabled module union
    -> ProjectPackagePlan
```

`ModuleSelection` is Kernel-internal and MUST NOT be serialized as the public installation plan.

`ProjectPackagePlan` is immutable and deterministic. It records:

```text
applications
effectivePresetsByTarget
fixedPresetByTarget
enabledModuleIdsByTarget
excludedModuleIdsByTarget
unionModuleIds
expectedModuleMetadataById
desiredRootRequirements
bootstrapInstallationIdentity (internal)
```

The canonical bootstrap installation identity is derived from the approved application set, frozen appEnv, frozen environment source policy, effective presets, and effective module overrides of the selected targets. Configuration-driven installation therefore includes the effective Console preset and Console module overrides independently of explicit configured Console membership.

The identity MUST NOT include target-specific overrides outside the approved application set, debug, artifactsCacheDir, arbitrary package environment values, raw dotenv JSON, source provenance, credentials, or absolute application-root paths.

`ProjectPackagePlan::equals()` MUST include the canonical bootstrap installation identity so that configuration-relevant drift is detected even when the physical Composer package union happens to remain unchanged.

The internal identity is required for approved planning and verification but MUST NOT be added to the public Skeleton plan/review/apply JSON payload.

The internal approved planning payload uses `schemaVersion=1` and requires `bootstrapInstallationIdentity`. The public plan/review/apply JSON protocols use `schemaVersion=1`. Approved payloads that omit required fields or violate exact-key validation MUST fail closed through the canonical verification error boundary.

All deterministic sets/maps use canonical byte-order ordering.

The project-wide union is physical installation intent only. Runtime conflict and exclusion semantics remain per target.

### Application-owned provider composition boundary

The canonical application-owned provider declaration is:

```text
<applicationRoot>/apps/providers.php
```

Its declaration shape, selected-target admission, provider ordering, and runtime definition contribution semantics are owned by:

```text
docs/ssot/runtime-container-definitions.md
```

Application-owned provider composition is independent of runtime module installation planning.

DependencySync MUST derive runtime package installation intent exclusively from the existing configuration-driven application membership, target-local presets, module overrides, canonical module dependency closure, and release installation catalog.

The application-owned `apps/providers.php` declaration MUST NOT participate in:

- effective `activeTargets` resolution;
- `ProjectApplicationSet` construction;
- `ProjectInstallationIntent`;
- target-local `ModuleSelection`;
- canonical module dependency closure;
- `ProjectPackagePlan`;
- `bootstrapInstallationIdentity`;
- release installation catalog membership;
- desired managed Composer root requirements.

DependencySync MUST NOT load, validate, discover, instantiate, or register application-owned container definition providers.

Application-owned providers are not runtime modules. Their identities MUST NOT become `ModuleId` values, module dependency edges, preset roots, module overrides, installed module metadata, or application-specific required-module declarations.

Changing the application provider declaration or its selected-target provider list MUST NOT independently change the DependencySync installation plan or require managed Coretsia Composer requirement mutation.

Application provider classes are loaded through the consumer project's existing Composer autoload configuration. Composer autoload declarations and application-owned Composer requirements remain project-owned. Any additional third-party dependency required by application code remains subject to ordinary consumer-owned Composer management.

No provider-driven package installation planning, application module identity, application-specific required-module declaration, root self-requirement, or secondary installation catalog is introduced.

### Package-owned Console provider composition boundary

Installed runtime provider declarations and `extra.coretsia.consoleProviders` describe container composition, not installation intent.

The canonical provider metadata, admission, and ordering rules are owned by `docs/ssot/modules-and-manifests.md` and `docs/ssot/runtime-container-definitions.md`.

Neither runtime provider declarations nor Console contribution declarations may participate in:

- canonical module selection or role-required root calculation;
- module dependency or conflict edges;
- the release installation catalog module record;
- target-local installation dependency closure;
- `expectedModuleMetadataById`;
- `bootstrapInstallationIdentity`;
- desired managed Composer root requirements.

Changes limited to valid provider declarations or their declaration order MUST NOT independently change the approved `ProjectPackagePlan` identity or require managed Composer root mutation.

Fresh installed verification MUST still validate installed module metadata through the canonical manifest reader. Malformed provider declarations fail through the existing installed manifest validation boundary rather than through an independent provider approval contract.

Installed-project contribution availability requires physical installation of the owning package. Such a declaration does not authorize selecting that package or retaining an otherwise removable DependencySync-managed root.

Configured apply MUST NOT inspect running processes, active Worker supervisors, lifecycle locks, locators, routes, or maintenance state to determine installation membership or retain Composer packages.

DependencySync MUST NOT start, stop, restart, or otherwise manage runtime lifecycle resources as a package synchronization side effect.

## Release installation catalog

Pre-install planning MUST use the committed Kernel package resource:

```text
packages/core/kernel/resources/packaging/installation-catalog.php
```

The current schema is `1` and contains:

```text
schemaVersion
releaseLine
publicConstraint
modules
```

Each module record contains exactly the consumer-safe planning fields:

```text
composerName
requires
conflicts
```

The canonical materialized installation catalog MUST establish these identities:

| ModuleId                   | Composer package                    | Module dependencies                                                                                   |
|----------------------------|-------------------------------------|-------------------------------------------------------------------------------------------------------|
| `core.foundation`          | `coretsia/core-foundation`          | —                                                                                                     |
| `core.kernel`              | `coretsia/core-kernel`              | `core.foundation`                                                                                     |
| `platform.cli`             | `coretsia/platform-cli`             | `core.kernel`, `platform.errors`, `platform.redaction`                                                |
| `platform.errors`          | `coretsia/platform-errors`          | `core.foundation`, `platform.redaction`                                                               |
| `platform.http`            | `coretsia/platform-http`            | `core.foundation`, `core.kernel`, `platform.redaction`                                                |
| `platform.http-app`        | `coretsia/platform-http-app`        | `core.foundation`, `platform.errors`, `platform.http`, `platform.problem-details`, `platform.routing` |
| `platform.logging`         | `coretsia/platform-logging`         | `core.foundation`, `core.kernel`, `platform.redaction`                                                |
| `platform.metrics`         | `coretsia/platform-metrics`         | `core.foundation`                                                                                     |
| `platform.problem-details` | `coretsia/platform-problem-details` | `core.foundation`, `platform.errors`                                                                  |
| `platform.redaction`       | `coretsia/platform-redaction`       | `core.foundation`                                                                                     |
| `platform.routing`         | `coretsia/platform-routing`         | `core.foundation`, `core.kernel`, `platform.redaction`                                                |
| `platform.tracing`         | `coretsia/platform-tracing`         | `core.foundation`                                                                                     |
| `platform.worker`          | `coretsia/platform-worker`          | `core.kernel`                                                                                         |

The catalog is generated by repository-only authoring tooling:

```bash
php tools/build/installation_catalog.php --apply
php tools/build/installation_catalog.php --check
```

The generator derives catalog entries from validated package manifests and release-line policy.

The materialized catalog MUST contain `platform.logging` and its complete required-module closure before planning any canonical preset; a stale catalog missing a selected logging module fails closed instead of silently substituting Foundation `NoopLogger`. Catalog generation and its rerun-no-diff check MUST be completed before release.

Repository source paths MUST NOT appear in the distributed catalog.

Consumer/runtime code MUST NOT use the repository tooling package index as an installation catalog.

Unknown modules, dangling module edges, inconsistent release policy, invalid catalog shape, or a missing Kernel catalog resource MUST fail closed.

## Bootstrap floor

DependencySync executes after the consumer Kernel-only Composer baseline is installed and `vendor/autoload.php` exists.

The canonical bootstrap requirement is supplied by the Skeleton's project-owned `coretsia/framework` metapackage:

```text
coretsia/skeleton
    -> coretsia/framework
        -> php
        -> coretsia/core-kernel
            -> coretsia/core-contracts
            -> coretsia/core-foundation
                -> coretsia/core-contracts
```

The graph illustrates the minimal Coretsia bootstrap dependency closure; Composer may install additional transitive dependencies declared by the participating packages.

`coretsia/framework` is a dependency-only metapackage. Its direct Composer requirements MUST remain limited to `php` and `coretsia/core-kernel`. It does not own a second runtime, preset registry, or dependency-sync implementation.

The initial baseline MUST NOT require `coretsia/platform-cli` or `coretsia/platform-logging`.

The project-owned Skeleton launcher provides three early operations independently of the installed platform CLI:

```bash
php coretsia plan
php coretsia review
php coretsia apply
```

These operations use the Kernel-owned DependencySync subsystem through the Skeleton adapter. They do not require the Micro runtime to have been installed.

Before the applicable mode packages have been installed, ordinary commands such as `list`, `help`, and `doctor` through `platform.cli` are not guaranteed to be available.

The default Kernel preset is `micro` through `kernel.boot.default_preset`.

Canonical Micro selection requires `core.foundation` and `core.kernel`, selects `platform.logging` as a common selectable root, and adds the selected target's canonical roots and application-role requirements.

`platform.cli` is mandatory for the Console role. It MUST NOT be enabled in any non-Console runtime plan.

The initial Composer baseline and the default Micro runtime selection MUST NOT be treated as equivalent physical installation states.

DependencySync resolves each selected target's required packages independently through the release installation catalog and derives the physical module union across effective project membership.

The following examples assume a fresh configured installation, the stated global preset, no target-local overrides, and no independently installed additional Coretsia runtime packages.

| Configured membership                              | Preset                       | Effective project membership                           | Planned physical module union                                                                                                                                                                                                               |
|----------------------------------------------------|------------------------------|--------------------------------------------------------|---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `console`                                          | `micro`                      | `console`                                              | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.logging`, `platform.redaction`                                                                                                                               |
| `web`, `api`, or omitted membership (Web fallback) | `micro`, `express`, `hybrid` | mandatory Console plus the configured effective target | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.problem-details`, `platform.redaction`, `platform.routing`                                         |
| `web`, `api`, or both                              | `enterprise`                 | mandatory Console plus the configured targets          | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.metrics`, `platform.problem-details`, `platform.redaction`, `platform.routing`, `platform.tracing` |
| `worker`                                           | `micro`, `express`           | `console`, `worker`                                    | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.logging`, `platform.redaction`                                                                                                                               |
| `worker`                                           | `hybrid`                     | `console`, `worker`                                    | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.logging`, `platform.redaction`, `platform.worker`                                                                                                            |
| `worker`                                           | `enterprise`                 | `console`, `worker`                                    | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.logging`, `platform.metrics`, `platform.redaction`, `platform.tracing`, `platform.worker`                                                                    |

The exact individual target-local roots and resolved dependency closures are defined by `docs/ssot/modes.md`.

The configured Web/API-only installation includes the physical CLI package and its dependency closure because the separate Console source host requires them. `ModulePlan(web)` and `ModulePlan(api)` do not enable `platform.cli`.

Selecting `hybrid` or `enterprise` for Web/API-only projects does not select `platform.worker` solely because of the preset name.

Configured Hybrid and Enterprise Worker-only installation selects the mandatory Console CLI closure and the Worker runtime closure without implicitly selecting HTTP, HttpApp, Problem Details, or Routing packages.

Worker membership under Micro or Express does not by itself select `platform.worker`. An explicit valid Worker-local module inclusion MAY select that module.

These physical module unions describe desired managed Coretsia runtime package intent, not every package in Composer's solved vendor graph. Composer package dependencies and independently owned root requirements may retain additional packages.

Selecting or resolving a preset does not install physical packages. Only explicitly authorized DependencySync apply may reconcile the required managed Composer roots and installed vendor state.

An explicit target-local exclusion of `platform.logging` affects that target's selection. A package required by another selected target remains in the physical union. The project-wide union is recomputed from all selected target-local closures.

If no logging provider is selected, `LoggerInterface` retains the Foundation `NoopLogger` binding. A selected but missing module, or an excluded required transitive dependency, fails through existing Kernel graph policy rather than silently selecting a fallback.

Every planned target MUST resolve a module closure containing `core.kernel`.

DependencySync does not provide a zero-vendor bootstrap path. Baseline installation and runtime boot MUST NOT implicitly run DependencySync plan, review, apply, or Composer reconciliation.

## Managed Composer root ownership

DependencySync owns only root requirements recorded in:

```text
extra.coretsia.dependencySync
```

Canonical marker shape:

```json
{
  "extra": {
    "coretsia": {
      "dependencySync": {
        "schemaVersion": 1,
        "managedRequire": [
          "coretsia/core-foundation",
          "coretsia/core-kernel",
          "coretsia/platform-cli",
          "coretsia/platform-errors",
          "coretsia/platform-logging",
          "coretsia/platform-redaction"
        ],
        "lastAppliedRequire": {
          "coretsia/core-foundation": "<applied-constraint>",
          "coretsia/core-kernel": "<applied-constraint>",
          "coretsia/platform-cli": "<applied-constraint>",
          "coretsia/platform-errors": "<applied-constraint>",
          "coretsia/platform-logging": "<applied-constraint>",
          "coretsia/platform-redaction": "<applied-constraint>"
        }
      }
    }
  }
}
```

The marker illustrates an explicitly applied `micro` installation plan.

`<applied-constraint>` is documentation-only notation, not a literal Composer constraint or a value resolved dynamically at runtime. In an actual consumer `composer.json`, every `lastAppliedRequire` entry MUST contain the exact concrete constraint recorded when DependencySync last successfully applied the corresponding managed root requirement.

The desired constraints are derived from the active release installation catalog policy. The recorded constraints remain unchanged until an explicitly authorized DependencySync operation successfully updates the managed requirements.

Documentation examples MUST NOT require changes solely because the Coretsia release line changes.

Baseline Composer installation does not create or claim DependencySync-managed root requirements.

`managedRequire` MUST be unique and `strcmp`-sorted.

`lastAppliedRequire` MUST contain exactly the same package keys.

A managed root MAY be rewritten or removed only while its current root constraint still equals the recorded `lastAppliedRequire` value.

Divergence MUST fail with `MANAGED_STATE_CONFLICT`.

An untracked root requirement is project-owned.

DependencySync MUST preserve it and MUST NOT add it to the marker merely because it is a Coretsia package.

`coretsia/framework` in the skeleton is project-owned baseline state.

Application-owned Composer metadata, including `autoload` and `autoload-dev` declarations, remains project-owned and MUST be preserved by DependencySync.

`preservedSatisfiers` is the deterministic map of desired package identities already satisfied by project-owned root `require` entries, with their existing constraints.

These entries satisfy the physical package plan without transferring ownership into `managedRequire`, changing their constraints, or adding them to `lastAppliedRequire`.

The `preservedSatisfiers` result MUST remain available through the existing plan/review/apply result contract.

If a desired Coretsia package already exists in project-owned `require`, its existing constraint MUST be preserved and MAY satisfy the package plan.

If a desired Coretsia package exists only in project-owned `require-dev`, synchronization MUST fail with `COMPOSER_UNSUPPORTED_POLICY` rather than moving or duplicating it.

All application-owned Composer metadata and unrelated `composer.json` values outside the managed subtree MUST preserve their JSON object/list/value semantics.

## Protected third-party roots

Every explicit root package whose Composer name does not start with `coretsia/` is protected project state when it appears in `require` or `require-dev`.

For every protected root, a synchronization MUST preserve:

- the `composer.json` constraint;
- locked package type/version identity;
- locked source/dist reference identity when present;
- installed presence/version/reference identity;
- required physical package-root presence for non-metapackage installations.

DependencySync update targets MUST contain Coretsia root package names only.

A solve that requires changing a protected root MUST fail rather than widening the update scope.

Broad update authorization MUST NOT override protected-root identity.

Missing or stale lock state with any protected root MUST fail before an unrestricted Composer update.

## Consumer workflow

The canonical consumer workflow is:

```text
Kernel-only Composer baseline installation
    -> configuration-owned activeTargets
    -> effective project membership including mandatory Console
    -> target-local effective presets and module policy
    -> plan
    -> review
    -> explicitly authorized apply
    -> Composer lock/vendor validation
    -> fresh-process configuration and installed ModulePlan verification
```

The shipped Skeleton project-root launcher is:

```text
coretsia
```

It MUST route only the exact operations `plan`, `review`, and `apply` to the project-owned adapter:

```text
bin/dependency-sync.php
```

Routing occurs before ordinary Composer-installed `platform.cli` host boot. The launcher forwards original argv without interpreting options, selecting targets, or implementing DependencySync policy.

The canonical commands, executed from the Skeleton application root, are:

```bash
php coretsia plan
php coretsia review
php coretsia apply
```

The equivalent direct adapter invocations are:

```bash
php bin/dependency-sync.php plan
php bin/dependency-sync.php review
php bin/dependency-sync.php apply
```

The application set is derived from one Bootstrap Phase A source snapshot using `BootstrapSourceSnapshot::effectiveProjectTargets()`. Configured `activeTargets` is supplied by `config/app.php` and permitted environment sources; absent membership uses the Web fallback before the mandatory Console source host is included.

The adapter MUST NOT parse `config/app.php` or dotenv independently, infer application membership from directories, or construct a separate installation intent policy. `ProjectDependencySync` owns configuration-driven resolution.

`--target` is not supported by any of the six DependencySync invocations above. Passing it MUST fail with `INSTALLATION_INTENT_INVALID` before Composer effects, synchronization locking, or project-file changes.

This restriction does not change `--target` in ordinary Kernel Ops, `platform.cli`, Worker, or unrelated commands, which retain their own explicit runtime target-selection contracts.

### Operations

| Operation | Behavior                                                                                                                                                           |
|-----------|--------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `plan`    | Resolves effective project membership, including the mandatory Console source host, and returns a deterministic physical installation plan without synchronization |
| `review`  | Performs read-only reconciliation and validation using `apply=false`; it does not intentionally mutate Composer state                                              |
| `apply`   | Uses current persistent effective bootstrap configuration, performs authorized synchronization, and verifies the resulting installed state in a fresh PHP process  |

A temporary target-qualified preset override is supported only for `plan` and `review`:

```bash
php coretsia plan --preset=web=enterprise
php coretsia review --preset=web=enterprise
```

Equivalent direct invocations are:

```bash
php bin/dependency-sync.php plan --preset=web=enterprise
php bin/dependency-sync.php review --preset=web=enterprise
```

The syntax is exactly:

```text
--preset=<target>=<preset>
```

Each target MUST belong to the effective application set. Duplicate target assignments and invalid preset tokens MUST fail with `INSTALLATION_INTENT_INVALID`.

The temporary override affects only the specified target's read-only planning result. It MUST NOT change configuration files, source snapshots for other targets, persistent installation state, or the configured application set.

`apply` MUST reject every `--preset` argument, even when its value equals the configured effective preset.

An actual preset change MUST be made through the permitted persistent bootstrap configuration sources before running ordinary apply.

### Apply authorization

The existing effect authorization flags are apply-only:

```text
--allow-composer-scripts
--allow-composer-plugins
--allow-broad-update
--allow-repair
```

They retain the execution-policy semantics defined below. Scripts and plugins remain disabled unless separately authorized.

The adapter MUST reject these flags for `plan` and `review`. Unknown arguments, duplicate flags, unsupported `--target`, and apply-time `--preset` MUST be rejected before effectful execution.

### Machine JSON protocol

Each adapter invocation MUST emit exactly one machine JSON document on stdout.

Successful output retains the existing public envelope:

```json
{
  "schemaVersion": 1,
  "status": "ok",
  "operation": "plan",
  "result": {}
}
```

The actual `result` object for `plan` contains the canonical plan payload. For `review` and `apply`, it contains the existing synchronization result payload, including the plan.

Failure retains the existing public envelope:

```json
{
  "schemaVersion": 1,
  "status": "error",
  "code": "INSTALLATION_INTENT_INVALID",
  "context": {}
}
```

The adapter exits with status `0` for a successful `status = ok` response.

The adapter exits with status `1` for a `status = error` response.

Individual DependencySync error codes MUST NOT introduce separate process exit statuses.

The adapter MUST use the canonical machine JSON envelope with `schemaVersion=1`, the stable `DependencySyncErrorCodes` registry, bounded sanitized error context, canonical field ordering, exact field ownership, and the exit-code contract defined above.

The public plan payload MUST NOT expose the internal `bootstrapInstallationIdentity`, raw bootstrap source snapshots, environment values, or credentials.

These project-local operations are not `cli.command` catalog entries. They do not add implicit dependency synchronization to normal CLI or runtime boot.

## Composer execution policy

One consumer project has one `composer.json`, one `composer.lock`, and one `vendor/` graph for all selected targets.

DependencySync MUST NOT run during runtime boot.

Before effects, DependencySync validates that the lock is current using a non-mutating Composer validation command with scripts/plugins disabled.

When the reconciled manifest changed and the existing lock is current, DependencySync performs one constrained update whose explicit package targets are the reconciled Coretsia root requirements and whose dependency scope uses Composer `--with-dependencies`.

`allowBroadUpdate=true` only authorizes a full update when a documented state requires it.

It MUST NOT widen a healthy constrained solve merely because broad update was permitted.

`allowRepair=true` authorizes one Composer install repair only for installed-vendor incompleteness.

It MUST NOT turn semantic plan/metadata divergence into a generic install repair.

Composer scripts and plugins are disabled unless their dedicated policy flags are explicitly enabled.

Composer and verifier processes MUST execute through exact argv without shell fallback, with bounded stdin/stdout/stderr handling and configured timeouts.

On Windows, DependencySync MUST resolve Composer to a supported executable file or PHP script before process execution.

Supported Windows Composer file extensions are `.com`, `.exe`, `.bat`, `.cmd`, `.phar`, and `.php`.

For a bare executable token:

- a supported existing `COMPOSER_BINARY` target takes precedence for the default `composer` token;
- executable discovery follows the directory order of the PHP process `PATH`;
- an extension-qualified token is searched as supplied;
- an extensionless token uses supported `PATHEXT` entries in their declared order, followed by missing supported extensions in the canonical order `.com`, `.exe`, `.bat`, `.cmd`, `.phar`, `.php`;
- unsupported or unresolved executable candidates MUST NOT prevent discovery of a subsequent supported candidate.

Windows `.bat` and `.cmd` Composer launchers MUST be resolved to an existing sibling `.phar` or `.php` script, in that order, without executing the launcher through a command shell.

Resolved Composer `.phar` and `.php` scripts MUST run through the current `PHP_BINARY`. Explicit executable paths containing spaces remain literal argv values.

POSIX bare executable tokens retain direct executable lookup without Windows-specific resolution.

Unresolved Windows Composer executables MUST fail with `COMPOSER_EXECUTION_FAILED` before process execution. Composer discovery MUST NOT retry an already started Composer process or alter dependency synchronization execution authorization and recovery semantics.

## Configuration-owned approval and locked replan

Effectful synchronization MUST use one approved `ProjectPackagePlan` derived from current configuration-owned application membership and one approved `BootstrapSourceSnapshot`.

The invocation-local replan callback runs under the consumer project lock, before Composer effects. It MUST resolve a new `BootstrapSourceSnapshot`, rederive effective project membership through `effectiveProjectTargets()`, reconstruct `ProjectInstallationIntent`, and construct a complete new `ProjectPackagePlan`.

The locked replan MUST NOT trust only the original explicit application set or reuse the original source snapshot.

The new plan MUST be compared against the approved plan through `ProjectPackagePlan::equals()`, including the canonical bootstrap installation identity.

A change in the approved effective project membership, effective selected-target preset, effective selected-target module overrides, frozen appEnv, or environment source policy MUST fail with `PROJECT_STATE_CHANGED` before Composer effects.

A Bootstrap source failure detected during locked replan MUST also become `PROJECT_STATE_CHANGED` when identified through the canonical bounded `BootstrapException` source error context. Independent preset, catalog, or module-graph failures MUST retain their own existing error codes.

The comparison uses normalized effective installation-relevant values, not raw dotenv bytes or source provenance.

Changes limited to debug, artifactsCacheDir, target-specific entries outside the approved application set, unrelated package environment values, or source provenance MUST NOT independently cause installation-plan drift. Explicit configuration of the mandatory Console member does not independently change the installation identity when the effective project target set and all installation-relevant values remain identical.

The project lock, Composer manifest/lock identity checks, protected-root enforcement, and recovery mechanisms remain unchanged.

## Project lock

Effectful synchronization owns:

```text
var/locks/dependency-sync.lock
```

The lock uses Foundation `ScopedFileLock::exclusiveNonBlocking()`.

Contention MUST fail with `PROJECT_SYNC_LOCKED`. Unsafe lock paths, lock creation/open/acquisition infrastructure failures, and release/close failures MUST fail with `PROJECT_SYNC_LOCK_FAILED`.

Review-only execution MUST NOT create/open project lock infrastructure.

## Recovery

DependencySync recovery is owned by the existing `ComposerManifestStore` and `ComposerSyncCoordinator`.

`ComposerSyncCoordinator` owns recovery receipt lifecycle orchestration. `ComposerManifestStore` owns recovery storage admission, durable snapshot persistence, controlled restoration, receipt deletion, retained receipt inspection, and bounded empty-parent pruning.

Recovery material MUST exist before the first candidate manifest mutation or effectful Composer process startup.

### Lazy recovery material creation

Recovery storage uses the canonical application-root-relative location:

```text
var/dependency-sync/recovery/<recoveryReceiptId>/
```

Recovery directories and receipts MUST be created lazily only when the current apply operation has completed its existing locked planning, state admission, protected-root validation, and verification preflight and has determined that an effectful Composer operation is required.

The following operations MUST NOT create recovery receipts or recovery directories:

- `plan`;
- `review`;
- failures before recovery material becomes necessary;
- preflight-determined no-op `apply`.

A successful no-op apply MAY prune existing empty DependencySync-owned recovery parents under the existing exclusive project lock, but MUST NOT create recovery material.

Each receipt contains:

```text
composer.json.original
composer.lock.original (optional)
```

The original manifest and optional lock bytes MUST be captured exactly.

Recovery snapshot persistence MUST complete all required writes, flushes, filesystem synchronization, close operations, and applicable permission handling before manifest mutation or Composer execution proceeds.

Recovery receipt directories MUST be exclusively created. Recovery files MUST use exclusive creation rather than replacing existing files.

The existing bounded receipt identity grammar and exact snapshot filename allowlist remain authoritative.

A recovery receipt identity collision MUST fail with `RECOVERY_STORAGE_FAILED` without modifying or deleting any pre-existing receipt directory or its files.

Incomplete receipt cleanup MUST operate only on a receipt directory successfully created by the current invocation. It MUST NOT remove a pre-existing receipt or unknown recovery entry.

If required recovery material cannot be persisted safely, the operation MUST fail with `RECOVERY_STORAGE_FAILED` before candidate manifest publication or Composer effects.

### Controlled pre-start cleanup

A failure before Composer process startup does not by itself authorize recovery receipt deletion.

The current operation MAY discard its own receipt only when the existing manifest publication or restoration contract establishes that recovery evidence is no longer required.

When candidate manifest publication fails without changing the admitted project state, the current operation MAY discard its own receipt and propagate the original bounded failure.

When Composer process startup fails after candidate publication, the coordinator MUST use the existing `restorePreComposerState()` contract to restore the original manifest after verifying the expected candidate and lock identities.

When no candidate manifest was published, the coordinator MUST verify that the original project state remains unchanged before discarding its own receipt.

A successfully verified controlled pre-start restoration permits deletion of the current operation's owned receipt.

If restoration fails, project state changes unexpectedly, or the required unchanged-state assertion cannot be established, the current receipt MUST be retained and the operation MUST fail with `RECOVERY_REQUIRED`.

The current operation MUST NOT discard a receipt merely because Composer execution did not start.

Controlled pre-start cleanup MUST remain distinct from successful verified Composer effects. It does not represent a successful Composer synchronization.

### Recovery retention and subsequent apply admission

Once the Composer process has started, a failed, timed-out, or otherwise unsuccessful effectful execution MUST retain its recovery evidence.

Recovery evidence MUST also be retained when any required post-effect operation cannot establish the expected installation state, including:

- lock-current validation;
- manifest and lock identity verification;
- fresh-process installed verification;
- any other required post-effect verification boundary.

The current effectful operation MUST report:

```text
RECOVERY_REQUIRED
```

with bounded context:

```text
recoveryReceiptId
causeCode
```

The `causeCode` identifies the bounded failure that made recovery evidence necessary.

DependencySync MUST NOT claim transactional rollback of `composer.json`, `composer.lock`, and `vendor/`.

No hidden Composer rollback or automatic destructive recovery is introduced.

A receipt MUST be discarded after effectful Composer execution only when Composer effects have succeeded, the resulting lock and manifest state have been validated, and fresh-process installed verification has succeeded.

Required receipt-discard failure MUST NOT be treated as clean success. It remains subject to `RECOVERY_STORAGE_FAILED`.

Before a subsequent ordinary effectful `apply`, `ComposerSyncCoordinator` MUST inspect existing recovery storage under the existing exclusive project lock.

The inspection distinguishes:

- absent recovery storage;
- existing empty recovery storage;
- retained recovery receipts;
- inadmissible recovery storage.

Any retained recovery receipt MUST reject a new ordinary effectful apply with:

```text
RECOVERY_REQUIRED
```

The admission rejection context contains:

```text
recoveryReceiptId
```

This subsequent admission rejection is distinct from a `RECOVERY_REQUIRED` outcome produced by the current effectful operation.

The original failure cause is not persisted as recovery receipt metadata. Subsequent apply admission MUST NOT attempt to reconstruct an unavailable original `causeCode` from the receipt.

Retained recovery evidence MUST NOT be discarded merely to admit a new ordinary apply.

### Recovery receipt inspection and pruning

Recovery receipt inspection is read-only.

Receipt admission MUST validate the existing receipt identity grammar, exact allowed filename set, required manifest snapshot presence, and non-symlink regular-file policy.

Unknown entries, malformed receipt directories, incomplete retained snapshots, symlinks, and unsafe recovery storage MUST fail closed with:

```text
RECOVERY_STORAGE_FAILED
```

Inadmissible recovery storage MUST NOT be interpreted as evidence that recovery is unnecessary.

Inspection failure MUST NOT trigger automatic manifest restoration, recovery receipt deletion, or destructive cleanup.

Receipt deletion MUST validate the complete receipt entry set and file types before deleting any receipt file.

After successful owned receipt deletion, the store MAY perform bounded, non-recursive empty-parent pruning under the existing exclusive project synchronization lock.

Pruning order is:

```text
var/dependency-sync/recovery
var/dependency-sync
```

Only empty canonical DependencySync-owned non-symlink directories MAY be removed.

Pruning MUST NOT remove or modify:

- `var/`;
- the persistent project synchronization lock;
- other recovery receipts;
- unrelated files or directories;
- unknown entries;
- symlinked paths;
- paths outside the authoritative application root.

Optional empty-parent pruning failure MUST NOT change the outcome of successfully verified Composer effects or be reported as Composer execution failure, rollback, or `RECOVERY_REQUIRED`.

Required recovery receipt persistence, inspection, and discard failures remain separate from optional empty-parent pruning failures.

Read-only plan, review, and fresh-process verification MUST NOT perform recovery cleanup.

## Fresh installed verification

After a successful effectful Composer operation, DependencySync MUST validate the resulting lock and manifest state and verify installed runtime policy in a fresh PHP process.

Fresh verification MUST independently reconstruct the current effective project target set through `BootstrapSourceSnapshot::effectiveProjectTargets()` from a newly resolved Bootstrap source snapshot, rather than trusting only the application list supplied in the approved verification envelope.

The verifier entrypoint is the Kernel package resource:

```text
bin/dependency-sync-verify.php
```

The parent process supplies a bounded canonical verification envelope over stdin.

The fresh verifier loads the current consumer `vendor/autoload.php`, obtains installed Composer metadata, and invokes the public `ProjectDependencySync::verifyInstalled()` seam.

It MUST resolve one new canonical BootstrapSourceSnapshot from current consumer configuration, rederive the full effective ProjectApplicationSet, and reuse that snapshot for all target-local configurations.

The actual application set MUST match the approved `ProjectPackagePlan::applications()` exactly. An invalid bootstrap source, mismatched membership, or differing canonical installation identity MUST fail with `INSTALLED_PLAN_MISMATCH`.

Verification MUST independently resolve one installed `ModulePlan` for every effective project target, including Console, and compare it with the approved target-local enabled/excluded sets and expected module metadata.

The approved module metadata comparison covers canonical Composer package identity, required module ids, and conflicting module ids. Valid runtime provider or Console contribution declaration changes do not independently alter the approved dependency metadata identity.

The verifier MUST NOT reuse the initial planning or locked-replan snapshot and MUST NOT apply temporary fixed presets during effectful verification.

The verification envelope uses `schemaVersion=1`. Its approved planning payload MUST include `bootstrapInstallationIdentity`. The public Skeleton JSON output uses its independently defined `schemaVersion=1` protocol and MUST NOT expose that identity.

A package that is physically installed because another target needs it, or because Composer pulled it transitively, MUST NOT become enabled in a target whose policy did not select it. In particular, `platform.logging` MUST remain disabled in any target that excludes it through `moduleOverrides.exclude`, even when the shared vendor graph contains `coretsia/platform-logging`; the target's installed `ModulePlan` MUST retain the same excluded selection and enabled required dependency closure as the approved plan.

The verifier protocol is canonical and bounded.

Timeout, malformed stdout, non-canonical field order/bytes, unsupported schema, or exit-code/protocol mismatch MUST fail with `VERIFICATION_EXECUTION_FAILED` or `VERIFICATION_INPUT_INVALID` as appropriate.

Installed metadata divergence, vendor incompleteness, plan mismatch, or protected-root identity change MUST fail with their dedicated stable codes.

After an effectful update, the parent process's already-loaded pre-update Kernel/Composer classes MUST NOT become authority for another synchronization.

A subsequent synchronization requires a fresh consumer PHP process.

## Stable no-op

Re-running the same effective configuration-owned installation intent from a fresh process, with unchanged managed Composer requirements, current lock, complete vendor state, matching canonical bootstrap installation identity, and matching per-target installed plans, MUST return a stable no-op.

Installation-equivalent bootstrap JSON maps MUST NOT change this result merely because object-key ordering, safe source provenance, debug, artifactsCacheDir, or target-specific configuration outside the approved application set differs.

A no-op may perform non-mutating lock-current validation and fresh verification, but it MUST NOT intentionally rewrite `composer.json`, `composer.lock`, or `vendor/`.

## Canonical multi-target example

Consumer configuration:

```php
return [
    'activeTargets' => ['web', 'worker'],
    'preset' => 'micro',
    'presets' => [
        'worker' => 'enterprise',
    ],
    'moduleOverrides' => [
        'worker' => [
            'include' => [],
            'exclude' => [],
        ],
    ],
];
```

Configured effective application membership:

```text
web
worker
```

Effective project installation membership:

```text
console
web
worker
```

Canonical policy resolves the following target-local module closures:

```text
console -> micro      -> core.foundation, core.kernel, platform.cli, platform.errors, platform.logging, platform.redaction
web     -> micro      -> core.foundation, core.kernel, platform.errors, platform.http, platform.http-app, platform.logging, platform.problem-details, platform.redaction, platform.routing
worker  -> enterprise -> core.foundation, core.kernel, platform.logging, platform.metrics, platform.redaction, platform.tracing, platform.worker

project union (physical installation intent):
core.foundation, core.kernel, platform.cli, platform.errors, platform.http, platform.http-app, platform.logging, platform.metrics, platform.problem-details, platform.redaction, platform.routing, platform.tracing, platform.worker

desired Composer package identities:
coretsia/core-foundation
coretsia/core-kernel
coretsia/platform-cli
coretsia/platform-errors
coretsia/platform-http
coretsia/platform-http-app
coretsia/platform-logging
coretsia/platform-metrics
coretsia/platform-problem-details
coretsia/platform-redaction
coretsia/platform-routing
coretsia/platform-tracing
coretsia/platform-worker
```

The `coretsia/framework` requirement remains project-owned baseline state; the desired Composer package identities are derived from the catalog, and only an explicit DependencySync `apply` may reconcile tracked managed root requirements.

Composer resolves one project graph, but physical installation is not runtime module enablement.

`ModulePlan(console)` enables the mandatory CLI closure without enabling the Web HTTP runtime or Worker runtime. `ModulePlan(web)` enables its own HTTP runtime closure without CLI or Worker. `ModulePlan(worker)` enables its Enterprise Worker and observability closure without CLI or HTTP runtime modules.

Excluding `platform.logging` for Web removes it only from the Web runtime plan. The package remains in the physical union while Console or Worker still requires it.

Worker participates because it is present in configured effective application membership. The presence of `presets.worker` alone would not add it to the installation set.

Removing Worker from configured membership requires a persistent configuration change followed by recomputation of the complete physical package union. Installed-project lifecycle contributions do not independently retain its managed Composer package.

## Error and failure policy

DependencySync exposes this stable machine-code registry:

```text
APPLICATION_SET_INVALID
BASELINE_NOT_INSTALLED
CATALOG_INVALID
CATALOG_MODULE_UNKNOWN
COMPOSER_EXECUTION_FAILED
COMPOSER_LOCK_STALE
COMPOSER_MANIFEST_INVALID
COMPOSER_MANIFEST_WRITE_FAILED
COMPOSER_UNSUPPORTED_POLICY
EXCLUDED_REQUIRED_DEPENDENCY
INSTALLATION_INTENT_INVALID
INSTALLED_METADATA_INVALID
INSTALLED_PLAN_MISMATCH
INSTALLED_VENDOR_INCOMPLETE
MANAGED_STATE_CONFLICT
MANAGED_STATE_INVALID
MODULE_GRAPH_CONFLICT
PRESET_POLICY_INVALID
PROJECT_ROOT_INVALID
PROJECT_STATE_CHANGED
PROJECT_SYNC_LOCKED
PROJECT_SYNC_LOCK_FAILED
PROTECTED_THIRD_PARTY_ROOT_CHANGED
RECOVERY_REQUIRED
RECOVERY_STORAGE_FAILED
VERIFICATION_EXECUTION_FAILED
VERIFICATION_INPUT_INVALID
```

Public messages and context MUST remain bounded and sanitized. Lower-level filesystem/process diagnostics, absolute paths, Composer output, credentials, or arbitrary exception messages MUST NOT become public machine context.

## Dependency boundaries

Allowed implementation direction:

```text
Kernel DependencySync
    -> Kernel Boot / Module policy
    -> Foundation shared primitives
    -> contracts
```

DependencySync MUST NOT import Kernel Artifact/Runtime implementation.

Artifact/Runtime implementation MUST NOT import DependencySync.

Shared Foundation primitives remain domain-neutral.

DependencySync owns its own lock path, error translation, Composer lifecycle, and recovery semantics.

Runtime Phase B MUST NOT depend on the installation catalog, Composer process runner, recovery state, or repository authoring tooling.

## Security and redaction

DependencySync MUST NOT execute through a shell fallback.

Project roots, manifest files, lock/recovery paths, and verifier scripts are validated against their filesystem boundaries.

Unsafe symlinks are rejected on protected write/lock paths.

Machine output and public exception context MUST NOT expose secrets, raw Composer stdout/stderr, arbitrary filesystem diagnostics, or absolute application paths.

## Enforcement evidence

Installation-catalog generation and completeness are enforced by:

```text
tools/tests/Unit/InstallationCatalogGenerationContractTest.php
tools/tests/Unit/InstallationCatalogSourceCompletenessTest.php
```

Kernel planning, ownership, effect, verification, error, and isolation semantics are enforced by focused tests including:

```text
packages/core/kernel/tests/Unit/ProjectApplicationSetTest.php
packages/core/kernel/tests/Unit/ProjectInstallationIntentTest.php
packages/core/kernel/tests/Unit/ProjectPackagePlanTest.php
packages/core/kernel/tests/Unit/ProjectPackagePlannerTest.php
packages/core/kernel/tests/Unit/ReleaseInstallationCatalogTest.php
packages/core/kernel/tests/Unit/ReleaseInstallationCatalogLoaderTest.php
packages/core/kernel/tests/Unit/ComposerRootReconcilerTest.php
packages/core/kernel/tests/Unit/ComposerManifestStoreTest.php
packages/core/kernel/tests/Unit/ComposerSyncCoordinatorTest.php
packages/core/kernel/tests/Unit/InstalledProjectVerifierTest.php
packages/core/kernel/tests/Unit/DependencySyncExecutionPolicyTest.php
packages/core/kernel/tests/Unit/DependencySyncProcessRunnerTest.php
packages/core/kernel/tests/Unit/DependencySyncVerificationCodecTest.php
packages/core/kernel/tests/Unit/ProjectDependencySyncTest.php
packages/core/kernel/tests/Contract/DependencySyncArtifactIsolationContractTest.php
packages/core/kernel/tests/Contract/DependencySyncDoesNotReadToolingPackageIndexContractTest.php
packages/core/kernel/tests/Contract/DependencySyncDoesNotRunAtRuntimeBootContractTest.php
packages/core/kernel/tests/Contract/DependencySyncSharedPrimitiveReuseContractTest.php
```

Cross-package and real-consumer behavior is enforced by:

```text
packages/core/kernel/tests/Integration/DependencySyncBootstrapCompatibilityTest.php
packages/core/kernel/tests/Integration/DependencySyncInstallationCatalogCoversCanonicalPresetsTest.php
packages/core/kernel/tests/Integration/DependencySyncRealComposerMetadataTest.php
tools/tests/Unit/DependencySyncConsumerManifestBoundaryTest.php
tools/tests/Integration/DependencySyncConsumerProjectTest.php
tools/tests/Integration/DependencySyncFailureRecoveryTest.php
tools/tests/Integration/DependencySyncFreshProcessVerificationTest.php
tools/tests/Integration/DependencySyncConsoleTargetCompositionTest.php
```

Repository validation MUST keep the generated installation catalog rerun-no-diff and run the normal architecture, quality, standard-test, and slow-test rails.

## Non-goals

This SSoT does not define or authorize:

- implicit runtime artifact preparation, compilation, publication, or verification as a DependencySync side effect; Kernel artifact preparation remains a separate explicit operation;
- application-owned provider declarations as runtime module identities, module dependency declarations, or Composer installation planning inputs;
- application-specific required-module declarations, application root self-requirements, or provider-driven managed Composer requirements;
- implicit target discovery from `apps/**`, preset keys, installed packages, or runtime state;
- a zero-vendor bootstrap path;
- automatic dependency synchronization during HTTP, CLI application, worker, or other runtime boot;
- package-name inference from `ModuleId` values;
- consumer/runtime use of `tools/testing/package-index.php` or repository `tools/**` as installation metadata;
- a second persistent preset source, a separate installation-state registry, or mutation of `config/app.php` or dotenv files by DependencySync;
- project-wide reinterpretation of target-local module exclusions or runtime conflicts;
- mutation of project-owned Coretsia roots merely because they are Coretsia packages;
- weakening protected third-party root identity in order to make a Coretsia solve succeed;
- shell fallback for Composer or verifier execution;
- hidden or guaranteed atomic rollback of Composer/vendor side effects;
- registration of dependency synchronization as a normal `cli.command` service or an automatic runtime/bootstrap operation; the explicit project-owned Skeleton plan/review/apply routes are governed by this SSoT;
- direct DependencySync dependency on Kernel Artifact/Runtime implementation or the reverse.

## Change rules

A change to installation intent, catalog schema, marker schema, public error codes, protected-root policy, Composer effect policy, verifier protocol, or recovery lifecycle MUST update this SSoT and the corresponding tests in the same change.

Repository-only generator changes MUST keep the committed installation catalog rerun-no-diff.

## Cross-references

- [SSoT Index](./INDEX.md)
- [Modes SSoT](./modes.md)
- [Config and env SSoT](./config-and-env.md)
- [Config precedence matrix](./config-precedence-matrix.md)
- [Config merge order](./config-merge-order.md)
- [Modules and manifests SSoT](./modules-and-manifests.md)
- [ADR-0033: Application dependency synchronization from configuration-owned installation intent](../adr/ADR-0033-application-dependency-sync-installation-intent.md)
- [Packaging](../architecture/PACKAGING.md)
- [Dependencies](../architecture/DEPENDENCIES.md)
- [Structure](../architecture/STRUCTURE.md)
