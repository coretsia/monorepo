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

# Artifacts and Fingerprint Behavior (SSoT)

```yaml
owner: core/kernel
```

This document is the canonical SSoT for Kernel-owned artifact production behavior, deterministic fingerprint input behavior, fingerprint exclusions, and cache verification linkage.

It intentionally does not redefine the global artifact envelope, artifact header fields, deterministic serialization law, or artifact registry rows. Those are owned by `docs/ssot/artifacts.md`.

## Goal

A single Kernel-owned SSoT defines how `core/kernel` builds, fingerprints, publishes, reads, validates, and verifies Kernel-owned immutable artifact generations without duplicating the global artifact registry, generation SSoT, or envelope law.

## Authority Boundary (MUST)

This document owns only Kernel-side behavior for:

- Kernel artifact production orchestration;
- linkage from artifact compilation to immutable generation publication;
- linkage from cache verification to current-generation location and validation;
- Kernel artifact output path policy;
- Kernel artifact builder responsibilities;
- Kernel fingerprint input construction;
- Kernel fingerprint exclusion policy;
- Kernel cache verification linkage;
- Kernel artifact/fingerprint/container-compile/generation/cache service wiring constraints.

This document MUST NOT redefine:

- immutable generation layout and pointer schema owned by `docs/ssot/artifact-generations.md`;
- the canonical artifact envelope shape;
- canonical artifact header fields;
- canonical artifact registry rows;
- global deterministic serialization law;
- global observability metric catalog or label allowlist;
- ownership of non-Kernel artifacts such as `routes@1`.

Those rules remain owned by their canonical SSoT documents.

## Invariants (MUST)

- Kernel-owned artifacts MUST remain compatible with the global artifact envelope and deterministic serialization law defined by `docs/ssot/artifacts.md`.
- Kernel-owned artifact identities MUST use the canonical registry entries from `docs/ssot/artifacts.md`.
- Kernel artifact production MUST NOT introduce alternative envelope forms.
- Kernel artifact production MUST NOT redefine header semantics.
- Kernel artifact production MUST NOT add registry rows in this document.
- Kernel artifact production MUST NOT produce artifacts owned by other packages.
- Production artifact compilation MUST publish one immutable generation.
- Production artifact compilation MUST NOT independently write the three active flat artifacts.
- The active generation MUST change only through the generation publication protocol.
- Cache verification MUST locate and validate the selected immutable generation.
- Artifact-only runtime and proc Worker children MUST consume one generation selected through `current` from the same canonical artifact root.
- `routes@1` MUST NOT be produced by `core/kernel`; it is owned by `platform/routing`.
- Kernel artifacts MUST be deterministic and rerun-no-diff for the same logical inputs.
- Kernel artifact location MUST be resolved during Bootstrap Phase A.
- `BootstrapConfig::artifactsCacheDir()` MUST be the only resolved artifact cache directory consumed by Kernel artifact path services.
- ConfigKernel Phase B and compiled `config@1` MUST NOT re-resolve or override artifact location.
- The resolved artifact output location itself MUST NOT be serialized into Bootstrap fingerprint identity or configured fingerprint policy solely because it is the selected output directory.
- Changing only `BootstrapConfig::artifactsCacheDir()`, while all separately fingerprinted config and source inputs remain unchanged, MUST NOT change artifact fingerprint identity or generated artifact bytes.
- Changing `kernel.boot.default_artifacts_cache_dir` in package config is also a fingerprinted config-source change and MAY therefore change the fingerprint through normal config provenance.
- Kernel artifacts MUST NOT embed timestamps, absolute paths, hostnames, usernames, process ids, raw env values, secrets, PII, raw payloads, raw SQL, stack traces, mtimes, permissions, owners, or filesystem-order-dependent bytes.
- Kernel fingerprint input MUST be safe, deterministic, and derived only from already-resolved Kernel inputs.
- Normal artifact compile/verify input preparation MUST be owned by `KernelArtifactOperation` and MUST begin from `BootstrapInput`.
- `ConfigSourceLocationBuilder` MUST construct one canonical `ConfigSourceSet` for each compile or verify operation.
- ArtifactCompiler and CacheVerifier consume one already-built ConfigSourceSet.
- Within one compiler or verifier operation, the exact same `ConfigSourceSet` instance MUST be supplied to `ConfigKernel` and `ConfigFingerprintInputBuilder`.
- Kernel fingerprint input MUST include a safe deterministic bucket for the canonical compiled runtime `DefinitionGraph`.
- The container-graph bucket MUST be derived from `DefinitionGraph::toArray()`, stable JSON encoding, and SHA-256.
- The raw compiled graph MUST NOT be duplicated inside fingerprint input.
- `ArtifactCompiler` and `CacheVerifier` MUST obtain the graph through the same `RuntimeContainerGraphCompiler` production path.
- Every artifact compile, cache verification, and configuration-hash operation MUST reuse one `ModuleResolution` and one `ConfigKernel::compile(...)` result for its canonical graph production.
- `RuntimeContainerGraphCompiler::compile()` MUST receive the mandatory authoritative application root from the same resolved `BootstrapConfig` used by the operation.
- `ArtifactCompiler`, `CacheVerifier`, and configuration-hash operations MUST propagate `BootstrapConfig::applicationRoot()` into the existing canonical runtime graph compiler.
- Target-local runtime provider definitions, admitted Console contribution provider definitions for Console composition, and selected application-owned provider definitions MUST participate in the same canonical `DefinitionGraph` and `containerGraph` fingerprint bucket.
- Provider-plan metadata, provider class inventories, application provider declaration paths, and source provider instances MUST NOT become separate graph fingerprint inputs.
- The same canonical `DefinitionGraph` MUST be used for both fingerprint construction and REAL `container@1` envelope construction within one operation.
- Any semantic compiled-container graph change MUST change artifact fingerprint identity.
- Repeated compilation producing the same canonical graph MUST produce the same graph bucket. The complete artifact fingerprint MUST remain identical when all canonical fingerprint inputs remain identical.
- Kernel cache verification MUST compare the expected generation against the selected immutable generation without mutating cache state.

## Kernel-Owned Artifact Set (MUST)

The runtime publication set references these Kernel-owned identities:

```text
module-manifest@1
config@1
container@1
```

Their basenames are:

```text
module-manifest.php
config.php
container.php
```

A finalized generation additionally contains:

```text
artifact-generation@1
```

with basename:

```text
generation-manifest.php
```

The generation manifest is derived from the three-artifact runtime publication set.

It is not a fourth input member of `ArtifactPublicationSet`.

The finalized generation therefore contains exactly four generated files.

`routes@1` and `routes.php` remain owned by `platform/routing`. The route artifact and its publication lock are outside the Kernel publication set, generation manifest, and generation fingerprint inputs. Kernel does not produce or verify `routes@1`. See `docs/ssot/routing-artifact.md`.

## Artifact Output Path Policy (MUST)

The Kernel artifact root is derived exclusively from:

- `BootstrapConfig::applicationRoot()`;
- `BootstrapConfig::artifactsCacheDir()`;
- `BootstrapConfig::appTarget()->value`.

The canonical artifact-root shape is:

```text
<applicationRoot>/<artifactsCacheDir>/<appTarget>
```

The canonical application-root-relative artifact-root shape is:

```text
<artifactsCacheDir>/<appTarget>
```

Generation paths below that root are owned by `ArtifactGenerationPathResolver`.

The active production layout is:

```text
<artifact-root>/
├─ generations/
│  └─ <generation-id>/
│     ├─ module-manifest.php
│     ├─ config.php
│     ├─ container.php
│     └─ generation-manifest.php
├─ current
└─ generation.lock
```

With the package fallback, the default artifact root is:

```text
var/cache/web
```

With an application override, it may instead be:

```text
var/artifacts_cache/web
```

Production compilation MUST NOT materialize the three runtime files directly below that root.

### Bootstrap Phase A Resolution (MUST)

Artifact cache directory resolution precedence is:

1. explicit `BootstrapInput::artifactsCacheDir()`;
2. bootstrap-only `config/app.php` `artifactsCacheDir`;
3. package fallback `kernel.boot.default_artifacts_cache_dir`.

The resolved result is stored in:

```text
BootstrapConfig::artifactsCacheDir()
```

`kernel.boot.default_artifacts_cache_dir` is a package fallback only.

It is not a Phase B runtime selector and must not be re-read by artifact path consumers after `BootstrapConfig` has been resolved.

The following are not artifact location sources:

```text
ConfigKernel Phase B merged config
compiled config@1
kernel.artifacts.cache_dir
```

`kernel.artifacts.cache_dir` MUST NOT be introduced.

Even when `kernel.boot.default_artifacts_cache_dir` is preserved inside merged or compiled config as ordinary config data, artifact services MUST NOT use that copy to resolve artifact paths.

### Application Override (MUST)

The application-level override belongs only to:

```text
config/app.php
```

Its key is:

```text
artifactsCacheDir
```

Example:

```php
return [
    'artifactsCacheDir' => 'var/artifacts_cache',
];
```

This file is a Bootstrap Phase A input only.

It MUST NOT participate in ConfigKernel Phase B merge.

### Artifact Cache Directory Domain (MUST)

The resolved artifact cache directory:

- MUST be a non-empty valid UTF-8 string;
- MUST be relative to `BootstrapConfig::applicationRoot()`;
- MUST use `/` separators;
- MUST be no longer than 480 bytes;
- MUST NOT be absolute;
- MUST NOT contain whitespace or control characters;
- MUST NOT contain `:`, `\`, or `//`;
- MUST NOT contain empty, `.` or `..` path segments;
- MUST NOT end a path segment with `.`;
- MUST NOT contain Windows-invalid path component characters;
- MUST NOT use Windows reserved device names;
- MUST NOT use any of these forbidden top-level segments as the artifact root:

```text
.git
.github
apps
config
public
resources
src
tests
vendor
```

The directory represents a dedicated generated-output root.

Valid examples include:

```text
var/cache
var/artifacts_cache
var/runtime/coretsia
storage/coretsia/artifacts
```

Invalid examples include:

```text
/cache
C:\cache
../cache
var/../cache
var//cache
config/artifacts
apps/artifacts
public/cache
vendor/generated
```

The declarative config rule for:

```text
kernel.boot.default_artifacts_cache_dir
```

validates the generic `relative-safe-path` shape.

The stricter portable artifact-root domain is validated by Bootstrap Phase A through `BootstrapArtifactsCacheDir`.

### `ArtifactPathResolver` Boundary (MUST)

`ArtifactPathResolver` consumes the already resolved `BootstrapConfig`.

It exposes only root-level derivation:

```text
relativeCacheDirectory()
artifactRoot()
```

`relativeCacheDirectory()` derives:

```text
<artifactsCacheDir>/<appTarget>
```

`artifactRoot()` joins that relative root to the normalized `BootstrapConfig::applicationRoot()`.

The bounded portable cache-directory domain MUST already have been validated by Bootstrap Phase A before `ArtifactPathResolver` is called.

Generation-specific path derivation MUST be delegated to:

```text
ArtifactGenerationPathResolver
```

`ArtifactPathResolver` MUST NOT:

- expose flat `module-manifest.php`, `config.php`, or `container.php` path helpers;
- expose generation-specific artifact paths;
- read Kernel config;
- re-read `kernel.boot.default_artifacts_cache_dir`;
- read `config/app.php`;
- resolve defaults or overrides;
- read files;
- write files;
- locate `current`;
- select a generation;
- validate generation contents;
- calculate fingerprints.

### Configured runtime input resolution (MUST)

`ArtifactRuntimeInputResolver` is the public Kernel facade for configured artifact runtime input resolution.

Its exact public entrypoint is:

```php
public function resolve(BootstrapInput $input): ArtifactRuntimeInput;
```

The resolver is explicitly constructed before artifact-only runtime boot.

It consumes the existing immutable `BootstrapInput` and resolves one authoritative `BootstrapConfig` through the canonical Bootstrap Phase A policy.

Package configuration is obtained through the existing Kernel package seed configuration loading boundary. The resolver MUST NOT introduce an independent package configuration loader or duplicate Bootstrap Phase A construction.

The effective artifact cache directory MUST be obtained exclusively from:

```text
BootstrapConfig::artifactsCacheDir()
```

Target-specific artifact root construction MUST be delegated exclusively to:

```text
ArtifactPathResolver::artifactRoot()
```

The resolver constructs the existing `ArtifactRuntimeInput` from:

```text
BootstrapConfig::applicationRoot()
ArtifactPathResolver::artifactRoot(BootstrapConfig)
```

Preparation, cache verification, and configured runtime startup MUST consume the same effective Bootstrap Phase A artifact location policy.

`ArtifactCompiler` and `CacheVerifier` MUST reuse their already-resolved authoritative `BootstrapConfig` when deriving the artifact root. Configuration hashing and graph compilation MUST reuse their existing prepared `BootstrapConfig` and `ModuleResolution`.

Compile-host operations MUST NOT invoke `ArtifactRuntimeInputResolver` or repeat Bootstrap Phase A resolution solely to obtain paths already derivable from their authoritative `BootstrapConfig`.

Configured runtime input resolution is a pre-runtime location-resolution operation. It MUST NOT:

- execute ConfigKernel Phase B;
- perform module discovery or module resolution;
- perform application provider planning or composition;
- compile a runtime container graph;
- inspect artifact availability or generation pointers;
- validate or select an immutable artifact generation;
- perform artifact preparation, compilation, publication, verification, repair, or cleanup;
- create, modify, or remove filesystem entries;
- search or fall back to an alternative artifact root.

The existing `BootstrapException` and package seed configuration loading failures MUST propagate unchanged. The resolver MUST NOT introduce exception normalization or a new failure taxonomy.

The resulting `ArtifactRuntimeInput` is consumed by the existing `ArtifactRuntimeBooter`, which remains the exclusive owner of immutable generation selection, generation validation, and runtime hydration.

Hosts that already own resolved runtime locations MAY continue constructing `ArtifactRuntimeInput` explicitly with its existing `applicationRoot` and `artifactRoot` inputs.

The resolver MUST NOT introduce new fingerprint inputs, artifact payload fields, runtime seeds, a location registry, a generated locator, or an alternative artifact path policy.

## Artifact Production Responsibilities (MUST)

Kernel artifact production is split into narrow services.

### `KernelArtifactOperation`

`KernelArtifactOperation` owns normal compile-host input preparation and routing for artifact compile and cache verify entrypoints.

Its canonical input preparation and operation routing flow is:

```text
BootstrapInput
  -> BootstrapSourceResolver::resolve()
  -> BootstrapSourceSnapshot
  -> project-target admission when required
  -> BootstrapConfigResolver::resolve()
  -> ModuleResolutionOrchestrator
       Console: resolveForContainerComposition()
       other AppTargets: resolve()
  -> ConfigSourceLocationBuilder::build()
  -> ConfigSourceSet
  -> ArtifactCompiler | CacheVerifier
```

The resolved `BootstrapConfig` and `EnvRepositoryInterface` MUST originate from the same authoritative `BootstrapSourceSnapshot`.

When project-target admission is required by the operation, it MUST use `BootstrapSourceSnapshot::assertProjectTarget()` before target-local configuration and module resolution.

Console artifact compilation and verification MUST use `ModuleResolutionOrchestrator::resolveForContainerComposition()` independently of whether project-target admission is required.

Console composition MUST resolve the requested Console ModulePlan through `ModuleResolutionOrchestrator::resolve()` exactly once and reuse the resulting installed `ModuleManifest` and Console ModulePlan.

Additional effective project target plans MUST be resolved independently through the canonical target-local selection and dependency-closure mechanisms against the same installed manifest and Bootstrap source snapshot.

Only successfully resolved project target plans participate in ordinary enabled Console contribution eligibility. Effective project membership remains independent of successful target-local resolution.

Expected non-Console target-local failures are isolated according to the canonical policy defined by `docs/ssot/modules-and-manifests.md`.

Non-Console artifact operations MUST use ordinary target-local `ModuleResolutionOrchestrator::resolve()` without constructing the Console project-plan projection.

Both operations MUST construct one `ConfigSourceSet` from the requested target's resolved `BootstrapConfig` and `ModuleResolution`. Package configuration sources MUST remain derived from the requested target's ModulePlan, not from the additional project target plans.

Compilation routes the prepared inputs to `ArtifactCompiler`. Verification routes the same canonical input shape to `CacheVerifier`.

`KernelOpsFacade::hashConfig()` MUST use equivalent source, target-local configuration, module resolution, and configuration-source preparation semantics when calculating the canonical container graph identity for the requested target.

Configuration hashing, compilation, and verification MUST NOT independently reload bootstrap sources, rediscover the installed manifest, or resolve the requested target again within their respective operations.

`KernelArtifactOperation` MUST NOT take ownership of artifact envelope construction, fingerprint calculation, generation publication, current-generation comparison, or verification classification.

### `ArtifactCompiler`

`ArtifactCompiler` owns deterministic expected-publication construction and the safe operation result for the generation actually published or reused.

It MUST:

- receive one resolved `ModuleResolution`;
- derive the current `ModulePlan`;
- call `ConfigKernel::compile(...)` exactly once;
- immediately inspect `$compiledConfig['validation']` returned by that call;
- when validation is failed, throw `ConfigInvalidException::fromValidationResult($compiledConfig['validation'])`;
- treat that check only as an assertion over the validation result already produced by `ConfigKernel`;
- perform the validation assertion before runtime-container graph compilation, fingerprint-input construction, fingerprint calculation, artifact envelope construction, or publication;
- compile one production runtime `DefinitionGraph`;
- pass that graph to `ConfigFingerprintInputBuilder`;
- calculate the graph-bound fingerprint;
- build the three runtime envelopes only after fingerprint calculation;
- build the REAL `container@1` envelope from the same graph;
- dump all three envelopes to canonical exact bytes;
- create one `ArtifactPublicationSet`;
- resolve the artifact root through `ArtifactPathResolver`;
- delegate filesystem publication to `ArtifactGenerationPublisher`;
- capture the `ArtifactGeneration` returned by `ArtifactGenerationPublisher::publish()`;
- return one safe summary of that published or reused generation.

It MUST NOT:

- invoke `ConfigValidator` or otherwise perform config validation again;
- catch or downgrade the `ConfigInvalidException` produced by the validation assertion;
- independently call flat production artifact writes;
- write `module-manifest.php`, `config.php`, or `container.php` directly below the artifact root;
- read `current`;
- locate the selected generation;
- decide cache clean/dirty/invalid state;
- repair finalized generations;
- emit stdout or stderr;
- expose raw config, env, payload, or filesystem path data;
- expose absolute or relative filesystem paths in its result;
- invent or hardcode publication reuse state;
- trigger reset orchestration;
- accept a raw container descriptor iterable;
- compile another graph between fingerprint and `container@1` construction;
- start or complete a UnitOfWork.

The `ArtifactCompiler` result shape is exactly:

```php
[
    'schemaVersion' => 1,
    'generationId' => '<lowercase-sha256>',
    'artifacts' => [
        [
            'identity' => 'module-manifest@1',
            'basename' => 'module-manifest.php',
        ],
        [
            'identity' => 'config@1',
            'basename' => 'config.php',
        ],
        [
            'identity' => 'container@1',
            'basename' => 'container.php',
        ],
        [
            'identity' => 'artifact-generation@1',
            'basename' => 'generation-manifest.php',
        ],
    ],
]
```

The artifact list MUST contain exactly those four entries in that order.

Each artifact entry MUST contain exactly `identity` and `basename`.

The compile result MUST NOT contain `rebuilt`, `reused`, `reason`, `counts`, `bytes`, or `path`.

`generation-manifest.php` remains derived and written by `ArtifactGenerationPublisher`. Its presence in the compile result reports the complete finalized or reused generation; it does not make the manifest a fourth input member of `ArtifactPublicationSet`.

### Kernel Artifact Builders

Kernel artifact builders produce artifact envelopes for Kernel-owned artifact identities.

Kernel artifact builders MUST use `ArtifactEnvelopeFactory` for envelope construction.

Kernel artifact builders MUST NOT:

- manually redefine the top-level envelope shape;
- read files;
- write files;
- calculate fingerprints;
- resolve artifact paths;
- validate persisted artifact files.

The Kernel artifact builders are:

- `ModuleManifestBuilder`
- `CompiledConfigBuilder`
- `CompiledContainerBuilder`

`ContainerCompiler` is not an artifact builder. It owns deterministic normalization of one ordered `ContainerDefinitionSet` into one canonical `DefinitionGraph`.

`RuntimeContainerGraphCompiler` owns production provider-definition collection, ordered definition-set merging, low-level graph compilation, and final graph-completeness validation.

Its canonical entrypoint requires the authoritative application root:

```php
public function compile(
    ModuleResolution $moduleResolution,
    array $compiledConfig,
    string $applicationRoot,
): DefinitionGraph;
```

The `applicationRoot` argument is mandatory and MUST equal `BootstrapConfig::applicationRoot()` from the same prepared operation.

`ContainerProviderPlanResolver` consumes the supplied `ModuleResolution` and authoritative application root to resolve the canonical selected-target provider plan.

Target-local runtime providers, admitted Console contribution providers, and selected application-owned providers participate in the same ordered definition-set merge and single `ContainerCompiler` invocation.

For Console composition, provider admission uses the installed manifest, effective project membership, and successful project target plan projection belonging to the supplied `ModuleResolution`.

`RuntimeContainerGraphCompiler` contributes the canonical Console command availability context, trusted declarative command origins, and normalized ordered provider identity projection through the same definition model.

Console contribution admission MUST NOT extend the requested target's runtime ModulePlan or import foreign runtime configuration.

Non-Console composition MUST remain target-local and MUST NOT include Console contribution providers or Console command availability definitions.

The canonical provider declaration, admission, origin, and ordering contract is owned by:

```text
docs/ssot/runtime-container-definitions.md
```

`CompiledContainerBuilder` receives the compiled `DefinitionGraph` and wraps its deterministic payload in the canonical Kernel artifact envelope.

`CompiledContainerBuilder` MUST emit a REAL `container@1` payload.

The `container@1` payload MUST use:

```text
kind = compiled
compiled = true
```

The `container@1` payload MUST contain the canonical compiled-container map fields:

```text
aliases
parameters
services
tags
```

`CompiledContainerBuilder` MUST NOT emit any other `kind` or `compiled` value.

### Canonical `config@1` Payload Shape (MUST)

`CompiledConfigBuilder` MUST emit a deterministic payload map with exactly these keys in byte-order:

```text
appEnv
config
configSourceFiles
envOverlayMappings
owners
sources
validation
validationSubjects
```

`CompiledConfigBuilder::PAYLOAD_KEYS` is the single implementation authority for this key set. Artifact construction, schema validation, runtime hydration, and fingerprint input construction MUST consume that same declaration.

The payload fields mean:

- `appEnv`: authoritative frozen application environment from `BootstrapConfig::appEnv()`;
- `config`: full merged global config, including user-owned/custom roots;
- `configSourceFiles`: safe source-file metadata;
- `envOverlayMappings`: safe resolved env-overlay mapping metadata;
- `owners`: safe config owner metadata;
- `sources`: canonical safe `ConfigValueSource` exports;
- `validation`: canonical `ConfigValidationResult::toArray()` export;
- `validationSubjects`: validated and unvalidated subject metadata.

`ArtifactCompiler` and `CacheVerifier` MUST explicitly supply the same resolved bootstrap environment to `CompiledConfigBuilder` for their respective operations. The environment MUST be a non-empty trimmed single-line string satisfying canonical artifact schema validation. It is payload metadata outside the merged config tree; neither merged config defaults nor env overlays may replace it.

The payload MUST NOT contain the optional structured explain result, runtime objects, raw env values in provenance metadata, or absolute source paths.

`ArtifactSchemaValidator` MUST validate the exact key set and source records before runtime hydration. The internal `ConfigValueSourceArtifactHydrator` reconstructs canonical `ConfigValueSource` instances from the `sources` list, rejects malformed or unsupported records, and preserves list order. Artifact-only boot MUST hydrate the runtime repository with these records and the merged `config` without re-running config formation or inferring provenance from values. Runtime repository semantics are owned by `docs/ssot/config-and-env.md`.

### Platform-Owned Config Data Linkage (MUST)

The `config@1` artifact preserves the full merged global config payload as data.

This may include config key namespaces owned by packages outside `core/kernel`, such as:

```text
http.middleware.*
```

`core/kernel` MUST preserve these values when they are present in the merged config payload.

`core/kernel` MUST NOT interpret these values as `platform/http` middleware semantics.

`core/kernel` MUST NOT validate these values against platform middleware catalogs.

`core/kernel` MUST NOT import `platform/http`.

`core/kernel` MUST NOT depend on `platform/http`.

Downstream packages such as `platform/http` MAY consume these fields from the compiled `config@1` artifact without reading source config files.

The presence of platform-owned config key namespaces in `config@1` is data preservation only. It does not transfer semantic ownership of those keys to `core/kernel`.

Fingerprint exclusions remain owned by the Kernel fingerprint exclusion policy in this document. Platform-owned config keys preserved inside `config@1` MUST NOT create special-case fingerprint exclusions.

### `ArtifactEnvelopeFactory`

`ArtifactEnvelopeFactory` is the Kernel-owned service that assembles Kernel artifact envelopes.

It MUST:

- create envelopes compatible with the global envelope law;
- use stable artifact names and schema versions from the canonical artifact registry;
- use stable generator ids;
- avoid timestamps, absolute paths, hostnames, usernames, process ids, and runtime-specific bytes.

It MUST NOT:

- write files;
- read files;
- calculate fingerprints;
- validate existing artifacts;
- redefine global envelope or header semantics.

### `ArtifactWriter`

`ArtifactWriter` owns narrow per-file write primitives.

Its existing deterministic PHP artifact API MAY continue to normalize text output according to the canonical artifact serialization law.

Its generation-publication internal API MUST support:

```text
writeDurableFile
writeDurableTemporaryFile
replaceDurableFile
```

Generation publication primitives MUST:

- accept explicit target paths;
- write exact supplied bytes without text normalization;
- reject an already existing durable-file target;
- require an existing non-symlink target directory;
- support a caller-controlled validated temporary basename;
- return the exact written byte count;
- write the complete byte string;
- call `fflush()`;
- call `fsync()`;
- validate file close;
- clean partial temporary state where possible;
- perform same-directory pointer replacement;
- restore the previous target when fallback replacement fails and restoration succeeds;
- keep diagnostics safe and deterministic.

`ArtifactWriter` MUST NOT:

- own cross-file generation publication;
- calculate generation ids;
- build generation manifests;
- acquire generation locks;
- validate generations;
- select `current`;
- calculate fingerprints;
- expose absolute paths or raw artifact payloads.

Cross-file transaction ownership belongs to `ArtifactGenerationPublisher`.

### Generation Publication Services

`ArtifactPublicationSet` binds the three runtime envelopes and exact canonical bytes to one generation id.

`ArtifactGenerationManifestBuilder` derives `artifact-generation@1`.

`ArtifactGenerationValidator` validates staged and finalized generation filesystem units.

`ArtifactGenerationLock` provides persistent shared/exclusive process coordination.

`ArtifactGenerationPublisher` owns staging, validation, finalization, reuse, pointer writing, pointer replacement, and handled cleanup.

`ArtifactGenerationLocator` owns shared-lock current generation location and validation.

`ArtifactGenerationPathResolver` owns all paths below the artifact root.

### Artifact-Only Runtime Consumption Linkage

`ArtifactRuntimeBooter` consumes the final artifact root through `ArtifactRuntimeInput`.

It MUST locate `current` through `ArtifactGenerationLocator`, read exact snapshots for all four selected-generation files, validate generation metadata and fingerprints, and build runtime state only from that selected generation.

It MUST NOT accept independent artifact paths or invoke `CacheVerifier`.

Detailed runtime seed hydration and compiled-container construction remain owned by `docs/ssot/compiled-container.md`.

Proc Worker artifact-root handoff semantics remain owned by `docs/architecture/worker.md`.

### `StablePhpArrayDumper`

`Coretsia\Kernel\Artifacts\Php\StablePhpArrayDumper` is the Kernel-owned adapter for deterministic PHP-array artifact emission. It normalizes input through `PayloadNormalizer` (which delegates baseline json-like normalization to Foundation `JsonLikeNormalizer`) and delegates byte emission to `Coretsia\Foundation\Serialization\StablePhpArrayDumper::dumpNormalized()` without repeating normalization.

Foundation owns the shared canonical byte grammar, not Kernel envelope, schema, fingerprint, or publication semantics. The Kernel adapter preserves `JsonFloatForbiddenException` and `ArtifactPayloadInvalidException` from payload normalization and translates Foundation `PhpArraySerializationException` into `ArtifactPayloadInvalidException`: map-key failures retain `REASON_MAP_KEY_MUST_BE_STRING`; other emission failures use `REASON_TYPE_FORBIDDEN`.

It MUST:

- emit the single canonical serialization shape `<?php\n\nreturn <array>;\n`;
- preserve the received canonical envelope without wrapping it in another root key;
- use LF-only output;
- emit exactly one final newline;
- encode only null, bool, int, string, list, and string-keyed map values accepted by the canonical json-like normalization boundary;
- avoid generated comments, timestamps, tool versions, absolute paths, hostnames, usernames, and process-specific bytes;
- use Kernel/Foundation json-like normalization rules before emission.

It MUST NOT:

- validate artifact envelope semantics;
- calculate fingerprints;
- read or write files.

### `StablePhpArrayParser`

`Coretsia\Kernel\Artifacts\Php\StablePhpArrayParser` is the Kernel-owned decoding adapter. It delegates to the shared `Coretsia\Foundation\Serialization\StablePhpArrayParser::parse()` entrypoint and translates `PhpArraySerializationException` into `ArtifactInvalidException` with `REASON_SERIALIZATION_INVALID`.

Foundation also provides bounded decoding through `parseBounded(string $bytes, JsonLikeNormalizationLimits $limits): array` for owners requiring structural limits during decoding. Kernel uses the unrestricted `parse()` entrypoint. Both Foundation entrypoints share one decoding implementation; owner-specific validation and failure translation remain outside Foundation.

It MUST:

- parse artifact bytes as serialized data without executing PHP source;
- accept only the canonical document prefix, suffix, indentation, separators, scalar spellings, string escapes, list shape, and string-keyed map shape emitted by `StablePhpArrayDumper`;
- preserve list order;
- require map keys in strict byte-order `strcmp` ascending order;
- reject duplicate map keys, numeric-coercing map keys, mixed list/map syntax, non-canonical integer spellings, and non-canonical string escapes;
- fail with `artifact-serialization-invalid` for malformed or non-canonical serialization;
- keep diagnostics free of raw bytes, literals, source fragments, parser offsets, paths, and decoded payloads.

It MUST NOT:

- use PHP source execution as a decoding mechanism;
- evaluate expressions, constants, variables, function calls, includes, requires, object construction, closures, operators, or other PHP language constructs;
- validate artifact envelope or payload schemas.

The accepted parser language MUST equal the canonical output language of `StablePhpArrayDumper`.

### `PhpArtifactReader`

`PhpArtifactReader` owns safe artifact byte reading and delegation to the canonical non-executing PHP-array decoder.

Its exact snapshot API MUST:

1. reject symlinks and non-regular or unreadable files;
2. read the file bytes once;
3. decode the artifact envelope from those exact bytes through `StablePhpArrayParser`;
4. return both exact bytes and the decoded envelope;
5. use deterministic filesystem-read and serialization failure reasons.

The canonical exact snapshot shape is:

```text
bytes
envelope
```

`ArtifactGenerationValidator` and `ArtifactRuntimeBooter` MUST use `PhpArtifactReader::readExact(...)` so serialization decoding, schema validation, and byte/hash validation operate on the same byte snapshot.

`CacheVerifier` MUST use `PhpArtifactReader::readExactBytes(...)` for persisted-byte comparison after `ArtifactGenerationLocator` has validated the selected generation.

`PhpArtifactReader` MUST NOT:

- execute, evaluate, include, or require generated artifact bytes;
- resolve artifact or generation paths;
- locate `current`;
- validate artifact schema;
- calculate fingerprints;
- expose raw artifact bytes or decoded payloads in diagnostics.

### `ArtifactSchemaValidator`

`ArtifactSchemaValidator` owns validation of existing artifact envelope/header/payload schemas for generation validation, cache verification, artifact-only runtime boot, and compiled-container hydration.

It MUST validate existing artifacts by:

- canonical envelope structure;
- canonical header semantics;
- Kernel-owned artifact name and schema version;
- Kernel-owned payload schema.

It MUST NOT:

- produce artifacts;
- write artifacts;
- calculate fingerprints;
- infer artifact ownership outside the canonical artifact registry.

For `container@1`, `ArtifactSchemaValidator` MUST validate the REAL compiled-container payload shape:

```text
aliases
compiled
kind
parameters
services
tags
```

The `container@1` payload MUST satisfy:

```text
kind = compiled
compiled = true
```

The validator MUST reject any other `kind` or `compiled` value.

The validator MUST validate `aliases`, `parameters`, `services`, and `tags` as deterministic maps. Empty maps are valid.

Compiled service definitions MUST include the canonical lifecycle field:

```text
shared
```

Container tag entries MUST be ordered by:

```text
priority DESC, id ASC
```

Duplicate service ids inside the same tag list MUST be rejected.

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

## Fingerprint Input Behavior (MUST)

`ConfigFingerprintInputBuilder` owns construction of deterministic safe fingerprint input for Kernel artifacts.

It consumes only already-resolved or already-produced inputs:

- resolved `BootstrapConfig`;
- resolved `ModulePlan`;
- canonical compiled runtime `DefinitionGraph`;
- `ConfigKernel::compile(...)` result;
- one canonical `ConfigSourceSet` prepared by `ConfigSourceLocationBuilder`;
- `EnvRepositoryInterface` source metadata;
- Kernel config subtree.

The config compilation and fingerprint invariants are:

```text
ConfigKernel input source set
=
fingerprint source set
```

A compiler or verifier MUST NOT compile from source set A and fingerprint from source set B.

The same `ConfigSourceSet` instance supplied to `ConfigKernel` MUST be forwarded to `ConfigFingerprintInputBuilder` within that operation.

It MUST NOT:

- resolve `BootstrapConfig`;
- resolve `ModulePlan`;
- resolve `ModuleResolution`;
- compile or recompile the runtime container graph;
- instantiate container definition providers;
- re-run preset resolution;
- re-run config discovery;
- re-run config merging;
- re-run env loading;
- read process env directly;
- scan package directories arbitrarily;
- scan app targets arbitrarily;
- enumerate arbitrary dotenv files;
- emit spans, metrics, logs, stdout, or stderr.

Fingerprint input MUST be deterministic for the same logical inputs.

Fingerprint input MUST NOT contain:

- raw config values;
- raw env values;
- secrets;
- absolute paths;
- timestamps;
- mtimes;
- file permissions;
- file owners;
- hostnames;
- process-specific bytes;
- raw SQL;
- raw payloads;
- stack traces.

Raw value influence MAY be represented only through safe deterministic metadata such as:

- hash;
- length;
- json-like type;
- safe source id;
- safe relative path;
- safe root;
- safe key path;
- safe count.

## Compiled Config Payload Shape Fingerprint Linkage (MUST)

`ConfigFingerprintInputBuilder` MUST include the exact canonical config artifact payload key set under:

```text
compiledConfig.payloadKeys
```

Its value MUST be the byte-order-sorted list declared by `CompiledConfigBuilder::PAYLOAD_KEYS`, not a separately maintained key list or the keys of an arbitrary ConfigKernel result. It participates in the existing `compiledConfig` fingerprint bucket together with roots, value fingerprints, sources, owners, validation, and validation subjects.

The frozen application environment participates through `bootstrap.appEnv`, derived from the same resolved `BootstrapConfig` that supplies the artifact payload metadata.

Distinct canonical config artifact payload shapes MUST produce distinct shared artifact fingerprints and therefore distinct immutable generation identities, even when all other fingerprint inputs are identical. The publication set MUST NOT reuse one generation identity for different artifact bytes.

This linkage uses the existing fingerprint input and artifact identities. It MUST NOT introduce a separate payload-shape digest, artifact fingerprint, generation identifier, or schema version. Runtime diagnostics objects and loaded-generation status MUST NOT enter fingerprint input.

## Container Graph Fingerprint Bucket (MUST)

`ContainerGraphFingerprintBucketBuilder` owns deterministic safe identity construction for one compiled runtime `DefinitionGraph`.

Its public operation is:

```php
/**
 * @return array{
 *     schemaVersion: int,
 *     sha256: string,
 *     serviceCount: int,
 *     aliasCount: int,
 *     parameterCount: int,
 *     tagCount: int
 * }
 */
public function build(DefinitionGraph $graph): array;
```

The builder MUST:

1. obtain the canonical graph representation through `DefinitionGraph::toArray()`;
2. stable-JSON-encode that canonical representation;
3. calculate lowercase SHA-256 over the stable JSON bytes;
4. expose only bounded safe structural counts.

The bucket MUST have exactly this semantic shape:

```php
[
    'schemaVersion' => 1,
    'sha256' => '<lowercase 64-character sha256>',
    'serviceCount' => int,
    'aliasCount' => int,
    'parameterCount' => int,
    'tagCount' => int,
]
```

Count semantics are:

- `serviceCount` equals the number of entries in the canonical `services` map;
- `aliasCount` equals the number of entries in the canonical `aliases` map;
- `parameterCount` equals the number of entries in the canonical `parameters` map;
- `tagCount` equals the number of canonical tag names in the `tags` map.

`tagCount` does not mean the total number of tagged-service registrations.

All counts MUST be bounded safe non-negative integers.

The graph bucket MUST NOT include:

- the raw graph payload;
- raw provider-plan entries as separate bucket metadata;
- provider class names as separate metadata;
- provider instances;
- runtime service instances;
- runtime container instances;
- runtime seeds;
- source paths;
- artifact paths;
- filesystem paths;
- process-specific object identity.

Provider-plan metadata MUST NOT participate in fingerprint construction as an independent input outside the canonical compiled graph.

Provider class names are not independently fingerprinted. Class names and factory class identities that occur inside canonical service definitions remain covered because they are part of `DefinitionGraph::toArray()`.

For Console composition, the canonical graph additionally contains the normalized availability and admitted provider identity parameters contributed by `RuntimeContainerGraphCompiler`:

- `kernel.console.project_targets`: canonical effective project membership;
- `kernel.console.service_origins`: trusted origin records of actual admitted declarative command registrations, including actual owner-enabled target membership;
- `kernel.console.provider_plan`: normalized ordered identity projection of admitted provider-plan entries.

The compiled availability context service, its canonical interface alias, admitted command definitions, and static command scope metadata also participate in the same canonical graph.

The normalized provider identity projection MUST preserve canonical provider-plan order and descriptor-safe target membership records.

These values participate in fingerprint identity exclusively through `DefinitionGraph::toArray()` and the canonical `containerGraph` bucket.

Changes to effective project membership, actual owner-enabled target membership, admitted provider identities, admitted provider order, trusted command origins, or canonical static command scope MUST change the expected Console graph identity whenever they change the canonical graph representation, even when command service identities remain unchanged.

An isolated non-Console target-local resolution failure affects Console graph identity only through its effect on the canonical successful-plan contribution projection and resulting graph definitions.

The failure reason, throwable, or absence of a successful plan MUST NOT become an independent fingerprint input. If the canonical graph and all other fingerprint inputs remain unchanged, the expected Console fingerprint MUST remain unchanged.

Source-only Kernel Ops command registrations MUST NOT be represented by synthetic compiled service definitions, tag entries, origin records, or independent fingerprint inputs.

Non-Console graph fingerprints MUST remain target-local and MUST NOT include Console availability parameters, Console contribution definitions, or a separate project-wide provider projection.

Fingerprint construction MUST NOT read foreign target artifacts, resolve additional module plans, calculate an independent Console fingerprint, or introduce a separate command artifact.

The canonical Console availability definition contribution and descriptor representation are defined by `docs/ssot/compiled-container.md`.

The following semantic changes MUST change the graph SHA-256 and the complete Kernel artifact fingerprint:

- service class;
- factory class;
- factory method;
- service reference;
- parameter value;
- alias target;
- effective tag priority;
- deterministic owner-defined tag metadata;
- shared lifecycle flag.

Inputs that compile to the same canonical `DefinitionGraph::toArray()` value MUST produce the same graph bucket regardless of non-semantic insertion or source-object identity differences.

`ConfigFingerprintInputBuilder` MUST include the resulting bucket under:

```text
containerGraph
```

The raw `DefinitionGraph` MUST NOT be included as another fingerprint-input bucket.

`observabilityMetadata.bucketNames` MUST include:

```text
containerGraph
```

Observability metadata MAY expose the safe bucket name, SHA-256, and bounded counts where allowed by the observability SSoT.

Observability MUST NOT expose the raw graph, raw service definitions, raw parameters, provider instances, runtime instances, or paths.

`ConfigSourceLocationBuilder` resolves `PresetNamespace` from `BootstrapConfig::preset()` and supplies one `ModePresetLoaderFactory::sourceCandidateFor()` candidate with `path`, `filesystemPath`, `sourceId`, and `precedence`. The candidate is Kernel-owned for a canonical name or application-owned for a custom name, not a list of alternative search paths. Candidate inspection does not execute PHP, missing custom entries remain declared fingerprint sources, and canonical application shadowing or existing out-of-bound paths fail before complete artifact fingerprinting. `ModuleResolutionOrchestrator` resolves the selected preset and module graph before `ConfigSourceLocationBuilder::build()` is invoked.

## Fingerprint Coverage (MUST)

Kernel artifact fingerprints MUST cover deterministic identity and provenance inputs needed to decide whether Kernel artifacts are current.

Fingerprint input MUST include safe deterministic representation of:

- Bootstrap identity;
- ModulePlan identity;
- canonical compiled runtime container graph identity through the `containerGraph` bucket;
- compiled config roots;
- canonical config artifact payload key set through `compiledConfig.payloadKeys`;
- compiled config value fingerprints;
- config source metadata;
- config ownership metadata;
- config validation summary;
- validation subject metadata;
- canonical source candidates from `ConfigSourceSet`;
- split roots from `ConfigSourceSet`;
- canonical dotenv candidates;
- env overlay mappings;
- env source metadata;
- fingerprint policy.

The mode-preset candidates in `ConfigSourceSet` MUST contain **exactly one** declared namespace-owned location:

```text
canonical selected name -> Kernel-owned preset source candidate
custom selected name    -> application-owned preset source candidate
```

The candidate remains declared even if the selected custom file is absent. Its identity is deterministic from the selected name and configured owning source, not from searching alternative source paths; candidate discovery does not execute preset PHP. A change to the selected candidate's presence or content is fingerprint-relevant. Reserved canonical application filenames and namespace-escaping existing entries fail before complete fingerprint calculation.

The container-graph bucket binds all three Kernel-owned artifact envelopes to the canonical runtime graph used to build the REAL `container@1` payload.

A graph semantic change therefore invalidates:

```text
module-manifest.php
config.php
container.php
```

through their shared artifact fingerprint, even when config and module selection remain unchanged.

`Bootstrap identity` includes semantic bootstrap selections such as app target, environment, preset, debug mode, and env source policy.

It MUST NOT include:

```text
BootstrapConfig::artifactsCacheDir()
```

Artifact cache directory is an output materialization location, not semantic artifact identity.

Changing only the resolved `BootstrapConfig::artifactsCacheDir()` value, while all separately fingerprinted config and source inputs remain unchanged, MUST NOT change the fingerprint.

Changing the package fallback `kernel.boot.default_artifacts_cache_dir` is not a location-only change, because that edit also changes fingerprinted package and compiled config input.

Fingerprint input MUST NOT include `kernel.fingerprint.env.tracked_keys`.

Env fingerprint coverage is derived from:

- resolved BootstrapConfig values;
- canonical `kernel.env.dotenv.files` templates;
- resolved dotenv candidate names and file metadata;
- env overlay mappings;
- `EnvRepositoryInterface` source metadata.

The canonical dotenv files list remains owned by:

```text
kernel.env.dotenv.files
```

It MUST NOT be duplicated under `kernel.fingerprint.*`.

## Fingerprint Exclusion Policy (MUST)

The Kernel fingerprint exclusion policy is configured through:

```text
kernel.fingerprint.application_ignore_prefixes
```

Values are `BootstrapConfig::applicationRoot()`-relative prefixes.

The configured baseline exclusion is:

```text
var/maintenance
```

The resolved artifact cache directory is a mandatory effective exclusion:

```text
BootstrapConfig::artifactsCacheDir()
```

The effective exclusion list is:

```text
kernel.fingerprint.application_ignore_prefixes
+ BootstrapConfig::artifactsCacheDir()
```

The effective list MUST be normalized, deterministically sorted, and deduplicated before source traversal.

The resolved artifact cache directory MUST be excluded even when it is not listed in `kernel.fingerprint.application_ignore_prefixes`.

The mandatory exclusion applies only to the currently resolved artifact cache directory.

A previously selected artifact cache directory is not retained automatically as a mandatory exclusion after relocation.

After changing artifact location, callers or deployment tooling MUST either:

- remove stale generated artifacts from the previous directory; or
- keep the previous directory as an explicit `kernel.fingerprint.application_ignore_prefixes` entry when it may remain under a fingerprinted directory candidate inside the application root.

Adding the previous directory to configured fingerprint policy is itself a fingerprint-policy change and therefore changes fingerprint input deterministically.

### Exclusion Rules (MUST)

`application_ignore_prefixes` values:

- MUST be relative-safe paths;
- MUST NOT be absolute paths;
- MUST NOT contain `..`;
- MUST NOT contain empty path segments;
- MUST NOT contain whitespace;
- MUST be normalized before use;
- MUST be sorted deterministically;
- MUST be deduplicated deterministically;
- configured `kernel.fingerprint.application_ignore_prefixes` values MUST be included in fingerprint input under fingerprint policy.

Changing the exclusion policy MUST change the fingerprint input.

The mandatory resolved artifact cache directory is an effective traversal exclusion only.

It MUST NOT be serialized into Bootstrap fingerprint identity or configured fingerprint policy solely because it is the selected output directory.

Changing only the resolved `BootstrapConfig::artifactsCacheDir()` value does not change fingerprint identity when all separately fingerprinted config and source inputs remain identical.

### Exclusion Application (MUST)

`application_ignore_prefixes` apply only to traversal of directory candidates inside the application root.

When a directory candidate is inside `BootstrapConfig::applicationRoot()`, ignored application-root-relative subtrees MUST be skipped before recursive traversal and before symlink inspection.

This means ignored generated/operational subtrees:

- are not included in content hashes;
- are not counted as fingerprint files;
- are not traversed;
- cannot make fingerprint construction fail merely because ignored contents contain symlinks.

`application_ignore_prefixes` MUST NOT apply to explicit dotenv candidates.

`DeterministicFileLister` MUST remain policy-free.

It may accept a caller-supplied skip callback, but it MUST NOT know about Kernel config, application roots, `BootstrapConfig::artifactsCacheDir()`, or any specific default artifact directory.

## Fingerprint Calculation (MUST)

`FingerprintCalculator` owns calculation of the Kernel artifact fingerprint from normalized fingerprint input.

It MUST:

- normalize fingerprint input according to canonical json-like byte rules;
- calculate a deterministic digest over stable bytes;
- return a stable lowercase fingerprint string;
- expose only safe observability metadata.

It MUST NOT:

- read files directly;
- write artifacts;
- resolve BootstrapConfig;
- resolve ModulePlan;
- compile config;
- run cache verification;
- expose raw fingerprint input in logs, spans, metrics, exceptions, or output.

## Fingerprint Explain Behavior (MUST)

`FingerprintExplainer` owns safe explain and diff representations for fingerprint input.

It MAY expose safe metadata such as:

- bucket names;
- the `containerGraph` bucket name;
- the safe container-graph SHA-256;
- bounded container-graph service, alias, parameter, and tag counts;
- safe key paths;
- safe relative paths;
- safe source types;
- hashes;
- lengths;
- counts;
- validation reason tokens;
- fingerprint policy entries such as application ignore prefixes.

It MUST NOT expose:

- raw config values;
- raw env values;
- dotenv values;
- secrets;
- absolute paths;
- raw payloads;
- raw `DefinitionGraph` payloads;
- raw compiled service definitions;
- raw compiled parameter values;
- provider or runtime instances;
- raw SQL;
- throwable messages;
- stack traces;
- host-specific bytes.

Fingerprint explain output is diagnostic metadata only. It MUST NOT change fingerprint calculation semantics.

## Cache Verification Behavior (MUST)

`CacheVerifier` owns generation-aware Kernel cache verification.

It MUST:

- receive one resolved `ModuleResolution`;
- derive the current `ModulePlan`;
- run `ConfigKernel::compile(...)` exactly once;
- immediately inspect `$compiledConfig['validation']` returned by that call;
- when validation is failed, throw `ConfigInvalidException::fromValidationResult($compiledConfig['validation'])`;
- treat that check only as an assertion over the validation result already produced by `ConfigKernel`;
- perform the validation assertion before runtime-container graph compilation, fingerprint-input construction, fingerprint calculation, current-generation location, artifact reads, or artifact comparisons;
- compile one production runtime `DefinitionGraph`;
- build graph-bound fingerprint input;
- calculate the expected generation id;
- build the expected three runtime envelopes;
- build the expected REAL `container@1` from the same graph;
- dump the three exact runtime artifact byte strings;
- create the expected `ArtifactPublicationSet`;
- derive the expected generation manifest and exact bytes;
- locate `current` through `ArtifactGenerationLocator`;
- classify absent `current` as missing;
- classify invalid `current` or selected generation as invalid;
- compare selected and expected generation ids;
- compare all four exact byte strings;
- return `expectedGenerationId` and nullable `currentGenerationId` with the safe clean/dirty/invalid result.

It MUST NOT:

- invoke `ConfigValidator` or otherwise perform config validation again;
- catch or downgrade the `ConfigInvalidException` produced by the validation assertion;
- write artifacts;
- repair artifacts;
- mutate finalized generations;
- replace `current`;
- update mtimes;
- convert generation lock failures into invalid-cache state;
- compile a second graph between fingerprint and expected `container@1`;
- rely on mtimes, permissions, owners, or directory order;
- expose absolute paths, raw artifacts, raw config, raw env, or secrets.

### Verification Outcomes (MUST)

An absent `current` pointer is dirty with reason `missing`.

An invalid pointer or invalid selected generation is invalid.

A valid selected generation whose generation id differs from the expected generation id is dirty with reason `fingerprint_mismatch`.

A selected generation file whose exact bytes differ from expected bytes is dirty with reason `changed`.

Only a valid selected generation with the expected generation id and exact bytes for all four finalized files is fully clean.

Generation lock failure is an operation failure.

## Compiler and Verifier Boundary (MUST)

`ArtifactCompiler` and `CacheVerifier` remain intentionally separate.

`ArtifactCompiler`:

- builds one expected three-artifact publication set;
- delegates publication to `ArtifactGenerationPublisher`;
- captures the returned `ArtifactGeneration`;
- reports the complete four-file published-generation summary without filesystem paths or synthetic reuse state;
- does not decide cache state.

`CacheVerifier`:

- rebuilds the expected publication set and generation manifest;
- locates and validates the selected generation;
- reports the rebuilt expected generation id and nullable selected current generation id;
- does not write or repair cache state.

`ArtifactGenerationPublisher` MAY read a content-addressed existing generation only for validated exact reuse.

`CacheVerifier` MUST NOT call publisher or writer methods.

Neither compiler nor verifier may trigger reset orchestration or UnitOfWork lifecycle.

Both services use:

```text
ConfigKernel::compile(...)
  -> RuntimeContainerGraphCompiler::compile(...)
  -> ConfigFingerprintInputBuilder::build(...)
  -> FingerprintCalculator::calculate(...)
  -> runtime artifact envelope construction
  -> exact byte emission
  -> ArtifactPublicationSet
```

For one operation, the graph passed into fingerprint construction MUST be the same graph passed into `CompiledContainerBuilder`.

Neither service may rebuild, mutate, substitute, or independently normalize another graph between those uses.

## Provider and Factory Wiring (MUST)

Kernel provider/factory wiring MUST register artifact, fingerprint, generation, compiler, and verifier services as factories only.

`ContainerGraphFingerprintBucketBuilder` MUST be registered as a compile-host factory service and passed into `ConfigFingerprintInputBuilder`.

It MUST NOT be part of canonical runtime provider definitions or the compiled runtime graph.

Generation factory services include:

```text
ArtifactGenerationPathResolver
ArtifactGenerationManifestBuilder
ArtifactGenerationManifestValidator
ArtifactGenerationLock
ArtifactGenerationValidator
ArtifactGenerationPublisher
ArtifactGenerationLocator
```

Resolving or registering these factories MUST NOT create directories, acquire locks, publish generations, read `current`, validate persisted generations, or run cache verification.

Provider/factory wiring MUST NOT:

- write artifacts;
- read generated artifacts;
- calculate fingerprints;
- run cache verification;
- resolve `BootstrapConfig`;
- resolve `ModulePlan`;
- build `EnvRepositoryInterface`;
- run `ConfigKernel::compile(...)`;
- invoke `ResetOrchestrator`;
- start a UnitOfWork;
- emit stdout or stderr;
- start artifact/fingerprint/container-compile/cache spans;
- emit artifact/fingerprint/container-compile/cache metrics;
- write artifact/fingerprint/container-compile/cache logs.

Artifact/fingerprint/container-compile/cache services that emit observability MUST receive non-null dependencies through public ports/interfaces only:

- `TracerPortInterface`;
- `MeterPortInterface`;
- `LoggerInterface`;
- `Stopwatch`.

Provider/factory wiring MUST NOT decide whether an observability dependency is real or Noop.

Provider/factory wiring MUST NOT instantiate Noop observability implementations directly.

Default real-vs-Noop binding is owned by the application/foundation composition layer.

## Observability Linkage (MUST)

Artifact, fingerprint, container compilation, and cache verification observability MUST comply with the canonical observability naming, metric catalog, label allowlist, and redaction law.

Safe fingerprint-input observability metadata MUST list `containerGraph` as a fingerprint bucket name.

The presence of that bucket name is diagnostic metadata only and MUST NOT create an alternative fingerprint calculation path.

This document does not own the global metrics catalog.

Any artifact/fingerprint/container-compile/cache metrics emitted by Kernel services MUST be registered in `docs/ssot/observability.md`.

Artifact/fingerprint/container-compile/cache metrics MUST use only safe bounded labels. For the baseline Kernel artifact/fingerprint/container-compile/cache services, the only allowed metric label is:

```text
outcome
```

Artifact/fingerprint/container-compile/cache spans and logs MUST NOT expose:

- raw paths;
- raw config values;
- raw env values;
- artifact payload bytes;
- secrets;
- PII;
- raw SQL;
- stack traces;
- throwable messages.

Observability failures MUST NOT change artifact writing, fingerprint calculation, container compilation, or cache verification semantics. Services that emit observability MUST catch observability adapter failures.

## Bootstrap and Config Linkage (MUST)

The `kernel` config root is owned by `core/kernel`.

The package fallback for Bootstrap Phase A artifact location is:

```text
kernel.boot.default_artifacts_cache_dir
```

The configured fingerprint exclusion policy remains:

```text
kernel.fingerprint.application_ignore_prefixes
```

These are key namespaces under the existing `kernel` root, not independent config roots.

The Kernel config contract defines no:

```text
kernel.artifacts.*
```

subtree.

Application-level artifact cache directory override belongs only to:

```text
config/app.php artifactsCacheDir
```

The resolved artifact location belongs to:

```text
BootstrapConfig::artifactsCacheDir()
```

ConfigKernel Phase B and compiled `config@1` are not artifact location resolution sources.

The defaults file for the `kernel` root returns only the `kernel` subtree.

This document does not redefine config root ownership.

## Non-goals / Clarifications (MUST)

- This document does not redefine artifact envelope shape.
- This document does not redefine artifact header fields.
- This document does not redefine the artifact registry.
- This document does not define `routes@1` production.
- This document does not define platform routing artifact behavior.
- This document does not define every future Kernel artifact payload schema.
- This document does not define the global observability metrics catalog.
- This document does not define config root ownership.
- This document does not make artifact generation part of runtime request lifecycle.
- This document does not require generated artifacts to be read during normal Kernel runtime service registration.
- This document defines only the linkage from the canonical artifact root to one selected runtime generation.
- Detailed runtime seed hydration and compiled-container construction are owned by `docs/ssot/compiled-container.md`.
- Detailed Worker launcher and process lifecycle semantics are owned by `docs/architecture/worker.md`.
- This document does not define generation retention or garbage collection.
- Kernel-produced `container@1` artifacts MUST use the canonical compiled-container payload shape: `kind = compiled` and `compiled = true`. Other values are invalid.

## Cross-references

- [SSoT Index](./INDEX.md)
- [Artifact Header and Schema Registry](./artifacts.md)
- [Artifact Generations](./artifact-generations.md)
- [Compiled Container Payload and Artifact-Only Boot Semantics](./compiled-container.md)
- [Canonical Runtime Container Definitions](./runtime-container-definitions.md)
- [Cache Verification Behavior](./cache-verify.md)
- [Config Roots Registry](./config-roots.md)
- [Config and env SSoT](./config-and-env.md)
- [Observability Naming, Metrics Catalog, and Labels Allowlist](./observability.md)
- [Kernel Bootstrap Phase A ADR](../adr/ADR-0023-kernel-bootstrap-phase-a.md)
- [Kernel Artifacts, Fingerprint, and Cache Verification ADR](../adr/ADR-0028-kernel-artifacts-fingerprint-cache-verify.md)
- [Atomic Artifact Generations ADR](../adr/ADR-0031-atomic-artifact-generations.md)
