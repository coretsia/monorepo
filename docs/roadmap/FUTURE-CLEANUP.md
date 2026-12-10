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

# Future Cleanup Candidates

This document tracks cleanup candidates that were intentionally not included in active implementation epics.

Entries in this file are not accepted architecture decisions, not SSoT policy, and not committed roadmap items.

A cleanup candidate becomes actionable only when it is promoted into a numbered epic, ADR, or SSoT update.

## Contents

- [Foundation compiled autowire metadata](#foundation-compiled-autowire-metadata)
- [ModulePlan artifact for pre-container runtime entrypoint guard](#moduleplan-artifact-for-pre-container-runtime-entrypoint-guard)
- [Bounded ErrorDescriptor extension construction](#bounded-errordescriptor-extension-construction)
- [Composer Plugin + managed dependency protection + controlled update and upgrade](#composer-plugin--managed-dependency-protection--controlled-update-and-upgrade)

## Rules

- Do not use this document as runtime policy.
- Do not use this document as package compliance authority.
- Do not treat listed candidates as accepted scope.
- Each candidate must explain why it was not included in the original epic.
- Each candidate must list promotion conditions before implementation.
- Prefer finishing active epics over expanding them with cleanup work.

## Future sections

Add future candidates for cleanup to the end of this document.

Each section should include:

```text
Status
Source epic
Owner area
Goal
Candidate files
```

---

## Foundation compiled autowire metadata

- Status: candidate
- Source epic: `1.200.0 Foundation: DI Container + Tags + DeterministicOrder + Reset orchestration`
- Owner area: `core/foundation`
- Priority: later cleanup
- Type: container architecture / autowire metadata / runtime reflection boundary

### Goal

Define a deterministic no-runtime-reflection path for concrete-class autowiring.

The current Foundation container supports conservative reflection-based concrete autowiring through:

```text
foundation.container.autowire_concrete
foundation.container.allow_reflection_for_concrete
```

In the current runtime implementation, concrete autowiring is allowed only when both flags are `true`.

A future cleanup may allow:

```text
foundation.container.autowire_concrete = true
foundation.container.allow_reflection_for_concrete = false
```

to mean:

```text
concrete autowiring is allowed, but constructor metadata must come from a deterministic compiled metadata source instead of runtime reflection.
```

### Candidate policy

A future no-reflection autowire mode would require a canonical source of truth for constructor metadata.

The metadata source MUST NOT be an arbitrary runtime array without schema ownership.

It should have a deterministic shape with:

- stable keys;
- stable ordering;
- schema version;
- no raw reflection dumps;
- no environment-dependent values;
- no filesystem-order dependency;
- no constructor argument value dumps;
- no service instance dumps;
- generated artifact ownership or explicit provider metadata ownership.

A conceptual shape could be:

```php
[
    SomeService::class => [
        'arguments' => [
            DependencyA::class,
            DependencyB::class,
        ],
    ],
]
```

The actual accepted shape would need to be defined by a numbered epic, ADR, or SSoT update before implementation.

### Candidate implementation shape

The current `Container` constructor receives:

```text
definitions
instances
config
definitionShared
```

A future compiled autowire mode would likely require an additional input such as:

```text
autowireMetadata
```

or a dedicated value object such as:

```text
ContainerAutowirePlan
```

This should not be added until the metadata source, schema, ownership, and diagnostics boundaries are defined.

`Container::canAutowire()` would need to distinguish reflection and metadata modes.

Current behavior is effectively:

```php
if (!$autowireConcrete || !$allowReflection) {
    return false;
}

$reflection = new \ReflectionClass($id);

return $reflection->isInstantiable();
```

A future implementation may need a shape closer to:

```php
if (!$autowireConcrete) {
    return false;
}

if ($allowReflection) {
    return $this->canAutowireWithReflection($id);
}

return $this->canAutowireFromCompiledMetadata($id);
```

This only makes sense once a compiled metadata source exists.

`Container::autowire()` would also need to split current reflection-based behavior from metadata-based behavior.

Current behavior is reflection-based:

```php
$reflection = new \ReflectionClass($className);
$constructor = $reflection->getConstructor();
```

A future implementation may need separate paths:

```text
autowireWithReflection()
autowireFromCompiledMetadata()
```

Without this split, `allow_reflection_for_concrete = false` cannot provide a real alternative concrete autowire path.

### Candidate files

```text
packages/core/foundation/src/Container/Container.php
packages/core/foundation/src/Container/ContainerBuilder.php
packages/core/foundation/config/foundation.php
packages/core/foundation/config/rules.php
packages/core/foundation/README.md

docs/adr/ADR-0014-di-container-tags-deterministic-order-reset-orchestration.md
docs/ssot/di-tags-and-middleware-ordering.md
```

Potential future files, depending on the accepted design:

```text
packages/core/foundation/src/Container/Autowire/ContainerAutowirePlan.php
packages/core/foundation/src/Container/Autowire/ContainerAutowireMetadata.php
packages/core/foundation/src/Container/Autowire/ContainerAutowirePlanLoader.php
```

### Candidate tests

A future implementation would need a test matrix covering at least:

```text
reflection enabled + metadata absent
reflection disabled + metadata present
reflection disabled + metadata absent
metadata references unknown dependency
metadata references interface
metadata references abstract class
metadata order is deterministic
compiled metadata does not leak constructor data in diagnostics
compiled metadata does not depend on filesystem traversal order
compiled metadata does not depend on environment-specific values
```

Candidate test files may include:

```text
packages/core/foundation/tests/Unit/ContainerConcreteAutowireRequiresBothFlagsTest.php
packages/core/foundation/tests/Integration/ContainerAutowireUsesCompiledMetadataWhenReflectionIsDisabledTest.php
packages/core/foundation/tests/Integration/ContainerAutowireRejectsMissingCompiledMetadataTest.php
packages/core/foundation/tests/Contract/ContainerAutowireMetadataIsDeterministicContractTest.php
packages/core/foundation/tests/Contract/ContainerAutowireMetadataDoesNotLeakDiagnosticsContractTest.php
```

### Why not now

The current Foundation container intentionally supports only conservative reflection-based concrete-class autowiring.

The existing two-flag model reserves a future architectural boundary, but the no-reflection autowire path is not implemented yet.

Implementing it now would expand the current cleanup scope into:

- metadata schema design;
- artifact or provider metadata ownership;
- runtime loader design;
- failure taxonomy;
- deterministic metadata tests;
- diagnostics safety tests;
- config rule updates;
- README, ADR, and SSoT updates;
- possible gate or artifact drift checks.

That is larger than a local runtime-boundary cleanup.

For now, the active behavior should remain:

```text
autowire_concrete = true
allow_reflection_for_concrete = true
→ reflection-based concrete autowire is allowed

any other combination
→ concrete autowire is disabled
```

### Promotion condition

Promote only through a numbered epic, ADR, or SSoT update.

Promotion is appropriate when one of the following happens:

- Coretsia introduces a compiled container or compiled service metadata artifact;
- runtime reflection needs to be disabled for a supported production mode;
- package compliance needs to verify no runtime reflection is used for concrete autowiring;
- container autowire behavior needs to support metadata generated by module planning or build tooling;
- long-running runtime modes require stricter boot-time/runtime separation around reflection.

### Possible future epic shape

```text
1.xxx.0 Foundation: Compiled Autowire Metadata
```

Potential deliverables:

- define the canonical compiled constructor metadata shape;
- decide whether metadata is generated artifact, provider metadata, or both;
- introduce a value object such as `ContainerAutowirePlan` if needed;
- split `canAutowire()` into reflection and metadata paths;
- split `autowire()` into reflection and metadata resolution paths;
- define deterministic failure reasons for missing or invalid metadata;
- ensure diagnostics never expose constructor argument values or raw reflection dumps;
- add tests for all autowire/reflection/metadata flag combinations;
- update Foundation config rules;
- update Foundation README;
- update the DI container/tag SSoT;
- record the decision in an ADR if the runtime surface changes.

---

## ModulePlan artifact for pre-container runtime entrypoint guard

- Status: candidate
- Source epic: `1.340.0 Core Kernel: Runtime Drivers / Runtime Entrypoint Guard`
- Owner area: `core/kernel`, `platform/worker`
- Priority: later cleanup
- Type: artifact runtime boot / module-plan artifact / runtime entrypoint boundary

### Goal

Move runtime entrypoint compatibility validation in artifact-only production boot to happen before compiled container construction.

The current practical worker child boundary is:

```text
ArtifactRuntimeBooter::boot()
    builds runtime container from config.php + container.php artifacts

bin/coretsia-worker
    resolves RuntimeEntrypointGuard, ConfigRepositoryInterface, and ModulePlan
    from the built runtime container

RuntimeEntrypointGuard
    runs before WorkerPoolSpec, ApplicationWorker, KernelRuntime, and task execution
```

This is acceptable for the current worker-local executable boundary because runtime execution is still blocked before worker spec resolution and task execution.

However, it is not an absolute pre-container-build guard.

A future cleanup may introduce a dedicated `module-plan.php` artifact so that `ArtifactRuntimeBooter` can run `RuntimeEntrypointGuard` before calling `CompiledContainerFactory::build()`.

### Candidate policy

An absolute pre-container runtime entrypoint guard requires both:

```text
config.php artifact
module-plan.php artifact
```

before:

```text
container.php artifact
```

The future artifact-only boot sequence should be:

```text
ArtifactRuntimeBooter
    reads config.php
    reads module-plan.php
    hydrates ModulePlan
    runs RuntimeEntrypointGuard
    only then builds container.php
```

The target API shape may become:

```php
public function boot(
    string $configArtifactPath,
    string $modulePlanArtifactPath,
    string $containerArtifactPath,
): ContainerInterface
```

This is preferred over:

```php
public function boot(
    string $configArtifactPath,
    string $containerArtifactPath,
    ModulePlan $modulePlan,
): ContainerInterface
```

because `ArtifactRuntimeBooter` should remain an artifact-only production runtime boot facade. Callers should provide artifact paths, not prehydrated runtime objects.

### Candidate artifact shape

`ModulePlan` already exposes a stable exported scalar shape through `ModulePlan::toArray()`.

A future module-plan artifact should preserve the canonical top-level shape:

```text
app
disabled
enabled
modules
optionalMissing
preset
schemaVersion
topologicalOrder
warnings
```

The accepted artifact envelope name, schema version, payload validation rules, and hydration behavior must be defined by a numbered epic, ADR, or SSoT update before implementation.

The module-plan artifact MUST NOT contain:

- source config payloads;
- runtime services;
- service instances;
- closures;
- resources;
- filesystem handles;
- raw Composer payloads;
- raw preset payloads;
- provider class dumps;
- environment-specific values;
- absolute local paths;
- nondeterministic ordering.

### Candidate implementation shape

A future implementation would likely require one of:

```text
ModulePlan::fromArray()
```

or a dedicated hydrator such as:

```text
ModulePlanHydrator
ModulePlanArtifactReader
```

The artifact boot path should not run source module discovery as a fallback.

A conceptual future implementation shape:

```php
public function boot(
    string $configArtifactPath,
    string $modulePlanArtifactPath,
    string $containerArtifactPath,
): ContainerInterface {
    $reader = new PhpArtifactReader();
    $validator = new ArtifactSchemaValidator();

    $configPayload = self::readConfigPayload(
        reader: $reader,
        validator: $validator,
        configArtifactPath: $configArtifactPath,
    );

    $modulePlan = self::readModulePlan(
        reader: $reader,
        validator: $validator,
        modulePlanArtifactPath: $modulePlanArtifactPath,
    );

    self::assertRuntimeEntrypointAllowed(
        configPayload: $configPayload,
        modulePlan: $modulePlan,
    );

    return new CompiledContainerFactory(
        artifactReader: $reader,
        schemaValidator: $validator,
    )->build(
        containerArtifactPath: $containerArtifactPath,
        configPayload: $configPayload,
    );
}
```

### Worker child process shape

The worker child executable should receive a module-plan artifact path, not a serialized ModulePlan payload.

Future worker child arguments may become:

```text
--coretsia-worker-config=var/cache/worker/config.php
--coretsia-worker-module-plan=var/cache/worker/module-plan.php
--coretsia-worker-container=var/cache/worker/container.php
```

Do not pass ModulePlan data through argv as JSON, base64, serialized PHP, or any other raw payload encoding.

Command-line payload transfer is not acceptable because:

- command lines may be visible in process lists;
- command lines may be captured by logs or diagnostics;
- it duplicates artifact-layer responsibility;
- it bypasses the deterministic artifact boundary;
- it increases leakage risk for runtime payload data.

### Candidate files

```text
packages/core/kernel/src/Boot/ArtifactRuntimeBooter.php
packages/core/kernel/src/Module/ModulePlan.php
packages/core/kernel/src/Module/ModulePlanEntry.php
packages/core/kernel/src/Runtime/Entrypoint/RuntimeEntrypointGuard.php
packages/core/kernel/src/Config/ArrayConfigRepository.php
packages/core/kernel/src/Artifacts/Builders/ModuleManifestBuilder.php
packages/core/kernel/src/Artifacts/Compiler/ArtifactCompiler.php
packages/core/kernel/src/Artifacts/Verifier/CacheVerifier.php

packages/platform/worker/src/Provider/WorkerServiceProvider.php
packages/platform/worker/src/Provider/WorkerServiceFactory.php
packages/platform/worker/bin/coretsia-worker
```

Potential future files, depending on the accepted design:

```text
packages/core/kernel/src/Artifacts/Builders/ModulePlanBuilder.php
packages/core/kernel/src/Artifacts/Runtime/ModulePlanArtifactReader.php
packages/core/kernel/src/Module/ModulePlanHydrator.php
packages/core/kernel/src/Module/Exception/ModulePlanHydrationException.php
```

If worker process-driver wiring owns the child command vector at that time, likely candidate files may also include:

```text
packages/platform/worker/src/Manager/Driver/ProcWorkerManagerDriver.php
```

### Candidate tests

A future implementation would need a test matrix covering at least:

```text
ArtifactRuntimeBooter rejects non-classic HTTP driver without platform.http before container.php is read
ArtifactRuntimeBooter allows non-classic HTTP driver when platform.http is present in module-plan artifact
ArtifactRuntimeBooter allows classic HTTP without platform.http
ArtifactRuntimeBooter rejects missing module-plan artifact deterministically
ArtifactRuntimeBooter rejects invalid module-plan artifact deterministically
ArtifactRuntimeBooter rejects module-plan schema version drift deterministically
ArtifactRuntimeBooter does not run source module discovery
ArtifactRuntimeBooter does not resolve ModulePlan from runtime container
ArtifactRuntimeBooter does not build container.php before runtime entrypoint guard passes
worker child passes module-plan artifact path, not serialized ModulePlan payload
worker child rejects missing --coretsia-worker-module-plan argument
worker child diagnostics do not expose raw paths, payloads, argv dumps, or artifact contents
```

Candidate test files may include:

```text
packages/core/kernel/tests/Integration/ArtifactRuntimeBooterRunsEntrypointGuardBeforeContainerBuildTest.php
packages/core/kernel/tests/Integration/ArtifactRuntimeBooterRejectsMissingModulePlanArtifactTest.php
packages/core/kernel/tests/Integration/ArtifactRuntimeBooterRejectsInvalidModulePlanArtifactTest.php
packages/core/kernel/tests/Contract/ModulePlanArtifactShapeContractTest.php
packages/core/kernel/tests/Contract/ModulePlanHydratorContractTest.php

packages/platform/worker/tests/Contract/WorkerChildRequiresModulePlanArtifactArgumentTest.php
packages/platform/worker/tests/Integration/WorkerChildBootRunsEntrypointGuardBeforeWorkerSpecTest.php
```

### Why not now

The current cleanup strengthened runtime entrypoint validation without expanding the artifact model.

Implementing absolute pre-container validation now would require:

- defining a module-plan artifact envelope;
- defining schema versioning for the module-plan artifact;
- adding a canonical ModulePlan hydration path;
- validating ModulePlan artifact payloads;
- deciding artifact naming and cache paths;
- updating artifact compiler output;
- updating cache verification;
- updating worker child argv shape;
- updating proc worker command construction;
- updating artifact boot tests;
- updating diagnostics taxonomy;
- updating docs, ADR, or SSoT policy.

That is larger than the current runtime-boundary cleanup.

The current worker child guard remains acceptable because it blocks execution before:

```text
WorkerPoolSpec
ApplicationWorker
KernelRuntime
task execution
```

The normal parent `worker:start` path already runs `RuntimeEntrypointGuard` before worker pool start.

### Current accepted behavior

For now, keep the practical worker child boundary:

```text
ArtifactRuntimeBooter::boot()
    builds runtime container

bin/coretsia-worker
    resolves RuntimeEntrypointGuard, ConfigRepositoryInterface, ModulePlan
    runs RuntimeEntrypointGuard
    resolves WorkerPoolSpec
    resolves ApplicationWorker
    runs worker
```

Do not introduce a partial solution by passing `ModulePlan` object directly into `ArtifactRuntimeBooter::boot()`.

Do not serialize ModulePlan through argv.

### Promotion condition

Promote only through a numbered epic, ADR, or SSoT update.

Promotion is appropriate when one of the following happens:

- Coretsia introduces a dedicated module-plan artifact;
- artifact-only production boot must validate runtime entrypoint compatibility before compiled container construction;
- long-running runtime modes require stricter artifact/runtime separation;
- worker child boot must be fully artifact-path-only before container build;
- package compliance needs to verify that artifact runtime boot does not resolve ModulePlan from runtime container;
- cache verification needs to include module-plan artifact drift;
- runtime adapters need a uniform artifact-only pre-container guard.

### Possible future epic shape

```text
1.xxx.0 Kernel: ModulePlan Artifact for Pre-Container Runtime Entrypoint Guard
```

Potential deliverables:

- define the canonical module-plan artifact envelope and schema version;
- introduce `ModulePlanBuilder` or equivalent artifact builder;
- introduce `ModulePlanHydrator` or `ModulePlan::fromArray()`;
- introduce `ModulePlanArtifactReader` if artifact reading should stay separate;
- update `ArtifactRuntimeBooter::boot()` to accept `modulePlanArtifactPath`;
- run `RuntimeEntrypointGuard` before `CompiledContainerFactory::build()`;
- update worker child argv shape to include `--coretsia-worker-module-plan`;
- update proc worker command construction;
- update artifact compiler and cache verifier;
- ensure diagnostics never expose raw paths, argv dumps, artifact payloads, or module-plan payload dumps;
- add tests proving container.php is not read before entrypoint guard passes;
- update relevant ADR and SSoT documents.

---

## Bounded ErrorDescriptor extension construction

- Status: candidate
- Source epic: `1.90.0` / ErrorDescriptor extensions resource-bound follow-up
- Owner area: `core/contracts`, future error mapper and integration owners
- Priority: later cleanup
- Type: error normalization / bounded metadata construction / producer resource boundary

### Goal

Introduce a centralized bounded construction path for `ErrorDescriptor.extensions` if future mapper and integration APIs begin producing extension metadata regularly from potentially large or externally controlled sources.

The current `ErrorDescriptor` implementation already protects its own normalization boundary with fixed limits for:

```text
container depth
node count
individual string bytes
aggregate string bytes
recursive PHP-array traversal
```

This correctly prevents unbounded work inside `ErrorDescriptor`.

However, that boundary cannot retroactively prevent memory already allocated by a producer before descriptor construction.

For example:

```php
$huge = buildVeryLargeArray();

new ErrorDescriptor(
    code: 'core.example',
    message: 'Example message.',
    extensions: $huge,
);
```

In this shape, the large PHP array is already materialized before `ErrorDescriptor::__construct()` begins.

A future cleanup may introduce a dedicated bounded extension-construction abstraction so that producers can build safe extension metadata incrementally instead of first materializing arbitrary arrays.

### Motivation

This cleanup becomes relevant when Coretsia has real mapper or integration APIs that regularly derive `ErrorDescriptor` extension metadata from sources such as:

```text
plugins
queue transports
HTTP runtimes
database adapters
external SDKs
callback-provided metadata
decoded transport structures
domain exception context
```

Without a shared bounded construction abstraction, every producer would otherwise need to implement its own:

```text
depth accounting
node accounting
string-size accounting
aggregate-size accounting
safe-key validation
deterministic map normalization
failure behavior
```

That would create duplicated policy and increase the risk of drift between integrations.

The desired long-term shape is:

```text
potentially unbounded source
        ↓
source-owner input limit
        ↓
incremental safe derivation
        ↓
bounded extension construction
        ↓
ErrorDescriptor
        ↓
canonical descriptor validation
```

This provides three distinct protection layers:

```text
1. source-owner limits
   prevent excessive source materialization

2. bounded extension construction
   prevents producer-side extension growth

3. ErrorDescriptor validation
   protects the canonical contracts boundary
```

### Candidate policy

The future abstraction MUST NOT imply that `ErrorDescriptor` can protect against memory already consumed before the abstraction is invoked.

Potentially unbounded source data MUST be bounded before or during materialization by the owner of that source.

Examples include:

```text
HTTP owner
→ body / decoded input size limit

queue adapter
→ message / metadata size limit

database adapter
→ bounded diagnostic derivation

plugin owner
→ bounded plugin metadata contract

external SDK adapter
→ bounded extraction from vendor result/error objects
```

The extension-construction abstraction should operate only on data that can be consumed incrementally or whose source boundary is already controlled.

It MUST NOT encourage the pattern:

```text
materialize arbitrary source completely
→ pass huge array to bounded builder
```

because the memory cost has already occurred before the builder can enforce its limits.

### Candidate implementation shape

A future implementation may introduce a dedicated value object or builder such as:

```text
ErrorDescriptorExtensions
```

or:

```text
ErrorDescriptorExtensionsBuilder
```

The actual class name and public API must be decided by the promoting epic.

A conceptual value-object shape could be:

```php
final readonly class ErrorDescriptorExtensions
{
    public static function empty(): self;

    /**
     * @param iterable<string,mixed> $entries
     */
    public static function fromIterable(iterable $entries): self;

    /**
     * @return array<string,mixed>
     */
    public function toArray(): array;
}
```

A builder-oriented API may instead expose incremental operations such as:

```php
$extensions = $builder
    ->add('operation', 'consume')
    ->add('outcome', 'rejected')
    ->add('violationCount', 3)
    ->build();
```

The accepted design should preserve the existing canonical `ErrorDescriptor` invariants:

```text
safe json-like values
deterministic map ordering
list ordering preservation
forbidden semantic extension channels
absolute-local-path rejection
fixed resource limits
fail-closed behavior
no automatic truncation or redaction
```

The builder or value object MUST NOT become a generic payload sanitization facility.

It MUST NOT accept raw secrets, SQL, transport payloads, throwable dumps, request bodies, response bodies, credentials, tokens, or arbitrary application structures merely to sanitize them later.

Producer-side safe derivation remains mandatory.

### Iterable boundary

Using `iterable` may allow incremental consumption from generators or other lazy sources:

```php
function extensionEntries(): iterable
{
    yield 'operation' => 'consume';
    yield 'outcome' => 'rejected';
    yield 'violationCount' => 3;
}
```

This can avoid requiring a complete root extension array before validation.

However, `iterable` alone is not a complete memory-safety guarantee because PHP arrays are also iterable.

This remains possible:

```php
$huge = buildVeryLargeArray();

ErrorDescriptorExtensions::fromIterable($huge);
```

Therefore the future contract MUST explicitly distinguish:

```text
bounded incremental construction
```

from:

```text
retroactive validation of an already-materialized oversized structure
```

Only the first can prevent producer-side extension allocation growth.

### Source-owner responsibility

The strongest supported model should be:

```text
external or arbitrary source
        ↓
source-specific size/resource limit
        ↓
safe owner-approved derivation
        ↓
bounded ErrorDescriptor extension construction
        ↓
ErrorDescriptor canonical validation
```

For encoded or transport data, limits should be applied before expensive decoding where feasible.

For example:

```text
raw HTTP body
→ body-size limit
→ decode
→ derive safe compact metadata
→ bounded extensions
```

rather than:

```text
raw HTTP body
→ decode unbounded payload
→ copy decoded structure into extensions
→ reject later
```

Likewise, an adapter should prefer:

```text
vendor exception/result
→ stable reason
→ safe count
→ safe length
→ non-reconstructable hash when permitted
```

instead of copying an entire vendor-provided diagnostic structure.

### Candidate files

Potential existing files:

```text
packages/core/contracts/src/Observability/Errors/ErrorDescriptor.php
packages/core/contracts/src/Observability/Errors/ExceptionMapperInterface.php

packages/core/contracts/tests/Contract/ErrorDescriptorExtensionsAreJsonLikeContractTest.php
packages/core/contracts/tests/Contract/ErrorDescriptorExtensionsAreBoundedContractTest.php
packages/core/contracts/tests/Contract/ErrorDescriptorExtensionsEnforceRedactionContractTest.php

docs/ssot/error-descriptor.md
docs/ssot/errors-boundary.md
docs/ssot/observability-and-errors.md
```

Potential future files, depending on the accepted design:

```text
packages/core/contracts/src/Observability/Errors/ErrorDescriptorExtensions.php
```

or:

```text
packages/core/contracts/src/Observability/Errors/ErrorDescriptorExtensionsBuilder.php
```

If implementation-specific construction behavior should remain outside `core/contracts`, a future epic may instead place the builder in the runtime package that owns error normalization while keeping the resulting value contract Contracts-owned.

That ownership decision must be made before implementation.

### Candidate tests

A future implementation should cover at least:

```text
incremental construction accepts safe metadata

incremental construction preserves deterministic map ordering

incremental construction preserves semantic list ordering

construction rejects the 257th node before consuming later entries

construction rejects container depth greater than the canonical limit

construction rejects an individual string exceeding the canonical limit

construction rejects aggregate string bytes exceeding the canonical limit

construction rejects forbidden semantic keys

construction rejects absolute local paths

construction does not auto-truncate oversized values

construction does not auto-drop entries

construction failure diagnostics contain no raw values

generator-backed input stops being consumed immediately after budget failure

entries after a budget violation are not evaluated

ErrorDescriptor accepts the resulting bounded extension value

existing ErrorDescriptor array behavior remains compatible or has an explicitly versioned migration path

source-owner tests prove large transport/plugin/vendor payloads are bounded before conversion into extension metadata
```

Potential test files may include:

```text
packages/core/contracts/tests/Contract/ErrorDescriptorExtensionsBuilderIsBoundedContractTest.php
packages/core/contracts/tests/Contract/ErrorDescriptorExtensionsBuilderIsDeterministicContractTest.php
packages/core/contracts/tests/Contract/ErrorDescriptorExtensionsBuilderPreservesRedactionContractTest.php
packages/core/contracts/tests/Contract/ErrorDescriptorExtensionsBuilderConsumesIterableIncrementallyContractTest.php
```

The exact test names depend on the accepted implementation shape.

### Why not now

The current ErrorDescriptor resource-bound hardening already closes the active availability defect inside `ErrorDescriptor` normalization.

The current implementation guarantees that recursive, excessively deep, excessively wide, or oversized extension structures do not cause unbounded normalization work inside the descriptor.

Introducing a dedicated extension value object or builder now would expand that fix into a public API and producer architecture change.

That would require decisions about:

```text
public API shape
value object versus builder
Contracts versus runtime ownership
array backward compatibility
iterable semantics
migration strategy
mapper integration
plugin integration
queue adapter integration
HTTP runtime integration
database adapter integration
external SDK adapter integration
source-owner resource limits
```

Those decisions are not required for the current ErrorDescriptor resource-bound fix.

There is also currently limited value in centralizing producer-side construction while concrete mapper and integration APIs do not yet use `ErrorDescriptor.extensions` extensively.

For now, the accepted behavior remains:

```text
producer
→ MUST derive safe, bounded metadata

ErrorDescriptor
→ independently validates and bounds normalization

already-materialized producer memory
→ remains producer/source-owner responsibility
```

### Promotion condition

Promote only through a numbered epic, ADR, or SSoT update.

Promotion becomes appropriate when one or more of the following conditions occur:

- multiple concrete exception mappers begin producing non-empty `ErrorDescriptor.extensions`;
- plugin APIs can contribute error extension metadata;
- queue transports regularly derive descriptor metadata from broker messages or failure objects;
- HTTP runtimes regularly derive descriptor metadata from request/response/runtime state;
- database adapters regularly derive descriptor metadata from database failures;
- external SDK integrations regularly derive descriptor metadata from vendor exceptions or result objects;
- two or more packages duplicate equivalent extension depth/node/string budget logic;
- producer-side array materialization becomes a measurable memory or availability concern;
- an incremental extension construction API is needed to stop consuming generators or lazy sources immediately after the canonical budget is exhausted;
- package compliance requires a single enforceable producer-side bounded extension construction contract.

### Possible future epic shape

```text
1.xxx.0 Contracts: Bounded ErrorDescriptor Extension Construction
```

Potential deliverables:

- decide whether the canonical abstraction is a value object, builder, or another bounded construction model;
- define ownership between `core/contracts` and runtime error-normalization packages;
- define incremental `iterable` consumption semantics;
- define whether existing `array $extensions` construction remains supported and for how long;
- preserve the current canonical depth, node, individual-string, and aggregate-string limits;
- preserve semantic-key and absolute-path rejection;
- preserve deterministic recursive map ordering;
- preserve semantic list ordering;
- ensure construction stops immediately when the resource budget is exhausted;
- ensure lazy producers are not consumed after failure;
- ensure no implementation silently truncates, drops, masks, or repairs producer metadata;
- define safe failure diagnostics;
- add producer-side integration guidance for plugins, queues, HTTP runtimes, database adapters, and external SDKs;
- add contract and integration tests for bounded incremental construction;
- update `ErrorDescriptor` SSoT;
- update the errors boundary SSoT;
- record an ADR only if the accepted solution changes the public error-normalization architecture.

---

## Composer Plugin + managed dependency protection + controlled update and upgrade

---
type: packaging
phase: 3
epic_id: ""
owner_path: "packages/composer-plugin/"

goal: "Забезпечити контрольований життєвий цикл Coretsia dependencies через canonical Composer Plugin integration та наявний Kernel DependencySync, включаючи захист managed dependency ownership, protected package identities, контрольовані update і upgrade operations, fresh-process self-replacement та recoverable dependency synchronization без створення альтернативного package manager або dependency solver."

provides:
- "Canonical managed dependency ownership and protected Coretsia package identity policy."
- "Composer Plugin integration that prevents unauthorized Coretsia dependency mutations while preserving standard third-party Composer operations."
- "Controlled Coretsia package updates within existing release constraints and explicit upgrades between release lines."
- "Canonical Composer dependency resolution with scoped operation authorization, protected lock identities, fresh-process verification, and recoverable self-upgrade."
- "Standard Composer bootstrap and lock-based deployment compatibility without parallel package management or dependency resolution."

tags_introduced: []
config_roots_introduced: []
artifacts_introduced: []
adr: none
ssot_refs:
- "docs/architecture/PACKAGING.md"
- "docs/architecture/STRUCTURE.md"
- "docs/architecture/DEPENDENCIES.md"
- "docs/ssot/application-dependency-sync.md"
- "docs/ssot/modules-and-manifests.md"
- "docs/ssot/artifact-generations.md"
- "docs/ssot/runtime-container-definitions.md"
- "docs/guides/commands.md"
---

- [ ] Pre-stable versioning discipline (MUST):
  - [ ] preserve all existing schema, SSoT, and ADR versions at `1`
  - [ ] update existing versioned baselines in place without appending new version snapshots
  - [ ] preserve synthetic version-transition fixtures where applicable
  - [ ] MUST NOT document this internal implementation constraint in project documentation
- [ ] Constructor dependency discipline (MUST):
  - [ ] all constructor parameters introduced by this epic MUST be explicitly supplied, non-optional, and without default values
  - [ ] MUST NOT introduce nullable compatibility dependencies, `= null`, default policy instances, or fallback dependency construction
  - [ ] update all affected production DI definitions and existing test construction sites
  - [ ] preserve existing constructor dependency contracts unrelated to this epic
- [ ] Pre-stable documentation discipline (MUST):
  - [ ] documents with `pre-stable` or `pre-accepted` status and all other current-state project documentation MUST describe only the current canonical implementation
  - [ ] replace superseded behavior, architecture decisions, contracts, examples, and implementation descriptions in place
  - [ ] remove obsolete requirements, references, diagrams, and descriptions of unsupported behavior
  - [ ] MUST NOT retain superseded and replacement implementations as parallel documentation
  - [ ] MUST NOT introduce migration guidance, legacy compatibility descriptions, or historical implementation notes for unreleased behavior
  - [ ] preserve unrelated valid requirements and normative references
  - [ ] MUST NOT reference internal epic identifiers or implementation planning documents in project documentation

### Dependencies (MUST)

#### Preconditions (MUST)

- Required completed capabilities:
  - working installed-consumer Web/API Skeleton.
  - canonical target-local application provider composition.
  - verified existing CLI command conformance.
  - working configuration-driven DependencySync plan, review, and apply operations.
  - corrected recovery receipt ownership, discard, and empty-parent pruning.
  - verified protection of retained recovery evidence against subsequent ordinary apply operations.
  - canonical installed-consumer Composer and HTTP integration test support.

- Required existing deliverables:
  - `packages/applications/skeleton/composer.json`
  - `packages/applications/skeleton/coretsia`
  - `packages/applications/skeleton/bin/dependency-sync.php`
  - `packages/core/kernel/src/DependencySync/ProjectDependencySync.php`
  - `packages/core/kernel/src/DependencySync/ProjectPackagePlanner.php`
  - `packages/core/kernel/src/DependencySync/ProjectPackagePlan.php`
  - `packages/core/kernel/src/DependencySync/DependencySyncExecutionPolicy.php`
  - `packages/core/kernel/src/DependencySync/ProjectDependencySyncResult.php`
  - `packages/core/kernel/src/DependencySync/Composer/ComposerSyncCoordinator.php`
  - `packages/core/kernel/src/DependencySync/Composer/ComposerManifestStore.php`
  - `packages/core/kernel/src/DependencySync/Composer/ComposerRootReconciler.php`
  - `packages/core/kernel/src/DependencySync/Composer/InstalledProjectVerifier.php`
  - `packages/core/kernel/src/DependencySync/Process/DependencySyncProcessRunner.php`
  - `packages/core/kernel/src/DependencySync/Verification/DependencySyncVerificationCodec.php`
  - `packages/core/kernel/src/DependencySync/Catalog/ReleaseInstallationCatalogLoader.php`
  - `packages/core/kernel/bin/dependency-sync-verify.php`
  - `packages/core/foundation/src/Filesystem/ScopedFileLock.php`
  - `tools/support/WorkspacePackageCatalog.php`
  - `tools/gates/package_publish_safety_gate.php`

- Required publication baseline:
  - complete existing `.github/split-publish-packages.json`
  - complete existing canonical split-publication workflow
  - existing release-tag and package-publication integration contracts
  - publication deliverables MUST NOT be implemented or considered verified against a source archive that omits these owners

- HTTP target directories:
  - `apps/web/public/` and `apps/api/public/` MAY be created when absent.
  - absence of an API directory is not a repository baseline failure.

- Consumer installation:
  - the Skeleton remains an independent Composer project distribution.
  - the Framework metapackage retains its Kernel-only runtime dependency baseline.
  - the Skeleton explicitly requires the canonical Coretsia Composer Plugin as a bootstrap integration dependency.
  - the Composer Plugin is not a runtime module and does not expand the Framework runtime module baseline.
  - initial Composer installation establishes the Framework, Kernel, Composer Plugin, and their required dependency closure.
  - runtime package installation and removal use explicit configuration-driven DependencySync operations.
  - managed Coretsia package updates and release-line upgrades use explicit project-owned DependencySync operations.
  - standard Composer operations remain available for consumer-owned third-party dependencies.
  - standard lock-based Composer installation remains supported for development, CI/CD, and production deployment.
  - application-owned provider declarations do not participate in installation planning.
  - application code is loaded through the root project's explicit Composer autoload configuration.
  - runtime module selection remains independent of application provider registration.
  - the consumer explicitly selects and installs one compatible PSR-7/17 implementation or supplies external declarative factory bindings.
  - the Skeleton MUST NOT require a concrete PSR-7/17 implementation, additional request-from-globals library, response emitter library, or factory discovery library by default.
  - package installation alone does not activate runtime modules.
  - the shipped application code MUST NOT require installation as a separate Composer package.
  - the Skeleton MUST NOT require itself or declare a local repository solely to register its own application code.

- Required runtime capabilities:
  - canonical Kernel artifact-only boot.
  - canonical target-local application provider composition.
  - selected `platform.http`, `platform.routing`, and `platform.http-app` runtime modules.
  - canonical required runtime dependency closure.
  - effective compatible ResponseFactoryInterface, StreamFactoryInterface, ServerRequestFactoryInterface, and UriFactoryInterface bindings for the classic SAPI entrypoint.
  - canonical Routing artifact readiness.
  - canonical HttpApp and Problem Details composition.
  - explicitly configured classic SAPI transport.

- Required managed dependency lifecycle capabilities:
  - one canonical DependencySync ownership and reconciliation policy.
  - one canonical protected Coretsia package classification policy.
  - one dedicated Composer Plugin integration boundary.
  - Composer remains the exclusive dependency resolver and package installation engine.
  - protected Coretsia root constraints and resolved package identities.
  - explicit authorization of managed dependency mutations.
  - controlled same-release-line updates and explicit release-line upgrades.
  - fresh-process verification after replacement of installed Coretsia packages.
  - bounded recovery and synchronization through the existing project-owned dependency lifecycle.
  - no mandatory dependency on the normal CLI runtime, generated artifacts, or an application container.

#### Compile-time deps (MUST)

Composer integration MAY consume:

- the verified supported Composer Plugin API and event integration boundaries;
- the canonical non-booting Kernel DependencySync protection integration API;
- existing canonical Foundation synchronization and filesystem primitives through their owning Kernel integration boundary.

Forbidden:

- dependency on the normal CLI runtime or application container;
- dependency on generated Kernel or Routing artifacts;
- reverse dependencies from Kernel or runtime packages to the Composer Plugin;
- alternative dependency resolution, package installation, manifest reconciliation, lockfile decoding, or recovery mechanisms;
- duplicated application provider planning or HTTP bootstrap logic;
- unsupported Composer internals or a modified Composer executable.

### Entry points / integration points (MUST)

- Consumer HTTP entrypoints:
  - `apps/web/public/index.php`
  - `apps/api/public/index.php`
- Shared non-public bootstrap:
  - `bootstrap/HttpFrontController.php`
- Consumer Composer scripts:
  - `composer serve -- --target=web`
  - `composer serve -- --target=api`
  - `composer smoke:http -- --target=web`
  - `composer smoke:http -- --target=api`

- Consumer dependency lifecycle entrypoints:
  - `php coretsia plan`
  - `php coretsia review`
  - `php coretsia apply`
  - `php coretsia update`
  - `php coretsia upgrade <constraint>`
  - all five operations belong to the existing project-owned DependencySync adapter.
  - the project-root `coretsia` launcher delegates these operations to `bin/dependency-sync.php` before normal CLI host bootstrap.
  - dependency lifecycle operations do not participate in the normal `cli.command` catalog or Kernel UnitOfWork lifecycle.
  - `apply` reconciles configuration-owned runtime module installation intent.
  - `update` updates protected Coretsia package identities within the existing Framework release constraint.
  - `upgrade` performs an explicitly authorized transition to a different supported Framework release line.
  - `update` and `upgrade` reconcile the effective installation catalog of the resulting Framework version through the existing DependencySync policy.
  - no separate Coretsia require/remove commands or parallel module installation mechanism are introduced.
  - no implicit dependency synchronization, update, upgrade, or artifact compilation occurs during runtime bootstrap.

- Target selection:
  - HTTP front controllers declare their target explicitly.
  - runtime target selection is independent of DependencySync `activeTargets`.
  - development serving accepts only `web|api`.
  - `console|worker` remain non-HTTP targets.

- Application composition:
  - the root Composer project explicitly declares application-owned providers under `extra.coretsia.application`.
  - declarations are target-local and keyed by canonical AppTarget values.
  - each target declaration contains an ordered provider class list and explicit required runtime module identifiers.
  - Kernel consumes only the declaration belonging to the authoritative selected target.
  - application providers participate in the existing canonical container provider plan after all enabled runtime module providers.
  - declared required modules MUST already be present in the effective ModulePlan.
  - application provider declarations MUST NOT implicitly select, install, or enable runtime modules.
  - application providers are not runtime modules.
  - application providers MUST NOT appear in ModuleManifest, ModulePlan, preset roots, moduleOverrides, or release installation catalogs.
  - `moduleOverrides.include` and `moduleOverrides.exclude` remain exclusively responsible for canonical runtime module selection.
  - the shipped Skeleton declares application providers for `web|api`.
  - the shipped Skeleton declares no application providers for `console|worker`.
  - source-host composition, artifact compilation, configuration hashing, and cache verification consume the same application provider planning policy.
  - artifact-only runtime boot consumes the compiled definitions without loading or executing source providers.
  - no application module descriptor, secondary provider registry, or implicit application class discovery is introduced.

- Application execution:
  - the shipped Web and API application declares `GET /` through its application-owned RouteProviderInterface implementation.
  - handler selection uses the canonical `http_app.handlers` configuration.
  - Web `GET /` returns HTTP 200 and displays `Hello Coretsia`.
  - API `GET /` returns HTTP 200 and deterministic JSON containing `Hello Coretsia`.
  - neither response originates from a front-controller stub, special framework fallback, or development-only demo package.

- Artifact preparation:
  - dependency synchronization and artifact compilation remain explicit operations.
  - Kernel artifact generation preparation uses `coretsia config:compile --target=<target>`.
  - Routing preparation uses `coretsia routes:validate --app=<target>` and `coretsia routes:compile --app=<target>` when Routing is selected.
  - Kernel cache verification uses `coretsia cache:verify --target=<target>`.
  - no separate container compilation command is introduced.
  - runtime boot and development serving MUST NOT compile, repair, or publish artifacts.
  - the command-owning `console` target retains `platform.cli` and `platform.routing`.
  - the shipped Console plan excludes HTTP, HttpApp, and Problem Details modules that are not required for its CLI operations.
  - the shipped application documents one complete preparation sequence from initial Composer installation to successful Web/API requests.
  - no additional setup executable, compilation engine, or runtime discovery mechanism is introduced.

- Artifact consumption:
  - the HTTP entrypoint supplies an explicit application root and artifact root to `ArtifactRuntimeInput`.
  - the shipped entrypoints use the default deployment locations `var/cache/web` and `var/cache/api`, respectively.
  - deployments using a custom artifact cache directory MUST supply the corresponding explicit artifact root.
  - the entrypoint MUST NOT implement an independent Bootstrap Phase A configuration resolver.
  - `ArtifactRuntimeBooter` selects and validates the immutable generation.
  - the hydrated `ModulePlan::app()` MUST equal the explicitly declared HTTP target.

- Development command boundary:
  - commands execute from the installed consumer project.
  - scripts resolve the consumer application root from their own location.
  - long options use exact `--name=value` syntax.
  - unknown, duplicate, empty, and malformed options fail deterministically.
  - host selection is limited to `localhost` and `127.0.0.1`, normalized to `127.0.0.1`.
  - ports are ASCII decimal integers in `1..65535`.
  - development serving is not a production process supervisor.

- Smoke ownership:
  - `composer smoke:http` verifies an already running development server.
  - the smoke command does not start, supervise, or terminate a server.
  - automated integration tests own server startup and bounded cleanup.
  - no nested serve wrapper, checker subprocess, ready/stop filesystem IPC, or Worker lifecycle implementation is introduced.

### Scope boundary (MUST)

- [ ] This implementation extends the existing working consumer application and DependencySync baseline.
- [ ] Existing application provider planning, HTTP bootstrap, SAPI transport, Routing, HttpApp dispatch, and normal CLI execution remain unchanged except for confirmed integration defects.
- [ ] Reuses the existing corrected recovery receipt ownership and cleanup mechanisms.
- [ ] Extends recovery to controlled multi-phase update and upgrade operations without reimplementing existing apply recovery.
- [ ] Preserves the existing working Skeleton Quick start and extends dependency lifecycle documentation in place.
- [ ] MUST NOT introduce a mandatory Composer Plugin dependency before actual Composer integration feasibility has been established.
- [ ] MUST NOT weaken working consumer installation or runtime execution to accommodate unsupported Composer integration behavior.

### Composer integration feasibility prerequisite (MUST)

- [ ] Before implementing mandatory Composer Plugin distribution integration:
  - [ ] select the exact supported Composer executable version range and composer-plugin-api constraint.
  - [ ] implement an isolated executable feasibility fixture using the actual supported Composer executable and a minimal test-only Composer Plugin.
  - [ ] record the actual event dispatch order for every required mutation path.
  - [ ] verify plugin activation and dependency availability before the first protected state mutation.
  - [ ] verify protected manifest admission before manifest writes.
  - [ ] verify protected package membership and exact resolved identities before composer.lock publication.
  - [ ] verify vendor installation operations cannot introduce unauthorized protected package changes.
  - [ ] verify manifest-only and lock-only operations independently of installation events.
  - [ ] verify supported Composer config and bump operations, including execution paths that may not load the project plugin.
  - [ ] verify ordinary unrestricted Composer update can preserve the complete protected Coretsia package set and identities without weakening Composer security, platform, or conflict policies.
  - [ ] verify preservation of protected package membership when an ordinary third-party operation removes the last dependency edge requiring a protected transitive package.
  - [ ] verify protection against replace/provide-based substitution of protected package identities.
  - [ ] verify invocation-wide project lock ownership.
  - [ ] verify authorized internal Composer execution without recursive lock acquisition.
  - [ ] verify actual behavior on the supported Windows and POSIX environments.
- [ ] Feasibility acceptance:
  - [ ] every required operation has an explicitly identified supported pre-effect integration boundary.
  - [ ] unsupported mutation paths are classified as rejected-before-effect or outside active plugin enforcement.
  - [ ] a required operation that cannot satisfy the specified guarantees remains an unresolved implementation blocker.
  - [ ] MUST NOT replace a missing pre-effect boundary with post-effect restoration, a custom Composer executable, a second dependency solver, or unsupported Composer internals.
  - [ ] MUST NOT make the Composer Plugin a mandatory Skeleton dependency until feasibility acceptance passes.
  - [ ] feasibility tests remain part of the canonical regression suite after implementation.

### Managed dependency lifecycle and Composer integration (MUST)

- [ ] Canonical dependency ownership:
  - [ ] Composer remains the exclusive dependency solver, package installation engine, and owner of standard Composer package metadata.
  - [ ] DependencySync remains the exclusive owner of configuration-driven Coretsia root requirements and managed dependency state.
  - [ ] the Composer Plugin enforces canonical DependencySync mutation policy within supported Composer execution paths.
  - [ ] preserve one authoritative composer.json, composer.lock, and vendor directory per consumer project.
  - [ ] no additional package manager, dependency solver, dependency lock file, or parallel reconciliation engine.
  - [ ] preserve the existing managedRequire and lastAppliedRequire ownership semantics.
  - [ ] MANAGED_STATE_CONFLICT remains a fail-closed ownership invariant.
  - [ ] MUST NOT automatically adopt manually modified managed requirements or overwrite lastAppliedRequire to conceal ownership conflicts.
  - [ ] application-owned Composer metadata, application provider declarations, autoload configuration, and third-party requirements remain outside DependencySync ownership.
  - [ ] preserve untracked project-owned requirements and preservedSatisfiers semantics.
  - [ ] protection of a package identity does not automatically transfer ownership of its root requirement to DependencySync.
  - [ ] the Framework bootstrap requirement and Composer Plugin bootstrap requirement are protected explicitly without misclassifying them as configuration-selected runtime modules.
- [ ] Protected package classification:
  - [ ] preserves the existing Coretsia Composer namespace boundary for managed lifecycle protection.
  - [ ] every canonical `coretsia/*` package identity is protected against unauthorized package mutations in a managed consumer project.
  - [ ] protection includes Framework, Composer Plugin, runtime packages, library packages, and transitive Coretsia package identities.
  - [ ] unauthorized installation of a previously absent Coretsia package is rejected independently of its current installation state.
  - [ ] the existing release installation catalog remains authoritative for runtime ModuleId to Composer package identity mapping.
  - [ ] package namespace classification MUST NOT confer DependencySync ownership of an existing root requirement.
  - [ ] managedRequire and lastAppliedRequire remain authoritative for configuration-driven root requirement ownership.
  - [ ] untracked Coretsia root requirements remain project-owned constraints and MUST NOT be automatically claimed, removed, or rewritten.
  - [ ] no independently maintained protected package registry, namespace exception list, or secondary installation catalog.
  - [ ] Composer Plugin and non-runtime bootstrap integration packages do not contribute runtime ModuleIds, preset roots, moduleOverrides, ModuleManifest entries, or runtime installation selection roots.
  - [ ] no implicit module discovery or activation through Composer Plugin execution.
- [ ] Managed manifest and resolved identity protection:
  - [ ] preserves existing DependencySync-managed root requirement ownership exclusively in require.
  - [ ] protects Coretsia package constraints in both require and require-dev against unauthorized mutation.
  - [ ] does not extend managedRequire ownership to require-dev.
  - [ ] preserves existing rejection of desired runtime requirements satisfied exclusively through require-dev.
  - [ ] protect Framework and Composer Plugin bootstrap constraints.
  - [ ] protect DependencySync-owned Composer metadata against unauthorized mutations.
  - [ ] protect the enabled canonical Composer Plugin admission policy and any Composer configuration changes that would disable required protection.
  - [ ] protect the resolved package set and exact canonical locked identities of protected packages, including normalized version and applicable source/dist references.
  - [ ] detect unauthorized protected package additions, removals, upgrades, downgrades, replacements, and same-version reference changes.
  - [ ] do not equate unchanged version constraints with unchanged resolved package identities.
  - [ ] extend the existing DependencySync-owned state in place at schemaVersion=1 with a deterministic protected package identity baseline sufficient to detect unauthorized lock mutations independently of constraint changes.
  - [ ] store only the minimum required canonical package identity projection; composer.lock remains the authoritative full resolved dependency graph.
  - [ ] no additional dependency lock file or duplicated complete Composer package metadata.
  - [ ] establish or advance the protected identity baseline only through an admitted bootstrap or successfully verified authorized DependencySync operation.
  - [ ] plan remains read-only installation planning; review and effectful lifecycle operations validate ownership and applicable protected identity invariants.
  - [ ] manual modification of protected requirements, managed state, or protected lock identities MUST NOT be silently accepted by update or upgrade.
  - [ ] distinguishes a genuinely uninitialized bootstrap project from an existing initialized project whose managed state predates protected identity baseline support.
  - [ ] MUST NOT treat a previously initialized ownership marker without protected identity metadata as an ordinary uninitialized bootstrap state.
  - [ ] MUST NOT silently establish a protected identity baseline from an already initialized installation.
  - [ ] admission of previously initialized projects requires an explicitly defined and verified ownership-baseline transition contract.
  - [ ] until that transition contract exists, previously initialized projects without the required baseline fail safely before managed dependency effects.
  - [ ] controlled update and upgrade compatibility claims are limited to releases participating in the supported managed lifecycle contract.
- [ ] Standard Composer operation policy:
  - [ ] composer require, remove, update, and bump remain available for consumer-owned third-party dependencies through verified supported mutation paths.
  - [ ] third-party operation admission is conditional on preservation of protected Coretsia root constraints, package membership, and exact locked identities.
  - [ ] a third-party operation that would remove, replace, or otherwise mutate a protected package MUST fail before the protected effect.
  - [ ] an operation that cannot be safely constrained through the supported Composer integration API MUST NOT be advertised as supported.
  - [ ] composer update without an explicit package list is supported only through an experimentally verified Composer integration that preserves the complete protected Coretsia package identity set.
  - [ ] preserves protected package membership, normalized versions, source references, and dist references independently of candidate pool filtering.
  - [ ] MUST NOT treat removal of alternative package versions from the solver pool as sufficient proof that the protected package remains in the resulting dependency graph.
  - [ ] composer update of explicitly selected protected packages is rejected outside an authorized Coretsia operation.
  - [ ] composer require of a protected Coretsia package or a protected constraint change is rejected.
  - [ ] composer remove of a protected Coretsia package is rejected.
  - [ ] composer bump MUST NOT rewrite protected Coretsia constraints.
  - [ ] validate all requested packages before applying a mixed protected/third-party command; reject the complete unauthorized command without partially applying permitted requirements.
  - [ ] preserve standard Composer dependency resolution for admitted third-party operations.
  - [ ] a third-party package requiring an unauthorized protected Coretsia mutation fails through the existing Composer dependency conflict or a bounded Coretsia policy diagnostic.
  - [ ] no silent Coretsia upgrade as a consequence of third-party dependency resolution.
  - [ ] normal Composer operations MUST NOT invoke DependencySync apply, update, or upgrade automatically.
  - [ ] do not implement protection solely through command-name filtering, package argument filtering, or post-operation repair.
  - [ ] enforce protected resolved identities during dependency solving and verify the applicable operation plan before protected manifest, lock, or vendor mutations can commit.
  - [ ] preserve protection under partial updates, wildcard package selectors, temporary constraints, transitive dependency updates, and --with-all-dependencies.
  - [ ] audit require/remove --no-update, --no-install, --dry-run, update --lock, update --with, bump-after-update, interactive package selection, and supported command aliases.
  - [ ] audit Composer configuration commands and alternative manifest/working-directory selection that can affect the managed project.
  - [ ] unsupported or unverifiable mutating Composer execution paths fail closed before protected state modification.
  - [ ] MUST NOT report successful third-party-only resolution when the protected package set or canonical identities changed.
  - [ ] MUST NOT weaken Composer security advisory handling, platform requirement validation, or dependency conflict resolution to preserve a protected package version.
  - [ ] explicitly distinguishes Composer commands that load and execute the active project plugin from commands operating without that plugin.
  - [ ] does not claim pre-effect interception of commands that do not dispatch the required active-plugin integration boundary.
  - [ ] detects observable changes to required plugin admission configuration during subsequent canonical DependencySync admission.
  - [ ] unsupported non-interceptable configuration mutations remain documented enforcement limitations.
  - [ ] MUST NOT describe later detection of a disabled plugin as prevention of the original configuration mutation.
- [ ] Composer Plugin boundary:
  - [ ] introduces the dedicated coretsia/composer-plugin distribution package with Composer package type composer-plugin.
  - [ ] uses the canonical Composer PluginInterface lifecycle and only required Composer event subscriptions.
  - [ ] selects the supported minimum Composer version and composer-plugin-api constraint from actual hook availability and verified execution ordering.
  - [ ] audit supported Composer event boundaries, including pre-command-run, pre-pool-create, pre-operations-exec, and applicable command/update events.
  - [ ] do not assume all Composer commands dispatch identical events or that installation-operation events protect lock-only operations.
  - [ ] demonstrate pre-effect protection for every admitted mutating command variant on the supported Composer version matrix.
  - [ ] Composer integration feasibility is established before implementing the complete managed lifecycle.
  - [ ] verifies actual Composer event ordering through executable integration fixtures.
  - [ ] verifies protected root manifest mutation admission before require, remove, config, bump, and manifest-only effects.
  - [ ] verifies exact protected package membership and identity preservation before lock publication, including --no-install execution.
  - [ ] verifies Composer Plugin command lifecycle coverage independently of script execution.
  - [ ] does not assume pre-pool-create filtering alone can prevent protected package removal or guarantee required package membership.
  - [ ] does not rely exclusively on pre-operations-exec for operations that do not execute vendor installation.
  - [ ] explicitly identifies Composer commands and option combinations that cannot be safely admitted through the supported plugin API.
  - [ ] unsupported mutation variants fail closed where the active Composer Plugin can intercept them before effects.
  - [ ] if a required standard operation cannot be protected through the supported Composer API, this remains an implementation blocker requiring an explicit architectural resolution.
  - [ ] MUST NOT replace missing pre-effect enforcement with post-effect manifest restoration or an undocumented Composer CLI patch.
  - [ ] no unsupported Composer internals, modified Composer executable, or independent dependency solver.
  - [ ] pool filtering alone is insufficient when it cannot guarantee preservation of required protected package membership and exact resolved identities.
  - [ ] do not claim a post-update check provides pre-mutation protection.
  - [ ] no dependency on an initialized Kernel runtime, application container, HTTP runtime, normal CLI host, or compiled artifacts.
  - [ ] Composer Plugin MUST NOT call ProjectDependencySync::create() during activation or command admission.
  - [ ] consumes the existing Kernel-owned non-booting protection integration service directly.
  - [ ] obtains authoritative root package, local repository, locker, and project execution context through the active Composer invocation.
  - [ ] does not assume Composer's own process-global InstalledVersions represents the installed consumer project.
  - [ ] does not load the consumer application container or execute application-owned providers.
  - [ ] consumer PHP fresh-process verification continues to use the existing InstalledProjectVerifier and canonical Composer runtime provenance checks.
  - [ ] no second consumer runtime metadata provider.
  - [ ] no reverse dependency from Coretsia runtime modules to the Composer Plugin execution adapter.
  - [ ] the Composer Plugin consumes the canonical non-booting Kernel DependencySync protection integration API.
  - [ ] existing Kernel owners remain authoritative for managed state admission, package identity decoding, reconciliation, and verification.
  - [ ] no separate shared protection policy package or duplicated DependencySync implementation.
  - [ ] no duplication of DependencySync ownership, package classification, reconciliation, or authorization policy inside Composer event handlers.
  - [ ] Composer Plugin activation is explicitly authorized through the Skeleton root Composer allow-plugins configuration.
  - [ ] no wildcard authorization of unrelated Composer plugins.
  - [ ] the Composer Plugin MUST NOT modify managedRequire or lastAppliedRequire independently.
  - [ ] plugin activation, deactivation, and replacement do not perform dependency synchronization or application runtime boot.
  - [ ] plugin failures use stable bounded diagnostics through Composer IO facilities, without requiring the normal Coretsia CLI output pipeline.
  - [ ] the guard is a supported workflow enforcement boundary, not a security boundary against an actor controlling the project filesystem, PHP process, or Composer executable.
- [ ] Bootstrap and deployment:
  - [ ] composer create-project coretsia/skeleton <directory> remains supported.
  - [ ] initial installation before Composer Plugin activation may establish only the admitted bootstrap dependency closure and explicitly declared initial consumer requirements.
  - [ ] validate initial bootstrap identity and plugin installation through the existing project-owned DependencySync admission path.
  - [ ] the absence of an initial managed state is accepted only for a validated bootstrap-only Coretsia dependency closure.
  - [ ] bootstrap validation uses the admitted Framework and Composer Plugin requirements, available lock identities, and canonical dependency closure.
  - [ ] ordinary third-party Composer operations before the first managed apply preserve the existing bootstrap Coretsia lock identities.
  - [ ] absence of the ownership marker with observable non-bootstrap Coretsia runtime package state fails closed.
  - [ ] absence of all local evidence of previous initialization MUST NOT be described as reliably detectable.
  - [ ] no secondary initialization marker or independent dependency ownership storage.
  - [ ] subsequent managed runtime package installation is performed through coretsia apply.
  - [ ] composer install with a valid composer.lock remains supported for a fresh vendor directory and existing consumer installations.
  - [ ] lock-based installation restores previously resolved protected identities without authorizing dependency resolution changes.
  - [ ] composer install --no-dev preserves canonical Composer production installation semantics.
  - [ ] composer reinstall of an admitted locked identity does not authorize a version or reference change.
  - [ ] composer dump-autoload and standard read-only Composer commands remain supported.
  - [ ] composer install without composer.lock is an explicit admitted bootstrap case, not an unrestricted update path for an initialized managed project.
  - [ ] do not create a mandatory global Composer Plugin installation or require modification of COMPOSER_HOME.
  - [ ] preserve standard Composer deployment and CI/CD compatibility.
- [ ] Authorized Composer execution:
  - [ ] apply, update, and upgrade are the only project-owned DependencySync operations authorized to execute managed Composer effects.
  - [ ] all effectful operations use the existing exclusive project synchronization lock and authoritative consumer application root.
  - [ ] validate current managed ownership, protected package identities, effective bootstrap configuration, and relevant Composer state before authorizing effects.
  - [ ] establish one operation-scoped authorization bound to the authoritative project, operation kind, approved mutation scope, and validated pre-effect state.
  - [ ] authorization MUST NOT be reusable across projects, operations, or subsequent invocations.
  - [ ] no persistent global bypass, unrestricted environment-variable authorization, or public bypass flag for protected mutation policy.
  - [ ] when an invocation-local authorization receipt or environment transport is necessary, validate its provenance and bounded scope under the existing synchronization lock.
  - [ ] authorization material is temporary, is not public CLI output, and is removed when no longer required.
  - [ ] preserve exact argv execution and supported native Windows/POSIX process behavior.
  - [ ] preserve existing default-deny Composer scripts and unrelated Composer plugins policy.
  - [ ] internal Composer execution preserves the existing default-disabled script and plugin policy.
  - [ ] protected mutations performed with Composer plugins disabled remain subject to independent canonical DependencySync admission and final verification.
  - [ ] update and upgrade phases that may replace the active Composer Plugin or its loaded protection dependencies MUST execute with scripts and plugins disabled.
  - [ ] authorization flags incompatible with safe self-replacement fail before Composer effects.
  - [ ] existing explicitly authorized apply plugin execution remains supported only where the operation can preserve the loaded plugin/protection implementation throughout the Composer process.
  - [ ] where the Coretsia Composer Plugin executes during an authorized internal operation, it consumes the bounded parent-owned operation scope.
  - [ ] no unconditional plugin bypass or mandatory activation of unrelated Composer plugins.
  - [ ] MUST NOT enable unrelated Composer plugins merely to permit Coretsia dependency synchronization.
  - [ ] preserve constrained update scope and existing broad-update authorization semantics.
  - [ ] preserve third-party root constraints and protected third-party resolved identities according to the canonical DependencySync policy.
  - [ ] a conflicting third-party requirement remains an explicit dependency conflict; no silent removal, constraint widening, or unauthorized third-party package update.
  - [ ] standard admitted mutating Composer operations and DependencySync operations synchronize through the same canonical `var/locks/dependency-sync.lock` anchor.
  - [ ] unauthorized external Composer mutations acquire the existing exclusive nonblocking project lock before mutable project state is admitted.
  - [ ] the lock remains held throughout the complete admitted Composer command lifecycle, not merely during an individual event callback.
  - [ ] authorized internal Composer subprocesses validate the parent-owned operation scope without recursively acquiring the same exclusive lock.
  - [ ] release the lock through bounded orderly command completion and failure handling.
  - [ ] preserve existing persistent lock-anchor semantics.
  - [ ] extend the existing Foundation ScopedFileLock primitive with explicit scoped lock ownership only where required by the Composer event lifecycle.
  - [ ] no duplicate flock implementation, additional lock path, or independent Composer transaction mechanism.
- [ ] Controlled update:
  - [ ] canonical entrypoint: php coretsia update.
  - [ ] update accepts no positional release constraint and does not implicitly widen the current Framework constraint.
  - [ ] resolves eligible compatible Coretsia package versions within the current admitted Framework release line using Composer.
  - [ ] supports compatible patch updates and compatible minor updates under stable major-version constraints.
  - [ ] MUST NOT cross the existing Framework release constraint.
  - [ ] preserves the existing root Framework constraint even when the resulting stable release catalog advances managed runtime package lower bounds within the admitted compatible release range.
  - [ ] preserves compatible Composer Plugin bootstrap constraints according to the canonical resulting release compatibility policy.
  - [ ] does not force existing project-owned root constraints to match the newly installed package version.
  - [ ] preserves current consumer-owned requirements and application metadata.
  - [ ] validates existing managed ownership before executing Composer effects.
  - [ ] applies canonical constrained Coretsia update scope even when the existing configuration-derived installation plan has no managed requirement writes.
  - [ ] does not equate an unchanged configuration-derived plan with absence of available package updates.
  - [ ] reconciles the resulting release installation catalog through the existing DependencySync planning and reconciliation mechanism.
  - [ ] supports newly required runtime packages or removal of obsolete previously managed requirements only when prescribed by the resulting canonical installation plan.
  - [ ] verifies the final manifest, lock, installed state, protected identities, and effective active-target ModulePlans in a fresh PHP process.
  - [ ] repeated update with equivalent repository availability and already satisfied desired state returns a truthful no-change result.
  - [ ] no implicit upgrade to an incompatible release line.
- [ ] Controlled upgrade:
  - [ ] canonical entrypoint: php coretsia upgrade <constraint>.
  - [ ] requires exactly one explicit target Framework release constraint.
  - [ ] admits exactly one canonical caret constraint of the form `^MAJOR.MINOR.0` using the existing synchronized release-line versioning policy.
  - [ ] rejects malformed, empty, ambiguous, wildcard, unrestricted, compound, and unsupported development constraints.
  - [ ] for pre-stable releases, a forward minor release-line transition requires upgrade.
  - [ ] for stable releases, a compatible minor update within the existing admitted major constraint uses update.
  - [ ] a forward stable major release-line transition requires upgrade.
  - [ ] rejects downgrade requests and target constraints that do not represent an admitted forward incompatible release-line transition.
  - [ ] an explicit upgrade constraint authorizes only its admitted semantic-version range.
  - [ ] Composer remains authoritative for actual target version resolution and dependency compatibility.
  - [ ] no independent general-purpose semantic-version resolver.
  - [ ] does not infer a target release from the latest available package or installed third-party metadata.
  - [ ] validates the complete current managed state before changing any protected root constraint.
  - [ ] the explicit target constraint authorizes only the validated transition to the selected Framework release line.
  - [ ] preserves protected bootstrap package compatibility and the required Composer Plugin dependency closure.
  - [ ] preserves the existing synchronized Coretsia release-line versioning policy.
  - [ ] derives managed runtime package constraints exclusively from the resulting canonical ReleaseInstallationCatalog::publicConstraint().
  - [ ] derives protected Framework and Composer Plugin bootstrap constraints from the explicitly admitted target release constraint and canonical release compatibility policy.
  - [ ] MUST NOT introduce heterogeneous managed runtime package constraints or independent per-package release policies.
  - [ ] MUST NOT perform blind namespace-wide replacement of package constraints or lastAppliedRequire.
  - [ ] resolves target bootstrap compatibility and the target release installation catalog before committing final managed dependency reconciliation.
  - [ ] the currently installed release catalog MUST NOT be treated as authoritative for the target Framework release.
  - [ ] support managed package additions, removals, and constraint changes prescribed by the target release installation catalog.
  - [ ] obsolete previously managed requirements MUST NOT make a valid target release unreachable solely because the previous release catalog is being retained during target resolution.
  - [ ] controlled update and upgrade reuse one canonical multi-phase ComposerSyncCoordinator effect lifecycle when resulting-release reconciliation is required.
  - [ ] validates and captures the original complete managed state before the first phase.
  - [ ] retains the original managed ownership baseline independently of temporary candidate manifest mutations.
  - [ ] the bootstrap resolution phase may temporarily remove only previously managed runtime root requirements that would prevent admission of the requested resulting release.
  - [ ] preserves every untracked project-owned requirement and unrelated Composer metadata throughout all phases.
  - [ ] resolves the compatible Framework and Composer Plugin bootstrap constraints through Composer.
  - [ ] after bootstrap replacement, a fresh resulting-release PHP process produces the canonical configuration-driven installation plan.
  - [ ] reconciles the resulting installation plan using the original validated ownership baseline and the admitted temporary transition state.
  - [ ] temporary intermediate state is not admitted as a normal initialized project state and MUST NOT be automatically accepted by an unrelated invocation.
  - [ ] executes required final Composer effects through the existing DependencySync process runner and synchronization boundary.
  - [ ] final installed-state verification validates the resulting approved plan rather than the superseded source-release plan.
  - [ ] intermediate successful phases MUST NOT discard the original recovery receipt or report lifecycle success.
  - [ ] final successful verification and managed-state finalization are the only completion boundary.
  - [ ] no deletion or silent replacement of untracked project-owned requirements to make an upgrade resolve.
  - [ ] retain canonical managed ownership across the complete upgrade; do not discard the ownership marker to bypass MANAGED_STATE_CONFLICT.
  - [ ] verify the resulting installed Framework satisfies the explicitly requested target constraint.
  - [ ] verify the resulting installation plan against the target release catalog and effective application configuration.
  - [ ] commit final managed constraints, managed ownership, and protected package identities only through the validated reconciliation and fresh-process verification contract.
  - [ ] no automatic modification of application source code, application provider declarations, runtime configuration, or public entrypoints.
  - [ ] application-level breaking-change migrations remain outside automatic dependency upgrade ownership.
  - [ ] distinguishes supported managed-lifecycle release transitions from installations predating the required managed state and fresh-process protocol contracts.
  - [ ] MUST NOT claim automatic upgrade support for historical releases whose installed project launcher, managed state, or verification worker does not implement the required lifecycle contract.
- [ ] Process isolation and self-update:
  - [ ] all managed operations that replace installed Coretsia code preserve the existing fresh-process verification boundary.
  - [ ] after Composer replaces installed Coretsia packages, subsequent planning, reconciliation, or verification that depends on the resulting release MUST execute in a fresh PHP process.
  - [ ] the pre-effect process MUST NOT lazily load replacement vendor classes or execute a mixed old/new Kernel implementation.
  - [ ] the parent process loads all code required for its remaining process orchestration, protocol validation, recovery handling, and lock release before the first installed-code replacement.
  - [ ] alternatively, remaining orchestration executes through an explicitly isolated immutable execution boundary that does not autoload replacement vendor classes.
  - [ ] parent-owned recovery and synchronization remain active until the resulting-release worker has completed.
  - [ ] the resulting-release worker receives only explicitly admitted operation input through the existing bounded subprocess protocol.
  - [ ] do not invoke the public apply entrypoint recursively from update or upgrade.
  - [ ] the existing fresh-process protocol MUST support the required resulting-release planning response rather than accepting only the current verification success/error response.
  - [ ] verify the target Framework, Kernel, Composer Plugin, and release installation catalog identities in the resulting process.
  - [ ] preserve an authoritative parent orchestration and synchronization boundary across every required subprocess.
  - [ ] avoid recursive lock acquisition, detached mutation processes, and unbounded subprocess execution.
  - [ ] no independent command runner, Composer resolver, or application runtime bootstrap.
  - [ ] the operation MUST NOT report success before all required Composer effects and fresh-process verification complete successfully.
- [ ] Recovery and consistency:
  - [ ] extend the existing DependencySync recovery lifecycle to apply, update, and upgrade.
  - [ ] persist sufficient pre-effect recovery material before the first protected manifest or Composer effect.
  - [ ] retain recovery material across every phase of a multi-phase update or upgrade.
  - [ ] account for Framework and Composer Plugin self-replacement, composer.json changes, composer.lock changes, and installed vendor state.
  - [ ] preserve the existing distinction between pre-effect failure and failure after effectful execution has started.
  - [ ] preserve RECOVERY_REQUIRED when the resulting installation cannot be safely verified.
  - [ ] MUST NOT claim atomic rollback across Composer manifest, lock, vendor files, scripts, or plugin side effects.
  - [ ] do not overwrite or discard a retained recovery receipt required by an incomplete previous operation.
  - [ ] successful verified operations discard their own recovery material and prune empty owned recovery parents according to the existing recovery-directory lifecycle.
  - [ ] receipt-discard success and empty-parent pruning success are distinct cleanup outcomes.
  - [ ] failure to prune an otherwise empty parent after verified successful dependency effects MUST NOT invalidate the verified dependency result.
  - [ ] failure to discard required receipt material follows the existing recovery-storage failure boundary.
  - [ ] cleanup diagnostics MUST NOT claim rollback, successful deletion, or recovery completion when those effects did not occur.
  - [ ] read-only operations and preflight-determined no-op operations do not create recovery material.
  - [ ] operations requiring actual Composer effects may temporarily create recovery material even when the resulting dependency graph is unchanged.
  - [ ] successful unchanged-result operations discard temporary recovery material before returning success.
  - [ ] interrupted operations preserve sufficient existing recovery evidence for explicit recovery.
  - [ ] no separate recovery schema, recovery manager, or parallel ownership state.
- [ ] Diagnostics and external bypass:
  - [ ] unauthorized protected mutations produce a stable bounded diagnostic identifying the admitted operation and actionable canonical Coretsia command.
  - [ ] configuration-driven package installation/removal guidance points to module selection and coretsia plan/review/apply.
  - [ ] compatible protected package update guidance points to coretsia update.
  - [ ] release-line constraint change guidance points to coretsia upgrade.
  - [ ] preserve MANAGED_STATE_CONFLICT for existing managed ownership violations.
  - [ ] distinguish protected constraint conflicts, protected identity conflicts, unsupported Composer mutation paths, unavailable protection, invalid upgrade targets, and recovery-required failures.
  - [ ] reuse existing DependencySync exception and machine-output boundaries; extend bounded reason/code contracts only where necessary.
  - [ ] acknowledge that --no-plugins, disabled plugins, direct file modification, missing installed plugins, and externally controlled processes can bypass Composer Plugin enforcement.
  - [ ] detect observable unauthorized resulting state through subsequent DependencySync admission and CI conformance checks.
  - [ ] do not claim detection when both the protected state and its local identity baseline were deliberately replaced by an actor controlling the filesystem.
  - [ ] no automatic acceptance or repair of unauthorized protected mutations.
  - [ ] no raw process environment, arbitrary Composer arguments, credentials, authorization material, absolute paths, or Throwable diagnostics in Coretsia-owned public output.
  - [ ] documents Composer execution paths that do not activate or dispatch the required project plugin events.
  - [ ] distinguishes prevention within verified supported execution paths from subsequent detection of observable protected state divergence.
- [ ] Runtime artifact boundary:
  - [ ] dependency installation, update, and upgrade do not implicitly compile or publish Kernel or Routing artifacts.
  - [ ] existing immutable artifact generations remain subject to canonical generation fingerprint and readiness verification.
  - [ ] existing generation fingerprints continue to represent their currently admitted configuration, ModulePlan, source, and compiled container graph inputs.
  - [ ] changes affecting those admitted inputs remain detectable through the existing canonical cache verification mechanism.
  - [ ] MUST NOT claim that every installed package version or reference change is independently detected by the existing Kernel generation fingerprint.
  - [ ] after an effectful Coretsia package update or release-line upgrade, consumers explicitly rebuild affected Kernel generations and validate and compile affected Routing artifacts before runtime execution.
  - [ ] no automatic runtime artifact publication, package-identity invalidation registry, or implicit runtime repair.
  - [ ] the consumer explicitly prepares affected target artifacts through existing Kernel and Routing commands.
  - [ ] no implicit runtime cache repair, secondary artifact invalidation registry, or new artifact schema.

### Installed-consumer command correctness and regression closure (MUST)

- [ ] Reproduce and diagnose the observed installed-consumer regressions before implementing fixes:
  - [ ] `config:compile --target=web`: configuration merge succeeds, container graph compilation fails, exit code 1, `CORETSIA_KERNEL_OPS_FAILED: operation-failed`.
  - [ ] `cache:verify --target=web`: the expected container graph fails to compile before artifact classification, exit code 1, same generic reason.
  - [ ] reproduce the reported `routes:validate --app=web` and `routes:compile --app=web` results with exit code 0 and route_count = 0.
  - [ ] absence of application-owned route declarations in the pre-implementation Skeleton is a missing application capability, not a Routing compiler defect.
  - [ ] after introducing the canonical shipped application provider declarations and home route, route_count = 0 is a regression that MUST be diagnosed and corrected in the owning boundary.
  - [ ] `var/dependency-sync/recovery` remains empty after ComposerManifestStore::discardRecoverySnapshot() removes the receipt directory without pruning its empty owned parent directories.
  - [ ] reproduce the existing ComposerManifestStore recovery snapshot/discard lifecycle and verify safe empty-parent cleanup.
  - [ ] reproduce using both the actual Skeleton distribution in an isolated installed project and the exact failing consumer state when available; record installed package versions/references, root application metadata/autoload, effective target-local configuration, selected modules and factory selection using safe test evidence.
  - [ ] identify the first failing owner boundary and concrete cause for each regression; do not assume all failures share one cause or are caused by application providers, missing factories, or Windows.
  - [ ] explicitly reproduces the existing default `http.factory = external` configuration without effective ResponseFactoryInterface and StreamFactoryInterface bindings.
  - [ ] distinguishes expected unresolved required factory services from an actual container graph compiler regression.
  - [ ] missing required external factory bindings remain a valid fail-closed compilation failure.
  - [ ] verifies successful graph compilation after providing the documented compatible factory configuration and dependencies.
  - [ ] preserves existing ContainerGraphCompletenessValidator required-service validation without introducing placeholder bindings or conditional validation bypasses.
  - [ ] reuses the existing KernelServiceProvider AppTargetProviderInterface binding backed by the authoritative ModulePlan.
  - [ ] MUST NOT introduce an additional application-owned AppTargetProvider implementation, duplicate target binding, or independent target resolver.
  - [ ] distinguish a stale/mixed consumer installation or missing documented prerequisite from a framework defect; verify fresh installation independently; do not weaken valid prerequisite checks to make an outdated installation pass.
  - [ ] audit every documented command in `docs/guides/commands.md`, including package-contributed commands, and fix confirmed defects in their existing owners; command absence under an intentionally unselected owner is not a defect.
  - [ ] record a regression test for every confirmed root cause; a successful CLI exit alone is insufficient evidence.
- [ ] Target and host isolation:
  - [ ] the Console source operations host owns normal CLI dispatch and its UnitOfWork; the explicitly requested target owns its effective BootstrapConfig, ModuleResolution, configuration, provider plan, paths, and artifact computation.
  - [ ] all source-host and compilation entrypoints reuse the same authoritative application root and canonical target-local provider planning; no ambient Console target or config snapshot may replace the requested target.
  - [ ] preserve distinct command availability and target module selection; a module enabled only in Web/API does not contribute commands to Console.
  - [ ] do not force HTTP, HttpApp, Problem Details, Worker, or optional modules into the shipped Console plan just to pass tests; where a documented command needs its owner, use a separate explicitly configured consumer fixture and canonical dependency closure.
  - [ ] do not change DependencySync activeTargets semantics or make activeTargets an implicit runtime CLI target selector.
  - [ ] preserve programmatic applications without root provider declarations and legitimate empty route tables.
- [ ] Kernel operations and Routing invariants:
  - [ ] repair all affected call sites and DI construction sites for canonical provider planning, definition collection, graph completeness, configuration hashing, generation compilation and verification.
  - [ ] validate existing required service references and runtime seed admission; application-owned `HomeAction` resolves `AppTargetProviderInterface` through the existing declarative graph; no placeholder binding, fallback construction, skipped validation, or source-only wiring.
  - [ ] for each prepared shipped Web/API target, `config:compile` publishes the complete canonical Kernel generation; `config:hash` agrees with the documented generation/fingerprint contract; `cache:verify` reports `clean` with exit 0 after compilation.
  - [ ] `cache:verify` independently calculates expected inputs without publishing or repairing; preserve exit codes 0/2/3 for clean/dirty/invalid and 1 for operation failure.
  - [ ] retain independent Routing publication and Kernel generation ownership; neither `config:compile` nor `cache:verify` implicitly generates routes; Routing does not change the Kernel current-generation reference.
  - [ ] `routes:validate` and `routes:compile` consume the same selected target source host and existing RoutesCompiler; the exact shipped route table contains one `home` route with GET, `/`, handler `home`, provided by `app.routes`.
  - [ ] assert route_count = 1 for the unchanged shipped Web and API application, verify the actual published route content via canonical artifact admission, and execute the home action through the real HTTP runtime; do not make nonzero route_count a global Routing requirement.
  - [ ] preserve read-only validation, deterministic equivalent artifact bytes, publication locking and previous valid artifacts on pre-commit failure.
- [ ] Command diagnostics:
  - [ ] audit the existing error conversion path from provider admission, definition collection, graph completeness, Kernel operations and Routing through normal CLI rendering.
  - [ ] preserve canonical public error codes, envelopes, exit codes and redaction; propagate existing specific safe owner reason tokens where admitted; where existing reason contracts are insufficient, extend the existing owner mapping in place with bounded allowlisted reasons and tests, not a parallel renderer.
  - [ ] distinguish invalid target or configuration, invalid application declaration/provenance, missing required modules, provider/definition failures, unresolved required services, factory readiness, and artifact failures when they are the actual cause; never infer missing packages from generic Throwable messages.
  - [ ] `operation-failed` remains a safe fallback for unexpected failures, not a substitute for an existing classified reason; no raw exception message, stack trace, arbitrary paths, configuration values, credentials, or unredacted service metadata in public CLI output.
  - [ ] preserve canonical CLI output formatting and single JSON envelope when explicitly requested, and existing separation of diagnostic logs from machine output; no new logging schema or debug bypass.
  - [ ] preserve existing normal CLI UnitOfWork, workflow step lifecycle and ultra-early doctor / project-owned DependencySync boundaries.
- [ ] DependencySync recovery directory lifecycle:
  - [ ] audit the existing recovery snapshot creation, retention and discard owners reached by ProjectDependencySync; modify the actual existing owners rather than creating an additional recovery manager.
  - [ ] apply the same canonical recovery lifecycle to apply, update, and upgrade.
  - [ ] `plan`, `review`, preflight-determined no-op operations, and failures before recovery material becomes necessary MUST NOT create recovery receipts or recovery directories.
  - [ ] create the recovery directory lazily only when required to persist the existing pre-effect recovery snapshot; complete required recovery material before the first protected manifest mutation or Composer effect.
  - [ ] retain the original recovery baseline across all required phases of a controlled update or upgrade.
  - [ ] subsequent phases MUST NOT replace the original recovery baseline with a partially updated installation state.
  - [ ] successful effectful operations and fresh-process verification discard their own receipt; remove the empty `var/dependency-sync/recovery` directory and then the empty `var/dependency-sync` parent only if owned by DependencySync and safe to remove.
  - [ ] an operation requiring Composer resolution may temporarily create recovery material even when the resulting dependency graph is unchanged; successful completion removes that material according to the canonical cleanup contract.
  - [ ] an explicitly invoked successful apply, update, or upgrade may prune an existing empty owned recovery directory under the existing project lock; read-only commands MUST NOT perform cleanup.
  - [ ] perform bounded, non-recursive empty-parent pruning under existing exclusive synchronization; never delete `var/`, the lock path, unrelated files, other receipts, unknown entries, or paths outside the authoritative application root; do not follow symlinks or unsafe filesystem indirections.
  - [ ] preserve every required recovery receipt after protected manifest, Composer execution, post-update reconciliation, or fresh-process verification failure and the existing `RECOVERY_REQUIRED` semantics; no cleanup of evidence required for recovery.
  - [ ] preserve truthful operation outcomes: an empty-parent pruning failure after verified successful effects MUST NOT be represented as a rollback or as a failed Composer transaction; handle required receipt-discard failures according to the existing recovery contract and test safe failure diagnostics. Do not falsely claim successful cleanup.
  - [ ] preserve exact argv, scoped operation authorization, script/plugin authorizations, constrained Composer scope, locked replanning, protected third-party identities and fresh-process verification.
  - [ ] preserves the existing recovery receipt storage format and original composer.json.original and optional composer.lock.original snapshots.
  - [ ] original manifest and lock snapshots remain authoritative for the pre-operation managed constraints and protected package identities.
  - [ ] no additional recovery metadata format unless the required recovery invariant cannot be represented by the existing original snapshots.
  - [ ] no independent recovery manager, recovery schema version, transaction engine, or automatic destructive rollback.

### Skeleton HTTP packaging boundary (MUST)

- HTTP front controllers are executable application entrypoints, not framework configuration defaults.
- shared bootstrap code remains outside every public docroot.
- the Skeleton root `config/http.php` MUST remain absent.
- transport implementation dependencies remain explicitly application-owned.
- canonical package defaults and Kernel module selection remain unchanged.
- `tools/gates/no_skeleton_http_default_gate.php` remains unchanged.
- no gate exception or allowlist entry is introduced.

### Deliverables (MUST)

#### Creates

Composer integration package:
- [ ] `packages/composer-plugin/`
  - [ ] canonical special distribution package with Composer identity `coretsia/composer-plugin`
  - [ ] extends the existing special distribution taxonomy alongside Framework and Skeleton
  - [ ] no new layered package category or runtime package kind
  - [ ] uses the canonical package namespace `Coretsia\ComposerPlugin\`
  - [ ] contains the canonical package composer.json, PSR-4 source namespace, license, README, and applicable package documentation
  - [ ] Composer package type is `composer-plugin`
  - [ ] requires PHP according to the canonical Coretsia PHP constraint
  - [ ] declares the verified minimum supported composer-plugin-api constraint
  - [ ] declares one canonical Composer Plugin entrypoint through extra.class
  - [ ] is distributed through the existing release and package publication mechanisms
  - [ ] is not a runtime module
  - [ ] no runtime module descriptor, module class, module provider, configuration root, reserved tag, or runtime artifact
  - [ ] no runtime module registration in the release installation catalog
  - [ ] explicitly requires `coretsia/core-kernel` through the canonical synchronized public release constraint
  - [ ] consumes only the narrowly exposed non-booting Kernel DependencySync protection integration API
  - [ ] no dependency on an initialized Kernel, application container, generated artifacts, or application runtime
  - [ ] Kernel MUST NOT depend on the Composer Plugin distribution
  - [ ] no dependency cycle between Framework, Kernel, Composer Plugin, and Skeleton

- [ ] `packages/composer-plugin/src/CoretsiaComposerPlugin.php`
  - [ ] final class implementing Composer PluginInterface
  - [ ] implements EventSubscriberInterface for the verified supported Composer events
  - [ ] canonical Composer Plugin entrypoint
  - [ ] delegates command admission and dependency resolution protection to explicit collaborators
  - [ ] uses Composer-owned invocation context and IO
  - [ ] retains only invocation-local operation state
  - [ ] owns activation, deactivation, and uninstall lifecycle
  - [ ] releases invocation-owned synchronization resources through the verified completion boundary
  - [ ] does not boot Kernel or the application container
  - [ ] does not independently implement DependencySync ownership policy

- [ ] `packages/composer-plugin/src/Command/ComposerCommandAdmission.php`
  - [ ] final Composer-specific command admission adapter
  - [ ] consumes the verified supported Composer command event boundary
  - [ ] normalizes supported command names, aliases, package selectors, and mutation-relevant options
  - [ ] delegates protected dependency policy to ManagedDependencyProtection
  - [ ] distinguishes ordinary third-party operations, authorized managed operations, and unsupported mutation paths
  - [ ] validates the complete command before permitting protected effects
  - [ ] no independent manifest mutation, dependency solver, or reconciliation policy
  - [ ] no raw command argument diagnostics

- [ ] `packages/composer-plugin/src/Resolution/ComposerResolutionProtection.php`
  - [ ] final Composer-specific dependency resolution integration adapter
  - [ ] consumes only experimentally verified supported Composer integration APIs
  - [ ] delegates protected package classification and identity comparison to ManagedDependencyProtection
  - [ ] preserves protected package membership and exact resolved identities through the admitted Composer resolution boundary
  - [ ] rejects unauthorized protected package additions, removals, replacements, and reference changes before the applicable protected effect
  - [ ] no independent dependency solving, package downloading, lockfile writing, or installation engine
  - [ ] no post-effect restoration as a substitute for pre-effect enforcement

- [ ] `packages/core/kernel/src/DependencySync/Composer/ManagedDependencyProtection.php`
  - [ ] final stateless Kernel-owned Composer protection integration service
  - [ ] exposes the minimal supported non-booting integration API required by the Composer Plugin
  - [ ] reuses canonical managed state admission extracted from the existing ComposerRootReconciler
  - [ ] reuses existing ComposerManifestStore manifest, lock, and package identity admission
  - [ ] reuses existing DependencySync package identity verification primitives where applicable
  - [ ] consumes the existing release installation catalog where runtime package classification is required
  - [ ] determines protected mutation scope without performing Composer dependency resolution
  - [ ] contains no Composer PluginInterface, Composer event classes, runtime container boot, or normal CLI dispatch dependency
  - [ ] does not independently reconcile, publish, or restore composer.json
  - [ ] no duplicated managed state parser, package identity decoder, or reconciliation implementation
  - [ ] no separate shared dependency policy distribution package

- [ ] `packages/composer-plugin/composer.json`
  - [ ] name = `coretsia/composer-plugin`
  - [ ] type = `composer-plugin`
  - [ ] canonical PHP requirement
  - [ ] verified supported composer-plugin-api requirement
  - [ ] direct coretsia/core-kernel dependency using the canonical public release constraint
  - [ ] PSR-4 namespace `Coretsia\ComposerPlugin\`
  - [ ] extra.class identifies CoretsiaComposerPlugin
  - [ ] no runtime module metadata
  - [ ] no dependency on Skeleton or Framework metapackage
  - [ ] no cyclic package dependency

- [ ] `packages/composer-plugin/LICENSE`
  - [ ] matches the canonical repository license requirements

- [ ] `packages/composer-plugin/NOTICE`
  - [ ] matches the canonical package attribution requirements

- [ ] `packages/composer-plugin/SECURITY.md`
  - [ ] follows canonical package security documentation
  - [ ] distinguishes workflow enforcement from filesystem or process security
  - [ ] documents supported vulnerability reporting

- [ ] `packages/composer-plugin/README.md`
  - [ ] documents the verified Composer version and API support matrix
  - [ ] documents admitted and rejected Composer mutation paths
  - [ ] documents explicit plugin authorization
  - [ ] documents protected dependency policy ownership
  - [ ] documents observable bypass detection and enforcement limitations
  - [ ] references canonical DependencySync operation documentation
  - [ ] does not duplicate Kernel ownership or reconciliation specifications

Controlled dependency lifecycle:
- [ ] controlled update behavior within the existing ComposerSyncCoordinator
  - [ ] belongs to the canonical Kernel DependencySync implementation
  - [ ] consumes the existing project package planner, Composer root reconciler, Composer execution, project lock, and recovery boundaries
  - [ ] preserves the existing Framework release constraint
  - [ ] executes an explicitly authorized constrained Coretsia update
  - [ ] reconciles the resulting release installation catalog in a fresh process
  - [ ] verifies final protected identities and managed state
  - [ ] no independent Composer execution implementation

- [ ] controlled upgrade behavior within the existing ComposerSyncCoordinator
  - [ ] belongs to the canonical Kernel DependencySync implementation
  - [ ] consumes an explicitly validated target Framework release constraint
  - [ ] validates current ownership and protected identity state
  - [ ] orchestrates target bootstrap resolution and target catalog reconciliation
  - [ ] supports target catalog package additions, removals, and constraint changes
  - [ ] preserves one authoritative project lock and recovery baseline across all phases
  - [ ] uses fresh-process execution after installed Coretsia package replacement
  - [ ] no blind namespace-wide constraint rewriting
  - [ ] no automatic adoption of externally modified managed state

- [ ] operation-scoped managed mutation authorization
  - [ ] shared by the existing DependencySync execution boundary and Composer Plugin admission
  - [ ] bound to the authoritative consumer project, approved operation, current synchronization lock, and permitted mutation scope
  - [ ] temporary and invocation-local
  - [ ] admits only the necessary protected package and manifest effects
  - [ ] rejects expired, mismatched, incomplete, or unrelated authorization material
  - [ ] no global or persistent protected mutation bypass
  - [ ] no independent synchronization lock

Tests:
- [ ] `tools/tests/Integration/SkeletonComposerProtectionTest.php`
  - [ ] uses an isolated installed consumer project created from the actual Skeleton distribution
  - [ ] executes the real supported Composer executable and the installed Coretsia Composer Plugin
  - [ ] verifies initial plugin installation and explicit activation
  - [ ] verifies ordinary third-party require, remove, update, and admitted bump operations
  - [ ] verifies unrestricted Composer update preserves the complete protected Coretsia package identity set
  - [ ] verifies direct protected package installation, removal, constraint change, update, and downgrade rejection
  - [ ] verifies mixed protected and third-party mutation rejection without partial manifest modification
  - [ ] verifies protection of Framework, Composer Plugin, managed runtime packages, and transitive protected Coretsia packages
  - [ ] verifies protected package additions, removals, replacements, and same-version reference changes are rejected
  - [ ] verifies wildcard selectors, temporary constraints, aliases, --with-all-dependencies, --no-update, --no-install, --dry-run, and applicable bump variants
  - [ ] verifies supported interactive mutation paths cannot introduce unauthorized protected requirements
  - [ ] verifies third-party dependency conflicts do not trigger unauthorized Coretsia mutations
  - [ ] verifies protected manifest, lock, and applicable installed identities remain unchanged after rejected operations
  - [ ] verifies legitimate third-party resolution does not change the DependencySync-owned identity baseline
  - [ ] verifies standard lock-based composer install and production --no-dev installation
  - [ ] verifies admitted reinstall and dump-autoload operations
  - [ ] verifies observable protected state divergence after explicit plugin bypass is rejected by subsequent DependencySync admission
  - [ ] verifies uninitialized bootstrap admission and rejection of observable initialized-project ownership-marker removal
  - [ ] verifies the supported Composer version matrix on Windows and POSIX
  - [ ] no mocked Composer events as the sole evidence of mutation protection

- [ ] `tools/tests/Integration/DependencySyncControlledUpdateTest.php`
  - [ ] uses deterministic release repository fixtures and actual Composer resolution
  - [ ] verifies compatible patch and stable minor-version updates
  - [ ] verifies no crossing of the current Framework release constraint
  - [ ] verifies updates execute when no managed requirement writes are necessary
  - [ ] verifies resulting catalog reconciliation with newly required and obsolete managed runtime packages
  - [ ] verifies protected bootstrap and transitive package identities
  - [ ] verifies preservation of third-party root constraints and protected third-party identities
  - [ ] verifies application metadata and source configuration preservation
  - [ ] verifies stable no-change behavior when the resolved dependency graph already satisfies the requested operation
  - [ ] verifies fresh-process execution after installed code replacement
  - [ ] verifies final managed state and protected identity baseline consistency
  - [ ] verifies authorized Composer Plugin execution and default-disabled unrelated plugin behavior
  - [ ] verifies failure recovery and successful cleanup
  - [ ] verifies no implicit Kernel or Routing artifact publication

- [ ] `tools/tests/Integration/DependencySyncControlledUpgradeTest.php`
  - [ ] uses deterministic synthetic release-transition fixtures and actual Composer resolution
  - [ ] verifies a pre-stable release-line transition equivalent to `^0.13.0` → `^0.14.0`
  - [ ] verifies a transition from a pre-stable release line to a stable release line
  - [ ] verifies a stable major-version transition equivalent to `^1.0.0` → `^2.0.0`
  - [ ] verifies target catalog package additions, removals, and canonical synchronized release constraints
  - [ ] verifies an obsolete managed package from the old catalog does not incorrectly prevent an otherwise valid target release transition
  - [ ] verifies explicit target constraint validation and rejection of unsupported constraints and downgrades
  - [ ] verifies pre-existing MANAGED_STATE_CONFLICT is not automatically adopted or repaired
  - [ ] verifies unauthorized protected lock identity changes are rejected
  - [ ] verifies untracked project-owned requirements and preservedSatisfiers remain protected
  - [ ] verifies target Framework, Kernel, Composer Plugin, and catalog compatibility
  - [ ] verifies old/new PHP process isolation after self-replacement
  - [ ] verifies one existing project lock and one original recovery baseline across all phases
  - [ ] verifies final fresh-process reconciliation and active-target installed ModulePlans
  - [ ] verifies recovery-required behavior after failure in every effectful phase
  - [ ] verifies successful cleanup without deleting unrelated recovery receipts
  - [ ] verifies post-upgrade explicit Kernel and Routing artifact preparation and real application execution
  - [ ] no substitute dependency resolver, synthetic successful Composer result, or manual managed state synchronization
  - [ ] verifies the existing ProjectPackagePlanner uses the installation catalog belonging to the freshly loaded resulting-release Kernel
  - [ ] verifies the source-release installation catalog is not reused for final reconciliation
  - [ ] verifies Composer Plugin and bootstrap integration packages do not enter runtime module selection

- [ ] focused unit and contract tests in the owning packages
  - [ ] verify canonical protected package classification
  - [ ] verify managed root ownership and protected identity separation
  - [ ] verify deterministic protected identity state encoding and admission
  - [ ] verify command admission and supported option normalization
  - [ ] verify operation authorization scope, provenance, and lifetime
  - [ ] verify no authorization reuse across operations or consumer projects
  - [ ] verify supported Composer event ordering and fail-closed mutation paths
  - [ ] verify exact supported update/upgrade input contracts and machine-output shapes
  - [ ] verify bounded diagnostics and absence of sensitive authorization data
  - [ ] verify Composer Plugin packaging and forbidden dependency boundaries
  - [ ] reuse existing equivalent tests and test support wherever present

#### Modifies

- [ ] `packages/applications/skeleton/composer.json`
  - [ ] adds the explicitly required canonical `coretsia/composer-plugin` bootstrap integration package
  - [ ] uses a Composer Plugin constraint compatible with the shipped Framework release line
  - [ ] declares explicit `config.allow-plugins.coretsia/composer-plugin = true`
  - [ ] no wildcard Composer Plugin authorization
  - [ ] no automatic Composer scripts that invoke DependencySync apply, update, upgrade, or artifact compilation
  - [ ] Framework and Composer Plugin requirements remain protected bootstrap requirements, not configuration-selected runtime module requirements
  - [ ] initial managed ownership and protected identity state are established through canonical DependencySync admission, not a hardcoded installed package identity snapshot
  - [ ] no automatic acceptance of manual edits to managed requirement constraints, managedRequire, lastAppliedRequire, or the protected package identity baseline
  - [ ] managed state is advanced only through admitted bootstrap and successfully verified authorized dependency lifecycle operations
  - [ ] ordinary third-party Composer mutations preserve DependencySync-owned metadata
  - [ ] no additional dependency lock file or duplicate resolved package inventory

- [ ] `packages/core/kernel/src/DependencySync/ProjectDependencySync.php` and its existing orchestration, Composer execution, project lock, and recovery collaborators
  - [ ] extend the existing project-owned dependency lifecycle with controlled update and upgrade operations
  - [ ] preserve the existing plan/review/apply contracts
  - [ ] consumes the canonical managed dependency protection and operation authorization policy
  - [ ] validates current ownership and protected identities before authorized effects
  - [ ] reuses existing configuration-driven installation planning and reconciliation
  - [ ] coordinates target release bootstrap and fresh-process reconciliation without executing mixed old/new installed code
  - [ ] preserves one authoritative synchronization lock and original recovery baseline across all required effectful phases
  - [ ] enforces the recovery directory lifecycle specified above through the existing receipt owner
  - [ ] preserves protected third-party state and application-owned metadata
  - [ ] no duplicate Composer process runner, reconciliation engine, project lock, or recovery manager

- [ ] `packages/core/kernel/src/DependencySync/Composer/ComposerSyncCoordinator.php`
  - [ ] remains the sole canonical DependencySync Composer effect orchestrator
  - [ ] extends the existing synchronize(), changed-manifest, unchanged-manifest, and executeEffect() execution boundaries for the admitted lifecycle operations
  - [ ] preserves configuration-driven apply semantics
  - [ ] distinguishes explicit update intent from a configuration-driven no-op apply
  - [ ] owns controlled update and upgrade orchestration
  - [ ] reuses existing manifest reconciliation, pre-effect state comparison, protected-root verification, Composer execution, and recovery snapshot ownership
  - [ ] extends the existing effect lifecycle to support multiple ordered phases under one original recovery baseline
  - [ ] reuses existing coretsiaUpdateTargets() policy and extends its scope only as required for protected bootstrap and transitive identity updates
  - [ ] preserves existing constrained Composer update and explicit broad-update authorization semantics
  - [ ] extends existing runFreshVerifier() orchestration for resulting-release planning and verification
  - [ ] no duplicate coordinator, update transaction manager, or alternative Composer effects pipeline
  - [ ] removes duplicated local fresh-process protocol size policy in favor of the authoritative verification codec limits
  - [ ] validates response operation discriminator, canonical encoding, complete payload size, and exact exit-code semantics
  - [ ] does not accept a verification-success response as a resulting-release installation plan
  - [ ] does not accept a planning-success response as final installed-state verification
  - [ ] retains the original recovery receipt when protocol compatibility or response admission fails after protected effects
  - [ ] independently validates the resulting-release plan before authorizing subsequent Composer effects
  - [ ] admits effectful operations only after checking for retained recovery evidence under the existing exclusive project lock
  - [ ] rejects a new apply, update, or upgrade when an incomplete previous protected operation still requires recovery
  - [ ] MUST NOT create a replacement recovery baseline from an unresolved intermediate installation state
  - [ ] returns the existing RECOVERY_REQUIRED failure category with admitted safe receipt context
  - [ ] read-only plan and review operations may inspect the project without discarding retained recovery evidence
  - [ ] only the existing explicitly authorized recovery contract may admit recovery-related effects
  - [ ] no implicit recovery, marker replacement, or destructive rollback

- [ ] `packages/core/kernel/src/DependencySync/Composer/ComposerManifestStore.php`
  - [ ] supports validated protected bootstrap requirement and managed identity state access
  - [ ] reuses existing allLockPackages() and runtimeLockPackages() identity decoding for protected Coretsia identity projection
  - [ ] preserves canonical package type, version, sourceReference, and distReference admission
  - [ ] distinguishes locked package identity from currently installed package presence
  - [ ] includes protected package membership from both packages and packages-dev lock sections
  - [ ] production installation without development packages remains valid when the protected lock identities are unchanged
  - [ ] no independent Composer lock parser or package identity decoder
  - [ ] no independent plugin-owned Composer manifest writer

- [ ] `packages/core/foundation/src/Filesystem/ScopedFileLock.php`
  - [ ] preserves all existing shared(), exclusive(), and exclusiveNonBlocking() callback contracts
  - [ ] introduces explicit lock ownership only after Composer integration feasibility proves that invocation-wide ownership cannot be represented through the existing callback API
  - [ ] preserves existing callback-based methods as the canonical convenience execution boundary
  - [ ] any explicit lock ownership representation MUST release the exact acquired resource deterministically
  - [ ] repeated release MUST NOT unlock another invocation's resource
  - [ ] failed acquisition MUST NOT create an admitted ownership handle
  - [ ] no lock ownership transfer between unrelated invocations
  - [ ] no reliance on destructor execution as the sole orderly release guarantee
  - [ ] reuses canonical directory admission, lock opening, flock, unlock, close, and persistent anchor handling
  - [ ] no second filesystem locking implementation
  - [ ] no Composer-specific paths or DependencySync domain policy in Foundation

- [ ] `packages/core/foundation/tests/Integration/ScopedFileLockTest.php`
  - [ ] verifies existing callback locking behavior remains unchanged
  - [ ] verifies explicit invocation-scoped lock ownership where introduced
  - [ ] verifies concurrent lock rejection, orderly release, failure cleanup, and persistent lock-anchor preservation
  - [ ] verifies equivalent locking behavior on supported Windows and POSIX environments

- [ ] `packages/applications/skeleton/coretsia`
  - [ ] preserves the canonical project-owned DependencySync command dispatch boundary
  - [ ] extends early dispatch to recognize exactly update and upgrade in addition to plan, review, and apply
  - [ ] delegates managed dependency lifecycle operations exclusively to `bin/dependency-sync.php`
  - [ ] preserves normal packaged CLI delegation for unrelated commands
  - [ ] no separate update executable, Composer invocation logic, or package mutation policy in the launcher
  - [ ] no normal CLI runtime or generated artifact prerequisite for managed dependency lifecycle operations

- [ ] `packages/applications/skeleton/bin/dependency-sync.php`
  - [ ] extends the existing project-owned operation admission with update and upgrade
  - [ ] update accepts no positional constraint
  - [ ] upgrade accepts exactly one admitted target Framework release constraint
  - [ ] rejects --target and --preset for update and upgrade
  - [ ] admits only explicitly documented effect authorization flags
  - [ ] preserves existing apply authorization flag semantics where compatible with safe execution
  - [ ] update and upgrade admit only authorization combinations explicitly supported by the canonical lifecycle execution policy
  - [ ] unsupported script/plugin authorization combinations for self-replacement fail before protected manifest mutation
  - [ ] resultPayload() obtains the actual Composer update scope from the canonical lifecycle result instead of synthesizing an operation-independent scope locally
  - [ ] preserves existing plan/review/apply input contracts
  - [ ] delegates all planning, ownership validation, Composer effects, and recovery to the canonical Kernel DependencySync owners
  - [ ] preserves schemaVersion=1 machine-output envelopes
  - [ ] successful operation identifies update or upgrade and the verified resulting dependency lifecycle result
  - [ ] failures preserve stable codes, bounded context, and canonical exit status 1
  - [ ] no normal CLI CommandCatalog, UnitOfWork, or application runtime bootstrap
  - [ ] no local Composer dependency resolution or managed state mutation

- [ ] `tools/support/WorkspacePackageCatalog.php`
  - [ ] extends the existing SPECIAL_DISTRIBUTIONS mapping with `packages/composer-plugin` → `coretsia/composer-plugin`
  - [ ] preserves existing layered package discovery and identity validation
  - [ ] Composer Plugin has no fabricated layered package id or runtime ModuleId
  - [ ] existing repository synchronization, package indexing, and release constraint synchronization consume the extended canonical workspace catalog
  - [ ] no secondary workspace package catalog

- [ ] `tools/gates/package_publish_safety_gate.php`
  - [ ] extends the existing special distribution type policy with `coretsia/composer-plugin` → `composer-plugin`
  - [ ] preserves Composer type `library` for layered packages
  - [ ] preserves Framework metapackage and Skeleton project type policies
  - [ ] verifies canonical Composer Plugin API requirements, entrypoint metadata, and internal public release constraints
  - [ ] no weakening of existing package publication validation

- [ ] root monorepo `composer.json`
  - [ ] registers the Composer Plugin special distribution through the existing canonical workspace package mechanisms
  - [ ] preserves canonical monorepo dependency boundaries
  - [ ] MUST NOT activate the consumer project protection policy against unrelated monorepo tooling operations
  - [ ] preserves existing release, package validation, and test execution mechanisms

- [ ] existing package inventory, dependency architecture gates, package split/publication configuration, and release metadata owners
  - [ ] register the actual Composer integration distribution package
  - [ ] preserve canonical package naming, package dependency direction, and release compatibility policy
  - [ ] verifies the Composer integration package is published and installable before a released Skeleton requires it
  - [ ] no synthetic runtime module or preset registration for Composer integration
  - [ ] no gate weakening or package-specific exception solely to bypass canonical package validation
  - [ ] identify exact existing owner paths through the source audit before implementation
  - [ ] `.github/split-publish-packages.json` registers `coretsia/composer-plugin` through the existing special distribution publication identity policy
  - [ ] existing split publication workflow publishes the Composer Plugin distribution through the canonical release mechanism
  - [ ] Composer Plugin publication precedes publication of a Skeleton release requiring that plugin
  - [ ] publication and CI configuration MUST be inspected from the complete repository baseline before implementing or claiming verification of publication changes
  - [ ] absence of repository publication configuration from a partial source archive does not authorize replacement of the existing publication pipeline
  - [ ] audits the existing special-distribution consumers:
    - [ ] `tools/build/sync_composer_repositories.php`
    - [ ] `tools/build/package_index.php`
    - [ ] `tools/build/deptrac_generate.php`
    - [ ] `tools/release/sync_package_public_constraints.php`
    - [ ] `tools/release/sync_workspace_release_line.php`
    - [ ] `tools/gates/package_compliance_gate.php`
  - [ ] reuses existing WorkspacePackageCatalog special-distribution discovery.
  - [ ] modifies only consumers whose existing special-distribution contracts do not admit the Composer Plugin correctly.
  - [ ] regenerates affected canonical generated files through their existing generators.
  - [ ] verifies generator rerun-no-diff behavior.
  - [ ] MUST NOT manually add fabricated layered package identities to generated architecture or package-index files.
  - [ ] preserves existing release-line constraint ownership.
  - [ ] verifies the Composer Plugin package does not become an implicitly activated monorepo root plugin.

- [ ] `packages/core/kernel/src/DependencySync/DependencySyncExecutionPolicy.php`
  - [ ] extends the existing canonical execution policy with explicit lifecycle operation admission
  - [ ] distinguishes review, apply, update, and upgrade execution intent
  - [ ] preserves the existing script, plugin, broad-update, and repair authorization contracts for their admitted operations
  - [ ] validates incompatible operation/authorization combinations before effects
  - [ ] preserves existing unrelated constructor defaults
  - [ ] all newly introduced constructor dependencies and policy inputs required by the new execution path are supplied explicitly
  - [ ] no independent upgrade or update execution policy object duplicating existing authorization semantics

- [ ] `packages/core/kernel/src/DependencySync/ProjectDependencySyncResult.php`
  - [ ] extends the existing result representation with the minimum lifecycle-specific result information required by update and upgrade
  - [ ] preserves existing plan, changed, managedRequireWrites, managedRequireRemovals, and preservedSatisfiers semantics
  - [ ] changed accurately represents final dependency lifecycle effects rather than merely Composer process invocation
  - [ ] exposes the actual approved Composer update scope to the project-owned output adapter
  - [ ] no independent update or upgrade result representation

- [ ] `packages/core/kernel/src/DependencySync/Exception/DependencySyncErrorCodes.php`
  - [ ] extends existing stable DependencySync codes only where current codes cannot distinguish protected mutation or lifecycle failure categories
  - [ ] preserves MANAGED_STATE_CONFLICT and RECOVERY_REQUIRED semantics
  - [ ] preserves canonical bounded error admission

- [ ] `packages/core/kernel/src/DependencySync/Process/DependencySyncProcessRunner.php`
  - [ ] remains the exclusive DependencySync Composer and PHP subprocess execution owner
  - [ ] reuses existing runComposer(), runPhpScript(), and exact argv execution
  - [ ] supports explicitly supplied bounded invocation authorization transport where required
  - [ ] strips ambient inherited Coretsia operation authorization from unrelated subprocesses
  - [ ] preserves process timeout, output capture limits, Windows executable resolution, and process cleanup
  - [ ] no additional subprocess runner or shell fallback
  - [ ] synchronizes machine-protocol stdout capture with the canonical verification codec response limit
  - [ ] distinguishes machine-protocol overflow from ordinary diagnostic output truncation
  - [ ] rejects incomplete or truncated machine responses rather than passing them to the decoder as complete responses
  - [ ] preserves bounded stderr capture
  - [ ] preserves existing Composer diagnostic capture behavior
  - [ ] verifies equivalent machine-protocol overflow behavior on native Windows and POSIX execution paths

- [ ] `packages/core/kernel/bin/dependency-sync-verify.php`
  - [ ] extends the existing fresh-process worker for admitted resulting-release planning and verification phases
  - [ ] preserves bounded machine protocol and output isolation
  - [ ] uses the newly installed consumer autoloader and resulting Kernel implementation
  - [ ] no normal CLI bootstrap or runtime artifact requirement
  - [ ] does not recursively acquire the parent-owned synchronization lock
  - [ ] does not independently execute unrestricted Composer effects
  - [ ] no second DependencySync verification executable
  - [ ] replaces the local hardcoded verification response size limit with the authoritative verification codec response limit
  - [ ] emits exactly one canonical machine response for the admitted protocol operation
  - [ ] returns the complete canonical resulting-release planning payload when planning is requested
  - [ ] validates the admitted protocol operation before executing planning or verification
  - [ ] does not execute Composer effects or acquire the parent-owned project lock
  - [ ] rejects unsupported source/resulting-release protocol combinations

- [ ] `packages/core/kernel/src/DependencySync/Composer/ComposerRootReconciler.php`
  - [ ] preserves managedRequire, lastAppliedRequire, preservedSatisfiers, and MANAGED_STATE_CONFLICT semantics
  - [ ] consumes the existing validated ownership baseline during authorized release transitions
  - [ ] reconciles managed requirement additions, removals, and constraint changes from the effective target release catalog
  - [ ] MUST NOT silently claim or replace untracked project-owned requirements
  - [ ] preserves Framework and Composer Plugin bootstrap ownership boundaries
  - [ ] no unconditional namespace-wide version constraint replacement

- [ ] `packages/core/kernel/src/DependencySync/Composer/InstalledProjectVerifier.php`
  - [ ] verifies protected bootstrap requirements and resulting installed package compatibility
  - [ ] independently verifies protected resolved package identities against the approved resulting state
  - [ ] verifies the effective resulting release installation catalog and all current active-target installed ModulePlans
  - [ ] verifies required Composer Plugin installation and effective root plugin admission configuration
  - [ ] preserves protected third-party root and resolved identity verification
  - [ ] distinguishes expected authorized transitions from unauthorized protected identity divergence
  - [ ] no automatic managed state adoption after verification failure

- [ ] `packages/core/kernel/src/DependencySync/Verification/DependencySyncVerificationCodec.php`
  - [ ] extends the existing fresh-process verification contract at schemaVersion=1
  - [ ] carries the minimum required approved lifecycle operation, target release, candidate managed state, and protected identity verification information
  - [ ] validates authoritative project provenance and operation scope
  - [ ] does not expose recovery credentials or invocation authorization material through public machine output
  - [ ] no second verification codec or independent verification protocol
  - [ ] defines an exact bounded internal protocol discriminator for:
    - [ ] installed-state verification
    - [ ] resulting-release installation planning
  - [ ] defines exact admitted request and response field sets for each operation
  - [ ] reuses the existing ProjectPackagePlan representation and approved planning payload encoding
  - [ ] MUST NOT introduce a second package-plan serialization implementation
  - [ ] defines one authoritative maximum encoded request size and maximum encoded response size
  - [ ] response limits account for complete admitted resulting-release installation plans
  - [ ] rejects oversized, truncated, non-canonical, ambiguous, and operation-mismatched protocol payloads
  - [ ] verifies protocol compatibility across supported source-release and resulting-release processes
  - [ ] distinguishes persistent managed state schemaVersion from internal process-protocol compatibility
  - [ ] no unbounded protocol decoding or arbitrary PHP object deserialization

- [ ] existing DependencySync managed state admission and serialization owners
  - [ ] extends the existing ComposerRootReconciler marker admission and serialization at schemaVersion=1
  - [ ] extracts reusable managed state admission from the existing readMarker() and writeMarker() implementation instead of introducing a second marker parser
  - [ ] preserves managedRequire and lastAppliedRequire semantics
  - [ ] defines one deterministic protected Coretsia root requirement baseline containing:
    - [ ] exact admitted Coretsia package constraints in require
    - [ ] exact admitted Coretsia package constraints in require-dev
    - [ ] explicit Framework bootstrap requirement identity
    - [ ] explicit Composer Plugin bootstrap requirement identity
  - [ ] preserves require and require-dev section ownership independently
  - [ ] protects untracked Coretsia root constraints without transferring their ownership to DependencySync
  - [ ] managedRequire and lastAppliedRequire remain authoritative for managed root requirement ownership only
  - [ ] rejects unauthorized protected root additions, removals, constraint changes, and movement between require and require-dev
  - [ ] validates protected root requirement state independently of protected locked package identities
  - [ ] defines one deterministic protected locked package identity baseline derived from the existing ComposerManifestStore package identity records
  - [ ] includes the protected package type, canonical version identity, sourceReference, and distReference
  - [ ] validates exact protected package membership and rejects missing, duplicate, malformed, or conflicting entries
  - [ ] stores no complete Composer package documents or environment-dependent installed paths
  - [ ] establishes the protected baseline during the first successfully verified managed lifecycle operation even when no managed root requirement write is required
  - [ ] preserve existing managed root requirement ownership semantics
  - [ ] validate bootstrap-only state independently from initialized managed state
  - [ ] reject observable ownership-marker removal and unauthorized protected identity mutations
  - [ ] validate candidate state independently before it becomes the final committed managed state
  - [ ] preserve deterministic encoding and unrelated root Composer metadata
  - [ ] no new independent managed state storage
  - [ ] preserve canonical composer.lock content-hash consistency after managed metadata finalization
  - [ ] any required lock metadata refresh uses the existing authorized Composer execution boundary and MUST NOT change approved resolved package identities
  - [ ] final verification occurs after all managed metadata and lock consistency effects have completed

- [ ] existing DependencySync Composer execution and fresh-process verification owners
  - [ ] consume the approved protected mutation scope for apply, update, and upgrade
  - [ ] preserve exact argv and native Windows/POSIX process execution
  - [ ] preserve default-disabled Composer scripts and unrelated plugins
  - [ ] preserve constrained update and explicit broad-update authorization policy
  - [ ] prevent ambient inherited authorization from approving unrelated mutations
  - [ ] ensure fresh-process target catalog reconciliation after installed Coretsia package replacement
  - [ ] verify actual Composer process outcomes and resulting state
  - [ ] no shell-based fallback or independently implemented Composer dependency resolution

Tests:
- [ ] `packages/core/kernel/tests/Unit/ComposerRootReconcilerTest.php`
  - [ ] verifies managed ownership remains distinct from protected resolved package identity membership
  - [ ] verifies protected Framework and Composer Plugin bootstrap requirements
  - [ ] verifies authorized target catalog requirement transitions
  - [ ] verifies target catalog additions, removals, and canonical release constraint reconciliation
  - [ ] verifies unauthorized managed state mutations remain rejected
  - [ ] verifies no automatic claiming of untracked Coretsia or third-party project-owned requirements
  - [ ] verifies namespace-level package protection does not confer managed root requirement ownership
  - [ ] verifies deterministic protected identity state preservation
  - [ ] verifies unauthorized changes to untracked Coretsia production root constraints
  - [ ] verifies unauthorized changes to Coretsia require-dev constraints
  - [ ] verifies protected root constraint divergence is detected even when composer.lock identities remain unchanged
  - [ ] verifies movement of a protected requirement between require and require-dev is rejected

- [ ] `tools/tests/Integration/DependencySyncConsumerProjectTest.php`
  - [ ] verifies initial Composer Plugin installation and explicit allow-plugins admission
  - [ ] verifies canonical bootstrap protected package classification
  - [ ] verifies initial protected package identity baseline establishment
  - [ ] verifies plugin integration does not change runtime module selection or activation
  - [ ] verifies authorized apply preserves canonical protection policy
  - [ ] verifies no unauthorized Coretsia mutation during ordinary third-party Composer operations
  - [ ] verifies standard composer install restores the complete locked dependency graph

- [ ] `tools/tests/Integration/DependencySyncFreshProcessVerificationTest.php`
  - [ ] verifies update and upgrade use the resulting installed release implementation in fresh processes
  - [ ] verifies approved resulting protected package identities and managed constraints
  - [ ] verifies target release catalog identity and bootstrap compatibility
  - [ ] verifies canonical Composer Plugin installation and admission configuration
  - [ ] verifies final composer.json and composer.lock consistency
  - [ ] verifies candidate managed state is not reported as successfully committed before final verification
  - [ ] verifies failure after bootstrap replacement preserves the original pre-operation recovery baseline
  - [ ] verifies interrupted multi-phase upgrades do not produce false successful synchronization results
  - [ ] verifies successful update and upgrade leave no empty owned recovery directories when no recovery evidence remains

- [ ] `tools/tests/Integration/DependencySyncFailureRecoveryTest.php`
  - [ ] extends existing effectful failure and recovery scenarios to update and upgrade
  - [ ] verifies the original recovery baseline survives all intermediate phases
  - [ ] verifies successful receipt discard and safe empty-parent pruning
  - [ ] verifies pre-effect cleanup and interrupted multi-phase operation behavior
  - [ ] verifies an intermediate successful Composer phase does not prematurely discard recovery material
  - [ ] verifies failures after installed Coretsia code replacement retain sufficient original recovery evidence
  - [ ] no separate recovery test infrastructure
  - [ ] verifies a retained recovery-required receipt blocks subsequent ordinary effectful operations
  - [ ] verifies read-only operations preserve retained recovery evidence
  - [ ] verifies a failed intermediate upgrade phase cannot become the baseline of another ordinary apply, update, or upgrade
  - [ ] verifies original recovery snapshots remain unchanged across rejected subsequent operations

- [ ] `packages/core/kernel/tests/Unit/DependencySyncExecutionPolicyTest.php`
  - [ ] verifies exact lifecycle operation admission
  - [ ] verifies compatible and incompatible effect authorization combinations
  - [ ] preserves existing review and apply execution policy contracts

- [ ] `packages/core/kernel/tests/Unit/DependencySyncProcessRunnerTest.php`
  - [ ] verifies bounded invocation authorization transport where introduced
  - [ ] verifies ambient authorization is not inherited by unrelated subprocesses
  - [ ] preserves existing exact argv, Windows executable resolution, timeout, and process result contracts
  - [ ] verifies complete machine response capture at the admitted boundary
  - [ ] verifies machine response overflow is detected explicitly
  - [ ] verifies ordinary diagnostic truncation does not become successful machine-protocol decoding

- [ ] `packages/core/kernel/tests/Unit/DependencySyncVerificationCodecTest.php`
  - [ ] verifies resulting-release planning and verification protocol admission
  - [ ] verifies exact operation scope, approved state identity, and target release admission
  - [ ] preserves existing bounded verification protocol behavior
  - [ ] rejects unauthorized or malformed intermediate lifecycle requests
  - [ ] verifies complete resulting-release plan round-trip beyond the former 4096-byte response boundary
  - [ ] verifies exact request and response limits
  - [ ] rejects cross-operation responses
  - [ ] rejects incomplete, oversized, and unsupported protocol payloads
  - [ ] verifies admitted source-release and resulting-release protocol compatibility

- [ ] `packages/core/kernel/tests/Unit/ProjectDependencySyncTest.php`
  - [ ] verifies update and upgrade delegation through the existing canonical coordinator
  - [ ] verifies ownership and protected identity admission before effects
  - [ ] preserves existing plan and synchronization contracts

- [ ] `packages/core/kernel/tests/Unit/DependencySyncErrorCodesTest.php`
  - [ ] verifies all newly admitted lifecycle and protection error codes
  - [ ] preserves existing stable DependencySync error codes

- [ ] `tools/tests/Unit/InstallationCatalogGenerationContractTest.php`
  - [ ] verifies the Composer Plugin special distribution does not become a runtime installation catalog entry
  - [ ] preserves canonical synchronized release constraints and runtime catalog generation

- [ ] `tools/tests/Unit/InstallationCatalogSourceCompletenessTest.php`
  - [ ] verifies runtime catalog completeness remains independent of Composer Plugin distribution registration
  - [ ] preserves the canonical installation catalog payload contract

- [ ] `tools/tests/Contract/PackageIndexGenerationContractTest.php`
  - [ ] verifies Composer Plugin special-distribution classification
  - [ ] verifies no fabricated layered package identity
  - [ ] preserves deterministic generated package index behavior

- [ ] `tools/tests/Contract/DeptracGenerationContractTest.php`
  - [ ] verifies the Composer Plugin does not introduce an unintended runtime package layer
  - [ ] verifies its admitted dependency direction through the existing architecture generation policy
  - [ ] preserves deterministic architecture generation

Docs:
- [ ] `packages/applications/skeleton/README.md`
  - [ ] Requirements:
    - [ ] the canonical supported Composer version required by the Coretsia Composer Plugin
    - [ ] explicit Coretsia Composer Plugin authorization through the shipped root allow-plugins configuration
  - [ ] Quick start:
    - [ ] explains the difference between the initial Framework/Kernel and Composer Plugin bootstrap installation and configuration-driven runtime module installation
    - [ ] explains that the shipped Composer Plugin protects Coretsia-managed dependency mutations
    - [ ] preserves standard Composer installation of the explicitly selected third-party PSR-7/17 implementation
    - [ ] no manual managed state editing, global Composer Plugin installation, or protection bypass is required by the documented Quick start
  - [ ] Runtime modules and dependency synchronization:
    - [ ] documents the canonical Coretsia package protection policy
    - [ ] explains the distinction between managed root requirements, protected bootstrap requirements, and protected resolved package identities
    - [ ] documents that compatible Coretsia package updates use `php coretsia update`
    - [ ] documents that explicit Framework release-line transitions use `php coretsia upgrade <constraint>`
    - [ ] explains the distinction between compatible updates and release-line upgrades
    - [ ] explains pre-stable and stable Composer caret constraint semantics
    - [ ] documents that ordinary Composer update preserves protected Coretsia package identities
    - [ ] documents that a third-party dependency conflict cannot silently update protected Coretsia packages
  - [ ] Command-line interface:
    - [ ] preserves the distinction between project-owned DependencySync commands and packaged CLI commands
    - [ ] documents the project-owned plan, review, apply, update, and upgrade entrypoints
    - [ ] documents exact update and upgrade arguments, admitted authorization flags, execution scope, machine-output contract, and exit status
    - [ ] documents the distinction between standard third-party Composer operations and protected Coretsia dependency mutations
    - [ ] documents serve and smoke:http options and defaults
    - [ ] documents the existing-server smoke verification contract
    - [ ] preserves explicit target arguments for Kernel and Routing operations
  - [ ] Command-line interface:
    - [ ] documents the project-owned plan, review, apply, update, and upgrade entrypoints
    - [ ] documents exact update and upgrade arguments, admitted authorization flags, execution scope, machine-output contract, and exit status
    - [ ] documents the distinction between standard third-party Composer operations and protected Coretsia dependency mutations
  - [ ] Runtime artifacts:
    - [ ] documents mandatory explicit preparation of affected runtime artifacts after effectful Coretsia dependency updates and upgrades
  - [ ] Web server and deployment:
    - [ ] distinguishes deployment installation from dependency update or release-line upgrade
    - [ ] does not require Coretsia dependency update or upgrade during ordinary deployment
  - [ ] Troubleshooting:
    - [ ] documents unauthorized protected Composer mutation diagnostics and the corresponding canonical Coretsia operation
    - [ ] documents managed constraint conflicts and protected resolved identity conflicts
    - [ ] documents invalid update/upgrade input, target release incompatibility, Composer dependency conflicts, and recovery-required outcomes
    - [ ] explains that unavailable or disabled Composer Plugin protection can permit external mutations and that observable resulting managed state divergence is rejected
    - [ ] does not present plugin enforcement as an absolute security boundary
    - [ ] MUST NOT recommend --no-plugins, removal of managed state, or manual managed identity rewriting as a normal dependency update procedure

- [ ] `docs/architecture/PACKAGING.md`
  - [ ] documents the dedicated Composer Plugin as a non-runtime integration distribution package
  - [ ] registers `packages/composer-plugin/` as the canonical Composer Plugin special distribution
  - [ ] defines the exact `coretsia/composer-plugin` distribution identity and Composer package type
  - [ ] preserves the existing layered runtime/library package taxonomy
  - [ ] documents the explicit Skeleton-owned Composer Plugin bootstrap requirement
  - [ ] documents the canonical package dependency direction between DependencySync, shared protection policy, and Composer integration
  - [ ] documents package classification independently from runtime module selection
  - [ ] documents supported Composer Plugin activation and release compatibility requirements
  - [ ] preserves one Composer manifest, lock file, installed dependency graph, and dependency solver per consumer project

- [ ] `docs/architecture/STRUCTURE.md`
  - [ ] registers the actual Composer Plugin package directory and canonical distribution identity
  - [ ] documents the non-runtime Composer integration package boundary
  - [ ] documents the dependency direction and ownership of managed dependency lifecycle components
  - [ ] Composer integration packages MUST NOT be introduced as selectable runtime modules or preset roots
  - [ ] distinguishes configuration-selected runtime modules from protected bootstrap and integration dependencies

- [ ] `docs/architecture/DEPENDENCIES.md`
  - [ ] documents the Composer Plugin special distribution dependency boundary
  - [ ] admits the Composer Plugin dependency on the canonical non-booting Kernel DependencySync protection integration API
  - [ ] forbids reverse dependencies from Kernel and runtime packages to the Composer Plugin distribution
  - [ ] preserves existing layered runtime package dependency rules
  - [ ] no additional shared protection policy package or runtime module layer

- [ ] `docs/guides/commands.md`
  - [ ] registers `application.dependency_sync_update` with entrypoint `php coretsia update`
  - [ ] registers `application.dependency_sync_upgrade` with entrypoint `php coretsia upgrade <constraint>`
  - [ ] documents update and upgrade as project-owned dependency lifecycle operations, not normal platform.cli commands
  - [ ] documents exact operation arguments, options, effect authorization, outputs, determinism classification, exit codes, and filesystem effects
  - [ ] updates existing plan/review/apply documentation to describe canonical protected package identity admission
  - [ ] replaces obsolete statements that apply is the only operation authorized to execute managed Composer effects
  - [ ] documents apply, update, and upgrade as the exclusive authorized project-owned managed mutation operations
  - [ ] documents standard Composer third-party operation compatibility and protected Coretsia mutation rejection
  - [ ] documents standard lock-based deployment installation
  - [ ] documents fresh-process verification and recovery behavior across all managed mutation operations
  - [ ] documents the actual protected mutation and upgrade failure reason contracts
  - [ ] no obsolete manual Coretsia package update sequence remains documented as a supported managed update workflow

- [ ] `docs/ssot/application-dependency-sync.md`
  - [ ] clarifies that root application provider declarations do not participate in runtime module installation planning
  - [ ] preserves the release installation catalog as the authoritative installation planning source
  - [ ] preserves managed Coretsia requirement calculation
  - [ ] preserves application-owned Composer metadata, autoload declarations, and protected external requirements
  - [ ] defines managed root ownership independently from protected resolved package identity membership
  - [ ] defines canonical protected Coretsia package classification, including bootstrap, managed runtime, integration, and transitive dependency identities
  - [ ] defines namespace-level Coretsia package protection independently from tracked managed root requirement ownership
  - [ ] preserves untracked Coretsia root requirements as project-owned constraints
  - [ ] defines the exact managed state representation at schemaVersion=1, including protected package identity baseline
  - [ ] defines initial bootstrap identity admission and subsequent managed state validation
  - [ ] preserves MANAGED_STATE_CONFLICT semantics and prohibition of automatic external mutation adoption
  - [ ] defines the canonical Composer Plugin integration and mutation admission policy
  - [ ] defines protected root constraints, manifest metadata, resolved package membership, versions, and applicable references
  - [ ] defines standard Composer operation behavior for third-party dependencies
  - [ ] defines permitted bootstrap, lock-based installation, reinstall, and deployment operations
  - [ ] defines supported Composer version and event integration boundaries according to actual implementation
  - [ ] defines fail-closed behavior for unsupported or unverifiable protected mutation paths
  - [ ] distinguishes Composer Plugin workflow enforcement from an absolute security boundary
  - [ ] defines observable external bypass and protected state divergence detection
  - [ ] defines plan, review, apply, update, and upgrade operation ownership and effects
  - [ ] defines same-release-line controlled update semantics
  - [ ] defines explicit target constraint and controlled release-line upgrade semantics
  - [ ] defines target release installation catalog admission and reconciliation
  - [ ] defines operation-scoped protected mutation authorization
  - [ ] preserves exact argv and supported cross-platform Composer execution
  - [ ] preserves default-deny unrelated Composer scripts and plugins policy
  - [ ] preserves constrained update scope and explicit broad-update authorization
  - [ ] preserves existing exclusive project synchronization lock semantics
  - [ ] defines fresh-process execution after installed Coretsia package replacement
  - [ ] defines final candidate managed state, protected identity, Composer lock consistency, and installed-state verification
  - [ ] preserves existing locked replanning and recovery semantics
  - [ ] defines recovery material retention across multi-phase update and upgrade effects
  - [ ] defines lazy recovery directory creation, owned receipt discard, safe empty-parent pruning, and retention of required recovery evidence
  - [ ] distinguishes optional empty-parent cleanup failure from effect failure and required recovery-material retention
  - [ ] defines canonical bounded failure codes, reasons, machine-output contracts, and exit statuses
  - [ ] defines the explicit runtime artifact preparation boundary after dependency changes
  - [ ] removes superseded descriptions of apply-only Composer effect authorization
  - [ ] no independent dependency lock file, dependency resolver, reconciliation engine, recovery manager, or runtime module registry
  - [ ] does not introduce application module identities or root self-requirements

- [ ] `packages/core/kernel/PUBLIC_API.md`
  - [ ] reflects the supported ProjectDependencySync update and upgrade lifecycle contracts
  - [ ] reflects changed DependencySyncExecutionPolicy and ProjectDependencySyncResult public contracts
  - [ ] documents the narrow non-booting ManagedDependencyProtection integration API consumed by the Composer Plugin
  - [ ] does not promote ComposerSyncCoordinator, ComposerRootReconciler, ComposerManifestStore, verification codec, internal discovery, or graph projection methods into general-purpose public integration APIs

### Cross-cutting (only if applicable; otherwise `N/A`)

- [ ] Context:
  - [ ] no new context keys
  - [ ] no application runtime context dependency
- [ ] Observability:
  - [ ] no new runtime spans or metrics
  - [ ] no new runtime log event schemas
  - [ ] preserves canonical DependencySync diagnostics and Composer IO ownership
- [ ] UnitOfWork / Reset:
  - [ ] no runtime UnitOfWork
  - [ ] no application container lifecycle
  - [ ] no reset contributions
- [ ] Security / Redaction:
  - [ ] bounded protected dependency mutation diagnostics
  - [ ] no raw credentials, authorization material, Composer metadata, filesystem paths, or Throwable diagnostics
  - [ ] Composer Plugin enforcement limitations remain explicit
- [ ] Determinism:
  - [ ] deterministic managed state and protected identity encoding
  - [ ] deterministic operation admission and package identity comparison
  - [ ] preserves canonical installation catalog ordering
  - [ ] no new runtime artifact schemas
- [ ] Managed dependency lifecycle:
  - [ ] Composer remains the exclusive dependency resolver and installation engine
  - [ ] DependencySync remains the canonical managed ownership and reconciliation authority
  - [ ] Composer Plugin integration remains outside normal runtime module selection and container composition
  - [ ] protected dependency mutation requires explicit admitted lifecycle authorization
  - [ ] ordinary third-party Composer operations preserve protected Coretsia package identities
  - [ ] standard lock-based Composer installation remains supported
  - [ ] one canonical managed state and protected identity baseline
  - [ ] one authoritative project synchronization lock
  - [ ] one canonical recovery lifecycle
  - [ ] no independent dependency lock file
  - [ ] no secondary installation catalog or dependency resolver
  - [ ] no automatic application code migration
  - [ ] no implicit runtime artifact compilation or publication
  - [ ] fresh-process isolation after replacement of installed Coretsia code
  - [ ] no normal CLI UnitOfWork for dependency lifecycle operations
  - [ ] protected mutation authorization material remains invocation-local and is never exported through public diagnostics
  - [ ] Composer Plugin protection is not presented as an absolute filesystem or process security boundary
- [ ] Factory ownership:
  - [ ] one explicit `http.factory` selector
  - [ ] no mandatory concrete implementation dependency
  - [ ] no vendor-specific Skeleton transport branch
  - [ ] no automatic factory discovery or fallback

### Verification (TEST EVIDENCE) (MUST)

- [ ] create an isolated consumer project using the actual Skeleton distribution
- [ ] explicitly install and select required runtime modules
- [ ] explicitly install only the selected compatible PSR-7/17 implementation
- [ ] configure the selected Web and API HTTP targets
- [ ] prepare Kernel generations for both targets
- [ ] validate and compile Routing artifacts when required
- [ ] verify Kernel caches independently of Routing artifacts
- [ ] `composer serve -- --target=web`
- [ ] `composer smoke:http -- --target=web`
- [ ] `composer serve -- --target=api`
- [ ] `composer smoke:http -- --target=api`
- [ ] verify exact `ALIVE` response through real runtime execution
- [ ] verify canonical HTTP 404 for an undeclared application route
- [ ] verify missing and invalid runtime readiness failures
- [ ] verify raw unread request-body preservation
- [ ] verify cross-target isolation
- [ ] verify bounded owned-process cleanup
- [ ] all applicable Composer verification rails pass
- [ ] verify initial DependencySync with the shipped application provider declarations
- [ ] verify repeated DependencySync preserves application provider declarations
- [ ] verify application provider registration without an application module identity
- [ ] verify moduleOverrides use only canonical runtime module identifiers
- [ ] verify source-host and compiled application provider parity
- [ ] verify Web/API/Console application provider isolation
- [ ] verify missing required runtime module failures
- [ ] verify application definition changes participate in canonical artifact fingerprint and cache verification
- [ ] verify the exact documented README Quick start sequence
- [ ] verify Web home-page greeting, technical information, and successful status footer
- [ ] verify unavailable factory implementation installation guidance for all four supported selections
- [ ] verify external and mismatched factory binding failure guidance
- [ ] verify Web and API startup failure status and representation semantics
- [ ] verify all four built-in factory selections independently
- [ ] verify external factory binding
- [ ] verify deterministic Web `GET /` Hello Coretsia HTML document
- [ ] verify exact API `GET /` Hello Coretsia JSON response
- [ ] verify actual application action execution rather than fallback response generation
- [ ] verify pre-existing recovery receipts survive duplicate receipt identity attempts byte-for-byte.
- [ ] verify retained recovery-required receipts block subsequent ordinary managed dependency effects.
- [ ] verify application provider target comparison uses the canonical AppTarget value.
- [ ] verify exactly one terminal application provider ordering group.
- [ ] verify inactive target providers are not autoloaded.
- [ ] verify canonical provider and required-service failure reasons are not collapsed into generic operation-failed.
- [ ] verify exact response emission semantics across all admitted classic SAPI response cases.

#### Composer integration feasibility (MUST)

- [ ] verify actual supported Composer Plugin API and event dispatch behavior before completing the protection implementation.
- [ ] verify pre-effect interception of protected manifest changes.
- [ ] verify protected lock identity preservation independently of vendor installation effects.
- [ ] verify invocation-wide synchronization lock ownership.
- [ ] verify standard unrestricted third-party Composer updates without protected Coretsia identity changes.
- [ ] verify Composer Plugin activation and dependency availability during initial installation and subsequent replacement.
- [ ] verify authorized internal Composer execution without recursive lock acquisition.
- [ ] verify all required admitted mutation paths on the supported Composer version matrix.
- [ ] record any unsupported required operation as an unresolved implementation blocker.
- [ ] verify feasibility before mandatory Composer Plugin distribution integration, not merely before final Spec locked.
- [ ] verify protected package membership independently of protected version filtering.
- [ ] verify protected root constraint admission independently of protected lock identity admission.
- [ ] verify the actual interception boundary for Composer config, manifest-only, and lock-only mutations.
- [ ] verify previously initialized project admission and supported managed-state transition behavior.
- [ ] verify complete resulting-release plan responses beyond the former verification-success protocol size.
- [ ] verify source/resulting-release process protocol compatibility before claiming supported upgrade transitions.

#### Installed-consumer CLI command conformance matrix (MUST)

- [ ] Managed Composer protection conformance:
  - [ ] execute the exact reported direct Composer multi-package requirement upgrade from a synthetic 0.13.x release line to 0.14.x and verify rejection before protected manifest mutation.
  - [ ] verify rejection leaves composer.json, composer.lock, and applicable installed protected identities unchanged.
  - [ ] verify the equivalent explicitly authorized `coretsia upgrade "^0.14.0"` succeeds through the canonical dependency lifecycle.
  - [ ] verify the resulting release catalog can add a required runtime package equivalent to platform-routing without manual lastAppliedRequire synchronization.
  - [ ] verify standard third-party require, remove, partial update, and unrestricted Composer update behavior.
  - [ ] verify unrestricted Composer update updates eligible third-party dependencies without changing protected Coretsia package identities.
  - [ ] verify direct protected package require, remove, update, bump, downgrade, replacement, and mixed-package operations.
  - [ ] verify transitive protected mutation attempts caused by third-party require/update/remove with --with-all-dependencies.
  - [ ] verify require/remove --no-update, --no-install, --dry-run, update --with, update --lock, wildcard selectors, aliases, and applicable bump-after-update behavior.
  - [ ] verify interactive and non-interactive execution paths.
  - [ ] verify protected manifest constraints, ownership metadata, resolved package membership, versions, and applicable references.
  - [ ] verify Composer security advisory, platform requirement, and dependency conflict policies remain authoritative.
  - [ ] verify supported standard Composer create-project, lock-based install, production install --no-dev, reinstall, and dump-autoload behavior.
  - [ ] verify explicit plugin admission and disabled/unavailable plugin detection where observable.
  - [ ] verify subsequent DependencySync rejects observable protected state divergence caused by external plugin bypass.
  - [ ] verify unauthorized operation scope reuse, project mismatch, expired authorization, and concurrent mutation rejection.
  - [ ] verify actual Composer Plugin event ordering and pre-effect protection on every supported Composer version.
  - [ ] verify Windows and POSIX execution through actual installed-consumer Composer processes.
  - [ ] record expected and actual manifest, lock, vendor identity, managed state, and process outcome for every mutation scenario.
- [ ] Managed update and upgrade regression evidence:
  - [ ] verify compatible patch updates and compatible stable minor-version updates.
  - [ ] verify pre-stable release-line, pre-stable-to-stable, and stable major-version upgrades through synthetic release-transition fixtures.
  - [ ] verify additions and removals prescribed by the resulting installation catalog.
  - [ ] verify canonical synchronized target release constraints and bootstrap compatibility.
  - [ ] verify an obsolete previously managed requirement does not incorrectly block an otherwise valid release transition.
  - [ ] verify preservedSatisfiers and application-owned Composer requirements remain protected.
  - [ ] verify no automatic adoption of a pre-existing managed ownership conflict.
  - [ ] verify old/new PHP process isolation and authoritative resulting catalog selection.
  - [ ] verify protected identity baseline, managed constraints, composer.lock content hash, and installed-state consistency after completion.
  - [ ] verify no false success when any required Composer, reconciliation, or fresh-process verification phase fails.
  - [ ] verify successful update and upgrade preserve existing application source, configuration, and provider metadata.
  - [ ] verify explicit subsequent Kernel and Routing artifact preparation succeeds for affected targets.
  - [ ] verify the actual updated Web and API applications execute their canonical routes.
  - [ ] verify no generated runtime artifact is implicitly published during dependency lifecycle execution.

### DoD (MUST)

- [ ] The dedicated Coretsia Composer Plugin is registered in the canonical publication pipeline, installable through the verified distribution mechanism, explicitly authorized, and operational in the shipped Skeleton.
- [ ] Actual release publication preserves the dependency publication order and publishes the Composer Plugin before the Skeleton release that requires it.
- [ ] Composer integration remains outside runtime module selection, ModuleManifest, ModulePlan, presets, and application container composition.
- [ ] DependencySync and Composer integration consume one canonical managed dependency protection policy.
- [ ] Managed root requirement ownership remains distinct from protected resolved package identity membership.
- [ ] Framework, Composer Plugin, managed runtime packages, and required transitive Coretsia package identities are protected according to canonical classification.
- [ ] Ordinary Composer require/remove/update operations remain functional for consumer-owned third-party dependencies.
- [ ] Ordinary unrestricted Composer update preserves protected Coretsia package membership, versions, and applicable references.
- [ ] Unauthorized protected Composer mutations are rejected before protected state commits through every admitted supported mutation path.
- [ ] Manifest-only and lock-only Composer operations cannot bypass supported workflow protection.
- [ ] The reported direct multi-package Composer release-line mutation is rejected without protected state desynchronization.
- [ ] Standard Composer create-project and valid lock-based composer install remain supported.
- [ ] Production composer install --no-dev preserves canonical deployment behavior.
- [ ] Coretsia update performs controlled compatible package updates without widening the current Framework release constraint.
- [ ] Coretsia upgrade performs an explicitly authorized release-line transition using the resulting canonical installation catalog.
- [ ] Controlled upgrades support managed package additions, removals, and canonical target release constraints without manual managed state editing or changes to the existing synchronized release-line versioning policy.
- [ ] MANAGED_STATE_CONFLICT remains fail-closed and unauthorized external changes are not automatically adopted.
- [ ] Protected package identity divergence is detected independently of unchanged managed requirement constraints.
- [ ] Operation authorization is scoped to the authoritative project, validated baseline, operation, and approved mutation effects.
- [ ] No persistent global protected mutation bypass is introduced.
- [ ] Existing Composer script/plugin, protected third-party dependency, and constrained update policies remain authoritative.
- [ ] Self-update and self-upgrade use fresh-process execution after installed Coretsia package replacement.
- [ ] Final managed state, protected package identities, Composer lock consistency, and installed active-target ModulePlans are independently verified.
- [ ] Interrupted or failed effectful update/upgrade operations preserve canonical recovery-required semantics and sufficient recovery evidence.
- [ ] Observable external mutations performed outside active Composer Plugin enforcement are rejected by subsequent managed state admission.
- [ ] Composer Plugin enforcement limitations are accurately documented.
- [ ] No independent package manager, dependency solver, dependency lock file, reconciliation engine, recovery manager, or project synchronization lock is introduced.
- [ ] Dependency lifecycle operations do not implicitly compile runtime artifacts or migrate application source code.
- [ ] Actual Composer integration tests pass across the supported Composer version matrix and supported Windows/POSIX environments.
- [ ] Package distribution, split/publication configuration, architecture dependency gates, SSoT, commands documentation, and Skeleton README describe the actual canonical managed dependency lifecycle.
- [ ] Existing ComposerSyncCoordinator remains the exclusive managed Composer effect orchestrator.
- [ ] Existing ComposerRootReconciler remains the exclusive managed root reconciliation owner.
- [ ] Existing ComposerManifestStore remains the exclusive DependencySync manifest, lock, package identity decoding, and recovery snapshot persistence owner.
- [ ] Existing DependencySyncProcessRunner remains the exclusive DependencySync subprocess execution owner.
- [ ] Existing InstalledProjectVerifier and DependencySyncVerificationCodec remain authoritative for resulting installed-state verification.
- [ ] Existing ReleaseInstallationCatalog remains the authoritative runtime installation catalog and synchronized managed constraint source.
- [ ] Existing Foundation ScopedFileLock remains the canonical filesystem locking primitive.
- [ ] Composer Plugin consumes the existing Kernel-owned protection and ownership mechanisms without introducing a second DependencySync layer.
- [ ] No independent shared protection policy distribution package is introduced.
- [ ] All required Composer integration feasibility scenarios are verified through actual supported Composer execution before the specification is considered complete.
- [ ] The existing installed-consumer CLI conformance and complete Skeleton startup workflow remain verified.
- [ ] Existing application provider declarations, runtime module selection, and application source code remain unaffected by dependency lifecycle extensions.
- [ ] Existing recovery snapshot ownership and cleanup regression tests remain green.
- [ ] No duplicated application bootstrap, provider planner, CLI runtime, or HTTP transport implementation is introduced.
- [ ] Previously initialized consumer projects have an explicitly defined and verified managed-state admission or transition contract.
- [ ] Source-release and resulting-release process protocol compatibility is verified for every supported controlled upgrade transition.
- [ ] Composer integration feasibility is established before mandatory distribution integration.
- [ ] Spec locked.
