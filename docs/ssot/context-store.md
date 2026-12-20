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

# Context Store SSoT

```yaml
ssotVersion: 1
status: pre-stable
owner: core/foundation
```

## Scope

This document is the Single Source of Truth for Coretsia Foundation runtime context storage, immutable context snapshots, controlled context mutation, safe-write policy, value validation, reset discipline, and correlation id storage boundaries.

This document governs the Foundation runtime implementation under:

```text
packages/core/foundation/src/Context/
packages/core/foundation/src/Id/
packages/core/foundation/src/Observability/CorrelationIdProvider.php
```

It complements:

```text
docs/ssot/context-keys.md
docs/ssot/config-and-env.md
docs/ssot/json-like-runtime-values.md
docs/ssot/observability.md
docs/ssot/observability-and-errors.md
docs/ssot/tags.md
docs/ssot/uow-and-reset-contracts.md
docs/ssot/http-middleware-catalog.md
```

## Normative language

The words MUST, MUST NOT, SHOULD, SHOULD NOT, and MAY are normative.

## Canonical authority

`core/foundation` owns the runtime context store, context snapshots, context write policy, reset discipline, and correlation id context boundary.

This document is the canonical human-readable reference for:

- `ContextStore`;
- `ContextBag`;
- `ContextStorePolicy`;
- context key allowlist enforcement;
- reserved `@*` context key rejection;
- context-specific exception mapping;
- mandatory context value resource-budget semantics;
- context reset discipline.

Baseline json-like runtime value validation and deterministic recursive normalization are owned by:

```text
docs/ssot/json-like-runtime-values.md
```

The canonical baseline json-like normalizer is:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizer
```

`ContextStorePolicy` consumes the baseline normalizer for value-shape validation.

`ContextStorePolicy` MUST NOT own or duplicate the reusable baseline json-like runtime value model.

## Goal

Runtime context consumers outside Foundation MUST use the appropriate format-neutral context ports: `ContextAccessorInterface` for reads and `ContextWriterInterface` for explicitly authorized mutations. Foundation owns one mutable runtime context store that is reset between units of work.

HTTP owner-local request identity verification remains restricted to reading `REQUEST_ID` through the accessor port under the single store rule.

The Foundation context model provides:

- one runtime `ContextStore`;
- one immutable snapshot view, `ContextBag`;
- one context-specific safe-write policy, `ContextStorePolicy`;
- one public contract key registry consumed by write policy, `Coretsia\Contracts\Context\ContextKeys`;
- one canonical ULID source, `UlidGenerator`;
- one correlation id generator delegating to the ULID source;
- one correlation id provider reading the current context.

## Ownership

The context store implementation is owned by package:

```text
core/foundation
```

The Foundation implementation files are:

```text
packages/core/foundation/src/Context/ContextBag.php
packages/core/foundation/src/Context/ContextStore.php
packages/core/foundation/src/Context/ContextStorePolicy.php
packages/core/foundation/src/Id/UlidGenerator.php
packages/core/foundation/src/Id/CorrelationIdGenerator.php
packages/core/foundation/src/Observability/CorrelationIdProvider.php
```

The public context key registry consumed by `ContextStorePolicy` is:

```text
packages/core/contracts/src/Context/ContextKeys.php
```

`core/foundation` depends on `core/contracts` for stable ports and reset contracts.

`core/foundation` MUST NOT depend on:

```text
platform/*
integrations/*
```

## Contract ports

`ContextStore` MUST implement:

```text
Coretsia\Contracts\Context\ContextAccessorInterface
Coretsia\Contracts\Context\ContextWriterInterface
Coretsia\Contracts\Runtime\ResetInterface
```

The canonical `ContextAccessorInterface` shape is:

```text
has(string $key): bool
get(string $key): mixed
```

`ContextStore` MUST implement `get()` exactly as:

```text
get(string $key): mixed
```

`ContextStore` MUST NOT add a default parameter to `get()`.

The canonical `ContextWriterInterface` shape is:

```text
set(string $key, mixed $value): void
remove(string $key): void
```

`ContextWriterInterface` MUST NOT extend `ContextAccessorInterface` or `ResetInterface` and MUST NOT expose reads, bulk replacement, snapshots, clearing, reset, storage details, or lifecycle operations. `ContextAccessorInterface` remains read-only. Both ports are owned by `core/contracts`; implementation, structural validation, and storage remain Foundation-owned. `set()` MUST validate the key and value through `ContextStorePolicy::assertCanWrite()`; `remove()` MUST validate the key through `ContextStorePolicy::assertKey()` before removing it. Removing an absent valid key is permitted.

`CorrelationIdProvider` MUST implement:

```text
Coretsia\Contracts\Observability\CorrelationIdProviderInterface
```

The canonical provider method is:

```text
correlationId(): ?string
```

The provider reads the current correlation id from context. It does not define HTTP header names, propagation format, request objects, response objects, or transport policy.

## Single store rule

There MUST be exactly one Foundation-owned `ContextStore` instance per built container.

The DI provider MUST register the same object instance for:

```text
Coretsia\Foundation\Context\ContextStore
Coretsia\Contracts\Context\ContextAccessorInterface
Coretsia\Contracts\Context\ContextWriterInterface
```

Both ports MUST alias the concrete shared service in source and compiled containers. Only the concrete service carries its existing effective reset and `kernel.stateful` tags. Neither alias is an external runtime seed.

Runtime context consumers outside Foundation MUST depend on `ContextAccessorInterface` for reads and `ContextWriterInterface` for authorized mutation. They MUST NOT require, resolve, downcast to, or construct concrete `ContextStore`, access full snapshots or bulk state, or execute context clearing or reset directly. Availability of either port does not expand semantic key ownership or export permissions.

The authorized mutation boundaries are:

- `Coretsia\Kernel\Runtime\KernelRuntime`: writer only, for `CORRELATION_ID`, `UOW_ID`, and `UOW_TYPE` at begin-UoW.
- `Coretsia\Platform\Http\Middleware\RequestContextMiddleware`: writer only, for `CLIENT_IP`, `SCHEME`, `HOST`, `PATH`, and `USER_AGENT` under HTTP enrichment policy.
- `Coretsia\Platform\Http\RequestId\RequestIdPolicy`: writer for `REQUEST_ID`, accessor only for owner-local final-response identity verification.
- `Coretsia\Platform\Http\Middleware\ContentNegotiationMiddleware`: writer only, for one successful `HTTP_RESPONSE_FORMAT` publication through `ContextWriterInterface::set()`. No read or removal authority.
- `Coretsia\Platform\Routing\Runtime\CompiledRouter`: writer only, for `PATH_TEMPLATE` removal and successful match publication.

`RequestIdPolicy` MUST use `ContextAccessorInterface::get()` to read only its own `ContextKeys::REQUEST_ID` for final-response identity verification. It MUST NOT read unrelated keys, read complete snapshots, perform arbitrary exports, or modify or remove the selected request identity during verification. Both dependencies MUST resolve to the same Foundation-owned store. Disabled request identity preparation MUST NOT read or write the key.

`Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector` MUST consume the existing shared `ContextAccessorInterface` binding and MAY read only `ContextKeys::HTTP_RESPONSE_FORMAT` through `get()` for ordinary error representation selection.

The read is authorized only when both ordinary Problem Details renderers are enabled. Single-renderer and status-only selection MUST NOT access context.

The selector MUST NOT receive `ContextWriterInterface`, require concrete `ContextStore`, read unrelated keys, consume complete snapshots, export raw context values, modify or remove context entries, clear or reset context, or retain the selected preference across invocations.

The read authority does not introduce another context port, store, or binding. HTTP remains the semantic owner of `HTTP_RESPONSE_FORMAT`, and Foundation remains the owner of storage, structural safe-write validation, and reset execution.

No consumer MAY register or replace either canonical context port binding or introduce another context reader, writer, or storage implementation for the same runtime boundary.

Runtime packages MUST NOT create independent context stores for the same runtime boundary.

A second store would make context reads non-deterministic and could leak or lose unit-of-work-local data.

## ContextStore responsibilities

`ContextStore` is the mutable Foundation-owned context store.

It MUST:

- store only values accepted by `ContextStorePolicy`;
- allow writes only for keys declared by `Coretsia\Contracts\Context\ContextKeys`;
- distinguish an absent key from a present key with `null` through `has()`;
- return stored values through `get(string $key): mixed`;
- expose an immutable snapshot through `ContextBag`;
- clear all stored values through `reset()`;
- be resettable between units of work;
- avoid emitting diagnostics, stdout, stderr, logs, metrics, traces, or artifacts.

`ContextStore` MUST NOT:

- store secrets;
- store raw transport objects;
- store direct user identifiers;
- store raw headers;
- store raw cookies;
- store raw request bodies;
- store raw response bodies;
- store raw SQL;
- expose mutable internal arrays through read APIs;
- depend on platform packages or integration packages.

## ContextBag responsibilities

`ContextBag` is an immutable snapshot view of context values.

A `ContextBag` snapshot MUST NOT observe later mutations to `ContextStore`.

A `ContextBag` MUST provide read-only access.

The canonical public read API is:

```text
has(string $key): bool
get(string $key): mixed
all(): array<string,mixed>
```

`ContextBag` MUST implement `ContextAccessorInterface` and MUST implement `get()` exactly as:

```text
get(string $key): mixed
```

with no default parameter.

`ContextBag::all()` MUST return a copy of snapshot data.

Consumers MUST NOT be able to mutate the stored snapshot by mutating the returned array.

## ContextStorePolicy responsibilities

`ContextStorePolicy` is the fail-closed always-on safety guard for context writes.

It is baseline safety infrastructure, not a debug, performance, emergency, or environment toggle.

No runtime mode may bypass `ContextStorePolicy`.

A validation failure rejects the attempted write. It MUST NOT degrade to storing unsafe, unknown, raw, or non-deterministic context data.

Optional writers MAY omit context writes only when the owning context policy permits omission.

A context write required by an enabled owner policy MUST NOT be silently omitted. Failure MUST follow the owning policy's canonical failure semantics.

`ContextStorePolicy` owns context-specific write policy:

- context key allowlist enforcement;
- empty context key rejection;
- reserved `@*` key namespace rejection;
- unknown context key rejection;
- mapping baseline json-like value failures to context write failures;
- mandatory bounded resource policy for every stored value;
- deterministic safe context failure messages.

`ContextStorePolicy` MUST allow writes only for keys declared by:

```text
Coretsia\Contracts\Context\ContextKeys
```

Any attempt to write an unknown key MUST fail deterministically.

Any attempt to write a key beginning with `@` MUST fail deterministically.

For value-shape validation, `ContextStorePolicy` MUST delegate to:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizer
```

`ContextStorePolicy` MUST NOT duplicate the recursive baseline json-like value walker.

`ContextStorePolicy` MUST NOT store or return the normalized value produced by `JsonLikeNormalizer`.

`ContextStorePolicy` remains a validation boundary only.

Context failure messages MUST be stable and safe.

Context invalid-key diagnostics MAY include only:

```text
stable reason token
conservative safe key segment
<key>
```

Context write-forbidden diagnostics MAY include only:

```text
stable reason token
safe path-to-value segment
<path>
```

Context diagnostics MUST NOT include:

- rejected raw values;
- unsafe raw rejected keys;
- unsafe raw path fragments;
- raw map keys from rejected values;
- object dumps;
- stack traces;
- credentials;
- tokens;
- cookies;
- authorization values;
- session ids;
- raw SQL;
- absolute local paths;
- environment-specific bytes.

### Semantic sensitivity boundary

`ContextStorePolicy` is a structural safety boundary.

It mechanically enforces:

- canonical context key membership;
- reserved-key rejection;
- baseline json-like value shape;
- deterministic safe failure diagnostics.

It does not perform heuristic secret scanning over arbitrary scalar strings.

Each owner that writes a context key MUST enforce the value semantics defined for that key in `docs/ssot/context-keys.md`.

Writers MUST NOT submit secrets, credentials, authorization values, session identifiers, raw payloads, private customer data, or direct user identifiers to `ContextStore`.

A value accepted for in-process storage is not automatically approved for observability or export.

## Json-like value validation boundary

Baseline json-like runtime value validation is owned by:

```text
docs/ssot/json-like-runtime-values.md
```

The canonical implementation is:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizer
```

The canonical baseline exception is:

```text
Coretsia\Foundation\Serialization\Exception\JsonLikeNormalizationException
```

`ContextStorePolicy` MUST consume `JsonLikeNormalizer` for value validation.

`ContextStorePolicy` owns only the context-specific mapping from baseline json-like failures to context write failures.

The canonical context mapping is:

```text
json-like-float-forbidden             -> context-write-forbidden-float
json-like-closure-forbidden           -> context-write-forbidden-closure
json-like-object-forbidden            -> context-write-forbidden-object
json-like-resource-forbidden          -> context-write-forbidden-resource
json-like-map-key-must-be-string      -> context-write-forbidden-map-key
json-like-type-forbidden              -> context-write-forbidden-type
json-like-max-depth-exceeded          -> context-write-forbidden-max-depth
json-like-max-nodes-exceeded          -> context-write-forbidden-max-nodes
json-like-string-bytes-exceeded       -> context-write-forbidden-string-bytes
```

Context validation failures MUST preserve safe nested path information from the baseline json-like failure.

Context validation failures MUST NOT leak raw rejected values.

`ContextStorePolicy` MUST NOT introduce:

- a second baseline json-like value model;
- a second recursive json-like normalizer;
- transport payload semantics;
- UoW-specific root map policy;
- unsafe metadata key denylist policy.

## Context value resource budget

Every value accepted by `ContextStorePolicy` MUST obey the mandatory Foundation-owned context resource budget.

The canonical limits are:

```text
max container depth = 8
max nodes per stored value = 256
max bytes per string value or nested map key = 4096
```

These limits apply independently to each top-level value stored under a canonical `ContextKeys` key.

### Depth semantics

Depth counts nested list/map containers only.

A root list or map has depth `1`.

Every list or map nested inside another container increments depth by `1`.

Scalar values do not introduce another container level.

Maps and lists MUST use identical depth semantics.

A container at depth `8` is accepted.

A container at depth `9` MUST be rejected with:

```text
json-like-max-depth-exceeded
context-write-forbidden-max-depth
```

The depth guard MUST run before recursive descent into the rejected container.

This also ensures that self-referential PHP arrays fail deterministically instead of recursing until memory exhaustion.

### Node semantics

A node is one map value or one list item visited during normalization.

The root value is not counted as a node.

Map keys are not separate nodes.

A nested container stored as a map value or list item consumes one node.

Every scalar or nested container value inside that container consumes additional nodes.

Empty nested containers consume one node through their parent entry or list position but contain no additional child nodes.

Exactly `256` nodes are accepted.

Any value requiring more than `256` nodes MUST be rejected with:

```text
json-like-max-nodes-exceeded
context-write-forbidden-max-nodes
```

For lists and nested values, the node budget MUST be checked before recursive descent into the first over-budget item or map value.

When a map's direct entry count already exceeds the remaining node budget, the map MUST be rejected at its current container path before key sorting or value descent.

When the direct map entry count fits the remaining budget, map values MUST be visited in byte-order `strcmp` key order so nested node-limit failure paths do not depend on PHP insertion order.

### String-byte semantics

String size is measured with:

```php
strlen($value)
```

The limit is a byte limit, not a Unicode character-count limit.

It applies to:

- scalar string values;
- strings nested in lists or maps;
- nested map keys.

Exactly `4096` bytes are accepted.

A string or nested map key of `4097` bytes MUST be rejected with:

```text
json-like-string-bytes-exceeded
context-write-forbidden-string-bytes
```

Diagnostics MUST NOT expose the rejected string or raw oversized map key.

Unsafe map keys MUST continue to use `[<key>]`.

### Enforcement ownership

`ContextStorePolicy` MUST supply these limits through:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizationLimits
```

to:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizer
```

The resource checks MUST run inside the existing recursive normalization traversal.

`ContextStorePolicy` MUST NOT introduce a second recursive walker.

The context resource budget is mandatory and MUST NOT provide:

- an unlimited mode;
- a disabled mode;
- a debug bypass;
- an environment-specific bypass;
- a config-based bypass.

No `foundation.context.*` resource-limit config keys are introduced.

Direct `ContextBag` construction MUST apply the same policy through the canonical `ContextValues::validatedCopyMap()` boundary.

Kernel UnitOfWork limits such as:

```text
kernel.uow.attributes.max_depth
kernel.uow.attributes.max_keys
```

are independent Kernel-owned shape policy and MUST NOT govern general Foundation context values.

## Key allowlist

`ContextStore` and `ContextStorePolicy` MUST use `Coretsia\Contracts\Context\ContextKeys` as the only key allowlist.

The canonical key registry is owned by:

```text
docs/ssot/context-keys.md
Coretsia\Contracts\Context\ContextKeys
```

The active keys, including optional HTTP-owned and Routing-owned context keys, are:

```text
correlation_id
uow_id
uow_type
client_ip
scheme
host
path
user_agent
request_id
path_template
http_response_format
```

`request_id` is an active optional HTTP-owned context key. `path_template` is an active Routing-owned key populated only by successful matching. `http_response_format` is an active optional HTTP-owned context key populated only by successful content negotiation.

The reserved future keys are:

```text
actor_id
tenant_id
```

Reserved future keys MAY be accepted by the store because they are declared in `ContextKeys`, but their concrete writers MAY be absent until the responsible owner package implements them.

## Reserved `@*` namespace

Context keys MUST NOT start with `@`.

The `@*` namespace is reserved for config directives.

This rule aligns runtime context with:

```text
docs/ssot/config-and-env.md
```

Examples of forbidden context keys:

```text
@foo
@append
@replace
@env
```

Such keys MUST fail deterministically before any value is stored.

## Value model

`ContextStore` MUST accept only values accepted by the baseline json-like runtime value model.

`ContextBag` MUST accept the same value model.

Direct `ContextBag` construction MUST NOT accept any value that cannot be written through `ContextStorePolicy`.

The baseline model is owned by:

```text
docs/ssot/json-like-runtime-values.md
```

The canonical validator is:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizer
```

Allowed scalar values are:

```text
null
bool
int
string
```

Allowed compound values are:

```text
list<value>
array<string,value>
```

Where `value` recursively means any value accepted by the baseline json-like runtime value model.

This document intentionally repeats the allowed shape summary for context readability, but it does not own the reusable baseline json-like model.

## Array model

The baseline list/map interpretation is owned by:

```text
docs/ssot/json-like-runtime-values.md
```

PHP arrays are interpreted as either lists or maps.

A PHP array is a list when:

```text
array_is_list($value) === true
```

List indexes are allowed to be integers because the list shape is ordered by position.

List order MUST be preserved.

A PHP array is a map when:

```text
array_is_list($value) === false
```

Map keys MUST be strings.

A map with any non-string key MUST be rejected by `JsonLikeNormalizer`.

Nested lists and nested maps MUST obey the same rules recursively.

`JsonLikeNormalizer` owns deterministic recursive map ordering by byte-order `strcmp`.

`ContextStorePolicy` MUST NOT reorder caller-owned arrays as a side effect.

Map ordering is not a semantic guarantee of ContextStore reads.

## Empty arrays

An empty PHP array is allowed.

The baseline json-like normalizer preserves an empty array as:

```text
[]
```

At the ContextStore boundary, an empty array MAY be stored as an empty PHP array without assigning additional context semantics to list-vs-map distinction.

Consumers MUST NOT rely on empty array list-vs-map distinction unless a future typed model explicitly introduces that distinction.

## Context value copy boundary

Context value copying is Foundation-owned context implementation policy.

`ContextStore` and `ContextBag` MUST NOT maintain separate recursive copy implementations.

The canonical implementation boundary is:

```text
Coretsia\Foundation\Context\ContextValues
```

`ContextValues` MUST copy accepted scalar values by value and arrays recursively.

`ContextValues` MUST reject non-json-like values at copy time if such values somehow reach the copy boundary.

`ContextValues` MUST NOT clone PHP objects.

`ContextBag` construction MUST validate and copy the supplied map through the same context value policy used by `ContextStore`.

`ContextStore::get()`, `ContextStore::all()`, `ContextBag::get()`, and `ContextBag::all()` MUST return copied json-like values and MUST NOT expose mutable internal arrays.

## Forbidden values

The baseline forbidden value policy is owned by:

```text
docs/ssot/json-like-runtime-values.md
```

The following values are forbidden everywhere, including nested structures:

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

Objects are forbidden even if they are stringable.

Enum objects are forbidden.

`Closure` values are rejected before generic object rejection so diagnostics remain stable.

Resources are forbidden.

Streams and filesystem handles are forbidden.

Service instances and runtime wiring objects are forbidden.

Forbidden values MUST be rejected both at the mutable store write boundary and at the immutable snapshot construction boundary.

`ContextBag` MUST reject direct construction with forbidden values instead of storing references to them.

`ContextBag` MUST NOT clone PHP objects to simulate immutable snapshots.

Objects, closures, resources, floats, unsupported value types, and non-string map keys MUST NOT enter `ContextBag` through direct construction.

Floating-point values are forbidden even when finite.

If a future owner needs decimal data, it MUST be represented as a string with a documented safe format.

## Callable strings

Callable-ness is not a standalone ContextStore type rule.

Plain strings remain valid strings even if PHP could interpret them as callable names.

Example valid string:

```text
strlen
```

`ContextStorePolicy` MUST NOT reject a string merely because it names a PHP function, method, class, or callable-like value.

## Deterministic failure semantics

Forbidden writes MUST fail deterministically.

Context key failures SHOULD use:

```text
Coretsia\Foundation\Context\Exception\ContextInvalidKeyException
```

Context value failures SHOULD use:

```text
Coretsia\Foundation\Context\Exception\ContextWriteForbiddenException
```

Baseline json-like value failures are detected by:

```text
Coretsia\Foundation\Serialization\JsonLikeNormalizer
```

and mapped by `ContextStorePolicy` to context write failures.

The canonical context error codes are:

```text
CORETSIA_CONTEXT_WRITE_FORBIDDEN
CORETSIA_CONTEXT_INVALID_KEY
```

Failure messages MUST be safe.

Failure messages MUST NOT include rejected raw values.

Failure messages MUST NOT include unsafe raw rejected keys.

Failure messages MUST NOT include unsafe raw path fragments.

Context invalid-key failure messages MAY contain only:

```text
stable reason token
stable reason token + conservative safe key segment
stable reason token + <key>
```

Examples of allowed invalid-key messages:

```text
context-key-empty
context-key-unknown: unknown_key
context-key-reserved: @foo
context-key-unknown: <key>
context-key-reserved: <key>
```

A rejected key may remain visible only when it matches the conservative safe-key diagnostic policy.

Unsafe rejected keys MUST be represented by:

```text
<key>
```

Context write-forbidden failure messages MAY contain only:

```text
stable reason token
stable reason token + safe path-to-value segment
stable reason token + <path>
```

Examples of allowed write-forbidden messages:

```text
context-write-forbidden-object: value at user_agent.metadata
context-write-forbidden-float: value at correlation_id.safe[<key>]
context-write-forbidden-type: value at <path>
```

Unsafe write paths MUST be represented by:

```text
<path>
```

Examples of forbidden message fragments:

```text
secret-token-value
user@example.com
Authorization: Bearer ...
Cookie: session_id=...
raw request body
raw SQL
SELECT * FROM users
/home/user/project/.env
D:\Projects\coretsia\monorepo
object(stdClass)#123
```

## Path-to-value notation

When an error identifies a nested value, it MAY include a stable path-to-value.

Baseline json-like path construction is owned by:

```text
docs/ssot/json-like-runtime-values.md
```

Recommended path notation:

```text
metadata.items[3].count
```

Rules:

- safe map segments use dot notation;
- list indexes use bracket notation;
- unsafe map keys use stable placeholders;
- context write-forbidden diagnostics may expose only safe path segments;
- context write-forbidden diagnostics MUST NOT expose unsafe raw path fragments;
- context write-forbidden diagnostics MUST NOT expose raw map keys from rejected values;
- the path MUST NOT include raw values;
- the path MUST be deterministic for the same input shape.

The canonical context write-forbidden placeholder for an unsafe map key inside a value path is:

```text
[<key>]
```

Examples of safe context write-forbidden paths:

```text
correlation_id.safe.value
correlation_id.items[0].count
correlation_id.safe[<key>]
```

If the complete path is unsafe, overlong, path-like, URL-like, SQL-like, token-like, credential-like, control-character-containing, or otherwise outside the conservative safe-path policy, context write-forbidden diagnostics MUST use:

```text
<path>
```

## Forbidden sensitive data

ContextStore MUST NOT store secrets or sensitive payload material.

Forbidden sensitive data includes:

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

Safe ids MAY be stored only when the key policy explicitly allows them.

Safe ids MUST be opaque and MUST NOT encode direct user identifiers, customer names, domains, tokens, credentials, or raw payload data.

## Request metadata

Request metadata MAY be stored only through declared context keys and accepted safe values.

Allowed request metadata keys are governed by:

```text
docs/ssot/context-keys.md
```

Potentially sensitive request metadata such as `client_ip` SHOULD be normalized or hashed by writers when feasible.

The existence of request metadata keys MUST NOT be interpreted as permission to store raw headers, cookies, Authorization values, request bodies, response bodies, raw query strings, or session ids.

Raw `path` is allowed only as in-process context when deliberately written by an owner.

Raw `path` MUST NOT be emitted to logs, spans, metrics, public diagnostics, generated artifacts, or error descriptor extensions.

When path-like observability data is needed, owners SHOULD use:

```text
path_template
hash(value)
len(value)
```

## Correlation id storage

`correlation_id` is a safe opaque id for correlation use.

The canonical generated format is ULID:

```text
/\A[0-9A-HJKMNP-TV-Z]{26}\z/
```

Generated correlation ids MUST be uppercase.

`CorrelationIdGenerator` MUST receive:

```text
Coretsia\Foundation\Id\UlidGenerator
```

through constructor injection.

`CorrelationIdGenerator` MUST delegate generation to `UlidGenerator`.

`CorrelationIdGenerator` MUST NOT implement ULID logic independently.

`CorrelationIdGenerator` MUST NOT post-process generated ULIDs in a way that can create format drift.

## Single-source ULID rule

`Coretsia\Foundation\Id\UlidGenerator` is the single canonical ULID implementation in the codebase.

No second ULID implementation may be introduced.

Any Foundation or runtime code needing a generated ULID MUST use `UlidGenerator` directly or through an explicit delegating wrapper such as `CorrelationIdGenerator`.

## CorrelationIdProvider

`CorrelationIdProvider` reads the current correlation id through `ContextAccessorInterface`.

It MUST implement:

```text
Coretsia\Contracts\Observability\CorrelationIdProviderInterface
```

It MUST return:

```text
non-empty-string|null
```

It MUST return `null` when no valid current correlation id is available.

It MUST NOT generate a new correlation id as a side effect of reading.

Correlation id generation belongs to Kernel runtime at begin-UoW.

It MUST NOT define HTTP header extraction, HTTP header injection, or propagation policy.

Transport-specific correlation policy is owned by platform packages.

## Unit-of-work lifecycle

All ContextStore state is unit-of-work-local.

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

For the canonical Kernel runtime, reset responsibility starts only after those base keys have been written successfully.

If Kernel runtime fails before writing those keys, `ContextStore::reset()` MUST NOT be triggered by that failed begin attempt.

For each UnitOfWork that crosses the reset-responsibility boundary, Kernel runtime MUST trigger Foundation reset orchestration exactly once.

Successful canonical reset MUST clear all ContextStore values. A reset attempt or failed reset execution MUST NOT be treated as proof of successful context cleanup.

Reset eligibility, runtime-boundary release, and failure precedence remain governed by `docs/ssot/uow-outcome-policy.md`.

The acceptance scenario with successful canonical reset is:

1. one unit of work starts;
2. owner code writes safe context keys through `ContextWriterInterface`;
3. runtime context readers read approved individual keys through `ContextAccessorInterface`, including restricted HTTP owner-local request identity verification and authorized Problem Details response-format consumption;
4. the unit of work finishes;
5. Foundation reset orchestration calls `ContextStore::reset()`;
6. the next unit of work starts with an empty store except new base keys set by Kernel.

## Reset discipline

`ContextStore` MUST implement:

```text
Coretsia\Contracts\Runtime\ResetInterface
```

`ContextStore::reset()` MUST clear all stored context deterministically.

Calling `reset()` SHOULD be idempotent.

`reset()` MUST NOT require transport objects, request objects, response objects, CLI input/output objects, queue messages, worker contexts, scheduler contexts, or service container objects.

`reset()` MUST NOT emit stdout or stderr.

`reset()` MUST NOT log raw context data.

## DI wiring

Foundation provider wiring MUST register:

```text
Coretsia\Foundation\Context\ContextStore
Coretsia\Contracts\Context\ContextAccessorInterface
Coretsia\Contracts\Context\ContextWriterInterface
Coretsia\Foundation\Id\UlidGenerator
Coretsia\Foundation\Id\CorrelationIdGenerator
Coretsia\Foundation\Observability\CorrelationIdProvider
Coretsia\Contracts\Observability\CorrelationIdProviderInterface
```

The `ContextStore` concrete service id and both context port aliases MUST point to the same shared object instance per source or compiled container.

The `CorrelationIdProvider` concrete service id and the `CorrelationIdProviderInterface` binding SHOULD point to the same object instance.

Foundation provider wiring SHOULD use explicit instances or factories.

Foundation provider wiring MUST NOT rely on concrete-class autowiring for baseline context services.

Baseline context services MUST remain resolvable even when concrete autowiring is disabled by Foundation container config.

## DI tags

`ContextStore` is stateful.

`ContextStore` MUST be tagged with:

```text
kernel.stateful
```

The canonical code-level identifier for this Coretsia-reserved DI tag is:

```text
Coretsia\Foundation\Tag\ReservedTags::KERNEL_STATEFUL
```

`ContextStore` MUST also be tagged with the effective Foundation reset discovery tag.

The effective Foundation reset discovery tag is resolved from:

```text
foundation.reset.tag
```

The reserved default is:

```text
kernel.reset
```

The canonical code-level identifier for this Coretsia-reserved DI tag is:

```text
Coretsia\Foundation\Tag\ReservedTags::KERNEL_RESET
```

Provider tag wiring MUST use the same effective reset tag resolver used by `ResetOrchestrator`.

Provider tag wiring MUST NOT duplicate reset tag validation logic.

Runtime reset execution MUST discover ContextStore through the effective reset discovery tag, not through `kernel.stateful`.

`kernel.stateful` is an enforcement marker.

## Configuration policy

Foundation context storage introduces no config root and no config keys.

The following config keys MUST NOT be introduced:

```text
foundation.context.*
foundation.correlation.*
foundation.json_like.*
foundation.serialization.json_like.*
```

ContextStore is baseline runtime infrastructure.

ContextStore MUST NOT be feature-disabled through config.

Correlation id generation and provider wiring are baseline runtime infrastructure.

They MUST NOT be feature-disabled through config.

Absence of optional writers/readers is represented by:

```text
no writes
no reads
```

It MUST NOT be represented by disabling Foundation context services.

`ContextStorePolicy` is baseline runtime safety.

It MUST always be enabled and MUST NOT be feature-disabled through config or environment-derived runtime flags.

The following toggles MUST NOT be introduced:

```text
foundation.context.enabled
foundation.context.validation.enabled
foundation.context.safe_write.enabled
foundation.context.safe_write_validation.enabled
FOUNDATION_CONTEXT_ENABLED
FOUNDATION_CONTEXT_VALIDATION_ENABLED
FOUNDATION_CONTEXT_VALIDATION_DISABLED
```

Graceful degradation MUST NOT mean unsafe context storage.

Graceful degradation MAY mean:

```text
optional writer omits a context write when the owner policy permits omission
optional reader treats absent context as absent when the owner policy permits absence
```

A required context write or owner-local verification MUST NOT be silently skipped when the owning policy requires successful completion.

The enabled HTTP request identity policy follows the owner-specific preparation and final-response verification requirements defined by `docs/ssot/http-middleware-wiring.md`.

## Artifact policy

Foundation context storage introduces no artifacts.

ContextStore MUST NOT write generated artifacts.

ContextStore MUST NOT serialize raw context into generated artifacts.

A future owner MAY introduce safe artifacts only under its own normative artifact SSoT.

## HTTP boundary

HTTP context writing is implemented by explicitly authorized HTTP runtime owners:

```text
Coretsia\Platform\Http\Middleware\RequestContextMiddleware
Coretsia\Platform\Http\RequestId\RequestIdPolicy
Coretsia\Platform\Http\Middleware\ContentNegotiationMiddleware
```

`RequestContextMiddleware` owns middleware-based HTTP request context enrichment for `CLIENT_IP`, `SCHEME`, `HOST`, `PATH`, and `USER_AGENT` only.

`RequestIdPolicy` owns optional HTTP request identity preparation and is the only authorized HTTP runtime writer of `ContextKeys::REQUEST_ID`.

`ContentNegotiationMiddleware` owns optional response-format selection publication and is the sole authorized semantic writer of `ContextKeys::HTTP_RESPONSE_FORMAT`.

All three writers MUST consume `ContextWriterInterface` through the existing shared Foundation-owned binding. `RequestIdPolicy` additionally consumes `ContextAccessorInterface` for the narrowly scoped owner-local read-back defined by the single store rule. `RequestContextMiddleware` and `ContentNegotiationMiddleware` MUST NOT read context. HTTP MUST NOT require concrete `ContextStore` or redefine either port binding.

On successful negotiation, `ContentNegotiationMiddleware` MUST perform exactly one `ContextWriterInterface::set(ContextKeys::HTTP_RESPONSE_FORMAT, $format)` call before downstream delegation, where `$format` is exactly `json` or `html`.

Disabled participation, earlier short-circuiting, and canonical strict rejection MUST NOT produce a negotiation context write.

`ContentNegotiationMiddleware` MUST NOT receive context read, removal, snapshot, clearing, or reset authority. The selected value remains subject to canonical UnitOfWork-local reset.

`Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector` consumes the published response-format preference through the existing read-only context port according to the single store rule.

Problem Details owns interpretation of that preference for ordinary error representation selection. It MUST NOT take over HTTP negotiation policy, publish another response-format value, or introduce additional context or reset ownership.

Reserved future context keys do not grant write ownership.

HTTP writers MAY write only safe keys declared in `ContextKeys`, accepted by `ContextStorePolicy`, and assigned to their explicit owner boundary.

Foundation context storage MUST NOT redefine HTTP-specific request-id validation, upstream acceptance, identifier generation, response-header policy, or semantic response-format selection and validation.

`ContentNegotiationPolicy` and its HTTP-owned publication boundary enforce response-format semantics. `ContextStorePolicy` remains responsible for structural safe-write validation.

The owner-specific HTTP request-id and content negotiation policies are governed by:

```text
docs/ssot/http-middleware-wiring.md
```

The owner-specific Problem Details response-format consumption policy is governed by:

```text
docs/ssot/problem-details.md
```

HTTP writers MUST NOT write:

- raw headers;
- raw cookies;
- Authorization values;
- tokens;
- session ids;
- request bodies;
- response bodies;
- raw query strings;
- raw payloads.

Transport-specific correlation header extraction and injection policy is owned by `platform/http`, not by `core/foundation`.

The canonical middleware catalog reference is:

```text
docs/ssot/http-middleware-catalog.md
```

The detailed middleware-to-context-key map is owned by:

```text
docs/ssot/middleware-context-keys-map.md
```

## Routing boundary

`Coretsia\Platform\Routing\Runtime\CompiledRouter` is the sole authorized runtime writer of `ContextKeys::PATH_TEMPLATE`. It MUST consume the mandatory `ContextWriterInterface` dependency and MUST NOT consume `ContextAccessorInterface` or concrete `ContextStore`.

At the start of every matching operation, it MUST remove `PATH_TEMPLATE` through the writer before input validation or route evaluation. On success it MUST set the complete validated declared template through the writer before completion observability. On a non-match the key MUST remain absent. Unexpected matching or mutation failures propagate without completed-match metrics or logs.

Routing MUST NOT mutate other context keys, store raw paths, hosts, parameters, or handler identifiers, register separate context bindings, or consume snapshot, bulk mutation, clear, reset, or lifecycle APIs. Foundation retains structural validation, storage, and reset execution; Kernel retains UnitOfWork lifecycle and reset triggering. Successful canonical reset clears `PATH_TEMPLATE` with the other context keys. See `docs/ssot/routing-artifact.md`.

## Observability boundary

Context values MAY be read by logging and tracing owners through:

```text
Coretsia\Contracts\Context\ContextAccessorInterface
```

Observability and diagnostic producers MUST read only explicitly approved individual keys through `ContextAccessorInterface`.

They MUST NOT construct an output payload from:

```text
ContextStore::all()
ContextStore::snapshot()
ContextBag::all()
```

Whole-context export is forbidden even when every stored value is structurally json-like.

Each sink remains responsible for its own explicit field allowlist, redaction rules, and cardinality policy.

Any export to logs, spans, metrics, errors, profiling, health output, public diagnostics, or generated artifacts remains governed by:

```text
docs/ssot/observability.md
docs/ssot/observability-and-errors.md
```

`correlation_id` is safe for correlation use and MAY be logged or used for tracing correlation according to owner policy.

`correlation_id` MUST NOT be used as a metric label under the baseline observability policy.

The following keys MUST NOT be metric labels under the baseline policy:

```text
correlation_id
request_id
tenant_id
user_id
path
```

Metric labels MUST remain within the canonical allowlist from `docs/ssot/observability.md`.

## Errors and exception mapping

Foundation context exceptions are Foundation runtime exceptions.

Higher layers MAY map or adapt them according to their owner-specific error handling policy.

Foundation context storage MUST NOT implement platform error mappers.

It MUST NOT duplicate mapping behavior owned by `platform/errors` or other platform packages.

`ContextStorePolicy` maps baseline json-like value failures from:

```text
Coretsia\Foundation\Serialization\Exception\JsonLikeNormalizationException
```

to context write failures:

```text
Coretsia\Foundation\Context\Exception\ContextWriteForbiddenException
```

This mapping is local to Foundation context write policy.

Context exception messages MUST be safe and deterministic.

Context exception messages MUST NOT expose raw context values.

Context invalid-key exceptions expose diagnostics through:

```text
reason()
safeKey()
```

`reason()` MUST return a stable context key rejection reason token.

`safeKey()` MUST return either a conservative safe key segment, `<key>`, or `null` when no key segment is safe or applicable.

Context write-forbidden exceptions expose diagnostics through:

```text
reason()
safePath()
```

`reason()` MUST return a stable context write-forbidden reason token.

`safePath()` MUST return either a conservative safe path-to-value segment, `<path>`, or `null` when no path segment is safe or applicable.

Context exception messages MUST be constructed only from stable reason tokens and safe diagnostic segments.

Previous throwable chains MAY be preserved for programmatic chaining, but previous throwable messages MUST NOT be copied into context exception messages.

## Security and redaction

ContextStore MUST prefer rejection over unsafe storage.

ContextStore MUST NOT leak:

- `.env` values;
- passwords;
- credentials;
- tokens;
- private keys;
- cookies;
- Authorization headers;
- session identifiers;
- auth identifiers;
- request bodies;
- response bodies;
- raw payloads;
- raw SQL;
- profile payloads;
- private customer data;
- direct user identifiers;
- absolute local paths.

Allowed safe diagnostics MAY use:

```text
hash(value)
len(value)
type(value)
stable reason token
conservative safe key segment
conservative safe path-to-value segment
<key>
<path>
[<key>]
```

`<key>` is the stable placeholder for unsafe rejected context keys.

`<path>` is the stable placeholder for unsafe context write paths.

`[<key>]` is the stable placeholder for unsafe map keys inside otherwise safe value paths.

Safe diagnostics MUST NOT allow reconstruction of raw values, unsafe raw keys, unsafe raw map keys, unsafe raw paths, secrets, credentials, tokens, cookies, authorization values, session ids, raw SQL, object dumps, absolute local paths, or environment-specific bytes.

Safe diagnostics MUST NOT allow reconstruction of raw values.

Redaction MUST NOT be bypassed because a sink is internal.

## Determinism

ContextStore behavior MUST be deterministic for the same sequence of writes, reads, snapshots, and resets.

Deterministic requirements:

- stable key allowlist;
- stable value validation through `JsonLikeNormalizer`;
- stable forbidden-value rejection through baseline json-like reason mapping;
- stable safe error messages;
- stable reset behavior;
- stable snapshot immutability;
- stable context value copy behavior through one shared copy boundary;
- object-free snapshot construction;
- stable fixed context resource limits;
- stable resource-limit failure precedence;
- stable absence/null distinction through `has()`.

Runtime behavior MUST NOT depend on:

- process locale;
- filesystem casing;
- filesystem traversal order;
- host platform;
- timestamps, except generated id entropy/time content inside ULID generation;
- random values, except generated id entropy inside ULID generation.

Generated correlation id values are entropy-based, but their string format MUST remain deterministic.

## Verification evidence

Expected verification includes:

```text
packages/core/foundation/tests/Unit/ContextBagImmutabilityTest.php
packages/core/foundation/tests/Unit/ContextBagRejectsValuesExceedingResourceLimitsTest.php
packages/core/foundation/tests/Contract/JsonLikeNormalizationLimitsContractTest.php
packages/core/foundation/tests/Unit/CorrelationIdGeneratorDelegatesToUlidGeneratorTest.php
packages/core/foundation/tests/Unit/CorrelationIdFormatTest.php
packages/core/contracts/tests/Contract/ContextKeysAreStableContractTest.php
packages/core/foundation/tests/Contract/CorrelationIdFormatContractTest.php
packages/core/foundation/tests/Contract/ContextAccessorSignatureContractTest.php
packages/core/foundation/tests/Contract/ContextInvalidKeyDiagnosticsAreSafeContractTest.php
packages/core/foundation/tests/Contract/ContextWriteForbiddenDiagnosticsAreSafeContractTest.php
packages/core/foundation/tests/Contract/ContextStorePolicyUsesJsonLikeNormalizerContractTest.php
packages/core/foundation/tests/Integration/ContextStoreResetClearsContextTest.php
packages/core/foundation/tests/Integration/ContextStoreSafeWriteGuardBlocksForbiddenKeysTest.php
packages/core/foundation/tests/Integration/ContextStoreRejectsAtPrefixedKeysTest.php
packages/core/foundation/tests/Integration/ContextStoreRejectsUnknownKeysTest.php
packages/core/foundation/tests/Integration/ContextStoreRejectsFloatValuesTest.php
packages/core/foundation/tests/Integration/ContextStoreRejectsObjectValuesTest.php
packages/core/foundation/tests/Integration/ContextStoreRejectsResourceValuesTest.php
packages/core/foundation/tests/Integration/ContextStoreRejectsNonStringMapKeysTest.php
packages/core/foundation/tests/Integration/ContextStoreRejectsValuesExceedingMaxDepthTest.php
packages/core/foundation/tests/Integration/ContextStoreRejectsValuesExceedingMaxNodesTest.php
packages/core/foundation/tests/Integration/ContextStoreRejectsOversizedStringValuesTest.php
packages/core/foundation/tests/Integration/ContextStoreAcceptsValuesAtExactResourceLimitsTest.php
packages/core/foundation/tests/Integration/ContextStoreRejectsSelfReferentialArraysDeterministicallyTest.php
packages/core/foundation/tests/Integration/ContextStoreIsTaggedKernelStatefulTest.php
packages/core/foundation/tests/Integration/ContextStoreIsTaggedWithEffectiveResetTagTest.php
```

These tests are expected to verify:

- key list stability;
- `get(string $key): mixed` signature stability;
- snapshot immutability;
- direct `ContextBag` construction rejects top-level object values;
- direct `ContextBag` construction rejects nested object values;
- `ContextBag` read APIs return copies;
- `ContextStore` snapshot values do not observe later store mutations;
- reset clears context;
- unknown keys are rejected;
- `@*` keys are rejected;
- context value validation delegates to `JsonLikeNormalizer`;
- context reason tokens are preserved after json-like exception mapping;
- nested paths are preserved from baseline json-like failures;
- `ContextStorePolicy` validates values only and does not normalize stored context values as a side effect;
- floats, `NaN`, `INF`, and `-INF` are rejected;
- objects are rejected;
- resources are rejected;
- non-string map keys are rejected;
- root list/map container depth starts at `1`;
- map and list nesting use the same depth semantics;
- container depth `8` is accepted;
- container depth `9` is rejected deterministically;
- map values and list items consume the same node budget;
- nested scalar values consume node budget;
- node count `256` is accepted;
- node count `257` is rejected deterministically;
- string values and nested map keys use byte-length limits;
- string byte length `4096` is accepted;
- string byte length `4097` is rejected deterministically;
- resource limits are checked before recursive descent;
- self-referential arrays are rejected by the depth budget;
- direct `ContextBag` construction cannot bypass resource limits;
- error messages do not expose raw values;
- context invalid-key diagnostics expose only stable reason tokens and safe key segments;
- unsafe rejected context keys are represented by `<key>`;
- context write-forbidden diagnostics expose only stable reason tokens and safe path segments;
- unsafe context write paths are represented by `<path>`;
- unsafe map keys inside value paths are represented by `[<key>]`;
- rejected raw values, unsafe raw keys, unsafe raw paths, object dumps, raw SQL, credentials, tokens, cookies, authorization values, session ids, absolute local paths, and environment-specific bytes do not appear in context exception messages;
- ContextStore is tagged with `kernel.stateful`;
- ContextStore is tagged with the effective Foundation reset discovery tag;
- correlation id format is stable;
- `CorrelationIdGenerator` delegates to `UlidGenerator`.

## Acceptance scenario

When a long-running runtime processes two units of work in the same process:

1. the first unit of work begins;
2. Kernel owner code sets `correlation_id`, `uow_id`, and `uow_type` through `ContextWriterInterface`;
3. optional runtime owners mutate only their declared safe context keys through `ContextWriterInterface`;
4. runtime context readers access approved keys through `ContextAccessorInterface`; HTTP owner-local request identity verification and Problem Details response-format consumption follow the single store rule;
5. the first unit of work finishes;
6. reset orchestration discovers `ContextStore` through the effective Foundation reset tag;
7. `ContextStore::reset()` clears all context;
8. the second unit of work begins;
9. the second unit of work observes no stale context from the first unit of work;
10. Kernel owner code sets fresh base keys for the second unit of work.

## Non-goals

This SSoT does not define:

- concrete Kernel runtime lifecycle implementation;
- concrete HTTP middleware implementation details;
- middleware-to-key FQCN matrix;
- HTTP correlation header extraction;
- HTTP correlation header injection;
- transport-specific propagation policy;
- platform logging implementation;
- platform tracing implementation;
- platform metrics implementation;
- platform error mapping;
- generated artifacts;
- config roots;
- config keys;
- reusable baseline json-like runtime value model;
- recursive deterministic json-like normalizer implementation;
- json-like reason token ownership;
- transport/request payload semantics;
- UoW root map policy;
- unsafe metadata key denylist policy;
- feature toggles;
- application-template defaults;
- business context models;
- user profile models;
- session storage;
- auth identity storage;
- tenancy implementation.

## Cross-references

- [SSoT Index](./INDEX.md)
- [Context Keys SSoT](./context-keys.md)
- [Config and env SSoT](./config-and-env.md)
- [Json-like Runtime Values SSoT](./json-like-runtime-values.md)
- [HTTP Middleware Catalog SSoT](./http-middleware-catalog.md)
- [HTTP Middleware Wiring SSoT](./http-middleware-wiring.md)
- [Problem Details SSoT](./problem-details.md) — restricted read-only response-format consumption.
- [Routing Artifact SSoT](./routing-artifact.md)
- [Context Lifecycle SSoT](./context-lifecycle.md)
- [Observability Naming, Metrics Catalog, and Labels Allowlist](./observability.md)
- [Observability and Errors SSoT](./observability-and-errors.md)
- [Tag Registry](./tags.md)
- [UoW and Reset Contracts SSoT](./uow-and-reset-contracts.md)
