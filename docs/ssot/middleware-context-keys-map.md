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

# Middleware → ContextKeys map

```yaml
ssotVersion: 1
status: pre-stable
owner: platform/http
```

## Purpose

This document is the reference-only map from HTTP middleware FQCNs to canonical `Coretsia\Contracts\Context\ContextKeys` entries that the middleware may write or read.

It exists to prevent drift between:

- HTTP middleware responsibilities;
- canonical context key names;
- context lifecycle policy;
- observability/redaction boundaries.

This document is not the HTTP middleware catalog.

It is only a context-key usage map:

```text
Middleware FQCN → ContextKeys written/read
```

## Source-of-truth boundaries

This document owns only the middleware-to-context-key reference map.

The canonical context key registry is owned by:

```text
docs/ssot/context-keys.md
Coretsia\Contracts\Context\ContextKeys
```

The canonical `ContextStore` write policy and safe-value model are owned by:

```text
docs/ssot/context-store.md
```

The canonical HTTP middleware list, slot ownership, slot ordering, optional owner participation, and placement policy are owned by:

```text
docs/ssot/http-middleware-catalog.md
```

The lifecycle rules for when context is created, enriched, reset, and cleared are owned by:

```text
docs/ssot/context-lifecycle.md
```

The HTTP request identity preparation and final-response verification policy is owned by:

```text
docs/ssot/http-middleware-wiring.md
```

HTTP request identity ownership is referenced here only to distinguish it from middleware-owned context enrichment.

Observability export rules remain owned by:

```text
docs/ssot/observability.md
docs/ssot/observability-and-errors.md
```

This document MUST NOT redefine:

- canonical context key names;
- `ContextStorePolicy` validation semantics;
- middleware slot ownership;
- middleware ordering;
- middleware catalog membership;
- package registration rules;
- HTTP request id policy;
- HTTP correlation header extraction/injection policy;
- runtime implementation details.

## Normative language

The words MUST, MUST NOT, SHOULD, SHOULD NOT, and MAY are normative.

## Canonical references

Canonical references:

```text
docs/ssot/context-keys.md
docs/ssot/context-store.md
docs/ssot/context-lifecycle.md
docs/ssot/http-middleware-catalog.md
docs/ssot/http-middleware-wiring.md
docs/ssot/observability.md
docs/ssot/observability-and-errors.md
```

The middleware slot strings shown in this reference map are documentation values.

Runtime package source MUST use the corresponding Coretsia-reserved DI tag identifier constants from:

```text
Coretsia\Foundation\Tag\ReservedTags
```

This document MUST NOT introduce additional code-level registries for Coretsia-reserved DI tag identifiers.

## Table: Middleware FQCN → ContextKeys written/read

The table below is a reference map only.

A row does not redefine catalog membership or slot placement. If a row conflicts with `docs/ssot/http-middleware-catalog.md`, the catalog wins for slot/catalog questions and this document must be corrected.

`Writes` and `Reads` list only canonical context key names from:

```text
Coretsia\Contracts\Context\ContextKeys
```

`—` means no canonical ContextKeys write/read is owned by this map.

The HTTP request identity policy `RequestIdPolicy` and the HTTP completion services `HttpResponseFinalizer`, `HttpRequestMetricsRecorder`, `HttpAccessLogWriter`, and `HttpRequestSpanRecorder` are not PSR-15 middleware and therefore have no rows in this map.

In the implemented HTTP baseline, only `RequestContextMiddleware` writes request-derived `client_ip`, `scheme`, `host`, `path`, or `user_agent` ContextKeys. The HTTP-owned `request_id` key is written exclusively by `RequestIdPolicy` outside the PSR-15 chain. The HTTP-owned `http_response_format` key is written exclusively by `ContentNegotiationMiddleware` after successful enabled negotiation and before downstream execution. All three writers use `ContextWriterInterface`.

`Coretsia\Platform\Routing\Runtime\CompiledRouter` owns `path_template` mutation during `RouterInterface::match()`. It is not middleware and has no row in this map.

`SecurityHeadersPolicy`, `HttpsRedirectPolicy`, `CorsPolicy`, `MethodOverridePolicy`, and `ContentNegotiationPolicy` are immutable configuration dependencies and do not participate in middleware ContextKeys ownership.

Security-header application belongs to `HttpResponseFinalizer` outside the PSR-15 middleware chain and does not introduce additional ContextKeys reads or writes.

| Middleware FQCN                                                                        | Slot                          | Owner                      | Writes                                              | Reads                                                   | Notes                                                                                                                                                                                                                                     |
|----------------------------------------------------------------------------------------|-------------------------------|----------------------------|-----------------------------------------------------|---------------------------------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `\Coretsia\Platform\Http\Middleware\TraceContextMiddleware::class`                     | `http.middleware.system_pre`  | `platform/http`            | `—`                                                 | `—`                                                     | Inbound W3C trace context is request-local in the PSR-7 `coretsia.http.trace_context` attribute. No ContextStore reads or writes.                                                                                                         |
| `\Coretsia\Platform\Http\Maintenance\MaintenanceMiddleware::class`                     | `http.middleware.system_pre`  | `platform/http`            | `—`                                                 | `—`                                                     | No canonical ContextKeys usage.                                                                                                                                                                                                           |
| `\Coretsia\Platform\Http\Middleware\TrustedProxyMiddleware::class`                     | `http.middleware.system_pre`  | `platform/http`            | `—`                                                 | `—`                                                     | May normalize transport-level proxy data for later HTTP processing, but this map does not assign ContextKeys writes to it.                                                                                                                |
| `\Coretsia\Platform\Http\Middleware\RequestContextMiddleware::class`                   | `http.middleware.system_pre`  | `platform/http`            | `client_ip`, `scheme`, `host`, `path`, `user_agent` | `—`                                                     | Canonical HTTP request context enrichment writer. `path` MUST NOT include query string and MUST NOT be exported raw to observability.                                                                                                     |
| `\Coretsia\Platform\Http\Middleware\TrustedHostMiddleware::class`                      | `http.middleware.system_pre`  | `platform/http`            | `—`                                                 | `host`                                                  | MAY read canonical `host` if owner implementation validates against context. MUST NOT write raw authority/header payloads.                                                                                                                |
| `\Coretsia\Platform\Http\Middleware\HttpsRedirectMiddleware::class`                    | `http.middleware.system_pre`  | `platform/http`            | `—`                                                 | `—`                                                     | Consumes the canonical `coretsia.http.trusted_proxy` request-local attribute when proxy participation is enabled and valid. Otherwise uses the request URI scheme. No ContextStore reads or writes.                                       |
| `\Coretsia\Platform\Http\Middleware\CorsMiddleware::class`                             | `http.middleware.system_pre`  | `platform/http`            | `—`                                                 | `—`                                                     | Uses the invocation-local PSR-7 `coretsia.http.cors_state` attribute. No ContextStore reads or writes. MUST NOT store raw Origin or request-header values in ContextStore.                                                                |
| `\Coretsia\Platform\Http\Middleware\RequestBodySizeLimitMiddleware::class`             | `http.middleware.system_pre`  | `platform/http`            | `—`                                                 | `—`                                                     | MUST NOT write request bodies or raw payload metadata into ContextStore.                                                                                                                                                                  |
| `\Coretsia\Platform\Http\Middleware\MethodOverrideMiddleware::class`                   | `http.middleware.system_pre`  | `platform/http`            | `—`                                                 | `—`                                                     | No ContextStore reads or writes. MUST NOT store raw override header names or values, query names or values, query strings, or body contents. No new request handoff attributes.                                                           |
| `\Coretsia\Platform\Http\Middleware\ContentNegotiationMiddleware::class`               | `http.middleware.system_pre`  | `platform/http`            | `http_response_format`                              | `—`                                                     | Sole authorized writer. Writes exactly one `json` or `html` value through `ContextWriterInterface` after successful enabled negotiation. No ContextStore reads. MUST NOT store raw Accept or query values or arbitrary format categories. |
| `\Coretsia\Platform\Http\Middleware\JsonBodyParserMiddleware::class`                   | `http.middleware.system_pre`  | `platform/http`            | `—`                                                 | `—`                                                     | MUST NOT write parsed request bodies or raw payloads into ContextStore.                                                                                                                                                                   |
| `\Coretsia\Platform\Http\Middleware\FormBodyParserMiddleware::class`                   | `http.middleware.system_pre`  | `platform/http`            | `—`                                                 | `—`                                                     | Publishes accepted form data through PSR-7 `withParsedBody()`. MUST NOT write parsed form fields or raw payloads into ContextStore.                                                                                                       |
| `\Coretsia\Platform\Http\Middleware\EarlyRateLimitMiddleware::class`                   | `http.middleware.system_pre`  | `platform/http`            | `—`                                                 | `client_ip`, `scheme`, `host`                           | Pre-application-identity throttling MAY read safe request metadata. MUST NOT write counters, tokens, or raw forwarding chains into ContextStore.                                                                                          |
| `\Coretsia\Platform\Http\Debug\DebugEndpointsMiddleware::class`                        | `http.middleware.system_pre`  | `platform/http`            | `—`                                                 | `—`                                                     | Future-only; not registered. Implemented development-only endpoints belong to the canonical terminal dispatcher and do not introduce ContextKeys reads or writes.                                                                         |
| `\Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware::class` | `http.middleware.system_pre`  | `platform/problem-details` | `—`                                                 | `http_response_format`                                  | Indirect read through `ProblemDetailsRendererSelector` via `ContextAccessorInterface::get()` only when both ordinary renderers are enabled and an error representation must be selected. No unrelated ContextKeys reads or writes.        |
| `\Coretsia\Platform\Health\Http\Middleware\HealthEndpointsMiddleware::class`           | `http.middleware.system_pre`  | `platform/health`          | `—`                                                 | `—`                                                     | Optional owner. Health output MUST NOT dump ContextStore values.                                                                                                                                                                          |
| `\Coretsia\Platform\Metrics\Http\Middleware\MetricsEndpointMiddleware::class`          | `http.middleware.system_pre`  | `platform/metrics`         | `—`                                                 | `—`                                                     | Optional owner. Metrics endpoint MUST NOT expose ContextStore values as labels or payload.                                                                                                                                                |
| `\Coretsia\Platform\Http\Middleware\CacheHeadersMiddleware::class`                     | `http.middleware.system_post` | `platform/http`            | `—`                                                 | `—`                                                     | No canonical ContextKeys usage.                                                                                                                                                                                                           |
| `\Coretsia\Platform\Http\Middleware\EtagMiddleware::class`                             | `http.middleware.system_post` | `platform/http`            | `—`                                                 | `—`                                                     | MUST NOT write response bodies, hashes of unsafe payloads, or ETag values into ContextStore unless a future SSoT introduces an explicit safe key.                                                                                         |
| `\Coretsia\Platform\Http\Middleware\CompressionMiddleware::class`                      | `http.middleware.system_post` | `platform/http`            | `—`                                                 | `—`                                                     | No canonical ContextKeys usage.                                                                                                                                                                                                           |
| `\Coretsia\Platform\Streaming\Http\Middleware\DisableBufferingMiddleware::class`       | `http.middleware.system_post` | `platform/streaming`       | `—`                                                 | `—`                                                     | Optional owner. No canonical ContextKeys usage.                                                                                                                                                                                           |
| `\Coretsia\Devtools\DevTools\Http\Middleware\DebugbarMiddleware::class`                | `http.middleware.system_post` | `devtools/dev-tools`       | `—`                                                 | `correlation_id`, `request_id`, `uow_id`, `uow_type`    | Dev-only/opt-in shape. MAY read safe ids/categories for diagnostics. MUST NOT expose secrets, payloads, raw headers, cookies, Authorization, tokens, or raw `path`.                                                                       |
| `\Coretsia\Enterprise\Tenancy\Http\Middleware\TenantContextMiddleware::class`          | `http.middleware.app_pre`     | `enterprise/tenancy`       | `tenant_id`                                         | `host`                                                  | Optional owner. `tenant_id` MUST be an opaque safe id. MUST NOT expose customer name, domain, billing id, external account id, token, or private customer data.                                                                           |
| `\Coretsia\Platform\Async\Http\Middleware\RequestTimeoutMiddleware::class`             | `http.middleware.app_pre`     | `platform/async`           | `—`                                                 | `—`                                                     | Optional owner. MUST NOT write timeout state, timers, or payload references into ContextStore.                                                                                                                                            |
| `\Coretsia\Platform\Session\Http\Middleware\SessionMiddleware::class`                  | `http.middleware.app_pre`     | `platform/session`         | `—`                                                 | `—`                                                     | Optional owner. MUST NOT write session ids, session payloads, cookies, or tokens into ContextStore.                                                                                                                                       |
| `\Coretsia\Platform\Auth\Http\Middleware\AuthMiddleware::class`                        | `http.middleware.app_pre`     | `platform/auth`            | `actor_id`                                          | `—`                                                     | Optional owner. `actor_id` MUST be an opaque safe id and MUST NOT be email, username, phone, full name, external account id, token, or session id.                                                                                        |
| `\Coretsia\Platform\Http\Middleware\RateLimitMiddleware::class`                        | `http.middleware.app_pre`     | `platform/http`            | `—`                                                 | `actor_id`, `tenant_id`, `client_ip`                    | Identity-aware throttling MAY read safe identity/request context. MUST NOT write counters, bucket ids, tokens, or raw identifiers into ContextStore.                                                                                      |
| `\Coretsia\Platform\Security\Http\Middleware\CsrfMiddleware::class`                    | `http.middleware.app_pre`     | `platform/security`        | `—`                                                 | `—`                                                     | Optional owner. MUST NOT write CSRF tokens into ContextStore.                                                                                                                                                                             |
| `\Coretsia\Platform\Uploads\Http\Middleware\MultipartFormDataMiddleware::class`        | `http.middleware.app_pre`     | `platform/uploads`         | `—`                                                 | `—`                                                     | Optional owner. MUST NOT write file payloads, upload temp paths, filenames, or multipart payloads into ContextStore.                                                                                                                      |
| `\Coretsia\Platform\Inbox\Http\Middleware\IdempotencyKeyMiddleware::class`             | `http.middleware.app_pre`     | `platform/inbox`           | `—`                                                 | `correlation_id`, `request_id`, `actor_id`, `tenant_id` | Optional owner. MUST NOT write raw idempotency keys into ContextStore unless a future SSoT introduces a safe hashed key.                                                                                                                  |
| `\Coretsia\Platform\HttpApp\Middleware\RouterMiddleware::class`                        | `http.middleware.app`         | `platform/http-app`        | `—`                                                 | `—`                                                     | Implemented optional owner; non-terminal matching through `RouterInterface`. No direct ContextKeys reads or writes.                                                                                                                       |
| `\Coretsia\Platform\HttpApp\Middleware\ActionDispatchMiddleware::class`                | `http.middleware.route`       | `platform/http-app`        | `—`                                                 | `—`                                                     | Implemented optional owner; final application dispatch through the request-local handoff. No direct ContextKeys reads or writes.                                                                                                          |
| `\Coretsia\Platform\Auth\Http\Middleware\RequireAuthMiddleware::class`                 | route/policy opt-in           | `platform/auth`            | `—`                                                 | `actor_id`                                              | Opt-in middleware. MUST NOT write auth credentials, tokens, sessions, or raw identity data into ContextStore.                                                                                                                             |
| `\Coretsia\Platform\Auth\Http\Middleware\RequireAbilityMiddleware::class`              | route/policy opt-in           | `platform/auth`            | `—`                                                 | `actor_id`, `tenant_id`                                 | Opt-in middleware. MUST NOT write ability names, permission payloads, tokens, sessions, or raw identity data into ContextStore.                                                                                                           |

## Notes

### Context write rules

Middleware MUST write only keys declared by:

```text
Coretsia\Contracts\Context\ContextKeys
```

Middleware MUST NOT create ad hoc ContextKeys.

Middleware MUST use `Coretsia\Contracts\Context\ContextWriterInterface` for authorized mutations and `Coretsia\Contracts\Context\ContextAccessorInterface` for permitted reads. Both ports resolve to the same shared Foundation-owned context store. Middleware MUST NOT depend on concrete `ContextStore`, downcast either port, or consume snapshot, clear, or reset operations. Port availability does not grant additional key permissions.

Context permissions are independent of middleware service registration, discovery, slot composition, and PSR-15 execution ownership. Middleware-producing packages consume these existing Contracts context ports for authorized access without requiring concrete HTTP runtime services or a dependency on `platform/http` solely for contribution registration.

Registering a middleware contribution or selecting middleware for a route MUST NOT grant additional ContextKeys read or write permissions or diagnostic export permissions. Existing owner-specific restrictions apply in both global and invocation-local route-specific middleware execution.

Middleware MUST NOT write, replace, or remove `ContextKeys::REQUEST_ID` or `ContextKeys::PATH_TEMPLATE`.

Only `ContentNegotiationMiddleware` may set `ContextKeys::HTTP_RESPONSE_FORMAT` according to its owner-specific publication contract. Other middleware MUST NOT write, replace, or remove this key.

The implemented HTTP request identity writer operates outside the PSR-15 middleware chain and is not part of this middleware context-key map.

Middleware writes MUST pass:

```text
Coretsia\Foundation\Context\ContextStorePolicy
```

Middleware MUST prefer omission over unsafe context storage.

### Read does not imply export permission

A middleware reading a ContextKey does not gain permission to export that key to logs, spans, metrics, errors, public diagnostics, or generated artifacts.

Observability export remains governed by:

```text
docs/ssot/observability.md
docs/ssot/observability-and-errors.md
```

Safe ids MAY be used for owner-approved correlation in logs/traces.

Safe ids MUST NOT be metric labels under the baseline policy.

Raw `path` MAY exist as in-process context, but MUST NOT be emitted raw to logs, spans, metrics, public diagnostics, generated artifacts, or error descriptor extensions.

### HTTP request context enrichment

The canonical HTTP request context enrichment writer in this map is:

```text
\Coretsia\Platform\Http\Middleware\RequestContextMiddleware::class
```

It MAY write through `ContextWriterInterface`:

```text
client_ip
scheme
host
path
user_agent
```

`path` MUST NOT include query string.

`client_ip` SHOULD be normalized or hashed when feasible.

`user_agent` MAY be high-cardinality and privacy-sensitive. Writers SHOULD prefer omission, normalization, hashing, or length-only diagnostics when feasible.

`RequestContextMiddleware` MUST NOT write, replace, or remove `request_id`.

HTTP request identity preparation is independent of middleware context enrichment.

HTTPS redirect eligibility is likewise independent of middleware context enrichment.

`HttpsRedirectMiddleware` MUST consume canonical trusted-proxy scheme metadata exclusively through `TrustedProxyMiddleware::ATTRIBUTE` when proxy participation is enabled and the handoff is valid. Otherwise it MUST use the request URI scheme.

It MUST NOT read `ContextKeys::SCHEME`, `ContextKeys::HOST`, or other ContextKeys to determine redirect eligibility or destination authority.

### CORS decision handoff boundary

CORS admission and final-response CORS header application are independent of middleware context enrichment.

`CorsPolicy` and `CorsMiddleware` MUST NOT read or write canonical ContextKeys.

When CORS is enabled, `HttpKernel` exclusively creates the invocation-local `CorsRequestState` and attaches it to the PSR-7 request under the exact reserved attribute:

```text
coretsia.http.cors_state
```

The canonical code-level identifier is:

```text
Coretsia\Platform\Http\Cors\CorsRequestState::ATTRIBUTE
```

`CorsMiddleware` exclusively records the completed admission decision in this state and removes the internal handoff attribute before downstream application processing.

`HttpKernel` retains the original state object within the owning invocation and supplies it to `HttpResponseFinalizer` for canonical final-response CORS header application.

The CORS handoff is a PSR-7 request attribute, not a ContextKey, ContextStore entry, shared container service, or additional routing handoff.

Access to the handoff MUST NOT grant additional ContextKeys read or write permissions or diagnostic export permissions.

Raw Origin values, requested header names and values, rejected admission inputs, and admitted CORS response-header maps MUST NOT be published through ContextStore.

The handoff MUST NOT be retained across runtime invocations or registered for Kernel reset. Existing ContextStore lifecycle and reset ownership remain unchanged.

The exact invocation-local CORS state ownership, admission, attribute removal, decision completion, and final-response application contracts are governed by:

```text
docs/ssot/http-middleware-wiring.md
```

### Method override boundary

`MethodOverridePolicy` and `MethodOverrideMiddleware` MUST NOT read or write ContextStore or canonical ContextKeys.

Method override MUST publish an accepted effective method exclusively through immutable PSR-7 `withMethod()` replacement.

Raw override header names or values, query parameter names or values, query strings, request-body contents, parsed-body data, and rejected method tokens MUST NOT be published through ContextStore.

Neither the original transport method nor the effective override method requires an additional ContextKey or request handoff attribute.

Method override MUST preserve existing request attributes and MUST NOT create another routing handoff, CORS decision handoff, or ContextStore-based admission mechanism.

The exact configuration, request mutation, earlier-admission preservation, and execution contracts are governed by:

```text
docs/ssot/http-middleware-wiring.md
```

Method override does not extend existing ContextStore writer ownership, ContextKeys read permissions, diagnostic export permissions, or Kernel lifecycle and reset responsibility.

### Content negotiation boundary

`http_response_format` is an active optional HTTP-owned context key.

The sole authorized runtime writer of `ContextKeys::HTTP_RESPONSE_FORMAT` is:

```text
\Coretsia\Platform\Http\Middleware\ContentNegotiationMiddleware::class
```

After successful enabled content negotiation, the middleware MUST publish exactly one selected format through `ContextWriterInterface::set()` before downstream execution, including application routing when invoked.

The only permitted values are:

```text
json
html
```

Publication MUST remain independent of `http.context.enrich.enabled` and HTTP request identity preparation.

Disabled participation, earlier short-circuiting, and canonical strict rejection MUST NOT produce a negotiation context write.

`ContentNegotiationPolicy` MUST NOT access ContextStore. `ContentNegotiationMiddleware` MUST NOT read, remove, clear, snapshot, or reset context.

Raw Accept values, query parameter names or values, query strings, rejected media ranges, rejected format tokens, and arbitrary format categories such as `problem_json` MUST NOT be published through ContextStore.

The selected format represents a preferred response format, not the actual response representation. It MUST NOT grant additional diagnostic export permissions.

The canonical outer Problem Details middleware consumes this preference indirectly through `Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector`. The selector MAY read only `ContextKeys::HTTP_RESPONSE_FORMAT` through `ContextAccessorInterface::get()` when both ordinary renderers are enabled and an error representation must be selected. Single-renderer and status-only selection MUST NOT read context.

Neither the middleware nor the selector may read unrelated ContextKeys, including `correlation_id`, `request_id`, and `uow_id`, or write, replace, remove, snapshot, clear, or reset context. Renderer selection and disclosure policy remain governed by `docs/ssot/problem-details.md`.

Content negotiation MUST NOT introduce another ContextKey, request handoff attribute, context storage mechanism, or lifecycle owner.

Successful canonical Foundation reset MUST clear the selected format together with all other UnitOfWork-local context values.

Exact selection, publication, ownership, and lifecycle contracts are governed by:

```text
docs/ssot/http-middleware-wiring.md
docs/ssot/context-keys.md
docs/ssot/context-store.md
docs/ssot/context-lifecycle.md
```

### Request id boundary

`request_id` is an active optional HTTP-owned context key distinct from Kernel-owned `correlation_id` and `uow_id`.

The sole authorized HTTP runtime writer of `ContextKeys::REQUEST_ID` is:

```text
\Coretsia\Platform\Http\RequestId\RequestIdPolicy::class
```

`RequestIdPolicy` operates outside the PSR-15 middleware chain after successful Kernel UnitOfWork begin and before middleware execution.

It MUST NOT have a middleware slot, priority, tag registration, or row in this middleware-to-context-key map.

The selected request identifier MUST remain unchanged throughout conforming request execution. Middleware, terminal handlers, and lifecycle hooks MUST NOT write, replace, or remove it.

Middleware permitted to consume request identity MUST read it through the canonical `ContextAccessorInterface` dependency policy.

`RequestIdPolicy` writes only `REQUEST_ID` through `ContextWriterInterface` and reads back only that key through `ContextAccessorInterface` solely for final-response identity verification. The restricted owner-local read-back is governed by:

```text
docs/ssot/context-store.md
```

Owner-local request identity verification does not extend middleware read or write permissions.

Successful canonical reset MUST clear `request_id` after eligible after-UoW lifecycle handling.

This document does not define:

- request-id configuration or activation;
- upstream acceptance and trusted ingress policy;
- request-id generation or validation policy;
- request-id header extraction;
- request-id header injection;
- final-response identity verification;
- request-id propagation.

These HTTP owner-specific policies are governed by:

```text
docs/ssot/http-middleware-wiring.md
```

### Correlation id boundary

`correlation_id` is a base UoW key.

It is not selected by HTTP request-id policy.

It is not selected by middleware context enrichment.

HTTP middleware MAY read it for owner-approved correlation behavior, but MUST NOT replace the Kernel-owned begin-UoW lifecycle policy.

### Auth/session boundary

Auth middleware MAY write only safe opaque `actor_id`.

Session middleware MUST NOT write:

```text
session_id
session payload
cookies
tokens
Authorization
```

Authentication and authorization middleware MUST NOT write:

```text
email
phone
full_name
username
external account id
access_token
refresh_token
credentials
```

### Tenancy boundary

Tenancy middleware MAY write only safe opaque `tenant_id`.

It MUST NOT write:

```text
customer name
domain
billing id
external account id
tenant credential
private customer data
```

### Routing boundary

`path_template` is an active Routing-owned key. The sole authorized runtime writer is `Coretsia\Platform\Routing\Runtime\CompiledRouter`. During `RouterInterface::match()`, it removes stale `PATH_TEMPLATE` through `ContextWriterInterface` before input validation or route evaluation and sets the complete validated declared template only on success, before completion observability. A non-match leaves the key absent.

`RouterMiddleware` and `ActionDispatchMiddleware` are separate implemented optional contributions owned by `platform/http-app`, participating as a canonical pair when `platform.http-app` is enabled in the effective target module plan. Neither middleware reads or writes ContextKeys directly.

`RouterMiddleware` obtains the method and encoded path from the effective PSR-7 request and the host from its URI, and delegates matching through `Coretsia\Contracts\Routing\RouterInterface`. Allowed-method enumeration does not read or mutate ContextStore or emit additional routing observations. Only `CompiledRouter` owns `PATH_TEMPLATE` mutation during matching. Neither HttpApp middleware nor HTTP terminal dispatch may set or remove `PATH_TEMPLATE`.

`ActionDispatchMiddleware` consumes the immutable request-local `RouteDispatchState` under the exact PSR-7 attribute `coretsia.http_app.route_dispatch`. This attribute is not a ContextKey. The handoff MUST NOT authorize either HttpApp middleware to publish the state or its captured routing inputs through ContextStore. Existing authorized request-context enrichment remains unaffected. Middleware MUST NOT publish `RouteMatch` parameters or complete metadata through ContextStore or treat the handoff as diagnostic export permission.

The matching and dispatch handoff, continuation protection, and concrete dispatch policy belong to `docs/ssot/http-app-dispatch.md` and `docs/ssot/http-middleware-wiring.md`. This map introduces no Routing middleware or middleware registration.

The template MUST NOT include concrete route parameter values or become a metric label. `path_template` is preferred over raw `path` for low-cardinality diagnostics. See `docs/ssot/routing-artifact.md`.

### Global slot participation

The `platform/http` defaults contain no manual entries for the following slots:

```text
http.middleware.system
http.middleware.app_post
http.middleware.route_pre
http.middleware.route
http.middleware.route_post
```

Effective tagged and manually appended contributions are governed by the canonical HTTP middleware catalog and wiring policy. In particular, the effective route slot contains the final `ActionDispatchMiddleware` contribution when HttpApp participates.

This reference map does not register middleware or determine effective slot participation. Owner-package middleware entries MUST be recorded here only for their `ContextKeys` written/read behavior.

## Non-goals

This document does not define:

- the canonical HTTP middleware catalog;
- middleware priorities;
- middleware ordering;
- middleware activation defaults;
- optional package registration behavior;
- HTTP middleware implementation;
- HTTP pipeline implementation;
- request-id generation policy;
- correlation header extraction/injection policy;
- tracing backend behavior;
- metrics backend behavior;
- logging backend behavior;
- auth implementation;
- session implementation;
- tenancy implementation;
- routing implementation;
- generated artifacts;
- config roots;
- config keys;
- feature toggles;
- new ContextKeys.

## Cross-references

- [SSoT Index](./INDEX.md)
- [Context Keys SSoT](./context-keys.md)
- [Context Store SSoT](./context-store.md)
- [ContextStore lifecycle SSoT](./context-lifecycle.md)
- [HTTP Middleware Catalog SSoT](./http-middleware-catalog.md)
- [HTTP Middleware Wiring SSoT](./http-middleware-wiring.md)
- [Routing Artifact SSoT](./routing-artifact.md)
- [HTTP Application Dispatch SSoT](./http-app-dispatch.md)
- [Observability Naming, Metrics Catalog, and Labels Allowlist](./observability.md)
- [Observability and Errors SSoT](./observability-and-errors.md)
- [DI Tags and Middleware Ordering SSoT](./di-tags-and-middleware-ordering.md)
