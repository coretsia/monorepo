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

# Kernel Public API

This document is the package-local public API evidence file for `core/kernel`.

The `kernel-public-api:gate` uses this file to lock which non-internal kernel symbols are intentionally public.

## Public symbols

- `Coretsia\Kernel\Boot\AppTarget`
- `Coretsia\Kernel\Boot\ArtifactRuntimeBooter`
- `Coretsia\Kernel\Boot\ArtifactRuntimeInput`
- `Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver`
- `Coretsia\Kernel\Boot\BootstrapConfig`
- `Coretsia\Kernel\Boot\BootstrapEnvSourcePolicy`
- `Coretsia\Kernel\Boot\BootstrapInput`
- `Coretsia\Kernel\Boot\Exception\ArtifactRuntimeBootException`
- `Coretsia\Kernel\Boot\Exception\BootstrapException`
- `Coretsia\Kernel\DependencySync\DependencySyncExecutionPolicy`
- `Coretsia\Kernel\DependencySync\Exception\DependencySyncErrorCodes`
- `Coretsia\Kernel\DependencySync\Exception\DependencySyncException`
- `Coretsia\Kernel\DependencySync\ProjectApplicationSet`
- `Coretsia\Kernel\DependencySync\ProjectDependencySync`
- `Coretsia\Kernel\DependencySync\ProjectDependencySyncResult`
- `Coretsia\Kernel\DependencySync\ProjectInstallationIntent`
- `Coretsia\Kernel\DependencySync\ProjectPackagePlan`
- `Coretsia\Kernel\Module\Exception\ModuleResolutionException`
- `Coretsia\Kernel\Module\Exception\ModuleErrorCodes`
- `Coretsia\Kernel\Module\KernelModule`
- `Coretsia\Kernel\Module\ModulePlan`
- `Coretsia\Kernel\Module\ModulePlanEntry`
- `Coretsia\Kernel\Ops\KernelOpsHostBooter`
- `Coretsia\Kernel\Ops\KernelOpsHostInput`
- `Coretsia\Kernel\Provider\KernelServiceProvider`
- `Coretsia\Kernel\Runtime\Driver\BackgroundDriver`
- `Coretsia\Kernel\Runtime\Driver\HttpDriver`
- `Coretsia\Kernel\Runtime\Driver\RuntimeDriverContributions`
- `Coretsia\Kernel\Runtime\Driver\RuntimeDriverResolver`
- `Coretsia\Kernel\Runtime\Driver\RuntimeDrivers`
- `Coretsia\Kernel\Runtime\Outcome`
- `Coretsia\Kernel\Runtime\UnitOfWorkType`
- `Coretsia\Kernel\Runtime\UnitOfWorkContext`
- `Coretsia\Kernel\Runtime\UnitOfWorkResult`
- `Coretsia\Kernel\Runtime\Exception\RuntimeDriverConflictException`
- `Coretsia\Kernel\Runtime\Exception\RuntimeDriverInvalidConfigException`
- `Coretsia\Kernel\Runtime\Exception\KernelRuntimeException`
- `Coretsia\Kernel\Runtime\Exception\UnitOfWorkContextInvalidException`
- `Coretsia\Kernel\Runtime\Exception\UnitOfWorkResultInvalidException`
- `Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput`
- `Coretsia\Kernel\Runtime\RuntimePathContext`

## Kernel source operations host

`KernelOpsHostBooter` exposes the public source-host entrypoints:

```php
public function boot(
    KernelOpsHostInput $input,
): ContainerInterface

public function bootForTarget(
    KernelOpsHostInput $input,
    AppTarget $target,
): ContainerInterface

public function bootForCommandTarget(
    KernelOpsHostInput $input,
    AppTarget $target,
    string $ownerModuleId,
): ContainerInterface
```

All three entrypoints return a PSR-11 `Psr\Container\ContainerInterface` through the same canonical internal source-host preparation and composition pipeline.

- `boot()` constructs the normal Console source host. Console is a mandatory member of effective project composition independently of explicit configured Console membership. Successful Console application-role validation and module-plan resolution are required. Kernel operations invoked through this host enforce effective project target membership.
- `bootForTarget()` constructs a source host for the explicitly supplied `AppTarget`. Programmatic target selection is independent of configured application membership and effective project membership. Ordinary target-local configuration, module selection, application-role, and container composition validation remain mandatory.
- `bootForCommandTarget()` constructs the source host for an explicitly supplied command destination and required owner module. It enforces authoritative command-target admission before completing destination host construction.

The target MUST NOT be inferred from installed modules, process environment, or filesystem discovery.

`bootForCommandTarget()` requires a canonical owner module ID and validates:

1. The destination belongs to effective project membership.
2. The required owner module is not excluded by the effective Console module exclusions.
3. The successfully resolved destination `ModulePlan` enables the required owner module.

Destination membership, applicable Console exclusions, and destination module resolution are derived from the same canonical bootstrap source snapshot. Admission completes before destination Phase B configuration compilation and destination runtime provider composition.

For non-Console destinations, the effective Console exclusions are resolved from the same source snapshot without resolving an additional Console module plan or constructing a Console contribution projection.

The command-specific admission is performed once during destination host construction. Subsequent Kernel operations invoked through the resulting host follow the same unrestricted explicit target-selection policy as `bootForTarget()`; they do not inherit the owner-specific admission checks or the normal Console project's target-membership restriction.

This entrypoint does not infer a command destination, discover commands, or calculate CLI command applicability. It is the authoritative Kernel admission boundary for enabled-owner command destinations.

The source host exposes authoritative configuration, module plan, runtime paths, and runtime diagnostics for the selected target. Configuration and module resolution MUST use the same canonical bootstrap snapshot.

`RuntimeDiagnosticsInput::artifactGenerationLoaded()` returns `false`. Source-host construction MUST NOT require or load a current artifact generation, invoke Kernel operations, or start a UnitOfWork.

Source-host construction and command-target admission failures use the contracts-level `KernelOpsFailedException` boundary with error code:

```text
CORETSIA_KERNEL_OPS_FAILED
```

The complete admitted `KernelOpsFailedException` reason set is:

```text
operation-failed
host-boot-failed
provider-invalid
definition-invalid
reference-invalid
required-service-invalid
command-target-ineligible
command-owner-not-enabled
```

The ordinary source-host construction reason set for all three entrypoints is:

```text
host-boot-failed
provider-invalid
definition-invalid
reference-invalid
required-service-invalid
```

`bootForCommandTarget()` additionally exposes two deterministic command-target admission reasons:

- `command-target-ineligible` — the explicitly requested destination is outside effective project membership, or the required enabled owner module is excluded by the effective Console module exclusions.
- `command-owner-not-enabled` — the destination module plan resolves successfully but does not enable the required owner module.

These reasons are specific to command-target admission. Ordinary `boot()` and `bootForTarget()` source-host construction do not use them.

Invalid destination configuration, invalid destination module-plan resolution, invalid owner module ID syntax, and other source-host construction failures retain the existing source-host failure classification. They MUST NOT be translated into a command admission reason merely because the caller uses `bootForCommandTarget()`.

`KernelOpsHostBooter` propagates the existing bounded declarative container failure reasons:

```text
provider-invalid
definition-invalid
reference-invalid
required-service-invalid
```

Unexpected unclassified source-host construction failures use:

```text
host-boot-failed
```

`operation-failed` is not a source-host boot reason. It is used by the existing Kernel Ops execution facade for an unexpected unclassified failure occurring after source-host construction.

Classified Kernel operation failures are returned through the existing `OpsResult` handled-error boundary. They MUST NOT be confused with source-host bootstrap failures.

The existing `KernelOpsInterface` remains the integration boundary for invoking Kernel operations. Internal source-host wiring, module planning, provider-plan resolution, and container graph compilation implementation classes are not public integration APIs.

The source-host entrypoints do not establish a general cross-target service locator or an independent public container composition API.

## Configured artifact runtime input resolution

`ArtifactRuntimeInputResolver` is the public Kernel facade for configured artifact runtime location resolution.

It supports standalone construction before runtime container hydration:

```text
new ArtifactRuntimeInputResolver()
```

Its exact public entrypoint is:

```text
public function resolve(BootstrapInput $input): ArtifactRuntimeInput
```

The resolver accepts the existing immutable `BootstrapInput`, including its explicitly supplied application root and `AppTarget`.

It performs source-aware pre-runtime resolution through the canonical Bootstrap Phase A policy and returns the existing `ArtifactRuntimeInput` containing the resolved application root and target-specific artifact root.

The resolver does not require a source operations host, an existing runtime container, or generated runtime artifacts.

Existing `BootstrapException` failures propagate unchanged. Existing package configuration loading failures also propagate through their original failure boundary without exception normalization or a new public failure taxonomy.

Configured runtime input resolution is separate from:

- Kernel source operations hosting;
- ConfigKernel Phase B compilation;
- runtime module discovery and provider composition;
- artifact generation selection;
- artifact-only runtime hydration.

Hosts that already own resolved runtime locations MAY continue constructing `ArtifactRuntimeInput` explicitly through its existing `applicationRoot` and `artifactRoot` constructor inputs.

The existing `ArtifactRuntimeBooter::boot(ArtifactRuntimeInput $input): ContainerInterface` contract remains unchanged. `ArtifactRuntimeBooter` remains the exclusive public artifact-only runtime boot entrypoint.

The configured resolver does not expose Bootstrap Phase A implementation helpers, artifact path construction helpers, Kernel service factories, or package seed configuration loading implementation services as public APIs.

## Internal implementation helpers

Internal implementation helpers are intentionally not enumerated in this file.

The `kernel-public-api:gate` treats fully-qualified symbols in this file as public API evidence. Therefore internal symbols MUST NOT be listed here as fully-qualified names.

Internal Kernel symbols must instead be protected in source by one of the gate recognized mechanisms:

- an `@internal` docblock marker;
- an `Internal` namespace/path segment.

Bootstrap Phase A implementation helpers such as config resolvers, dotenv loaders, env repository builders, and bootstrap-only override loaders are not public API and must remain marked `@internal` in source.

Config Phase B implementation services such as the config orchestrator, merger, directive processor, validator, explainer, config loaders, namespace guards, and config-specific exceptions are not public API and must remain marked `@internal` in source until a dedicated public config facade or contract is introduced.

Artifact, fingerprint, container compilation, compiled-container runtime boot, and cache verification services are internal implementation services. They may be registered in the container and used by package-owned tooling, but they are not package public API and must remain marked `@internal`. The Kernel Ops API does not expose those lower-level compile-host services. Platform consumers access Kernel operations only through `Coretsia\Contracts\Kernel\Ops\KernelOpsInterface` and the public source-host boot API provided by `Coretsia\Kernel\Ops\KernelOpsHostBooter` and `Coretsia\Kernel\Ops\KernelOpsHostInput`.

Compiled-container implementation models such as service definitions, parameter bags, and definition graphs are internal Kernel compilation models. They are not DTO marker classes, not transport contracts, and not public package API unless a later dedicated public contract explicitly promotes them.
