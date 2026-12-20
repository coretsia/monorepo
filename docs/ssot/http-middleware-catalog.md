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

# HTTP Middleware Catalog SSoT

```yaml
ssotVersion: 1
status: pre-stable
owner: platform/http
```

## Scope

This document is the Single Source of Truth for Coretsia HTTP middleware slot taxonomy, baseline HTTP middleware catalog placement, cross-cutting runtime invariants, noop-safe observability expectations, context and unit-of-work policy, redaction rules, and ownership boundaries.

This document locks the canonical HTTP middleware taxonomy under the existing reserved tags:

```text
http.middleware.system_pre
http.middleware.system
http.middleware.system_post
http.middleware.app_pre
http.middleware.app
http.middleware.app_post
http.middleware.route_pre
http.middleware.route
http.middleware.route_post
```

This document also anchors cross-cutting runtime invariants to existing SSoT documents:

```text
docs/ssot/tags.md
docs/ssot/config-roots.md
docs/ssot/observability.md
docs/ssot/observability-and-errors.md
docs/ssot/uow-and-reset-contracts.md
```

This catalog is coordination and policy only. It does not create or modify runtime package files.

## Normative language

The words MUST, MUST NOT, SHOULD, SHOULD NOT, and MAY are normative.

## Goal

Runtime-wide HTTP cross-cutting behavior must have one stable policy baseline independently of when runtime packages add or revise HTTP, logging, tracing, metrics, problem-details, health, routing, auth, session, tenancy, uploads, or other runtime integrations.

This document defines:

- canonical HTTP middleware slot taxonomy;
- canonical baseline HTTP middleware catalog entries;
- middleware owner boundaries;
- optional package registration policy;
- cross-cutting context and UoW invariants;
- noop-safe observability expectations;
- redaction and privacy invariants;
- rate-limit placement rules;
- default wiring rules through reserved DI tags.

This document does not implement middleware classes, package config, DI providers, discovery algorithms, compiled artifacts, runtime modules, application-template defaults, HTTP request handling, routing, sessions, auth, problem-details rendering, health endpoints, tracing backends, metrics backends, or logging backends.

## Coordination boundary

This catalog establishes a documentation-only coordination boundary.

It introduces no:

- ADR;
- DI tags;
- config roots;
- config keys;
- generated artifacts;
- runtime package code;
- middleware implementations;
- service providers;
- package modules;
- application-template config;
- exception taxonomy;
- metric label keys.

Concrete package files for the following packages MUST be created or modified only by their owning packages:

```text
packages/platform/http/**
packages/platform/logging/**
packages/platform/tracing/**
packages/platform/metrics/**
packages/platform/problem-details/**
packages/platform/health/**
packages/platform/session/**
packages/platform/auth/**
packages/platform/security/**
packages/platform/routing/**
packages/platform/http-app/**
packages/core/foundation/**
packages/core/kernel/**
```

This document may reference future or optional owners only as policy and catalog context.

Those references are not compile-time dependencies and are not implementation requirements for `platform/http`.

## Required source SSoTs

This document is anchored by the following existing sources:

```text
docs/ssot/tags.md
docs/ssot/config-roots.md
docs/ssot/observability.md
docs/ssot/observability-and-errors.md
docs/ssot/uow-and-reset-contracts.md
docs/ssot/http-middleware-wiring.md
docs/ssot/di-tags-and-middleware-ordering.md
docs/ssot/runtime-container-definitions.md
docs/ssot/http-app-dispatch.md
docs/architecture/PACKAGING.md
docs/architecture/DEPENDENCIES.md
```

The tag registry remains the canonical owner of reserved DI tag names and semantic owner rows.

The canonical code-level registry for Coretsia-reserved DI tag identifier strings is:

```text
Coretsia\Foundation\Tag\ReservedTags
```

This document may list raw reserved tag strings for taxonomy readability, but runtime package source MUST use `ReservedTags::*` for Coretsia-reserved DI tag identifiers.

The config roots registry remains the canonical owner of reserved config roots and config defaults authority.

The observability SSoT remains the canonical owner of span names, metric names, metric label allowlist, and redaction law.

The UoW and reset contracts SSoT remains the canonical owner of reset and hook contracts policy.

The HTTP middleware wiring SSoT owns concrete global slot composition, canonical execution-role placement, public Pipeline composition, and guarded continuation execution.

The DI tags and middleware ordering SSoT and runtime container definitions SSoT own canonical Foundation registration and discovery semantics.

The HTTP application dispatch SSoT owns concrete application matching integration, route-specific middleware admission, request-local routing handoff, and action dispatch policy.

The packaging document remains the canonical owner of package identity, namespace, Composer naming, publishable-unit, and runtime package shape rules.

`docs/architecture/DEPENDENCIES.md` remains the canonical owner of exact direct compile-time dependency permissions between layered packages.

## Contract and port references

The runtime policy in this document may use the following existing ports and interfaces:

```text
Psr\Log\LoggerInterface
Psr\Http\Server\MiddlewareInterface
Coretsia\Contracts\Context\ContextAccessorInterface
Coretsia\Contracts\Context\ContextWriterInterface
Coretsia\Contracts\Observability\Tracing\TracerPortInterface
Coretsia\Contracts\Observability\Tracing\ContextPropagationInterface
Coretsia\Contracts\Observability\Metrics\MeterPortInterface
Coretsia\Contracts\Observability\CorrelationIdProviderInterface
Coretsia\Contracts\Runtime\ResetInterface
```

These references do not create new contracts.

This document does not change their public method surfaces.

## Compile-time dependency policy

This coordination document introduces no compile-time dependencies.

Compile-time dependencies are enforced per owning package.

For `platform/http`, the baseline compile-time policy is:

- `platform/http` MUST NOT depend on other runtime packages under:
  - `platform/*`
  - `enterprise/*`
  - `integrations/*`
- allowed compile-time inputs for `platform/http` are limited to:
  - `core/*`
  - `core/contracts`
  - PSR interfaces

Optional middleware owners listed in this catalog MUST NOT become class-string defaults inside `platform/http` config.

Implemented optional package middleware MUST be registered by its owning package according to that package's activation policy. Package installation or module selection alone MUST NOT activate a future-only middleware reservation.

Middleware-producing packages are independent contributors to the canonical HTTP composition boundary.

- Middleware implementations consume their explicitly required PSR interfaces, Contracts ports, and owner-local dependencies according to the canonical package dependency policy.
- Middleware service definitions and tagged contributions MUST be registered through the existing Foundation declarative DI APIs.
- Providers MUST use `ContainerDefinitionBuilder` and the canonical `ReservedTags` identifiers for Coretsia-reserved middleware contributions.
- Referencing a canonical middleware slot, catalog priority, or reserved tag identifier does not introduce a PHP source dependency on `platform/http`.
- Middleware-producing packages MUST NOT depend on `platform/http` solely for middleware contribution registration, tagged discovery, or deterministic ordering.
- Middleware-producing packages MUST NOT consume HTTP-internal stack builders, runtime factories, or execution machinery merely to contribute middleware.
- Direct consumption of an explicitly public HTTP runtime API is permitted only under the canonical dependency policy.
- Service resolution remains owned by the effective canonical Container. PSR-15 execution remains owned by `platform/http`.
- Actual HTTP runtime participation remains governed by the effective target module composition and applicable owner-local activation policy.

These registration and execution boundaries MUST NOT change owner-local middleware implementation, configuration, observability, ContextKeys permissions, redaction, or reset responsibilities.

Foundation MUST NOT introduce a middleware registry, middleware-specific registration SPI, or PSR-15 execution engine.

## Tag taxonomy

HTTP middleware participation is tag-based.

The canonical HTTP middleware taxonomy is single-choice:

```text
system/app/route
```

The complete canonical slot set is:

```text
http.middleware.system_pre
http.middleware.system
http.middleware.system_post
http.middleware.app_pre
http.middleware.app
http.middleware.app_post
http.middleware.route_pre
http.middleware.route
http.middleware.route_post
```

The canonical code-level identifiers for these Coretsia-reserved DI tags are:

```text
Coretsia\Foundation\Tag\ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE
Coretsia\Foundation\Tag\ReservedTags::HTTP_MIDDLEWARE_SYSTEM
Coretsia\Foundation\Tag\ReservedTags::HTTP_MIDDLEWARE_SYSTEM_POST
Coretsia\Foundation\Tag\ReservedTags::HTTP_MIDDLEWARE_APP_PRE
Coretsia\Foundation\Tag\ReservedTags::HTTP_MIDDLEWARE_APP
Coretsia\Foundation\Tag\ReservedTags::HTTP_MIDDLEWARE_APP_POST
Coretsia\Foundation\Tag\ReservedTags::HTTP_MIDDLEWARE_ROUTE_PRE
Coretsia\Foundation\Tag\ReservedTags::HTTP_MIDDLEWARE_ROUTE
Coretsia\Foundation\Tag\ReservedTags::HTTP_MIDDLEWARE_ROUTE_POST
```

Runtime package source MUST use `Coretsia\Foundation\Tag\ReservedTags::*` as the only code-level identifier registry for these Coretsia-reserved DI tags.

No other HTTP middleware slot taxonomy is allowed.

The following non-canonical tags are forbidden:

```text
http.middleware.user_before_routing
http.middleware.user
http.middleware.user_after_routing
```

These non-canonical names MUST NOT appear as current tag names in contracts, SSoT docs, defaults, runtime code, generated artifacts, package providers, tests, or gates.

A future document may mention them only as forbidden non-canonical terminology.

## Kernel and reset tags

The following existing reserved tags are part of the cross-cutting runtime policy:

```text
kernel.reset
kernel.stateful
kernel.hook.before_uow
kernel.hook.after_uow
```

Their canonical code-level identifiers are:

```text
Coretsia\Foundation\Tag\ReservedTags::KERNEL_RESET
Coretsia\Foundation\Tag\ReservedTags::KERNEL_STATEFUL
Coretsia\Foundation\Tag\ReservedTags::KERNEL_HOOK_BEFORE_UOW
Coretsia\Foundation\Tag\ReservedTags::KERNEL_HOOK_AFTER_UOW
```

Consumers MUST NOT enumerate reset tags directly as an alternative reset protocol.

Runtime owners must reset all stateful services deterministically through the owning Foundation reset discovery mechanism.

`kernel.stateful` is the fixed enforcement marker for stateful services.

Runtime execution MUST NOT depend on `kernel.stateful`; it is enforcement-only.

Reset execution is expected to use the effective Foundation reset discovery tag, whose reserved default is:

```text
kernel.reset
```

## Default wiring policy

Default HTTP middleware wiring is via tags.

No application-specific middleware registration is required for the HTTP-owned baseline.

Baseline registration remains independent of feature enablement. Effective middleware participation is determined by the validated configuration defaults, applicable target-local overrides, and canonical conditional-participation rules.

The implemented baseline registration count MUST NOT be interpreted as the effective enabled middleware count.

Canonical tag-based registration and discovery remain the source of truth for middleware participation.

Compiled config artifacts MAY materialize or augment middleware slot lists for runtime consumption by `platform/http`.

Compiled artifacts MUST NOT redefine:

- slot taxonomy;
- tag ownership;
- package ownership;
- default optional package participation;
- forbidden non-canonical tag policy.

Deterministic discovery ordering and tag deduplication are Foundation-owned and MUST remain compatible with this taxonomy.

HTTP-specific slot composition, metadata admission, feature-toggle evaluation, canonical execution-role placement, and PSR-15 execution are HTTP-owned.

Canonical outermost error-boundary placement and final action dispatch placement MUST follow `docs/ssot/http-middleware-wiring.md` without changing Foundation's discovery ordering algorithm.

## HTTP-owned middleware execution and final-response completion

The implemented `platform/http` baseline consists of twelve `http.middleware.system_pre` middleware registrations: `TraceContextMiddleware`, `MaintenanceMiddleware`, `TrustedProxyMiddleware`, `RequestContextMiddleware`, `TrustedHostMiddleware`, `HttpsRedirectMiddleware`, `CorsMiddleware`, `RequestBodySizeLimitMiddleware`, `MethodOverrideMiddleware`, `ContentNegotiationMiddleware`, `JsonBodyParserMiddleware`, and `FormBodyParserMiddleware`. All other `platform/http` middleware catalog entries are future-only reservations, not executable registrations or configuration defaults.

The default effective HTTP-owned middleware chain contains five participating middleware. Method override and content negotiation remain disabled by default and MUST NOT participate in that default effective chain.

The canonical PSR-15 chain places the selected priority-`1000` Problem Details error boundary outermost, followed by `system_post`, `app_post`, and `route_post` response decorators, then request-phase slots `system_pre`, `system`, `app_pre`, `app`, `route_pre`, `route`, and the terminal handler.

When `platform.http-app` is selected in the effective target module plan, the canonical Problem Details boundary is mandatory. The app slot includes the non-terminal `RouterMiddleware` contribution, and the route slot includes `ActionDispatchMiddleware` as its final effective contribution after all ordinary tagged and manually appended route middleware.

The matching and dispatch contributions MUST participate as a validated pair according to `docs/ssot/http-middleware-wiring.md`. Successful application matching MUST preserve ordinary downstream global middleware participation.

The response decorators execute in reverse order on normally returned responses, including request-phase short-circuits. Global `route_post` decorators enter before matching and are not matched-route-only middleware. Route-specific response decorators participate through the invocation-local middleware sequence selected by HttpApp.

An error response produced by the outermost boundary after a downstream `Throwable` does not traverse the post decorators a second time.

`FallbackRouterHandler` provides canonical terminal system-endpoint handling through the shared `FallbackRouter` and `FallbackResponses` services. Guarded development-only endpoint dispatch belongs to `DebugRouter`, `DebugGuard`, and the four diagnostic handlers within this same terminal boundary. These services execute outside the nine middleware slots and MUST NOT be registered as middleware, assigned middleware priorities or toggle metadata, added to manual append lists, or introduce additional catalog entries.

The HTTP-owned terminal remains unchanged by HttpApp participation. The final application dispatch contribution delegates an explicit reserved-path handoff to that terminal.

A successfully matched application route instead uses the admitted invocation-local route-specific middleware sequence and captured action terminal. Concrete application matching, middleware admission, action invocation, and response mapping remain governed by `docs/ssot/http-app-dispatch.md`.

Without HttpApp, the ordinary global HTTP chain and existing HTTP-owned terminal behavior remain authoritative.

Terminal system-endpoint behavior, reserved endpoint fallback responses, and development-only endpoint eligibility, authorization, and response contracts are governed by `docs/ssot/http-system-endpoints.md`. Earlier middleware responses retain their ordinary PSR-15 precedence over terminal execution. Debug activation MUST NOT change middleware participation, priorities, or error-boundary placement.

`Coretsia\Platform\Http\Maintenance\MaintenanceMiddleware` owns application-local HTTP maintenance short-circuiting.

It participates in `http.middleware.system_pre` at priority `910`, after `TraceContextMiddleware` and before trusted-proxy, request-context, trusted-host, HTTPS redirect, CORS admission, and request-body processing.

Static participation is controlled by the validated target-local `http.maintenance.enabled` configuration. Runtime activation is independently determined through the application-local maintenance state store on each participating request.

Active maintenance MUST return a deterministic HTTP `503` response without invoking downstream request middleware or terminal handling, except for the exact case-sensitive URI path `/_alive`. Unavailable maintenance state MUST follow the same short-circuit and bypass policy.

The liveness bypass delegates to the downstream handler without implementing a system endpoint, generating a liveness response, or determining its status. Development-only endpoint paths MUST NOT receive an automatic maintenance bypass.

Maintenance responses remain subject to applicable response decorators and canonical `HttpKernel` final-response completion. Exact execution, state access, response construction, and failure semantics are governed by `docs/ssot/http-middleware-wiring.md`.

`Coretsia\Platform\Http\Middleware\CorsMiddleware` owns CORS admission and admitted preflight short-circuiting through the shared immutable `CorsPolicy`.

It participates in `http.middleware.system_pre` at priority `850`, conditionally on `http.cors.enabled`, after maintenance, trusted-proxy, request-context, trusted-host, and HTTPS redirect processing, and before request-body admission and parsing.

Higher-priority middleware and applicable outer response decorators MAY return a response or propagate a Throwable before CORS admission executes. Such execution paths MUST NOT establish successful CORS admission.

`HttpKernel` exclusively prepares invocation-local `CorsRequestState` when CORS is enabled, before entering the entire PSR-15 pipeline. `CorsMiddleware` exclusively records completed admission decisions. Final-response application of owned CORS headers and Vary remains exclusively owned by `HttpResponseFinalizer`.

An admitted preflight MUST return a bodyless HTTP `204` response without executing downstream request middleware, including request-body size admission, method override, content negotiation, JSON parsing, URL-encoded form parsing, application matching, and terminal handling. Applicable outer response decorators retain their ordinary execution semantics.

When CORS is enabled, only a completed allowed CORS decision permits application of owned Access-Control response headers. Completed allowed preflight decisions permit those headers only when the returned response retains status `204`. Undecided and blocked admission MUST NOT grant CORS response headers.

When CORS is disabled, the canonical HTTP CORS policy MUST perform no CORS-owned response-header removal, application, or Vary mutation. Existing downstream response headers remain unaffected by CORS finalization.

Exact CORS configuration, original-method admission, invocation-local decision handoff, response-header ownership, deterministic mutation order, and Vary merge semantics are governed by `docs/ssot/http-middleware-wiring.md`.

`RequestBodySizeLimitMiddleware` owns unconditional request-body size admission at priority `840`, using the effective `http.request.max_body_bytes` byte budget.

`Coretsia\Platform\Http\Middleware\MethodOverrideMiddleware` owns optional immutable request method replacement through the shared `MethodOverridePolicy`.

It participates in `http.middleware.system_pre` at priority `830`, with exact metadata `['toggle' => 'http.method_override.enabled']`, after HTTPS redirect, CORS admission, and unconditional request-body size admission, and before content negotiation, request-body parsing, and application matching.

Its declarative service and tag registrations remain independent of feature enablement. Disabled middleware, including manually appended disabled middleware, MUST delegate the unchanged request without inspecting override sources or producing method override decision observations.

Method override MUST reuse the shared `CorsPolicy` and `HttpsRedirectPolicy` to preserve preceding admission decisions. It MUST NOT repeat admission evaluation, construct responses, parse request bodies, or introduce ContextStore or lifecycle ownership.

The effective method is authoritative for downstream application routing. Canonical HTTP request completion retains the original transport method classification.

Exact configuration, source interpretation, eligibility, validation, immutable request mutation, and error handling are governed by `docs/ssot/http-middleware-wiring.md`. Decision observability is governed by `docs/ssot/observability.md`.

`Coretsia\Platform\Http\Middleware\ContentNegotiationMiddleware` owns optional preferred response-format publication through the shared `ContentNegotiationPolicy`.

It participates in `http.middleware.system_pre` at priority `820`, with exact metadata `['toggle' => 'http.negotiation.enabled']`, after maintenance, trusted-host validation, HTTPS redirect, CORS admission, unconditional request-body size admission, and applicable method override, and before both request-body parsers and application matching.

Its declarative service and tag registrations remain independent of feature enablement. Disabled middleware, including manually appended disabled middleware, MUST delegate the unchanged request without inspecting negotiation sources, writing context, or producing content negotiation decision observations.

Earlier short-circuit responses and Throwables MUST prevent content negotiation execution. Canonical strict negotiation rejection MUST prevent subsequent request-body parsing, application matching, and terminal handling, and MUST follow the existing HTTP-owned exception mapping and canonical error flow.

Successful enabled negotiation MUST publish exactly one `json` or `html` value under `ContextKeys::HTTP_RESPONSE_FORMAT` through the shared `ContextWriterInterface` before downstream execution, independently of HTTP context enrichment.

The selected format represents a preferred response-format category, not the actual response representation. Content negotiation MUST NOT alter explicit application response mapping or fixed terminal response behavior.

Ordinary Problem Details renderer selection remains independently owned by `platform/problem-details`. When both ordinary renderers are enabled, `ProblemDetailsRendererSelector` consumes the canonical response-format preference through the shared read-only context port, with bounded Accept fallback according to `docs/ssot/problem-details.md`. When only one ordinary renderer is enabled, it is selected without reading context or Accept; when both are disabled, the ordinary error response is status-only.

Content negotiation MUST NOT directly select a Problem Details renderer, construct an error response, or override ordinary renderer availability.

Content negotiation MUST NOT mutate the request or response, generate Vary automatically, read ContextStore, or introduce additional lifecycle ownership. Successful canonical Foundation reset clears the selected response format.

Exact configuration, source interpretation, selection, publication, earlier-admission preservation, and error handling are governed by `docs/ssot/http-middleware-wiring.md`. Context ownership is governed by `docs/ssot/context-keys.md` and `docs/ssot/middleware-context-keys-map.md`. Decision observability is governed by `docs/ssot/observability.md`.

`JsonBodyParserMiddleware` and `FormBodyParserMiddleware` own independent conditional parsing at priorities `810` and `800`, respectively. Both parsers execute after shared request-body size admission, applicable method override, and applicable content negotiation, use the same bounded PSR-7 body-reading mechanics and byte budget, and preserve accepted raw request-body availability.

JSON parsing is controlled by `http.request.json.enabled`; URL-encoded form parsing is controlled by `http.request.form.enabled`. Neither parser requires the other parser or CORS to be enabled.

Exact request-body admission, parser configuration, immutable parsed-body publication, and failure classification are governed by `docs/ssot/http-middleware-wiring.md`.

Optional HTTP request identity preparation is owned by `Coretsia\Platform\Http\RequestId\RequestIdPolicy`.

`HttpKernel` invokes the policy after successful Kernel UnitOfWork begin and before entering the entire PSR-15 pipeline, including the selected outermost error boundary and response decorators.

`RequestIdPolicy` is a mandatory shared HTTP runtime dependency whose execution is controlled exclusively by `http.request_id.enabled`.

It does not implement PSR-15 middleware and MUST NOT participate in any of the nine middleware slots. No middleware priority, tag metadata, or catalog entry is reserved for request identity preparation.

`HttpKernel` coordinates the HTTP UnitOfWork and final-response completion after the full PSR-15 pipeline. Four dedicated, stateless HTTP-owned services operate outside all nine middleware slots: `HttpResponseFinalizer` applies the independently enabled Kernel-owned correlation response header, HTTP-owned request-id response header, CORS response headers and Vary, and configured security headers in that order, including exact request identity verification and consumption of the invocation-local `CorsRequestState`; `HttpRequestMetricsRecorder` records final-result metrics; `HttpAccessLogWriter` emits the bounded completion log through PSR-3; and `HttpRequestSpanRecorder` completes the request-local span. Metrics, logging, and span outcome attributes consume the finalized response status or fixed fatal outcome, never an intermediate middleware result or CORS admission outcome. These services are not PSR-15 middleware or a second observer pipeline. Exact wiring, execution, and error-boundary semantics remain specified by `docs/ssot/http-middleware-wiring.md`.

`SecurityHeadersPolicy` is a mandatory shared configuration dependency of `HttpResponseFinalizer`. Security-header application MUST operate outside all nine middleware slots and MUST NOT reserve a middleware priority, tag registration, or manual append-list entry.

When enabled, configured security headers MUST apply to every successfully returned pipeline response, including responses produced by the selected outermost error boundary. Security-header application MUST follow successful identity-header finalization and applicable CORS response-header application and Vary merging, and MUST precede final-response observability.

## Platform HTTP defaults policy

`platform/http/config/http.php` MUST contain only middleware shipped by `platform/http`.

Optional or external package middleware class strings MUST NOT be referenced by default inside `platform/http` config.

Optional packages MAY be documented in this catalog as conditional entries using this policy wording:

```text
if installed, it SHOULD register itself
```

Optional packages are responsible for their own registration, toggles, package config, DI providers, and runtime dependencies. The conditional wording above applies only to catalog entries that explicitly adopt it; owner-specific activation requirements MUST take precedence.

A future-only catalog reservation MUST NOT be registered merely because its package is installed or its module is selected.

## Noop-safe observability baseline

The runtime baseline is noop-safe.

The following services MUST be injectable and MUST NOT throw merely because no backend is configured or installed:

```text
Psr\Log\LoggerInterface
Coretsia\Contracts\Observability\Tracing\TracerPortInterface
Coretsia\Contracts\Observability\Metrics\MeterPortInterface
```

A `NullLogger` fallback is allowed.

No-op tracing and metrics implementations are allowed and expected.

Noop-safe behavior does not mean user code exceptions are swallowed.

For example, `TracerPortInterface::inSpan()` may re-throw the original throwable from the callback according to the tracing contract policy.

Observability implementations MUST preserve redaction policy even when implemented as no-op adapters.

## Context policy

Context access and context enrichment MUST remain safe and semantic. Runtime context reads MUST use `ContextAccessorInterface`; explicitly authorized mutations MUST use `ContextWriterInterface`. Both ports address the same shared Foundation-owned store and do not expand semantic key ownership.

Baseline context reads may use the following semantic keys:

```text
correlation_id
uow_id
uow_type
```

The following base context keys are written exclusively by Kernel runtime:

```text
correlation_id
uow_id
uow_type
```

HTTP middleware MUST NOT select, write, replace, or remove these Kernel-owned context values.

HTTP request context enrichment may use the following request-safe semantic keys:

```text
client_ip
scheme
host
path
user_agent
```

These keys are safe for in-process request context only.

They are not automatically safe for logs, metrics, spans, debug output, health output, generated artifacts, or error descriptor extensions.

Raw `path` MUST NOT be emitted to logs, metrics, span names, metric labels, public diagnostics, or generated artifacts.

If path-like information is needed for observability output, use:

```text
path_template
hash(value)
len(value)
```

and only when allowed by the owner policy.

The implemented optional HTTP ingress context key is:

```text
request_id
```

Its sole authorized HTTP runtime writer is:

```text
\Coretsia\Platform\Http\RequestId\RequestIdPolicy::class
```

This writer operates outside the PSR-15 middleware chain.

When enabled, request identity is established after successful Kernel UnitOfWork begin and before middleware execution. It remains independent of middleware-based HTTP context enrichment and Kernel-owned correlation identity.

The selected identifier MUST NOT be modified, replaced, or removed by subsequent middleware, terminal handlers, or lifecycle hooks.

Successful canonical Foundation reset MUST clear `request_id` together with all other UnitOfWork-local context values.

`request_id` MUST NOT be included in the generic middleware context-enrichment write allowance.

Middleware MAY read `request_id` through `ContextAccessorInterface` only when permitted by the ownership mapping defined in `docs/ssot/middleware-context-keys-map.md` and the responsible owner policy.

Permission to read request identity does not grant permission to export it to observability.

The owner-specific request identity policy is governed by:

```text
docs/ssot/http-middleware-wiring.md
```

The implemented optional HTTP response-format context key is:

```text
http_response_format
```

Its sole authorized runtime writer is:

```text
\Coretsia\Platform\Http\Middleware\ContentNegotiationMiddleware::class
```

Successful enabled negotiation MUST publish exactly one `json` or `html` value through `ContextWriterInterface` inside the active HTTP UnitOfWork and before downstream execution, including application routing when invoked.

Publication remains independent of HTTP request context enrichment and request identity preparation.

Disabled participation, earlier short-circuiting, and canonical strict rejection MUST NOT produce a negotiation context write.

The selected format MUST NOT contain raw Accept or query values, arbitrary format categories, or actual response representation metadata.

Successful canonical Foundation reset MUST clear `http_response_format` together with all other UnitOfWork-local context values.

The selected format MUST NOT become a global metric label or be added to canonical HTTP request-level span attributes or access-log fields.

The owner-specific selection and context publication policy is governed by:

```text
docs/ssot/http-middleware-wiring.md
docs/ssot/context-keys.md
docs/ssot/context-store.md
docs/ssot/context-lifecycle.md
docs/ssot/middleware-context-keys-map.md
```

The implemented Routing-owned context key is:

```text
path_template
```

`Coretsia\Platform\Routing\Runtime\CompiledRouter` is its sole authorized runtime writer through `ContextWriterInterface`. Matching through `RouterInterface` removes stale `PATH_TEMPLATE` at operation start and publishes the complete validated declared template only on success; a non-match leaves the key absent. Successful canonical Foundation reset clears the key. It MUST NOT be a metric label.

The HttpApp-owned `RouterMiddleware` integrates application route matching through the effective `RouterInterface`. `ActionDispatchMiddleware` consumes the request-local routing handoff and owns final application dispatch.

Neither middleware owns direct ContextKeys reads or writes. `CompiledRouter` remains the sole authorized runtime writer of `PATH_TEMPLATE`. Allowed-method enumeration MUST NOT mutate that key or emit additional routing observations.

The HttpApp routing handoff is an immutable request-local PSR-7 attribute, not a ContextKey. Middleware contribution registration and access to the handoff MUST NOT grant additional ContextStore mutation or diagnostic export permissions.

`CompiledRouter` and other Routing services are not PSR-15 middleware and MUST NOT be registered as middleware by this catalog.

See `docs/ssot/routing-artifact.md`, `docs/ssot/http-app-dispatch.md`, and `docs/ssot/middleware-context-keys-map.md`.

The following keys are reserved for safe use by responsible owner packages and do not imply implemented baseline writers:

```text
actor_id
tenant_id
```

Concrete `Coretsia\Contracts\Context\ContextKeys` constants are owned by the public context key registry.

Middleware catalog policy MUST reference only canonical keys declared by:

```text
docs/ssot/context-keys.md
Coretsia\Contracts\Context\ContextKeys
```

## Unit-of-work and reset discipline

Runtime owners MUST prevent unit-of-work-local mutable state from leaking across repeated runtime boundaries.

Stateful services MUST implement:

```text
Coretsia\Contracts\Runtime\ResetInterface
```

Stateful services MUST be tagged with:

```text
kernel.stateful
```

as the fixed enforcement marker.

Stateful services MUST also be discoverable through Foundation reset discovery.

The reserved default effective reset discovery tag is:

```text
kernel.reset
```

Runtime execution MUST NOT depend on `kernel.stateful`.

`kernel.stateful` exists for enforcement and gates.

Reset orchestration, ordering, error handling, diagnostics, and discovery are Foundation-owned.

The reusable global Pipeline is composed during canonical HTTP runtime construction before HTTP UnitOfWork execution.

Global middleware execution and invocation-local route-specific middleware composition and execution MUST remain inside the existing HTTP UnitOfWork.

HttpApp does not introduce another UnitOfWork, reset executor, executed-middleware registry, or package-owned reset contribution.

Route-specific lazy resolution by HttpApp MUST NOT filter independent canonical reset discovery. Middleware services retain their owner-local shared/non-shared lifecycle and existing reset obligations.

Before-UoW and after-UoW hook discovery use:

```text
kernel.hook.before_uow
kernel.hook.after_uow
```

Hook execution is Kernel-owned.

Hook implementations MUST NOT expose raw transport data, raw payloads, credentials, tokens, private customer data, or absolute local paths through diagnostics.

## Observability policy

The baseline canonical HTTP span is:

```text
http.request
```

The baseline canonical HTTP metrics are:

```text
http.request_total
http.request_duration_ms
```

Allowed labels for these baseline HTTP metrics are single-choice:

```text
method
status
outcome
```

HTTPS redirect-decision observability is separate from final HTTP request observability.

The canonical redirect-decision metric is:

```text
http.https_redirect_total
```

It MUST be a counter with exactly the `outcome` label and allowed values `redirected` and `skipped`.

Its enablement, completed-decision semantics, and redaction requirements are governed by `docs/ssot/observability.md`.

Maintenance-decision observability is separately owned by `platform/http` through `MaintenanceMiddleware`.

The canonical maintenance-decision metric is:

```text
http.maintenance_total
```

It MUST be a counter with exactly the `outcome` label and allowed values `served` and `bypassed`.

Maintenance-decision metrics and logs MUST remain independent of HTTPS redirect decisions and final HTTP request completion.

Completed-decision semantics, fixed log event identifiers, bounded producer-supplied fields, independent observability enablement, failure isolation, and redaction requirements are governed by `docs/ssot/observability.md`.

CORS decision observability is separately owned by `platform/http` through `CorsMiddleware`.

The canonical CORS decision span is:

```text
http.cors
```

The canonical CORS decision metrics are:

```text
http.cors.preflight_total
http.cors.blocked_total
```

The canonical blocked-decision warning event is `http.cors.blocked`.

CORS decision observations MUST remain independent of finalized HTTP request observability. A completed CORS admission decision MUST NOT establish the final HTTP response status or UnitOfWork outcome, duplicate canonical HTTP request observations, or introduce an additional request-completion lifecycle.

Exact span attributes and outcome vocabulary, metric types, counter deltas, labels, warning event and producer context, independent enablement, completed-decision semantics, failure isolation, and disclosure requirements are governed by `docs/ssot/observability.md`.

Method override decision observability is separately owned by `platform/http` through `MethodOverrideMiddleware`.

The canonical method override decision span is:

```text
http.method_override
```

The canonical method override decision metrics are:

```text
http.method_override.applied_total
http.method_override.invalid_total
```

The canonical invalid-decision warning event is `http.method_override.invalid`.

Method override decision observations MUST complete independently of downstream execution and final HTTP request completion. They MUST NOT establish the final HTTP status or UnitOfWork outcome, replace original transport method classification in request-level observations, or introduce another request-completion lifecycle.

Exact span lifecycle, outcome vocabulary, metric-specific labels, counter semantics, warning context, independent enablement, failure isolation, and disclosure requirements are governed by `docs/ssot/observability.md`.

Content negotiation decision observability is separately owned by `platform/http` through `ContentNegotiationMiddleware`.

The canonical content negotiation decision span is:

```text
http.negotiation
```

The canonical content negotiation decision metrics are:

```text
http.negotiation.selected_total
http.negotiation.not_acceptable_total
```

The canonical strict-rejection warning event is `http.negotiation.not_acceptable`.

Successful selection observations MUST complete after successful context publication and before downstream execution.

Content negotiation decision observations MUST remain independent of actual response representation, final HTTP status, UnitOfWork outcome, and canonical HTTP request completion.

They MUST NOT introduce another request-completion lifecycle, change original transport method classification, or disclose raw negotiation source values.

Exact span lifecycle, outcome vocabulary, metric-specific labels, counter semantics, warning context, independent enablement, failure isolation, and disclosure requirements are governed by `docs/ssot/observability.md`.

System-endpoint decision observability is separately owned by `platform/http` through `FallbackRouter` at the canonical terminal dispatch boundary.

The canonical system-endpoint decision metric is:

```text
http.system_endpoint_total
```

It MUST be a counter with exactly the `operation`, `status`, and `outcome` labels.

Metric enablement, bounded label combinations, completed-decision measurement boundaries, and isolated non-retried emission failures are governed by `docs/ssot/observability.md`.

Debug-decision observability is separately owned by `platform/http` through `DebugRouter` at the same terminal boundary. The canonical metric `http.debug_total` MUST be a counter with exactly `operation` (`headers`, `modules`, `config`, or `cache`) and `outcome` (`allowed` or `blocked`). The fixed PSR-3 warning event `http.debug.blocked` MUST contain only the bounded producer-supplied `operation` field.

The metric and warning MUST independently honor `http.metrics.enabled` and `http.access_log.enabled` with isolated non-retried emission failures. Debug decisions MUST NOT be duplicated through `http.system_endpoint_total`. Completed-decision semantics and disclosure policy are governed by `docs/ssot/http-system-endpoints.md` and `docs/ssot/observability.md`.

Terminal endpoint decisions MUST remain independent of middleware decision observations and final HTTP request completion. They MUST NOT introduce middleware registrations, additional request spans, completion events, or lifecycle hooks.

The global metric label allowlist remains:

```text
method
status
driver
operation
table
outcome
```

No new metric label keys are introduced by this document.

The following labels remain forbidden under the baseline policy:

```text
field
path
property
request_id
correlation_id
tenant_id
user_id
```

If cross-runtime metrics need to represent unit-of-work type, normalization MUST use the existing allowlisted label:

```text
uow_type -> operation
```

when safe and owner-approved.

Metric labels MUST be safe, bounded-cardinality scalar values.

Metric labels MUST NOT contain:

- raw path;
- raw query;
- headers;
- cookies;
- request body;
- response body;
- auth identifiers;
- session identifiers;
- tokens;
- raw SQL;
- profile payloads;
- arbitrary user identifiers;
- private customer data.

## Rate-limit observability policy

Early pre-application-identity throttling and application-identity-aware throttling are distinct middleware roles.

They MUST remain distinguishable in code, docs, tests, and runtime wiring.

This distinction MUST NOT introduce new metric label keys unless `docs/ssot/observability.md` is directly updated.

Any distinction between early and identity-aware rate limiting MUST be encoded through one of:

- metric name choice;
- event name;
- internal wiring;
- safe owner-defined diagnostics.

The distinction MUST NOT be encoded through forbidden or high-cardinality metric labels.

## Logging policy

HTTP access logging is structured and redaction-first.

An enabled `HttpAccessLogWriter` MAY emit one bounded HTTP completion record through the canonical PSR-3 `LoggerInterface` after `HttpKernel` finalizes the response. Access logging is not PSR-15 middleware and MUST NOT observe an intermediate middleware response.

`HttpsRedirectMiddleware` MUST use the existing PSR-3 logger for enabled redirect-decision logging under `http.access_log.enabled`. The fixed event `http.https_redirect.decided` contains only the bounded decision `outcome` and, for redirected decisions, the configured integer `status`.

Redirect-decision logs MUST NOT include raw URL data, Location values, request-derived authority values, or hashes or lengths derived from untrusted URL or query values. Redirect-decision logging MUST NOT be interpreted as final HTTP request-completion logging.

Access logs MUST NOT emit:

- raw path;
- raw query;
- headers;
- cookies;
- request body;
- response body;
- auth identifiers;
- session identifiers;
- tokens;
- raw SQL;
- secrets;
- private customer data;
- unsafe payloads.

If path-like information is needed, use:

```text
path_template
hash(value)
len(value)
```

Raw values MUST NOT be printed or logged.

Producers MUST prefer omission over unsafe emission.

## Error policy

This catalog introduces no exception taxonomy.

Error taxonomy is defined by `core/contracts` descriptor models and related contracts SSoTs.

Concrete error flow is runtime-owned by:

```text
platform/errors
```

HTTP problem-details rendering is owned by:

```text
platform/problem-details
```

Only when `platform.problem-details` is explicitly selected in a compatible HTTP target, its provider MUST contribute `HttpErrorHandlingMiddleware` to:

```text
http.middleware.system_pre
```

with exact priority `1000` and metadata `[]`. The tag identifier is `ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE`. This priority is reserved for the selected outermost error boundary, outside all HTTP response decorators. `platform/http` remains the owner of middleware execution, pipeline ordering, and tag metadata semantics defined by `docs/ssot/http-middleware-wiring.md`. Package installation alone MUST NOT activate `HttpErrorHandlingMiddleware`.

Problem Details participation remains optional for HTTP targets without HttpApp. Ordinary renderer enablement MUST NOT change target-local module activation, canonical middleware registration, or its actual outermost participation. The fixed emergency JSON response remains independent of ordinary renderer availability according to `docs/ssot/problem-details.md`.

Effective selection of `platform.http-app` requires the canonical `platform/problem-details` runtime dependency and actual outermost error-boundary participation.

The HTTP composition boundary MUST enforce the required canonical service id, slot, priority, empty metadata, and resolved error-boundary identity according to `docs/ssot/http-middleware-wiring.md`.

This catalog does not implement another error handler, exception mapper registry, or HTTP error renderer.

## Security and redaction policy

Runtime cross-cutting behavior MUST NOT leak:

- `.env` values;
- passwords;
- credentials;
- tokens;
- private keys;
- cookies;
- authorization headers;
- session identifiers;
- auth identifiers;
- request bodies;
- response bodies;
- raw payloads;
- raw SQL;
- profile payloads;
- private customer data;
- absolute local paths.

Allowed safe diagnostics MAY use:

```text
hash(value)
len(value)
safe ids
```

Safe ids MUST be explicitly non-sensitive, stable, and bounded-cardinality.

Safe derivations MUST NOT allow reconstruction of raw values.

Redaction MUST NOT be bypassed merely because a sink is internal.

## Canonical middleware catalog rules

The HTTP middleware catalog is single-choice.

A middleware class listed as `platform/http` owned is a baseline platform HTTP responsibility.

An implemented middleware class listed under an optional owner MAY be registered only by its owning package, subject to the owner's activation policy. A future-only reservation is not an implementation and MUST remain unregistered.

A single middleware class MUST NOT be auto-wired into both:

```text
http.middleware.system_pre
http.middleware.app_pre
```

Early rate limiting and identity-aware rate limiting MUST use distinct middleware classes and distinct config toggles.

Early rate limiting operates before application identity context is available. It executes after Kernel-owned base context creation and optional HTTP request identity preparation.

Identity-aware rate limiting is app-level and must run only after app-level identity context is available.

## Canonical baseline placement

Rate limit middleware placement is fixed.

`\Coretsia\Platform\Http\Middleware\EarlyRateLimitMiddleware::class` MAY be registered only into:

```text
http.middleware.system_pre
```

It MUST NOT be present in:

```text
http.middleware.system
http.middleware.system_post
http.middleware.app_pre
http.middleware.app
http.middleware.app_post
http.middleware.route_pre
http.middleware.route
http.middleware.route_post
```

Rationale:

Early anonymous, IP, and infrastructure throttling must happen before application identity context is available and before deeper application work is performed.

`\Coretsia\Platform\Http\Middleware\RateLimitMiddleware::class` MAY be registered only into:

```text
http.middleware.app_pre
```

It MUST NOT be present in:

```text
http.middleware.system_pre
http.middleware.system
http.middleware.system_post
http.middleware.app
http.middleware.app_post
http.middleware.route_pre
http.middleware.route
http.middleware.route_post
```

Rationale:

Identity-aware throttling must run after application-level identity context is available.

## Slot: `http.middleware.system_pre`

System-pre middleware runs before the main system, application, and route middleware stages.

### Platform HTTP baseline entries

| priority | owner package_id | middleware class                                                           | registration / metadata                        |
|----------|------------------|----------------------------------------------------------------------------|------------------------------------------------|
| `940`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\TraceContextMiddleware::class`         | `['toggle' => 'http.tracing.enabled']`         |
| `910`    | `platform/http`  | `\Coretsia\Platform\Http\Maintenance\MaintenanceMiddleware::class`         | `['toggle' => 'http.maintenance.enabled']`     |
| `890`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\TrustedProxyMiddleware::class`         | `['toggle' => 'http.proxy.enabled']`           |
| `880`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\RequestContextMiddleware::class`       | `['toggle' => 'http.context.enrich.enabled']`  |
| `870`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\TrustedHostMiddleware::class`          | `['toggle' => 'http.hosts.enabled']`           |
| `860`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\HttpsRedirectMiddleware::class`        | `['toggle' => 'http.https_redirect.enabled']`  |
| `850`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\CorsMiddleware::class`                 | `['toggle' => 'http.cors.enabled']`            |
| `840`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\RequestBodySizeLimitMiddleware::class` | `[]`                                           |
| `830`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\MethodOverrideMiddleware::class`       | `['toggle' => 'http.method_override.enabled']` |
| `820`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\ContentNegotiationMiddleware::class`   | `['toggle' => 'http.negotiation.enabled']`     |
| `810`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\JsonBodyParserMiddleware::class`       | `['toggle' => 'http.request.json.enabled']`    |
| `800`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\FormBodyParserMiddleware::class`       | `['toggle' => 'http.request.form.enabled']`    |
| `790`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\EarlyRateLimitMiddleware::class`       | future-only; not registered                    |
| `580`    | `platform/http`  | `\Coretsia\Platform\Http\Debug\DebugEndpointsMiddleware::class`            | future-only; not registered                    |

The priority-`580` reservation does not implement or activate terminal debug endpoints. Their canonical terminal services MUST NOT occupy this reservation or participate in any middleware slot.

### Optional package entries

Optional package entries MUST NOT be referenced by `platform/http` defaults.

Each optional owner MUST follow the activation policy in its catalog row. `platform.problem-details` requires explicit target-local selection in a compatible HTTP target; installation alone MUST NOT register its middleware. Future-only catalog reservations MUST remain unregistered.

| priority | owner package_id           | middleware class                                                                       | registration                                              |
|----------|----------------------------|----------------------------------------------------------------------------------------|-----------------------------------------------------------|
| `1000`   | `platform/problem-details` | `\Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware::class` | only when explicitly selected in a compatible HTTP target |
| `600`    | `platform/health`          | `\Coretsia\Platform\Health\Http\Middleware\HealthEndpointsMiddleware::class`           | if installed, it SHOULD register itself                   |
| `590`    | `platform/metrics`         | `\Coretsia\Platform\Metrics\Http\Middleware\MetricsEndpointMiddleware::class`          | reserved; MUST NOT register in baseline                   |

The priority `590` `MetricsEndpointMiddleware` entry is a documentation-only reservation owned by `platform/metrics` for its future recording-capable HTTP integration. That future implementation owns the endpoint, its registration, and its lifecycle; the stateless noop metrics baseline does not implement them.

The reserved middleware MUST NOT be created or registered while only `DefaultMeter` and `NullMetricsRenderer` are available. Neither installation of `coretsia/platform-metrics` nor explicit selection of `platform.metrics` activates the reserved slot, an HTTP route, a metrics endpoint, or a collector/exporter.

## Slot: `http.middleware.system`

This slot is reserved.

It is empty by default.

## Slot: `http.middleware.system_post`

System-post middleware runs after the system and application processing stage according to owner pipeline semantics.

### Platform HTTP baseline entries

| priority | owner package_id | middleware class                                                      | registration                |
|----------|------------------|-----------------------------------------------------------------------|-----------------------------|
| `900`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\CacheHeadersMiddleware::class`    | future-only; not registered |
| `800`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\EtagMiddleware::class`            | future-only; not registered |
| `700`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\CompressionMiddleware::class`     | future-only; not registered |

### Optional package entries

Optional package entries MUST NOT be referenced by `platform/http` defaults.

If installed, each optional owner SHOULD register itself.

| priority | owner package_id     | middleware class                                                                 | registration                                      |
|----------|----------------------|----------------------------------------------------------------------------------|---------------------------------------------------|
| `650`    | `platform/streaming` | `\Coretsia\Platform\Streaming\Http\Middleware\DisableBufferingMiddleware::class` | if installed, it SHOULD register itself           |
| `500`    | `devtools/dev-tools` | `\Coretsia\Devtools\DevTools\Http\Middleware\DebugbarMiddleware::class`          | if installed, dev-only, it SHOULD register itself |

## Slot: `http.middleware.app_pre`

Application-pre middleware runs before main application middleware and after system-pre middleware.

This slot is where identity-aware app-level middleware may run.

### Platform HTTP baseline entries

| priority | owner package_id | middleware class                                                | registration                                      |
|----------|------------------|-----------------------------------------------------------------|---------------------------------------------------|
| `150`    | `platform/http`  | `\Coretsia\Platform\Http\Middleware\RateLimitMiddleware::class` | future-only; identity-aware `app_pre` reservation |

### Optional package entries

Optional package entries MUST NOT be referenced by `platform/http` defaults.

If installed, each optional owner SHOULD register itself.

| priority | owner package_id     | middleware class                                                                | registration                            |
|----------|----------------------|---------------------------------------------------------------------------------|-----------------------------------------|
| `500`    | `enterprise/tenancy` | `\Coretsia\Enterprise\Tenancy\Http\Middleware\TenantContextMiddleware::class`   | if installed, it SHOULD register itself |
| `350`    | `platform/async`     | `\Coretsia\Platform\Async\Http\Middleware\RequestTimeoutMiddleware::class`      | if installed, it SHOULD register itself |
| `300`    | `platform/session`   | `\Coretsia\Platform\Session\Http\Middleware\SessionMiddleware::class`           | if installed, it SHOULD register itself |
| `200`    | `platform/auth`      | `\Coretsia\Platform\Auth\Http\Middleware\AuthMiddleware::class`                 | if installed, it SHOULD register itself |
| `100`    | `platform/security`  | `\Coretsia\Platform\Security\Http\Middleware\CsrfMiddleware::class`             | if installed, it SHOULD register itself |
| `80`     | `platform/uploads`   | `\Coretsia\Platform\Uploads\Http\Middleware\MultipartFormDataMiddleware::class` | if installed, it SHOULD register itself |
| `50`     | `platform/inbox`     | `\Coretsia\Platform\Inbox\Http\Middleware\IdempotencyKeyMiddleware::class`      | if installed, it SHOULD register itself |

## Slot: `http.middleware.app`

Application middleware is the main application-level middleware slot.

Ordinary application middleware retains its canonical effective participation and ordering before and after application route matching.

### Optional package entries

Optional package entries MUST NOT be referenced by `platform/http` defaults.

| priority | owner package_id    | middleware class                                                | registration / metadata                         |
|----------|---------------------|-----------------------------------------------------------------|-------------------------------------------------|
| `100`    | `platform/http-app` | `\Coretsia\Platform\HttpApp\Middleware\RouterMiddleware::class` | only when `platform.http-app` is selected; `[]` |

The exact service id is `Coretsia\Platform\HttpApp\Middleware\RouterMiddleware::class`.

The canonical code-level tag identifier is `ReservedTags::HTTP_MIDDLEWARE_APP`.

`RouterMiddleware` is the non-terminal application matching contribution. It MUST delegate successful matches and explicit reserved-path handoffs through the remaining global middleware without resolving or invoking application actions.

Its participation requires effective selection of `platform.http-app` and the canonical paired `ActionDispatchMiddleware` contribution.

Package installation alone MUST NOT activate this contribution.

Canonical paired participation, role validation, guarded execution, and final dispatch placement are governed by `docs/ssot/http-middleware-wiring.md`.

## Slot: `http.middleware.app_post`

This slot is reserved.

It is empty by default.

## Slot: `http.middleware.route_pre`

This slot contains ordinary global request-phase middleware entered after the application slot and before the main route slot.

The `platform/http` defaults contain no manual entries for this slot.

Effective tagged and manually appended middleware MAY participate according to the canonical HTTP composition policy.

Successful application route matching MUST preserve this slot's effective participation. The slot is not a matched-route-only middleware selection mechanism.

Route-specific middleware selection belongs to HttpApp and MUST NOT replace the global `route_pre` slot.

## Slot: `http.middleware.route`

This slot contains ordinary global route-phase middleware and, when HttpApp participates, the canonical final application action dispatch contribution.

The `platform/http` defaults contain no manual entries for this slot.

Ordinary effective tagged and manually appended route middleware retain their canonical participation and ordering.

### Optional package entries

Optional package entries MUST NOT be referenced by `platform/http` defaults.

| priority | owner package_id    | middleware class                                                        | registration / metadata                         |
|----------|---------------------|-------------------------------------------------------------------------|-------------------------------------------------|
| `-1000`  | `platform/http-app` | `\Coretsia\Platform\HttpApp\Middleware\ActionDispatchMiddleware::class` | only when `platform.http-app` is selected; `[]` |

The exact service id is `Coretsia\Platform\HttpApp\Middleware\ActionDispatchMiddleware::class`.

The canonical code-level tag identifier is `ReservedTags::HTTP_MIDDLEWARE_ROUTE`.

`ActionDispatchMiddleware` is the canonical final effective route contribution.

It MUST execute after all ordinary effective tagged and manually appended route middleware, including tagged contributions whose numerical priorities are lower than `-1000`.

This final placement is an HTTP-owned execution-role rule and MUST NOT change Foundation's canonical tag discovery ordering.

Its participation requires effective selection of `platform.http-app` and the canonical paired `RouterMiddleware` contribution. Package installation alone MUST NOT activate this contribution.

The dispatcher consumes the validated request-local routing handoff. For matched application routes, it executes the admitted invocation-local route-specific middleware sequence before action invocation. For reserved-path handoffs, it delegates to the existing HTTP-owned terminal.

Canonical paired participation, resolved role validation, final dispatch placement, and guarded continuation policy belong to `docs/ssot/http-middleware-wiring.md`.

Route-specific middleware admission and concrete application action dispatch belong to `docs/ssot/http-app-dispatch.md`.

## Slot: `http.middleware.route_post`

This slot contains ordinary global PSR-15 response decorators.

The `platform/http` defaults contain no manual entries for this slot.

Effective middleware in this slot enters before the request-phase middleware, including before application route matching, according to the canonical outer-to-inner HTTP topology.

Global route-post middleware is not selected by a matched route and MUST NOT be treated as matched-route-only middleware.

Route-specific response decorators participate through the ordered invocation-local middleware sequence selected by HttpApp.

Canonical response decoration and unwind semantics belong to `docs/ssot/http-middleware-wiring.md`.

## Opt-in middleware

The following middleware MUST NOT be auto-wired by default:

```text
\Coretsia\Platform\Auth\Http\Middleware\RequireAuthMiddleware::class
\Coretsia\Platform\Auth\Http\Middleware\RequireAbilityMiddleware::class
```

These middleware classes are owned by:

```text
platform/auth
```

They are route or policy opt-in concerns and must be registered only through explicit owner-approved mechanisms.

They MUST NOT be platform HTTP defaults.

## Optional owner policy

Optional package catalog entries are non-binding for `platform/http`.

An optional owner MAY register its implemented middleware only when the activation policy in its catalog row is satisfied. A documentation-only reservation is not sufficient for registration; this includes the inactive `platform/metrics` priority `590` entry.

An optional owner MUST obey:

- the canonical slot taxonomy;
- tag registry ownership;
- centralized Coretsia-reserved DI tag identifier usage through `Coretsia\Foundation\Tag\ReservedTags`;
- observability redaction law;
- config roots ownership;
- package dependency rules;
- no raw secrets or PII output;
- deterministic ordering rules defined by the owning discovery mechanism.

Optional owners MUST NOT require `platform/http` to reference their middleware class strings in its defaults.

Middleware-producing packages MUST register their own executable middleware services and contributions through Foundation declarative DI.

Optional ownership does not grant access to HTTP-internal composition services or transfer middleware implementation, context, observability, configuration, or reset responsibilities to `platform/http`.

The canonical HttpApp matching and dispatch contributions are optional for HTTP targets as a whole, but both are mandatory when `platform.http-app` is enabled in the effective target module plan.

The required outermost Problem Details boundary is part of that effective composition contract.

The HTTP composition boundary owns validation and execution of these roles. It MUST NOT register substitute owner-package implementations or introduce reverse package dependencies.

## Config policy

This catalog introduces no config roots or keys.

The HTTP config root is already reserved by:

```text
docs/ssot/config-roots.md
```

with owner:

```text
platform/http
```

Possible config keys referenced by this catalog are owner-policy references only.

They do not create config defaults or rules through this catalog.

Concrete config defaults and rules remain owned by the corresponding runtime packages.

## Artifact policy

This catalog introduces no artifacts.

Concrete artifacts remain owned by their respective runtime packages.

Examples:

```text
core/kernel
platform/routing
```

A compiled artifact MAY materialize middleware slot lists for runtime consumption.

Such an artifact MUST NOT redefine:

- HTTP middleware slot taxonomy;
- package ownership;
- tag ownership;
- optional package registration policy;
- redaction rules.

Generated artifacts MUST NOT contain secrets, credentials, tokens, cookies, raw request data, raw SQL, private customer data, or unsafe diagnostics.

## Gates and verification policy

This catalog expects existing CI rails to run:

```text
tools/gates/cross_cutting_contract_gate.php
```

Referenced owner-package tests are evidence inputs for this coordination policy.

They are not owned by this catalog.

Owner-package verification evidence includes:

```text
packages/core/contracts/tests/Contract/ContextKeysAreStableContractTest.php
packages/platform/http/tests/Unit/RequestIdPolicyTest.php
packages/platform/http/tests/Unit/HttpResponseFinalizerTest.php
packages/platform/http/tests/Contract/SecurityHeadersDeterministicOrderContractTest.php
packages/platform/http/tests/Integration/HttpsRedirectRespectsProxySchemeTest.php
packages/platform/http/tests/Contract/MiddlewareCatalogPriorityAndSlotLockTest.php
packages/platform/http/tests/Unit/MethodOverridePolicyDefaultsAreSafeTest.php
packages/platform/http/tests/Integration/MethodOverrideAppliesBeforeRoutingTest.php
packages/platform/http/tests/Integration/InvalidMethodOverrideTriggersCanonicalErrorFlowTest.php
packages/platform/http/tests/Integration/ConflictingMethodOverrideSourcesTriggerCanonicalErrorFlowTest.php
packages/platform/http/tests/Unit/NegotiationPolicyDeterministicSelectionTest.php
packages/platform/http/tests/Integration/NegotiationSetsContextFormatTest.php
packages/platform/http/tests/Integration/StrictAcceptTriggersCanonicalErrorFlowTest.php
packages/platform/http/tests/Integration/MaintenanceEnabledReturns503ForNonBypassedRoutesTest.php
packages/platform/http/tests/Integration/AliveEndpointBypassesMaintenanceTest.php
packages/platform/http/tests/Integration/SecurityHeadersAppliedToAllResponsesTest.php
packages/platform/http/tests/Integration/RequestIdLifecycleIntegrationTest.php
packages/platform/http/tests/Integration/HttpKernelInvokesKernelRuntimeUowHooksTest.php
packages/platform/tracing/tests/Contract/W3CPropagationDeterministicContractTest.php
packages/platform/metrics/tests/Contract/CrossCuttingNoopDoesNotThrowTest.php
packages/platform/logging/tests/Integration/CorrelationIdIsAlwaysPresentInLogsTest.php
```

Those tests are reference-only here.

They MUST be owned and maintained by their respective packages.

## Runtime acceptance scenario

When a target with `platform.http` explicitly selected successfully completes an HTTP invocation through `HttpKernel`, including successful canonical reset:

1. Kernel runtime successfully begins the HTTP UnitOfWork and establishes its base context;
2. `HttpKernel` invokes its mandatory shared `RequestIdPolicy`, which establishes HTTP request identity when enabled, independently of middleware participation; when the mandatory shared `CorsPolicy` is enabled, `HttpKernel` also creates a fresh invocation-local `CorsRequestState` using the original transport method and attaches it to the immutable pipeline request before entering the entire PSR-15 pipeline;
3. the selected priority-`1000` error boundary, mandatory when HttpApp is enabled and otherwise optional, wraps the response decorators and request-phase chain;
4. `system_post`, `app_post`, and `route_post` decorators remain effective for ordinary returned short-circuit responses;
5. implemented `system_pre` middleware participates according to its canonical tag metadata and validated feature toggles; `MaintenanceMiddleware` at priority `910` evaluates application-local runtime state before trusted-proxy, request-context, trusted-host, HTTPS redirect, CORS admission, and request-body processing, short-circuiting active or unavailable maintenance state with an HTTP `503` response except for the exact `/_alive` downstream bypass; when request processing reaches enabled and eligible `HttpsRedirectMiddleware`, it may short-circuit with a response constructed through the canonical PSR-17 response factory; enabled `CorsMiddleware` performs admission before request-body processing, returns a bodyless HTTP `204` for an admitted preflight, delegates admitted non-preflight and Origin-less requests, or propagates the canonical blocked-admission exception; requests that continue receive unconditional body-size admission, followed by independently enabled method override at priority `830`, content negotiation at priority `820`, JSON parsing at priority `810`, and URL-encoded form parsing at priority `800`; method override preserves preceding admission decisions and supplies the effective method to downstream routing; content negotiation preserves preceding admission and method override decisions, publishes the selected preferred response format before downstream execution, or propagates canonical strict rejection before body parsing and application matching; maintenance, redirect, CORS, method override, and content negotiation decisions are observed independently of final HTTP request completion;
6. `HttpResponseFinalizer` applies the enabled Kernel-owned correlation response-header policy before the independently enabled HTTP-owned request-id response-header policy, consumes the same invocation-local `CorsRequestState` to remove owned CORS headers, apply eligible admitted headers, and merge Vary when CORS is enabled, and then applies independently enabled security headers after the complete pipeline;
7. request-id response-header application requires exact equality between the initially selected identifier and the current owner-local context identity;
8. `HttpRequestMetricsRecorder`, `HttpAccessLogWriter`, and `HttpRequestSpanRecorder` consume the completed HTTP result and the original transport method classification through the existing noop-safe ports;
9. disabled optional request identity, security-header, maintenance, HTTPS redirect, CORS, method override, content negotiation, JSON parsing, URL-encoded form parsing, and observability policies do not change their declarative service registrations or introduce additional middleware;
10. future-only rate limiting and other middleware reservations remain unregistered until their owning implementations exist;
11. raw path, raw query, headers, cookies, body, auth/session ids, tokens, raw SQL, secrets, and PII are not logged or exported;
12. selected request identifiers and rejected upstream values are not exported through HTTP completion observability;
13. Kernel runtime executes eligible after-UoW lifecycle handling and canonical Foundation reset;
14. successful reset clears all UnitOfWork-local context, including the optional `request_id` and `http_response_format`;
15. context, UnitOfWork-local state, selected response formats, and invocation-local CORS decisions do not leak across the verified repeated runtime boundaries;
16. concrete proof is provided by the owning runtime packages.

When `platform.http-app` is selected, the same canonical HTTP invocation MUST additionally preserve the following composition invariants:

- the matching and dispatch middleware roles participate as the exact canonical pair;
- canonical Problem Details middleware occupies the actual outermost effective position;
- successful application matching delegates through the remaining ordinary global app, route_pre, and route middleware;
- final action dispatch follows every ordinary effective route contribution;
- matched application routes execute the admitted ordered route-specific middleware sequence through the public guarded HTTP Pipeline;
- reserved-path handoffs delegate to the existing HTTP-owned terminal without application action execution;
- ordinary short-circuits retain precedence over downstream execution;
- all subsequent guarded delegations preserve the original routing handoff and protected routing inputs;
- application action execution and route-specific middleware do not introduce another HTTP completion or reset lifecycle.

This scenario is expected runtime policy. Package installation alone does not select `platform.http` or make an HTTP front controller available.

## What this catalog MUST NOT create

This catalog MUST NOT create or modify:

```text
packages/platform/http/config/http.php
packages/platform/http/config/rules.php
packages/platform/http/src/**
packages/platform/logging/src/**
packages/platform/tracing/src/**
packages/platform/metrics/src/**
packages/platform/problem-details/src/**
packages/core/foundation/src/**
packages/core/kernel/src/**
packages/applications/skeleton/**
```

It MUST NOT implement:

- HTTP middleware classes;
- HTTP pipeline builder;
- runtime tag discovery;
- Foundation reset orchestration;
- Kernel hook execution;
- tracing backend;
- metrics backend;
- logging backend;
- problem-details middleware;
- health endpoint middleware;
- route middleware;
- auth middleware;
- session middleware;
- tenancy middleware;
- generated artifacts;
- business features.

## Non-goals

This SSoT does not define:

- concrete HTTP runtime implementation;
- concrete middleware class implementation;
- routing implementation;
- route collection implementation;
- HTTP app implementation;
- session implementation;
- auth implementation;
- tenancy implementation;
- uploads implementation;
- inbox implementation;
- problem-details renderer;
- health endpoint implementation;
- metrics endpoint implementation;
- tracing backend implementation;
- logging backend implementation;
- config defaults;
- config validation rules;
- DI provider implementation;
- compiled middleware artifact schema;
- application-template config;
- exception taxonomy;
- new metric labels.

## Cross-references

- [SSoT Index](./INDEX.md)
- [HTTP Middleware Wiring SSoT](./http-middleware-wiring.md)
- [HTTP Application Dispatch SSoT](./http-app-dispatch.md)
- [DI Tags and Middleware Ordering SSoT](./di-tags-and-middleware-ordering.md)
- [Runtime Container Definitions SSoT](./runtime-container-definitions.md)
- [HTTP System Endpoints SSoT](./http-system-endpoints.md)
- [Context Keys SSoT](./context-keys.md)
- [Context Store SSoT](./context-store.md)
- [Context Lifecycle SSoT](./context-lifecycle.md)
- [Routing Artifact SSoT](./routing-artifact.md)
- [Middleware → ContextKeys map](./middleware-context-keys-map.md)
- [Tag Registry](./tags.md)
- [Config Roots Registry](./config-roots.md)
- [Observability Naming, Metrics Catalog, and Labels Allowlist](./observability.md)
- [Observability and Errors SSoT](./observability-and-errors.md)
- [UoW and Reset Contracts SSoT](./uow-and-reset-contracts.md)
- [Packaging strategy](../architecture/PACKAGING.md)
- [Compile-time package dependencies](../architecture/DEPENDENCIES.md)
