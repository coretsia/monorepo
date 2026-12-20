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

# coretsia/core-foundation

`core/foundation` is the Foundation runtime package for Coretsia.

Scope: PSR-11 DI container runtime, canonical declarative runtime-container definition model, deterministic definition application and graph-ready export, deterministic service tags, canonical discovery ordering, canonical json-like runtime value normalization, stable diagnostics serialization, runtime context storage, correlation id baseline services, PSR-20 clock binding, canonical runtime id generators, float-free duration measurement, canonical system-route declarations, concrete reserved-path normalization and matching, and reset orchestration for long-running runtimes.

Out of scope: kernel lifecycle execution, HTTP middleware stack implementation, CLI command execution, platform adapters, integrations, HTTP request identity preparation and response-header policy, HTTP correlation header extraction/injection policy, logs/traces/metrics exporters, developer tooling, and repository automation.

## Package identity

- Path: `packages/core/foundation`
- Package id: `core/foundation`
- Composer name: `coretsia/core-foundation`
- Module id: `core.foundation`
- Namespace: `Coretsia\Foundation\*` (PSR-4: `src/`)
- Kind: runtime

Monorepo versioning is repo-wide only via git tags `vMAJOR.MINOR.PATCH`.

Per-package independent versions MUST NOT be used.

## Dependency policy

This package is runtime-safe and intentionally small:

- Depends on:
  - `core/contracts`
  - `psr/clock`
  - `psr/container`
  - `psr/log`
- Forbidden:
  - any `core/*` package other than `core/contracts`
  - `platform/*`
  - `integrations/*`
  - `enterprise/*`
  - `devtools/*`
  - `presets/*`

`psr/log` provides the PSR-3 logging port used by Foundation runtime observability, including deterministic reset summary logs.

Foundation registers `Coretsia\Foundation\Logging\NoopLogger` as the baseline `Psr\Log\LoggerInterface` binding so a concrete logging backend remains optional and later providers MAY replace the baseline binding.

`psr/clock` is used for the baseline `Psr\Clock\ClockInterface` binding.

`core/foundation` MUST NOT depend on `devtools/*` packages and MUST NOT import or consume repository machinery under `tools/**`.

## Runtime responsibilities

This package provides the baseline runtime mechanisms used by higher-level packages:

- PSR-11 container runtime.
- Deterministic container build behavior from caller-supplied providers.
- Canonical closure-free runtime definition production through `ContainerDefinitionProviderInterface`.
- Ordered definition collection through one shared `ContainerDefinitionBuilder`.
- Immutable definition output through `ContainerDefinitionSet`.
- Source-container application through `ContainerDefinitionApplier`.
- Typed graph-representable service, alias, parameter, tag, and value-reference definitions.
- Canonical tag registry for service discovery lists.
- Canonical deterministic ordering rule: `priority DESC, id ASC`.
- Canonical versioned system-route declarations through `SystemRouteTable`.
- Stateless concrete reserved-path normalization and matching through `ReservedPathMatcher`.
- Stateless bounded Accept media-range evaluation through `AcceptMediaTypeSelector`.
- Stateless deterministic Vary-header field-value merging through `VaryHeaderMerger`.
- Foundation runtime context storage through `ContextStore`.
- Immutable context snapshots through `ContextBag`.
- Fail-closed context safe-write validation against the public `Coretsia\Contracts\Context\ContextKeys` registry.
- Always-on context safe-write validation through `ContextStorePolicy`.
- Canonical json-like runtime value normalization through `JsonLikeNormalizer`.
- Path-aware safe json-like normalization failures through `JsonLikeNormalizationException`.
- Correlation id generation through the canonical ULID generator.
- Correlation id reading through the contracts correlation id provider port.
- PSR-20 runtime clock binding through `Psr\Clock\ClockInterface`.
- Baseline UTC system clock through `SystemClock`.
- Deterministic frozen clock support through `FrozenClock`.
- Generic safe runtime id generation through `IdGeneratorInterface`.
- Canonical ULID default id generation through `UlidGenerator`.
- Optional UUID id generation through `UuidGenerator`.
- Float-free duration measurement through `Stopwatch`.
- Reset orchestration through the effective Foundation reset discovery tag.
- Stable JSON encoding for diagnostics and runtime-safe artifacts through `StableJsonEncoder`, backed by `JsonLikeNormalizer`.
- Shared canonical PHP-array serialization and non-executable decoding through `StablePhpArrayDumper` and `StablePhpArrayParser`.
- Shared ordinary atomic byte publication through `AtomicFileWriter`.
- Shared scoped filesystem locking through `ScopedFileLock` with safe path handling and explicit lock lifecycle.

`core/kernel` owns lifecycle trigger points.

`core/foundation` owns the reusable runtime mechanisms that kernel and platform packages consume.

## System route declarations and reserved-path matching

Foundation owns the canonical system-route declaration registry and concrete reserved-path matching primitives:

- `Coretsia\Foundation\Routing\SystemRouteTable` provides immutable versioned system-route declarations and canonical reserved path identifiers.
- `Coretsia\Foundation\Routing\ReservedPathMatcher` provides deterministic concrete encoded URI path normalization and reserved ownership matching.

The canonical static API is:

```php
public static function normalize(string $path): string
public static function match(string $path): ?array
```

Both classes are stateless and require no container registration, runtime configuration, filesystem access, or lifecycle participation.

HTTP and Routing consume these primitives independently. Each declaration's semantic owner retains responsibility for endpoint implementation, runtime exposure, and access policy.

Foundation does not implement application route compilation, route-template matching, endpoint dispatch, HTTP middleware, or response construction.

Canonical requirements are governed by:

- [System Route Table SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/system-route-table.md)
- [Reserved Path Matching SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/reserved-path-matching.md)

## Accept media-range evaluation

Foundation provides `Coretsia\Foundation\Http\Negotiation\AcceptMediaTypeSelector` as a shared stateless mechanism for bounded, representation-neutral Accept media-range evaluation.

The canonical static API is:

```php
public static function select(array $fieldValues, array $candidates): ?string
```

The caller supplies individual Accept field values and an ordered trusted candidate map. Each candidate is identified by a non-empty string key and contains exactly:

- `type`: a concrete lowercase media-type token without wildcards;
- `subtype`: a concrete lowercase media-subtype token without wildcards;
- `parameters`: a map of fixed string media-parameter values with lowercase parameter names, excluding `q`.

The evaluator owns:

- admission of at most 128 header field values;
- admission of at most 8192 logical header bytes, including inter-field commas;
- admission of at most 128 comma-separated segments, including empty segments;
- ASCII admission, token validation, quoted-string and quoted-pair processing, and media-parameter validation;
- independent parsing of header field values without allowing quoted strings or quoted pairs to cross field boundaries;
- integer quality evaluation in the inclusive `0..1000` range;
- exact media-type, subtype wildcard, global wildcard, and matching media-parameter specificity;
- case-insensitive charset comparison and byte-exact comparison of other media-parameter values.

Media-type specificity takes precedence over the number of matching media parameters. The minimum quality of equally specific matching ranges determines the candidate quality. Only candidates with positive quality are eligible. Caller-supplied candidate order resolves equal positive candidate qualities.

The mechanism returns the selected candidate identifier or `null` for malformed or oversized Accept input, invalid candidate definitions, or the absence of a positive-quality candidate.

The mechanism MUST NOT define response-format defaults, query selection, strict negotiation rejection, renderer availability, structured-syntax suffix aliases, context publication, or HTTP error presentation policy.

HTTP and Problem Details consume this mechanism independently. Each semantic owner supplies its own trusted candidate definitions and interprets the selection result according to its own policy.

## Vary-header merging

Foundation provides `Coretsia\Foundation\Http\Header\VaryHeaderMerger` as a shared stateless mechanism for deterministic Vary field-value merging.

The canonical static API is:

```php
public static function merge(?array $fieldValues, array $requiredHeaders): string
```

The caller supplies `null` for an absent Vary header or the actual field-value array for a present header, together with a non-empty ordered list of required header names.

The mechanism owns:

- comma-separated field-value parsing;
- SP/HTAB trimming and HTTP header-name token validation;
- case-insensitive deduplication;
- preservation of first-occurrence casing and existing dimension order;
- deterministic appending of missing required dimensions in caller-supplied order;
- canonical `', '` separation;
- fail-closed wildcard handling.

An existing wildcard, malformed field value, present empty field-value array, or invalid required-header list produces exactly `*`.

The mechanism does not determine which Vary dimensions are required. CORS policy, representation selection, cache-control policy, PSR message access, response mutation, and final-response completion remain responsibilities of the corresponding platform owners.

Both HTTP mechanisms are stateless and require no container registration, runtime configuration, PSR HTTP message dependencies, context access, observability services, or lifecycle participation.

Foundation does not own HTTP middleware execution, request processing, semantic content negotiation, transport handling, response construction, or rendering.

Canonical owner-specific policies are governed by:

- [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md)
- [Problem Details SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/problem-details.md)

## Scoped filesystem locking

Foundation provides `Coretsia\Foundation\Filesystem\ScopedFileLock` as a shared domain-neutral filesystem primitive. `FoundationServiceProvider` registers it as a shared service through canonical declarative DI.

Supported operations are:

```text
shared(path, operation)
exclusive(path, operation)
exclusiveNonBlocking(path, operation)
```

The primitive owns:

- blocking shared/exclusive lock acquisition;
- non-blocking exclusive acquisition;
- persistent lock-file ownership;
- safe lock-directory and lock-file handling;
- platform-aware file open mode;
- explicit unlock and close lifecycle;
- stable domain-neutral failure reasons.

Lock directories are created by the primitive as needed. Unsafe symlink boundaries are rejected. The persistent lock file is not removed merely because one operation completed.

`ScopedFileLockException` exposes the stable Foundation error code `CORETSIA_SCOPED_FILE_LOCK_FAILED` and bounded reasons for busy contention or lock infrastructure failure.

`ScopedFileLock` is not a DependencySync service, Artifact service, runtime boot service, or distributed lock. Higher-level owners choose their own lock paths and translate Foundation failures into their own domain errors.

Kernel Artifact generation and DependencySync may both use this primitive without sharing domain ownership or lock namespaces.

## Configuration

The package owns the `foundation` configuration root.

Defaults live in:

```text
config/foundation.php
```

The defaults file MUST return the subtree only and MUST NOT repeat the root key.

Valid shape:

```php
return [
    'container' => [
        'autowire_concrete' => true,
        'allow_reflection_for_concrete' => true,
    ],
    'ids' => [
        'default' => 'ulid',
    ],
    'reset' => [
        'tag' => 'kernel.reset',
    ],
];
```

Invalid shape:

```php
return [
    'foundation' => [
        'container' => [],
    ],
];
```

Runtime code reads from the global configuration under `foundation.*`.

Canonical Foundation config keys documented by this package:

- `foundation.container.autowire_concrete`
- `foundation.container.allow_reflection_for_concrete`
- `foundation.ids.default`
- `foundation.reset.tag`

`foundation.ids.default` selects only the default generic runtime id generator:

```text
Coretsia\Foundation\Id\IdGeneratorInterface
```

Allowed values:

```text
ulid
uuid
```

Default value:

```text
ulid
```

`foundation.ids.default` MUST NOT affect:

```text
Coretsia\Foundation\Id\CorrelationIdGenerator
Coretsia\Foundation\Observability\CorrelationIdProvider
```

`correlation_id` remains ULID-backed by the canonical Foundation correlation-id generator.

The `foundation` config root does not define runtime clock selection.

The runtime clock binding is fixed to:

```text
Psr\Clock\ClockInterface -> Coretsia\Foundation\Clock\SystemClock
```

`foundation.reset.tag` defines the effective reset discovery tag.

The reserved default value is `kernel.reset`.

Tag discovery and reset orchestration MUST NOT be feature-disabled through config.

Empty discovery lists are represented by empty-list semantics only.

The `foundation` config root defines no context or correlation feature toggles.

Context safe-write validation is baseline safety infrastructure.

It MUST NOT be disabled through config, environment-derived runtime flags, emergency toggles, debug modes, performance modes, or alternate provider wiring.

Optional context writers that cannot provide safe public-key json-like context values MUST omit the write when omission is permitted by the owning context policy.

Otherwise, failure MUST follow the owning policy's canonical failure semantics.

Context safe-write validation MUST NOT be bypassed.

The following configuration keys are not owned by this package contract:

```text
foundation.clock.*
foundation.context.*
foundation.correlation.*
foundation.json_like.*
foundation.serialization.json_like.*
foundation.request_id.*
foundation.time.*
foundation.duration.*
```

Json-like runtime value normalization is baseline runtime infrastructure and MUST NOT be feature-disabled through configuration.

`ContextStore`, `ContextStorePolicy`, `SystemClock`, `Stopwatch`, `UlidGenerator`, `UuidGenerator`, `IdGeneratorInterface`, `CorrelationIdGenerator`, and `CorrelationIdProvider` are baseline runtime infrastructure and MUST NOT be feature-disabled through configuration.

Absence of optional writers/readers is represented by:

```text
no writes
no reads
```

It MUST NOT be represented by disabling Foundation context services.

## DI container

The package provides a PSR-11-compatible container implementation.

Foundation also owns the canonical declarative runtime-container definition model.

Coretsia requires closure-free canonical container definitions, compiled dependency graphs, and generated container artifacts. Runtime factory closures are permitted as execution mechanisms for internal definition application, compiled-container hydration, compile-host wiring, and source-only services. These closures MUST NOT enter canonical definition sets, descriptor streams, compiled graphs, or generated artifacts. Services belonging to the canonical production runtime graph MUST be declared through declarative definition providers rather than independently maintained imperative registration graphs. `ContainerBuilder::factory()` remains a supported runtime registration mechanism, not an alternative source of canonical production dependency declarations.

The core types are:

```text
Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface
Coretsia\Foundation\Container\Definition\ContainerDefinitionContext
Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder
Coretsia\Foundation\Container\Definition\ContainerDefinitionSet
Coretsia\Foundation\Container\Definition\ContainerServiceDefinition
Coretsia\Foundation\Container\Definition\ContainerValueReference
Coretsia\Foundation\Container\Definition\ContainerDefinitionApplier
```

A definition provider contributes runtime wiring through:

```php
public function define(
    ContainerDefinitionBuilder $definitions,
    ContainerDefinitionContext $context,
): void;
```

The canonical production sequence is:

```text
provider 1 define()
provider 2 define()
provider 3 define()
→ one shared ContainerDefinitionBuilder
→ one ContainerDefinitionSet
```

The sequence MUST NOT be:

```text
provider 1 → build
provider 2 → build
provider 3 → build
```

Provider order is semantic input.

The builder preserves contribution order until deterministic collision semantics have been applied.

The definition model supports:

- class services;
- class-method factories;
- service-method factories;
- aliases;
- parameters;
- tags;
- required runtime service ids;
- shared and non-shared service lifecycle;
- typed service, parameter, and class references.

The definition model MUST NOT contain:

- closures;
- callable objects;
- arbitrary runtime objects;
- resources;
- floats;
- environment references;
- source snippets;
- absolute filesystem paths;
- stream-wrapper paths;
- container instances.

Plain strings and lists remain inert data and are not interpreted as executable callables by the definition model.

Safe relative strings may be used as inert scalar values; the definition model does not resolve or read them as filesystem paths.

`ContainerDefinitionSet` is not an artifact schema.

It is the canonical in-memory runtime wiring model shared by:

```text
source container application
Kernel runtime graph compilation
compiled-container artifact production
```

Source-mode application uses:

```text
ContainerDefinitionApplier
→ ContainerBuilder
```

Compile-mode consumption uses the same immutable definition set through Kernel-owned graph compilation.

`FoundationServiceProvider` is both a source service provider and a canonical definition provider.

Its source registration path MUST apply the same definition contribution used by compiled runtime graph production.

Foundation runtime services MUST NOT have separate manual source wiring and compiled wiring implementations.

Container and definition behavior is deterministic:

- Provider order is supplied by the caller.
- One shared `ContainerDefinitionBuilder` preserves caller-supplied provider order exactly.
- Providers MUST NOT be globally sorted by FQCN.
- Definition operations preserve semantic contribution order.
- Later service, alias, and parameter bindings override earlier bindings deterministically.
- Tag dedupe remains independent: the first occurrence per `(tag, serviceId)` wins.
- `ContainerDefinitionSet::requiredServiceIds()` returns a byte-order `strcmp`-sorted set.
- Source application and compiled graph production consume the same canonical definition contribution.

Explicit container definitions are shared by default.

A shared definition is resolved once per container instance and cached for subsequent `get()` calls.

A non-shared definition must be marked explicitly by container builder metadata.

Unregistered concrete-class autowire resolutions are not cached.

This default is intentional: Foundation container wiring favors stable runtime service identity only for explicit container ownership.

Services that require a fresh instance per resolution must opt out explicitly.

Unregistered concrete-class autowire is a fallback resolution path and MUST NOT grow the resolved service cache in long-running runtimes.

Concrete-class autowire policy and reflection-based instantiation are implemented by:

```text
Coretsia\Foundation\Container\ConcreteClassAutowireResolver
```

`Container` remains the PSR-11 orchestration boundary only. It owns service id validation, explicit definition lifecycle, resolved-instance cache ownership, and circular-reference tracking.

`ConcreteClassAutowireResolver` is an internal Foundation implementation detail. It MUST NOT become a public container extension API.

Autowiring is strict:

- Interfaces MUST NOT be autowired.
- Missing `config['foundation']` MUST fail deterministically.
- Missing `config['foundation']['container']` MUST fail deterministically.

`Container::has($id)` is intentionally not a pure metadata-only check for unregistered concrete class ids.

Its behavior is:

```text
invalid id                  → false
known definition/instance   → true
unknown non-class id        → false
unbound interface/abstract  → false
unregistered concrete class → strict concrete-class autowire check
```

For unregistered existing concrete class ids, `Container::has($id)` evaluates the same strict policy as `Container::canAutowire($id)`.

If `foundation.container` is missing or invalid, `Container::has(SomeConcrete::class)` MAY throw `Coretsia\Foundation\Container\Exception\ContainerException` instead of returning `false`.

This is Coretsia-specific strict behavior. Integration code that needs an exception-free PSR-11 presence probe SHOULD catch `Psr\Container\ContainerExceptionInterface` around `has()` and apply its own fallback policy.

Foundation MUST NOT introduce hidden container defaults inside `has()` to make malformed configuration appear valid.

Baseline Foundation services are registered explicitly by the provider and MUST remain resolvable without relying on concrete-class autowiring.

### Declarative definition failures

Invalid declarative definitions fail through:

```text
Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException
```

Stable reasons include:

```text
definition-invalid
reference-invalid
provider-invalid
required-service-invalid
```

Diagnostics MUST NOT expose raw service ids, raw parameter values, config payloads, filesystem paths, closures, object dumps, stack traces, or previous throwable messages.

The definition builder validates graph-representable values before a definition set can be consumed by source or compiled mode.

## Tags and deterministic discovery

`Coretsia\Foundation\Tag\ReservedTags` is the canonical code-level registry for Coretsia-reserved DI tag identifiers.

It owns tag strings only. Runtime semantics remain owned by the semantic owner packages declared in [docs/ssot/tags.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/tags.md).

`Coretsia\Foundation\Tag\TagRegistry` is the single source of truth for tagged service discovery lists.

Canonical ordering:

```text
priority DESC, id ASC
```

Ordering MUST be locale-independent and use byte-order string comparison (`strcmp`).

Dedupe policy:

- For the same `(tag, serviceId)`, the first occurrence wins.
- Consumers MUST NOT re-sort `TagRegistry->all($tag)` output.
- Consumers MUST NOT apply a different dedupe rule.

Reserved Foundation-owned tags:

- `ReservedTags::KERNEL_RESET`
- `ReservedTags::KERNEL_STATEFUL`

`kernel.reset` is the reserved default reset-discovery tag.

`kernel.stateful` is an enforcement marker for stateful services. Runtime reset execution MUST NOT use `kernel.stateful` as the reset discovery list.

HTTP middleware tags such as `http.middleware.app` are owned by `platform/http`; Foundation provides the registry and deterministic ordering mechanism only.

## Reset orchestration

`Coretsia\Foundation\Runtime\Reset\ResetOrchestrator` executes reset discipline for services discovered through the effective Foundation reset discovery tag.

The orchestrator MUST:

- read the effective discovery tag from Foundation configuration/wiring;
- default to `kernel.reset`;
- obtain the discovery list only through `TagRegistry->all($effectiveResetTag)`;
- resolve services through PSR-11 container access;
- call `Coretsia\Contracts\Runtime\ResetInterface::reset()` exactly once per resolved service per reset cycle;
- be safely callable when the discovery list is empty;
- preserve the exact `TagRegistry` order in base mode;
- never rely on reflection/autowire during reset execution;
- never emit stdout or stderr.

Reset services MAY throw arbitrary exceptions while clearing mutable state.

Foundation reset orchestration maps reset failures to stable `ResetException` instances.

`ResetException` exposes runtime-style diagnostics through:

```text
code()
errorCode()
reason()
```

`code()` and `errorCode()` return the same stable reset error code.

`reason()` returns the stable safe reset reason token.

A surfaced reset failure MAY preserve the original previous throwable for in-process programmatic chaining.

Reset observability MUST NOT record that raw previous throwable chain.

When a reset failure is recorded into a span, Foundation reset orchestration uses a sanitized reset failure copy through:

```text
ResetException::withoutPrevious()
```

The sanitized copy preserves the reset code, error code, reason, and message, but does not preserve the previous throwable.

Reset observability MUST remain summary-only and MUST NOT expose raw service exceptions, previous throwable messages, stack traces, service ids, service instances, tag metadata values, raw context values, credentials, tokens, cookies, authorization values, session ids, raw SQL, object dumps, local absolute paths, or environment-specific bytes.

`Stopwatch` failures during reset observability MUST NOT change reset discovery, reset ordering, reset execution, reset success, or reset failure precedence.

`core/kernel` MUST call only the reset orchestrator and MUST NOT enumerate tagged reset services directly.

`ContextStore` is stateful and MUST be tagged with both:

```text
kernel.stateful
<effective reset discovery tag>
```

The effective reset discovery tag is resolved from:

```text
foundation.reset.tag
```

The reserved default is:

```text
kernel.reset
```

Provider wiring MUST use the same effective reset tag resolver as `ResetOrchestrator`.

Provider wiring MUST NOT duplicate reset tag validation logic.

`ContextStore` MUST be discovered for reset through the effective reset discovery tag, not through `kernel.stateful`.

Stateful-service policy is governed by:

- [docs/ssot/stateful-services.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/stateful-services.md)
- [docs/ssot/reset-tags.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/reset-tags.md)

Any Foundation service that retains mutable per-UoW state MUST follow the stateful-service policy:

```text
kernel.stateful
⇒ implements Coretsia\Contracts\Runtime\ResetInterface
&& discoverable through the effective Foundation reset discovery tag
```

`kernel.stateful` is an enforcement marker only.

Runtime reset execution MUST continue to use `ResetOrchestrator` and the effective Foundation reset discovery tag.

## Runtime context

Foundation provides one mutable runtime context store:

```text
Coretsia\Foundation\Context\ContextStore
```

`ContextStore` is unit-of-work-local state.

It implements:

```text
Coretsia\Contracts\Context\ContextAccessorInterface
Coretsia\Contracts\Context\ContextWriterInterface
Coretsia\Contracts\Runtime\ResetInterface
```

The canonical read-only accessor shape is:

```php
public function has(string $key): bool;
public function get(string $key): mixed;
```

`ContextStore` MUST NOT add a default parameter to `get()`.

The separate mutation port exposes exactly:

```php
public function set(string $key, mixed $value): void;
public function remove(string $key): void;
```

Both operations use the existing Foundation-owned store and structural validation policy. The writer does not extend the accessor or reset interface and does not expose reads, bulk mutation, clearing, snapshots, or lifecycle operations. Semantic writers MUST mutate only their assigned keys and supply owner-approved safe values.

The concrete Foundation store exposes an immutable snapshot through:

```text
Coretsia\Foundation\Context\ContextBag
```

`ContextBag` is a point-in-time immutable snapshot. It MUST NOT observe later mutations to `ContextStore`.

`ContextBag::all()` and `ContextStore::all()` return copies and MUST NOT expose mutable internal arrays.

`ContextBag` accepts the same safe context value model as `ContextStore`.

Direct `ContextBag` construction MUST reject values that cannot be written through `ContextStorePolicy`, including objects, closures, resources, floats, unsupported types, and invalid map keys.

Snapshot immutability is achieved by accepting only object-free json-like context values and by copying arrays on ingress and read APIs.

`ContextBag` MUST NOT clone PHP objects to simulate immutability.

## Context port bindings

The Foundation provider registers one shared `ContextStore` instance per source or compiled container.

The following service ids resolve to the same object instance:

```text
Coretsia\Foundation\Context\ContextStore
Coretsia\Contracts\Context\ContextAccessorInterface
Coretsia\Contracts\Context\ContextWriterInterface
```

The two ports are aliases of the concrete shared service. Only the concrete service carries the existing effective reset and `kernel.stateful` tags. Neither alias is an external runtime seed.

Runtime context consumers outside Foundation MUST use `ContextAccessorInterface` for reads and `ContextWriterInterface` for authorized mutation. They MUST NOT require, resolve, downcast to, or construct concrete `ContextStore` or consume its snapshot, clearing, bulk mutation, or reset operations. Kernel owns lifecycle and reset triggering; Foundation owns context storage, structural validation, and reset execution.

`Coretsia\Platform\Http\RequestId\RequestIdPolicy` consumes both ports and MAY read back only `ContextKeys::REQUEST_ID` through `ContextAccessorInterface` solely for final-response identity verification. It MUST NOT read unrelated context keys, access full snapshots, perform arbitrary exports, or modify or remove the selected identifier during verification. See [docs/ssot/context-store.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-store.md).

Runtime code MUST NOT create independent context stores for the same runtime boundary.

Creating more than one context store for the same container would make context reads non-deterministic and could leak or lose unit-of-work-local data.

## Context keys

The canonical public context key registry is:

```text
Coretsia\Contracts\Context\ContextKeys
```

The governing SSoT is:

[docs/ssot/context-keys.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-keys.md)

`ContextKeys` defines stable key identifiers only.

Importing `ContextKeys` or receiving `ContextWriterInterface` does not grant write ownership over context values. Only explicitly authorized semantic owners may set or remove their assigned keys.

`ContextStorePolicy` MUST allow writes only for keys declared in `ContextKeys`.

Unknown context keys MUST be rejected deterministically.

Context keys MUST NOT start with `@`.

The `@*` namespace is reserved for config directives.

Baseline active keys:

```text
correlation_id
uow_id
uow_type
client_ip
scheme
host
path
user_agent
```

Implemented optional HTTP-owned context keys:

```text
request_id
http_response_format
```

The sole authorized HTTP runtime writer of `ContextKeys::REQUEST_ID` is:

```text
Coretsia\Platform\Http\RequestId\RequestIdPolicy
```

The policy writes through `ContextWriterInterface` and verifies its own request identity through `ContextAccessorInterface`. Request identity preparation, validation, activation, and response-header application belong to the HTTP runtime owner and are governed by [docs/ssot/http-middleware-wiring.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md).

The sole authorized HTTP runtime writer of `ContextKeys::HTTP_RESPONSE_FORMAT` is:

```text
Coretsia\Platform\Http\Middleware\ContentNegotiationMiddleware
```

The middleware publishes exactly one `json` or `html` value through `ContextWriterInterface` after successful enabled content negotiation and before downstream execution, independently of request-context enrichment and HTTP request identity preparation.

The middleware MUST NOT read, remove, snapshot, clear, or reset context. The selected format is unit-of-work-local and is cleared by successful canonical Foundation reset.

`Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector` is an authorized read-only consumer of `ContextKeys::HTTP_RESPONSE_FORMAT` through `ContextAccessorInterface::get()` when both ordinary error renderers are enabled. It MUST NOT mutate context, access unrelated keys, consume snapshots, or retain the selected value across invocations. Error representation selection remains owned by Problem Details and is governed by [docs/ssot/problem-details.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/problem-details.md).

Foundation retains context storage and structural safe-write validation. HTTP owns semantic format selection and publication, governed by [docs/ssot/context-keys.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-keys.md) and [docs/ssot/http-middleware-wiring.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md#content-negotiation-policy-must).

Implemented Routing-owned context key:

```text
path_template
```

`Coretsia\Platform\Routing\Runtime\CompiledRouter` is the sole authorized semantic writer of `ContextKeys::PATH_TEMPLATE` through `ContextWriterInterface`. It removes the previous value at the start of each matching operation and writes the complete validated declared template only on success, before completion observability. A non-match leaves the key absent. Routing MUST NOT read context, mutate unrelated keys, or create another store or reset boundary. Successful canonical Foundation reset clears the key. See [docs/ssot/routing-artifact.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/routing-artifact.md).

Reserved future keys:

```text
actor_id
tenant_id
```

These keys remain part of `ContextKeys` to prevent name drift even when their concrete writers are absent from a given runtime composition.

## Context safe-write policy

`Coretsia\Foundation\Context\ContextStorePolicy` is the fail-closed always-on write guard for `ContextStore`.

It is not a debug, performance, emergency, or environment toggle.

Validation failures reject the attempted write. They MUST NOT cause `ContextStore` to degrade into unsafe storage.

`ContextStore` MUST call:

```text
ContextStorePolicy::assertCanWrite()
```

for every write.

`ContextStorePolicy` owns context-specific write policy:

- allowlist enforcement against `Coretsia\Contracts\Context\ContextKeys`;
- empty context key rejection;
- reserved `@*` key rejection;
- unknown context key rejection;
- mapping json-like value failures to context write failures;
- mandatory bounded resource policy for every stored context value.

Baseline value-shape validation is delegated to:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizer
```

`ContextStorePolicy` MUST NOT duplicate the recursive baseline json-like value walker.

`ContextStorePolicy` supplies a mandatory owner-specific resource budget to the Foundation normalizer:

```text
max container depth = 8
max map values/list items per stored value = 256
max bytes per string value or nested map key = 4096
```

The limits are fixed Foundation context policy.

They are not configurable and cannot be disabled.

Direct `ContextBag` construction applies the same limits.

`ContextStorePolicy` MUST NOT store or return the normalized value produced by `JsonLikeNormalizer`.

`ContextStorePolicy` remains a validation boundary only.

Allowed values are json-like runtime values:

```text
null
bool
int
string
list<value>
array<string,value>
```

Forbidden values include:

```text
float
NAN
INF
-INF
object
Closure
resource
non-string map key
unsupported PHP value type
```

Callable-ness is not a standalone ContextStore type rule.

Plain strings remain valid strings even if PHP could interpret them as callable names.

Example valid string:

```text
strlen
```

Context write failures MUST be deterministic.

Context invalid-key diagnostics expose stable runtime-style diagnostics through:

```text
ContextInvalidKeyException::reason()
ContextInvalidKeyException::safeKey()
```

`reason()` returns a stable context key rejection reason token.

`safeKey()` returns only a conservative safe key segment, `<key>`, or `null`.

Unsafe rejected keys MUST NOT appear raw in exception messages.

Safe rejected keys may remain visible only when they match the conservative safe-key diagnostic policy.

Unsafe rejected keys are represented by the stable placeholder:

```text
<key>
```

Context write-forbidden diagnostics expose stable runtime-style diagnostics through:

```text
ContextWriteForbiddenException::reason()
ContextWriteForbiddenException::safePath()
```

`reason()` returns a stable context write-forbidden reason token.

`safePath()` returns only a conservative safe path-to-value segment, `<path>`, or `null`.

Write-forbidden messages contain only the stable reason token and, when present, a safe path segment.

Unsafe write paths are represented by the stable placeholder:

```text
<path>
```

Unsafe map keys inside otherwise safe value paths are represented by:

```text
[<key>]
```

Context exception messages MUST NOT include rejected raw values, unsafe raw keys, unsafe raw paths, raw map keys, object dumps, stack traces, credentials, tokens, cookies, authorization values, session ids, raw SQL, absolute local paths, or environment-specific bytes.

## Json-like runtime values

Foundation owns the canonical baseline runtime json-like value normalizer:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizer
```

Optional resource budgets are represented by:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizationLimits
```

The limits object is caller-supplied.

When omitted, existing baseline normalization behavior remains unchanged.

Resource budgets are owner-specific and do not alter the baseline accepted value types.

`JsonLikeNormalizationLimits` accepts four constructor arguments in this order:

```text
maxDepth
maxNodes
maxStringBytes
maxTotalStringBytes
```

`maxDepth`, `maxNodes`, and `maxStringBytes` MUST be positive integers. The optional fourth argument is `?int $maxTotalStringBytes = null`.

A `null` aggregate limit preserves the existing unbounded aggregate-string-byte behavior for that limits instance. A non-null limit MUST be a positive integer. Zero MUST NOT represent an unlimited or disabled budget.

An invalid aggregate limit fails with exactly:

```text
InvalidArgumentException('json-like-normalization-max-total-string-bytes-invalid')
```

When enabled, aggregate accounting uses byte-oriented `strlen()` over every string value and string map key encountered during the existing recursive normalization traversal, including a root string.

Each string value and map key contributes its byte length exactly once. Map-key aggregate accounting follows deterministic `strcmp` ordering. Map keys do not introduce an additional aggregate-accounting traversal or a separate node-budget model.

Individual-string byte validation runs before aggregate accounting for the same string or map key. A string rejected by the individual-string limit does not consume aggregate string bytes.

Existing depth, node, map-key-type, and individual-string validation semantics and failure precedence remain unchanged. The existing map-node budget precheck retains precedence over per-key validation and aggregate accounting when the direct map entries cannot fit the remaining node budget.

Aggregate-limit enforcement uses overflow-safe accounting. Exceeding the configured aggregate budget throws `JsonLikeNormalizationException` with the stable reason:

```text
json-like-total-string-bytes-exceeded
```

The failure uses the existing safe path-to-value diagnostic model. It MUST NOT expose rejected raw values, unsafe map keys, secrets, payload fragments, or environment-specific data.

Aggregate accounting remains part of the canonical `JsonLikeNormalizer` traversal. Callers MUST NOT introduce a parallel structural normalizer or aggregate-byte counter to enforce the same resource budget.

The canonical baseline exception is:

```text
Coretsia\Foundation\Serialization\Exception\JsonLikeNormalizationException
```

The governing SSoT is:

[docs/ssot/json-like-runtime-values.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/json-like-runtime-values.md)

`JsonLikeNormalizer` accepts only:

```text
null
bool
int
string
list<value>
array<string,value>
```

`JsonLikeNormalizer` rejects:

```text
float
NAN
INF
-INF
object
Closure
resource
non-string map key
unsupported PHP value type
```

Maps are normalized recursively by byte-order `strcmp`.

Lists preserve caller-supplied order.

Empty arrays are preserved as `[]`.

Failures are path-aware and safe. Diagnostics include only:

```text
CORETSIA_JSON_LIKE_INVALID
safe path-to-value
stable reason token
```

Diagnostics MUST NOT include raw values, object class names, resource ids, secrets, raw payloads, raw SQL, local paths, or environment-specific bytes.

`StableJsonEncoder` uses `JsonLikeNormalizer` before `json_encode()`.

`ContextStorePolicy` uses `JsonLikeNormalizer` for value validation.

Higher runtime packages, including Kernel, MAY consume `JsonLikeNormalizer` through their own domain-specific wrappers when package dependency rules allow a dependency on `core/foundation`.

Foundation does not own:

- UoW-specific root map policy;
- unsafe metadata key denylist;
- transport/request payload semantics;
- DTO policy;
- generic redaction engine;
- Kernel exception mapping.

## Context security / redaction

`ContextStore` MUST NOT store secrets or sensitive payload material.

Forbidden context data includes:

- tokens in any form;
- session ids;
- cookies;
- Authorization headers;
- credentials;
- passwords;
- private keys;
- raw request bodies;
- raw response bodies;
- raw headers;
- raw SQL;
- profile payloads;
- private customer data;
- direct user identifiers such as email, phone, full name, username, or external account identifiers.

Request metadata keys such as `client_ip`, `user_agent`, `host`, and `path` are allowed only when declared in `ContextKeys` and when values obey `ContextStorePolicy`.

Potentially sensitive request metadata such as `client_ip` SHOULD be normalized or hashed by writers when feasible.

Raw `path` is allowed only as in-process context when deliberately written by an owner.

Raw `path` MUST NOT be emitted to logs, spans, metrics, public diagnostics, generated artifacts, or error descriptor extensions.

When path-like observability data is needed, owners SHOULD use:

```text
path_template
hash(value)
len(value)
```

## Correlation id baseline

Foundation provides the canonical ULID source:

```text
Coretsia\Foundation\Id\UlidGenerator
```

`UlidGenerator` is the single ULID implementation source in the codebase.

Generated ULIDs use uppercase Crockford Base32 format:

```text
/\A[0-9A-HJKMNP-TV-Z]{26}\z/
```

Foundation also provides:

```text
Coretsia\Foundation\Id\CorrelationIdGenerator
```

`CorrelationIdGenerator` MUST receive `UlidGenerator` through constructor injection.

`CorrelationIdGenerator` MUST delegate generation to `UlidGenerator`.

`CorrelationIdGenerator` MUST NOT implement timestamp, entropy, or Crockford Base32 encoding logic independently.

`CorrelationIdGenerator` MUST NOT post-process generated values in a way that can create format drift.

## Correlation id provider

Foundation provides:

```text
Coretsia\Foundation\Observability\CorrelationIdProvider
```

It implements:

```text
Coretsia\Contracts\Observability\CorrelationIdProviderInterface
```

The provider reads the current correlation id from:

```text
Coretsia\Contracts\Context\ContextAccessorInterface
```

using:

```text
Coretsia\Contracts\Context\ContextKeys::CORRELATION_ID
```

The provider returns the current context correlation id only when the stored value is a string matching the canonical Foundation correlation id format:

```text
/\A[0-9A-HJKMNP-TV-Z]{26}\z/
```

The provider returns `null` when the context value is absent, empty, non-string, lowercase, mixed-case, malformed, token-like, cookie-like, SQL-like, URL-like, path-like, header-like, control-character-containing, or otherwise unsafe.

It MUST NOT:

- generate a new correlation id as a side effect of reading;
- normalize stored context values;
- uppercase, trim, rewrite, remove, replace, or store context values while reading;
- leak malformed or unsafe context values through exceptions, logs, traces, metrics, diagnostics, or generated artifacts;
- define HTTP header extraction policy;
- define HTTP header injection policy.

Correlation id generation belongs to the unit-of-work owner.

Transport-specific correlation propagation belongs to platform packages.

## Clock baseline

Foundation provides the baseline runtime clock implementation:

```text
Coretsia\Foundation\Clock\SystemClock
```

`SystemClock` implements:

```text
Psr\Clock\ClockInterface
```

The Foundation provider binds:

```text
Psr\Clock\ClockInterface -> Coretsia\Foundation\Clock\SystemClock
Coretsia\Foundation\Clock\SystemClock -> same SystemClock instance
```

`SystemClock::now()` returns `DateTimeImmutable` in UTC.

`SystemClock` intentionally does not promise monotonicity. System time may jump because it is controlled by the operating system and host environment.

Runtime code that needs duration measurement MUST use `Stopwatch`, not differences between `SystemClock` values.

The Foundation config contract does not define:

```text
foundation.clock.*
```

Clock selection is not runtime-config-driven.

## Frozen clock

Foundation provides deterministic frozen clock support:

```text
Coretsia\Foundation\Clock\FrozenClock
```

`FrozenClock` implements:

```text
Psr\Clock\ClockInterface
```

`FrozenClock::now()` returns the same logical instant on every call.

`FrozenClock` is test/support infrastructure.

`FrozenClock` is not selected through runtime config.

`FrozenClock` is not registered as the default runtime `ClockInterface` binding by the Foundation provider.

## Runtime id generation

Foundation provides the canonical generic runtime id abstraction:

```text
Coretsia\Foundation\Id\IdGeneratorInterface
```

The canonical method is:

```php
public function generate(): string
```

Generated ids are safe opaque deterministic-format strings.

Generated ids MUST NOT be derived from secrets, credentials, raw payloads, direct user identifiers, cookies, sessions, authorization values, raw headers, raw request bodies, raw response bodies, raw SQL, or private customer data.

Foundation provides the canonical ULID generator:

```text
Coretsia\Foundation\Id\UlidGenerator
```

`UlidGenerator` is the single ULID implementation source in the codebase.

Canonical ULID format:

```text
/\A[0-9A-HJKMNP-TV-Z]{26}\z/
```

Foundation also provides an optional UUID generator:

```text
Coretsia\Foundation\Id\UuidGenerator
```

Canonical UUID format:

```text
/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/
```

The default generic runtime id generator is selected only through:

```text
foundation.ids.default
```

Mapping:

| `foundation.ids.default` | `IdGeneratorInterface` binding target                |
|--------------------------|------------------------------------------------------|
| `ulid`                   | same `Coretsia\Foundation\Id\UlidGenerator` instance |
| `uuid`                   | same `Coretsia\Foundation\Id\UuidGenerator` instance |

The default is:

```text
ulid
```

`foundation.ids.default` MUST NOT affect correlation id generation.

`CorrelationIdGenerator` remains ULID-backed and delegates directly to `UlidGenerator`.

`CorrelationIdGenerator` MUST NOT depend on `IdGeneratorInterface`.

`CorrelationIdProvider` is a read provider and MUST NOT be affected by `foundation.ids.default`.

## Stopwatch

Foundation provides the canonical float-free duration service:

```text
Coretsia\Foundation\Time\Stopwatch
```

`Stopwatch` is baseline runtime infrastructure and MUST be resolvable whenever `core/foundation` is enabled.

`Stopwatch` MUST NOT be feature-disabled through config.

Absence of duration measurement in a consumer is represented by:

```text
consumer does not call Stopwatch
```

It MUST NOT be represented by disabling `Stopwatch`.

`Stopwatch::start()` returns an opaque monotonic Stopwatch token backed by:

```php
hrtime(true)
```

`Stopwatch::stop(int $startedAt)` returns duration in integer milliseconds.

`$startedAt` MUST be a positive Stopwatch token returned by `start()`.

Consumers MUST NOT treat the token as a wall-clock timestamp, business timestamp, ordering key, cache key, metric label, trace attribute, log field, diagnostic field, persistence value, or artifact payload.

`Stopwatch` does not track issued token provenance. Runtime enforcement is limited to positive-token validation and elapsed-time calculation.

Kernel runtime MAY keep a Stopwatch token only as private lifecycle state associated with an opaque UnitOfWork handle.

Stopwatch tokens MUST NOT be exported in:

```text
UnitOfWorkContext exported arrays
UnitOfWorkHandle::context()
UnitOfWorkResult exported arrays
hook payloads
logs
metrics
traces
diagnostics
generated artifacts
persistence payloads
```

Only non-negative duration values such as `durationMs` may cross export or observability boundaries.

Non-positive tokens fail deterministically with:

```text
Coretsia\Foundation\Time\Exception\StopwatchInvalidStateException
```

The exception message MUST be stable and safe and MUST NOT contain the raw token value.

Elapsed duration is computed from:

```php
hrtime(true) - $startedAt
```

If the elapsed duration is negative or zero, `stop()` returns:

```text
0
```

If the elapsed duration is positive, it is converted with:

```php
intdiv($durationNs, 1_000_000)
```

`Stopwatch` MUST NOT use:

```text
microtime(true)
```

`Stopwatch` MUST NOT expose float durations.

Canonical duration values are:

```text
int milliseconds
>= 0
```

Canonical field suffix:

```text
_duration_ms
```

Canonical semantic name:

```text
durationMs
```

## Context lifecycle

All `ContextStore` state is unit-of-work-local.

A unit of work may be:

```text
HTTP request
CLI command invocation
worker job
queue message
scheduler tick
custom runtime boundary
```

At begin-UoW, Kernel runtime MUST set base keys through `ContextWriterInterface`:

```text
correlation_id
uow_id
uow_type
```

For each UnitOfWork that crosses the reset-responsibility boundary, Kernel runtime MUST trigger Foundation reset orchestration exactly once.

Successful canonical reset clears all unit-of-work-local values from `ContextStore`.

Reset eligibility, runtime-boundary release, and failure precedence remain governed by [docs/ssot/uow-outcome-policy.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/uow-outcome-policy.md).

Acceptance scenario with successful canonical reset:

1. one unit of work starts;
2. owner code writes safe context keys through `ContextWriterInterface`;
3. runtime context readers use `ContextAccessorInterface`, including restricted owner-local `REQUEST_ID` verification as defined by [docs/ssot/context-store.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-store.md);
4. the unit of work finishes;
5. Foundation reset orchestration successfully calls `ContextStore::reset()`, clearing all unit-of-work-local context values;
6. the next unit of work starts without inherited context values, except for the new base keys established by Kernel.

A reset attempt or failed reset execution MUST NOT be treated as proof of successful context cleanup.

## Stable diagnostics and serialization

`core/foundation` provides stable serialization primitives for diagnostics and runtime-safe outputs.

Diagnostics MUST be safe by construction:

- MUST NOT dump service instances.
- MUST NOT dump constructor arguments.
- MUST NOT dump reflection data.
- MUST NOT include arbitrary tag metadata values.
- MUST NOT leak secrets, tokens, cookies, authorization headers, env values, PII, or absolute local paths.
- MUST NOT dump raw context values.

Stable JSON output is provided by:

```text
Coretsia\Foundation\Serialization\StableJsonEncoder
```

Baseline json-like validation and recursive deterministic normalization are delegated to:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizer
```

Stable JSON output MUST:

- sort map keys recursively by `strcmp`;
- preserve list order;
- use LF-only line endings;
- end with a final newline;
- reject floats, objects, resources, closures, unsupported PHP value types, and non-string map keys;
- preserve `stable-json-*` failure semantics;
- preserve `stable-json-encode-failed` for `json_encode()` failures.

`StableJsonEncoder` owns only encoder-specific behavior:

- `json_encode()` invocation;
- JSON flags;
- final LF;
- stable-json reason mapping.

`StableJsonEncoder` MUST NOT reintroduce a private recursive json-like walker.

Redaction of caller-owned payloads remains the caller's responsibility.

The encoder itself does not inspect environment variables.

Foundation container diagnostics are exported through:

```text
Coretsia\Foundation\Container\ContainerDiagnostics
```

Container diagnostics snapshots are deterministic and safe by construction.

Container diagnostics MAY include only:

```text
schema version
safe service id diagnostics
tag names
tag priorities
```

Normal FQCN service ids and conservative safe aliases may remain readable.

Suspicious, sensitive, unsafe, control-character-containing, URL-like, token-like, credential-like, password-like, secret-like, cookie-like, authorization-like, SQL-like, path-like, absolute-path-like, overlong, or otherwise non-readable service ids MUST NOT appear raw in diagnostics.

Unsafe service ids may be replaced with deterministic hash diagnostics using:

```text
hash:sha256:<hash>;len:<len>
```

The hash is the lowercase hexadecimal SHA-256 hash of the original service id bytes.

The length is the byte length of the original service id.

Container diagnostics MUST NOT include service instances, constructor arguments, reflection data, arbitrary tag metadata values, raw config payloads, environment values, credentials, tokens, cookies, authorization values, private customer data, raw SQL, or absolute local paths.

Container diagnostics remain introspection-only and MUST NOT be consumed as a runtime discovery source.

## Canonical PHP-array serialization and atomic byte publication

Foundation provides shared, owner-neutral serialization primitives:

```text
Coretsia\Foundation\Serialization\StablePhpArrayDumper
Coretsia\Foundation\Serialization\StablePhpArrayParser
```

The dumper exposes `dump(array $array): string` for baseline normalization through `JsonLikeNormalizer` and `dumpNormalized(array $array): string` for already normalized input. It emits canonical PHP-array bytes with recursive byte-order map sorting, preserved list order, canonical scalar spelling and escaping, LF-only line endings, and exactly one final LF.

The parser exposes `parse(string $bytes): array` and `parseBounded(string $bytes, JsonLikeNormalizationLimits $limits): array` through one decoding implementation. It accepts only the canonical byte grammar, rejects duplicate or non-canonical map keys and scalar representations, and never executes, evaluates, includes, or requires the supplied source. Bounded decoding enforces structural limits during decoding. `PhpArraySerializationException` reports stable domain-neutral failures without rejected source bytes, paths, or parser offsets.

Foundation also provides:

```text
Coretsia\Foundation\Filesystem\AtomicFileWriter
```

`write(string $targetPath, string $bytes): void` publishes exact bytes using a temporary file in the target directory, rejects partial writes, applies best-effort file permissions, and commits on successful atomic replacement. It preserves the previous target on pre-commit failure, attempts temporary-file cleanup, and never deletes an existing target before replacement or rolls back a successful rename. `AtomicFileWriteException` exposes safe domain-neutral failure reasons.

Callers own target-path safety, lock coordination, artifact envelopes, schemas, fingerprints, resource budgets, exception translation, and observability. These primitives do not own durable generation publication. Kernel and Routing consume them independently under [docs/ssot/artifacts-and-fingerprint.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/artifacts-and-fingerprint.md) and [docs/ssot/routing-artifact.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/routing-artifact.md).

## Observability

This package does not own telemetry exporters or backends. Foundation runtime code may emit only safe summary observability through injected observability ports.

Foundation diagnostics are structural snapshots only. They MUST be deterministic and redaction-safe.

Foundation provides noop bindings; platform packages override them.

The Foundation baseline registers default noop bindings for:

- `Psr\Log\LoggerInterface`
- `Coretsia\Contracts\Observability\Tracing\TracerPortInterface`
- `Coretsia\Contracts\Observability\Tracing\ContextPropagationInterface`
- `Coretsia\Contracts\Observability\Metrics\MeterPortInterface`
- `Coretsia\Contracts\Observability\Errors\ErrorReporterPortInterface`
- `Coretsia\Contracts\Observability\Profiling\ProfilerPortInterface`

The Foundation baseline also registers correlation id read services:

- `Coretsia\Foundation\Observability\CorrelationIdProvider`
- `Coretsia\Contracts\Observability\CorrelationIdProviderInterface`

These bindings exist so runtime packages can safely resolve observability, logging, context, and correlation ports before any `platform/*` implementation package is installed.

The noop implementations MUST NOT emit stdout/stderr, store raw payloads, store headers, store tokens, store raw SQL, or retain private customer data.

`Coretsia\Contracts\Observability\Tracing\SpanInterface` is intentionally not registered as a root container binding. Noop spans are obtained from `TracerPortInterface`.

`Coretsia\Contracts\Observability\Profiling\ProfilingSessionInterface` is intentionally not registered as a root container binding. Noop profiling sessions are obtained from `ProfilerPortInterface`.

Later platform providers MAY override these defaults by rebinding the same service ids/interfaces. Container collision policy remains deterministic: later bindings override earlier bindings.

`correlation_id` is safe for logs/tracing correlation when owner policy allows it.

`correlation_id` MUST NOT be used as a metric label under the baseline observability policy.

Generic safe ids are allowed as opaque ids for owner-approved logs or spans, but ids MUST NOT be used as metric labels.

The following values MUST NOT be metric labels:

```text
correlation_id
uow_id
request_id
ULID
UUID
```

Duration values are values only.

Duration metric names SHOULD use `_duration_ms` suffix where applicable.

`durationMs` is an integer millisecond value and MUST NOT be used as a metric label.

Raw `path`, raw query, headers, cookies, Authorization values, tokens, and payloads MUST NOT be exported even if present in `ContextStore`.

Foundation reset observability uses the canonical reset span and metrics:

```text
foundation.reset
foundation.reset_total
foundation.reset_duration_ms
```

Reset metric labels are limited to:

```text
outcome
```

Reset logs use the stable summary message:

```text
foundation.reset
```

Reset logs, metrics, spans, and span exception recording MUST remain summary-only.

Allowed reset observability diagnostics are limited to stable reset error code, stable reset reason token, summary service count, summary group count, reset outcome, and reset duration in milliseconds.

When reset execution fails, span exception recording may record only a sanitized `ResetException` copy created through:

```text
ResetException::withoutPrevious()
```

The recorded reset exception MUST NOT preserve previous throwable chains.

Reset observability MUST NOT leak raw previous throwable messages, stack traces, raw reset service exception messages, service ids, service instances, tag metadata values, raw context values, credentials, tokens, cookies, authorization values, session ids, raw SQL, object dumps, local absolute paths, or environment-specific bytes.

## Errors

This package defines Foundation runtime exceptions for container behavior:

- `Coretsia\Foundation\Container\Exception\ContainerException`
  - canonical error code: `CORETSIA_CONTAINER_ERROR`
- `Coretsia\Foundation\Container\Exception\NotFoundException`
  - canonical error code: `CORETSIA_CONTAINER_NOT_FOUND`

This package also defines Foundation context exceptions:

- `Coretsia\Foundation\Context\Exception\ContextWriteForbiddenException`
  - canonical error code: `CORETSIA_CONTEXT_WRITE_FORBIDDEN`
- `Coretsia\Foundation\Context\Exception\ContextInvalidKeyException`
  - canonical error code: `CORETSIA_CONTEXT_INVALID_KEY`

This package also defines Foundation serialization exceptions:

- `Coretsia\Foundation\Serialization\Exception\JsonLikeNormalizationException`
  - canonical error code: `CORETSIA_JSON_LIKE_INVALID`

Context exception messages MUST be deterministic and safe.

Context exception messages MUST NOT contain raw context values.

`ContextInvalidKeyException` exposes stable runtime-style diagnostics through:

```text
errorCode()
reason()
safeKey()
```

`safeKey()` returns only a conservative safe key segment, `<key>`, or `null`.

`ContextWriteForbiddenException` exposes stable runtime-style diagnostics through:

```text
errorCode()
reason()
safePath()
```

`safePath()` returns only a conservative safe path-to-value segment, `<path>`, or `null`.

Context invalid-key and write-forbidden messages are constructed only from stable reason tokens and safe diagnostic segments.

Previous throwable chains may be preserved for in-process programmatic chaining, but previous throwable messages MUST NOT be copied into context exception messages.

Json-like normalization exception messages MUST be deterministic and safe.

Json-like normalization exception messages MUST contain only the package error code, safe path-to-value, and stable reason token.

This package also defines Foundation time/id exceptions:

- `Coretsia\Foundation\Time\Exception\StopwatchInvalidStateException`
  - canonical error code: `CORETSIA_STOPWATCH_INVALID_STATE`
- `Coretsia\Foundation\Id\Exception\IdGenerationFailedException`
  - canonical error code: `CORETSIA_ID_GENERATION_FAILED`

Stopwatch and id generation exception messages MUST be deterministic and safe.

Stopwatch exception messages MUST NOT contain raw timing tokens.

ID generation exception messages MUST NOT contain raw entropy bytes, generated partial ids, host-specific values, or environment data.

Reset misuse and reset execution failure are deterministic hard-fails.

This package defines the reset-specific exception:

```text
Coretsia\Foundation\Runtime\Reset\ResetException
```

`ResetException` exposes stable runtime-style diagnostics through:

```text
code()
errorCode()
reason()
withoutPrevious()
```

`code()` and `errorCode()` return the same stable reset error code.

`reason()` returns the stable safe reset reason token.

`withoutPrevious()` returns a sanitized reset exception copy with the same code, error code, reason, and message, but without the previous throwable chain.

Higher-level error mapping is owned by higher layers.

## Security / Redaction

`core/foundation` MUST NOT leak sensitive runtime data.

Forbidden in diagnostics:

- environment values;
- credentials;
- secrets;
- tokens;
- private keys;
- authorization headers;
- cookies;
- raw request or response payloads;
- raw queue messages;
- raw SQL;
- raw config payloads;
- raw context values;
- constructor arguments;
- service instances;
- arbitrary tag metadata;
- reflection dumps;
- absolute local paths;
- private customer data / PII.

Forbidden in `ContextStore`:

- tokens;
- session ids;
- cookies;
- Authorization headers;
- credentials;
- raw request bodies;
- raw response bodies;
- raw headers;
- raw SQL;
- private customer data;
- direct user identifiers.

ID generation MUST NOT derive ids from:

- credentials;
- passwords;
- secrets;
- tokens;
- private keys;
- authorization headers;
- cookies;
- session ids;
- raw request bodies;
- raw response bodies;
- raw headers;
- raw SQL;
- raw queue messages;
- private customer data;
- direct user identifiers such as email, phone, full name, username, or external account identifiers.

Generated ids are safe opaque ids.

Safe opaque ids MUST NOT be treated as proof that related payloads are safe to emit.

Stopwatch tokens returned by `Stopwatch::start()` MUST NOT be exported to logs, metrics, traces, diagnostics, or artifacts.

Only the final `durationMs` value may be exported by owner packages according to observability policy.

Allowed diagnostic information is limited to safe structural metadata such as safe service id diagnostics, tag names, priorities, schema versions, conservative safe key segments, conservative safe path-to-value segments, stable placeholders, stable reason tokens, package-owned error codes, summary counts, durations, and safe derivations such as `hash(value)` / `len(value)` for potentially sensitive strings.

Stable diagnostic placeholders include:

```text
<key>
<path>
[<key>]
hash:sha256:<hash>;len:<len>
```

Json-like normalization diagnostics MUST NOT include rejected raw values, object class names, enum class names, resource ids, raw payloads, raw SQL, local absolute paths, or environment-specific bytes.

Context diagnostics MUST NOT include rejected raw values, unsafe raw rejected keys, unsafe raw paths, raw map keys, object dumps, stack traces, credentials, tokens, cookies, authorization values, session ids, raw SQL, absolute local paths, or environment-specific bytes.

Reset observability MUST NOT include raw previous throwable messages, stack traces, raw reset service exception messages, service ids, service instances, tag metadata values, raw context values, credentials, tokens, cookies, authorization values, session ids, raw SQL, object dumps, local absolute paths, or environment-specific bytes.

Container diagnostics MUST hash unsafe or suspicious service ids before export and MUST NOT expose raw unsafe service ids.

Allowed context information is limited to keys declared in `ContextKeys` with values accepted by `ContextStorePolicy`.

Runtime owners MUST prefer omission over unsafe emission.

## References

- [Coretsia monorepo](https://github.com/coretsia/monorepo)
- [Foundation package source](https://github.com/coretsia/monorepo/tree/main/packages/core/foundation)
- [Packaging strategy](https://github.com/coretsia/monorepo/blob/main/docs/architecture/PACKAGING.md)
- [Context Keys SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-keys.md)
- [Context Store SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-store.md)
- [Json-like Runtime Values SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/json-like-runtime-values.md)
- [Time, IDs, and Duration SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/time-ids-and-duration.md)
- [Stateful Services SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/stateful-services.md)
- [Reset Tags SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/reset-tags.md)
- [Tag Registry SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/tags.md)
- [Config Roots SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/config-roots.md)
- [Config and env SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/config-and-env.md)
- [HTTP Middleware Catalog SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-catalog.md)
- [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md)
- [DI Tags and Middleware Ordering SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/di-tags-and-middleware-ordering.md)
- [Observability Naming and Labels Allowlist](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability.md)
- [Observability and Errors SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability-and-errors.md)
- [UoW and Reset Contracts SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/uow-and-reset-contracts.md)
- [ADR-0014: DI container, tags, deterministic ordering, and reset orchestration](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0014-di-container-tags-deterministic-order-reset-orchestration.md)
- [ADR-0015: ContextBag, ContextStore, and CorrelationId](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0015-context-bag-context-store-correlation-id.md)
- [ADR-0016: Clock, IDs, and Stopwatch](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0016-clock-ids-stopwatch.md)
- [Canonical Runtime Container Definitions SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/runtime-container-definitions.md)
- [ADR-0030: Canonical Runtime Container Definitions](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0030-canonical-runtime-container-definitions.md)
- [Compiled Container SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/compiled-container.md)
