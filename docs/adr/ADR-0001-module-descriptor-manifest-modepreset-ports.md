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

# ADR-0001: Module descriptor, manifest reader, and mode preset contracts

```yaml
status: accepted
owner: core/contracts
```

## Context

Coretsia defines a stable contracts surface that allows the Kernel owner package to build deterministic target-local module plans without coupling `core/contracts` to runtime package implementations, filesystem scanning, platform code, integrations, HTTP abstractions, or vendor-specific infrastructure.

Runtime module discovery is Composer-metadata-driven. Repository package-index tooling is tooling-only and MUST NOT become a runtime or consumer installation-planning input.

Pre-install package planning uses a separate versioned Kernel installation catalog. The catalog maps canonical `ModuleId` values to Composer package identities and validated module dependency/conflict edges without exposing repository source topology.

The Kernel must derive canonical module identity from installed Composer metadata in a deterministic way. Contracts must define the stable ports and value objects used by the Kernel and other runtime owners, but contracts must not implement discovery, filesystem traversal, Composer scanning, dependency resolution, DI wiring, or mode preset storage.

Coretsia also needs canonical mode preset contracts for the public mode vocabulary:

```text
micro
express
hybrid
enterprise
```

The contracts MUST remain format-neutral. Concrete preset storage and loading belong to the Kernel and application-owned preset sources; contracts MUST NOT expose their storage representation.

## Decision

Introduce module and mode contracts under:

```text
packages/core/contracts/src/Module/
```

The module and mode contracts define:

- `ModuleId`
- `ModuleDescriptor`
- `ModuleManifest`
- `ModuleInterface`
- `ManifestReaderInterface`
- `ModePresetInterface`
- `ModePresetLoaderInterface`
- `Capability/CapabilityInterface`

The canonical module id format is:

```text
<layer>.<slug>
```

The canonical module id is read from installed Composer metadata:

```text
extra.coretsia.moduleId
```

The value MUST be validated through `ModuleId` and MUST follow the canonical `<layer>.<slug>` format.

Installed Composer metadata may provide optional descriptor input fields such as `composerName`, `psr4`, `kind`, or `moduleClass`, but these fields must not affect canonical module identity.

Only fields explicitly defined by the descriptor exported shape are exposed by `ModuleDescriptor::toArray()`.

Installed module provider declarations belong to descriptor metadata and remain independent of canonical module identity.

Kernel-owned manifest reading distinguishes the ordered runtime provider list from the ordered Console contribution declaration list:

```text
extra.coretsia.providers
extra.coretsia.consoleProviders
```

`consoleProviders` is optional. Each declaration contains exactly:

```php
[
    'providerClass' => 'Vendor\\Package\\ConsoleServiceProvider',
    'availability' => 'enabled', // or 'installed-project'
]
```

Declaration order MUST be preserved. A missing declaration list represents an empty list. Provider identities and availability values MUST satisfy the canonical manifest metadata contract defined by `docs/ssot/modules-and-manifests.md`.

An `enabled` contribution is eligible for Console composition when its owner module participates in at least one successfully resolved project target plan and is not explicitly excluded from the Console runtime plan.

An `installed-project` contribution is eligible through its validated physically installed declaration independently of runtime-module enablement and Console runtime-module exclusion.

`ModuleDescriptor` remains a generic immutable metadata contract. Interpretation of Console contribution declarations belongs to Kernel composition, not `core/contracts`.

Neither provider metadata list introduces module-selection roots, runtime dependency edges, conflict relationships, installation requirements, foreign configuration imports, command-name declarations, or command capability registrations. Actual command metadata remains owned by the admitted provider definitions and the canonical tag contract.

Contracts define metadata-only discovery semantics.

`ModuleManifest` is the contracts-level deterministic wrapper for installed module descriptors.

It rejects duplicate module ids, exposes stable lookup by module id, and returns module descriptors sorted by module id using byte-order `strcmp`.

`ManifestReaderInterface` is a port for reading the installed `ModuleManifest`; it does not prescribe how the implementation discovers or loads the manifest.

The Kernel owner package is responsible for concrete manifest reading. Runtime manifest construction MUST use installed Composer metadata through `ManifestReaderInterface` and MUST NOT consume repository tooling package-index artifacts.

Mode presets are represented by stable contracts only.

`ModePresetInterface` exposes schema version `1` and the exact deterministic exported scalar/json-like shape:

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

The module collections have distinct policy roles:

- `required`: common mandatory, non-excludable module roots;
- `modules`: common selectable module roots;
- `targetModules`: selectable module roots grouped by canonical application target.

`targetModules` MUST contain exactly the `api`, `console`, `web`, and `worker` keys, each mapping to a list of valid module ids. Empty target-local lists are valid.

The common `required` and `modules` collections MUST be disjoint. Each target-local collection MUST be disjoint from both common collections. Duplicate ids within any individual source list MUST be rejected before normalization. The same module MAY appear in different target-local collections.

Module-id lists and target map keys MUST be exported in deterministic byte-order `strcmp` order.

A preset is policy source data, not effective runtime module selection or a resolved module graph. Kernel selection combines the common roots, selected target-local roots, mandatory application-role roots, and explicit target-local overrides according to `docs/ssot/modes.md`.

Application-role requirements do not become additional preset schema fields and are not owned by the contracts layer.

Concrete owner packages remain responsible for enforcing loaded-preset construction invariants that are at least as strict as their accepted preset source schema.

`ModePresetLoaderInterface` lists names, checks availability, loads a named preset, and provides nullable `tryLoad()` within **one already-bound namespace-owned source**. The Kernel binds canonical names to Kernel-owned `CanonicalPresetSource` and custom names to application-owned `CustomPresetSource`; no cross-namespace lookup is permitted. A reserved canonical filename in the application source is invalid, regardless of the selected name.

The mode preset contracts do not expose their storage format.

`ModuleManifest` is the contracts-level installed-module discovery snapshot. It is distinct from both the consumer installation catalog and the Kernel-generated `module-manifest@1` artifact. The installation catalog is Kernel package planning data used before optional packages are installed; `ModuleManifest` describes what is actually installed; the artifact payload is a resolved `ModulePlan` (`app`, `enabled`, `excluded`, `modules`, `schemaVersion`, `topologicalOrder`).

`ModuleSelection` is a Kernel-internal immutable compile-host value representing effective target-local selection intent. It is not a contracts export, Composer package list, or runtime seed. Kernel DependencySync may consume `ModuleSelection` together with the installation catalog to produce the public immutable `ProjectPackagePlan`; only installed `ModulePlan` state crosses the artifact/runtime boundary.

## Determinism

Any contract API returning a set or list of module descriptors must define stable ordering:

```text
sort by moduleId ascending using byte-order strcmp
```

This ordering is locale-independent and must not depend on:

- filesystem traversal order
- Composer package declaration order
- PHP hash-map insertion side effects
- `setlocale`
- `LC_ALL`
- platform-specific path casing

Any exported map-like data must be deterministic:

- string keys sorted recursively by byte-order `strcmp`
- list order preserved
- no timestamps
- no absolute paths
- no environment-specific bytes
- no secrets or raw environment values

## Contracts boundary

`core/contracts` must not depend on:

- `platform/*`
- `integrations/*`
- PSR-7 / HTTP message interfaces
- vendor-specific concrete APIs such as PDO, Redis, S3, Prometheus, or similar infrastructure namespaces
- runtime package implementations
- `devtools/*` packages
- repository tooling under `tools/**`
- generated architecture artifacts

The contracts package defines ports and value objects only.

## Descriptor boundary

`ModuleDescriptor` is a contracts descriptor/value object.

It is not a DTO-marker class by default.

Descriptor invariants are governed by the contracts shape rules in:

```text
docs/ssot/modules-and-manifests.md
```

DTO marker rules apply only to classes explicitly designated by the canonical DTO marker policy; descriptor value objects do not acquire DTO marker semantics merely through deterministic export.

The scalar/json-like field restriction applies to the exported descriptor shape, not to every internal field of the value object.

`ModuleDescriptor` may use internal VO fields such as `ModuleId`, but its canonical exported shape must expose those values only as deterministic scalar/json-like fields.

## Security and redaction

Contracts must not force or encourage storage of secrets.

Module descriptors and mode presets must not expose:

- raw `.env` values
- credentials
- tokens
- private keys
- cookies
- authorization headers
- request or response bodies
- private customer data
- absolute local paths

If implementations need secret-backed behavior, they must model it through runtime owner packages and redacted references, not through `core/contracts` descriptor metadata.

## Consequences

Positive consequences:

- Kernel can depend on stable contracts without depending on platform or integration packages.
- Module planning can be deterministic across operating systems.
- Mode presets can evolve independently from storage format.
- Contracts stay format-neutral and runtime-safe.
- Module identity remains stable because it is derived from `{layer, slug}` only.

Trade-offs:

- Contracts do not provide discovery implementation.
- Contracts do not validate actual Composer metadata at runtime.
- Contracts do not define DI wiring or Kernel boot behavior.
- Installed manifest reading and pre-install package planning remain separate Kernel-owned implementations behind their respective boundaries.

## Non-goals

This ADR does not implement:

- Kernel module discovery
- Composer manifest reading
- filesystem scanning
- package-index generation
- DI container wiring
- module boot lifecycle
- CLI commands such as `coretsia debug:modules`
- mode preset storage format
- generated Kernel artifacts

## Related SSoT

- `docs/ssot/application-dependency-sync.md`
- `docs/ssot/modules-and-manifests.md`
- `docs/ssot/modes.md`

## Related ADR

- `docs/adr/ADR-0024-kernel-module-plan-resolution.md`
- `docs/adr/ADR-0033-application-dependency-sync-installation-intent.md`
