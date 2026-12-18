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
ssotVersion: 1
status: pre-stable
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
featureBundles
metadata
```

- `required`: list of non-excludable, canonical runtime `ModuleId` strings required by that mode.
- `modules`: list of selectable, canonical runtime `ModuleId` strings that an application may explicitly exclude.
- `featureBundles`: `array<string,mixed>` deterministic JSON-like policy map; `metadata` is a deterministic JSON-like map.
- `required`, `modules`, `featureBundles`, and `metadata` describe runtime mode policy; they are not Composer package lists or implicit installation instructions.
- Both module-id collections are lists, have unique ids within each raw input, and have an empty intersection. Duplicate ids, non-canonical input spelling, path-like metadata, malformed schema, or unexpected top-level keys fail deterministically through `ModePresetInvalidException`.
- The Kernel constructor independently rejects associative/duplicate/overlapping module-id collections before canonicalizing their order by byte-order `strcmp`.

Preset names are non-empty lowercase ASCII tokens of at most 64 bytes, beginning with `[a-z]` and containing only `[a-z0-9-]`.

Descriptions are `null` or non-empty safe strings of at most 512 bytes, without control characters or path-like content.

`featureBundles` and `metadata` maps have maximum nesting depth 16, maximum 256 keys per map and maximum 1024-byte strings, with safe path-free keys/values.

Values are restricted to `null`, `bool`, `int`, `string`, lists or maps of those values; floats, objects, closures and resources are forbidden.

String map keys are recursively sorted by byte-order `strcmp`, while list order is preserved.

`ModePresetInterface` exposes exactly `schemaVersion(): int`, `name(): string`, `description(): ?string`, `required(): list<ModuleId>`, `modules(): list<ModuleId>`, `featureBundles(): array<string,mixed>`, `metadata(): array<string,mixed>`, and `toArray(): array<string,mixed>`.

Its canonical name constants are `MICRO`, `EXPRESS`, `HYBRID`, and `ENTERPRISE`.

Its exported shape uses exactly the seven keys shown above and exports module ids as strings, not PHP objects.

Source payloads may not contain secrets, absolute paths, closures, resources, or runtime services.

## Canonical preset runtime module policy

The Kernel-owned canonical preset resources under `packages/core/kernel/resources/modes/` define these runtime selection roots:

| Preset       | `required` (non-excludable)      | `modules` (selectable) |
|--------------|----------------------------------|-----------------------|
| `micro`      | `core.foundation`, `core.kernel` | `platform.cli`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.problem-details`, `platform.routing` |
| `express`    | `core.foundation`, `core.kernel` | `platform.cli`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.problem-details`, `platform.routing` |
| `hybrid`     | `core.foundation`, `core.kernel` | `platform.cli`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.problem-details`, `platform.routing`, `platform.worker` |
| `enterprise` | `core.foundation`, `core.kernel` | `platform.cli`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.metrics`, `platform.problem-details`, `platform.routing`, `platform.tracing`, `platform.worker` |

All four canonical presets select the implemented CLI, HTTP runtime, application dispatch, logging, Problem Details, and Routing modules through `modules`, not `required`.

`platform.worker` is selectable by default only for `hybrid` and `enterprise`.

`platform.metrics` and `platform.tracing` are selectable by default only for `enterprise`.

These selectable modules do not become non-excludable merely because a preset selects them.

The product-level `Required` capability classification is distinct from `ModePreset.required`, which contains only non-excludable runtime module roots.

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

Provided the corresponding modules are physically installed and no per-target overrides apply, the effective enabled `ModulePlan` sets are:

| Preset       | Effective enabled modules |
|--------------|---------------------------|
| `micro`      | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.problem-details`, `platform.redaction`, `platform.routing` |
| `express`    | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.problem-details`, `platform.redaction`, `platform.routing` |
| `hybrid`     | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.problem-details`, `platform.redaction`, `platform.routing`, `platform.worker` |
| `enterprise` | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.metrics`, `platform.problem-details`, `platform.redaction`, `platform.routing`, `platform.tracing`, `platform.worker` |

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

DependencySync installation membership is configuration-owned. `BootstrapSourceResolver` resolves one project-wide `BootstrapSourceSnapshot` containing the effective `activeTargets` from `config/app.php` and permitted `CORETSIA_BOOT_*` environment sources.

An absent `activeTargets` uses the DependencySync-owned fallback `['web']`. An explicitly empty list is invalid. Preset-map keys, application directories, installed packages, and runtime metadata MUST NOT add targets implicitly.

The project-wide application set is separate from runtime AppTarget selection. Each runtime entrypoint continues to supply its explicit `BootstrapInput::appTarget()`; `activeTargets` MUST NOT select or activate multiple runtime targets.

For one selected target, normal Phase A preset precedence is:

```text
BootstrapInput::preset()
    -> merged presets[appTarget]
    -> merged global preset
    -> kernel.boot.default_preset
```

The merged values are supplied by `BootstrapSourceResolver` using canonical Bootstrap Phase A source precedence. The target-specific preset takes priority over the global preset independently of which permitted source supplied the global fallback.

`BootstrapConfigResolver` constructs one immutable target-local `BootstrapConfig` from the approved source snapshot and the explicit AppTarget. Different selected targets MAY resolve different presets without duplicating bootstrap source reads.

The global `preset` provides a fallback for targets without a target-specific preset. Neither global nor target-specific preset configuration changes the project-wide application set.

DependencySync MAY intentionally supply a temporary target-qualified fixed preset through the existing explicit `BootstrapInput::preset()` seam for read-only `plan` and `review` operations.

An effectful `apply` MUST use only the persistent effective bootstrap configuration and MUST NOT accept temporary fixed presets, even when their values match the configured presets.

Temporary preset selection does not create another persistent source, introduce Composer configuration as a preset source, or mutate `config/app.php` or dotenv files.

## Effective runtime selection

For the selected app target, `BootstrapConfig::moduleOverrides()` holds immutable `ResolvedModuleOverrides` (`include`/`exclude` lists of canonical `ModuleId` objects); missing input is the empty value.

`BootstrapOverridesLoader` validates canonical ModuleId syntax and per-target override shapes in every permitted source layer before merging, including entries for inactive targets. Malformed, noncanonical, or duplicate ModuleIds fail closed through `BootstrapException::REASON_OVERRIDES_INVALID`. `BootstrapConfigResolver` validates selected-target include/exclude conflicts after source merging. Missing fields are completed to empty lists only after the merge.

`ModuleSelectionFactory` takes the loaded `ModePreset` plus resolved overrides.

It rejects `required ∩ exclude`, and computes `roots = ((required ∪ modules ∪ include) − exclude)` and `excluded = exclude`.

Output sets are immutable unique strcmp-sorted lists with no intersection.

It does not consult an installed manifest or traverse the dependency graph.

The `ModuleSelection` is compile-host-only, consumed by Phase B, and is neither a runtime seed nor part of the public contracts API.

For canonical presets, excluding a selectable `platform.cli` or `platform.logging` root removes it only from that target's selection. Excluding `platform.logging` while `platform.cli` remains selected succeeds and retains `platform.errors` and `platform.redaction` through CLI's required module closure. With no selected logging provider, `Psr\Log\LoggerInterface` retains the Foundation `NoopLogger` binding.

Excluding `core.foundation` or `core.kernel` is invalid because both are in `required`.

Excluding `platform.errors` while `platform.cli` remains selected, or excluding `platform.redaction` while either `platform.cli` or `platform.logging` remains selected, fails during required-dependency graph resolution rather than silently disabling a transitive dependency. Missing selected `platform.logging` or required `platform.errors` / `platform.redaction` module descriptors fail closed through the existing Kernel `ModuleGraphResolver`; no missing-module condition silently selects `NoopLogger`.

The Console source operations host also fails closed if its resolved `ModulePlan` does not enable `platform.cli`.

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

DependencySync consumes one `ModuleSelection` per selected target, resolves each selection through the versioned installation catalog, retains target-local closures, and forms one project-wide physical package union. For configuration-driven operations, the selected targets are the complete effective `activeTargets` set; programmatic explicit intent remains available for read-only planning.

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

`activeTargets` defines the project-wide DependencySync installation target set. It MUST NOT be interpreted as runtime multi-target activation.

Each runtime operation resolves one explicitly selected `AppTarget` and produces its own target-local `ModulePlan`.

The shipped target selection is:

| Target    | Preset  | Target-local exclusions                         |
|-----------|---------|-------------------------------------------------|
| `web`     | `micro` | none                                            |
| `api`     | `micro` | none                                            |
| `console` | `micro` | `platform.http-app`, `platform.problem-details` |

Web and API use the canonical `micro` preset without additional runtime module exclusions.

Console uses the same canonical `micro` preset with explicit target-local exclusions declared under `moduleOverrides.console.exclude`.

These exclusions remove HttpApp dispatch and Problem Details from the Console target while preserving the selected CLI, Routing, and HTTP module capabilities.

Console retains `platform.http` for its application-local maintenance commands. Selecting the HTTP module for Console does not activate HTTP request handling or require executable HTTP response factories, middleware pipeline construction, or `HttpKernel` resolution for maintenance command execution.

Provided the corresponding modules are physically installed and no additional consumer overrides apply, the effective enabled `ModulePlan` sets are:

| Target    | Effective enabled modules                                                                                                                                                                           |
|-----------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `web`     | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.problem-details`, `platform.redaction`, `platform.routing` |
| `api`     | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.http`, `platform.http-app`, `platform.logging`, `platform.problem-details`, `platform.redaction`, `platform.routing` |
| `console` | `core.foundation`, `core.kernel`, `platform.cli`, `platform.errors`, `platform.http`, `platform.logging`, `platform.redaction`, `platform.routing`                                                  |

The Console exclusions are application-owned target-local configuration. They do not modify the canonical `micro` preset resource or introduce another preset.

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

With configuration-owned `activeTargets` selecting `web` and `worker`, and the required module graph physically installed:

```text
web    -> micro      -> core.foundation, core.kernel, platform.cli, platform.errors, platform.http, platform.http-app, platform.logging, platform.problem-details, platform.redaction, platform.routing
worker -> enterprise -> core.foundation, core.kernel, platform.cli, platform.errors, platform.http, platform.http-app, platform.logging, platform.metrics, platform.problem-details, platform.redaction, platform.routing, platform.tracing, platform.worker

project-wide physical module union:
core.foundation, core.kernel, platform.cli, platform.errors, platform.http, platform.http-app, platform.logging, platform.metrics, platform.problem-details, platform.redaction, platform.routing, platform.tracing, platform.worker
```

The global `micro` preset is the fallback for `web`; the explicit per-target `enterprise` preset applies to `worker`.

Both target-local module closures include `platform.errors` through `platform.cli` and `platform.redaction` through the requirements of `platform.cli` and `platform.logging`. A target-local exclusion of `platform.logging` leaves the shared Composer package installation unchanged and preserves any redaction dependency still required by another selected module.

The physical union includes `platform.worker`, but `ModulePlan(web)` does not enable it.

The project-wide Composer graph may therefore contain packages that are not enabled for a particular target.

The `worker` target participates because it is present in `activeTargets`, not because a `worker` preset entry exists. Removing `worker` from the effective application set triggers recomputation of the complete installation union; target-local exclusions do not independently authorize project-wide package removal.

Adding or reconciling packages for the physical union requires explicit DependencySync authorization; resolving either runtime `ModulePlan` never performs package synchronization.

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
