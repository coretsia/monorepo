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

# ADR-0044: CORS middleware

```yaml
adrVersion: 1
status: pre-accepted
owner: platform/http
```

## Context

Cross-Origin Resource Sharing (CORS) requires a deterministic HTTP admission policy for Origin-bearing requests and a cache-correct response-header policy. Admission must occur before request-body parsing, application matching, and application security decisions, while preserving the precedence of maintenance, trusted ingress, and HTTPS redirect processing.

A successful preflight does not require application routing or action execution. A non-preflight request may pass admission and subsequently fail during downstream processing. The selected outermost Problem Details boundary can convert that Throwable into a response after the ordinary middleware chain has unwound. CORS response-header application must therefore depend on the admission that actually completed during the invocation, not merely on the original transport request or the returned HTTP status.

HTTP already owns canonical PSR-15 execution, explicit PSR-17 factory selection, package-specific exception mapping, and final-response completion. Foundation owns declarative service registration and tagged discovery. Kernel owns UnitOfWork and reset orchestration. CORS must preserve these boundaries and remain independent of the selection of optional observability and error-rendering runtimes.

The architectural decisions below govern ownership and composition. Exact configuration, admission, state handoff, response mutation, and failure contracts are defined by `docs/ssot/http-middleware-wiring.md`; the middleware catalog and observability SSoT own their respective normative vocabularies.

## Decision

### Decision 1: Keep CORS admission inside the canonical HTTP pipeline

`platform/http` owns CORS policy evaluation, admission execution, preflight response construction, invocation-local decision handoff, and final-response CORS header application.

`CorsMiddleware` implements PSR-15 middleware and participates through the canonical contribution:

```text
Service:  Coretsia\Platform\Http\Middleware\CorsMiddleware
Tag:      http.middleware.system_pre
Priority: 850
Metadata: ['toggle' => 'http.cors.enabled']
```

`HttpServiceProvider` registers the contribution through `ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE`. Foundation `TagRegistry` retains deterministic ordering authority; HTTP retains effective middleware composition and conditional participation.

CORS is disabled by default. Declarative registration is independent of enablement. Manual append does not override the injected policy; disabled middleware delegates the unchanged request without admission, handoff inspection, or CORS observations.

Maintenance at priority `910`, trusted-proxy interpretation at `890`, request-context enrichment at `880`, trusted-host validation at `870`, and HTTPS redirect decisions at `860` precede CORS. A preceding middleware or outer decorator may return or fail before admission executes. CORS precedes unconditional request-body size admission at `840`, method override at `830`, content negotiation at `820`, JSON parsing at `810`, URL-encoded form parsing at `800`, and application matching.

Admission uses the original transport request method. Middleware and decorators entered before CORS preserve that method. Subsequent rewriting cannot retroactively change completed admission or preflight classification.

When CORS is enabled and Origin is present, `MethodOverrideMiddleware` must require the selected normalized target method to satisfy the same shared `CorsPolicy::allowsMethod()` membership check before replacing the request method. A disallowed target causes `InvalidMethodOverrideException::invalid()` without request mutation or downstream delegation. Method override does not repeat origin admission, complete or replace the CORS handoff, construct preflight responses, or apply CORS response headers. The method override architecture is recorded in [ADR-0045](./ADR-0045-method-override-middleware.md), with normative earlier-admission preservation requirements in `docs/ssot/http-middleware-wiring.md`.

### Decision 2: Separate structural configuration validation from immutable semantic policy

The HTTP package owns `http.cors.*` within the existing `http` configuration root. The canonical `ConfigValidator` validates the effective configuration structure, required keys, types, list shapes, and declarative constraints. No additional configuration root or validator registry is required.

`CorsPolicy` is the package-internal immutable semantic authority. It validates origin syntax, method vocabulary, header-name grammar, resource limits, duplicates, and wildcard/credentials invariants. Semantic validation is independent of feature enablement and does not wait for request execution.

`HttpServiceProvider` declares one shared policy through `HttpServiceFactory::corsPolicy()`. `HttpKernel`, `CorsMiddleware`, and `MethodOverrideMiddleware` receive that same policy through mandatory constructor injection. Method override uses only enablement and method membership for CORS target preservation; admission ownership remains exclusively with `CorsMiddleware`. Source and compiled containers preserve equivalent configuration and shared identity within their respective container instances.

The policy is pure and deterministic. It selects an admission operation and returns a normalized admitted header map or a blocked decision without mutating requests, constructing responses, accessing ContextStore, or emitting observations.

### Decision 3: Admit canonical serialized origins and explicitly allowed methods and headers

Origin admission uses exact byte-for-byte membership in the configured allowlist. Canonical ASCII HTTP(S) serialized origins reuse `TrustedHostPolicy` authority validation. Scheme-specific origin constraints reject paths, userinfo, queries, fragments, and explicit default ports; they do not introduce another hostname, IP-address, or authority validator. No DNS resolution, IDNA conversion, wildcard-subdomain matching, or regular-expression origin allowlist is involved.

The wildcard `*` is permitted only as the sole configured origin and only without credentials. It authorizes syntactically valid HTTP(S) origins, not the serialized opaque origin `null`. The latter requires explicit exact admission. Empty origin allowlists deny Origin-bearing requests.

Preflight admission requires a supported and explicitly allowed requested method and explicit allowlist membership for every requested header name, including names that might otherwise be Fetch-safelisted. Configured and requested header names are normalized and ordered deterministically under the HTTP wiring contract. Non-preflight admission uses the actual original request method and does not apply the preflight requested-header allowlist to the complete actual header collection.

This policy is a cross-origin admission decision, not an authentication, authorization, CSRF, or transport-security decision. Exact syntax, supported vocabulary, configuration defaults, and resource limits remain in `docs/ssot/http-middleware-wiring.md`.

### Decision 4: Record admission once and keep preflight response construction in middleware

`HttpKernel` creates a fresh `CorsRequestState` for each enabled invocation before entering the entire pipeline, including the selected outermost error boundary. It records the original OPTIONS classification and attaches the state through the reserved PSR-7 request attribute:

```text
coretsia.http.cors_state
```

The canonical identifier is `CorsRequestState::ATTRIBUTE`. `HttpKernel` retains the original object locally for finalization. The state stores only original OPTIONS classification and the one-shot decision; it is not a request, response, stream, or Throwable registry.

`CorsMiddleware` exclusively invokes the policy for admission and completes the state. An enabled middleware without the canonical handoff fails as an infrastructure/composition error. Trusted middleware and decorators must not replace, complete, remove, or retain the reserved state; canonical removal belongs to CORS middleware.

An Origin-less request delegates after handoff removal without completing admission. Origin-bearing OPTIONS with Access-Control-Request-Method is preflight; ordinary OPTIONS without that header is non-preflight. The `simple` operation denotes every non-preflight admission, not Fetch safelist classification.

Allowed non-preflight admission records the decision and removes the attribute before downstream application processing. Blocked admission records a decision with no grant map and propagates `CorsBlockedException::blocked()` without delegation. An admitted preflight uses the selected PSR-17 response and stream factories to construct a bodyless HTTP `204`, completes admission only after successful construction, and returns without executing downstream request-body size admission, method override, content negotiation, body parsing, or application matching. Already entered response decorators retain their ordinary unwind behavior and must preserve bodyless 204 semantics unless replacing the status.

An unexpected policy failure or unsuccessful preflight construction cannot establish a completed blocked or allowed preflight decision. Neither the policy nor middleware owns final-response CORS header mutation.

### Decision 5: Consume the actual completed decision in the existing response finalizer

`HttpKernel` supplies the same invocation-local state to `HttpResponseFinalizer` after the entire pipeline returns, including error responses returned by the selected outermost error boundary.

Re-evaluating the original request would prove only that its inputs satisfy policy. It could not prove that maintenance, trusted-host validation, HTTPS redirect processing, or an outer decorator permitted execution to reach CORS; nor could it prove that admitted preflight construction succeeded. A returned `204` may have been produced by a preceding middleware. Consequently neither policy re-evaluation nor response status alone can establish completed admission.

The recorded allowed non-preflight decision remains applicable when downstream execution throws, including an invalid method override or canonical strict content negotiation rejection, and the outermost error boundary returns a canonical error response. An allowed preflight decision permits its grants only when the returned response retains status `204`. Blocked and undecided states grant no owned CORS response headers.

This separation preserves ordinary PSR-15 unwinding and uses the existing four HTTP completion services. No new finalizer dependency, pipeline, error boundary, or response observer is required.

### Decision 6: Centralize owned response headers and cache-correct Vary merging

`CorsPolicy::RESPONSE_HEADER_NAMES` defines one canonical ordered ownership set:

```text
Access-Control-Allow-Origin
Access-Control-Allow-Credentials
Access-Control-Allow-Methods
Access-Control-Allow-Headers
Access-Control-Expose-Headers
Access-Control-Max-Age
```

The policy constructs admitted maps in that order. The existing finalizer consumes the same constant for case-insensitive removal, applicable grant application, and reserved correlation-header collision protection. Downstream-provided owned headers cannot establish or override grants when CORS is enabled.

The canonical immutable response mutation sequence is:

```text
correlation header
    -> request-id verification and header application
    -> owned CORS header removal and applicable admitted header application
    -> Vary merge
    -> security headers
```

Each mutation consumes the preceding successful response. Failure stops subsequent mutations and follows the existing fatal HTTP completion boundary outside the pipeline. The policy preserves unrelated response data and does not promise transport-specific wire-header ordering.

`CorsPolicy` owns the required CORS Vary dimensions; `HttpResponseFinalizer` owns PSR-7 header access and immutable application of the merged value. Completed non-preflight decisions vary on Origin. Completed preflight decisions vary on Origin, Access-Control-Request-Method, and Access-Control-Request-Headers. Undecided original OPTIONS requests use the conservative preflight profile; other undecided requests use the non-preflight profile without establishing admission.

The finalizer delegates field-value evaluation and merging to Foundation `VaryHeaderMerger`, supplying null for an absent Vary header or the actual field-value array for a present header, together with the required CORS dimensions. The shared mechanism preserves valid existing tokens, including an applicable Problem Details Accept dimension, and first-occurrence order, deduplicates case-insensitively, and appends missing dimensions in the supplied order. An existing wildcard or malformed Vary produces the fixed `Vary: *` representation.

Disabled CORS supplies no state to the finalizer. It performs no CORS-owned header application, removal, or Vary mutation. Representation-dependent Vary dimensions remain owned by their response producers according to their applicable policies, including `docs/ssot/problem-details.md`.

### Decision 7: Reuse canonical exception mapping and optional HTTP error rendering

`CorsBlockedException` carries a fixed safe reason and is classified by the existing HTTP-owned `HttpExceptionMapper` as `CORETSIA_HTTP_CORS_BLOCKED`, message `http-cors-blocked`, severity `ErrorSeverity::Error`, HTTP hint `403`, and empty extensions.

The mapper remains the single HTTP package-owned contribution through `ReservedTags::ERROR_MAPPER` (`error.mapper`), at priority `100` with metadata `[]`. Neither the exception nor CORS middleware constructs descriptors or local error responses.

The selected `platform/errors` runtime owns canonical normalization and reporting. The compatible `platform/problem-details` outermost HTTP error boundary owns public adaptation and rendering. Participation remains optional for HTTP targets without HttpApp and mandatory under the existing HttpApp composition contract. Without a selected compatible boundary, the original blocked-admission exception propagates through the fatal HTTP completion path.

CORS does not introduce a PHP source, Composer, or module dependency on Errors or Problem Details, a second mapper contribution, or a package-local tag alias. Unexpected infrastructure failures remain distinct from blocked policy admission.

### Decision 8: Keep CORS decision observations independent of HTTP completion

`CorsMiddleware` owns the bounded admission span `http.cors`, the counters `http.cors.preflight_total` and `http.cors.blocked_total`, and the PSR-3 warning event `http.cors.blocked`.

The existing tracing, metrics, and access-log settings govern these signals independently. The injected ports remain compatible with Foundation noop bindings. Span start, completion attribute update, span end, each applicable counter increment, and warning emission have independent failure isolation without retries. A successfully started span receives one end attempt before downstream execution, preflight return, or propagation of the primary Throwable.

Completed-decision counters describe admission, not request completion. An allowed preflight is counted only after successful response construction and decision completion. Blocked preflight increments both applicable counters; blocked non-preflight increments only the blocked counter. Allowed non-preflight emits no CORS counter. The blocked-policy HTTP hint `403` is not an observed finalized response status. Disabled, bypassed, and Origin-less admission produces no CORS observations. Unexpected policy or preflight construction failure produces no completed-decision counter or blocked warning.

The existing HTTP completion services retain finalized request metrics, request span completion, access logging, and the HTTP result supplied to Kernel. Subsequent error adaptation or response-finalization failure does not retroactively change the CORS decision measurement. Exact span attributes, label types and values, warning producer context, enablement, and failure-isolation rules remain governed by `docs/ssot/observability.md`.

### Decision 9: Preserve invocation isolation and Kernel lifecycle ownership

The immutable shared policy and middleware retain no request-local decisions. The one-shot handoff is not a ContextKey, ContextStore entry, DI service, protected routing attribute, or shared registry. It does not change guarded Pipeline continuation or application routing-input protection.

Admitted response-header values are protocol data, not diagnostic metadata. Raw Origin values, requested header names and values, hashes, lengths, request identifiers, and Throwable diagnostics do not enter CORS-specific observations or policy-authored error messages. Neither CORS policy nor middleware reads or writes ContextStore.

All request-local decisions and span handles remain within the owning invocation. CORS neither registers reset contributions nor owns UnitOfWork begin, completion, context lifecycle, or reset orchestration. Kernel retains those responsibilities, including repeated execution on the same runtime and original Throwable precedence.

## Consequences

### Positive consequences

- one HTTP-owned admission policy applies consistently before application matching and body parsing;
- admitted preflight execution avoids downstream request-body size admission, method override, content negotiation, body parsing, and application dispatch;
- canonical error responses after successful non-preflight admission retain the admitted CORS grants;
- short-circuits and failed preflight construction cannot be mistaken for successful admission;
- one ordered ownership set and deterministic Vary merging provide cache-correct response finalization;
- bounded decision observations remain independent of final HTTP outcomes;
- source and compiled runtime composition preserve the same policy and lifecycle boundaries.

### Trade-offs

- explicit canonical origin and header allowlists reject ambiguous or noncanonical inputs rather than repairing them;
- wildcard origins cannot be combined with credentials or implicitly authorize opaque origins;
- preceding middleware and decorators must preserve the original method and respect the invocation-local handoff;
- an enabled policy removes conflicting owned response headers even when admission was bypassed;
- responses returned before admission do not receive cross-origin grants solely because their Origin would otherwise be allowed.

## Rejected alternatives

### Add a separate CORS mapper or a package-local mirror of `error.mapper`

A separate mapper would fragment HTTP-owned exception classification and create unnecessary discovery ordering. A local tag constant would duplicate Foundation's reserved-tag authority. The single existing `HttpExceptionMapper` and `ReservedTags::ERROR_MAPPER` provide the required mapping boundary.

### Create another middleware pipeline or response-finalization service

A second pipeline would duplicate ordering, continuation, and error-boundary responsibility. A separate finalizer or middleware-unwind header writer would fragment the canonical mutation sequence and could miss responses rendered after downstream Throwable unwinding. The existing HTTP pipeline and finalizer own these boundaries.

### Store request decisions in a shared mutable registry

A shared request-decision registry would require identity lookup, lifecycle cleanup, and cross-invocation isolation guarantees already provided by invocation-local ownership. The local state object is sufficient without another registry or reset obligation.

### Use ContextStore to hand off transport headers

ContextStore has explicit canonical key, safe-value, diagnostic, and reset contracts. Transport-header admission is not runtime diagnostic context. A reserved invocation-local PSR-7 attribute carries the bounded decision without publishing raw inputs or grant maps into ContextStore.

### Independently re-evaluate CORS policy during finalization

Input eligibility is not evidence of execution. Re-evaluation could grant headers after a pre-admission short-circuit, an earlier `204`, or failed preflight construction. Only the recorded completed decision establishes grant eligibility.

### Introduce a second hostname or authority validator

Independent authority parsing would allow divergence between HTTP-owned host and origin validation. Reusing `TrustedHostPolicy` retains one authority-syntax implementation while CORS owns origin-specific admission constraints.

### Treat CORS as authentication, authorization, or CSRF protection

Cross-origin admission constrains browser-mediated response access and preflight handling; it does not establish caller identity, permissions, or application request authenticity. Application security and transport-security policies remain independently required.

## Non-goals

This decision does not introduce general application routing, authentication, authorization, CSRF validation, rate limiting, browser safelist reconstruction, dynamic origin callbacks, or a generic HTTP header parser. It does not create transport-specific request or response implementations, additional observability backends, context keys, or lifecycle ownership.

## Verification evidence

CORS verification must cover:

- exact configuration validation, canonical authority reuse, bounded origin/method/header admission, and wildcard/credentials restrictions;
- canonical priority and toggle metadata, disabled manual participation, source/compiled policy identity, and unchanged continuation and routing contracts;
- bodyless preflight construction, higher-priority short-circuits, ordinary OPTIONS, original-method admission, non-preflight delegation, and one-shot invocation-local handoff isolation;
- shared CORS target-method membership during method override, rejection of disallowed targets without repeated admission, and preservation of the completed decision for canonical error response finalization;
- deterministic immutable header removal and application, Vary merging, error responses after completed admission, and fatal finalization failures;
- canonical mapper discovery, descriptor normalization and optional rendering, original Throwable precedence, and exactly one matching Kernel completion attempt;
- exact bounded observation schemas, independent enablement, noop compatibility, sink failure isolation, and unchanged finalized request observability and reset discipline.

Canonical integration verification must exercise production policy, middleware, state, mapper, and finalizer through the existing HTTP runtime, including repeated invocations and source and compiled container modes. Standalone policy or middleware tests do not replace this evidence.

## Related SSoT

- [HTTP Middleware Catalog SSoT](../ssot/http-middleware-catalog.md)
- [HTTP Middleware Wiring SSoT](../ssot/http-middleware-wiring.md)
- [Middleware ContextKeys Map SSoT](../ssot/middleware-context-keys-map.md)
- [Config roots SSoT](../ssot/config-roots.md)
- [Config and env SSoT](../ssot/config-and-env.md)
- [Runtime Container Definitions SSoT](../ssot/runtime-container-definitions.md)
- [Compiled Container SSoT](../ssot/compiled-container.md)
- [Tag Registry](../ssot/tags.md)
- [Errors Boundary SSoT](../ssot/errors-boundary.md)
- [Error Descriptor SSoT](../ssot/error-descriptor.md)
- [Problem Details SSoT](../ssot/problem-details.md)
- [Observability SSoT](../ssot/observability.md)
- [Logging Policy SSoT](../ssot/logging-policy.md)
- [UoW and Reset Contracts SSoT](../ssot/uow-and-reset-contracts.md)

## Related ADRs

- [ADR-0014: DI container, tags, deterministic ordering, and reset orchestration](./ADR-0014-di-container-tags-deterministic-order-reset-orchestration.md)
- [ADR-0015: ContextBag, ContextStore, and CorrelationId](./ADR-0015-context-bag-context-store-correlation-id.md)
- [ADR-0022: UnitOfWork result and outcome policy](./ADR-0022-unit-of-work-result-outcome-policy.md)
- [ADR-0030: Canonical Runtime Container Definitions](./ADR-0030-canonical-runtime-container-definitions.md)
- [ADR-0036: Platform errors ErrorHandler and ExceptionMapper registry](./ADR-0036-platform-errors-errorhandler-exception-mapper.md)
- [ADR-0040: Platform Problem Details HTTP adaptation](./ADR-0040-platform-problem-details-http-adaptation.md)
- [ADR-0041: Platform HTTP runtime pipeline and wiring](./ADR-0041-platform-http-runtime-pipeline-wiring.md)
- [ADR-0045: Method override middleware](./ADR-0045-method-override-middleware.md)
