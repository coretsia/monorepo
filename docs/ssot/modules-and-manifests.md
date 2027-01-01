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

# Modules and manifests SSoT

```yaml
owner: core/contracts
```

## Scope

This document is the Single Source of Truth for Coretsia module identity, module descriptor shape policy, the consumer installation catalog boundary, installed module manifest shape policy, per-target module plans, manifest reader semantics, deterministic module descriptor ordering, runtime module dependency metadata, and ordered compile-time provider metadata.

The corresponding contracts are defined under:

```text
packages/core/contracts/src/Module/
```

## Normative language

The words MUST, MUST NOT, SHOULD, SHOULD NOT, and MAY are normative.

## Module identity

A Coretsia module id is a stable string in this canonical format:

```text
<layer>.<slug>
```

Examples:

```text
core.kernel
platform.cli
presets.micro
integrations.redis
enterprise.audit
```

The canonical runtime module identity MUST be read from installed Composer metadata:

```text
extra.coretsia.moduleId
```

The value MUST be validated through `ModuleId` and MUST follow the canonical format:

```text
<layer>.<slug>
```

`layer` and `slug` are canonical components of that module id.

Filesystem layout MUST NOT be used as runtime module identity input.

Installed Composer metadata MAY provide optional normalized descriptor inputs such as:

```text
composerName
packageKind
moduleClass
```

Composer runtime module metadata MAY additionally provide module graph metadata through:

```text
extra.coretsia.requires
extra.coretsia.conflicts
```

Composer runtime module metadata MAY additionally provide compile-time container provider metadata through:

```text
extra.coretsia.providers
extra.coretsia.consoleProviders
```

Neither provider metadata field is module identity input or a module graph edge.

`extra.coretsia.requires` and `extra.coretsia.conflicts` are Composer metadata inputs for runtime module graph resolution.

`extra.coretsia.providers` declares ordered runtime-module container providers.

`extra.coretsia.consoleProviders` declares ordered potential Console command-provider contributions with explicit availability policies.

None of these fields is a module identity input.

Only fields explicitly defined by the descriptor exported shape MAY be exported by `ModuleDescriptor::toArray()`.

`packageKind` is derived from installed package kind metadata such as:

```text
extra.coretsia.kind
```

PSR-4 metadata is package/build metadata unless a future SSoT explicitly promotes it into the descriptor exported shape.

Filesystem paths MUST NOT be used to derive module identity at runtime.

## Module id validation

A module id MUST satisfy all of the following rules:

- it contains exactly one dot separator between layer and slug;
- layer is non-empty;
- slug is non-empty;
- layer uses lowercase ASCII letters and digits with hyphen-free normalized package-layer spelling;
- slug uses lowercase ASCII letters, digits, and hyphen-separated words;
- it contains no whitespace;
- it contains no path separators;
- it contains no namespace separators;
- it contains no leading or trailing dot;
- it is not locale-dependent.

The canonical validation pattern is:

```text
\A[a-z][a-z0-9]*\.[a-z][a-z0-9]*(?:-[a-z0-9]+)*\z
```

Constructor input MAY be normalized by ASCII-only lowercase conversion before validation.

Constructor input MUST NOT be trimmed before validation.

A module id containing leading whitespace, trailing whitespace, inner whitespace, control characters, path separators, namespace separators, or extra dot separators MUST be rejected.

Layer and slug input passed to `ModuleId::fromLayerAndSlug()` MAY be normalized by ASCII-only lowercase conversion before composing the module id.

Layer and slug input MUST NOT be trimmed before validation.

The validation rule is intentionally ASCII-only and locale-independent.

Implementations MUST NOT rely on:

- `setlocale`
- `LC_ALL`
- locale-sensitive lowercasing
- filesystem path casing

## Runtime module layer policy

The canonical package layers are defined by the packaging law.

Runtime module descriptors MAY be defined for runtime-relevant packages in these layers:

```text
core
platform
integrations
presets
enterprise
```

Tooling-only packages MUST NOT be described as runtime modules.

In particular, packages under the `devtools` layer are not runtime modules.

## Runtime module dependency metadata

Runtime module dependency metadata is the canonical input for Kernel-owned ModulePlan graph resolution.

The canonical runtime graph Composer metadata fields are:

```text
extra.coretsia.requires
extra.coretsia.conflicts
```

`extra.coretsia.requires` is the canonical module dependency metadata source.

`extra.coretsia.conflicts` is the canonical module conflict metadata source.

The optional compile-time package-config declaration is:

```text
extra.coretsia.defaultsConfigPath
```

It declares the owning runtime package default-config file for Kernel compile-time config source-location construction.

`defaultsConfigPath` is not a dependency edge, provider declaration, module identity input, runtime `ModulePlan` field, or physical filesystem install path.

`extra.coretsia.requires` and `extra.coretsia.conflicts` MUST contain runtime module ids only.

They MUST NOT contain:

- Composer package names;
- packages whose `extra.coretsia.kind` is `library`;
- compile-time-only package dependencies;
- external vendor package names;
- PHP extension names;
- PSR package names;
- filesystem paths.

Composer package-level `require` and `conflict` are package installation/build constraints.

Composer package-level `require` and `conflict` MUST NOT be treated as runtime module graph edges unless the dependency is explicitly represented in `extra.coretsia.requires` or `extra.coretsia.conflicts`.

Missing `extra.coretsia.requires` is equivalent to an empty list.

Missing `extra.coretsia.conflicts` is equivalent to an empty list.

`extra.coretsia.requires` MUST be absent or a list of valid module ids.

`extra.coretsia.conflicts` MUST be absent or a list of valid module ids.

Duplicate module ids in `requires` or `conflicts` MUST be collapsed deterministically.

Exported `requires` and `conflicts` lists MUST be sorted by byte-order `strcmp`.

A module MUST NOT require itself.

A module MUST NOT conflict with itself.

A module MUST NOT list the same target module id in both `requires` and `conflicts`.

Invalid dependency metadata MUST be rejected by the owner package that reads Composer metadata.

For Kernel Composer metadata discovery, invalid dependency metadata is a deterministic module manifest error.

Runtime dependency metadata MUST NOT expose:

- filesystem paths;
- Composer raw payloads;
- install paths;
- generated artifact paths;
- environment-specific values;
- secrets or PII.

## Runtime container provider metadata

The canonical Composer metadata field for compile-time container providers is:

```text
extra.coretsia.providers
```

This field is optional.

Missing `extra.coretsia.providers` is equivalent to an empty list.

When present, the value MUST:

- be a PHP/JSON list;
- contain only strings;
- contain only non-empty safe single-line FQCN values;
- contain only values of at most 512 bytes;
- use non-leading-backslash class names;
- preserve declaration order;
- reject duplicate provider classes within that module's provider list using
  case-insensitive ASCII class-name identity.

Provider class values MUST NOT contain:

- leading or trailing whitespace;
- CR or LF;
- control characters;
- filesystem paths;
- `::`;
- callable-array shapes;
- service instances;
- closures;
- Composer package names.

The canonical location for a non-empty normalized provider list is:

```text
ModuleDescriptor::metadata()['providers']
```

A missing or explicitly empty provider list MAY be represented by an absent `providers` metadata key and MUST be consumed as an empty list.

The list order is semantic.

Therefore:

- provider classes MUST NOT be sorted;
- provider classes MUST NOT be treated as a string set;
- duplicate collapse MUST NOT silently change the list;
- duplicate provider classes within one module's provider list MUST fail deterministic manifest validation;
- duplicate provider classes across different enabled modules are not a manifest-shape failure and MUST be rejected later by Kernel provider-plan resolution.

This differs intentionally from:

```text
metadata.requires
metadata.conflicts
```

which are canonical module-id sets and remain duplicate-collapsed and sorted by byte-order `strcmp`.

Provider metadata does not authorize contracts code to load classes, instantiate providers, inspect interfaces, or execute provider definitions.

Class existence, instantiability, declarative-provider compatibility, global duplicate detection, and module/provider plan ordering are Kernel-owned compile-time policies defined by ADR-0024.

## Console provider metadata

The canonical Composer metadata field for potential Console command-provider contributions is:

```text
extra.coretsia.consoleProviders
```

This field is optional. An absent field or an explicitly empty list declares no Console contributions.

When present, its value MUST be a PHP/JSON list of records containing exactly:

```text
providerClass
availability
```

The canonical record shape is:

```text
array{
    providerClass: string,
    availability: 'enabled'|'installed-project'
}
```

`providerClass` MUST satisfy the same safe FQCN grammar, length limit, and case-insensitive ASCII duplicate identity rules as runtime `providers`.

`availability` MUST be exactly one of:

- `enabled`: contribution admitted through actual owner-module enablement in successfully resolved project target plans.
- `installed-project`: project-operation contribution admitted through validated physically installed module declarations, independently of runtime-module enablement.

Missing or extra record keys, unsupported availability values, invalid provider identities, explicit `null`, duplicate provider classes, or a provider class declared in both `providers` and `consoleProviders` of the same module MUST fail through `ModuleManifestInvalidException::providersInvalid()`.

Provider class duplication is checked using case-insensitive ASCII class-name identity, independently of the declared availability value.

Declaration order MUST be retained exactly. Records MUST NOT be sorted, collapsed, or inferred from runtime provider declarations.

A non-empty normalized list is stored under:

```text
ModuleDescriptor::metadata()['consoleProviders']
```

An absent or empty declaration list is consumed as an empty list. The generic descriptor metadata normalization preserves record-list order and sorts each record's map keys canonically.

These declarations are validated by the manifest reader and interpreted by the Kernel provider-planning owner. `ModuleDescriptor` remains a generic immutable metadata contract.

## Console contribution availability

Physical installation, runtime-module enablement, and Console contribution availability are independent:

- Physical installation is represented by validated installed `ModuleManifest` entries.
- Runtime-module enablement is represented by the resolved target-local `ModulePlan`.
- Console contribution availability is determined by validated installed declarations and the canonical Console provider composition policy.

Console composition uses effective project membership, including the mandatory Console source host, together with successfully resolved target-local module plans derived from the same Bootstrap source snapshot and installed manifest.

An expected non-Console target-local resolution failure excludes that target's plan from the successful-plan projection without removing its effective project membership. Shared manifest failures and invalid Console resolution remain fail-closed.

For each installed module declaring `consoleProviders`:

- An `enabled` declaration is admitted only when its owner module is enabled by at least one successfully resolved project target plan and is not explicitly excluded from the Console runtime plan.
- An `installed-project` declaration is admitted independently of the owner's enabled target set and independently of Console runtime-module exclusion.
- An admitted declaration retains its actual owner module identity and actual successful owner-enabled target membership. An installed-project contribution MAY have an empty enabled target set.
- An owner shared across multiple target plans contributes each admitted declaration only once.

Console contribution groups are ordered by canonical module id, using byte-order `strcmp`, and retain their admitted provider declaration order.

The canonical `ContainerProviderPlan` combines these groups after the selected Console runtime-module providers and before selected application-owned providers.

Contribution declarations do not add runtime roots, dependency or conflict edges, foreign package default-config sources, foreign application providers, or physical package retention policy.

Non-Console provider composition remains target-local and does not admit Console contribution declarations.

Manifest discovery and eligibility calculation MUST NOT instantiate providers, scan package or application source directories for commands, or boot another target's runtime container.

Class admission, provider definition safety, global duplicate detection among admitted providers, and executable command applicability remain governed by `docs/ssot/runtime-container-definitions.md` and `docs/ssot/tags.md`.

## Application-owned provider composition boundary

`extra.coretsia.providers` describes container definition providers owned by installed runtime packages.

A consuming application MAY separately declare application-owned container definition providers through:

```text
<applicationRoot>/apps/providers.php
```

Application-owned providers are not runtime modules.

They MUST NOT be represented as:

- `ModuleId` values;
- `ModuleDescriptor` entries;
- `ModuleManifest` entries;
- `ModulePlan` entries;
- canonical preset roots;
- `moduleOverrides` entries;
- runtime module dependency or conflict edges;
- release installation catalog entries.

Application provider composition MUST NOT alter runtime module discovery, target-local module selection, required dependency closure, or physical Composer installation planning.

Application-owned provider declarations are a separate compile-time provider-planning input.

They are combined with package-owned providers through the existing canonical `ContainerProviderPlan`, using the same `ModuleResolution` snapshot and the application target selected by `ModulePlan::app()`.

Application providers participate after all enabled target-local module providers and, for Console, after all admitted Console contribution providers. They retain their exact selected-target declaration order.

No application provider metadata is added to Composer manifests or runtime module descriptors.

The canonical application provider declaration, admission, ordering, and definition contribution policy is referenced through:

```
docs/ssot/runtime-container-definitions.md
```

The target-aware provider-plan snapshot and ordering contract is defined in:

```
docs/adr/ADR-0024-kernel-module-plan-resolution.md
```

## Kernel ModulePlan output invariants

`ModuleManifest` in `core/contracts` is the immutable installed-module discovery snapshot. It is not the Kernel-generated `module-manifest@1` artifact, which contains the resolved `ModulePlan::toArray()` payload. No separate runtime installed-manifest type is introduced.

`ModePreset` is namespace-owned policy source data. Kernel-internal compile-host `ModuleSelection` is the unique effective runtime selection input to Phase B; it has canonical, unique, `strcmp`-sorted, disjoint `roots` and `excluded` collections. `ModuleGraphResolver` reads the installed `ModuleManifest` and `ModuleSelection` only. Selected roots must exist; required dependency closure is preserved; excluded transitive dependencies fail even if not installed; all installed descriptors are validated before graph-policy failure selection.

Kernel-owned `ModulePlan` exports exactly:

```text
app
enabled
excluded
modules
schemaVersion
topologicalOrder
```

`ModulePlan::SCHEMA_VERSION` is `1`. `enabled` and `excluded` are sorted, unique and disjoint; `topologicalOrder` contains each enabled module exactly once, in dependency-first graph order, and `modules` contains exactly the enabled entries. The plan does not carry provider class lists, provider instances, provider-order indexes, complete installed `ModuleManifest`, preset source metadata, filesystem paths, or compile-host services.

Each `ModulePlanEntry` exports exactly:

```text
composerName
conflicts
moduleId
requires
```

Entries describe enabled runtime modules and their canonical dependency metadata only.

Runtime provider metadata and Console contribution declarations remain available through the installed manifest of the same `ModuleResolution` snapshot. `ContainerProviderPlanResolver` consumes the target-local plan and, for Console composition, the effective project membership and successful-plan projection at compile time.

Neither contribution admission nor command availability changes the target-local enabled set, module entries, dependency edges, conflict edges, or exported `ModulePlan` shape.

Provider-planning context, command origins, effective project membership, and cross-target plan projections MUST NOT be serialized into the `module-manifest@1` payload.

Detailed failure precedence and deterministic graph resolution are defined in:

```text
docs/adr/ADR-0024-kernel-module-plan-resolution.md
docs/adr/ADR-0025-kernel-conflicts-exclusion-policy.md
```

## Installation catalog, installed ModuleManifest, and per-target ModulePlan

Coretsia uses three different module structures at different lifecycle stages:

```text
ReleaseInstallationCatalog
    = package-distributed pre-install planning data

ModuleManifest
    = validated installed runtime module metadata from Composer

ModulePlan
    = resolved enabled runtime graph for one explicit application target
```

The installation catalog is a versioned `core/kernel` package resource. It maps canonical `ModuleId` values to Composer package identities and validated module dependency/conflict edges before optional packages are installed. It is not installed-state discovery and MUST NOT contain repository source paths.

`ModuleManifest` describes what is actually installed in the current Composer environment. Runtime/compile-host installed discovery MUST use Composer installed metadata and MUST NOT substitute the installation catalog for the installed manifest.

`ModulePlan` is target-local. It is resolved from one effective `ModuleSelection` and validated graph entries. Physical packages present for another target or as Composer transitive dependencies MUST NOT expand a target's enabled runtime modules automatically.

DependencySync uses the installation catalog to derive an immutable `ProjectPackagePlan`, executes explicitly authorized Composer effects, then verifies every selected target against the fresh installed `ModuleManifest`.

## Runtime metadata and tooling package-index boundary

Repository package-index tooling is tooling-only and MUST NOT become a runtime manifest source or a consumer installation-planning catalog.

Runtime manifest construction MUST use installed Composer metadata through `ManifestReaderInterface`.

Runtime code MUST NOT consume generated repository package-index artifacts.

The canonical runtime module identity is:

```text
extra.coretsia.moduleId
```

Composer metadata MAY additionally provide:

```text
extra.coretsia.requires
extra.coretsia.conflicts
extra.coretsia.providers
extra.coretsia.consoleProviders
extra.coretsia.defaultsConfigPath
```

When a runtime manifest reader consumes those Composer fields, it MUST normalize them into the canonical `ModuleDescriptor` / manifest model.

The canonical semantics are:

- `moduleId`: validated canonical `<layer>.<slug>` module identity;
- `requires`: duplicate-collapsed and `strcmp`-sorted module-id set;
- `conflicts`: duplicate-collapsed and `strcmp`-sorted module-id set;
- `providers`: duplicate-free declaration-ordered FQCN list;
- `consoleProviders`: duplicate-free declaration-ordered records containing exactly `providerClass` and `availability`;
- `defaultsConfigPath`: optional validated logical package-relative `config/<root>.php` string.

Repository package-index fields such as physical `path` are tooling/build metadata.

Physical package paths MUST NOT be required by contracts consumers at runtime and MUST NOT be exported as runtime module descriptor paths.

## Descriptor boundary

`ModuleDescriptor` is a contracts descriptor/value object.

It is not a DTO-marker class by default.

Descriptor invariants are governed by this SSoT and contracts shape rules, not DTO gate rules.

A descriptor MAY be opted into DTO policy only through an explicit canonical policy decision; absent such a decision, `ModuleDescriptor` MUST be treated as a contracts VO.

The canonical exported descriptor shape is the array returned by:

```text
ModuleDescriptor::toArray()
```

The scalar/json-like field restriction applies to the exported descriptor shape, not to all internal VO implementation fields.

Internal VO fields, such as `ModuleId`, MAY exist inside `ModuleDescriptor`.

Internal VO fields MUST be exported only through stable scalar/json-like descriptor fields such as:

```text
moduleId
layer
slug
```

The exported descriptor shape MUST NOT expose PHP object identity, service instances, runtime wiring objects, or implementation-only VO instances.

## Descriptor schema version

A module descriptor MUST expose a schema version.

The initial descriptor schema version is:

```text
1
```

Schema version policy:

- schema version MUST be an integer;
- schema version MUST be positive;
- schema version MUST change only when descriptor shape compatibility changes;
- adding optional metadata keys does not necessarily require a schema version bump;
- changing canonical module-id identity or grammar requires a schema version bump and a major policy review;
- removing or changing the meaning of required descriptor fields requires a schema version bump.

## Descriptor required fields

A module descriptor MUST have these logical fields:

```text
schemaVersion
moduleId
layer
slug
```

The descriptor MUST satisfy this invariant:

```text
moduleId === layer + "." + slug
```

`moduleId` is the canonical identity field.

`layer` and `slug` MUST be derived from or validated against `moduleId`.

The descriptor MUST reject conflicting `moduleId`, `layer`, or `slug` values.

## Descriptor optional fields

A descriptor MAY expose optional metadata fields, including:

```text
composerName
packageKind
moduleClass
capabilities
metadata
```

Optional fields MUST NOT affect canonical module identity.

Optional fields MUST NOT be required for a package to have a valid module identity.

Runtime module dependency metadata, when provided by a manifest reader, MUST be stored under descriptor metadata keys:

```text
requires
conflicts
```

Compile-time provider metadata, when provided by a manifest reader, MUST be stored under the independent descriptor metadata keys:

```text
providers
consoleProviders
```

Package default-config metadata, when provided by a manifest reader, MUST be stored under:

```text
metadata.defaultsConfigPath
```

When present, `metadata.defaultsConfigPath` MUST be a non-empty string with exact form:

```text
config/<root>.php
```

where `<root>` MUST match:

```text
[a-z][a-z0-9_]*
```

and `<root>` MUST NOT equal:

```text
roots
```

Valid examples:

```text
config/kernel.php
config/foundation.php
config/problem_details.php
```

Invalid examples:

```text
resources/kernel.php
config/foo/kernel.php
config/roots.php
config/Kernel.php
config/problem-details.php
```

A missing `metadata.defaultsConfigPath` means the module contributes no package default-config root.

`metadata.defaultsConfigPath` MUST NOT contain or imply a Composer installation path.

`metadata.providers` MUST be a declaration-ordered list of safe provider FQCN strings.

Missing `metadata.providers` MUST be treated as an empty provider list by its Kernel planning owner.

`metadata.consoleProviders` MUST be a declaration-ordered list of validated records containing exactly `providerClass` and `availability`.

Missing `metadata.consoleProviders` MUST be treated as an empty declaration list by its Kernel planning owner.

Neither the `providers` nor `consoleProviders` metadata key may affect module identity, module selection, dependency closure, conflict detection, or `ModulePlan` exported shape.

`metadata.requires` MUST be a deterministic list of module id strings.

`metadata.conflicts` MUST be a deterministic list of module id strings.

Missing `metadata.requires` MUST be treated as an empty list by graph resolution owners.

Missing `metadata.conflicts` MUST be treated as an empty list by graph resolution owners.

The `requires` and `conflicts` metadata keys MUST NOT affect canonical module identity.

## Descriptor textual input policy

`ModuleDescriptor` textual exported values MUST be validated exactly as supplied.

`ModuleDescriptor` MUST NOT trim, collapse, lowercase, uppercase, or otherwise remove whitespace from descriptor optional strings, capability strings, metadata keys, or metadata string values before validation.

Optional descriptor strings include:

```text
composerName
packageKind
moduleClass
```

Optional descriptor strings MUST be either `null` or non-empty safe single-line strings.

Optional descriptor strings MUST NOT contain leading whitespace, trailing whitespace, CR, LF, NUL, unsafe control characters, or environment-specific bytes.

Capability strings MUST be non-empty safe single-line strings.

Capability strings MUST NOT contain leading whitespace, trailing whitespace, CR, LF, NUL, unsafe control characters, or environment-specific bytes.

Capability duplicate collapse and sorting are deterministic set canonicalization only.

Capability canonicalization MUST NOT trim, collapse, lowercase, uppercase, or otherwise change capability string values.

Metadata keys MUST be non-empty safe single-line strings.

Metadata keys MUST NOT contain CR, LF, NUL, or unsafe control characters.

Metadata string values MUST be safe strings.

Metadata string values MUST NOT contain NUL or unsafe control characters.

Metadata string values MAY contain ordinary spaces when those spaces are part of the safe value.

## Descriptor exported shape

The canonical exported descriptor shape is `ModuleDescriptor::toArray()`.

The exported descriptor shape MUST contain only deterministic scalar/json-like values.

Allowed exported descriptor value types are:

- `null`
- `bool`
- `int`
- `string`
- list of allowed values
- map with string keys and allowed values

The exported descriptor shape MUST NOT contain:

- PHP objects
- closures
- resources
- streams
- filesystem handles
- service instances
- runtime wiring objects
- implementation-only VO instances

For `ModuleDescriptor`, the exported descriptor shape MUST include these fields:

```text
schemaVersion
moduleId
layer
slug
composerName
packageKind
moduleClass
capabilities
metadata
```

The canonical top-level exported key order for `ModuleDescriptor::toArray()` is deterministic and sorted by byte-order `strcmp`:

```text
capabilities
composerName
layer
metadata
moduleClass
moduleId
packageKind
schemaVersion
slug
```

Tests MUST treat this key order as part of the descriptor shape contract.

The `moduleId`, `layer`, and `slug` fields MUST be exported as strings.

The `schemaVersion` field MUST be exported as an integer.

The `composerName`, `packageKind`, and `moduleClass` fields MUST be exported as either non-empty strings or `null`.

The `capabilities` field MUST be exported as a deterministic list of strings.

Capabilities are a stable string set at descriptor-export level:

- duplicate capability strings MUST be collapsed;
- each capability MUST be a non-empty safe single-line string;
- capability strings MUST NOT contain leading whitespace, trailing whitespace, CR, LF, NUL, unsafe control characters, or environment-specific bytes;
- exported capabilities MUST be sorted by byte-order `strcmp`;
- capability sorting and duplicate collapse MUST NOT change the capability string values themselves.

The `metadata` field MUST be exported as a deterministic metadata map.

The exported descriptor shape MUST be stable across operating systems, process locales, filesystem ordering, Composer package ordering, and repeated runs.

## Descriptor metadata shape

Descriptor metadata MUST be JSON-like and deterministic.

The root `metadata` value MUST be a map with string keys.

An empty metadata map is allowed.

A non-empty list MUST NOT be used as the root metadata value.

Metadata map keys MUST be non-empty safe single-line strings.

Metadata map keys MUST NOT contain CR, LF, NUL, or unsafe control characters.

Metadata string values MUST be safe strings.

Metadata string values MUST NOT contain NUL or unsafe control characters.

Metadata validation MUST NOT trim, collapse, lowercase, uppercase, or otherwise remove whitespace from metadata keys or metadata string values before validation.

Allowed metadata value types are:

- `null`
- `bool`
- `int`
- `string`
- list of allowed metadata values
- map with string keys and allowed metadata values

Recursive metadata normalization MUST:

- sort map keys by byte-order `strcmp`;
- preserve list element order exactly;
- never sort a list merely because its elements are strings.

This distinction is required because some lists are canonical sets while other lists carry semantic declaration order.

Descriptor metadata MUST NOT contain:

- floating-point values
- PHP objects
- closures
- resources
- streams
- filesystem handles
- service instances
- runtime wiring objects

When descriptor metadata contains runtime module graph keys:

```text
requires
conflicts
```

their values MUST be lists of valid module id strings.

When descriptor metadata contains:

```text
providers
```

its value MUST be a list of safe provider FQCN strings.

When descriptor metadata contains:

```text
consoleProviders
```

its value MUST be a declaration-ordered list of records containing exactly a safe `providerClass` FQCN and an `availability` value of `enabled` or `installed-project`.

When descriptor metadata contains:

```text
defaultsConfigPath
```

its value MUST be the already-validated logical package-relative string `config/<root>.php`, with `<root>` matching `[a-z][a-z0-9_]*` and `<root> != roots`.

For `providers`:

- declaration order is semantic;
- list order MUST be preserved;
- sorting is forbidden;
- duplicates are invalid;
- the list MUST NOT contain provider instances or callable values.

For `consoleProviders`:

- declaration order is semantic;
- list order MUST be preserved;
- duplicate provider class identities are invalid;
- provider class identities MUST NOT overlap with runtime `providers` within the same module;
- the availability value MUST NOT be inferred or defaulted;
- records MUST NOT contain provider instances, callable values, dependency declarations, runtime configuration, or target membership.

For `requires` and `conflicts`, metadata values are deterministic module-id sets:

- duplicate module ids MUST be collapsed;
- exported module ids MUST be sorted by byte-order `strcmp`;
- list order from Composer metadata is not semantic;
- values MUST NOT be Composer package names;
- values MUST NOT be filesystem paths;
- values MUST NOT be external vendor package names.

Descriptor metadata producers MUST NOT store raw Composer package payloads in `metadata`.

Descriptor metadata producers MUST NOT store Composer install paths in `metadata`.

Floating-point values are intentionally forbidden in descriptor metadata.

If a future owner needs decimal values, they MUST be represented as strings with a documented format.

Descriptor metadata MUST NOT be used to expose sensitive or environment-specific values, including:

- absolute paths
- raw environment values
- credentials
- tokens
- private keys
- request bodies
- response bodies
- cookies
- authorization headers
- private customer data

Descriptor metadata validation is structural.

Secret, path, and customer-data redaction rules are security policy requirements. They MUST be enforced by the producing owner package before descriptor construction.

## Exported array ordering

Any descriptor method that exports an array-like map MUST return deterministic output.

Map ordering rule:

```text
sort string keys recursively by byte-order strcmp
```

List ordering rule:

```text
preserve list order when the list order has semantic meaning
```

Set ordering rule:

```text
sort stable string sets by byte-order strcmp
```

The exported descriptor shape MUST be stable across operating systems.

## Module manifest

`ModuleManifest` is the contracts-level wrapper for installed module descriptors.

It is not a generated artifact and is not a runtime discovery implementation.

It MUST contain only `ModuleDescriptor` instances.

It MUST reject duplicate module ids.

It MUST expose descriptors in deterministic order:

```text
moduleId ascending using byte-order strcmp
```

The canonical manifest schema version is:

```text
1
```

The canonical accessor shape is:

```text
schemaVersion(): int
modules(): list<ModuleDescriptor>
ids(): list<string>
has(string $moduleId): bool
get(string $moduleId): ?ModuleDescriptor
toArray(): array
```

`has()` and `get()` MAY normalize lookup input through `ModuleId` ASCII-only lowercase normalization rules.

`has()` and `get()` MUST NOT trim lookup input.

Lookup ids with leading whitespace, trailing whitespace, inner whitespace, or otherwise invalid module id shape MUST be treated as absent.

Invalid lookup ids MUST be treated as absent.

### ModuleManifest exported shape

`ModuleManifest::toArray()` MUST return a deterministic scalar/json-like shape.

The canonical top-level exported key order is:

```text
moduleIds
modules
schemaVersion
```

Field meanings:

| field           | meaning                                             |
|-----------------|-----------------------------------------------------|
| `moduleIds`     | Installed module ids sorted by byte-order strcmp.   |
| `modules`       | Installed module descriptors exported by `toArray`. |
| `schemaVersion` | Manifest schema version.                            |

The exported manifest shape MUST NOT expose PHP objects, service instances, runtime wiring objects, closures, resources, filesystem handles, absolute paths, secrets, raw environment values, or implementation-only VO instances.

## Manifest reader port

`ManifestReaderInterface` is a contracts port for reading the installed module manifest.

The canonical interface shape is:

```text
read(): ModuleManifest
```

It MUST expose installed module descriptors without prescribing the implementation source.

A manifest reader implementation MAY read from:

- Composer metadata
- generated Kernel artifact
- another future owner-defined source

When a manifest reader implementation reads Composer metadata, it MAY consume `extra.coretsia` fields.

`ComposerManifestReader` MUST consume `extra.coretsia.defaultsConfigPath` when present.

It MUST validate the exact `config/<root>.php` grammar before storing the value as:

```text
ModuleDescriptor::metadata()['defaultsConfigPath']
```

Invalid `defaultsConfigPath` metadata MUST use the existing deterministic metadata failure boundary:

```text
ModuleManifestInvalidException::coretsiaMetadataInvalid()
```

When a manifest reader implementation consumes Composer runtime module graph metadata, it MUST normalize:

```text
extra.coretsia.requires
extra.coretsia.conflicts
```

into:

```text
ModuleDescriptor.metadata()['requires']
ModuleDescriptor.metadata()['conflicts']
```

as deterministic lists of module id strings.

When a manifest reader implementation consumes Composer provider metadata, it MUST independently normalize `extra.coretsia.providers` as an ordered runtime provider list and `extra.coretsia.consoleProviders` as an ordered Console provider declaration list.

Non-empty normalized lists MUST be stored under their corresponding keys:

```text
ModuleDescriptor::metadata()['providers']
ModuleDescriptor::metadata()['consoleProviders']
```

Absent or explicitly empty lists MAY be represented by absent descriptor metadata keys and MUST be consumed as empty lists.

Both lists MUST preserve declaration order exactly.

The manifest reader MUST validate Console declaration records and provider class identities, including duplication within the Console declaration list and overlap with the same module's runtime provider list.

Invalid Console provider metadata MUST fail through `ModuleManifestInvalidException::providersInvalid()`.

The manifest reader MUST NOT sort provider FQCNs, instantiate provider classes, evaluate command availability, or reinterpret provider metadata as runtime module dependency metadata.

Manifest reader contracts MUST NOT expose Composer raw payloads.

Manifest reader contracts MUST NOT expose Composer install paths.

A manifest reader implementation MUST NOT be required by contracts to perform filesystem scanning.

The contracts package MUST NOT implement a concrete manifest reader.

## Manifest reader ordering

`ManifestReaderInterface::read()` MUST return a `ModuleManifest`.

The returned manifest MUST expose module descriptors sorted by:

```text
moduleId ascending using byte-order strcmp
```

This ordering MUST be stable across:

- Linux
- Windows
- macOS
- different filesystems
- different Composer repository ordering
- different process locales

Manifest descriptor ordering and nested provider-list ordering are independent.

The manifest MUST expose module descriptors in module-id order.

Within each descriptor:

```text
metadata.providers
metadata.consoleProviders
```

each list MUST retain its original declared provider order independently.

Sorting manifest modules MUST NOT reorder provider lists.

## Metadata-only discovery

Module discovery is metadata-only from the perspective of contracts.

Contracts define the shape and port semantics. They do not define or require:

- filesystem scan
- package directory traversal
- Composer file parsing
- runtime DI registration
- Kernel boot sequence
- module lifecycle execution

The Kernel owner package implements concrete Composer-backed module discovery while the contracts-level port remains discovery-source-neutral.

Kernel-owned Composer metadata discovery MAY read installed Composer metadata.

Kernel-owned Composer metadata discovery MUST NOT scan package directories to discover modules.

Kernel-owned Composer metadata discovery MUST NOT instantiate module classes to discover modules.

Kernel-owned Composer metadata discovery MUST NOT derive module identity from filesystem paths.

Kernel-owned Composer metadata discovery MUST read canonical runtime module identity from:

```text
extra.coretsia.moduleId
```

`extra.coretsia.moduleId` MUST be validated before descriptor construction.

Kernel-owned Composer metadata discovery MAY normalize runtime graph and compile-time declaration metadata from:

```text
extra.coretsia.requires
extra.coretsia.conflicts
extra.coretsia.providers
extra.coretsia.consoleProviders
extra.coretsia.defaultsConfigPath
```

into descriptor metadata keys:

```text
requires
conflicts
providers
consoleProviders
defaultsConfigPath
```

`defaultsConfigPath` is metadata-only logical package-relative information.

Composer discovery MUST NOT resolve or export package installation paths through `ModuleDescriptor` or `ModulePlan`.

Physical install-root resolution belongs to the later compile-host boundary:

```text
ConfigSourceLocationBuilder
  -> ComposerPackageInstallPathResolver
```

The ownership chain is therefore:

```text
ModuleDescriptor metadata
  -> logical defaults declaration only

ModulePlan
  -> remains path-free

ConfigSourceLocationBuilder
  -> physical location handoff
```

Kernel-owned Composer discovery MUST preserve the declaration order of `providers` and `consoleProviders`. Canonical module-id set sorting applies to `requires` and `conflicts`, not to provider declaration lists.

Kernel-owned Composer metadata discovery MUST NOT expose Composer raw payloads, Composer install paths, filesystem layout, secrets, or PII through `ModuleDescriptor`, `ModuleManifest`, diagnostics, or generated ModulePlan inputs.

## Module interface

`ModuleInterface` is a minimal module contract.

A module implementing this interface MUST expose:

```text
descriptor(): ModuleDescriptor
```

`ModuleInterface` MUST NOT require runtime boot, DI registration, HTTP integration, filesystem access, or side effects.

## Capability marker policy

The module capability namespace is:

```text
Coretsia\Contracts\Module\Capability
```

`CapabilityInterface` is a marker interface.

Capability marker interfaces MUST NOT contain logic.

Capability marker interfaces SHOULD be used only to express stable, contracts-level capabilities.

## Contracts dependency policy

The module contracts MUST remain format-neutral.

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

## Security and redaction

Contracts MUST NOT require storing secrets.

Descriptor and manifest metadata MUST NOT expose:

- `.env` values
- credentials
- tokens
- private keys
- cookies
- authorization headers
- request or response bodies
- private customer data
- absolute local paths

Descriptor and manifest metadata MUST NOT expose Composer raw payloads.

Descriptor and manifest metadata MUST NOT expose Composer install paths.

Runtime graph metadata stored under `requires` and `conflicts` MUST contain only module id strings.

Compile-time provider metadata stored under `providers` MUST contain only safe provider FQCN strings. Metadata stored under `consoleProviders` MUST contain only validated declaration records with a safe provider FQCN and canonical availability value.

Provider metadata MUST NOT contain:

- provider objects;
- callable values;
- constructor arguments;
- config values;
- filesystem paths;
- env values;
- secrets;
- endpoints;
- runtime payloads.

Secret-backed runtime behavior belongs to runtime owner packages, not to contracts descriptors.

## DependencySync boundary

Physical package planning and installed runtime planning share module identities and graph semantics but not data sources.

DependencySync MAY use the package-distributed installation catalog before Composer. After Composer, verification MUST use current installed metadata in a fresh process and resolve one `ModulePlan` per explicit target.

Composer package dependency edges remain Composer solver input. Runtime selected modules remain `ModuleGraphResolver` policy. One MUST NOT be inferred from the other.

Runtime provider declarations and Console contribution declarations are not installation-catalog module fields or approved dependency identity inputs.

Neither an enabled contribution nor an installed-project contribution independently selects or retains a Composer package. Installed-project contribution availability ends when its owning package is no longer physically installed.

The normative synchronization lifecycle is defined in `docs/ssot/application-dependency-sync.md`.

## Non-goals

This SSoT does not define:

- Kernel module discovery implementation
- Composer manifest reader implementation
- Composer runtime API integration details
- filesystem scanning
- generated artifact schema for Kernel module plans
- DI tags
- runtime service registration
- module boot lifecycle
- CLI debug command behavior
- HTTP behavior
- PSR-7 integration
- Kernel `ModuleResolution` implementation
- `ContainerProviderPlan` implementation
- provider class loading or reflection
- provider instantiation
- provider definition execution
- production artifact compiler orchestration
