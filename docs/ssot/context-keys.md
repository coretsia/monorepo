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

# Context Keys SSoT

```yaml
ssotVersion: 1
status: pre-stable
owner: core/foundation
```

## Scope

This document is the Single Source of Truth for Coretsia runtime context key names, meanings, writer categories, lifecycle notes, and safe-value policy.

This document governs the canonical key registry implemented by:

```text
packages/core/contracts/src/Context/ContextKeys.php
```

It complements:

```text
docs/ssot/context-store.md
docs/ssot/config-and-env.md
docs/ssot/observability.md
docs/ssot/observability-and-errors.md
docs/ssot/tags.md
docs/ssot/uow-and-reset-contracts.md
```

The detailed per-middleware mapping from middleware FQCN to written/read context keys is intentionally out of scope for this document.

That reference map is owned by:

```text
docs/ssot/middleware-context-keys-map.md
```

## Normative language

The words MUST, MUST NOT, SHOULD, SHOULD NOT, and MAY are normative.

## Goal

Runtime packages need one stable, format-neutral key vocabulary for reading and writing safe unit-of-work context.

The ContextKeys registry exists to prevent:

- ad hoc context key sprawl;
- accidental storage of secrets, raw transport data, or private customer data;
- duplicate names for the same runtime concept;
- unbounded or high-cardinality observability dimensions;
- drift between Foundation, Kernel, HTTP, logging, tracing, and future runtime packages.

## Ownership

The public context key identifier registry is owned by package:

```text
core/contracts
```

The implementation path is:

```text
packages/core/contracts/src/Context/ContextKeys.php
```

The canonical code-level registry is:

```text
Coretsia\Contracts\Context\ContextKeys
```

`ContextKeys` defines stable key identifiers only.

Importing `ContextKeys` or receiving `Coretsia\Contracts\Context\ContextWriterInterface` does not grant write ownership over context values. Explicitly authorized semantic writers MUST use the writer port and MUST set or remove only keys assigned to their owner boundary, with owner-approved safe values.

Context storage, safe-write validation, lifecycle writes, reset behavior, propagation, logging, tracing, and export policy remain owned by their respective runtime packages.

Any new key requires:

- this SSoT update;
- `ContextKeys` update;
- stable contract test update;
- redaction and lifecycle review.

## Context key rules

Context keys MUST be stable lowercase ASCII strings.

Context keys MUST use `snake_case`.

Context keys MUST NOT be empty.

Context keys MUST NOT contain whitespace.

Context keys MUST NOT contain transport-specific prefixes.

Context keys MUST NOT contain package-specific prefixes.

Context keys MUST NOT start with `@`.

The `@*` namespace is reserved for config directives according to:

```text
docs/ssot/config-and-env.md
```

Runtime context keys MUST never collide with config directive syntax.

## Context key allowlist rule

`ContextStorePolicy` MUST allow writes only for keys declared in:

```text
Coretsia\Contracts\Context\ContextKeys
```

Any attempt to write a key not declared in `ContextKeys` MUST fail deterministically.

This allowlist rule applies to writes only.

Read-only consumers MAY import `Coretsia\Contracts\Context\ContextKeys` to avoid raw string key drift.

Any attempt to write a key starting with `@` MUST fail deterministically.

Context key failure messages MUST be safe and MUST NOT contain raw context values, unsafe raw rejected keys, credentials, tokens, cookies, authorization values, session ids, raw SQL, absolute local paths, or environment-specific bytes.

Context key names exposed in diagnostics are safe structural identifiers, not permission to expose arbitrary raw user-controlled values.

Context invalid-key diagnostic safety is governed by:

```text
docs/ssot/context-store.md
```

## Diagnostic key and path safety

Context key diagnostics MUST use only stable structural diagnostics.

A rejected context key MAY remain visible only when it matches the conservative safe-key diagnostic policy defined by `docs/ssot/context-store.md`.

Unsafe rejected keys MUST be represented by the stable placeholder:

```text
<key>
```

Examples of safe diagnostic key segments:

```text
unknown_key
@foo
```

Examples of unsafe rejected keys that MUST NOT appear raw in diagnostics:

```text
authorization
cookie
session_id
token
raw_sql
https://example.test/path?token=secret
/home/user/project/.env
```

Context write-forbidden diagnostics are not raw key/value payload dumps.

When a context write failure identifies a nested value, the diagnostic path is a structural safe path-to-value segment, not a raw user-controlled key or value payload.

Unsafe map keys inside otherwise safe value paths MUST be represented by:

```text
[<key>]
```

If the complete path is unsafe, overlong, path-like, URL-like, SQL-like, token-like, credential-like, control-character-containing, or otherwise outside the conservative safe-path policy, diagnostics MUST use:

```text
<path>
```

Examples of safe structural diagnostic paths:

```text
correlation_id.safe.value
correlation_id.items[0].count
correlation_id.safe[<key>]
```

Detailed invalid-key and write-forbidden diagnostic policy is owned by:

```text
docs/ssot/context-store.md
```

## Writer categories

The canonical key registry MUST use high-level writer categories.

This document MAY identify a concrete runtime owner when necessary to define exclusive semantic ownership of a canonical context key.

Allowed writer categories are:

```text
kernel
http
routing
auth
tenancy
```

This document MUST NOT contain the per-middleware `FQCN -> ContextKeys written/read` matrix.

Concrete middleware ownership and slot taxonomy are governed by:

```text
docs/ssot/http-middleware-catalog.md
```

The middleware-to-context-key matrix is owned only by:

```text
docs/ssot/middleware-context-keys-map.md
```

## Safe value model

All values written under canonical context keys MUST obey `ContextStorePolicy`.

Passing `ContextStorePolicy` is necessary but not sufficient.

The package that owns a context write MUST also enforce the semantic value contract of the selected key.

Writers MUST NOT use a canonical key as a container for unrelated sensitive data merely because that data has an allowed json-like type.

Allowed values are JSON-safe deterministic values only:

- `null`
- `bool`
- `int`
- `string`
- list of allowed values
- map with string keys and allowed values

Forbidden values include:

- floats, including `NaN`, `INF`, and `-INF`
- objects
- closures
- resources
- non-string map keys
- raw transport objects
- service instances
- runtime wiring objects

Callable-ness is not a standalone ContextStore type rule.

Plain strings remain valid strings even if PHP could interpret some of them as callable names.

Example of a valid string value:

```text
strlen
```

## Forbidden data

ContextStore MUST NOT store secrets or sensitive payload material.

Forbidden data includes:

- tokens in any form;
- session ids;
- cookies;
- Authorization headers;
- raw request bodies;
- raw response bodies;
- raw headers;
- raw SQL;
- credentials;
- passwords;
- private keys;
- private customer data;
- direct user identifiers such as email, phone, full name, or external account identifiers.

A future owner MAY introduce explicitly safe identifiers only by updating this SSoT and the applicable contract tests.

## Request metadata policy

Request metadata keys are allowed only when the key is declared in `ContextKeys` and the value obeys `ContextStorePolicy`.

Potentially sensitive request metadata, such as `client_ip`, SHOULD be normalized or hashed by writers when feasible.

The presence of a request metadata key in this registry does not allow raw headers, raw cookies, request bodies, response bodies, authorization values, tokens, or session identifiers.

## Canonical active keys

The following keys are active in the canonical runtime context baseline.

Optional context keys are populated only when the responsible owner policy permits the write and its lifecycle conditions are satisfied.

| Constant               | Key                    | Meaning                                                                                | Writer category | Lifecycle                                                                                                        | Safe-value notes                                                                                                                                                                                         |
|------------------------|------------------------|----------------------------------------------------------------------------------------|-----------------|------------------------------------------------------------------------------------------------------------------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `CORRELATION_ID`       | `correlation_id`       | Safe opaque correlation id for joining runtime diagnostics within a unit of work.      | `kernel`        | Set at begin-UoW; cleared by `ContextStore::reset()`.                                                            | Non-empty uppercase ULID string. Safe for logs/tracing correlation. MUST NOT be used as a metric label under baseline observability policy.                                                              |
| `UOW_ID`               | `uow_id`               | Safe opaque unit-of-work id.                                                           | `kernel`        | Set at begin-UoW; cleared by `ContextStore::reset()`.                                                            | Non-empty safe id string. MUST NOT encode raw payload data or direct user identifiers.                                                                                                                   |
| `UOW_TYPE`             | `uow_type`             | Stable unit-of-work category.                                                          | `kernel`        | Set at begin-UoW; cleared by `ContextStore::reset()`.                                                            | Non-empty stable string such as `http`, `cli`, `worker`, `queue`, `scheduler`, or another owner-defined safe category.                                                                                   |
| `CLIENT_IP`            | `client_ip`            | Client network address metadata when an owner chooses to expose a safe representation. | `http`          | Written during HTTP request context preparation; cleared by `ContextStore::reset()`.                             | SHOULD be normalized or hashed when feasible. MUST NOT include headers or raw forwarding chains.                                                                                                         |
| `SCHEME`               | `scheme`               | Request scheme metadata.                                                               | `http`          | Written during HTTP request context preparation; cleared by `ContextStore::reset()`.                             | Stable lowercase value such as `http` or `https`.                                                                                                                                                        |
| `HOST`                 | `host`                 | Request host metadata when safe for runtime context.                                   | `http`          | Written during HTTP request context preparation; cleared by `ContextStore::reset()`.                             | MUST NOT include credentials, userinfo, headers, cookies, or raw authority payloads.                                                                                                                     |
| `PATH`                 | `path`                 | Request path metadata when an owner deliberately writes it for runtime context.        | `http`          | Written during HTTP request context preparation; cleared by `ContextStore::reset()`.                             | MUST NOT include query string. MUST NOT be exported to logs, spans, or metrics as raw path. Prefer `path_template` when available.                                                                       |
| `USER_AGENT`           | `user_agent`           | User-agent metadata when an owner deliberately writes it for runtime context.          | `http`          | Written during HTTP request context preparation; cleared by `ContextStore::reset()`.                             | MAY be high-cardinality and privacy-sensitive. Writers SHOULD prefer omission, normalization, hashing, or length-only diagnostics when feasible.                                                         |
| `REQUEST_ID`           | `request_id`           | Safe opaque HTTP request id distinct from correlation id and unit-of-work id.          | `http`          | Optional; set after successful Kernel begin-UoW and before PSR-15 execution; cleared by `ContextStore::reset()`. | Safe opaque id only. Generated locally or accepted from an explicitly trusted ingress boundary. MUST NOT encode credentials, tokens, cookies, session ids, direct user identifiers, or raw payload data. |
| `PATH_TEMPLATE`        | `path_template`        | Stable declared route template suitable for low-cardinality diagnostics.               | `routing`       | Removed at match start; set only on successful match; absent on non-match; cleared by `ContextStore::reset()`.   | Complete validated declared template, never concrete user-controlled parameters. MUST NOT be used as a metric label.                                                                                     |
| `HTTP_RESPONSE_FORMAT` | `http_response_format` | Preferred response format selected by HTTP content negotiation.                        | `http`          | Optional; set during HTTP UnitOfWork before application routing; cleared by `ContextStore::reset()`.             | Exact lowercase `json` or `html` only. MUST NOT contain raw Accept or query values, or arbitrary format categories.                                                                                      |

## Reserved future keys

The following keys are reserved for future owner integration.

They are part of the canonical registry to prevent name drift, but their concrete writers MAY be absent until the responsible owner package implements them.

| Constant    | Key         | Meaning                                                                         | Future writer category | Lifecycle                                                     | Safe-value notes                                                                                                                    |
|-------------|-------------|---------------------------------------------------------------------------------|------------------------|---------------------------------------------------------------|-------------------------------------------------------------------------------------------------------------------------------------|
| `ACTOR_ID`  | `actor_id`  | Safe actor id when auth introduces an explicitly non-PII actor identifier.      | `auth`                 | Future auth lifecycle; cleared by `ContextStore::reset()`.    | MUST be an opaque safe id. MUST NOT be email, phone, full name, username, external account id, token, or session id.                |
| `TENANT_ID` | `tenant_id` | Safe tenant id when tenancy introduces an explicitly non-PII tenant identifier. | `tenancy`              | Future tenancy lifecycle; cleared by `ContextStore::reset()`. | MUST be an opaque safe id. MUST NOT expose customer name, domain, billing id, external account id, token, or private customer data. |

## Observability policy

Context keys MAY be read by logging and tracing owner packages through:

```text
Coretsia\Contracts\Context\ContextAccessorInterface
```

Any export to logs, spans, metrics, error descriptors, profiling, or health output remains governed by:

```text
docs/ssot/observability.md
docs/ssot/observability-and-errors.md
```

The presence of a key in ContextStore does not make that key valid as a metric label.

The baseline observability policy forbids metric label keys such as:

```text
correlation_id
request_id
tenant_id
user_id
path
path_template
```

`correlation_id` is safe for correlation use and MAY be logged or used for tracing correlation according to owner policy, but it MUST NOT be emitted as a metric label under the baseline policy.

Safe correlation or request identifiers MUST NOT be copied into `ErrorDescriptor.extensions`.

For error handling, `correlation_id` is represented through `ErrorHandlingContext.correlationId` when an error-handling context is available.

`request_id` remains runtime/HTTP context and MAY be consumed by an owner-approved adapter through `ContextAccessorInterface`; it is not canonical normalized error metadata.

It MUST NOT be added to existing HTTP request metrics, access-log context, or request span attributes.

The HTTP owner-local read-back of `REQUEST_ID` for final-response identity verification MUST use `ContextAccessorInterface` and is governed by `docs/ssot/context-store.md`.

The `http_response_format` context key MUST NOT be used as a metric label key. Its selected value MUST NOT be added to HTTP request-level metric labels, span attributes, or access-log fields. Independent negotiation decision observations use only the bounded outcomes and metric-specific labels defined by `docs/ssot/observability.md`.

The `platform/problem-details` counter `http.error_render_total` records the actual successfully constructed ordinary error representation using the bounded `outcome` values `json` or `html`. This outcome represents completed rendering, not an export of the response-format context value.

The response-format context value MUST NOT be exported as an independent diagnostic field or metric dimension. Ordinary status-only and fixed emergency responses MUST NOT produce an error-render counter increment.

Raw `path`, raw query, headers, cookies, Authorization values, tokens, session ids, and payloads MUST NOT be exported even if a future owner accidentally attempts to write them.

Diagnostic paths are structural safe paths, not raw user-controlled key/value payloads.

When path-like observability data is needed, owners SHOULD use:

```text
path_template
hash(value)
len(value)
```

Context diagnostic placeholders such as `<key>`, `<path>`, and `[<key>]` are defined by `docs/ssot/context-store.md`.

## Reset lifecycle

All context values are unit-of-work-local unless a future SSoT explicitly states otherwise.

`ContextStore` MUST implement:

```text
Coretsia\Contracts\Runtime\ResetInterface
```

`ContextStore::reset()` MUST clear stored context deterministically.

`ContextStore` MUST be tagged with the effective Foundation reset discovery tag:

```text
foundation.reset.tag
```

The reserved default effective reset tag is:

```text
kernel.reset
```

The canonical code-level identifier for this Coretsia-reserved DI tag is:

```text
Coretsia\Foundation\Tag\ReservedTags::KERNEL_RESET
```

`ContextStore` MUST also be tagged as:

```text
kernel.stateful
```

The canonical code-level identifier for this Coretsia-reserved DI tag is:

```text
Coretsia\Foundation\Tag\ReservedTags::KERNEL_STATEFUL
```

## Kernel lifecycle note

Kernel runtime owns base context key writes at begin-UoW.

Kernel runtime MUST set its base keys through `ContextWriterInterface`:

```text
correlation_id
uow_id
uow_type
```

Kernel runtime MUST trigger Foundation reset orchestration exactly once for each UnitOfWork that crosses the reset-responsibility boundary, following eligible after-UoW lifecycle handling.

Reset eligibility, runtime-boundary release, and failure precedence remain governed by `docs/ssot/uow-outcome-policy.md`.

This document defines the key vocabulary and lifecycle policy only.

## HTTP lifecycle note

HTTP context writers are owned by the responsible HTTP runtime packages.

HTTP writers MAY write only safe keys declared in this registry, accepted by `ContextStorePolicy`, and assigned to their explicit owner boundary through `ContextWriterInterface`.

`Coretsia\Platform\Http\RequestId\RequestIdPolicy` is the only authorized HTTP runtime writer of `ContextKeys::REQUEST_ID`.

When enabled, the policy MUST select and write the request identifier after successful Kernel begin-UoW and before the entire PSR-15 pipeline executes.

When disabled, the policy MUST NOT read or write `ContextKeys::REQUEST_ID`.

The selected request identifier MUST NOT be modified, replaced, or removed by subsequent middleware, terminal handlers, or lifecycle hooks.

Successful canonical Foundation reset MUST clear `request_id` together with all other unit-of-work-local context keys after eligible after-UoW lifecycle handling.

An upstream request identifier MAY be accepted only when upstream acceptance is explicitly enabled and an explicitly trusted ingress boundary supplies owner-approved safe opaque identifiers.

The trusted ingress boundary MUST remove arbitrary client-supplied request-id headers or replace them with owner-approved safe opaque identifiers.

Header presence and identifier syntax MUST NOT be treated as evidence of upstream trust.

Rejected upstream identifiers MUST NOT be stored in context or exported to diagnostics.

The owner-specific HTTP request-id policy is governed by:

```text
docs/ssot/http-middleware-wiring.md
```

The sole authorized semantic writer of `ContextKeys::HTTP_RESPONSE_FORMAT` is `Coretsia\Platform\Http\Middleware\ContentNegotiationMiddleware`, owned by `platform/http`.

When enabled negotiation is reached and selection succeeds, the middleware MUST publish exactly one `json` or `html` value through `ContextWriterInterface::set()` inside the active HTTP UnitOfWork and before downstream execution, including application routing when invoked.

Publication is independent of optional HTTP context enrichment. Disabled participation, earlier short-circuiting, and canonical strict rejection MUST NOT publish a format.

The selected format is a preferred response-format category, not an actual response representation.

`Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector`, owned by `platform/problem-details`, is an authorized read-only consumer of `ContextKeys::HTTP_RESPONSE_FORMAT`.

The selector MUST use only:

```php
ContextAccessorInterface::get(ContextKeys::HTTP_RESPONSE_FORMAT)
```

This read is permitted only when both ordinary Problem Details renderers are enabled and an error representation must be selected.

Only exact string values `json` and `html` are admitted as canonical preferences. Missing, unexpected, or inaccessible values are handled according to the Problem Details renderer selection policy.

The selector MUST NOT read this key in single-renderer or status-only modes. It MUST NOT read unrelated context keys, mutate or remove context values, consume snapshots, clear or reset context, or retain the selected value across requests.

This read authority does not change HTTP ownership of the key, its sole semantic writer, or UnitOfWork-local reset requirements.

Raw Accept values, raw query values, and arbitrary format categories MUST NOT be stored under this key.

Successful canonical Foundation reset MUST clear `http_response_format` together with all other unit-of-work-local context keys after eligible after-UoW lifecycle handling.

The owner-specific negotiation policy is governed by:

```text
docs/ssot/http-middleware-wiring.md
```

The owner-specific Problem Details renderer selection policy is governed by:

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

The canonical middleware catalog reference is:

```text
docs/ssot/http-middleware-catalog.md
```

The detailed middleware-to-key map is governed by:

```text
docs/ssot/middleware-context-keys-map.md
```

## Routing lifecycle note

`Coretsia\Platform\Routing\Runtime\CompiledRouter` is the sole authorized runtime writer of `ContextKeys::PATH_TEMPLATE` (`path_template`). It MUST remove the previous value through `ContextWriterInterface::remove()` at the start of every matching operation, before input validation or route evaluation.

On a successful match, it MUST set the complete validated declared template through `ContextWriterInterface::set()` before routing completion observability. On a non-match, the key MUST remain absent. Unexpected matching or context mutation failures propagate; they do not constitute completed matches.

Routing MUST NOT read context, mutate unrelated owner keys, or store raw paths, hosts, parameters, or handler identifiers. The template MUST NOT become a metric label. Routing does not start, finish, or reset a UnitOfWork. Successful canonical Foundation reset clears `PATH_TEMPLATE` together with all other unit-of-work-local keys. Matching and observability policy is governed by `docs/ssot/routing-artifact.md` and `docs/ssot/observability.md`.

## Stability contract

The canonical key list is contract-tested in `core/contracts`.

The following changes require an explicit SSoT update and applicable contract-test evidence:

- adding a key;
- removing a key;
- renaming a key;
- changing a key meaning;
- changing a writer category;
- changing a lifecycle rule;
- changing safe-value notes;
- moving a reserved future key into active owner usage.

Moving an already declared key into active owner usage does not change the canonical key registry when its constant name, key value, registry membership, and ordering remain unchanged.

Such a change MUST preserve the existing stable key-list contract test expectations. The responsible owner MUST provide test evidence for the implemented key lifecycle and safe-value semantics.

The stable contract test is:

```text
packages/core/contracts/tests/Contract/ContextKeysAreStableContractTest.php
```

## Non-goals

This SSoT does not define:

- `ContextStore` implementation details;
- `ContextBag` implementation details;
- concrete HTTP middleware implementation details;
- middleware-to-key FQCN matrix;
- HTTP correlation header extraction;
- HTTP correlation header injection;
- transport-specific propagation policy;
- logging backend behavior;
- tracing backend behavior;
- metrics backend behavior;
- error mapper behavior;
- generated artifacts;
- config roots;
- config keys;
- feature toggles.

## Cross-references

- [SSoT Index](./INDEX.md)
- [Context Store SSoT](./context-store.md) — context invalid-key diagnostic safety, write-forbidden safe path diagnostics, and `<key>` / `<path>` / `[<key>]` placeholders.
- [Config and env SSoT](./config-and-env.md)
- [HTTP Middleware Catalog SSoT](./http-middleware-catalog.md)
- [HTTP Middleware Wiring SSoT](./http-middleware-wiring.md)
- [Problem Details SSoT](./problem-details.md) — authorized read-only response-format consumption and error representation selection.
- [Routing Artifact SSoT](./routing-artifact.md)
- [Observability Naming, Metrics Catalog, and Labels Allowlist](./observability.md)
- [Observability and Errors SSoT](./observability-and-errors.md)
- [Tag Registry](./tags.md)
- [UoW and Reset Contracts SSoT](./uow-and-reset-contracts.md)
