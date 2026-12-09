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

# Routing and HttpApp Contracts SSoT

```yaml
ssotVersion: 1
status: pre-stable
owner: core/contracts
```

## Scope

This document is the Single Source of Truth for Coretsia routing contracts, route descriptor shape policy, route match shape policy, route provider semantics, router matching semantics, HttpApp invocation ports, runtime ownership boundaries, and no-PSR-7 dependency rules.

This document governs the contracts under:

```text
packages/core/contracts/src/Routing/
packages/core/contracts/src/HttpApp/
```

It complements:

```text
docs/ssot/tags.md
docs/ssot/observability.md
docs/ssot/dto-policy.md
docs/ssot/artifacts.md
docs/ssot/routing-artifact.md
docs/ssot/context-keys.md
```

## Normative language

The words MUST, MUST NOT, SHOULD, SHOULD NOT, and MAY are normative.

## Goal

Routing and HttpApp runtime packages must be implementable without changing `core/contracts` and without making `core/contracts` depend on HTTP transport abstractions.

The routing and HttpApp contracts define only:

- format-neutral route descriptors;
- format-neutral route match descriptors;
- route provider ports;
- router matching and allowed-method enumeration ports;
- routing artifact readiness ports;
- action invocation ports;
- argument resolution ports;
- deterministic and safe boundary rules.

The contracts package MUST NOT implement routing runtime behavior, HTTP middleware, controller dispatch, filesystem route discovery, route compilation, route artifact generation, DI registration, or transport rendering.

## Contract boundary

Routing and HttpApp contracts are format-neutral.

They MUST NOT require:

- PSR-7 request objects;
- PSR-7 response objects;
- `platform/http` request objects;
- `platform/http` response objects;
- concrete middleware objects;
- concrete router implementations;
- concrete controller implementations;
- service container implementations;
- platform package classes;
- integration package classes;
- vendor SDKs;
- generated route artifacts.

The contracts package defines stable ports and descriptor shapes only.

Runtime owner packages own concrete behavior. `platform/routing` implements source compilation, artifact production, readiness, matching, and allowed-method enumeration under `docs/ssot/routing-artifact.md`.

`platform/http-app` owns concrete HTTP application dispatch, including matching integration, request-local routing handoff, route-specific middleware selection, action argument resolution, invocation, and response adaptation under `docs/ssot/http-app-dispatch.md`.

These runtime responsibilities MUST NOT introduce transport objects or concrete runtime dependencies into `core/contracts`.

## Contract package dependency policy

Routing and HttpApp contracts MUST remain dependency-light.

They MUST NOT depend on:

- `platform/*`
- `integrations/*`
- `Psr\Http\Message\*`
- `platform/http` runtime package
- `platform/cli` runtime package
- concrete router implementations
- concrete middleware implementations
- concrete controller implementations
- concrete service container implementations
- vendor-specific runtime clients
- generated architecture artifacts
- `devtools/*` packages
- repository tooling under `tools/**`

Runtime packages MAY depend on `core/contracts`.

`core/contracts` MUST NOT depend back on runtime packages.

Allowed direction:

```text
platform/routing → core/contracts
platform/http-app → core/contracts
platform/http → core/contracts
platform/cli → core/contracts
```

Forbidden direction:

```text
core/contracts → platform/routing
core/contracts → platform/http-app
core/contracts → platform/http
core/contracts → platform/cli
```

## DTO terminology boundary

This document uses the terms `descriptor`, `shape`, `result`, and `model` according to:

```text
docs/ssot/dto-policy.md
```

`RouteDefinition` and `RouteMatch` are contracts routing shapes/descriptors.

They are not DTO-marker classes by default.

DTO gates apply only to classes explicitly marked with:

```php
#[Coretsia\Dto\Attribute\Dto]
```

Routing descriptors MUST NOT be treated as DTOs merely because they have constructor arguments, fields, accessors, or exported array shapes.

`RouteDefinition`, `RouteMatch`, and related routing shapes are governed by this SSoT and contracts shape tests, not DTO gates. DTO policy applies only through explicit marker opt-in.

## Json-like value model

Any json-like payload exposed by routing or HttpApp contracts MUST contain only:

- `null`
- `bool`
- `int`
- `string`
- list of allowed values
- map with string keys and allowed values

Floating-point values are forbidden.

The following values MUST NOT appear in exported json-like routing or HttpApp contract shapes:

- floats
- `NaN`
- `INF`
- `-INF`
- PHP objects
- closures
- resources
- streams
- filesystem handles
- service instances
- runtime wiring objects
- executable validators
- request objects
- response objects
- middleware objects
- router implementation objects
- service container objects
- vendor SDK objects

If a future owner needs decimal values, they MUST be represented as strings with a documented format.

## Json-like determinism

Lists preserve order.

Maps MUST be ordered deterministically by string key using byte-order `strcmp`.

Map ordering MUST be locale-independent.

Implementations that expose json-like maps SHOULD normalize map ordering recursively before export, serialization, rendering, diagnostics, route compilation, or artifact generation.

An empty array is context-dependent:

- if the contract location requires a list, `[]` is treated as an empty list;
- if the contract location requires a map, `[]` is treated as an empty map at the semantic boundary;
- serialized PHP array representations may not preserve empty list vs empty map distinction.

Contracts MUST document the expected context for any ambiguous empty array field.

## Security and redaction

Routing and HttpApp contracts MUST NOT require storing secrets.

Routing descriptors, route matches, invocation inputs, resolver metadata, diagnostics, logs, spans, and metrics MUST NOT expose:

- raw headers;
- raw cookies;
- raw authorization data;
- raw auth identifiers;
- raw session identifiers;
- raw tokens;
- raw request bodies;
- raw response bodies;
- raw payloads;
- raw SQL;
- credentials;
- passwords;
- private keys;
- private customer data;
- absolute local paths;
- environment-specific bytes.

Safe diagnostics MAY use:

```text
hash(value)
len(value)
```

Safe derivations MUST NOT expose raw values or allow reconstruction of sensitive values.

## Raw path and route template boundary

The raw request path is transport input.

A router implementation MAY receive a raw path as an ephemeral scalar input for matching.

The raw request path MUST NOT be stored in `RouteDefinition`.

The raw request path MUST NOT be stored in `RouteMatch`.

The raw request path MUST NOT be used as a metric label, span name fragment, log field, route identity, route artifact identity, or deterministic route metadata field.

The route template is the canonical safe routing metadata.

Examples of route templates:

```text
/users/{id}
/articles/{slug}
/catalog
```

Examples of raw paths:

```text
/users/123
/articles/example-post
/catalog
```

Route template values MAY be used for:

- matching diagnostics;
- debugging;
- safe route match metadata;
- span context, subject to observability redaction rules;
- runtime routing context.

Route template values MUST NOT become metric labels unless:

```text
docs/ssot/observability.md
```

explicitly extends the metric label allowlist.

## Canonical routing context key

The canonical public key is `Coretsia\Contracts\Context\ContextKeys::PATH_TEMPLATE` (`path_template`).

`platform/routing` owns semantic mutation of this key through `Coretsia\Contracts\Context\ContextWriterInterface`: remove the previous value at the start of matching and set the complete declared template only on success, before completion observability.

Contracts owns the key vocabulary and context ports only. Foundation owns context storage and structural validation; Kernel owns UnitOfWork lifecycle and reset orchestration. See `docs/ssot/context-keys.md` and `docs/ssot/routing-artifact.md`.

## RouteDefinition

`RouteDefinition` is the canonical contracts descriptor for a declared route.

It describes route metadata consumed by `platform/routing` during source compilation and artifact-backed matching.

It MUST be format-neutral.

It MUST NOT contain:

- request objects;
- response objects;
- PSR-7 objects;
- middleware objects;
- controller objects;
- service instances;
- container references;
- runtime closures;
- raw headers;
- raw cookies;
- raw request bodies;
- raw response bodies;
- raw payloads;
- raw SQL;
- credentials;
- tokens;
- absolute local paths.

### RouteDefinition logical fields

The canonical `RouteDefinition` logical field set is:

```text
schemaVersion
name
methods
pathTemplate
handler
requirements
defaults
metadata
```

Field meanings:

| field           | meaning                                                                                                            |
|-----------------|--------------------------------------------------------------------------------------------------------------------|
| `schemaVersion` | Stable route definition schema version.                                                                            |
| `name`          | Stable route name / route identity within the provider output.                                                     |
| `methods`       | Deterministic list of safe method tokens accepted by the route.                                                    |
| `pathTemplate`  | Safe route template, not a raw request path.                                                                       |
| `handler`       | Opaque logical handler identifier. In HttpApp it is the exact service id of an explicitly admitted action service. |
| `requirements`  | Safe string-keyed map of placeholder constraints or matching requirements.                                         |
| `defaults`      | Json-like map of safe default route values.                                                                        |
| `metadata`      | Json-like map of safe deterministic non-transport route metadata.                                                  |

No field may expose transport objects or runtime service objects.

### RouteDefinition field rules

`schemaVersion` MUST be a positive integer.

The initial canonical `RouteDefinition` schema version is:

```text
1
```

`name` MUST be a non-empty safe single-line string and MUST NOT contain whitespace.

`methods` MUST be a deterministic list of non-empty safe method tokens.

`methods` MUST be normalized to uppercase.

`methods` MUST be unique.

`methods` MUST be sorted ascending using byte-order `strcmp`.

`pathTemplate` MUST be a non-empty safe single-line string.

`pathTemplate` MUST start with `/`.

`pathTemplate` MUST NOT contain whitespace.

`handler` MUST be a non-empty safe single-line string and MUST NOT contain whitespace.

`requirements` MUST be a map with string keys and string values.

`defaults` MUST be a json-like map.

`metadata` MUST be a json-like map.

`defaults` and `metadata` MUST follow the json-like value model in this document.

`requirements`, `defaults`, and `metadata` maps MUST use deterministic key ordering by byte-order `strcmp`.

List-valued metadata members MUST preserve their declared element order.

`RouteDefinition::metadata()` is the existing format-neutral declaration surface for consumer-owned route policies, including ordered route-specific middleware selections.

For HttpApp, the consumer-owned metadata member is `http_app_middleware`. Its value is an ordered list of middleware service identifiers interpreted by `platform/http-app` according to `docs/ssot/http-app-dispatch.md`.

The contracts descriptor MUST NOT resolve middleware identifiers, admit middleware instances, interpret HTTP-specific execution policy, or introduce a separate middleware field or constructor argument. The existing constructor, logical field set, and exported representation remain authoritative.

Route identity/token fields MUST be validated exactly as supplied unless this SSoT explicitly defines a canonical transformation.

Constructors MUST NOT trim leading or trailing whitespace from `name`, `pathTemplate`, `handler`, route method tokens, requirement keys, or parameter keys before validation.

Route method tokens MAY be normalized to uppercase after the original token has passed empty, safe single-line, and no-whitespace validation.

### RouteDefinition identity

The route name is the stable route identity at the contracts boundary.

Provider outputs MUST NOT contain duplicate route names.

`platform/routing` MUST reject duplicate route names across the complete target-local route table during compilation and artifact validation.

The route name MUST NOT contain raw path values, raw query values, credentials, tokens, user identifiers, private customer data, or environment-specific bytes.

### RouteDefinition exported order

When exported as a PHP array shape, `RouteDefinition` SHOULD use deterministic top-level key ordering by byte-order `strcmp`:

```text
defaults
handler
metadata
methods
name
pathTemplate
requirements
schemaVersion
```

Contract tests cement this order as part of the descriptor shape contract.

## RouteMatch

`RouteMatch` is the canonical contracts descriptor for a successful route match.

It represents the safe normalized result of matching, not the raw request.

It MUST be format-neutral.

It MUST NOT contain:

- request objects;
- response objects;
- PSR-7 objects;
- middleware objects;
- controller objects;
- service instances;
- container references;
- runtime closures;
- raw headers;
- raw cookies;
- raw request bodies;
- raw response bodies;
- raw payloads;
- raw SQL;
- credentials;
- tokens;
- absolute local paths.

### RouteMatch logical fields

The canonical `RouteMatch` logical field set is:

```text
schemaVersion
name
pathTemplate
handler
parameters
metadata
```

Field meanings:

| field           | meaning                                                                                                            |
|-----------------|--------------------------------------------------------------------------------------------------------------------|
| `schemaVersion` | Stable route match schema version.                                                                                 |
| `name`          | Stable matched route name.                                                                                         |
| `pathTemplate`  | Safe route template for the matched route.                                                                         |
| `handler`       | Opaque logical handler identifier. In HttpApp it is the exact service id of an explicitly admitted action service. |
| `parameters`    | Deterministic string map of matched route parameters needed for invocation.                                        |
| `metadata`      | Json-like map of safe deterministic route match metadata.                                                          |

### RouteMatch field rules

`schemaVersion` MUST be a positive integer.

The initial canonical `RouteMatch` schema version is:

```text
1
```

`name` MUST be a non-empty safe single-line string and MUST NOT contain whitespace.

`pathTemplate` MUST be a non-empty safe single-line string.

`pathTemplate` MUST start with `/`.

`pathTemplate` MUST NOT contain whitespace.

`handler` MUST be a non-empty safe single-line string and MUST NOT contain whitespace.

`parameters` MUST be a string-keyed map of string values.

`parameters` keys MUST be non-empty safe single-line strings and MUST NOT contain whitespace.

`parameters` values MUST be non-empty safe strings.

`metadata` MUST be a json-like map.

`metadata` MUST follow the json-like value model in this document.

`parameters` and `metadata` maps MUST use deterministic key ordering by byte-order `strcmp`.

`RouteMatch::metadata()` carries the safe metadata of the matched route, preserving the declared element order of list-valued members.

Consumer-owned metadata, including `http_app_middleware`, remains format-neutral throughout the matching boundary. Runtime consumers interpret its semantics outside `core/contracts`.

`RouteMatch` MUST NOT contain resolved middleware instances, a request-local execution pipeline, a transport request, or a dispatch continuation. The existing constructor, logical field set, and exported representation remain authoritative.

Route parameters MAY originate from user-controlled path segments.

Therefore, route parameters MUST NOT be treated as observability-safe by default.

Route parameters MUST NOT be copied wholesale into logs, spans, metrics, diagnostics, errors, or generated artifacts.

Safe diagnostics for route parameters MAY use only safe derivations such as:

```text
hash(value)
len(value)
```

Route identity/token fields MUST be validated exactly as supplied unless this SSoT explicitly defines a canonical transformation.

Constructors MUST NOT trim leading or trailing whitespace from `name`, `pathTemplate`, `handler`, parameter keys, or parameter values before validation.

### RouteMatch exported order

When exported as a PHP array shape, `RouteMatch` SHOULD use deterministic top-level key ordering by byte-order `strcmp`:

```text
handler
metadata
name
parameters
pathTemplate
schemaVersion
```

Contract tests cement this order as part of the descriptor shape contract.

## RouteProviderInterface

`RouteProviderInterface` is the contracts port for providing route definitions.

It is the source of `RouteDefinition` objects for explicit target-local source compilation.

The canonical interface shape is:

```text
id(): string
routes(): array
```

`id()` returns the stable provider id.

The provider id MAY be:

- an application id;
- a module id;
- a package id;
- another owner-defined stable source identifier.

The provider id MUST be a non-empty safe single-line string.

The provider id MUST NOT contain:

- raw paths;
- raw request data;
- raw query values;
- credentials;
- tokens;
- private customer data;
- environment-specific bytes.

`routes()` returns declared route definitions.

The returned value MUST be a list of `RouteDefinition` objects.

The route provider port MUST NOT prescribe:

- filesystem route discovery;
- PHP attribute scanning;
- controller scanning;
- Composer metadata scanning;
- runtime module scanning;
- generated artifact loading;
- DI container integration;
- HTTP middleware wiring;
- CLI command behavior.

Concrete providers MAY use owner-specific source declaration helpers, including grouping, internally. All helpers MUST produce ordinary named `RouteDefinition` instances before crossing the contracts boundary.

The returned list MUST be flat. Group objects, DI objects, transport objects, generated route artifacts, and concrete runtime implementation objects MUST NOT cross this boundary. No group-specific contract or additional descriptor field is introduced.

The dependency restrictions apply to the contracts package and interface boundary, not to owner-specific declaration helpers used internally by concrete providers. Providing declarations MUST NOT require filesystem or attribute scanning, transport objects, service container objects, or generated artifacts. Grouping and admission semantics are owned by `docs/ssot/routing-artifact.md`.

The contracts package MUST NOT implement a concrete route provider.

### Route provider output ordering

Any provider output containing multiple route definitions MUST be deterministic. Provider-emitted order defines the declared matching precedence within the provider and MUST be preserved. Provider outputs MUST NOT contain duplicate route names.

Multi-provider aggregation is runtime-owned. `platform/routing` MUST enumerate providers exclusively through `TagRegistry::all(ReservedTags::ROUTING_ROUTE_PROVIDER)` with empty tag metadata, following `docs/ssot/tags.md`.

The effective order is tag priority descending, then service id ascending using byte-order `strcmp`, then the exact route order emitted by each provider. Routing MUST NOT re-sort or re-deduplicate the TagRegistry output, globally sort routes by name, or reorder them by specificity.

## RouterInterface

`RouterInterface` is the contracts port for matching scalar routing input to a `RouteMatch` and enumerating the declared methods of admitted routes matching a concrete path.

It MUST remain format-neutral.

The canonical interface shape is:

```text
match(string $method, string $path, ?string $host = null): ?RouteMatch
allowedMethods(string $path, ?string $host = null): array
```

The return type of `allowedMethods()` is:

```text
list<non-empty-string>
```

`method` is scalar matching input.

`path` is raw matching input and MUST remain ephemeral.

`host` is optional scalar routing input and MUST remain ephemeral. Host-based routing is not supported by the canonical Routing implementation.

`RouterInterface` MUST NOT require:

- PSR-7 request objects;
- PSR-7 response objects;
- `platform/http` request objects;
- `platform/http` response objects;
- concrete middleware objects;
- concrete route collection objects;
- concrete route compiler objects.

A router implementation MAY accept scalar matching input such as method, path, and optional host according to its PHP interface shape.

Raw matching input is ephemeral.

Raw matching input MUST NOT be stored in `RouteMatch`.

Raw matching input MUST NOT be emitted through diagnostics, logs, spans, metrics, or errors unless converted to a safe derivation.

The normalized successful output is `RouteMatch`.

No-match behavior is represented by `null`.

Runtime owner packages MAY wrap no-match behavior into owner-defined exceptions or error handling outside the contracts boundary.

### Runtime matching policy

`platform/routing` owns the supported method and template grammar, requirement languages, conflict detection, reserved-domain protection, and artifact-backed matching, as defined by `docs/ssot/routing-artifact.md`. These admission rules are additional to the format-neutral descriptor invariants and do not change their shapes.

- Equivalent matching domains with intersecting method sets MUST be rejected. Placeholder names do not distinguish equivalent domains. Distinct overlapping domains use first-match-wins in canonical stored order.
- Matching MUST consume canonical encoded URI paths without decoding or alias normalization, and use exact canonical method values. Invalid, reserved, unsupported, and unmatched input returns `null`. Host is not used for matching.
- The runtime router MUST consume only the validated immutable route table. It MUST NOT resolve providers, interpret source groups, read artifacts per match, compile routes, or resolve or invoke handlers.

### Allowed-method enumeration policy

`RouterInterface::allowedMethods()` MUST return the unique declared methods of all admitted routes whose complete matching domains accept the supplied concrete path, including placeholder requirements.

- Enumeration MUST use the same canonical encoded-path admission and reserved-path exclusion policy as ordinary matching.
- Invalid, non-canonical, reserved, and unmatched paths MUST produce an empty list.
- Every matching route domain MUST contribute its declared methods. Enumeration MUST NOT stop at the first matching route or apply first-match-wins precedence to the method set.
- The resulting methods MUST be unique and sorted ascending using byte-order `strcmp`.
- Method names MUST retain their exact canonical declared values.
- No implicit HEAD method for GET, automatic OPTIONS method, or other undeclared method may be added.
- The optional host argument MUST remain ephemeral and MUST NOT participate in host-based matching.
- Enumeration MUST NOT perform another observed `match()` operation, mutate routing context, or emit additional routing observations.
- Enumeration MUST NOT resolve handlers, select or execute middleware, classify an HTTP response, construct an `Allow` header, or produce an HTTP response.

The runtime enumeration implementation remains owned by `platform/routing` under `docs/ssot/routing-artifact.md`. Application 404/405 classification and HTTP adaptation remain outside the contracts boundary.

## RoutingArtifactReadinessInterface

`RoutingArtifactReadinessInterface` is the transport-neutral port for owner-artifact readiness.

The canonical interface shape is:

```text
assertReady(): void
```

Normal completion indicates readiness for runtime consumption. Failures are reported through implementation-owned exceptions.

The port MUST NOT expose artifact paths, payloads, filesystem operations, concrete Routing services, or router operations. It MUST NOT extend or change `RouterInterface`.

`platform/routing` owns artifact selection and validation. Its readiness implementation and router consume the same shared validated immutable route table. When Routing is enabled in the effective HTTP target, the HTTP-owned entrypoint guard MUST resolve and assert readiness before HTTP runtime construction, after the module, driver, and PSR-17 factory checks. Missing or invalid readiness bindings and artifact validation failures MUST prevent HTTP startup. When Routing is not enabled, the guard MUST NOT resolve the readiness port or require the route artifact. This is runtime policy, not a dependency of `core/contracts`.

## HttpApp boundary

HttpApp contracts define invocation boundaries for application actions.

They do not define HTTP transport objects.

They do not define HTTP response rendering.

They do not define middleware implementation.

They do not define controller discovery.

They do not define request body parsing.

They do not define validation or serialization frameworks.

Runtime owner packages adapt transport-specific data into safe contract-level invocation inputs.

The concrete HttpApp runtime MUST preserve the format-neutral `ArgumentResolverInterface` and `ActionInvokerInterface` signatures.

HTTP-specific request injection, combined action resolution and invocation, request-local route state, route-specific middleware execution, and response mapping belong to `platform/http-app`, outside the format-neutral ports.

The standalone argument-resolution port MUST NOT require a transport object in its optional context map. The standalone action-invocation port MUST NOT require an HTTP request or produce a mandatory HTTP response.

The HTTP-specific adaptation may resolve runtime invocation values through owner-local implementation APIs. Such APIs MUST NOT change the contracts-level signatures or introduce a concrete transport dependency into `core/contracts`.

The remaining concrete middleware, argument-resolution, invocation, and response-mapping policy is governed by `docs/ssot/http-app-dispatch.md`. Canonical HttpApp action-service identity and admission are defined by the following section, `docs/ssot/tags.md`, and `docs/adr/ADR-0043-platform-http-app-router-middleware-action-invoker.md`.

## HttpApp logical handler and action service identity

`RouteDefinition::handler()` and `RouteMatch::handler()` remain the existing format-neutral string fields. They carry an opaque logical handler identifier; the contracts package does not convert that value into a class name, callable, method reference, service-reference object, or executable representation.

For `platform/http-app`, the logical handler identifier is the exact service id of the application action service. The route declaration and the admitted action service use one byte-for-byte identifier:

```text
RouteDefinition::handler()
    === RouteMatch::handler()
    === explicitly tagged action service id
```

The action service is admitted through `ReservedTags::HTTP_APP_ACTION` (`http_app.action`) and the canonical Foundation `TagRegistry`. The effective service id MUST satisfy the HttpApp logical identifier grammar `\A[A-Za-z_][A-Za-z0-9_.:-]*\z`, remain within 256 bytes, and pass Foundation's canonical service-id admission. The effective tag contribution MUST use `priority = 0` and `meta = []`. Matching is exact and case-sensitive; no trimming, case folding, or identifier conversion is performed. A colon or double-colon sequence remains identifier data and does not authorize PHP static or instance method invocation. `HandlerResolver` owns semantic admission, verifies exact service-id membership, and resolves only the selected explicitly registered service through the canonical Foundation container. An untagged service or an autowire-resolvable class is not an admitted action.

Routing remains format-neutral: it stores, compiles, hydrates, and returns the handler string without resolving action services, inspecting HttpApp tags, or acquiring a dependency on `platform/http-app`. The HttpApp-specific admission policy does not add a handler field, change `RouteDefinition` or `RouteMatch` schema version `1`, or alter their existing constructor, accessor, or exported representation.

The format-neutral ports retain their existing parameter names and signatures:

```php
ArgumentResolverInterface::resolve(
    string $actionId,
    RouteMatch $match,
    array $context = [],
): array

ActionInvokerInterface::invoke(
    string $actionId,
    array $arguments = [],
): mixed
```

For HttpApp, `$actionId` carries the same exact logical identifier as `RouteMatch::handler()`; the concrete `ArgumentResolver` requires `$actionId === $match->handler()`. This owner-specific identity rule does not add a transport dependency or change either contracts-level method shape. The contracts package does not prescribe the runtime service-admission mechanism.

The canonical action tag contract is defined by `docs/ssot/tags.md` and `docs/adr/ADR-0043-platform-http-app-router-middleware-action-invoker.md`. Remaining concrete middleware, argument-resolution, invocation, and response-mapping policy is governed by `docs/ssot/http-app-dispatch.md`.

## ArgumentResolverInterface

`ArgumentResolverInterface` is the contracts port for resolving named action arguments.

It MUST remain independent of request type.

The canonical interface shape is:

```text
resolve(string $actionId, RouteMatch $match, array $context = []): array
```

The method shape remains format-neutral. The concrete HttpApp implementation requires `$actionId` to equal `$match->handler()` byte-for-byte and uses that same admitted logical service identity for action resolution.

The returned array MUST be a named argument map:

```text
array<string,mixed>
```

The returned array is not required to be json-like because resolved arguments MAY be runtime invocation values.

The `context` argument is optional safe context metadata.

The `context` map SHOULD be json-like whenever possible.

The `context` map MUST NOT contain:

- raw headers;
- raw cookies;
- raw request bodies;
- raw response bodies;
- credentials;
- tokens;
- raw SQL;
- transport objects;
- service container objects;
- private customer data.

`ArgumentResolverInterface` MUST NOT require:

- PSR-7 request objects;
- PSR-7 response objects;
- `platform/http` request objects;
- `platform/http` response objects;
- raw headers;
- raw cookies;
- raw request bodies;
- raw response bodies;
- concrete service container objects;
- concrete router objects.

An argument resolver implementation MAY use:

- `actionId`;
- `RouteMatch`;
- safe route parameters;
- safe implementation-owned context;
- reflection;
- container lookups inside the runtime owner package;
- owner-defined resolver policies.

The contracts package MUST NOT implement a concrete argument resolver.

Argument values returned by an implementation MAY be runtime values required for invocation.

Diagnostics for argument resolution MUST NOT print or log raw argument values.

Safe diagnostics MAY use:

```text
hash(value)
len(value)
type(value)
```

## ActionInvokerInterface

`ActionInvokerInterface` is the contracts port for invoking an application action.

It MUST remain independent of request type.

The canonical interface shape is:

```text
invoke(string $actionId, array $arguments = []): mixed
```

For HttpApp, `$actionId` is the exact logical service identifier admitted by `http_app.action`; the contracts-level method shape remains unchanged and does not define container lookup.

The `arguments` array MUST be a named argument map:

```text
array<string,mixed>
```

The arguments map is expected to be the result of `ArgumentResolverInterface`.

The arguments map is not required to be json-like because resolved arguments MAY be runtime invocation values.

`ActionInvokerInterface` MUST NOT require:

- PSR-7 request objects;
- PSR-7 response objects;
- `platform/http` request objects;
- `platform/http` response objects;
- concrete middleware objects;
- concrete service container objects;
- concrete controller base classes;
- concrete response factories.

An action invoker implementation MAY resolve a stable `actionId` into a callable using runtime-owned mechanisms.

The contracts package MUST NOT implement action lookup, controller construction, DI lookup, response creation, or exception handling.

Invocation return values are implementation-owned.

A runtime adapter MAY convert invocation output into a transport-specific response outside `core/contracts`.

Raw argument values MUST NOT be emitted through diagnostics, logs, spans, metrics, or errors.

## Runtime ownership

### `platform/routing`

`platform/routing` owns concrete route compilation and artifact-backed matching.

It provides:

- deterministic provider aggregation and source-only declaration grouping;
- target-local route compilation and complete route admission;
- `routes@1` artifact schema, fingerprint, publication, and validation;
- immutable artifact-backed route matching, allowed-method enumeration, and owner-artifact readiness;
- path-template context mutation and bounded routing match observability.

Detailed runtime policy belongs to `docs/ssot/routing-artifact.md`.

`platform/routing` MUST use contracts-defined descriptors and ports when crossing the contracts boundary.

`platform/routing` MUST NOT redefine competing `RouteDefinition` or `RouteMatch` field semantics.

### `platform/http-app`

`platform/http-app` owns concrete HTTP application dispatch.

It provides:

- `RouterMiddleware` for non-terminal application route matching and reserved-path delegation;
- an immutable request-local `RouteDispatchState` handoff between matching and action dispatch;
- `ActionDispatchMiddleware` as the canonical final effective global route contribution;
- explicit route-specific middleware selection and invocation-local composition through the public HTTP Pipeline;
- concrete argument resolver and action invoker implementations of the existing format-neutral ports;
- explicit action-service admission through `ReservedTags::HTTP_APP_ACTION`, exact logical handler-to-service identity, and deterministic HTTP response adaptation;
- canonical application 404/405 exception mapping through the existing error contracts.

The module MUST participate only when `platform.http-app` is selected in the effective target module plan and its required runtime dependencies are satisfied. Package installation alone MUST NOT activate application dispatch.

The canonical matching contribution is:

```text
Coretsia\Platform\HttpApp\Middleware\RouterMiddleware::class
Coretsia\Foundation\Tag\ReservedTags::HTTP_MIDDLEWARE_APP
http.middleware.app
priority: 100
metadata: []
```

The canonical action dispatch contribution is:

```text
Coretsia\Platform\HttpApp\Middleware\ActionDispatchMiddleware::class
Coretsia\Foundation\Tag\ReservedTags::HTTP_MIDDLEWARE_ROUTE
http.middleware.route
priority: -1000
metadata: []
```

Successful matching MUST delegate through the existing downstream global middleware. Action dispatch MUST occur at the final effective route contribution, after ordinary global app, route_pre, and route middleware.

The runtime MUST use the existing `RouteDefinition` and `RouteMatch` metadata for ordered consumer-owned middleware selection. Middleware service admission, resolution, guarded execution, and action invocation remain HttpApp-owned runtime behavior.

`platform/http` owns canonical global middleware composition and the reusable public Pipeline execution API. Its composition boundary MUST enforce paired HttpApp participation and mandatory outermost canonical Problem Details participation when HttpApp is selected.

`platform/http-app` MUST preserve the contracts-level `RouterInterface`, `RouteDefinition`, `RouteMatch`, `ArgumentResolverInterface`, and `ActionInvokerInterface` boundaries. Transport-specific adaptation MUST remain outside `core/contracts`.

Canonical action-service admission belongs to `docs/ssot/tags.md` and `docs/adr/ADR-0043-platform-http-app-router-middleware-action-invoker.md`. Remaining detailed application dispatch policy belongs to `docs/ssot/http-app-dispatch.md`. Canonical global middleware composition belongs to `docs/ssot/http-middleware-wiring.md`.

These are runtime ownership and integration rules, not dependencies of `core/contracts`.

## DI tag policy

The contracts package owns no DI tags.

The contracts package MUST NOT declare routing or HttpApp tag constants.

The contracts package MUST NOT define additional code-level registries for Coretsia-reserved middleware DI tag identifiers.

The contracts package MAY reference existing reserved routing and middleware tags in documentation as runtime policy.

Reserved tag ownership remains governed by:

```text
docs/ssot/tags.md
```

Non-owner packages using existing reserved tags MUST follow the tag registry rules, MUST use `Coretsia\Foundation\Tag\ReservedTags::*` in runtime package source, and MUST NOT redefine competing tag semantics, competing metadata schema, or additional code-level registries for Coretsia-reserved DI tag identifiers.

## Config policy

The contracts package owns no config roots or config keys for routing or HttpApp.

Routing and HttpApp contracts MUST NOT require package config files.

Runtime configuration belongs to the respective owner packages under `docs/ssot/config-roots.md`.

## Artifact policy

The contracts package owns no route artifacts.

`routes@1` is owned and produced by `platform/routing` at the authoritative target-local artifact root with basename `routes.php`, outside Kernel immutable generations.

The artifact MUST follow the global artifact envelope and deterministic serialization law in `docs/ssot/artifacts.md` and the owner-specific schema and lifecycle in `docs/ssot/routing-artifact.md`. Its route list contains only complete flattened canonical descriptors in matching order.

The contracts package MUST NOT generate route artifacts.

The contracts package MUST NOT own the routes artifact payload schema.

Route artifacts MUST NOT expose raw paths, raw headers, raw cookies, raw request bodies, raw response bodies, credentials, tokens, private customer data, absolute local paths, timestamps, random values, or environment-specific bytes.

## Observability policy

Route template values MAY be used as safe routing metadata or span context, subject to global redaction law.

The canonical safe routing metadata/context key for route templates is:

```text
path_template
```

Route template values MUST NOT become metric labels unless:

```text
docs/ssot/observability.md
```

explicitly extends the metric label allowlist.

Metric labels MUST remain within the canonical allowlist.

The baseline allowed metric label keys are:

```text
method
status
driver
operation
table
outcome
```

Routing contracts MUST NOT introduce a new metric label key.

Routing contracts MUST NOT copy route parameters, raw paths, raw query values, headers, cookies, request bodies, response bodies, tokens, session identifiers, user identifiers, tenant identifiers, or private customer data into metric labels.

## Error handling boundary

Routing and HttpApp contracts do not define error normalization.

Runtime routing and HttpApp packages MAY use the canonical error contracts from:

```text
docs/ssot/observability-and-errors.md
docs/ssot/errors-boundary.md
docs/ssot/error-descriptor.md
```

Routing and HttpApp packages MUST NOT invent a competing normalized error descriptor shape.

## Verification evidence

Contracts-level enforcement evidence includes:

```text
packages/core/contracts/tests/Contract/RoutingContractsDoNotUsePsr7Test.php
packages/core/contracts/tests/Contract/HttpAppContractsAreFormatNeutralTest.php
packages/core/contracts/tests/Contract/RouteProviderInterfaceShapeContractTest.php
packages/core/contracts/tests/Contract/RouteDefinitionShapeContractTest.php
packages/core/contracts/tests/Contract/RouteMatchShapeContractTest.php
packages/core/contracts/tests/Contract/RoutingArtifactReadinessInterfaceShapeContractTest.php
```

These tests verify:

- routing contracts do not reference PSR-7;
- HttpApp contracts stay format-neutral;
- route provider shape and provider-emitted ordering stay stable;
- the readiness port remains narrow and transport-neutral;
- no transport object leakage is introduced into the contracts package.

## Non-goals

This SSoT does not define:

- concrete route collection implementation;
- concrete router implementation;
- concrete route compiler implementation;
- route artifact payload schema;
- route artifact generator;
- route artifact reader;
- filesystem route discovery;
- PHP attribute route discovery;
- controller discovery;
- controller construction;
- dependency injection wiring;
- HTTP middleware implementation;
- HTTP response rendering;
- PSR-7 integration;
- request body parsing;
- validation framework integration;
- CLI route compiler command behavior;
- platform runtime package implementation.

## Cross-references

- [SSoT Index](./INDEX.md)
- [Tag Registry](./tags.md)
- [Observability Naming, Metrics Catalog, and Labels Allowlist](./observability.md)
- [DTO Policy](./dto-policy.md)
- [Artifact Header and Schema Registry](./artifacts.md)
- [Routing Artifact](./routing-artifact.md)
- [HTTP Application Dispatch SSoT](./http-app-dispatch.md)
- [HTTP Middleware Wiring SSoT](./http-middleware-wiring.md)
- [ADR-0043: Platform HTTP App router middleware and action invoker](../adr/ADR-0043-platform-http-app-router-middleware-action-invoker.md)
- [Context Keys](./context-keys.md)
- [ADR-0018: Platform routing compiled routes](../adr/ADR-0018-platform-routing-compiled-routes.md)
- [Observability and Errors SSoT](./observability-and-errors.md)
- [Errors Boundary SSoT](./errors-boundary.md)
