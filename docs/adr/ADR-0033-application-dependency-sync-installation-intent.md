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

# ADR-0033: Application Dependency Synchronization from Configuration-Owned Installation Intent

```yaml
status: accepted
owner: core/kernel
```

## Context

Coretsia applications can select different runtime module policies for explicit application targets while still sharing one Composer project, one `composer.lock`, and one `vendor/` graph. Runtime policy therefore cannot be treated as an installed-package list, and installed Composer packages cannot be treated as the enabled runtime graph.

Application dependency synchronization needs a deterministic boundary between four different concerns:

```text
BootstrapSourceResolver
    -> one BootstrapSourceSnapshot
    -> effectiveActiveTargets()
    -> effectiveProjectTargets() including mandatory Console
    -> configuration-driven ProjectApplicationSet
    -> independent target-local runtime selection policies
    -> project-wide physical Coretsia package requirements
    -> fresh installed per-target ModulePlan verification
```

The consumer project remains the owner of its root Composer manifest. Coretsia may manage only root requirements that it has explicitly claimed through its dependency-sync marker. Other root requirements are project-owned state.

## Decision

### Decision 1: Kernel owns the consumer-side subsystem and public boundary

Application dependency synchronization is a Kernel-owned consumer-side subsystem under `Coretsia\Kernel\DependencySync`.

The public consumer-facing values are:

```text
ProjectApplicationSet
ProjectInstallationIntent
ProjectPackagePlan
DependencySyncExecutionPolicy
ProjectDependencySync
ProjectDependencySyncResult
DependencySyncErrorCodes
DependencySyncException
```

Implementation helpers for catalog loading, Composer reconciliation/execution, fresh-process verification, and process execution remain internal Kernel implementation.

### Decision 2: Installation membership is configuration-owned

Effectful application dependency synchronization operates on one complete, non-empty `ProjectApplicationSet` derived from configuration-owned application membership and the mandatory Console source host.

`BootstrapSourceResolver` resolves the optional project-wide `activeTargets` bootstrap value from `config/app.php` and permitted `CORETSIA_BOOT_*` environment sources into a `BootstrapSourceSnapshot`.

`BootstrapSourceSnapshot::effectiveActiveTargets()` returns canonical configured membership, using `['web']` only when `activeTargets` is absent.

`BootstrapSourceSnapshot::effectiveProjectTargets()` derives the unique byte-order-sorted effective project membership by including `console` without modifying configured application membership.

Kernel-owned `ProjectDependencySync` MUST derive the configuration-driven `ProjectApplicationSet` exclusively from `effectiveProjectTargets()`.

When `activeTargets` is absent, effective configured membership is `['web']` and effective project membership is `['console', 'web']`.

Configured installation MUST include independent target-local module closure resolution for the mandatory Console source host, including its role-required `platform.cli` module. It MUST NOT enable `platform.cli` in any non-Console runtime plan or introduce a separately managed CLI installation mechanism.

The canonical AppTarget values are:

```text
api
console
web
worker
```

An explicitly empty `activeTargets` list is invalid. Absence is preserved as `null` through `BootstrapSourceSnapshot::activeTargets()`, while effective configured and project membership are derived through the canonical snapshot accessors.

Preset-map keys, application directories, installed packages, and runtime metadata MUST NOT add targets implicitly.

The canonical structured bootstrap environment inputs are:

```dotenv
CORETSIA_BOOT_ACTIVE_TARGETS=["web","worker"]
CORETSIA_BOOT_PRESETS={"web":"express","worker":"hybrid"}
CORETSIA_BOOT_MODULE_OVERRIDES_INCLUDE={"worker":["platform.worker"]}
CORETSIA_BOOT_MODULE_OVERRIDES_EXCLUDE={"web":[]}
```

`CORETSIA_BOOT_ACTIVE_TARGETS` is a non-empty JSON list of canonical targets and replaces lower-priority membership as a complete list.

`CORETSIA_BOOT_PRESETS` is a JSON object mapping target to preset string. Each include/exclude environment key is a separate JSON object mapping target to a canonical ModuleId string list.

For these structured maps, `{}` is a no-op and `{"web":[]}` explicitly clears only the corresponding module override list. Entries merge independently by target and include/exclude field. Malformed JSON, repeated object keys, invalid targets, and invalid ModuleIds fail closed before higher-priority values can conceal them.

These environment inputs are interpreted only by canonical Bootstrap Phase A source resolution. The complete allowlist, validation, source precedence, and appEnv freeze rules belong to `docs/ssot/config-and-env.md` and `docs/ssot/config-precedence-matrix.md`.

For each selected target, the effective preset precedence is:

```text
explicit BootstrapInput::preset()
    -> merged presets[appTarget]
    -> merged global preset
    -> kernel.boot.default_preset
```

The global preset is a fallback for each selected target, not an application membership source.

The project-owned Skeleton DependencySync operations are:

```text
php coretsia plan
php coretsia review
php coretsia apply
```

They use the complete configuration-driven effective project application set, including mandatory Console membership. They MUST NOT support a `--target` argument.

A temporary `--preset=<target>=<preset>` is allowed only for `plan` and `review`, through the existing `ProjectInstallationIntent::fixedPresetByTarget()` and explicit `BootstrapInput::preset()` seam.

Effectful `apply` MUST reject temporary fixed presets even when the supplied values match persistent configuration. It MUST use only the effective persistent bootstrap configuration.

The existing programmatic `ProjectDependencySync::plan()` and non-effectful `synchronize()` MAY accept an explicit installation intent for read-only analysis.

Effectful programmatic synchronization MUST reject an explicit application set differing from the current configuration-driven effective project application set derived through `BootstrapSourceSnapshot::effectiveProjectTargets()`, and MUST reject non-empty fixed presets before Composer effects.

Configured `activeTargets` and derived effective project membership describe application participation, not runtime multi-target activation.

Effective project membership supplies configuration-driven installation expectations and informs canonical CLI destination and contribution applicability. Membership alone does not imply successful module resolution or owner-command availability.

Neither membership value may select or replace the runtime AppTarget. Every runtime entrypoint retains its independent explicit `BootstrapInput::appTarget()` contract.

No separate installation configuration registry, preset registry, or persistence format is introduced. DependencySync MUST NOT rewrite `config/app.php` or dotenv files.

### Decision 3: Installation planning reuses one canonical Phase A source snapshot

Kernel-owned DependencySync performs one project-wide Bootstrap Phase A source resolution per planning attempt.

`BootstrapSourceResolver::resolveApplicationRoot()` returns an immutable `BootstrapSourceSnapshot` containing normalized source overrides, frozen appEnv, frozen environment source policy, safe provenance, and one immutable environment repository.

For configuration-driven planning, the snapshot determines effective project membership through `effectiveProjectTargets()` before target-local planning begins. The same snapshot MUST be reused for every target in the resulting `ProjectApplicationSet`, including Console, without repeated config/app.php, dotenv, or process environment loading.

The canonical planning path is:

```text
consumer application root
    -> BootstrapSourceResolver
    -> one BootstrapSourceSnapshot
    -> BootstrapSourceSnapshot::effectiveProjectTargets()
    -> configuration-driven ProjectApplicationSet
    -> ProjectInstallationIntent
    -> BootstrapConfigResolver per target (same snapshot)
    -> namespace-bound target-local ModePreset
    -> target-local ModuleSelection
    -> release installation catalog
    -> per-target transitive module closure
    -> project-wide physical module/package union
    -> ProjectPackagePlan
```

`ModuleSelection` remains Kernel-internal. The immutable public `ProjectPackagePlan` records target-specific effective presets, optional read-only fixed presets, enabled/excluded module ids, expected module metadata, the project-wide union, and desired Coretsia root Composer requirements.

The plan also retains an internal canonical bootstrap installation identity. It is built from the approved application set, frozen appEnv/source policy, and effective presets and module overrides of the approved project targets. For configuration-driven installation, those targets include the mandatory Console source host.

The identity MUST NOT include target-specific overrides outside the approved application set, debug, artifactsCacheDir, source provenance, unrelated environment keys, credentials, raw dotenv JSON, or absolute application-root paths.

Installed runtime provider declarations, including `consoleProviders`, MUST NOT participate in installation-plan identity, approved target-local module expectations, physical dependency closure, or desired Composer root requirements.

`ProjectPackagePlan::equals()` compares this canonical identity in addition to the existing planning fields. The public Skeleton plan/review/apply JSON payload MUST NOT expose the internal identity.

The project-wide union is derived from the complete independently resolved target-local module dependency closures of the approved application set. For configuration-driven installation, it includes the mandatory Console CLI dependency closure together with the other project target closures.

It determines which physical Coretsia packages are required without combining target-local runtime graphs, conflicts, or exclusions into one runtime plan.

No independently managed CLI package installation or command-provider package retention mechanism participates in this union.

No second ConfigKernel, package planner, module graph resolver, installation catalog, or preset registry is introduced.

### Decision 4: Pre-install package mapping uses the release installation catalog

Pre-install planning uses the versioned package resource:

```text
packages/core/kernel/resources/packaging/installation-catalog.php
```

The catalog is generated by repository authoring tooling from validated package metadata and release-line policy. It contains consumer-safe module/package planning data and no repository source topology.

`ModuleId` is not a Composer package name. Conversion from module identity to Composer identity occurs only through catalog lookup.

Installed runtime discovery remains separate and continues to consume Composer installed metadata through `ModuleManifest`.

Ordered runtime provider declarations and `consoleProviders` metadata belong to installed runtime container composition. The release installation catalog MUST NOT export command-provider declarations or derive additional runtime dependency edges, installation requirements, or package retention policy from them.

An installed-project command contribution remains available subject to its validated installed declaration and the canonical Console composition boundary while its owning package is physically installed. It MUST NOT retain a package that is otherwise removable under the canonical Composer ownership and installation plan.

Changes limited to valid command-provider declarations or their declaration order MUST NOT independently change the approved installation-plan identity.

### Decision 5: DependencySync manages only explicitly owned Composer roots

DependencySync records only roots that it owns under:

```text
extra.coretsia.dependencySync
```

The marker schema is:

```json
{
  "schemaVersion": 1,
  "managedRequire": ["coretsia/..."],
  "lastAppliedRequire": {
    "coretsia/...": "<constraint>"
  }
}
```

Only previously managed Coretsia root requirements may be rewritten or removed. An untracked root requirement is project-owned by default, including an existing `coretsia/framework` requirement and any other untracked `coretsia/*` requirement.

A tracked requirement whose current constraint differs from `lastAppliedRequire` is a managed-state conflict and is not overwritten.

If a desired Coretsia package already exists as a project-owned `require` root, its existing constraint is preserved and may satisfy the plan without becoming managed. A desired package present only in `require-dev` is an unsupported ownership collision and is not moved or duplicated.

### Decision 6: Explicit third-party roots remain protected project state

Every explicit non-Coretsia package root in `require` or `require-dev` is protected project state for one synchronization.

DependencySync preserves its root constraint, locked identity, and installed identity. A Coretsia solve that would require changing a protected root fails instead of broadening the operation to update that root.

A missing or stale lock cannot be repaired through a broad update while protected roots exist because there is no authoritative frozen identity that permits such widening.

### Decision 7: Composer effects are explicit and project-wide

Planning and review are non-effectful. Composer mutation occurs only for an explicit apply operation.

The project-owned Skeleton adapter exposes `php coretsia plan`, `php coretsia review`, and `php coretsia apply` independently of the normal `platform.cli` command catalog. These operations are available after Kernel-only Composer bootstrap, before the target-local runtime packages and mandatory Console CLI closure have been installed.

The adapter MUST reject `--target` for all three operations and MUST reject `--preset` for apply. Temporary target-qualified presets are allowed only for plan/review.

The existing apply-only authorization flags are `--allow-composer-scripts`, `--allow-composer-plugins`, `--allow-broad-update`, and `--allow-repair`.

The existing machine JSON success/error envelope, schemaVersion, stable error codes, and bounded safe context remain unchanged.

The execution policy independently authorizes:

```text
apply
Composer scripts
Composer plugins
broad update
vendor repair
```

Scripts and plugins are disabled unless explicitly authorized. Broad update is permission, not a default widening rule: a lock-current change uses the constrained Coretsia-targeted solve when that solve is valid.

One consumer project has one Composer graph. DependencySync does not create separate `vendor/` trees for targets.

Composer subprocesses use exact argv execution with no shell fallback. Runtime boot never invokes dependency synchronization or Composer effects.

### Decision 8: Effectful synchronization uses project locking and durable recovery

Effectful synchronization uses the shared Foundation `ScopedFileLock` at the consumer-owned path:

```text
var/locks/dependency-sync.lock
```

Lock contention is reported separately from lock infrastructure failure.

Under the project lock and before Composer effects, effectful synchronization MUST execute an invocation-local configuration-driven replan.

The replan MUST resolve a new `BootstrapSourceSnapshot`, rederive effective project membership through `effectiveProjectTargets()`, reconstruct `ProjectInstallationIntent`, and construct a complete new `ProjectPackagePlan`. The approved and replanned values MUST compare equal through `ProjectPackagePlan::equals()`, including canonical bootstrap installation identity.

Changes to effective project membership, effective project target presets, effective project target module overrides, frozen appEnv, or source policy MUST fail with `PROJECT_STATE_CHANGED` before Composer effects.

Canonical Bootstrap source failures during locked replan are mapped to `PROJECT_STATE_CHANGED` through the existing bounded BootstrapException source context. Independent preset, catalog, and module-graph failures retain their own existing error codes.

Normalized installation-equivalent changes to target-specific policy outside effective project membership, debug, artifactsCacheDir, unrelated environment keys, or source provenance MUST NOT independently invalidate the approved plan. Configured membership changes that preserve effective project membership and its complete canonical installation identity MUST NOT independently invalidate approval.

The replan MUST NOT trust the previous explicit application set or reuse the initial BootstrapSourceSnapshot. The existing project lock, Composer state checks, protected-root policy, and recovery protocol remain unchanged.

Before an effectful Composer process starts, DependencySync writes durable recovery material under:

```text
var/dependency-sync/recovery/<receipt>/
```

The Composer lifecycle is not transactionally atomic across `composer.json`, `composer.lock`, and `vendor/`. Once an effectful Composer subprocess has started, a later failure cannot be reported as a clean rollback. Such failures use `RECOVERY_REQUIRED` with a bounded recovery receipt and cause code.

DependencySync does not perform a hidden Composer rollback operation.

### Decision 9: Success requires fresh installed-state verification

Success requires more than a zero Composer exit code. The parent process validates the resulting manifest/lock state and starts the Kernel package verifier through a fresh `PHP_BINARY` process.

The fresh process loads current consumer autoload metadata and resolves one new canonical BootstrapSourceSnapshot from actual consumer configuration.

The verifier MUST independently rederive effective project membership through `BootstrapSourceSnapshot::effectiveProjectTargets()` rather than trusting only the approved verification envelope. The resulting application set, including mandatory Console membership, and canonical bootstrap installation identity MUST match the approved `ProjectPackagePlan`.

The verifier MUST reuse the new snapshot to construct independent target-local `BootstrapConfig` and installed `ModulePlan` values for every effective project target, without temporary fixed presets.

Installed verification MUST use ordinary target-local module resolution for each project target and compare the resulting runtime-module expectations with the approved plan. Console command-provider admission and additional Console composition graph metadata do not participate in installation approval comparison.

Invalid effective bootstrap configuration, application membership drift, or installation identity mismatch fails with `INSTALLED_PLAN_MISMATCH`.

The approved planning payload retains its existing internal schemaVersion and required bootstrap installation identity. The outer verification envelope and public Skeleton JSON protocol retain their current version contracts.

The verifier emits a bounded canonical machine protocol; malformed or noncanonical output is rejected.

A physical package installed for another target or as a Composer transitive dependency does not become enabled automatically in an unrelated target's `ModulePlan`.

After an effectful Composer update, the pre-update parent process is not reused as authority for newly installed Kernel/Composer classes. A subsequent synchronization starts from a fresh consumer PHP process.

### Decision 10: Dependency boundaries remain one-way

DependencySync may depend on Kernel Boot/Module policy and lower-level Foundation infrastructure.

DependencySync has no direct implementation dependency on Kernel Artifact or Runtime subsystems, and those subsystems have no direct implementation dependency on DependencySync.

Artifact generation and DependencySync may both use Foundation `ScopedFileLock`; DependencySync verification may reuse Foundation stable JSON decoding. Shared primitives do not transfer domain ownership.

## Consequences

### Positive consequences

- effectful installation membership is derived canonically and deterministically from configuration-owned application membership and the mandatory Console source host;
- the same approved bootstrap snapshot is reused for all target-local planning within one attempt;
- temporary presets cannot change effectful application membership or persistent installation policy;
- Kernel-only Composer bootstrap makes project-owned DependencySync available before the Micro runtime and platform CLI installation;
- canonical bootstrap installation identity detects effective configuration drift without treating unrelated source changes as installation drift;
- runtime policy and physical package state remain separate concepts;
- package identity mapping has one consumer-safe release catalog;
- project-owned Composer roots are not silently claimed;
- explicit third-party roots are protected across Coretsia synchronization;
- one project maintains one Composer graph while retaining per-target runtime plans;
- configured Web-only and other non-Console installations retain the mandatory Console CLI source-host closure without enabling CLI in their non-Console runtime plans;
- command contribution metadata remains independent of installation approval and physical package retention;
- effectful failures expose recovery state rather than false atomicity;
- post-install verification observes current installed code through a fresh process.

### Trade-offs

- operators maintain configured application membership through `activeTargets` rather than per-command installation target selection;
- absent `activeTargets` resolves to effective configured membership `['web']` and effective project membership `['console', 'web']`, while explicitly empty membership remains invalid;
- configuration-driven installation always includes the independently resolved mandatory Console source-host closure;
- changing effective project membership or its applicable persistent preset and module-override policy requires a new configuration-driven synchronization attempt;
- package synchronization is an explicit operator action rather than runtime boot behavior;
- some manifest/lock states require operator intervention instead of automatic widening;
- Composer effects remain externally observable filesystem operations and cannot provide transactional rollback of `vendor/`.

## Non-goals

This decision does not define registration of DependencySync operations in the normal CLI command catalog, runtime auto-install, multiple Composer graphs per project, package publication orchestration, or Artifact/Runtime activation orchestration. Project-local Skeleton launcher routes are governed by the Application Dependency Sync SSoT and do not change Kernel DependencySync ownership.

## Related SSoT

- `docs/ssot/application-dependency-sync.md`
- `docs/ssot/modes.md`
- `docs/ssot/modules-and-manifests.md`
- `docs/ssot/config-and-env.md`
- `docs/ssot/config-precedence-matrix.md`
- `docs/ssot/config-merge-order.md`

## Related ADRs

- `docs/adr/ADR-0023-kernel-bootstrap-phase-a.md`
- `docs/adr/ADR-0024-kernel-module-plan-resolution.md`
- `docs/adr/ADR-0025-kernel-conflicts-exclusion-policy.md`
- `docs/adr/ADR-0032-process-exec-descriptor-safety.md`
