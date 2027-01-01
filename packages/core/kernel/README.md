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

# coretsia/core-kernel

`core/kernel` is the Kernel runtime package for Coretsia.

Scope: Kernel module metadata, Kernel service provider/factory wiring, Bootstrap Phase A (minimal boot-input resolution), deterministic app target selection, dotenv/system env source precedence, immutable env repository snapshot construction, deterministic `ModulePlan` resolution, mode preset loading, module graph policy, canonical runtime driver selection, composition, and matrix validation, ConfigKernel Phase B (full configuration orchestration), config directives, deterministic config merge, semantic config validation, safe config explain traces, canonical runtime-container graph compilation, atomic immutable artifact-generation publication, deterministic artifact fingerprint input construction and calculation, generation-aware cache verification, artifact-only production runtime boot from one validated current generation, Kernel-owned `KernelRuntime` implementation, hook invocation, Kernel-owned format-neutral UnitOfWork context/result shapes, UnitOfWork type and outcome vocabularies, UoW-specific json-like shape policy through a Foundation-backed internal wrapper, normalized hook payload production, canonical UnitOfWork lifecycle policy, and safe lifecycle summary observability.

Out of scope: public bootstrap orchestration facade ownership, public bootstrap aggregate result ownership, config CLI command UX, module debug CLI UX, reusable baseline json-like runtime value model ownership, generic redaction engine, HTTP response construction, HTTP status-code selection, PSR-7/PSR-15 integration, runtime adapter implementation, worker pool implementation, CLI command execution, CLI output rendering, platform-owned artifact production such as `routes@1`, platform adapters, integrations, observability exporters/backends, reset discovery implementation, and developer tooling and repository automation.

## Package identity

- Path: `packages/core/kernel`
- Package id: `core/kernel`
- Composer name: `coretsia/core-kernel`
- Module id: `core.kernel`
- Namespace: `Coretsia\Kernel\*` (PSR-4: `src/`)
- Kind: runtime
- Config root: `kernel`

Monorepo versioning is repo-wide only via git tags `vMAJOR.MINOR.PATCH`.

Per-package independent versions MUST NOT be used.

## Dependency policy

This package is runtime-safe and format-neutral.

- Depends on:
  - `core/contracts`
  - `core/foundation`
- Forbidden:
  - any `core/*` package other than `core/contracts` and `core/foundation`
  - `platform/*`
  - `integrations/*`
  - `enterprise/*`
  - `devtools/*`
  - `presets/*`
  - `Psr\Http\Message\*`
  - `Psr\Http\Server\*`

`core/kernel` MUST NOT depend on transport implementation packages.

`core/kernel` MUST NOT import or consume repository machinery under `tools/**`.

Kernel UnitOfWork shapes MUST remain format-neutral and MUST NOT expose transport objects.

Kernel UoW shape normalization consumes the Foundation-owned baseline json-like normalizer:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizer
```

through the Kernel-owned internal wrapper:

```text
Coretsia\Kernel\Runtime\Internal\JsonLikeShapeNormalizer
```

Kernel MUST NOT duplicate the baseline recursive json-like walker.

## Runtime responsibilities

This package provides the Kernel baseline runtime layer:

- Kernel module metadata through `Coretsia\Kernel\Module\KernelModule`.
- Kernel service provider registration through `Coretsia\Kernel\Provider\KernelServiceProvider`.
- Stateless Kernel service factory/wiring helper through `Coretsia\Kernel\Provider\KernelServiceFactory`.
- Kernel-owned UnitOfWork lifecycle implementation through `Coretsia\Kernel\Runtime\KernelRuntime`.
- Contracts-level runtime port binding:
  - `Coretsia\Contracts\Runtime\KernelRuntimeInterface`
  - bound by DI to `Coretsia\Kernel\Runtime\KernelRuntime`
- Contracts-owned low-level lifecycle handle:
  - `Coretsia\Contracts\Runtime\UnitOfWorkHandle`
  - returned by `KernelRuntimeInterface::beginUnitOfWork()`
  - passed back to `KernelRuntimeInterface::afterUnitOfWork()`
  - exposes only the normalized exported context array through `UnitOfWorkHandle::context()`
  - MUST NOT expose Stopwatch tokens, wall-clock timestamps, transport objects, service instances, or Kernel runtime internals
- Canonical runtime driver ids, value objects, owner-contribution handoff, and resolution boundary:
  - `Coretsia\Kernel\Runtime\Driver\HttpDriver`
  - `Coretsia\Kernel\Runtime\Driver\BackgroundDriver`
  - `Coretsia\Kernel\Runtime\Driver\RuntimeDriverContributions`
  - `Coretsia\Kernel\Runtime\Driver\RuntimeDriverResolver`
  - `Coretsia\Kernel\Runtime\Driver\RuntimeDrivers`
  - `RuntimeDriverResolver` is stateless Kernel matrix policy and does not own external package/readiness prerequisites
- Deterministic runtime-driver matrix failures:
  - `CORETSIA_RUNTIME_DRIVER_MATRIX_CONFLICT`
  - `CORETSIA_RUNTIME_DRIVER_MATRIX_INVALID_CONFIG`
- Kernel hook invocation through `Coretsia\Kernel\Runtime\Hook\HookInvoker`.
- Kernel hook payload normalization through `Coretsia\Kernel\Runtime\Hook\HookContextNormalizer`.
- Kernel lifecycle hook discovery tag identifiers through `Coretsia\Foundation\Tag\ReservedTags`.
- Kernel configuration defaults and validation rules under the `kernel` config root.
- Bootstrap Phase A public input/config API:
  - `Coretsia\Kernel\Boot\AppTarget`
  - `Coretsia\Kernel\Boot\BootstrapInput`
  - `Coretsia\Kernel\Boot\BootstrapConfig`
  - `Coretsia\Kernel\Boot\BootstrapEnvSourcePolicy`
  - `Coretsia\Kernel\Boot\Exception\BootstrapException`
- Explicit application dependency synchronization public boundary:
  - `Coretsia\Kernel\DependencySync\ProjectApplicationSet`
  - `Coretsia\Kernel\DependencySync\ProjectInstallationIntent`
  - `Coretsia\Kernel\DependencySync\ProjectPackagePlan`
  - `Coretsia\Kernel\DependencySync\DependencySyncExecutionPolicy`
  - `Coretsia\Kernel\DependencySync\ProjectDependencySync`
  - `Coretsia\Kernel\DependencySync\ProjectDependencySyncResult`
  - stable error contract through `DependencySyncErrorCodes` and `DependencySyncException`
- Bootstrap Phase A internal implementation services registered through DI:
  - `Coretsia\Kernel\Boot\BootstrapSourceResolver`
  - `Coretsia\Kernel\Boot\BootstrapConfigResolver`
  - `Coretsia\Kernel\Boot\BootstrapOverridesLoader`
  - `Coretsia\Kernel\Boot\DotenvLoader`
  - `Coretsia\Kernel\Boot\EnvRepositoryBuilder`
- Bootstrap Phase A artifact cache directory validation:
  - `Coretsia\Kernel\Boot\BootstrapArtifactsCacheDir`
  - internal portable and bounded artifact-root policy
- Kernel-owned ConfigKernel Phase B (full configuration orchestration):
  - `Coretsia\Kernel\Config\Source\ComposerPackageInstallPathResolver`
  - `Coretsia\Kernel\Config\Source\ConfigSourceLocationBuilder`
  - `Coretsia\Kernel\Config\Source\ConfigSourceSet` (per-operation value; not a container service)
  - `Coretsia\Kernel\Config\ConfigKernel`
  - `Coretsia\Kernel\Config\ConfigRulesLoader`
  - `Coretsia\Kernel\Config\ConfigValidator`
  - `Coretsia\Kernel\Config\ConfigMerger`
  - `Coretsia\Kernel\Config\DirectiveProcessor`
  - `Coretsia\Kernel\Config\Validation\ConfigNamespaceGuard`
  - `Coretsia\Kernel\Config\Explain\ConfigExplainer`
  - `Coretsia\Kernel\Config\Loaders\PackageDefaultsConfigLoader`
  - `Coretsia\Kernel\Config\Loaders\ApplicationConfigLoader`
  - `Coretsia\Kernel\Config\Loaders\EnvironmentOverlayLoader`
- Kernel-owned artifact production, fingerprint, and cache verification services:
  - `Coretsia\Kernel\Artifacts\PayloadNormalizer`
  - `Coretsia\Kernel\Artifacts\ArtifactEnvelopeFactory`
  - `Coretsia\Kernel\Artifacts\ArtifactWriter`
  - `Coretsia\Kernel\Artifacts\Builders\ModuleManifestBuilder`
  - `Coretsia\Kernel\Artifacts\Builders\CompiledConfigBuilder`
  - `Coretsia\Kernel\Artifacts\Builders\CompiledContainerBuilder`
  - `Coretsia\Kernel\Container\ContainerCompiler`
  - `Coretsia\Kernel\Container\CompiledContainerFactory`
  - `Coretsia\Kernel\Artifacts\Operation\KernelArtifactOperation`
  - `Coretsia\Kernel\Artifacts\Compiler\ArtifactCompiler`
  - `Coretsia\Kernel\Artifacts\Fingerprint\ConfigFingerprintInputBuilder`
  - `Coretsia\Kernel\Artifacts\Fingerprint\DeterministicFileLister`
  - `Coretsia\Kernel\Artifacts\Fingerprint\FingerprintCalculator`
  - `Coretsia\Kernel\Artifacts\Fingerprint\FingerprintExplainer`
  - `Coretsia\Kernel\Artifacts\Paths\ArtifactPathResolver`
  - `Coretsia\Kernel\Artifacts\Generation\ArtifactGeneration`
  - `Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationId`
  - `Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationLocator`
  - `Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationManifestBuilder`
  - `Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationPathResolver`
  - `Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationPublisher`
  - `Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationValidator`
  - `Coretsia\Kernel\Artifacts\Php\PhpArtifactReader`
  - `Coretsia\Kernel\Artifacts\Php\StablePhpArrayDumper`
  - `Coretsia\Kernel\Artifacts\Php\StablePhpArrayParser`
  - `Coretsia\Kernel\Artifacts\Verifier\ArtifactSchemaValidator`
  - `Coretsia\Kernel\Artifacts\Verifier\CacheVerifier`
  - `Coretsia\Kernel\Boot\ArtifactRuntimeInput`
  - `Coretsia\Kernel\Boot\ArtifactRuntimeSeedFactory`
  - `Coretsia\Kernel\Runtime\RuntimePathContext`
  - `Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput`
  - `Coretsia\Kernel\Container\RuntimeContainerSeedSet`
- Kernel-owned immutable-generation files:
  - `module-manifest.php`
  - `config.php`
  - `container.php`
  - `generation-manifest.php`
- Kernel-owned generation-root control files:
  - `current`
  - `generation.lock`
- Kernel-owned artifact/fingerprint/container-compile/cache observability:
  - span: `kernel.artifacts_write`
  - span: `kernel.fingerprint_calculate`
  - span: `kernel.container_compile`
  - span: `kernel.cache_verify`
  - metrics: `kernel.artifacts_write_total`, `kernel.artifacts_write_duration_ms`
  - metrics: `kernel.fingerprint_calculate_total`, `kernel.fingerprint_calculate_duration_ms`
  - metrics: `kernel.container_compile_total`, `kernel.container_compile_duration_ms`
  - metrics: `kernel.cache_verify_total`, `kernel.cache_verify_duration_ms`
  - allowed metric label: `outcome`
- Public artifact-only runtime boot boundary:
  - `Coretsia\Kernel\Boot\ArtifactRuntimeInput`
  - `Coretsia\Kernel\Boot\ArtifactRuntimeBooter`
  - `Coretsia\Kernel\Boot\Exception\ArtifactRuntimeBootException`
- Public configured artifact runtime input resolution boundary:
  - `Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver`
- Kernel-owned deterministic ModulePlan resolution:
  - `Coretsia\Kernel\Module\ComposerInstalledMetadataProvider`
  - `Coretsia\Kernel\Module\ComposerManifestReader`
  - `Coretsia\Kernel\Module\ModePresetLoaderFactory`
  - `Coretsia\Kernel\Module\ModuleResolutionOrchestrator`
  - `Coretsia\Kernel\Module\ModuleSelectionFactory`
  - `Coretsia\Kernel\Module\Preset\PresetNamespaceResolver`
  - `Coretsia\Kernel\Module\FilesystemModePresetLoader`
  - `Coretsia\Kernel\Module\ModePresetSchemaValidator`
  - `Coretsia\Kernel\Module\ModuleGraphResolver`
  - `Coretsia\Kernel\Module\TopologicalSorter`
  - `Coretsia\Kernel\Module\ModulePlanResolver`
  - `Coretsia\Kernel\Module\ModulePlan`
- Canonical UnitOfWork type tokens:
  - `http`
  - `cli`
  - `queue`
  - `scheduler`
- Canonical UnitOfWork outcome tokens:
  - `success`
  - `handled_error`
  - `fatal_error`
- Canonical internal UnitOfWork context shape:
  - `Coretsia\Kernel\Runtime\UnitOfWorkContext`
  - contains internal `startedAtToken` lifecycle timing state
  - exports only `attributes`, `correlationId`, `type`, and `uowId`
- Canonical UnitOfWork result shape:
  - `Coretsia\Kernel\Runtime\UnitOfWorkResult`
  - exports only `durationMs` as timing output
  - MUST NOT export `startedAt`, `startedAtToken`, or `finishedAt`
- Internal UoW-specific json-like shape wrapper through:
  - `Coretsia\Kernel\Runtime\Internal\JsonLikeShapeNormalizer`
- Foundation-owned baseline json-like value validation and recursive deterministic normalization consumed through:
  - `Coretsia\Foundation\Serialization\JsonLikeNormalizer`
- Deterministic validation failures for UnitOfWork shapes:
  - `CORETSIA_UOW_CONTEXT_INVALID`
  - `CORETSIA_UOW_RESULT_INVALID`
- Deterministic Kernel runtime failures:
  - `Coretsia\Kernel\Runtime\Exception\KernelRuntimeException`
  - `CORETSIA_KERNEL_RUNTIME_ERROR`
- Safe lifecycle summary observability emitted by `KernelRuntime`:
  - span: `kernel.uow`
  - metrics: `kernel.uow_total`, `kernel.uow_duration_ms`
  - log message: `kernel.uow`
  - allowed labels/context keys: `operation`, `outcome`, `duration_ms` for logs

Foundation owns reusable runtime mechanisms such as ids, clocks, stopwatch, context storage, deterministic tags, and reset orchestration.

Foundation also owns the reusable baseline json-like runtime value model.

Kernel owns only the UoW-specific layer on top of that model: root map policy, unsafe metadata key policy, attributes limits, exported error map policy, and UoW exception mapping.

Platform packages own transport adapters.

## Bootstrap Phase A — minimal boot-input resolution

Bootstrap Phase A is the deterministic Kernel-owned source-resolution stage preceding ConfigKernel Phase B, module planning, artifact compilation, and dependency synchronization.

The canonical internal owners are:

- `BootstrapSourceResolver`: application-root source orchestration, early appEnv selection, source policy, source validation, logical-key merge, and immutable snapshot construction;
- `BootstrapSourceSnapshot`: resolution-local immutable source state, safe provenance, frozen appEnv and source policy, application-root identity, and one immutable environment repository;
- `BootstrapConfigResolver`: explicit target-local `BootstrapInput` precedence and construction of immutable `BootstrapConfig`;
- `BootstrapOverridesLoader`: the sole permitted PHP bootstrap source, shared canonical shape validation, and ModuleId lexical validation;
- `DotenvLoader`: canonical ordered dotenv loading;
- `EnvRepositoryBuilder`: immutable environment repository construction using approved source snapshots.

The canonical sequence is:

```text
applicationRoot / optional explicit BootstrapInput
  -> BootstrapSourceResolver
  -> capture one process environment snapshot (policy-gated)
  -> config/app.php + base dotenv layers
  -> frozen appEnv and envSourcePolicy
  -> environment-specific dotenv layers
  -> merge normalized values (permitted process values take precedence)
  -> BootstrapSourceSnapshot + immutable EnvRepositoryInterface
  -> BootstrapConfigResolver for explicit AppTarget
  -> target-local BootstrapConfig
```

The source resolver does not depend on `BootstrapConfigResolver` and does not create `BootstrapConfig`, `ModulePlan`, `ConfigKernel`, or Composer installation state.

For multi-target operations, one snapshot is reused across independent target-local configurations. No config/app.php, dotenv, or process environment loading is repeated for each target.

### Bootstrap sources

The only permitted application-owned PHP bootstrap source is:

```text
<applicationRoot>/config/app.php
```

Allowed fields are:

```text
appEnv
activeTargets
preset
presets
moduleOverrides
debug
artifactsCacheDir
```

`config/app.php` MUST NOT participate in ConfigKernel Phase B merge.

The supported environment inputs are exactly:

```text
CORETSIA_BOOT_APP_ENV
CORETSIA_BOOT_ACTIVE_TARGETS
CORETSIA_BOOT_PRESET
CORETSIA_BOOT_PRESETS
CORETSIA_BOOT_MODULE_OVERRIDES_INCLUDE
CORETSIA_BOOT_MODULE_OVERRIDES_EXCLUDE
CORETSIA_BOOT_DEBUG
CORETSIA_BOOT_ARTIFACTS_CACHE_DIR
```

`CORETSIA_BOOT_ACTIVE_TARGETS` uses a non-empty JSON list of canonical AppTarget values.

`CORETSIA_BOOT_PRESETS` uses a JSON object mapping AppTarget to preset name.

The include and exclude variables use separate JSON object-to-ModuleId-list maps. `{}` is a no-op and `{"web":[]}` explicitly clears only the corresponding field.

Unknown reserved bootstrap environment keys, malformed JSON, duplicate keys, invalid ModuleIds, invalid scalar values, and invalid source shapes fail closed without raw-value diagnostics.

The canonical dotenv order is:

```text
.env
.env.local
.env.<appEnv>
.env.<appEnv>.local
```

appEnv is selected and frozen before environment-specific layers are loaded. Process appEnv may participate in initial selection only under explicit `BootstrapEnvSourcePolicy::AllowSystem`.

The default source policy is `allow_system` for `prod` and `production`; all other appEnv values default to `strict_dotenv`.

`strict_dotenv` ignores process bootstrap keys. `allow_system` gives permitted process values precedence over dotenv without changing the frozen appEnv.

Full source precedence, supported formats, and merge semantics are defined by:

- [docs/ssot/config-and-env.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/config-and-env.md)
- [docs/ssot/config-precedence-matrix.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/config-precedence-matrix.md)
- [docs/ssot/config-merge-order.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/config-merge-order.md)

### Project-wide and target-local boundaries

The canonical AppTarget values are:

```text
web
api
console
worker
```

For runtime Kernel operations, the AppTarget is explicit in `BootstrapInput`. It MUST NOT be inferred from `apps/*` or from `activeTargets`.

The selected application root is derived as:

```text
applicationRoot/apps/<appTarget>
```

`BootstrapSourceSnapshot` exposes three distinct membership views:

- `activeTargets()` returns the nullable merged configuration-owned application membership.
- `effectiveActiveTargets()` returns effective configured application membership, using `['web']` when `activeTargets` is absent.
- `effectiveProjectTargets()` returns effective configured application membership together with the mandatory Console source host, normalized to unique canonical target tokens in byte order.

An explicitly empty `activeTargets` list is invalid.

Effective project membership is the shared authority for configured DependencySync planning, Console composition, and applicable Kernel command destination admission.

For example, configured membership `['web']` produces effective project membership `['console', 'web']`. This does not enable CLI in the Web runtime plan.

Effective project membership does not activate multiple runtime targets, select the runtime `AppTarget`, guarantee successful module-plan resolution, or determine command-specific applicability.

`BootstrapConfigResolver` resolves the preset for each explicit target in this order:

```text
BootstrapInput::preset()
merged presets[appTarget]
merged global preset
kernel.boot.default_preset
```

Explicit `BootstrapInput::debug()` and `BootstrapInput::artifactsCacheDir()` take precedence over normalized source values and package defaults.

Only the selected target's module overrides become its immutable `ResolvedModuleOverrides`. Module graph resolution remains with existing Kernel orchestration.

`BootstrapConfig` does not contain project-wide activeTargets or the full source-provenance map. It is a resolved, immutable target-local value object.

The canonical artifact cache directory is:

```text
BootstrapConfig::artifactsCacheDir()
```

`ArtifactPathResolver`, `ArtifactCompiler`, and `CacheVerifier` consume this resolved directory without re-reading Phase B or compiled configuration.

A pre-resolved snapshot is bound to its applicationRoot and frozen environment. It cannot be reused for another root or for conflicting explicit appEnv or source policy.

### Phase B and runtime boundaries

ConfigKernel Phase B consumes the immutable environment snapshot produced by Phase A.

Phase B owns package/application config-root loading, directives, deterministic global configuration merge, allowlisted environment overlays, semantic validation, and safe explain output.

Phase B `KERNEL_BOOT_DEFAULT_*` environment overlays MUST NOT reselect the already frozen Phase A bootstrap configuration.

The canonical package config-root ownership model is unchanged.

Bootstrap Phase A compile-host services MUST NOT become compiled runtime container definitions. Runtime artifact-only boot does not rerun Bootstrap Phase A or ConfigKernel Phase B.

Kernel does not expose a public `Bootstrapper` or public `BootstrapResult`. `BootstrapSourceResolver`, `BootstrapSourceSnapshot`, `BootstrapConfigResolver`, and their supporting implementations remain internal.

`KernelArtifactOperation` remains the internal canonical compile/verify preparation owner.

## ConfigKernel Phase B — full configuration pipeline

ConfigKernel Phase B is the deterministic full config pipeline.

The canonical orchestration entrypoint is:

```text
Coretsia\Kernel\Config\ConfigKernel
```

ConfigKernel Phase B consumes:

```text
BootstrapConfig
ModulePlan
immutable EnvRepositoryInterface snapshot
ConfigSourceSet
```

`ConfigSourceLocationBuilder` constructs source locations and one canonical `ConfigSourceSet` before ConfigKernel runs.

`ConfigKernel` consumes that already-built source set. It does not discover Composer install roots, scan package directories, or reconstruct package source locations.

ConfigKernel Phase B MUST NOT read:

```text
$_ENV
$_SERVER
getenv()
config/app.php
```

`ConfigKernel` is an orchestration service only. It coordinates loaders, directives, merge, validation, and explain generation. It does not implement loader, merger, validator, or explainer semantics itself.

The active Phase B order is:

```text
package defaults
→ application-root shared config
→ application-root environment config
→ app-target shared config
→ app-target environment config
→ env overlays
→ validation
→ optional explain
```

Package defaults are loaded only for enabled modules whose descriptor in the operation's `ModuleResolution` manifest declares `defaultsConfigPath` metadata.

The canonical package config-location handoff is:

```text
ModuleResolution descriptor defaultsConfigPath
  -> ComposerPackageInstallPathResolver
  -> ConfigSourceLocationBuilder
  -> package-relative path + private filesystemPath
  -> ConfigSourceSet
```

Config ownership `packageId` is derived from `ModuleId` as `<module-layer>/<module-slug>`. Composer package name is used only for exact physical install-root lookup.

Application-root/app-target config uses:

```text
roots.php
<root>.php
```

`roots.php` is the aggregate root-map file for a config layer.

`<root>.php` is the split root-subtree file for one config root.

At the same layer, root-specific `<root>.php` files override aggregate `roots.php` entries.

Config directives are processed per file before merge:

```text
@append
@prepend
@remove
@merge
@replace
```

Directive application happens during merge, when the previous/base value is known.

Environment overlays are generated only from the immutable `EnvRepositoryInterface` snapshot and only for ruleset-derived mappings whose rule type is env-overlay-capable or for explicitly mapped config paths. Valid validation-only rule types that are not env-overlay-capable do not create automatic env overlay mappings.

Example projection:

```text
kernel.boot.default_env → KERNEL_BOOT_DEFAULT_ENV
```

User-owned/custom roots are accepted when they obey global config safety rules. If no ruleset exists for a custom root, it is merged, explained, fingerprinted, and marked as:

```text
user_owned
unvalidated
```

Structured config explain is a baseline Kernel facility. It is caller-requested, not feature-disabled by config. Effective source records are produced independently of that optional explain output and retained by the runtime config repository.

ConfigKernel emits safe observability:

```text
span: kernel.config_merge
span: kernel.config_explain
metric: kernel.config_merge_total
metric: kernel.config_merge_duration_ms
metric: kernel.config_explain_total
metric: kernel.config_explain_duration_ms
label: outcome
```

Config explain, logs, metrics, and spans MUST NOT expose raw config values, raw env values, secrets, tokens, DSNs, cookies, headers, raw SQL, payloads, stack traces, previous throwable messages, or absolute local paths.

Related documents:

- [docs/adr/ADR-0026-config-kernel-merge-directives-reserved-namespaces.md](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0026-config-kernel-merge-directives-reserved-namespaces.md)
- [docs/ssot/config-directives.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/config-directives.md)
- [docs/ssot/config-merge-order.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/config-merge-order.md)
- [docs/ssot/config-precedence-matrix.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/config-precedence-matrix.md)
- [docs/ssot/observability.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability.md)

## Kernel artifacts, fingerprint, and cache verification

`core/kernel` owns Kernel-side artifact production, immutable generation publication, generation selection, fingerprint behavior, and cache verification for Kernel-owned artifacts.

The final artifact root is derived from:

```text
BootstrapConfig::applicationRoot()
BootstrapConfig::artifactsCacheDir()
BootstrapConfig::appTarget()
```

The default artifact root is:

```text
<applicationRoot>/var/cache/<appTarget>
```

A custom valid Bootstrap Phase A override may instead produce:

```text
<applicationRoot>/var/artifacts_cache/<appTarget>
```

`ArtifactPathResolver` owns only this final artifact root.

It does not resolve individual runtime artifact files.

The production generation layout is:

```text
<artifact-root>/
  current
  generation.lock
  generations/
    <generation-id>/
      module-manifest.php
      config.php
      container.php
      generation-manifest.php
```

Generation-specific path ownership belongs to:

```text
Coretsia\Kernel\Artifacts\Generation\ArtifactGenerationPathResolver
Coretsia\Kernel\Artifacts\Generation\ArtifactGeneration
```

The Kernel-owned canonical artifact identities are:

```text
module-manifest@1
config@1
container@1
artifact-generation@1
```

The canonical global artifact envelope, header fields, deterministic serialization law, and artifact registry are owned by:

[docs/ssot/artifacts.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/artifacts.md)

Kernel-side artifact production and fingerprint behavior are owned by:

[docs/ssot/artifacts-and-fingerprint.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/artifacts-and-fingerprint.md)

Immutable generation layout, publication, selection, and validation are owned by:

[docs/ssot/artifact-generations.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/artifact-generations.md)

Kernel cache verification semantics are owned by:

[docs/ssot/cache-verify.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/cache-verify.md)

Compiled-container payload and artifact-only runtime boot semantics are owned by:

[docs/ssot/compiled-container.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/compiled-container.md)

`routes@1` is not Kernel-owned. Route artifact production, validation, and readiness belong to `platform/routing`. `routes.php` and `routes.lock` reside under the authoritative target-local artifact root outside Kernel immutable generations. Kernel MUST NOT produce or cache-verify the route artifact or include it in generation fingerprint inputs.

Normal artifact compile/verify preparation is owned by internal `KernelArtifactOperation`:

```text
BootstrapInput
→ prepared BootstrapConfig / EnvRepositoryInterface / ModuleResolution / ConfigSourceSet
→ ArtifactCompiler or CacheVerifier
```

`KernelArtifactOperation` prepares and routes inputs only.

Artifact preparation resolves the requested application's bootstrap configuration from one canonical source snapshot.

Console preparation uses `ModuleResolutionOrchestrator::resolveForContainerComposition()`; non-Console preparation uses `ModuleResolutionOrchestrator::resolve()`.

The requested target is resolved exactly once. Console composition additionally projects successfully resolved project target plans against the same installed `ModuleManifest` and source snapshot.

Artifact compilation, configuration hashing, and cache verification consume the same canonical provider composition identity for the selected target. Non-Console provider graphs remain target-local.

`ArtifactCompiler` remains the Kernel artifact production owner, and `CacheVerifier` remains the verification owner.

Within either operation, the same `ConfigSourceSet` instance is used for config compilation and fingerprint construction.

`ArtifactCompiler` owns Kernel artifact production orchestration.

Its production flow is:

```text
one ConfigKernel::compile(...)
→ assert the returned ConfigValidationResult
→ canonical provider graph
→ graph-bound fingerprint
→ module-manifest@1
→ config@1
→ container@1
→ ArtifactPublicationSet
→ ArtifactGenerationPublisher
→ staging generation directory
→ write module-manifest.php, config.php, and container.php
→ build and write generation-manifest.php as artifact-generation@1
→ validate staging generation
→ finalize or reuse immutable generation
→ atomic current switch
→ returned ArtifactGeneration
→ safe four-file published-generation summary
```

`ArtifactCompiler` publishes only through `ArtifactGenerationPublisher`.

It MUST NOT publish active flat artifacts directly under the artifact root.

`ArtifactCompiler` calls `ConfigKernel::compile(...)` exactly once and immediately asserts the returned validation result.

If validation failed, it throws `ConfigInvalidException::fromValidationResult(...)` before runtime-container graph compilation, fingerprint construction or calculation, artifact-envelope construction, or publication.

This assertion reuses the `ConfigValidationResult` already produced by `ConfigKernel`. `ArtifactCompiler` MUST NOT invoke `ConfigValidator`, perform validation again, catch the resulting `ConfigInvalidException`, or downgrade it.

`ArtifactCompiler` captures the `ArtifactGeneration` returned by `ArtifactGenerationPublisher::publish()` and returns a safe summary of the generation that was finalized or reused.

The summary contains:

```text
schemaVersion = 1
generationId = lowercase SHA-256
module-manifest@1 → module-manifest.php
config@1 → config.php
container@1 → container.php
artifact-generation@1 → generation-manifest.php
```

The four artifact entries expose only canonical identity and basename.

The compile result MUST NOT expose absolute paths, relative paths, `generations/current/*` aliases, byte counts, reasons, or synthetic `rebuilt` / `reused` state.

`ArtifactGenerationPublisher` writes the three runtime artifacts and generated manifest into one staging directory, validates the complete staging unit, atomically finalizes it or reuses an identical existing immutable generation, and atomically replaces `current`.

Readers MUST NOT select a generation by scanning `generations/` for the newest directory.

The authoritative selection boundary is:

```text
ArtifactGenerationLocator
→ current
→ ArtifactGeneration
→ ArtifactGenerationValidator
```

`ArtifactGenerationValidator` validates:

- selected generation paths;
- all four required files;
- non-symlink regular-file policy;
- exact byte lengths;
- exact SHA-256 hashes;
- artifact envelope and schema validity;
- generation-manifest membership;
- envelope fingerprint equality with the selected generation id.

`CacheVerifier` calls `ConfigKernel::compile(...)` exactly once and immediately asserts the returned validation result.

If validation failed, it throws `ConfigInvalidException::fromValidationResult(...)` before runtime-container graph compilation, fingerprint construction or calculation, current-generation location, or artifact reads and comparisons.

This assertion reuses the `ConfigValidationResult` already produced by `ConfigKernel`. `CacheVerifier` MUST NOT invoke `ConfigValidator`, perform validation again, catch the resulting `ConfigInvalidException`, or downgrade it.

After successful validation, `CacheVerifier` rebuilds the expected generation in memory, locates and validates the current generation, compares generation identity, and compares all four exact persisted byte sequences.

Every completed verification result preserves the `clean`, `dirty`, or `invalid` outcome and contains:

```text
expectedGenerationId = rebuilt expected generation id
currentGenerationId = selected valid generation id or null
```

`currentGenerationId` is `null` when `current` is missing or when the pointer or selected generation is invalid.

The verifier continues to report exactly four artifacts and may expose only bounded safe relative diagnostic paths. It MUST NOT expose absolute filesystem paths.

Cache verification statuses are:

```text
clean
dirty
invalid
```

When no current generation exists, every expected generation file is reported as:

```text
status = dirty
reason = missing
```

Cache verification MUST NOT use mtimes, ctimes, permissions, owners, inode ids, directory ordering, or filesystem traversal order as cache semantics.

The resolved `BootstrapConfig::artifactsCacheDir()` is always added to the effective application fingerprint traversal exclusions.

It is not serialized into Bootstrap fingerprint identity or configured fingerprint policy solely because it is the selected generated-output directory.

Therefore:

```text
generated files under the resolved artifacts cache directory
→ do not affect fingerprint

only the resolved BootstrapConfig::artifactsCacheDir() changes
and all separately fingerprinted inputs remain unchanged
→ fingerprint remains unchanged
```

Changing the package fallback:

```text
kernel.boot.default_artifacts_cache_dir
```

is not a location-only change. It also changes package and compiled config input and may therefore change the fingerprint through normal config provenance.

The configured baseline:

```text
kernel.fingerprint.application_ignore_prefixes
```

contains only explicit operational or source exclusion policy such as:

```text
var/maintenance
```

Any application-local operational directory that must be excluded from fingerprint input MUST be listed explicitly in:

```text
kernel.fingerprint.application_ignore_prefixes
```

### Compiled container artifact

`container.php` is the Kernel-owned `container@1` compiled-container artifact stored inside one immutable generation.

The `container@1` compiled payload uses this canonical payload shape:

```text
aliases
compiled = true
kind = compiled
parameters
services
tags
```

Container compilation is based on the canonical Foundation-owned declarative definition model.

The production graph flow is:

```text
ModuleResolution + compiled Phase B config
→ RuntimeContainerGraphCompiler
→ DefinitionGraph
→ CompiledContainerBuilder
→ container@1 artifact envelope
```

`RuntimeContainerGraphCompiler` resolves one ordered `ContainerProviderPlan`, executes declarative provider contributions in plan order, merges the resulting `ContainerDefinitionSet` values, delegates deterministic graph compilation to `ContainerCompiler`, and validates final graph completeness.

For Console, the canonical definition collection also includes admitted Console contribution providers and protected command availability context definitions.

Trusted command service origins, normalized project membership, and ordered provider composition identity participate in the existing canonical `DefinitionGraph` through descriptor-safe values.

These definitions contribute to the existing container-graph fingerprint input. They do not introduce a separate command artifact, provider-plan fingerprint bucket, or persisted command registry.

The Console contribution projection does not extend the target-local runtime `ModulePlan` or configuration source set. Non-Console graph compilation includes only the selected target's native runtime and application-owned providers.

`ContainerCompiler` consumes the merged canonical `ContainerDefinitionSet` and produces the deterministic `DefinitionGraph`.

`CompiledContainerBuilder` receives that `DefinitionGraph` together with the already-calculated fingerprint and builds the canonical `container@1` artifact envelope.

`ContainerCompiler` MUST NOT discover runtime providers, discover modules, read source config, read generated artifacts, write artifacts, instantiate runtime services, or use provider fallback.

Production runtime container construction is artifact-only.

The public input is:

```php
new ArtifactRuntimeInput(
    applicationRoot: $applicationRoot,
    artifactRoot: $artifactRoot,
);
```

`ArtifactRuntimeInput` contains:

```text
applicationRoot
artifactRoot
```

It does not contain individual artifact paths.

The public boot API is:

```php
public function boot(
    ArtifactRuntimeInput $input,
): ContainerInterface;
```

The canonical artifact-only runtime flow is:

```text
ArtifactRuntimeInput
→ ArtifactGenerationLocator
→ current
→ one validated ArtifactGeneration
→ exact read of module-manifest.php
→ exact read of config.php
→ exact read of container.php
→ exact read of generation-manifest.php
→ generation manifest, byte-length, SHA-256, schema, and fingerprint validation
→ hydrate ArrayConfigRepository with merged config and canonical source records
→ hydrate ModulePlan
→ create RuntimeDiagnosticsInput from the frozen config artifact environment and loaded-generation state
→ create RuntimePathContext
→ create RuntimeContainerSeedSet
→ CompiledContainerFactory::buildFromEnvelope(...)
→ ContainerInterface
```

The exact entrypoint-owned runtime seeds are:

```text
Coretsia\Contracts\Config\ConfigRepositoryInterface
Coretsia\Kernel\Module\ModulePlan
Coretsia\Kernel\Runtime\RuntimePathContext
Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput
```

These four entrypoint-owned seeds are mandatory. Foundation container self-bindings and `TagRegistry` are container-owned runtime support services, not additional entrypoint-supplied seeds. Compiled service definitions and aliases MUST NOT redefine the runtime seeds.

`RuntimeDiagnosticsInput` is a public immutable Kernel runtime input. Its `appEnv()` returns the authoritative frozen application environment; its `artifactGenerationLoaded()` reports whether this runtime loaded a successfully validated immutable artifact generation.

Source-host construction supplies the environment from the already resolved `BootstrapConfig` and sets `artifactGenerationLoaded` to `false`. Artifact compilation supplies `BootstrapConfig::appEnv()` as the mandatory `config@1` payload field `appEnv`. Artifact-only boot hydrates the runtime input from that validated field and supplies `true` for the successfully selected and loaded generation.

The input does not resolve environments, inspect files, select generations, or consult process environment variables. Subsequent changes to process environment or `current` MUST NOT change an existing runtime's diagnostics input. It contains no generation identifiers, artifact paths, or artifact payloads. Source-host diagnostics construction and artifact seed hydration remain outside compiled runtime definitions.

The runtime input itself MUST NOT be serialized into compiled runtime definitions, artifact payloads, or fingerprint input. The frozen `appEnv` participates in the canonical config artifact and bootstrap fingerprint input as scalar metadata.

`CompiledContainerFactory` receives:

```php
public function buildFromEnvelope(
    array $containerEnvelope,
    RuntimeContainerSeedSet $seeds,
): Container;
```

It receives the already-read `container@1` envelope.

It does not receive a container artifact path or a separate config payload.

The Foundation container config snapshot is obtained from the seeded `ConfigRepositoryInterface`.

Source-host repository construction consumes the merged config and effective source records produced by ConfigKernel. Artifact-only repository hydration restores `config` and canonical `ConfigValueSource` instances from `sources` in the validated `config@1` payload. Both repositories use the shared effective-source selection policy.

`ConfigRepositoryInterface::sourceOf()` returns the effective source record for an existing concrete path, or `null` if the path or applicable provenance is unavailable. Consumers distinguish these cases with `has()`. `ConfigRepositoryInterface::explain()` returns the deterministic list of retained source records, independently of the optional structured ConfigKernel explain output. Neither operation reloads configuration, infers sources from values, or exposes raw config/env values in provenance records.

Production runtime boot MUST NOT:

- accept individual artifact paths;
- combine files from different generations;
- read source config files;
- run Bootstrap Phase A;
- run ConfigKernel Phase B;
- discover modules;
- read Composer module metadata;
- execute source providers;
- compile a new container graph;
- calculate fingerprints;
- write or repair artifacts;
- silently fall back to provider-based container construction.

Generated Kernel `.php` artifacts are serialized data. The Kernel `StablePhpArrayDumper` adapter retains payload normalization and delegates canonical byte emission to Foundation `Coretsia\Foundation\Serialization\StablePhpArrayDumper`. The Kernel `StablePhpArrayParser` adapter delegates non-executable decoding to Foundation `Coretsia\Foundation\Serialization\StablePhpArrayParser`. Kernel retains its artifact-specific exception translation, envelope, fingerprint, and validation policy. Artifact validation and artifact-only boot consume decoded data only.

The Kernel `ArtifactWriter` delegates ordinary atomic byte publication to Foundation `Coretsia\Foundation\Filesystem\AtomicFileWriter`, retaining Kernel-specific exception translation, result shape, and observability. Durable generation file writes, synchronization, replacement, and immutable generation publication remain Kernel-owned. Shared primitives do not transfer ownership of an artifact between packages.

`ArtifactRuntimeBooter` is the public artifact-only production runtime boot facade.

It owns current-generation selection and consumed-snapshot validation for runtime boot.

External packages MUST use:

```text
Coretsia\Kernel\Boot\ArtifactRuntimeBooter
```

External packages MUST NOT import or depend directly on Kernel artifact/container implementation classes such as:

```text
Coretsia\Kernel\Artifacts\Php\PhpArtifactReader
Coretsia\Kernel\Artifacts\Php\StablePhpArrayParser
Coretsia\Kernel\Artifacts\Verifier\ArtifactSchemaValidator
Coretsia\Kernel\Container\CompiledContainerFactory
```

Those classes remain Kernel implementation details.

Kernel artifact/fingerprint/container-compile/cache services are registered by `KernelServiceProvider` as factories only.

The compile-host service set includes:

```text
ComposerPackageInstallPathResolver
ConfigSourceLocationBuilder
KernelArtifactOperation
```

`ArtifactRuntimeInputResolver` is not part of this registered compile-host service set.

It is explicitly constructed by configured consumer startup before artifact-only runtime boot.

It is not:

- a registered Kernel source-host service;
- a compiled runtime definition;
- a required runtime service;
- a canonical runtime seed.

The resolver reuses the existing package seed configuration loading boundary without exposing its internal construction details to consumer code.

Its exclusion from application-owned compiled runtime definitions is enforced by the existing `ContainerGraphCompletenessValidator`. Protection does not require registering the resolver as a source-host service.

`ConfigSourceSet` is not registered as a service. It is created per compile/verify operation and passed through the canonical source-set boundary.

Artifact/fingerprint/container-compile/cache registration happens after ConfigKernel Phase B service registrations and before Kernel runtime service registrations.

Provider registration MUST NOT:

```text
write artifacts
read artifacts
calculate fingerprints
run cache verification
compile container descriptors
select or boot an artifact generation
hydrate artifact-runtime seeds
resolve BootstrapConfig
resolve ModulePlan
build EnvRepositoryInterface
run ConfigKernel::compile(...)
invoke ResetOrchestrator
start a UnitOfWork
emit stdout/stderr
start artifact/fingerprint/container-compile/cache spans
emit artifact/fingerprint/container-compile/cache metrics
write artifact/fingerprint/container-compile/cache logs
```

`KernelServiceFactory` compile-host artifact, fingerprint, container-compile, generation, and cache methods are construction/wiring methods only.

Factory methods MUST NOT publish or select generations, write files, read generated artifacts as runtime input, calculate fingerprints, run cache verification, resolve bootstrap/config/module plans eagerly, retain the container, retain mutable config snapshots, depend on `ResetOrchestrator`, or keep mutable runtime state.

`ArtifactRuntimeBooter` and `ArtifactRuntimeSeedFactory` are not compiled runtime definitions. Artifact-only runtime constructs its generation-selection and seed-hydration helpers at the entrypoint boundary.

Artifact/fingerprint/container-compile/cache services receive observability dependencies through public ports/interfaces only:

```text
Coretsia\Contracts\Observability\Tracing\TracerPortInterface
Coretsia\Contracts\Observability\Metrics\MeterPortInterface
Psr\Log\LoggerInterface
Coretsia\Foundation\Time\Stopwatch
```

`core/kernel` artifact/fingerprint/container-compile/cache services MUST NOT instantiate Noop observability implementations and MUST NOT know whether observability dependencies are real adapters or Noop/no-op adapters.

Real-vs-Noop/default binding is owned by the application/foundation composition layer.

Artifact/fingerprint/container-compile/cache observability failures MUST NOT change deterministic artifact writing, fingerprint calculation, container compilation, or cache verification behavior.

`ConfigKernel` and `ModuleResolutionOrchestrator` stopwatch failures are observability-isolated duration measurement failures.

They MUST NOT change config compilation, config explain, `ModulePlan` resolution, or `ModulePlan` failure precedence.

`ConfigKernel` primary failures and requested-target `ModuleResolutionOrchestrator::resolve()` failures remain fail-fast and MUST be surfaced according to their owner exception policies.

Console composition isolates only the admitted non-Console target-local resolution failures through the canonical `resolveForContainerComposition()` policy. Shared composition failures and unexpected failures remain fail-closed.

When duration cannot be measured, the duration value MAY collapse to `0` or the timing signal MAY be omitted according to owner policy.

`KernelRuntime` stopwatch failures MUST NOT change `UnitOfWork` lifecycle behavior, hook invocation policy, reset policy, or lifecycle failure precedence.

When monotonic timing is unavailable, `KernelRuntime` MAY use `0` only as an internal unavailable timer sentinel for private lifecycle timing state.

The internal timer sentinel MUST NOT be exported in:

```text
UnitOfWorkContext::toArray()
UnitOfWorkHandle::context()
UnitOfWorkResult::toArray()
before-uow hook payloads
after-uow hook payloads
logs
metrics
traces
diagnostics
generated artifacts
persistence payloads
```

The internal timer sentinel MUST NOT be passed to `Stopwatch::stop()`.

When duration cannot be measured, `UnitOfWorkResult.durationMs` MUST be `0`.

Compiled-container compile, factory, and public artifact-runtime boot failures use deterministic Kernel-owned exceptions and safe fixed messages.

Compile-time failures use:

```text
CORETSIA_CONTAINER_COMPILE_FAILED
container-compile-failed
```

Internal compiled-container envelope failures use:

```text
CORETSIA_CONTAINER_ARTIFACT_INVALID
container-artifact-invalid
container-artifact-envelope-invalid
container-artifact-header-invalid
container-artifact-payload-invalid
container-artifact-schema-invalid
container-artifact-schema-version-invalid
container-artifact-legacy-stub
container-artifact-non-compiled
```

Public artifact-only runtime boot failures use:

```text
CORETSIA_ARTIFACT_RUNTIME_BOOT_FAILED
artifact-runtime-boot-generation-invalid
artifact-runtime-boot-module-manifest-artifact-invalid
artifact-runtime-boot-container-artifact-invalid
artifact-runtime-boot-runtime-container-invalid
```

`artifact-runtime-boot-generation-invalid` covers current-generation selection, generation file presence and readability, manifest metadata, artifact schema, byte/hash validation, envelope fingerprint validation, and config repository hydration failures.

`artifact-runtime-boot-module-manifest-artifact-invalid` covers a schema-valid module manifest that cannot hydrate one canonical `ModulePlan`.

`artifact-runtime-boot-container-artifact-invalid` covers a generation-valid container envelope that cannot build the runtime Foundation container.

`artifact-runtime-boot-runtime-container-invalid` covers unexpected failure while creating the exact runtime seed set.

`ArtifactRuntimeBooter` MUST NOT expose artifact paths, absolute paths, raw config values, raw artifact payloads, env values, secrets, tokens, headers, command lines, PHP warning text, filesystem details, previous throwable messages, or stack traces.

### Configured artifact runtime input resolution

A configured consumer that does not already own the resolved artifact root MUST use the public `ArtifactRuntimeInputResolver` facade.

The canonical standalone usage is:

```php
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\ArtifactRuntimeBooter;
use Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver;
use Coretsia\Kernel\Boot\BootstrapInput;

$runtimeInput = new ArtifactRuntimeInputResolver()->resolve(
    new BootstrapInput(
        applicationRoot: $applicationRoot,
        appTarget: AppTarget::Web,
    ),
);

$container = new ArtifactRuntimeBooter()->boot($runtimeInput);
```

The resolver:

- accepts the explicit application root and `AppTarget`;
- reuses the existing canonical Bootstrap Phase A source and configuration resolution;
- consumes the effective `BootstrapConfig::artifactsCacheDir()`;
- delegates target-specific artifact root construction to the existing `ArtifactPathResolver`;
- returns the existing immutable `ArtifactRuntimeInput`.

Preparation, cache verification, and configured startup MUST use the same effective artifact cache directory policy.

`ArtifactCompiler` and `CacheVerifier` already consume their authoritative resolved `BootstrapConfig` through `KernelArtifactOperation`. They MUST reuse that resolved value and MUST NOT repeat Bootstrap Phase A solely to derive the artifact root.

The configured resolver is a source-aware pre-runtime operation. It MUST NOT:

- execute ConfigKernel Phase B;
- perform module discovery or provider composition;
- compile a container graph;
- validate or select an artifact generation;
- prepare, compile, publish, verify, repair, or clean artifacts;
- search for an alternative artifact root;
- fall back to a hardcoded or previously resolved artifact location.

A missing or invalid configured artifact location MUST NOT trigger alternative root discovery.

Existing `BootstrapException` and package configuration loading failures propagate through their existing failure boundaries.

Hosts that already own resolved runtime locations MAY continue supplying `ArtifactRuntimeInput` directly without using the configured resolver.

### Preset and artifact payload contracts

The mode schema version is `1`; canonical PHP resources under `resources/modes/` are Kernel-owned and loaded through `CanonicalPresetSource`, while custom application presets under `<applicationRoot>/<kernel.modes.overrides_path>/` are loaded through `CustomPresetSource`. The application cannot shadow a reserved canonical name.

Each preset declares the exact fields `schemaVersion`, `name`, `description`, `required`, `modules`, `targetModules`, `featureBundles`, and `metadata`.

The module root collections have distinct responsibilities:

- `required` declares common mandatory module roots.
- `modules` declares common selectable module roots.
- `targetModules` declares independent target-local selectable roots and contains exactly `api`, `console`, `web`, and `worker`.
- Application-role policy independently supplies mandatory role-specific roots.

`ModuleSelectionFactory` combines common required roots, role-required roots, common selectable roots, the selected target's selectable roots, and explicit `moduleOverrides.include`, then applies the selected target's `moduleOverrides.exclude`.

Common required roots and role-required roots MUST NOT be excluded. Raw override errors fail in Bootstrap Phase A.

`platform.cli` is mandatory exclusively for Console and MUST NOT participate in non-Console runtime plans, whether selected directly or introduced through a transitive dependency.

All four canonical presets require `core.foundation` and `core.kernel` and select `platform.logging` as a common selectable root. Enterprise additionally selects `platform.metrics` and `platform.tracing`.

The canonical target-local default roots are:

| Preset       | API and Web                                                                          | Console | Worker            |
|--------------|--------------------------------------------------------------------------------------|---------|-------------------|
| `micro`      | `platform.http`, `platform.http-app`, `platform.problem-details`, `platform.routing` | `[]`    | `[]`              |
| `express`    | `platform.http`, `platform.http-app`, `platform.problem-details`, `platform.routing` | `[]`    | `[]`              |
| `hybrid`     | `platform.http`, `platform.http-app`, `platform.problem-details`, `platform.routing` | `[]`    | `platform.worker` |
| `enterprise` | `platform.http`, `platform.http-app`, `platform.problem-details`, `platform.routing` | `[]`    | `platform.worker` |

Console receives its mandatory CLI root through application-role policy independently of its empty target-local preset roots.

Worker target membership under Micro or Express does not enable `platform.worker` without explicit module selection. Hybrid and Enterprise select the Worker runtime by default exclusively for the Worker target.

No canonical Worker composition selects HTTP runtime modules by default.

Canonical preset defaults do not prohibit valid custom preset compositions or explicit target-local module inclusions and exclusions, subject to the existing dependency, conflict, exclusion, and application-role policies.

The exact canonical roots and resolved dependency closures for all sixteen preset and application-target combinations are defined by [docs/ssot/modes.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/modes.md).

Source inspection provides exactly one namespace-owned fingerprint candidate without executing preset PHP.

The resolved `ModulePlan` is distinct from policy `ModePreset`, effective intent `ModuleSelection`, and the installed-discovery `ModuleManifest`. It exports exactly `app`, `enabled`, `excluded`, `modules`, `schemaVersion`, `topologicalOrder`. The existing `module-manifest@1` envelope contains precisely this plan payload with `_meta.schemaVersion = 1` and `payload.schemaVersion = 1`; runtime boot hydrates `ModulePlan` without loading presets or Composer metadata. All compile-host orchestration, preset source and effective-selection services are excluded from compiled runtime definitions.

## Application dependency synchronization

Kernel owns configuration-driven consumer dependency synchronization under `Coretsia\Kernel\DependencySync`.

The public facade is:

```text
Coretsia\Kernel\DependencySync\ProjectDependencySync
```

Failures are fail-closed through the public `DependencySyncErrorCodes` and `DependencySyncException` boundary.

`ProjectApplicationSet` represents the canonical non-empty application set. For configuration-driven synchronization, it is derived from `BootstrapSourceSnapshot::effectiveProjectTargets()`.

Configured application membership and effective project membership are distinct. The absent configured membership fallback is `['web']`, while the resulting effective project membership is `['console', 'web']`.

Mandatory Console composition participates in configured installation independently of explicit configured Console membership.

`ProjectInstallationIntent` retains an optional temporary `fixedPresetByTarget` for read-only plan/review. Effectful synchronization rejects non-empty fixed presets and requires the application set derived from configuration-owned effective project membership.

`ProjectPackagePlan` records the independent target-local selections, deterministic project-wide Composer requirements union, and canonical installation-relevant bootstrap identity.

The package-distributed installation catalog is:

```text
resources/packaging/installation-catalog.php
```

The catalog maps canonical module ids to Composer package names, validated dependency/conflict edges, and release-line constraints. Repository source topology is not part of the catalog.

One planning attempt uses one approved project-wide `BootstrapSourceSnapshot` and independently resolves target-local `BootstrapConfig` and `ModuleSelection` for each member of effective project membership.

DependencySync uses the same canonical target-aware root selection and application-role policy as runtime module resolution. Dependency closures are independently resolved against the release installation catalog.

The resulting target-local closures are combined into one deterministic physical Composer installation union. A change affecting only one target MUST NOT remove requirements still needed by another effective project target.

A configured Web-only installation includes the mandatory Console CLI dependency closure separately from the Web runtime dependency closure.

Web/API-only Hybrid and Enterprise compositions do not select `platform.worker` solely because of their preset names. Worker-only Hybrid and Enterprise compositions include the Worker runtime closure and the mandatory Console CLI closure without implicit HTTP runtime packages.

Console contribution declarations do not participate in installation root selection, dependency closure calculation, or installation approval identity.

Installed-project command availability does not retain otherwise removable Composer packages. Configured synchronization MUST NOT inspect running processes or retain packages implicitly based on active lifecycle resources.

Effectful synchronization performs a configuration-owned replan under the existing project lock before Composer effects. It re-resolves the full application set and the installation-relevant normalized bootstrap identity instead of trusting an old intent or a raw dotenv snapshot.

Changes to effective project membership, effective selected-target presets, or installation-relevant target-local module overrides are detected as configuration drift.

Changes affecting only debug, artifact cache directory, unrelated environment values, source provenance, or overrides outside effective project membership do not independently change installation identity.

Explicit configured Console membership does not independently change installation identity when the resulting effective project membership and target-local installation inputs remain identical.

Composer root reconciliation is ownership-aware. DependencySync may rewrite or remove only Coretsia requirements recorded in `extra.coretsia.dependencySync`. Untracked roots remain project-owned. Explicit non-Coretsia requirements remain protected.

Effects occur only under an explicit apply policy. Scripts/plugins are disabled by default; broad update and vendor repair require separate authorization. Composer runs through exact argv without shell fallback.

Effectful synchronization uses Foundation `ScopedFileLock` at `var/locks/dependency-sync.lock`. Durable recovery material is stored under `var/dependency-sync/recovery/<recoveryReceiptId>/`.

Once effectful Composer execution has started, later Composer or verification failures expose `RECOVERY_REQUIRED`; the coordinator does not claim transactional rollback of composer.json, composer.lock, and vendor.

Fresh-process verification resolves a new `BootstrapSourceSnapshot` from the current consumer project, rederives effective project membership through `effectiveProjectTargets()`, and checks the approved application set, installation identity, target-local `ModulePlan` values, and Composer installed state.

The fresh verifier never trusts only the verification envelope and never applies temporary fixed presets.

DependencySync remains independent of Kernel Artifact and Runtime implementation subsystems. Runtime boot never executes Composer synchronization.

The canonical contract is defined by:

- [docs/ssot/application-dependency-sync.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/application-dependency-sync.md)
- [docs/adr/ADR-0033-application-dependency-sync-installation-intent.md](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0033-application-dependency-sync-installation-intent.md)

## ModulePlan resolution

ModulePlan resolution is Kernel-owned runtime policy.

The canonical orchestration entrypoint is:

```text
Coretsia\Kernel\Module\ModuleResolutionOrchestrator
```

`ModuleResolutionOrchestrator` owns preset loading, effective module selection, one installed `ModuleManifest` discovery snapshot, and resolution observability.

The canonical resolution operations are:

- `resolve()` — resolves one requested target-local module plan.
- `resolveForContainerComposition()` — resolves Console container composition using one requested Console resolution and independent resolution of the remaining effective project targets against the same installed manifest and source snapshot.

For Console composition, `ModuleResolution::projectTargets()` contains the complete effective project membership, while `ModuleResolution::projectModulePlans()` contains only successfully resolved target-local module plans keyed by canonical target token.

A failed non-Console target-local resolution does not remove that target from effective project membership and does not introduce an empty or fabricated target-local module plan.

Ordinary target-local resolution and non-Console composition expose empty project membership and project module-plan projection arrays.

Target-local module diagnostics, configuration-only validation and explanation, and installed-project verification use `resolve()`, including when the selected target is Console.

Console source-host composition, artifact compilation, configuration hashing, and cache verification that require Console container graph identity use `resolveForContainerComposition()`.

The requested target's `ModulePlan` remains authoritative for its runtime module participation, configuration sources, and module-manifest artifact.

`ModulePlanResolver` is a pure Phase B coordinator. It receives an already resolved `ModuleSelection` and the installed `ModuleManifest`, then delegates graph policy to `ModuleGraphResolver`.

The resolution flow is:

```text
BootstrapConfig::preset()
    -> PresetNamespaceResolver
    -> namespace-bound FilesystemModePresetLoader
    -> ModePreset

ModePreset + BootstrapConfig::moduleOverrides() + BootstrapConfig::appTarget()
    -> ModuleSelectionFactory
    -> ModuleSelection

ModuleSelection + installed ModuleManifest
    -> ModulePlanResolver
    -> ModuleGraphResolver
    -> ModulePlan
```

`BootstrapConfig::appTarget()` determines the selected target-local preset roots, applicable application-role requirements, and target-local bootstrap module overrides. It is exported as `ModulePlan::app()` metadata.

Dependency graph traversal remains target-agnostic. Application-target selection does not introduce filesystem-derived module selection, foreign runtime graph merging, or command-owner-specific graph policy.

Preset namespace membership is determined exclusively by the requested preset name:

```text
canonical name -> Kernel package preset source
custom name    -> application preset source
```

There is no filesystem fallback between preset namespaces. Application files MUST NOT override reserved canonical preset names.

Kernel-owned loaded mode preset construction is not weaker than preset schema validation.

`Coretsia\Kernel\Module\ModePreset` is internal, but direct construction still rejects values that would be rejected by `ModePresetSchemaValidator`, including unsafe preset names, path-like descriptions, unsafe feature bundle / metadata strings or keys, excessive JSON-like depth/key/string limits, invalid target-local root maps, duplicate module ids within a source collection, and prohibited root collection overlaps.

The `required` and `modules` collections MUST be disjoint. Each target-local root list MUST be disjoint from both common root collections.

The same module MAY appear independently in multiple target-local root lists.

Module discovery is metadata-only. Runtime module discovery uses Composer installed metadata and Coretsia module metadata under:

```text
extra.coretsia
```

Runtime discovery MUST NOT scan:

```text
packages/**
package source trees
config/**
apps/*
```

Module dependency and conflict edges are read only from:

```text
extra.coretsia.requires
extra.coretsia.conflicts
```

Composer package-level `require` and `conflict` are not Coretsia runtime module graph edges unless explicitly represented in `extra.coretsia.requires` or `extra.coretsia.conflicts`.

Physical Composer installation, target-local runtime module enablement, and Console contribution availability are independent concerns.

- Physical installation makes validated installed module metadata and package classes available.
- Target-local runtime enablement is determined exclusively by the selected target's resolved `ModulePlan`.
- Console contribution availability is determined by admitted installed `extra.coretsia.consoleProviders` declarations and trusted composition data.

The optional `consoleProviders` metadata is an ordered list of declarations containing exactly `providerClass` and `availability`.

The canonical availability values are:

- `enabled` — requires owner-module enablement in at least one successfully resolved effective project target and admission under the Console owner's exclusion policy.
- `installed-project` — requires a validated installed declaration independently of runtime-module enablement or Console runtime-module exclusions.

Neither declaration kind introduces a runtime root, dependency edge, foreign configuration source, or independent physical installation retention policy.

ModulePlan output is deterministic and artifact-ready.

`ModulePlan` is an immutable artifact-ready value object and rejects contradictory module set state.

The following intersection MUST be empty:

```text
enabled ∩ excluded
```

`topologicalOrder` MUST contain every enabled module exactly once and no other modules.

`modules` MUST contain exactly one entry for every enabled module and no other modules. Every required dependency of an enabled module MUST also be enabled. No enabled module pair may violate a declared conflict.

`ModulePlan` exports only the six canonical payload fields; preset provenance, compile-host selection state, project target projections, Console contribution owners, provider provenance, and command availability do not enter the artifact.

Console contribution composition does not extend or merge target-local runtime module plans.

ModulePlan resolution itself does not write artifacts. Kernel artifact production may materialize the ModulePlan-derived `module-manifest.php` artifact through `ArtifactCompiler` and `ModuleManifestBuilder`.

`ModuleResolutionOrchestrator::resolve()` emits safe observability for the requested-target module-plan resolution:

```text
span:   kernel.modules_resolve
metric: kernel.modules_resolve_total
metric: kernel.modules_resolve_duration_ms

summary attributes/labels:
operation
outcome

operation: resolve
```

The span, metric pair, and outcome describe one requested-target `ModuleResolutionOrchestrator::resolve()` operation.

Tracer failures are observability-isolated and do not change ModulePlan resolution behavior or failure precedence.

Allowed `outcome` values are:

```text
success
preset_not_found
preset_invalid
selection_invalid
manifest_invalid
discovery_source_unsupported
conflict
required_missing
cycle
unexpected_failure
```

For the requested-target `resolve()` operation:

- `success` is emitted only after full successful `ModulePlan` resolution.
- Known `ModuleResolutionException` failures emit their mapped deterministic outcome.
- Unexpected non-`ModuleResolutionException` throwables emit `unexpected_failure` and are rethrown unchanged.

During Console container composition, `resolveForContainerComposition()` isolates only the following non-Console target-local module-resolution failures:

- `ModePresetNotFoundException`;
- `ModePresetInvalidException`;
- `InvalidModuleSelectionException`;
- `ModuleConflictException`;
- `ModuleRequiredMissingException`;
- `ModuleCycleDetectedException`.

Additional project target resolution does not emit module-resolution spans, metrics, or outcomes. The requested Console resolution outcome remains independent of the subsequent projection results and does not establish runtime readiness for any other project target.

Shared preset namespace failures, including `CanonicalPresetOverrideException`, remain fail-closed.

An isolated expected `ModuleResolutionException` emits only the existing `coretsia.kernel.modules.resolve_failed` safe warning. It MUST NOT emit an additional `kernel.modules_resolve` span, module-resolution metric pair, or outcome.

An invalid non-Console target-local module override selection rejected by Bootstrap Phase A is omitted from the successful project module-plan projection without additional module-resolution instrumentation.

Shared source, installed manifest, provider composition, unrelated Bootstrap, and unexpected failures remain fail-closed.

Observability failures MUST NOT change requested-target resolution behavior, Console contribution admission, target-local failure isolation, or failure precedence.

Diagnostics MUST NOT expose filesystem paths, raw Composer metadata, raw preset payloads, secrets, PII, stack traces, exception messages, or previous throwable messages.

Related documents:

- [docs/adr/ADR-0024-kernel-module-plan-resolution.md](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0024-kernel-module-plan-resolution.md)
- [docs/adr/ADR-0025-kernel-conflicts-exclusion-policy.md](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0025-kernel-conflicts-exclusion-policy.md)
- [docs/ssot/modules-and-manifests.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/modules-and-manifests.md)
- [docs/ssot/modes.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/modes.md)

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

## Target-local runtime and Console provider composition

Kernel runtime module selection, Console contribution admission, and application-owned container composition are separate responsibilities.

The canonical application-owned provider declaration is:

```text
<applicationRoot>/apps/providers.php
```

It declares ordered application provider class lists for canonical application targets.

The authoritative application root is supplied explicitly to the existing Kernel provider planning and graph compilation path. The selected application target is obtained from the same resolved `ModuleResolution` and its `ModulePlan::app()` value.

The canonical provider plan combines:

```text
selected-target native runtime module providers
admitted Console contribution providers (Console only)
selected-target application providers
```

The ordered provider tiers are:

1. Native runtime module providers in the selected `ModulePlan` topological order and each module's declared provider order.
2. Admitted Console contribution providers in canonical owner-module order and declaration order. Both `enabled` and `installed-project` declarations participate in this same tier.
3. Selected-target application providers in their exact declared order.

`ContainerProviderPlan` contains ordered entries with exactly:

```text
moduleId
providerClass
moduleOrder
providerOrder
kind
enabledTargets
```

Entries retain canonical class identities and normalized scalar origin data, never provider instances.

The canonical origin kinds are `native`, `contribution`, `project-contribution`, and `application`.

Module-owned entries retain their canonical owner module ID. Application-owned entries have `moduleId: null` and form the terminal provider group.

For Console module-owned entries, `enabledTargets` identifies actual owner-module enablement in successfully resolved effective project target plans. An installed-project contribution MAY have an empty `enabledTargets` list.

Non-Console module-owned entries retain only the selected target as their enabled target. Application-owned entries identify their actual application-provider composition target.

Provider class duplicates are rejected case-insensitively across the complete ordered provider plan. Provider planning does not instantiate providers.

Production graph compilation instantiates each provider only at its ordered definition-collection step. Source-host composition instantiates the admitted providers in plan order and captures their registration evidence through the canonical source registration batch.

Kernel captures actual command registration provenance before canonical tag duplicate collapse and supplies Console with the protected contracts-owned `CommandAvailabilityContextInterface`.

Console contribution providers use canonical declarative service definitions and do not activate foreign runtime modules, import foreign runtime provider graphs, or extend the selected target's configuration sources.

Native runtime, admitted Console contribution, and selected application provider definitions participate in the existing canonical container graph. Their composition does not introduce another provider registry, container, command catalog, artifact, or execution lifecycle.

The same canonical composition policy is used by Kernel source operations hosting and production graph compilation for artifact preparation, configuration hashing, and cache verification.

Non-Console composition remains target-local and excludes the Console contribution tier and Console command availability context.

Application-owned providers are not runtime modules. They MUST NOT participate in:

- `ModuleManifest`;
- `ModulePlan`;
- preset roots;
- `moduleOverrides`;
- runtime module dependency closure;
- release installation catalogs;
- managed Composer requirement calculation.

Composer autoloading makes application provider classes available, but does not independently discover, admit, or register them.

DependencySync remains independent of Console contribution and application provider composition. It uses configuration-driven effective project membership, target-local presets and module overrides, canonical module dependency closure, and the release installation catalog.

It MUST NOT load or instantiate `apps/providers.php` providers or Console contribution providers. Console contribution declarations do not participate in release installation catalog metadata or approved installation-plan identity.

Changing Console contribution declarations, command registration, or application provider composition does not independently require managed Coretsia Composer requirement mutation.

The canonical declaration shape, class admission, provider ordering, and application contribution policies are owned by:

- [Canonical Runtime Container Definitions SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/runtime-container-definitions.md)
- [ADR-0030: Canonical Runtime Container Definitions](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0030-canonical-runtime-container-definitions.md)

Artifact-only runtime boot consumes the already compiled container graph. It MUST NOT read `apps/providers.php`, rediscover providers, or execute source providers as a runtime fallback.

## ModulePlan diagnostics

ModulePlan resolution failures use deterministic Kernel-owned exceptions.

Canonical error codes include:

```text
CORETSIA_MODE_PRESET_NOT_FOUND
CORETSIA_MODE_PRESET_INVALID
CORETSIA_MODULE_MANIFEST_INVALID
CORETSIA_MODULE_DISCOVERY_SOURCE_UNSUPPORTED
CORETSIA_MODULE_CYCLE_DETECTED
CORETSIA_MODULE_CONFLICT
CORETSIA_MODULE_REQUIRED_MISSING
CORETSIA_MODULE_SELECTION_INVALID
```

Diagnostics expose only stable reason tokens and safe deterministic context.

Diagnostics MUST NOT expose paths, raw Composer metadata, raw preset payloads, secrets, PII, stack traces, or previous throwable messages.

## Runtime driver resolution

`core/kernel` owns the canonical runtime-driver vocabulary, the Kernel-owned selector, explicit contribution composition, and runtime-driver conflict matrix.

The public runtime-driver API is:

```text
Coretsia\Kernel\Runtime\Driver\HttpDriver
Coretsia\Kernel\Runtime\Driver\BackgroundDriver
Coretsia\Kernel\Runtime\Driver\RuntimeDriverContributions
Coretsia\Kernel\Runtime\Driver\RuntimeDrivers
Coretsia\Kernel\Runtime\Driver\RuntimeDriverResolver
Coretsia\Kernel\Runtime\Exception\RuntimeDriverConflictException
Coretsia\Kernel\Runtime\Exception\RuntimeDriverInvalidConfigException
```

The public runtime-driver resolution boundary is:

```php
RuntimeDriverResolver::resolve(
    ConfigRepositoryInterface $config,
    RuntimeDriverContributions $contributions,
): RuntimeDrivers
```

Kernel-owned runtime-driver input is:

```text
kernel.runtime.http_driver
```

Allowed Kernel-selected values are:

```text
http.classic
http.frankenphp
http.swoole
http.roadrunner
```

`http.worker` is intentionally owner-contributed rather than selectable through `kernel.runtime.http_driver`.

Owner packages map their own runtime inputs to explicit `RuntimeDriverContributions` before calling `RuntimeDriverResolver`.

An owner with no contribution passes:

```php
RuntimeDriverContributions::fromDrivers(
    httpDrivers: [],
    backgroundDrivers: [],
)
```

`RuntimeDriverContributions` contains selected canonical drivers only. It does not carry package/module requirements or executable readiness.

Package-specific runtime input mapping remains the responsibility of the contributing owner. Kernel receives only canonical `RuntimeDriverContributions` and does not read, validate, or infer another package's configuration or prerequisites.

The composition rules are:

| Kernel HTTP driver | owner contribution | result                                |
|--------------------|--------------------|---------------------------------------|
| `http.classic`     | none               | `http.classic`                        |
| `http.classic`     | `bg.worker_queue`  | `http.classic` + `bg.worker_queue`    |
| `http.classic`     | `http.worker`      | `http.worker`                         |
| `http.frankenphp`  | `bg.worker_queue`  | `http.frankenphp` + `bg.worker_queue` |
| `http.swoole`      | `bg.worker_queue`  | `http.swoole` + `bg.worker_queue`     |
| `http.roadrunner`  | `bg.worker_queue`  | `http.roadrunner` + `bg.worker_queue` |
| `http.frankenphp`  | `http.worker`      | conflict                              |
| `http.swoole`      | `http.worker`      | conflict                              |
| `http.roadrunner`  | `http.worker`      | conflict                              |

A successful `RuntimeDriverResolver` call means the matrix is coherent. It does not mean the selected runtime implementation is executable.

```text
matrix-valid != adapter-executable
```

Package/module prerequisites, adapter availability, transport readiness, and executable readiness belong to the package/adapter that implements the selected runtime mode.

In particular:

```text
http.worker does not imply platform.http inside Kernel
```

Kernel runtime-driver failures are deterministic and safe:

```text
CORETSIA_RUNTIME_DRIVER_MATRIX_CONFLICT
CORETSIA_RUNTIME_DRIVER_MATRIX_INVALID_CONFIG
```

The current Kernel invalid-config reasons are only:

```text
config-key-missing
config-key-invalid
```

The canonical source is:

[docs/ssot/runtime-drivers.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/runtime-drivers.md)

The architecture overview is:

[docs/architecture/runtime-driver-resolution.md](https://github.com/coretsia/monorepo/blob/main/docs/architecture/runtime-driver-resolution.md)

## KernelRuntime SPI

The external runtime SPI is owned by `core/contracts`:

```text
Coretsia\Contracts\Runtime\KernelRuntimeInterface
```

The concrete implementation is owned by `core/kernel`:

```text
Coretsia\Kernel\Runtime\KernelRuntime
```

`Coretsia\Kernel\Runtime\KernelRuntime` is the `core/kernel` implementation bound to the contracts port by DI.

Platform, worker, scheduler, queue, and custom runtime adapters MUST depend on:

```text
Coretsia\Contracts\Runtime\KernelRuntimeInterface
```

Adapters MUST NOT typehint, construct, or directly depend on:

```text
Coretsia\Kernel\Runtime\KernelRuntime
```

The high-level lifecycle API is:

```text
runUnitOfWork(string $type, callable $body, array $attributes = []): mixed
```

`runUnitOfWork()` returns the external body return value.

It MUST NOT return the exported UnitOfWork result array.

Low-level adapters that need exported context/result payloads MAY use:

```text
beginUnitOfWork(string $type, array $attributes = []): UnitOfWorkHandle
afterUnitOfWork(UnitOfWorkHandle $handle, string $outcome, ?Throwable $error = null, array $extensions = []): array
```

`beginUnitOfWork()` returns an opaque lifecycle handle.

Low-level adapters MAY read the normalized exported context array through:

```text
UnitOfWorkHandle::context()
```

Low-level adapters MUST execute their external body only after successful `beginUnitOfWork()`.

If `beginUnitOfWork()` throws, no open lifecycle handle has been handed to the adapter.

For a failed `beginUnitOfWork()` attempt, the adapter MUST NOT call `afterUnitOfWork()`.

This includes failures raised while invoking before-uow hooks.

Low-level adapters that need the exported result array MUST pass the exact returned handle to `afterUnitOfWork()`.

Low-level lifecycle methods are a sharp-edge adapter API.

Adapters SHOULD prefer `runUnitOfWork()` whenever the external runtime body can be delegated to KernelRuntime.

If `beginUnitOfWork()` returns successfully, the adapter owns completion responsibility and MUST attempt exactly one matching `afterUnitOfWork()` call with the exact returned handle.

Low-level adapters MUST structure external body execution with a `finally`-equivalent completion path so that `afterUnitOfWork()` is attempted on both success and failure paths.

A low-level adapter MUST NOT start another UnitOfWork on the same runtime boundary before the previous successful `beginUnitOfWork()` has been completed with `afterUnitOfWork()`.

The canonical `KernelRuntime` enforces this contract.

For one `KernelRuntime` instance, at most one UnitOfWork may be active.

While the runtime boundary is active, another `runUnitOfWork()` or `beginUnitOfWork()` attempt is rejected before a second UnitOfWork is created.

The canonical Kernel rejection reason is:

```text
kernel-runtime-uow-already-active
```

A matching exact `afterUnitOfWork()` completion attempt returns the runtime boundary to idle after required reset cleanup, even when completion surfaces a lifecycle failure.

## KernelRuntime lifecycle

The canonical high-level lifecycle is:

```text
reserve KernelRuntime UnitOfWork boundary
↓
begin UnitOfWork
↓
write base context keys through ContextWriterInterface
↓
invoke before-uow hooks
↓
run external runtime body
↓
build UnitOfWork result
↓
invoke after-uow hooks
↓
ResetOrchestrator.resetAll()
↓
release KernelRuntime UnitOfWork boundary
↓
surface result or primary failure
```

The boundary cleanup policy is:

```text
failed start before reset responsibility
→ no reset
→ release boundary

failure after reset responsibility
→ reset attempt
→ release boundary
→ surface selected primary failure
```

This linear sequence describes executions whose before-uow hooks complete successfully.

If a before-uow hook throws after base context keys have been written, the UnitOfWork has crossed the reset-responsibility boundary but has not entered after-phase handling.

In that case `KernelRuntime` MUST:

- skip external runtime body execution;
- skip `UnitOfWorkResult` construction;
- skip after-uow hook invocation;
- invoke `ResetOrchestrator::resetAll()` exactly once;
- surface the before-uow hook failure as the primary failure, unless a stricter documented failure-precedence rule explicitly says otherwise.

The conceptual shorthand is:

```text
begin → hooks → external runtime → after → reset
```

`KernelRuntime` consumes the mandatory contracts-level `Coretsia\Contracts\Context\ContextWriterInterface` through the effective Foundation-owned shared binding, without resolving or downcasting to concrete `ContextStore`. It writes these Kernel-owned base context keys in the listed order before the external runtime body is executed:

```text
Coretsia\Contracts\Context\ContextKeys::CORRELATION_ID
Coretsia\Contracts\Context\ContextKeys::UOW_ID
Coretsia\Contracts\Context\ContextKeys::UOW_TYPE
```

Foundation owns context storage and structural write validation. Kernel MUST NOT own a separate store, read through the writer, or perform context clearing or reset through the writer. `ResetOrchestrator::resetAll()` remains the canonical reset boundary.

Reset responsibility starts only after the base context keys have been written successfully.

If UnitOfWork context creation or base context key writing fails before that boundary, `KernelRuntime` MUST surface the primary failure without invoking reset orchestration.

A before-uow hook failure happens after the reset-responsibility boundary and therefore MUST NOT skip reset.

However, a before-uow hook failure happens before after-phase eligibility. It MUST NOT cause after-uow hooks to run.

Before hooks receive the normalized exported UnitOfWork context array.

After hooks receive the normalized exported UnitOfWork context array and normalized exported UnitOfWork result array.

No `UnitOfWorkContext`, `UnitOfWorkResult`, `ErrorDescriptor`, `Throwable`, transport object, service object, closure, or resource may cross the hook/export boundary.

## Hook discovery

Kernel lifecycle hooks are discovered through Kernel-owned reserved tags.

The canonical code-level identifiers for these Coretsia-reserved DI tags are:

```text
Coretsia\Foundation\Tag\ReservedTags::KERNEL_HOOK_BEFORE_UOW
Coretsia\Foundation\Tag\ReservedTags::KERNEL_HOOK_AFTER_UOW
```

Their values are:

```text
kernel.hook.before_uow
kernel.hook.after_uow
```

Runtime package source MUST use `ReservedTags::*` for Coretsia-reserved DI tag identifiers.

Hook services are resolved by `HookInvoker` from Foundation `TagRegistry` entries.

`HookInvoker` preserves the exact order returned by `TagRegistry::all()`.

It MUST NOT re-sort hooks.

It MUST NOT dedupe hooks.

It MUST NOT apply custom priority rules.

Hook invocation is sequential and fail-fast.

The first hook service resolution failure, interface mismatch, or exception thrown by a valid hook stops the remaining hooks in the same phase.

`HookInvoker` wraps only service-resolution failures and interface mismatches in safe `KernelRuntimeException` diagnostics.

Exceptions thrown by valid hook implementations propagate unchanged to `KernelRuntime`.

`HookInvoker` does not execute reset orchestration and does not aggregate hook failures.

Once the reset-responsibility boundary has been crossed, `KernelRuntime` ensures that `ResetOrchestrator::resetAll()` is invoked exactly once even when a before or after hook fails.

Hook service ids are resolved through PSR-11 container lookup.

A before hook must implement:

```text
Coretsia\Contracts\Runtime\Hook\BeforeUowHookInterface
```

An after hook must implement:

```text
Coretsia\Contracts\Runtime\Hook\AfterUowHookInterface
```

## Configuration

The package owns the `kernel` configuration root.

Defaults live in:

```text
config/kernel.php
```

The defaults file MUST return the subtree only and MUST NOT repeat the root key.

Valid shape:

```php
return [
    'config' => [
        'forbidden_top_level_roots' => [
            'coretsia',
            '_internal',
        ],
    ],
    'boot' => [
        'default_env' => 'local',
        'default_preset' => 'micro',
        'default_debug' => false,
        'default_artifacts_cache_dir' => 'var/cache',
    ],
    'runtime' => [
        'http_driver' => 'http.classic',
    ],
    'env' => [
        'source_policy' => [
            'default_local' => 'strict_dotenv',
            'default_production' => 'allow_system',
        ],
        'dotenv' => [
            'files' => [
                '.env',
                '.env.local',
                '.env.<env>',
                '.env.<env>.local',
            ],
        ],
    ],
    'modules' => [
        'discovery' => [
            'source' => 'composer',
            'allowed_sources' => [
                'composer',
            ],
        ],
    ],
    'modes' => [
        'schema_version' => 1,
        'defaults_path' => 'resources/modes',
        'overrides_path' => 'config/modes',
    ],
    'fingerprint' => [
        'application_ignore_prefixes' => [
            'var/maintenance',
        ],
    ],
    'uow' => [
        'attributes' => [
            'max_depth' => 10,
            'max_keys' => 200,
        ],
    ],
];
```

Invalid shape:

```php
return [
    'kernel' => [
        'uow' => [
            'attributes' => [],
        ],
    ],
];
```

Package fallback values are declared under `kernel.*`.

Bootstrap Phase A resolves its values before artifact path lookup.

Runtime and ConfigKernel Phase B consumers read the merged global configuration under `kernel.*`, but artifact path consumers use the already resolved `BootstrapConfig::artifactsCacheDir()`.

Canonical Kernel config keys:

| key                                              | default                                                    |
|--------------------------------------------------|------------------------------------------------------------|
| `kernel.boot.default_env`                        | `"local"`                                                  |
| `kernel.boot.default_preset`                     | `"micro"`                                                  |
| `kernel.boot.default_debug`                      | `false`                                                    |
| `kernel.boot.default_artifacts_cache_dir`        | `"var/cache"`                                              |
| `kernel.runtime.http_driver`                     | `"http.classic"`                                           |
| `kernel.env.source_policy.default_local`         | `"strict_dotenv"`                                          |
| `kernel.env.source_policy.default_production`    | `"allow_system"`                                           |
| `kernel.env.dotenv.files`                        | `[".env", ".env.local", ".env.<env>", ".env.<env>.local"]` |
| `kernel.modules.discovery.source`                | `"composer"`                                               |
| `kernel.modules.discovery.allowed_sources`       | `["composer"]`                                             |
| `kernel.modes.schema_version`                    | `1`                                                        |
| `kernel.modes.defaults_path`                     | `"resources/modes"`                                        |
| `kernel.modes.overrides_path`                    | `"config/modes"`                                           |
| `kernel.config.forbidden_top_level_roots`        | `["coretsia", "_internal"]`                                |
| `kernel.fingerprint.application_ignore_prefixes` | `["var/maintenance"]`                                      |
| `kernel.uow.attributes.max_depth`                | `10`                                                       |
| `kernel.uow.attributes.max_keys`                 | `200`                                                      |

`kernel.boot.default_artifacts_cache_dir` is the package fallback for the Bootstrap Phase A artifact cache directory.

The default is:

```text
var/cache
```

Applications may override it in bootstrap-only:

```text
config/app.php
```

using:

```php
return [
    'artifactsCacheDir' => 'var/artifacts_cache',
];
```

Entrypoints may provide the highest-precedence explicit value through:

```text
BootstrapInput::artifactsCacheDir()
```

The resolved value is exposed through:

```text
BootstrapConfig::artifactsCacheDir()
```

The Kernel artifact root uses:

```text
<applicationRoot>/<artifactsCacheDir>/<appTarget>
```

Generation artifact files use:

```text
<applicationRoot>/<artifactsCacheDir>/<appTarget>/generations/<generation-id>/<artifact-basename>
```

The configured `<artifactsCacheDir>` must be a portable, bounded, `applicationRoot`-relative dedicated generated-output directory.

Absolute paths, traversal, source/config roots, public roots, dependency roots, repository roots, Windows-invalid components, and unsafe path segments are rejected.

ConfigKernel Phase B merged config and compiled `config@1` are not artifact location resolution sources.

`RuntimeDriverResolver` reads only Kernel-owned runtime-driver config keys from the config repository.

The Kernel-owned runtime-driver config key is:

```text
kernel.runtime.http_driver
```

The resolver receives owner-selected runtime drivers through explicit:

```text
RuntimeDriverContributions
```

The resolver does not read owner-package configuration. Each contributing owner is responsible for producing its own `RuntimeDriverContributions` from validated inputs.

`kernel.modules.discovery.source` is shape-validated by config rules, but supported-source membership is enforced by `ModuleResolutionOrchestrator` against `kernel.modules.discovery.allowed_sources` before preset loading or Composer manifest discovery.

`kernel.modes.defaults_path` is package-relative.

`kernel.modes.overrides_path` is application-root-relative.

Both mode paths MUST be relative safe paths.

`kernel.config.forbidden_top_level_roots` configures the global forbidden top-level config roots used when wiring `ConfigNamespaceGuard`.

The default forbidden roots are:

```text
coretsia
_internal
```

`kernel` and `foundation` MUST NOT be listed as forbidden top-level roots because applications must be able to configure those roots.

Kernel does not own generic json-like configuration.

The following config keys are not Kernel-owned:

```text
kernel.json_like.*
foundation.json_like.*
foundation.serialization.json_like.*
```

Baseline json-like runtime value policy is owned by Foundation and is not configurable by Kernel.

Both values MUST be integers greater than zero.

Kernel does not define outcome-mapping configuration.

Outcome mapping is canonical policy, not runtime configuration.

## Config files

Package default config files use root-specific files:

```text
config/<root>.php
```

Package default config files MUST return the subtree for `<root>`.

Owning runtime modules declare the logical package-relative file through:

```text
extra.coretsia.defaultsConfigPath = config/<root>.php
```

`ConfigSourceLocationBuilder` combines that declaration with the exact physical package root resolved by `ComposerPackageInstallPathResolver`; the physical `filesystemPath` remains compile-host source-reading data and is not module identity.

Package defaults MUST NOT use:

```text
config/roots.php
```

Application-root/app-target config files may use both aggregate and split styles:

```text
config/roots.php
config/<root>.php
config/environments/<appEnv>/roots.php
config/environments/<appEnv>/<root>.php
apps/<appTarget>/config/roots.php
apps/<appTarget>/config/<root>.php
apps/<appTarget>/config/environments/<appEnv>/roots.php
apps/<appTarget>/config/environments/<appEnv>/<root>.php
```

`roots.php` returns a global root map.

`<root>.php` returns only the subtree for `<root>`.

Root-specific files override aggregate `roots.php` files at the same layer.

Config rules are declarative data files:

```text
config/rules.php
```

Rules files MUST return plain arrays and MUST NOT contain closures, objects, resources, or executable validation callbacks.

## Config directives

Config directives are normalized per file before merge and applied during merge.

Supported directives are:

```text
@append
@prepend
@remove
@merge
@replace
```

Directive namespace is reserved.

Any unsupported `@*` key fails as a reserved namespace violation.

If a map level contains a directive key, that level must contain exactly one directive key and no normal config keys.

Directive examples are documented in:

[docs/ssot/config-directives.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/config-directives.md)

The canonical merge order is documented in:

- [docs/ssot/config-merge-order.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/config-merge-order.md)
- [docs/ssot/config-precedence-matrix.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/config-precedence-matrix.md)

## Config explain

Config explain is a safe Kernel baseline facility.

It may expose:

```text
normalized relative source ids
config dot paths
directive names
source type
source precedence/order
validated/unvalidated root status
safe hash/length metadata when produced upstream
```

It MUST NOT expose:

```text
raw config values
raw env values
secrets
tokens
DSNs
cookies
headers
raw SQL
payloads
stack traces
previous throwable messages
absolute local paths
```

User-owned roots without loaded rulesets are marked as:

```text
user_owned
unvalidated
```

## UnitOfWork types

The canonical UnitOfWork type values are:

```text
http
cli
queue
scheduler
```

The implementation is:

```text
Coretsia\Kernel\Runtime\UnitOfWorkType
```

The class is intentionally enum-like instead of a native PHP enum because exported UnitOfWork shapes carry plain strings and no object instance may cross Kernel hook/export boundaries.

The tokens are stable lowercase ASCII values and MUST be compared byte-for-byte.

## Outcomes

The canonical UnitOfWork outcome values are:

```text
success
handled_error
fatal_error
```

The implementation is:

```text
Coretsia\Kernel\Runtime\Outcome
```

The class is intentionally enum-like instead of a native PHP enum because exported UnitOfWork shapes carry plain strings and no object instance may cross Kernel hook/export boundaries.

The tokens are stable lowercase ASCII values and MUST be compared byte-for-byte.

HTTP and CLI outcome mapping is governed by:

[docs/ssot/uow-outcome-policy.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/uow-outcome-policy.md)

## UnitOfWorkContext

`Coretsia\Kernel\Runtime\UnitOfWorkContext` is the canonical Kernel runtime shape for the beginning of a UnitOfWork.

Canonical internal fields:

```text
uowId
type
startedAtToken
correlationId
attributes
```

`startedAtToken` is Kernel-internal lifecycle timing state.

It MUST NOT be exported in:

```text
UnitOfWorkContext::toArray()
UnitOfWorkHandle::context()
before-uow hook payloads
after-uow hook context payloads
UnitOfWorkResult::toArray()
logs
metrics
traces
diagnostics
generated artifacts
persistence payloads
```

`KernelRuntime` maintains separate runtime lifecycle state and timing/export channels:

```text
UnitOfWorkLifecycleGate
  -> per-KernelRuntime single-active-UoW state

UnitOfWorkContext::toArray()
  -> normalized exported context
  -> UnitOfWorkHandle::context()

WeakMap<UnitOfWorkHandle, int>
  -> exact open low-level handle registry
  -> one-shot completion/consumption state
  -> private startedAtToken storage
  -> duration calculation during afterUnitOfWork()
```

The `WeakMap` is keyed by the exact handle object identity.

The `WeakMap` is not the runtime-wide exclusivity gate.

`afterUnitOfWork()` retrieves the private timing token from that map. It does not read timing state from `UnitOfWorkHandle::context()`.

The exported context shape is:

```text
attributes
correlationId
type
uowId
```

`attributes` MUST be a json-like map.

The baseline json-like runtime value model is owned by:

[docs/ssot/json-like-runtime-values.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/json-like-runtime-values.md)

The baseline normalizer is:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizer
```

Kernel owns the UoW-specific `attributes` root map policy.

A non-empty root list MUST NOT be used as `attributes`.

`attributes` are normalized by the Kernel-owned internal wrapper:

```text
Coretsia\Kernel\Runtime\Internal\JsonLikeShapeNormalizer::normalizeContextAttributes()
```

The wrapper delegates baseline recursive normalization to Foundation and preserves Kernel-owned policy:

```text
attributes root map policy
unsafe metadata key policy
attributes max_depth
attributes max_keys
UoW context exception mapping
```

Validation failures MUST use:

```text
Coretsia\Kernel\Runtime\Exception\UnitOfWorkContextInvalidException
CORETSIA_UOW_CONTEXT_INVALID
```

## UnitOfWorkResult

`Coretsia\Kernel\Runtime\UnitOfWorkResult` is the canonical Kernel runtime shape for the completion of a UnitOfWork.

Canonical fields:

```text
uowId
type
correlationId
durationMs
outcome
error
extensions
```

`error` is optional.

The exported result shape with no error is:

```text
correlationId
durationMs
extensions
outcome
type
uowId
```

The exported result shape with error is:

```text
correlationId
durationMs
error
extensions
outcome
type
uowId
```

`durationMs` is the only exported timing field.

It MUST be:

```text
int
>= 0
```

`durationMs` MUST be measured by Kernel runtime from private lifecycle timing state using the canonical monotonic timing source:

```text
Coretsia\Foundation\Time\Stopwatch
```

`UnitOfWorkResult` MUST NOT export Stopwatch tokens.

The following fields are not valid `UnitOfWorkResult` fields:

```text
startedAt
startedAtToken
finishedAt
```

Consumers MUST NOT calculate duration from exported start or finish timing fields. Such exported fields MUST NOT exist.

`extensions` MUST be a json-like map.

The baseline json-like runtime value model is owned by:

```text
docs/ssot/json-like-runtime-values.md
```

The baseline normalizer is:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizer
```

Kernel owns the UoW-specific `extensions` root map policy.

A non-empty root list MUST NOT be used as `extensions`.

`extensions` are normalized by the Kernel-owned internal wrapper:

```text
Coretsia\Kernel\Runtime\Internal\JsonLikeShapeNormalizer::normalizeResultExtensions()
```

The wrapper delegates baseline recursive normalization to Foundation and preserves Kernel-owned policy:

```text
extensions root map policy
unsafe metadata key policy
UoW result exception mapping
```

Validation failures MUST use:

```text
Coretsia\Kernel\Runtime\Exception\UnitOfWorkResultInvalidException
CORETSIA_UOW_RESULT_INVALID
```

## ErrorDescriptor boundary

`UnitOfWorkResult.error` MAY be represented internally as:

```text
Coretsia\Contracts\Observability\Errors\ErrorDescriptor
```

Before crossing any Kernel hook/export boundary, the error MUST be normalized to a json-like exported error map.

The exported error map is normalized by:

```text
Coretsia\Kernel\Runtime\Internal\JsonLikeShapeNormalizer::normalizeExportedErrorMap()
```

The wrapper delegates baseline recursive normalization to:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizer
```

Kernel owns the exported `error` map policy, including the non-empty root map requirement and UoW result exception mapping.

No `ErrorDescriptor` object instance MAY cross the hook/export boundary.

No Throwable object MAY cross the hook/export boundary.

Invalid exported error maps MUST fail with:

```text
CORETSIA_UOW_RESULT_INVALID
```

## Json-like shape normalization

Kernel centralizes UoW-specific json-like shape policy in:

```text
Coretsia\Kernel\Runtime\Internal\JsonLikeShapeNormalizer
```

This class is internal and is not public API.

It is not a DI service.

It is not a transport extension point.

It MUST remain excluded from the public Kernel API.

It provides:

```text
normalizeContextAttributes(array $attributes, int $maxDepth, int $maxKeys): array
normalizeResultExtensions(array $extensions): array
normalizeExportedErrorMap(array $error): array
```

Baseline json-like value validation and recursive deterministic normalization are owned by Foundation:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizer
```

Baseline failures are represented by:

```text
Coretsia\Foundation\Serialization\Exception\JsonLikeNormalizationException
```

`JsonLikeShapeNormalizer` MUST delegate baseline recursive normalization to Foundation.

`JsonLikeShapeNormalizer` owns only UoW-specific policy:

- root map validation for `attributes`;
- root map validation for `extensions`;
- non-empty root map validation for exported `error`;
- context `max_depth`;
- context `max_keys`;
- deterministic unsafe-key rejection for known unsafe metadata keys;
- safe string and safe single-line string checks;
- UoW-specific exception reason mapping;
- UoW-safe diagnostics without raw values.

`JsonLikeShapeNormalizer` MUST NOT duplicate the baseline recursive json-like walker.

Foundation owns:

- scalar acceptance;
- float, `NAN`, `INF`, and `-INF` rejection;
- object, closure, resource, and unsupported type rejection;
- string-keyed maps only;
- list order preservation;
- recursive map sorting by byte-order `strcmp`;
- baseline safe path diagnostics.

## Hook and export boundary

Kernel hooks and low-level adapters receive exported array shapes, not shape objects.

Before hooks receive context data as:

```text
UnitOfWorkContext -> normalized array $context
```

After hooks receive context/result data as:

```text
UnitOfWorkContext -> normalized array $context
UnitOfWorkResult -> normalized array $result
```

The contracts hook signatures are:

```text
BeforeUowHookInterface::beforeUow(array $context): void
AfterUowHookInterface::afterUow(array $context, array $result): void
```

Nested `attributes`, `extensions`, and exported `error` maps MUST be baseline-normalized through `JsonLikeShapeNormalizer`, which delegates recursive normalization to Foundation.

No object instance MAY cross the hook/export boundary.

Forbidden boundary values include:

- `UnitOfWorkContext` object;
- `UnitOfWorkResult` object;
- `ErrorDescriptor` object;
- Throwable object;
- request object;
- response object;
- PSR-7 object;
- CLI command object;
- queue message object;
- service instance;
- closure;
- resource.

## Reset lifecycle boundary

Foundation owns reset discovery and reset orchestration mechanics.

The canonical Foundation reset executor is:

```text
Coretsia\Foundation\Runtime\Reset\ResetOrchestrator
```

Kernel runtime code consumes reset only through:

```text
ResetOrchestrator::resetAll()
```

`core/kernel` MUST NOT enumerate reset-tagged services directly.

`core/kernel` MUST NOT call `ResetInterface::reset()` directly on discovered services.

`core/kernel` MUST NOT define `KERNEL_RESET` constants.

The reset discovery tag is owned by `core/foundation`.

For a UnitOfWork that enters after-phase handling, the canonical reset position is:

```text
after-uow hooks → ResetOrchestrator.resetAll()
```

For every UnitOfWork lifecycle that reaches reset responsibility, `KernelRuntime` MUST call `ResetOrchestrator::resetAll()` exactly once.

The `KernelRuntime` UnitOfWork boundary remains reserved through the required reset attempt.

A reset failure MUST NOT leave the `KernelRuntime` boundary permanently active.

If an earlier primary failure exists and reset also fails, the earlier primary failure remains surfaced.

The earlier primary throwable is surfaced unchanged.

A later reset failure does not replace, wrap, or mutate it.

If body execution fails and after-phase handling also fails, the body failure remains primary.

If body execution succeeds and after-phase handling fails, the after-phase failure becomes primary.

`KernelRuntime` does not aggregate secondary lifecycle or reset failures into the surfaced throwable.

If no earlier primary failure exists and reset fails, `KernelRuntime` surfaces a safe `KernelRuntimeException` with reason:

```text
kernel-runtime-reset-failed
```

## No PSR-7/15 runtime boundary

Kernel runtime APIs are format-neutral.

`core/kernel` MUST NOT expose or require:

```text
Psr\Http\Message\*
Psr\Http\Server\*
```

Kernel runtime code MUST NOT depend on platform HTTP request/response objects, PSR-7 request/response objects, PSR-15 middleware/handler objects, CLI command objects, queue vendor messages, scheduler vendor contexts, or integration package objects.

PSR logger and PSR container usage are allowed implementation dependencies:

```text
Psr\Container\ContainerInterface
Psr\Log\LoggerInterface
```

The PSR-7/15 ban is specific to transport APIs, not every `Psr\*` namespace.

## Observability

`KernelRuntime` emits safe lifecycle summary observability through injected ports.

The concrete exporters/backends remain out of scope for `core/kernel`.

KernelRuntime receives these observability dependencies through DI:

```text
Psr\Log\LoggerInterface
Coretsia\Contracts\Observability\Tracing\TracerPortInterface
Coretsia\Contracts\Observability\Metrics\MeterPortInterface
```

The canonical span name is:

```text
kernel.uow
```

The canonical metrics are:

```text
kernel.uow_total
kernel.uow_duration_ms
```

The lifecycle summary log message is:

```text
kernel.uow
```

Allowed labels/attributes for span and metrics are:

```text
operation
outcome
```

`operation` is the normalized UnitOfWork type.

For an HTTP UnitOfWork:

```text
operation = http
```

`outcome` is the normalized UnitOfWork outcome token.

The lifecycle summary log context contains only:

```text
duration_ms
operation
outcome
```

Lifecycle summary observability MUST NOT include:

- raw `uowId`;
- raw `correlationId`;
- raw context arrays;
- raw hook payloads;
- raw transport payloads;
- raw Throwable messages;
- stack traces;
- tokens;
- cookies;
- headers;
- raw SQL;
- local absolute paths.

Observability port failures MUST NOT replace primary KernelRuntime lifecycle failures.

## Errors

This package defines Kernel UnitOfWork validation exceptions:

- `Coretsia\Kernel\Runtime\Exception\UnitOfWorkContextInvalidException`
  - canonical error code: `CORETSIA_UOW_CONTEXT_INVALID`
- `Coretsia\Kernel\Runtime\Exception\UnitOfWorkResultInvalidException`
  - canonical error code: `CORETSIA_UOW_RESULT_INVALID`

Baseline json-like failures from:

```text
Coretsia\Foundation\Serialization\Exception\JsonLikeNormalizationException
```

are mapped locally by:

```text
Coretsia\Kernel\Runtime\Internal\JsonLikeShapeNormalizer
```

to UoW-specific validation exceptions and reason tokens.

Exception messages MUST be deterministic and safe.

Exception messages MAY include only:

```text
safe path-to-value
stable reason code
safe type name
```

Exception messages MUST NOT include:

- rejected raw values;
- payloads;
- secrets;
- raw SQL;
- authorization data;
- cookies;
- tokens;
- session ids;
- stack traces;
- PII;
- absolute local paths;
- environment-specific data.

Higher-level error reporting, rendering, and transport mapping are owned by higher layers.

## Security / Redaction

`core/kernel` MUST NOT leak sensitive runtime data through UnitOfWork shapes.

Forbidden in `UnitOfWorkContext.attributes` and `UnitOfWorkResult.extensions`:

- authorization headers;
- cookies;
- session ids;
- tokens;
- passwords;
- credentials;
- private keys;
- raw headers;
- raw request payloads;
- raw response payloads;
- raw queue messages;
- raw SQL;
- stack traces;
- raw Throwable objects;
- PII;
- private customer data;
- direct user identifiers;
- absolute local paths;
- environment-specific bytes.

Allowed safe metadata includes:

```text
safe ids
stable enums
counts
lengths
hashes
bounded safe status/category tokens
```

Runtime owners MUST prefer omission over unsafe emission.

The Kernel internal json-like shape wrapper includes deterministic unsafe-key guards for known unsafe metadata keys.

This guard is Kernel-owned UoW-specific policy.

It is not a PII detector.

It is a deterministic denylist for obvious policy-key names.

Foundation `JsonLikeNormalizer` does not own the unsafe metadata key denylist.

## Public API

Package-local public API evidence is maintained in:

```text
PUBLIC_API.md
```

That file is the source used by the Kernel public API gate.

Bootstrap Phase A public API symbols are:

```text
Coretsia\Kernel\Boot\AppTarget
Coretsia\Kernel\Boot\BootstrapConfig
Coretsia\Kernel\Boot\BootstrapEnvSourcePolicy
Coretsia\Kernel\Boot\BootstrapInput
Coretsia\Kernel\Boot\Exception\BootstrapException
```

Kernel source-operations-host public API symbols are:

```text
Coretsia\Kernel\Ops\KernelOpsHostBooter
Coretsia\Kernel\Ops\KernelOpsHostInput
```

Kernel operation invocation itself is exposed through the contracts-owned port:

```text
Coretsia\Contracts\Kernel\Ops\KernelOpsInterface
```

`KernelOpsHostBooter` constructs the dedicated source-operations host without requiring generated runtime artifacts. `KernelOpsHostInput` carries the application root used by that host.

The public entrypoints are:

```php
boot(
    KernelOpsHostInput $input,
): ContainerInterface

bootForTarget(
    KernelOpsHostInput $input,
    AppTarget $target,
): ContainerInterface

bootForCommandTarget(
    KernelOpsHostInput $input,
    AppTarget $target,
    string $ownerModuleId,
): ContainerInterface
```

All three entrypoints use the same internal source-host preparation and composition pipeline.

- `boot()` constructs the mandatory Console source host independently of explicit configured Console membership, subject to successful Console application-role and module-plan composition. Operations invoked through this host enforce effective project target membership.
- `bootForTarget()` constructs the source host for the explicitly supplied target independently of configured project membership, subject to canonical target-local runtime composition rules.
- `bootForCommandTarget()` constructs an explicitly selected command destination host after checking effective project membership, applicable Console owner-module exclusions, and actual owner-module enablement in the destination `ModulePlan`.

The shared pipeline uses Bootstrap Phase A, canonical module resolution, ConfigKernel Phase B, and ordered declarative provider composition.

Console uses the canonical Console container-composition resolution. Non-Console source hosts resolve only their explicitly selected target-local module plan.

Each source host resolves its authoritative configuration and `ModulePlan` from the same bootstrap snapshot and supplies the corresponding `RuntimePathContext` and `RuntimeDiagnosticsInput` with the frozen environment and `artifactGenerationLoaded() === false`.

Command-target admission fails before destination Phase B configuration compilation and destination runtime provider composition when the destination is ineligible or the required owner module is not enabled.

This admission is specific to destination host construction. Subsequent Kernel operations invoked through a host built by `bootForCommandTarget()` follow the unrestricted explicit target-selection policy of `bootForTarget()` and do not inherit the owner-specific admission checks or the normal Console project's target-membership restriction.

Source hosting does not require a current Kernel generation, run operations, perform Routing compilation, or start a UnitOfWork. The caller owns the explicit operation. Source-host construction failures and deterministic command-target admission failures use the contracts-owned `KernelOpsFailedException` boundary.

The command admission reasons `command-target-ineligible` and `command-owner-not-enabled` are distinct from ordinary source-host construction reasons. The `operation-failed` reason remains specific to unexpected unclassified Kernel operation execution failures.

Source-host-only service ids MUST NOT enter the compiled runtime graph or external runtime seed set. `ArtifactRuntimeBooter` remains the separate artifact-only production runtime entrypoint without source fallback.

DependencySync public API symbols are:

```text
Coretsia\Kernel\DependencySync\DependencySyncExecutionPolicy
Coretsia\Kernel\DependencySync\Exception\DependencySyncErrorCodes
Coretsia\Kernel\DependencySync\Exception\DependencySyncException
Coretsia\Kernel\DependencySync\ProjectApplicationSet
Coretsia\Kernel\DependencySync\ProjectDependencySync
Coretsia\Kernel\DependencySync\ProjectDependencySyncResult
Coretsia\Kernel\DependencySync\ProjectInstallationIntent
Coretsia\Kernel\DependencySync\ProjectPackagePlan
```

Composer reconciliation, catalog loading, installed verification, process execution, and verification protocol helpers under the DependencySync implementation remain internal.

Artifact-only production runtime boot public API symbols are:

```text
Coretsia\Kernel\Boot\ArtifactRuntimeInput
Coretsia\Kernel\Boot\ArtifactRuntimeBooter
Coretsia\Kernel\Boot\Exception\ArtifactRuntimeBootException
```

`ArtifactRuntimeBooter` is not a Bootstrap Phase A resolver and does not own bootstrap input resolution. It is a production runtime artifact boot facade for already generated Kernel-owned artifacts.

`ArtifactRuntimeBooter` accepts one artifact root, selects `current`, validates one complete immutable generation, hydrates the exact runtime seeds, and builds the runtime container from the already-read `container@1` envelope.

Configured artifact runtime input resolution public API symbol:

```text
Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver
```

`ArtifactRuntimeInputResolver` is a standalone public facade for configured artifact location resolution.

Consumers construct it directly and call `resolve(BootstrapInput $input): ArtifactRuntimeInput`.

The facade reuses the existing Bootstrap Phase A and artifact location policies. It does not expose or require construction of internal Bootstrap Phase A helpers, package seed configuration loaders, Kernel service factories, or artifact path implementation services.

It does not replace `ArtifactRuntimeInput` or `ArtifactRuntimeBooter`.

Runtime-driver public API symbols are:

```text
Coretsia\Kernel\Runtime\Driver\HttpDriver
Coretsia\Kernel\Runtime\Driver\BackgroundDriver
Coretsia\Kernel\Runtime\Driver\RuntimeDriverContributions
Coretsia\Kernel\Runtime\Driver\RuntimeDriverResolver
Coretsia\Kernel\Runtime\Driver\RuntimeDrivers
Coretsia\Kernel\Runtime\Exception\RuntimeDriverConflictException
Coretsia\Kernel\Runtime\Exception\RuntimeDriverInvalidConfigException
```

Kernel source-operations-host implementation helpers are internal and MUST NOT be listed as public API:

```text
Coretsia\Kernel\Ops\KernelOpsFacade
Coretsia\Kernel\Ops\KernelOpsExecutionServices
Coretsia\Kernel\Ops\KernelOpsHostSeedConfigLoader
Coretsia\Kernel\Ops\KernelOpsSourceDefinitionProviderAdapter
```

Callers depend on `Coretsia\Contracts\Kernel\Ops\KernelOpsInterface`, not on `KernelOpsFacade` or source-host wiring helpers.

The source-host-only `KernelOpsFacade` consumes `Coretsia\Contracts\Context\ContextAccessorInterface` for read-only UnitOfWork id diagnostics. It MUST NOT use the context writer or concrete store. The reader and writer resolve to the same shared Foundation-owned store; neither is a new external runtime seed.

Bootstrap Phase A implementation helpers are internal and MUST NOT be listed as public API:

```text
Coretsia\Kernel\Boot\BootstrapSourceResolver
Coretsia\Kernel\Boot\BootstrapSourceSnapshot
Coretsia\Kernel\Boot\BootstrapConfigResolver
Coretsia\Kernel\Boot\BootstrapOverridesLoader
Coretsia\Kernel\Boot\DotenvLoader
Coretsia\Kernel\Boot\EnvRepositoryBuilder
Coretsia\Kernel\Boot\ArrayEnvRepository
```

`Coretsia\Kernel\Runtime\Internal\JsonLikeShapeNormalizer` is internal implementation detail.

It MUST NOT be listed as Kernel public API.

Kernel public API consumers MUST use `UnitOfWorkContext` and `UnitOfWorkResult`, not the internal normalizer.

Runtime adapters MUST use the contracts-level runtime port:

```text
Coretsia\Contracts\Runtime\KernelRuntimeInterface
```

Runtime adapters MUST NOT typehint or construct the concrete implementation directly:

```text
Coretsia\Kernel\Runtime\KernelRuntime
```

The concrete implementation is resolved through DI binding in `core/kernel`.

## References

- [Application Dependency Sync SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/application-dependency-sync.md)
- [ADR-0033: Application Dependency Synchronization from Configuration-Owned Installation Intent](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0033-application-dependency-sync-installation-intent.md)
- [Coretsia monorepo](https://github.com/coretsia/monorepo)
- [Kernel package source](https://github.com/coretsia/monorepo/tree/main/packages/core/kernel)
- [Packaging strategy](https://github.com/coretsia/monorepo/blob/main/docs/architecture/PACKAGING.md)
- [Json-like Runtime Values SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/json-like-runtime-values.md)
- [UnitOfWork Shapes SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/uow-shapes.md)
- [UnitOfWork Outcome Policy SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/uow-outcome-policy.md)
- [UoW and Reset Contracts SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/uow-and-reset-contracts.md)
- [ADR-0020: Kernel runtime UnitOfWork SPI](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0020-kernel-runtime-uow-spi.md)
- [Runtime Drivers SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/runtime-drivers.md)
- [Runtime Driver Resolution Architecture](https://github.com/coretsia/monorepo/blob/main/docs/architecture/runtime-driver-resolution.md)
- [ADR-0027: Runtime driver resolution and compatibility matrix](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0027-runtime-driver-resolution.md)
- [ADR-0023: Kernel Bootstrap Phase A](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0023-kernel-bootstrap-phase-a.md)
- [Artifact Header and Schema Registry SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/artifacts.md)
- [Kernel Artifacts and Fingerprint Behavior SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/artifacts-and-fingerprint.md)
- [Kernel Cache Verification Semantics SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/cache-verify.md)
- [Artifact Generations SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/artifact-generations.md)
- [Canonical Runtime Container Definitions SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/runtime-container-definitions.md)
- [Compiled Container Payload and Artifact-Only Boot Semantics SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/compiled-container.md)
- [ADR-0028: Kernel Artifacts, Fingerprint, and Cache Verification](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0028-kernel-artifacts-fingerprint-cache-verify.md)
- [ADR-0029: Kernel compiled container artifact](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0029-kernel-container-compile-artifact.md)
- [ADR-0030: Canonical Runtime Container Definitions](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0030-canonical-runtime-container-definitions.md)
- [ADR-0031: Atomic Artifact Generations](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0031-atomic-artifact-generations.md)
