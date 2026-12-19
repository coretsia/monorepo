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

# ADR-0045: Method override middleware

```yaml
adrVersion: 1
status: pre-accepted
owner: platform/http
```

## Context

An HTTP application may need to accept a transport request using one method while matching and dispatching a route using another method. Method tunneling requires an explicit, deterministic policy because accepting ambiguous sources or changing the method after matching can alter application routing and security decisions.

Maintenance, trusted ingress, HTTPS redirect, CORS admission, and request-body size admission have their own execution boundaries. Method replacement must respect those decisions rather than repeat admission or use a new method to bypass a completed restriction. The original transport method also remains significant to HTTP request-level observability.

HTTP owns PSR-15 composition, package-specific request policies, and HTTP exception classification. Foundation owns declarative service registration and tagged discovery. Kernel owns UnitOfWork and reset orchestration. Method override must reuse these boundaries without transferring routing, body parsing, error rendering, or request lifecycle ownership.

This ADR records the architectural decisions for method override. Exact configuration, source interpretation, resource limits, request mutation, and failure contracts are defined by `docs/ssot/http-middleware-wiring.md`. The middleware catalog and observability SSoT remain authoritative for placement and decision observation contracts.

## Decision

### Decision 1: Apply method override inside the canonical HTTP pipeline

`platform/http` owns the immutable `MethodOverridePolicy` and PSR-15 `MethodOverrideMiddleware`.

The middleware participates through the canonical contribution:

```text
Service:  Coretsia\Platform\Http\Middleware\MethodOverrideMiddleware
Tag:      http.middleware.system_pre
Priority: 830
Metadata: ['toggle' => 'http.method_override.enabled']
```

`HttpServiceProvider` declares the contribution through `ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE`. Foundation `TagRegistry` retains deterministic discovery ordering; HTTP retains effective middleware selection, toggle admission, and manual append deduplication.

Maintenance, trusted-proxy interpretation, request-context enrichment, trusted-host validation, HTTPS redirect at priority `860`, CORS admission at `850`, and unconditional request-body size admission at `840` precede method override. Content negotiation at `820`, JSON parsing at `810`, URL-encoded form parsing at `800`, and application matching follow it.

Earlier short-circuit responses and Throwables retain their canonical precedence. Method override does not execute on requests that do not reach its middleware.

Method override is disabled by default. Registration remains independent of feature enablement. Manually appending disabled middleware does not activate the policy; it delegates the unchanged request without inspecting override sources or producing method override observations.

### Decision 2: Separate configuration structure from immutable semantic policy

The HTTP package owns `http.method_override.*` within the canonical `http` configuration root. The effective target-local configuration is validated through the canonical configuration system, independently of feature enablement. Source names, method-list uniqueness, and the semantic allowlist are validated by the immutable policy, not by another configuration engine or validator registry.

`HttpServiceProvider` declares one shared policy through `HttpServiceFactory::methodOverridePolicy()`, using the effective `ConfigRepositoryInterface`. It declares one shared middleware with mandatory explicit constructor dependencies, including the same shared `CorsPolicy` and `HttpsRedirectPolicy` used by their respective HTTP consumers, the canonical tracer, meter, and PSR-3 logger, and the validated proxy and observability settings.

Source and compiled containers preserve equivalent definitions, effective configuration, tag metadata, and shared dependency identities within their respective container instances.

Semantic validation executes whenever a policy is resolved, independently of its enablement. Selected method override middleware resolves its mandatory policies during canonical pipeline construction before HTTP UnitOfWork execution. This includes the shared HTTPS redirect policy even when HTTPS redirect is disabled. Invalid semantic configuration prevents that resolution. Unselected policies are not eagerly resolved solely for semantic validation when no selected middleware or explicitly resolved service requires them.

No additional configuration root, reserved tag, service registry, or artifact is introduced.

### Decision 3: Use opt-in sources and restrict original and target methods

The default policy is enabled only through explicit configuration. When enabled with the defaults, it accepts the configured header `X-Http-Method-Override` for an exact original `POST` request, with target methods restricted to `PUT`, `PATCH`, and `DELETE`.

The query source, named `_method` by default, requires independent explicit enablement. Request-body and parsed-body sources are not supported. Method override remains independent of body-parser enablement.

Relaxing the original-POST restriction admits only exact original `POST`, `PUT`, `PATCH`, and `DELETE` methods. It does not admit arbitrary HTTP methods. Original-method eligibility precedes source inspection; the policy neither repairs nor normalizes the original method.

An empty configured target allowlist denies every override target. Disabling both sources is a valid no-override policy. Exact default keys, configuration grammars, and supported vocabulary remain governed by the HTTP wiring SSoT.

### Decision 4: Reject ambiguous source representations and conflicting targets

`MethodOverridePolicy` resolves the enabled sources without mutating the request. Header admission consumes the separate PSR-7 field values and rejects ambiguous or malformed representations rather than concatenating, repairing, or partially accepting them.

Query admission uses only the original encoded URI query. `MethodOverridePolicy` reuses the stateless package-internal `SingleQueryParameterReader` shared with content negotiation for query parameter name validation and bounded single-parameter selection. Fixed byte and segment limits, one-time URL decoding, exact parameter-name comparison, and rejection of malformed inspected names, repeated selected parameters, bracketed selected parameter names, and invalid selected values prevent ambiguous interpretation.

An absent query source is represented by the reader's `null` result. Its `false` result causes `InvalidMethodOverrideException::invalid()`. A returned string is subject to the existing method normalization and configured target allowlist.

The shared reader owns bounded query interpretation only. Unrelated values remain undecoded; neither the reader nor the policy reconstructs the query, produces a generic parameter map, consumes parsed query parameters, or reuses request-body decoder semantics. Method override retains its source admission and invalid-source semantics independently of content negotiation.

A valid override token is normalized to its canonical ASCII uppercase representation and checked against the configured target allowlist. Present enabled sources must independently resolve to valid targets. Identical normalized targets establish one decision; conflicting targets or a malformed enabled source cause rejection. Neither source has precedence over the other.

Disabled sources do not participate. Absent sources, ineligible original methods, and a target identical to the original method require no mutation. Exact source-processing rules and limits are defined by `docs/ssot/http-middleware-wiring.md`.

### Decision 5: Preserve preceding admission through shared policy checks

CORS admission uses the original transport method and remains exclusively owned by CORS. For a non-null override target, enabled CORS and the presence of Origin require exact target-method membership through the shared `CorsPolicy::allowsMethod()` API. This check does not repeat Origin evaluation or change a completed admission decision or its preflight classification.

The shared `HttpsRedirectPolicy::effectiveScheme()` API owns effective scheme interpretation for both HTTPS redirect and method override. It preserves canonical trusted-proxy attribute precedence and uses the supplied request URI for direct scheme fallback. When HTTPS redirect is enabled and the effective scheme is `http`, method override rejects a target admitted by `HttpsRedirectPolicy::allowsMethod()`. It neither constructs a redirect nor repeats redirect eligibility and destination construction.

Failure of an applicable preservation check rejects the override before request mutation or downstream delegation. Already enforced maintenance, trusted-host, CORS, HTTPS redirect, request-context, and body-size admission remain authoritative.

Completed allowed CORS admission remains available to the existing response finalizer, including when an invalid override is rendered through the selected canonical error boundary.

Method override does not establish authentication, application authorization, CSRF protection, or transport security. Query-source activation must account for URL-based method tunneling and application and intermediary policies that distinguish transport and effective methods.

### Decision 6: Replace only the request method before canonical application matching

The middleware applies a valid non-null target through immutable PSR-7 `withMethod()` replacement and delegates exactly once after a successful decision. A null decision delegates the unchanged request. No URI, request target, source representation, header collection, body stream, parsed-body data, or other request field is removed or rewritten to implement the override.

`RouterMiddleware` consumes the resulting effective request method at the canonical application matching boundary. `RouteDispatchState` captures that same method with the existing encoded path and host. Guarded continuation enforcement protects the captured routing inputs and handoff identity after matching. Application dispatch does not resolve override sources again or restore the transport method.

`HttpKernel` retains the bounded classification of the original transport method for canonical request-level observations. Routing and action execution consume the effective method at their respective boundaries.

### Decision 7: Reuse canonical exception mapping and optional HTTP error rendering

`InvalidMethodOverrideException` represents deterministic invalid decisions using the fixed error code `CORETSIA_HTTP_METHOD_OVERRIDE_INVALID` and reason `http-method-override-invalid`.

The existing `HttpExceptionMapper` maps it to the canonical safe descriptor with `ErrorSeverity::Error`, HTTP hint `400`, and empty extensions. The mapper remains the single HTTP package-owned `ReservedTags::ERROR_MAPPER` contribution at priority `100` with metadata `[]`.

Invalid override decisions do not delegate. Unexpected PSR-7 and infrastructure failures retain their original Throwable classification, and downstream Throwables propagate unchanged. The policy and middleware neither normalize exceptions nor construct replacement error responses.

Canonical error normalization and reporting belong to `platform/errors`. The explicitly selected compatible Problem Details boundary owns HTTP adaptation and rendering. Without that boundary, an uncaught invalid override exception propagates through canonical fatal HTTP completion.

### Decision 8: Keep method override decision observations independent of HTTP completion

`MethodOverrideMiddleware` owns the decision span `http.method_override`, the counters `http.method_override.applied_total` and `http.method_override.invalid_total`, and the fixed PSR-3 warning `http.method_override.invalid`. It consumes the canonical observability ports and logger with the existing independently validated HTTP tracing, metrics, and access-log toggles.

The decision distinguishes successful replacement, no replacement required, canonical invalid override, and unexpected processing failure. Observations complete before downstream delegation or primary Throwable propagation and remain independently failure-isolated. Noop bindings require no special execution path.

The middleware does not observe a downstream response or Throwable as a new method override decision. An invalid-decision HTTP hint is not the finalized HTTP response status. Final request observations and lifecycle outcome remain coordinated by `HttpKernel` and Kernel.

Exact span lifecycle, outcome vocabulary, metric names, bounded labels, warning context, and disclosure and failure-isolation rules remain governed by `docs/ssot/observability.md`.

### Decision 9: Preserve invocation isolation and Kernel lifecycle ownership

The shared policy and middleware retain only immutable configuration and dependencies. Requests, decisions, and span handles remain invocation-local.

Method override uses no ContextStore reads or writes, new ContextKeys, request handoff attributes, shared request-decision registry, or reset registration. Neither raw sources nor rejected method tokens, query strings, bodies, hashes, lengths, or arbitrary Throwable diagnostics become method override-specific telemetry or public error data.

Kernel retains UnitOfWork begin, completion, context lifecycle, and reset orchestration. HTTP retains canonical request preparation and final-response completion. No independent lifecycle boundary or observer pipeline is introduced.

## Consequences

### Positive consequences

- opt-in method replacement is deterministic and occurs before canonical application matching;
- independent source enablement, strict source agreement, and bounded query interpretation reject ambiguous method tunneling;
- preceding admission decisions remain authoritative without a second policy evaluator;
- source and compiled containers preserve shared policy identity and equivalent semantic validation;
- immutable method replacement preserves request data, canonical routing handoff, and original transport request observations;
- invalid decisions use canonical error normalization and optional rendering, with independent bounded observability;
- shared services require no request-state retention or additional lifecycle handling.

### Trade-offs

- clients must explicitly opt into method tunneling, and ambiguous or malformed representations are rejected rather than repaired;
- query-source enablement requires deployment consideration of URL exposure and method-dependent security policies;
- some syntactically valid targets remain disallowed by earlier admission restrictions;
- method override participation requires resolution of its mandatory shared HTTPS redirect policy even when redirect execution is disabled;
- application authorization remains necessary for the effective route and method.

## Rejected alternatives

### Select a preferred source when both sources are present

Implicit header or query precedence would allow one valid value to conceal a conflicting or malformed enabled source. Source agreement provides an unambiguous decision without a second resolution mechanism.

### Interpret parsed query parameters or request bodies as override sources

Parsed query maps may lose duplicate or encoded source representations. Body-based override would couple method selection to parsing and change the required execution placement. The bounded encoded URI query and separate header values provide one deterministic source contract without modifying unrelated request data.

### Permit arbitrary method tunneling or normalize ineligible original methods

A general method rewrite would expand the supported HTTP operation vocabulary and weaken the safe original-method boundary. Exact eligibility and explicit target allowlists constrain method replacement to the intended operations.

### Run method replacement before original-transport admission or after routing

Rewriting before original-method admission would change the inputs to HTTPS redirect and CORS policies. Rewriting after matching would invalidate the protected routing handoff. The canonical priority and shared target verification retain both boundaries.

### Re-evaluate CORS admission or duplicate HTTPS redirect interpretation

Independent admission evaluation or forwarding-header interpretation would create competing decisions and could alter completed response-header semantics. The existing shared policy methods provide the required target-membership and effective-scheme checks.

### Add a separate mapper, error response renderer, or tag registry

Separate classification or rendering would fragment canonical HTTP and Errors ownership. The existing mapper, reserved-tag registry, and selected Problem Details boundary provide the required error flow.

### Retain original requests or override decisions in ContextStore or shared services

Method replacement needs only the effective immutable request and invocation-local decision state. Retention would introduce unnecessary diagnostic exposure, cleanup, and cross-request isolation obligations.

## Non-goals

This decision does not introduce body-source method override, arbitrary HTTP method replacement, route rematching, implicit method precedence, a generic query parser, a separate middleware pipeline, an alternate configuration engine, application authorization or CSRF enforcement, new observability backends, context keys, error rendering, or lifecycle ownership.

## Verification evidence

Method override verification must cover:

- exact defaults, mandatory policy configuration, original-method eligibility, supported target normalization, bounded query interpretation, disabled sources, and deterministic source conflict rejection;
- canonical registration, priority ordering, toggle admission, disabled manual participation, source/compiled definitions, shared policy identity, and semantic validation before HTTP UnitOfWork execution;
- immutable method replacement, unchanged request contents, earlier-admission preservation, precedence over content negotiation and both body parsers, actual application matching, and protected routing handoff semantics;
- canonical exception mapping, optional Problem Details rendering, safe diagnostics, preserved CORS response headers, and original Throwable propagation;
- exact bounded decision observations, independent enablement, noop compatibility, sink failure isolation, original transport method classification, repeated invocation isolation, and unchanged Kernel completion and reset discipline.

Canonical integration verification must exercise the production middleware, shared policies, routing boundary, mapper, and selected error boundary through both source and compiled containers. Standalone source-resolution tests do not replace this evidence.

## Related SSoT

- [HTTP Middleware Wiring SSoT](../ssot/http-middleware-wiring.md)
- [HTTP Middleware Catalog SSoT](../ssot/http-middleware-catalog.md)
- [Observability SSoT](../ssot/observability.md)
- [HTTP Application Dispatch SSoT](../ssot/http-app-dispatch.md)
- [Middleware ContextKeys Map SSoT](../ssot/middleware-context-keys-map.md)
- [Config and env SSoT](../ssot/config-and-env.md)
- [Runtime Container Definitions SSoT](../ssot/runtime-container-definitions.md)
- [DI tags and middleware ordering SSoT](../ssot/di-tags-and-middleware-ordering.md)
- [Errors Boundary SSoT](../ssot/errors-boundary.md)
- [Error Descriptor SSoT](../ssot/error-descriptor.md)
- [Problem Details SSoT](../ssot/problem-details.md)
- [UoW and Reset Contracts SSoT](../ssot/uow-and-reset-contracts.md)

## Related ADRs

- [ADR-0014: DI container, tags, deterministic ordering, and reset orchestration](./ADR-0014-di-container-tags-deterministic-order-reset-orchestration.md)
- [ADR-0030: Canonical Runtime Container Definitions](./ADR-0030-canonical-runtime-container-definitions.md)
- [ADR-0036: Platform errors ErrorHandler and ExceptionMapper registry](./ADR-0036-platform-errors-errorhandler-exception-mapper.md)
- [ADR-0040: Platform Problem Details HTTP adaptation](./ADR-0040-platform-problem-details-http-adaptation.md)
- [ADR-0041: Platform HTTP runtime pipeline and wiring](./ADR-0041-platform-http-runtime-pipeline-wiring.md)
- [ADR-0043: Platform HTTP App router middleware and action invoker](./ADR-0043-platform-http-app-router-middleware-action-invoker.md)
- [ADR-0044: CORS middleware](./ADR-0044-cors-middleware.md)
- [ADR-0046: Content negotiation middleware](./ADR-0046-content-negotiation-middleware.md)
