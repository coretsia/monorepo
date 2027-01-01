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

# Modes SSoT

```yaml
owner: core/contracts
```

## Scope

This document is the Single Source of Truth for Coretsia mode names, mode preset meaning, mode preset contract semantics, and deterministic mode preset loading policy.

This document governs the canonical mode preset contracts under:

```text
packages/core/contracts/src/Module/
```

Mode policy defines runtime intent.

Physical package synchronization is a separate explicit consumer operation governed by `docs/ssot/application-dependency-sync.md`; selecting or configuring a preset does not itself install, update, or remove Composer packages.

## Normative language

The words MUST, MUST NOT, SHOULD, SHOULD NOT, and MAY are normative.

## Canonical mode and preset names

Coretsia defines these canonical mode and preset names:

```text
micro
express
hybrid
enterprise
```

These names are reserved for Coretsia-owned canonical presets.

Owner-defined custom preset names are non-canonical names.

Owner-defined custom preset names MUST NOT use Coretsia canonical preset names.

Mode and preset names are lowercase ASCII strings.

Mode and preset names MUST be compared byte-for-byte.

Mode and preset name handling MUST NOT depend on:

- locale
- `setlocale`
- `LC_ALL`
- filesystem casing
- translated display labels

Display labels MAY use uppercase or title case in documentation or UI, but contract-level mode and preset names remain lowercase.

## Mode meaning

### `micro`

`micro` is the minimal runtime mode.

It emphasizes:

- small services
- APIs
- focused CLI-oriented workloads
- minimal runtime surface
- low framework ceremony

### `express`

`express` is the application mode for conventional web workflows.

It emphasizes:

- HTTP application structure
- routing
- validation
- persistence-oriented workflows
- typical web application concerns

The Coretsia-owned `express` preset is the conventional HTTP/web application mode.

### `hybrid`

`hybrid` is the mode for mixed synchronous and asynchronous systems.

It emphasizes:

- background processing
- queues
- events
- scheduler-oriented behavior
- more complex business flows

### `enterprise`

`enterprise` is the mode for larger systems with stricter operational and platform requirements.

It emphasizes:

- advanced operational concerns
- larger deployment surfaces
- stricter architecture boundaries
- broader platform integration
- enterprise-grade governance and observability

## Preset policy and schema

`ModePreset` is a policy source; it is not `ModuleSelection` or `ModulePlan`.

The canonical mode schema version is **1**. Each PHP preset payload has exactly these top-level keys:

```text
schemaVersion
name
description
required
modules
targetModules
featureBundles
metadata
```

- `required`: list of non-excludable, canonical runtime `ModuleId` strings required by the mode for every application target.
- `modules`: list of common selectable, canonical runtime `ModuleId` strings that an application may explicitly exclude for an individual target.
- `targetModules`: map of selectable runtime `ModuleId` lists with exactly the four canonical application target keys `api`, `console`, `web`, and `worker`. Every key MUST be present; an empty list is valid.
- `featureBundles`: `array<string,mixed>` deterministic JSON-like policy map; `metadata` is a deterministic JSON-like map.
- `required`, `modules`, `targetModules`, `featureBundles`, and `metadata` describe runtime mode policy; they are not Composer package lists or implicit installation instructions.
- Every module-id collection MUST be a list of unique canonical ids. The common `required` and `modules` lists MUST have an empty intersection. Each individual target list MUST be disjoint from both common lists. The same module id MAY appear in multiple distinct target lists.
- Missing or unexpected top-level keys, missing or unexpected target keys, malformed lists, duplicate ids within an individual list, forbidden intersections, non-canonical input spelling, path-like metadata, and malformed schema fail deterministically through `ModePresetInvalidException`.
- The Kernel constructor independently validates module-id collections and target-map shape before canonicalizing module ids and target keys by byte-order `strcmp`.

Preset names are non-empty lowercase ASCII tokens of at most 64 bytes, beginning with `[a-z]` and containing only `[a-z0-9-]`.

Descriptions are `null` or non-empty safe strings of at most 512 bytes, without control characters or path-like content.

`featureBundles` and `metadata` maps have maximum nesting depth 16, maximum 256 keys per map and maximum 1024-byte strings, with safe path-free keys/values.

Values are restricted to `null`, `bool`, `int`, `string`, lists or maps of those values; floats, objects, closures and resources are forbidden.

String map keys are recursively sorted by byte-order `strcmp`, while list order is preserved.

`ModePresetInterface` exposes exactly `schemaVersion(): int`, `name(): string`, `description(): ?string`, `required(): list<ModuleId>`, `modules(): list<ModuleId>`, `targetModules(): array<string,list<ModuleId>>`, `featureBundles(): array<string,mixed>`, `metadata(): array<string,mixed>`, and `toArray(): array<string,mixed>`.

Its canonical name constants are `MICRO`, `EXPRESS`, `HYBRID`, and `ENTERPRISE`.

Its exported shape uses exactly the eight keys shown above. Common and target-local module ids are exported as strings, not PHP objects. The exported `targetModules` map retains all four canonical target keys in byte order.

Source payloads may not contain secrets, absolute paths, closures, resources, or runtime services.

## Canonical preset runtime module policy

The Kernel-owned canonical preset resources under `packages/core/kernel/resources/modes/` define these common runtime selection roots:

| Preset       | `required` (non-excludable)      | `modules` (common selectable)                              |
|--------------|----------------------------------|------------------------------------------------------------|
| `micro`      | `core.foundation`, `core.kernel` | `platform.logging`                                         |
| `express`    | `core.foundation`, `core.kernel` | `platform.logging`                                         |
| `hybrid`     | `core.foundation`, `core.kernel` | `platform.logging`                                         |
| `enterprise` | `core.foundation`, `core.kernel` | `platform.logging`, `platform.metrics`, `platform.tracing` |

The canonical target-local selectable roots are:

| Preset       | `targetModules.api`                                                                  | `targetModules.console` | `targetModules.web`                                                                  | `targetModules.worker` |
|--------------|--------------------------------------------------------------------------------------|-------------------------|--------------------------------------------------------------------------------------|------------------------|
| `micro`      | `platform.http`, `platform.http-app`, `platform.problem-details`, `platform.routing` | `[]`                    | `platform.http`, `platform.http-app`, `platform.problem-details`, `platform.routing` | `[]`                   |
| `express`    | `platform.http`, `platform.http-app`, `platform.problem-details`, `platform.routing` | `[]`                    | `platform.http`, `platform.http-app`, `platform.problem-details`, `platform.routing` | `[]`                   |
| `hybrid`     | `platform.http`, `platform.http-app`, `platform.problem-details`, `platform.routing` | `[]`                    | `platform.http`, `platform.http-app`, `platform.problem-details`, `platform.routing` | `platform.worker`      |
| `enterprise` | `platform.http`, `platform.http-app`, `platform.problem-details`, `platform.routing` | `[]`                    | `platform.http`, `platform.http-app`, `platform.problem-details`, `platform.routing` | `platform.worker`      |

Kernel application-role policy additionally requires these non-excludable roots for every canonical or custom preset:

| Application target | Role-required roots |
|--------------------|---------------------|
| `api`              | `[]`                |
| `console`          | `platform.cli`      |
| `web`              | `[]`                |
| `worker`           | `[]`                |

`platform.cli` is mandatory for Console and MUST NOT appear in the selected roots or resolved dependency closure of any non-Console target.

All four canonical presets select HTTP runtime, application dispatch, Problem Details, and Routing by default for Web and API only.

`platform.worker` is a default selectable root exclusively for the Worker target under `hybrid` and `enterprise`. Worker membership under `micro` or `express` does not enable the Worker runtime module without an explicit module selection that includes it.

`platform.metrics` and `platform.tracing` are common selectable roots by default only for `enterprise`.

The canonical defaults do not prohibit valid alternative target-local compositions. Custom preset policies and explicit target-local module inclusions MAY enable HTTP modules or `platform.worker` outside their default target selections, subject to ordinary dependency, conflict, exclusion, and runtime prerequisite validation.

Selectable modules do not become non-excludable merely because a preset selects them.

The product-level `Required` capability classification is distinct from `ModePreset.required`, which contains only common non-excludable runtime module roots. Role-required roots are applied independently by Kernel application-role policy.

The current runtime module dependency metadata declares:

- `core.kernel` requires `core.foundation`;
- `platform.cli` requires `core.kernel`, `platform.errors`, and `platform.redaction`;
- `platform.http` requires `core.foundation`, `core.kernel`, and `platform.redaction`;
- `platform.http-app` requires `core.foundation`, `platform.errors`, `platform.http`, `platform.problem-details`, and `platform.routing`;
- `platform.logging` requires `core.foundation`, `core.kernel`, and `platform.redaction`;
- `platform.metrics` requires `core.foundation`;
- `platform.problem-details` requires `core.foundation` and `platform.errors`;
- `platform.redaction` requires `core.foundation`;
- `platform.routing` requires `core.foundation`, `core.kernel`, and `platform.redaction`;
- `platform.tracing` requires `core.foundation`;
- `platform.worker` requires `core.kernel`;
- `platform.errors` requires `core.foundation` and `platform.redaction`.

The Kernel resolves this transitive dependency closure exclusively from validated runtime module metadata.

`platform.errors` and `platform.redaction` are transitive dependencies rather than direct roots of any canonical preset.

Provided the corresponding modules are physically installed and no per-target overrides apply, the effective enabled `ModulePlan` sets for all canonical preset and application target combinations are:

| Preset                       | Application target | Effective enabled modules                                                                                                                                                                                                   |
|------------------------------|--------------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `micro`, `express`, `hybrid` | `api`, `web`       | `core.foundation`, `core.kernel`, `platform.errors`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.problem-details`, `platform.redaction`, `platform.routing`                                         |
| `micro`, `express`, `hybrid` | `console`          | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.logging`, `platform.redaction`                                                                                                               |
| `micro`, `express`           | `worker`           | `core.foundation`, `core.kernel`, `platform.logging`, `platform.redaction`                                                                                                                                                  |
| `hybrid`                     | `worker`           | `core.foundation`, `core.kernel`, `platform.logging`, `platform.redaction`, `platform.worker`                                                                                                                               |
| `enterprise`                 | `api`, `web`       | `core.foundation`, `core.kernel`, `platform.errors`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.metrics`, `platform.problem-details`, `platform.redaction`, `platform.routing`, `platform.tracing` |
| `enterprise`                 | `console`          | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.logging`, `platform.metrics`, `platform.redaction`, `platform.tracing`                                                                       |
| `enterprise`                 | `worker`           | `core.foundation`, `core.kernel`, `platform.logging`, `platform.metrics`, `platform.redaction`, `platform.tracing`, `platform.worker`                                                                                       |

Each row covering multiple presets or targets specifies the same exact enabled set for every corresponding combination.

These are byte-order-sorted enabled sets, not a replacement for the Kernel-owned deterministic dependency traversal or topological order.

Module availability and exclusions are validated per selected application target. Physically installed packages never enable their modules by themselves.

Canonical presets are runtime selection policies, not Composer package distributions, independently versioned preset packages, or implicit installation instructions.

`coretsia/framework` is the Kernel-only Composer bootstrap metapackage.

Its direct requirements are:

- `php: ^8.4`;
- `coretsia/core-kernel` at the current release-line `publicConstraint` governed by the canonical packaging policy in `docs/architecture/PACKAGING.md` §11.

The Framework metapackage does not require the optional runtime modules selected by canonical presets.

The Skeleton is a separate Composer project distribution. Its root Composer manifest requires:

- `php: ^8.4`;
- `coretsia/framework` at the same current release-line `publicConstraint`;
- `nyholm/psr7: ^1.8`.

`nyholm/psr7` is an application-owned concrete PSR-7/17 implementation dependency. It is not part of the Framework metapackage, Kernel-only runtime baseline, or runtime module selection policy.

The shipped Skeleton Web and API target-local HTTP configuration explicitly selects `http.factory = nyholm`.

The HTTP package default remains `http.factory = external`. The Skeleton selection is an application override and does not change canonical HTTP package defaults or preset membership.

Consumers MAY replace the shipped Nyholm implementation through ordinary Composer operations and corresponding target-local factory configuration.

The initial Framework/Kernel Composer baseline and the installed runtime modules selected by a canonical preset are distinct states.

The initial Skeleton installation additionally installs its explicitly declared Nyholm implementation dependency. Runtime module installation remains governed by explicit DependencySync operations.

Physical package installation alone does not select a runtime module. Every target's runtime module graph remains governed by its effective `ModulePlan`.

Neither preset loading nor application boot performs implicit Composer reconciliation.

## Contract format neutrality

`ModePresetInterface` and `ModePresetLoaderInterface` describe value and loading contracts, not a storage format.

The Kernel's current canonical and custom sources are PHP files under their separately owned roots; contracts do not expose those paths, parsing mechanisms, implementation sources, or namespace-selection enum as public method parameters.

The Kernel alone owns concrete source validation and loading.

## Canonical and custom namespace ownership

`PresetNamespaceResolver` classifies a safe requested name without filesystem access: `micro`, `express`, `hybrid`, and `enterprise` are canonical; other safe names are custom. The four reserved canonical names derive from the existing `ModePresetInterface` constants.

- Canonical mode presets belong to the Kernel package, under `<kernelPackageRoot>/<kernel.modes.defaults_path>/<name>.php`, normally `packages/core/kernel/resources/modes/`. They are resolved only by `CanonicalPresetSource`.
- Custom mode presets belong to the application, under `<applicationRoot>/<kernel.modes.overrides_path>/<name>.php`, normally `<applicationRoot>/config/modes/`. They are resolved only by `CustomPresetSource`.
- An application MUST NOT create a reserved canonical preset filename in its configured custom source directory. Regular files and symbolic links, including dangling links, fail with `CanonicalPresetOverrideException` even when another preset is selected.
- Namespace ownership is determined by name, not candidate existence. A missing custom file never falls back to the Kernel directory; a canonical name never loads an application file.
- Both configured source directories must remain within their resolved owning root, and existing individual files must remain within their bound directory. Directory escapes and dangling/external file links fail with safe `ModePresetInvalidException`. A valid missing custom directory still permits a declared fingerprint candidate.

A `ModePresetLoaderInterface` instance is bound to exactly one owner-defined source and keeps its existing four public methods: `listNames()`, `has(string $name)`, `load(string $name)`, `tryLoad(string $name)`.

Methods never search the other namespace; `load()` throws `ModePresetNotFoundException` only for a genuinely absent in-namespace entry, and `tryLoad()` returns `null` only for a genuinely absent entry.

Existing boundary-invalid or unreadable entries fail safely instead of being treated as missing.

`listNames()` is unique and `strcmp`-sorted.

`ModePresetLoaderFactory::sourceCandidateFor()` emits one deterministic fingerprint candidate for the selected namespace, independently of file existence and without executing preset PHP.

Its fields are `path`, `filesystemPath`, `sourceId`, `precedence`; the canonical candidate has source id `core/kernel:<defaults_path>/<name>.php` and precedence `10`, while a custom candidate has source id `application:<overrides_path>/<name>.php` and precedence `20`.

Precedence is source identity metadata, not fallback order. An invalid existing namespace-owned entry fails before fingerprint reading.

## Per-target effective preset

Application membership is configuration-owned. `BootstrapSourceResolver` resolves one project-wide `BootstrapSourceSnapshot` containing the configured `activeTargets` from `config/app.php` and permitted `CORETSIA_BOOT_*` environment sources.

`BootstrapSourceSnapshot::effectiveActiveTargets()` returns configured application membership, using `['web']` when `activeTargets` is absent. An explicitly empty list is invalid.

`BootstrapSourceSnapshot::effectiveProjectTargets()` returns the canonical effective project membership: the effective configured application set plus the mandatory `console` source host, unique and sorted by byte-order `strcmp`.

Deriving effective project membership MUST NOT modify configured `activeTargets`. Preset-map keys, module-override keys, application directories, installed packages, and runtime metadata MUST NOT infer additional application membership.

The following boundaries are independent:

- Configured application membership: effective `activeTargets`, including the Web fallback when absent.
- Effective project membership: configured effective membership plus the mandatory Console source host.
- Target-local runtime activation: one explicitly selected `BootstrapInput::appTarget()` and its independently resolved `ModulePlan`.
- CLI command applicability: the validated command scope and trusted Console composition origin evaluated against effective project membership and, where required, successfully resolved owner-enabled target membership.

Effective project membership does not imply runtime multi-target activation, successful target-local module resolution, or runtime readiness.

Configured DependencySync installation uses effective project membership. A Web-only configuration therefore installs the separate mandatory Console CLI dependency closure without enabling `platform.cli` in `ModulePlan(web)`.

The canonical command applicability policy is defined by `docs/ssot/tags.md`.

For one selected target, normal Phase A preset precedence is:

```text
BootstrapInput::preset()
    -> merged presets[appTarget]
    -> merged global preset
    -> kernel.boot.default_preset
```

The merged values are supplied by `BootstrapSourceResolver` using canonical Bootstrap Phase A source precedence. The target-specific preset takes priority over the global preset independently of which permitted source supplied the global fallback.

`BootstrapConfigResolver` constructs one immutable target-local `BootstrapConfig` from the approved source snapshot and the explicit AppTarget. Different selected targets MAY resolve different presets without duplicating bootstrap source reads.

The global `preset` provides a fallback for targets without a target-specific preset, including the mandatory Console source host. Neither global nor target-specific preset configuration changes configured or effective project membership.

DependencySync MAY intentionally supply a temporary target-qualified fixed preset through the existing explicit `BootstrapInput::preset()` seam for read-only `plan` and `review` operations.

An effectful `apply` MUST use only the persistent effective bootstrap configuration and MUST NOT accept temporary fixed presets, even when their values match the configured presets.

Temporary preset selection does not create another persistent source, introduce Composer configuration as a preset source, or mutate `config/app.php` or dotenv files.

## Effective runtime selection

For the selected app target, `BootstrapConfig::moduleOverrides()` holds immutable `ResolvedModuleOverrides` (`include`/`exclude` lists of canonical `ModuleId` objects); missing input is the empty value.

`BootstrapOverridesLoader` validates canonical ModuleId syntax and per-target override shapes in every permitted source layer before merging, including entries for inactive targets. Malformed, noncanonical, or duplicate ModuleIds fail closed through `BootstrapException::REASON_OVERRIDES_INVALID`. `BootstrapConfigResolver` validates selected-target include/exclude conflicts after source merging. Missing fields are completed to empty lists only after the merge.

`ModuleSelectionFactory` takes the loaded `ModePreset`, resolved overrides, and explicitly selected `AppTarget`.

The effective required roots are the union of `required` and the roots required by the selected application role.

The effective selection is:

```text
requiredRoots = required ∪ roleRequired(target)

roots = ((requiredRoots ∪ modules ∪ targetModules[target] ∪ include) − exclude)

excluded = exclude
```

An exclusion intersecting `requiredRoots` MUST fail with `InvalidModuleSelectionException::REASON_REQUIRED_EXCLUDED`.

Output sets are immutable unique `strcmp`-sorted lists with no intersection.

The factory validates application-role restrictions on selected roots without consulting an installed manifest or traversing the dependency graph. The same role policy MUST be applied to the resolved dependency closure.

`platform.cli` MUST be a required root for Console and MUST NOT participate in a non-Console runtime graph, whether selected directly or reached transitively.

`ModuleGraphResolver` remains target-agnostic and resolves the canonical dependency graph independently of application-role policy.

The `ModuleSelection` is compile-host-only, consumed by Phase B, and is neither a runtime seed nor part of the public contracts API.

For canonical presets:

- Excluding `core.foundation` or `core.kernel` is invalid because both are common required roots.
- Excluding `platform.cli` from Console is invalid because it is a role-required root.
- Excluding `platform.logging` removes that selectable root from the selected target. With no selected logging provider, `Psr\Log\LoggerInterface` retains the Foundation `NoopLogger` binding.
- Excluding `platform.logging` from Console preserves the required CLI closure, including `platform.errors` and `platform.redaction`.
- Excluding a required transitive dependency fails during graph resolution instead of silently disabling the dependent module.
- Missing selected or transitively required module descriptors fail closed through the canonical Kernel module-resolution boundary.

Valid explicit target-local inclusions include selecting `platform.worker` for a Micro or Express Worker target, selecting an HTTP module for Worker, or selecting `platform.worker` for Web or API. Such selections remain subject to canonical graph validation and do not change the command's declared execution-target scope.

An explicit Console inclusion of `platform.http` or another ordinary runtime module enables that module through normal target-local selection and dependency closure. Console command contribution admission alone does not enable the contributing runtime module.

An `exclude` entry is target-local runtime policy.

It MUST NOT be interpreted as a project-wide Composer package removal request.

`ModePreset != ModuleSelection != ModulePlan`.

For installation planning, these boundaries remain distinct:

```text
ModePreset = source policy for one preset name
ModuleSelection = effective target-local runtime selection intent
ProjectPackagePlan = configuration-owned multi-target physical installation plan (explicit intent remains read-only)
ModuleManifest = installed runtime module metadata snapshot
ModulePlan = resolved enabled runtime graph for one target
```

DependencySync consumes one `ModuleSelection` per selected target, resolves each selection through the versioned installation catalog, retains target-local closures, and forms one project-wide physical package union. Configuration-driven operations select the complete effective project membership returned by `BootstrapSourceSnapshot::effectiveProjectTargets()`, including the mandatory Console source host. Programmatic explicit intent remains available for read-only planning.

Composer resolves one project `composer.lock` / `vendor` graph only after explicit apply authorization.

After Composer, each selected target is independently verified against the installed `ModuleManifest`; a package installed because another target needs it does not become enabled automatically in this target's `ModulePlan`.

## Shipped Skeleton target selection

The shipped Skeleton declares its project-wide application targets and default runtime preset through `config/app.php`:

```php
'activeTargets' => [
    'api',
    'console',
    'web',
],
'preset' => 'micro',
```

`activeTargets` defines configured application membership. The derived effective project membership includes the mandatory Console source host and MUST NOT be interpreted as runtime multi-target activation.

Each runtime operation resolves one explicitly selected `AppTarget` and produces its own target-local `ModulePlan`.

The shipped target selection is:

| Target    | Preset  | Target-local module overrides |
|-----------|---------|-------------------------------|
| `web`     | `micro` | none                          |
| `api`     | `micro` | none                          |
| `console` | `micro` | none                          |

Web and API use the canonical `micro` HTTP runtime selection. Console uses the same canonical preset with its role-required CLI root.

Provided the corresponding modules are physically installed and no additional consumer overrides apply, the effective enabled `ModulePlan` sets are:

| Target    | Effective enabled modules                                                                                                                                                           |
|-----------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `web`     | `core.foundation`, `core.kernel`, `platform.errors`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.problem-details`, `platform.redaction`, `platform.routing` |
| `api`     | `core.foundation`, `core.kernel`, `platform.errors`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.problem-details`, `platform.redaction`, `platform.routing` |
| `console` | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.logging`, `platform.redaction`                                                                       |

Console discovers eligible package-owned command contributions independently of foreign runtime-module activation. Routing and maintenance command discovery does not require Routing or HTTP runtime-module enablement, foreign default-config imports, or HTTP service resolution in Console.

A Console-only application MAY configure `activeTargets` as `['console']` and use the canonical `micro` preset without module overrides.

The Console target remains independent of the Web and API HTTP runtime selection.

## Multi-target example

Given:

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

With configuration-owned `activeTargets` selecting `web` and `worker`, effective project membership includes `console`, `web`, and `worker`.

Provided the required module graph is physically installed:

```text
console -> micro      -> core.foundation, core.kernel, platform.cli, platform.errors, platform.logging, platform.redaction
web     -> micro      -> core.foundation, core.kernel, platform.errors, platform.http, platform.http-app, platform.logging, platform.problem-details, platform.redaction, platform.routing
worker  -> enterprise -> core.foundation, core.kernel, platform.logging, platform.metrics, platform.redaction, platform.tracing, platform.worker

project-wide physical module union:
core.foundation, core.kernel, platform.cli, platform.errors, platform.http, platform.http-app, platform.logging, platform.metrics, platform.problem-details, platform.redaction, platform.routing, platform.tracing, platform.worker
```

The global `micro` preset is the fallback for Console and Web; the explicit per-target `enterprise` preset applies to Worker.

The Console closure contains `platform.cli` and its required dependencies. The Web closure contains the HTTP runtime and its required dependencies. The Worker closure contains the selected Worker runtime and observability modules without selecting CLI, HTTP, HttpApp, Problem Details, or Routing.

A target-local exclusion of `platform.logging` does not remove the package from the physical union while another selected target still requires it. Any transitive `platform.redaction` requirement remains subject to ordinary dependency closure.

The shared Composer graph contains packages that are not enabled in individual target-local plans.

The `worker` target participates because it is present in configured application membership, not because a `presets.worker` entry exists. Removing Worker from configured membership changes effective project membership and requires recomputation of the complete installation union.

Adding or reconciling packages for the physical union requires explicit DependencySync authorization; resolving a runtime `ModulePlan` never performs package synchronization.

## Determinism and security

Preset names are safe lowercase ASCII tokens and are compared byte-for-byte.

Schema validation rejects unsafe strings, invalid list shapes and disallowed JSON-like values.

Source discovery never executes PHP during candidate inspection, never searches the other namespace and never leaks filesystem paths, raw source payloads, credentials or previous exception messages.

Logical preset loading and set normalization use byte-order `strcmp`, not filesystem traversal order, locale, or Composer declaration order.

Preset source PHP is executed only by the selected namespace-bound loader.

For supported source behavior, `FilesystemModePresetLoader` owns a temporary discard buffer while the source is required.

Synchronous ordinary PHP output routed through that buffer is discarded incrementally and MUST NOT reach caller-owned buffers or change preset validity, `load()` / `tryLoad()` results, validator reason selection, or the existing module-resolution error taxonomy.

Payload validation begins only after source execution and supported output-buffer cleanup complete.

Supported preset source semantics MUST NOT depend on loader-internal output-buffer state, terminate or abort the current PHP process outside normal Throwable control flow, or rely on deferred output.

Direct `STDOUT` / `STDERR` writes, output-buffer or error-handler manipulation, process termination or abort, and deferred output are outside the ordinary-output containment guarantee.

## Security and redaction

Mode presets MUST NOT contain secrets.

Preset PHP is trusted Kernel/application executable code, not sandboxed input.

Arbitrary filesystem, network, process, or global-state side effects remain possible; ordinary-output containment neither authorizes nor prevents those side effects.

Buffered source output and callback-handled PHP diagnostic text MUST NOT be copied into deterministic mode-preset diagnostics.

When an independent source-execution or payload-validation failure occurs, the existing `ModePresetInvalidException` error-code, reason and context semantics remain unchanged.

Source-execution Throwables continue to translate to the generic invalid-source failure without exposing raw Throwable messages or adding previous-Throwable chaining.

Mode preset diagnostics and exported metadata MUST NOT expose:

- `.env` values
- credentials
- tokens
- private keys
- cookies
- authorization headers
- request bodies
- response bodies
- private customer data
- absolute local paths

## Contracts dependency policy

Mode preset contracts MUST remain format-neutral.

They MUST NOT depend on:

- `platform/*`
- `integrations/*`
- `Psr\Http\Message\*`
- PDO concrete APIs
- Redis concrete APIs
- S3 concrete APIs
- Prometheus concrete APIs
- vendor-specific runtime clients
- `devtools/*` packages
- repository tooling under `tools/**`
- generated architecture artifacts

## Non-goals

This SSoT does not define:

- Composer solver internals, managed-root reconciliation, recovery mechanics, or dependency-sync process execution;
- runtime package implementation or independent runtime-module descriptors;
- provider/DI graph compilation or HTTP middleware behavior;
- consumer DependencySync CLI syntax beyond the mode-policy boundary described here;
- runtime service registration;
- an additional public namespace enum or a second preset storage format;
- an additional artifact identity or schema version.

The normative dependency-sync lifecycle and physical package ownership policy are defined in `docs/ssot/application-dependency-sync.md`.

## Related SSoT

- `docs/ssot/application-dependency-sync.md`
- `docs/ssot/modules-and-manifests.md`
