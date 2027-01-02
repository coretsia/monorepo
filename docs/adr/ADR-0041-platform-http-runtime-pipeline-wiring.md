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

# ADR-0041: Platform HTTP runtime pipeline and wiring

```yaml
status: accepted
owner: platform/http
```

## Context

An HTTP target needs one PSR-7/15 request-processing boundary with deterministic middleware ordering, a canonical terminal system-endpoint handler with a safe unmatched response, and Kernel-owned UnitOfWork completion. Foundation already owns the tag registry and declarative container definitions; Kernel already owns the UnitOfWork and runtime-driver compatibility matrix. Reimplementing any of those mechanisms in `platform/http` would introduce competing ordering, state, or lifecycle semantics.

The nine reserved `http.middleware.*` slots separate system, application, and route request processing from response decoration. A conventional sequence that puts `_post` middleware after the request slots would skip decorators when a request-phase middleware returns early. Conversely, treating response decorators as HTTP request-completion observers would expose intermediate responses and obscure the final outcome. Problem Details handling remains a selected, outermost exception boundary rather than an HTTP-owned normalization implementation. Its participation is mandatory when HttpApp is enabled in the effective target module plan and otherwise remains optional.

Application route matching and action dispatch are separate runtime responsibilities. Successful application matching must preserve ordinary downstream global middleware participation, while final action dispatch must consume the request-local routing handoff and execute any explicitly selected route-specific middleware before invoking the action.

Both global and invocation-local route-specific compositions use the same public HTTP Pipeline implementation. Application dispatch requires guarded continuations that preserve routing handoff identity and routing inputs throughout downstream delegation, without introducing another middleware engine, UnitOfWork, or reset lifecycle.

The runtime needs effective PSR-17 response and stream factories for canonical response construction. An HTTP host that constructs a PSR-7 server request additionally needs effective server-request and URI factories. Production dependencies cannot force one PSR-7 implementation on every application. Container compilation must remain deterministic when several implementations are installed. Configuration-driven selection and executable readiness are different boundaries: declarative definitions may describe classes that are unavailable in the current Composer installation, while the owning HTTP entrypoint must reject an unexecutable selection before constructing the executable HTTP runtime.

When enabled, HTTP request identity must be established after successful Kernel UnitOfWork begin and before the entire PSR-15 chain executes.

The independently enabled correlation, request-id, CORS, and security-header policies must be applied after the entire PSR-15 chain returns, including an error response returned by an outermost boundary. Request-level metrics, access logging, and span completion must consume the successfully finalized response or the canonical fatal completion result. Canonical terminal system-endpoint matching and dispatch are independent of general application routing and do not establish a route-template handoff contract. Endpoint decisions require separate bounded observability without changing final-response measurement semantics. The Logging sink already defines a producer-neutral PSR-3 admission, redaction, and serialization boundary, and must not be recreated by an HTTP logging implementation.

CORS admission must occur before request-body processing and application matching, using the original transport request method. Final-response CORS application requires the actual completed invocation-local admission decision rather than independent evaluation of the original request.

Request-body size admission, JSON parsing, and URL-encoded form parsing require shared bounded PSR-7 stream-reading semantics while retaining independent format admission and failure classification. A consumer-owned classic SAPI host must transfer a complete unread request body without delegating parsing ownership to native PHP POST handling.

The HTTP runtime also needs application-root-local maintenance activation that can change independently of compiled configuration and process lifetime. Static middleware participation belongs to effective target-local configuration; mutable maintenance state belongs to `platform/http` and must be shared by cooperating HTTP runtime and CLI processes without introducing another filesystem-locking or serialization mechanism.

Maintenance command availability is independent of HTTP runtime participation. Project-wide maintenance operations require canonical access to the shared application-root state without constructing an HTTP runtime or requiring a successfully resolved Web or API ModulePlan.

## Decision

### Decision 1: Use one canonical PSR-15 pipeline with outer response decorators

`platform/http` owns `HttpMiddlewareStackBuilder`, `HttpServiceFactory`, and the explicitly public `Coretsia\Platform\Http\Middleware\Pipeline` composition API. The builder consumes the existing nine `ReservedTags::HTTP_MIDDLEWARE_*` identifiers and the effective target-local configuration. `HttpServiceFactory` assembles the reusable global Pipeline from the effective service-id sequence, canonical terminal handler, and effective ModulePlan participation.

Both global and invocation-local route-specific composition reuse `Pipeline::resolveServices()` for ordered middleware resolution through the canonical `Psr\Container\ContainerInterface` and `MiddlewareInterface` admission. The Pipeline retains only its immutable construction-time middleware sequence, terminal handler, and explicit continuation policy. Traversal and continuation state belong to each `handle()` invocation.

The stack builder and runtime factory remain HTTP-internal composition services. Consumers of the public Pipeline API do not acquire access to HTTP-internal runtime wiring.

The logical request-phase order is `system_pre`, `system`, `app_pre`, `app`, `route_pre`, `route`, and terminal handling. The actual outer-to-inner PSR-15 chain is:

```text
[selected priority-1000 Problem Details boundary, mandatory with HttpApp]
  -> system_post
  -> app_post
  -> route_post
  -> system_pre
  -> system
  -> app_pre
  -> app (including RouterMiddleware when HttpApp is enabled)
  -> route_pre
  -> ordinary route middleware
  -> [ActionDispatchMiddleware when HttpApp is enabled]
  -> terminal RequestHandlerInterface
```

The final application dispatch contribution belongs to the existing route slot; it does not introduce a tenth middleware slot or replace the HTTP-owned terminal binding.

Global route_pre and route middleware retain their ordinary participation semantics. Global route_post decorators enter before matching and are not matched-route-only middleware. Route-specific response decorators participate through the invocation-local sequence selected by HttpApp.

The canonical terminal is `FallbackRouterHandler`, exposed through the existing `RequestHandlerInterface` alias. It delegates exactly once to the shared `FallbackRouter` and returns a dispatched response unchanged or delegates unmatched response construction to `FallbackResponses`, preserving the safe empty-body HTTP `404`.

`FallbackRouter` consumes the canonical declarations through `ReservedPathMatcher` and implements only explicitly supported system endpoints, reserved endpoint fallback responses, and delegation to `DebugRouter` for the canonical `dev_only` prefix `/_debug/`. `FallbackResponses` owns deterministic response construction through the selected PSR-17 factories and canonical Foundation JSON serialization.

`HttpServiceProvider` registers these services through canonical declarative DI with explicit mandatory dependencies, including the existing Foundation-owned clock and canonical meter port. Source and compiled containers preserve equivalent shared service identities and effective binding precedence.

Terminal dispatch occurs only when the middleware chain delegates to the terminal handler. Earlier middleware responses retain precedence. Returned terminal responses and original Throwables follow the existing decorator, error-boundary, and `HttpKernel` completion semantics.

The canonical terminal behavior is defined by `docs/ssot/http-system-endpoints.md`. The terminal remains independent of application route matching, route-specific middleware admission, action resolution, action invocation, and application authorization.

When HttpApp is enabled, the final application dispatch contribution delegates explicit reserved-path handoffs to this existing terminal. Successfully matched application routes instead execute through the HttpApp-owned invocation-local action terminal. Missing or invalid application routing state does not authorize implicit terminal fallback.

Without HttpApp, the ordinary global chain retains its existing terminal delegation behavior without introducing application routing state.

`DebugRouter` claims only the exact case-sensitive `GET` requests for `/_debug/headers`, `/_debug/modules`, `/_debug/config`, and `/_debug/cache` using the original URI path. The exact `/_debug` declaration and unsupported paths remain unmatched. `DebugGuard` requires enabled debug configuration, the authoritative frozen `local` or `dev` environment from the Kernel-owned `RuntimeDiagnosticsInput`, and explicitly selected `platform.problem-details` in the runtime `ModulePlan`. Ineligible requests remain unmatched; eligible denied requests throw the fixed `DebugForbiddenException` for canonical normalization and selected Problem Details rendering.

The guard owns exact client-IP, trusted-proxy, token-digest, operation and config-key admission for these diagnostics only. The handlers consume canonical redaction ports, module plan, config provenance and boot-selected generation status, without source discovery or artifact inspection. Redaction is a required runtime module dependency of HTTP; HTTP consumes its contracts-level ports rather than concrete Redaction implementation classes.

The debug services are shared declarative terminal dependencies, not middleware. They do not participate in the nine slots, alter the error boundary, bypass maintenance or other earlier middleware, construct an additional routing registry, or introduce another lifecycle or response-finalization boundary.

`TagRegistry::all()` remains the sole tagged-discovery and ordering authority: priority descending, then service id ascending by byte-order comparison. Each slot appends ordinary configured manual service ids after ordinary tagged entries and preserves their configured order. The first effective occurrence within one slot wins; participation in multiple effective global slots is rejected.

The canonical outermost error-boundary role and final application action dispatch role follow explicit HTTP-owned execution-placement rules. These rules preserve the relative order of ordinary tagged and manual entries without changing Foundation's discovery algorithm.

HTTP does not create another sorter, registry, deduplication service, or container-specific middleware resolver. HTTP metadata admission, conditional participation, and canonical execution-role placement remain defined in `docs/ssot/http-middleware-wiring.md`.

Foundation retains ownership of declarative service registration, ReservedTags, TagRegistry, DeterministicOrder, canonical container resolution, and shared/non-shared service lifecycle.

Middleware-producing packages contribute their own MiddlewareInterface implementations through Foundation declarative DI. Implementing middleware or registering a canonical middleware contribution does not require a dependency on `platform/http` solely for registration, discovery, or ordering.

PSR-15 execution, HTTP-specific metadata admission, feature-toggle evaluation, effective slot composition, and continuation enforcement remain owned by `platform/http`. Foundation does not introduce PSR-7, PSR-15, or PSR-17 production dependencies, a middleware-specific registration SPI, or a middleware execution engine to support contribution reuse.

`MaintenanceMiddleware` participates in `http.middleware.system_pre` at priority `910` with metadata `['toggle' => 'http.maintenance.enabled']`. It executes after `TraceContextMiddleware` and before trusted-proxy interpretation, request-context enrichment, trusted-host validation, HTTPS redirect decisions, CORS admission, and request-body processing.

Active maintenance short-circuits downstream request processing with an HTTP `503` response, except for the exact case-sensitive URI path `/_alive`, which delegates to the downstream handler. Maintenance does not implement the liveness endpoint or determine its response status.

`HttpsRedirectMiddleware` participates in `http.middleware.system_pre` at priority `860` with metadata `['toggle' => 'http.https_redirect.enabled']`, before CORS admission and request-body processing. It consumes the canonical trusted-proxy request-local scheme metadata when enabled and available, otherwise the direct request URI scheme. Redirect destinations use an explicitly configured, validated target authority rather than request-derived authority values. Redirect eligibility, Location construction, and decision observability are governed by `docs/ssot/http-middleware-wiring.md` and `docs/ssot/observability.md`.

`CorsMiddleware` participates in `http.middleware.system_pre` at priority `850` with metadata `['toggle' => 'http.cors.enabled']`. It executes after maintenance, trusted-proxy, request-context, trusted-host, and HTTPS redirect processing and before request-body size admission.

Higher-priority middleware retain ordinary PSR-15 short-circuit and Throwable precedence. An admitted CORS preflight constructs a bodyless HTTP `204` response without executing downstream request processing. Applicable outer response decorators retain ordinary response-unwind semantics.

CORS admission and preflight classification use the original transport request method. Preceding middleware and response decorators must preserve that method until admission completes. Subsequent method rewriting must not retroactively change the recorded decision.

`RequestBodySizeLimitMiddleware` participates unconditionally at priority `840`.

`MethodOverrideMiddleware` participates in `http.middleware.system_pre` at priority `830` through `ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE` with metadata `['toggle' => 'http.method_override.enabled']`. It executes after maintenance, trusted ingress, HTTPS redirect, CORS admission, and request-body size admission, and before content negotiation, both body parsers, and application matching. Earlier responses and Throwables retain their ordinary precedence. The policy is disabled by default; declarative registration is independent of enablement, and disabled manual participation delegates the unchanged request without source evaluation or decision observations.

The middleware consumes the shared immutable `MethodOverridePolicy`, `CorsPolicy`, and `HttpsRedirectPolicy`. Canonical pipeline resolution validates its mandatory policy dependencies before HTTP UnitOfWork execution, including the redirect policy even when redirect participation is disabled. Unselected policies remain lazily resolved when no selected middleware or explicitly resolved service requires them. Source and compiled containers preserve equivalent definitions and shared dependency identities.

Before immutable method replacement, the middleware requires target-method membership through the shared CORS policy when CORS is enabled and Origin is present. When HTTPS redirect is enabled, it resolves the effective scheme through the shared redirect policy and rejects a target selected by that policy if the scheme is `http`. Failed preservation checks reject the override without request mutation or downstream delegation. These checks do not repeat CORS admission, change its recorded decision, construct a redirect response, or bypass earlier admission boundaries. A successful replacement changes only the request method, which becomes the effective method for downstream processing and matching.

`ContentNegotiationMiddleware` participates in `http.middleware.system_pre` at priority `820` through `ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE` with metadata `['toggle' => 'http.negotiation.enabled']`. It executes after applicable method override and before both body parsers and application matching. Earlier admission decisions, short-circuit responses, and Throwables retain their ordinary precedence. Canonical strict negotiation rejection prevents subsequent body parsing, application matching, and terminal handling. The policy is disabled by default; declarative registration is independent of enablement, and disabled manual participation delegates the unchanged request without source evaluation, context publication, or decision observations.

`HttpServiceProvider` declares the shared immutable `ContentNegotiationPolicy` through `HttpServiceFactory::contentNegotiationPolicy()` using the effective target-local `ConfigRepositoryInterface`. The shared middleware consumes that policy, the existing `ContextWriterInterface`, the canonical observability ports and logger, and independently validated HTTP observability settings through mandatory constructor injection.

Canonical pipeline resolution validates the mandatory policy before HTTP UnitOfWork execution, including explicitly appended disabled middleware. Unselected policies remain lazily resolved when no selected middleware or explicitly resolved service requires them. Source and compiled containers preserve equivalent definitions and shared dependency identities.

`ContentNegotiationPolicy` delegates bounded media-range evaluation to Foundation `AcceptMediaTypeSelector` while retaining HTTP ownership of trusted candidate definitions, query precedence, supported-format order, default behavior, and strict rejection.

Successful negotiation selects and publishes a preferred response format without changing the request, constructing a response, or converting downstream responses.

Explicit application response mapping and fixed terminal response construction retain their respective ownership.

The selected Problem Details boundary independently owns ordinary JSON, HTML, and status-only error presentation according to `docs/ssot/problem-details.md`. Its renderer selector consumes the canonical response-format preference through the shared read-only context port when both ordinary renderers are enabled.

Content negotiation does not select the Problem Details renderer directly, mutate response headers, or generate Vary. Problem Details owns its applicable representation-dependent Accept Vary dimension; HTTP owns CORS-required Vary dimensions and canonical final-response application.

`JsonBodyParserMiddleware` and `FormBodyParserMiddleware` participate independently at priorities `810` and `800`, controlled by their respective `http.request.json.enabled` and `http.request.form.enabled` settings.

The architectural CORS admission and final-response decision is recorded in [ADR-0044](./ADR-0044-cors-middleware.md). Method override is governed by [ADR-0045](./ADR-0045-method-override-middleware.md). Content negotiation is governed by [ADR-0046](./ADR-0046-content-negotiation-middleware.md). Exact middleware priorities, admission semantics, method override and content negotiation policies, body-processing contracts, and invocation-local CORS handoff ownership remain governed by `docs/ssot/http-middleware-catalog.md` and `docs/ssot/http-middleware-wiring.md`.

### Decision 2: Reserve the selected error boundary outside every decorator

`HttpErrorHandlingMiddleware` is contributed exclusively by a compatible, explicitly selected `platform.problem-details` module under `ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE` at priority `1000` with metadata exactly `[]`. That priority is reserved: no other `system_pre` registration may displace it. Its special outermost placement is a composition rule, not a new tag or a general permission to reorder system middleware.

The canonical service id and runtime class identity are `Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware`.

When `ModulePlan::hasEnabledModule('platform.http-app')` is true, `HttpServiceFactory` must require that canonical service id at the actual outermost position of the effective middleware sequence.

After the sequence is resolved, the factory must validate the already resolved instances: the canonical error-boundary id must resolve to its exact canonical runtime class, and that class must not participate under another service id. This HttpApp-specific identity validation does not perform another container lookup or import the concrete Problem Details implementation into HTTP.

Missing required outermost participation or incompatible resolved role identity fails with `InvalidArgumentException('http-middleware-app-error-boundary-invalid')`. Generic middleware resolution and MiddlewareInterface admission retain the independent failure semantics of `Pipeline::resolveServices()`.

Without HttpApp, canonical error-boundary declaration validation remains applicable, but participation is optional and the HttpApp-specific resolved error-boundary identity check does not apply.

When downstream handling returns a response normally, entered post decorators unwind in the order `route_post`, `app_post`, `system_post`, and the selected error boundary passes the result through. If a request-phase middleware short-circuits, those already-entered decorators still run; a post decorator that itself short-circuits is decorated only by wrappers already entered outside it. If downstream handling throws, ordinary post decorators are not assumed to receive a response. A selected outermost Problem Details boundary may convert the Throwable after the decorators unwind without a response; that generated response proceeds directly to `HttpKernel` completion, not through a second decorator pass.

Ordinary JSON, HTML, status-only, and fixed emergency responses returned by the selected canonical error boundary all follow the same HttpKernel completion path. Ordinary renderer availability changes public presentation only; it does not change outermost middleware placement, canonical error normalization, or HTTP response-finalization ownership.

For targets without HttpApp, absence of the selected Problem Details module permits ordinary HTTP composition without this error boundary. Composer installation alone does not activate the contribution. `platform/http` propagates uncaught Throwables without creating another `ErrorHandlerInterface`, mapper registry, renderer, redactor, or emergency response policy. Canonical normalization and public HTTP adaptation retain their existing independent owners.

### Decision 3: Make HttpKernel the sole HTTP request lifecycle and completion coordinator

`HttpKernel` implements the existing `HttpKernelInterface` / PSR-15 request-handler contract and consumes the contracts-level `KernelRuntimeInterface`. It invokes `beginUnitOfWork('http')` before the pipeline and attempts exactly one matching `afterUnitOfWork()` with the returned handle after request-level completion. Kernel remains the sole owner of UoW hooks, context lifetime, and reset; HTTP does not register a competing lifecycle or reset orchestrator.

`Coretsia\Platform\Http\RequestId\RequestIdPolicy` owns optional HTTP request identity preparation. `HttpKernel` invokes `RequestIdPolicy::initialize()` after successful Kernel UnitOfWork begin and before entering the entire PSR-15 pipeline.

Request identity preparation operates outside middleware because the selected identifier must already be available when the outermost error boundary, response decorators, and request-phase middleware execute. Middleware execution and short-circuit behavior must not determine whether an enabled request identity is established.

`RequestIdPolicy` is a mandatory non-nullable shared dependency of both `HttpKernel` and `HttpResponseFinalizer`. `HttpServiceProvider` registers the policy through canonical Foundation declarative DI and wires the same shared policy instance into both services regardless of feature enablement. The `http.request_id.enabled` setting exclusively controls request identity preparation and response-header application, not service registration, dependency injection, or middleware participation.

`HttpKernel` invokes the shared policy at the pre-pipeline identity preparation boundary regardless of feature enablement. The disabled policy performs no request identity preparation.

The policy consumes mandatory `Coretsia\Contracts\Context\ContextWriterInterface` and `Coretsia\Contracts\Context\ContextAccessorInterface` dependencies, in that constructor order. It writes only `ContextKeys::REQUEST_ID` through the writer and reads back only that key through the accessor solely for final-response identity verification. The selected identifier MUST NOT be changed or removed during verification. Disabled identity preparation and read-back do not access either port.

`RequestContextMiddleware` consumes the writer only and writes only validated HTTP-owned `CLIENT_IP`, `SCHEME`, `HOST`, `PATH`, and `USER_AGENT` values under the existing enrichment policy. `HttpServiceProvider` requires both context ports and supplies them through canonical declarative service references. Both resolve to the same shared Foundation-owned `ContextStore` in source and compiled containers. HTTP MUST NOT require, register, or downcast to the concrete store, redefine either binding, or execute context clearing or reset. See `docs/ssot/context-store.md`.

`ContentNegotiationMiddleware` consumes the same shared context writer only and is the sole authorized semantic writer of `ContextKeys::HTTP_RESPONSE_FORMAT`. Successful enabled negotiation publishes exactly one `json` or `html` value before downstream delegation, independently of HTTP request-context enrichment and request identity preparation. Canonical strict rejection performs no context write. The middleware does not acquire context read, removal, snapshot, clearing, or reset authority. Successful canonical Foundation reset clears the selected format. See `docs/ssot/context-keys.md`, `docs/ssot/context-store.md`, and `docs/ssot/http-middleware-wiring.md`.

HTTP request identity remains independent of Kernel-owned correlation and UnitOfWork identity. Generated request identifiers use the existing Foundation-owned `UlidGenerator` through `IdGeneratorInterface`.

The normative request-id configuration, trusted ingress requirements, identifier validation, and response finalization policy are defined by `docs/ssot/http-middleware-wiring.md`.

The fixed completion order when request preparation, pipeline execution, and response finalization succeed is:

```text
KernelRuntimeInterface::beginUnitOfWork('http')
  -> request-local Stopwatch start and optional http.request span start
  -> RequestIdPolicy::initialize() and invocation-local identity selection
  -> enabled CORS: prepare invocation-local CorsRequestState
  -> complete PSR-15 Pipeline::handle()
  -> HttpResponseFinalizer::finalize() with the selected request identifier and CORS state
  -> derive final HTTP status and outcome
  -> request-local Stopwatch stop when a valid token exists
  -> HttpRequestMetricsRecorder::record()
  -> HttpAccessLogWriter::write()
  -> HttpRequestSpanRecorder::finish()
  -> KernelRuntimeInterface::afterUnitOfWork() and Kernel-owned reset
  -> return the finalized ResponseInterface or rethrow the primary Throwable
```

An uncaught failure before request identity preparation prevents both identity preparation and pipeline execution. Failed identity preparation or invocation-local CORS state preparation prevents pipeline execution, and an uncaught pipeline failure prevents response finalization.

These failures follow the canonical fatal completion path and do not bypass eligible Kernel completion or reset responsibility.

An optional timing or observability failure cannot suppress the pipeline, replace a completed response, or replace an earlier primary Throwable. `afterUnitOfWork()` is attempted after every successful begin, including fatal paths. A failure during Kernel completion remains authoritative when there is no earlier primary Throwable. `HttpKernel` never returns an intermediate response after finalization fails.

### Decision 4: Split final-response mutation and observability into four stateless services

`HttpResponseFinalizer`, `HttpRequestMetricsRecorder`, `HttpAccessLogWriter`, and `HttpRequestSpanRecorder` are separate HTTP-owned, stateless services wired directly into `HttpKernel` through Foundation declarative DI. None implements or is tagged as PSR-15 middleware; none participates in any of the nine HTTP middleware slots. No observer interface, registry, hook, extra response pipeline, per-request observer cache, or additional reset service is introduced.

`HttpResponseFinalizer` consumes the existing `CorrelationIdProviderInterface`, validated `http.correlation.enabled` / `http.correlation.header_name` settings, the mandatory shared `RequestIdPolicy`, and the mandatory shared `SecurityHeadersPolicy`.

It applies the enabled Kernel-owned correlation response-header policy before the independently enabled HTTP-owned request-id response-header policy.

Before applying the request-id header, the finalizer verifies exact equality between the initially selected invocation-local request identifier and the current `ContextKeys::REQUEST_ID` value obtained through `RequestIdPolicy`.

Missing, invalid, or substituted enabled request identity causes deterministic fatal completion without regenerating or repairing context.

After successful identity-header finalization, the finalizer consumes the invocation-local `CorsRequestState` supplied by `HttpKernel`, removes owned CORS response headers, applies eligible admitted headers, and merges Vary when CORS is enabled.

`CorsPolicy::varyHeaders()` owns selection of CORS-required Vary dimensions. `HttpResponseFinalizer` reads the existing PSR-7 Vary field values and delegates field-value evaluation and merging to the shared Foundation `VaryHeaderMerger` mechanism.

The finalizer supplies null for an absent Vary header or the actual field-value array for a present header, together with the ordered required CORS dimensions. The shared mechanism owns token validation, case-insensitive deduplication, first-occurrence casing, deterministic append order, wildcard preservation, and malformed-input fail-closed behavior.

The HTTP finalizer owns immutable application of the merged value and validates the resulting response interface. It does not maintain another Vary parser or merger.

Problem Details independently consumes the same Foundation mechanism for its representation-dependent Accept dimension. CORS finalization preserves that dimension when applicable and appends missing CORS-required dimensions without repeating renderer selection or error rendering.

Foundation does not own CORS policy, representation selection, cache-control policy, PSR response mutation, or HTTP final-response completion.

The exact response-finalization sequence is correlation-header application, request-id verification and application, CORS response-header application and Vary merging, and configured security-header application.

Each stage consumes the response returned by the preceding successful immutable mutation. Disabled identity-header application must not bypass applicable CORS or security-header finalization.

A failure during identity-header finalization prevents subsequent CORS and security-header mutations. CORS finalization failure prevents subsequent security-header mutations and propagates through the canonical HttpKernel fatal completion path.

CORS finalization consumes the completed admission decision without independently re-evaluating the original request or inferring admission from an HTTP response status.

`SecurityHeadersPolicy` is an immutable shared configuration dependency registered through canonical Foundation declarative DI independently of feature enablement. It owns validated security-header values and their application order; response mutation belongs exclusively to `HttpResponseFinalizer`.

Enabled response-header finalization policies apply according to their respective eligibility requirements to normally returned responses, request-phase and post-decorator short-circuit responses, HTTPS redirects, returned maintenance responses, admitted CORS preflight responses, ordinary JSON, HTML and status-only Problem Details responses, and fixed emergency responses returned by the selected outermost error boundary.

An empty error body or absent representation Content-Type does not bypass applicable response-header finalization or canonical HTTP request completion.

When CORS is enabled, only a completed allowed admission decision grants owned CORS response headers. Allowed non-preflight admission remains applicable to canonical error responses returned after admission. An admitted preflight grants its headers only when the returned response retains status `204`.

Blocked and undecided admission cannot grant CORS response headers. Disabled CORS leaves existing downstream CORS headers and Vary unaffected.

CORS and security-header finalization follow outermost error conversion because ordinary post decorators cannot decorate a response constructed after their downstream Throwable has unwound the middleware chain.

The existing finalizer retains its constructor dependencies. `CorsPolicy` is a mandatory shared immutable dependency of `HttpKernel`, `CorsMiddleware`, and `MethodOverrideMiddleware`; `CorsRequestState` is supplied to the existing finalizer as invocation-local state.

The CORS admission and response-finalization architecture is governed by [ADR-0044](./ADR-0044-cors-middleware.md), with normative execution and mutation requirements in `docs/ssot/http-middleware-wiring.md`.

The finalizer uses immutable PSR-7 response mutation, consuming the preceding successful response mutation result. Configured non-empty security headers replace matching response headers case-insensitively. Empty optional settings leave application-provided headers unchanged.

The finalizer does not generate identities or modify the response body, status, or unrelated headers. Its deterministic mutation sequence does not establish a PSR-7 serialized header iteration or transport wire-order guarantee.

`HttpRequestMetricsRecorder` consumes the existing `MeterPortInterface` and emits only the canonical `http.request_total` and `http.request_duration_ms` measurements with approved bounded dimensions. `HttpAccessLogWriter` consumes the existing `Psr\Log\LoggerInterface`, and `HttpRequestSpanRecorder` consumes the existing `TracerPortInterface` and an invocation-local `SpanInterface` handle. Optional unselected observability modules retain Foundation noop bindings; the four HTTP services do not introduce backend implementations or source dependencies on optional platform observability packages.

Only a successfully finalized response provides the canonical final HTTP status. A final status below `400` maps to `success`; `400..599` maps to `handled_error`. An uncaught request identity preparation, CORS state preparation, pipeline, or finalization Throwable maps to `fatal_error` and fixed observability status `unknown`, even if an intermediate response existed. `HttpKernel` supplies the bounded original transport method classification, status, outcome, and non-negative duration to all request-level recorders; metrics and logging must not infer them from a middleware-local result or the effective overridden method.

### Decision 5: Keep timing and tracing handles request-local

`HttpKernel::handle()` alone retains the Foundation `Stopwatch` start token, any `SpanInterface` returned from `HttpRequestSpanRecorder::start()`, the initially selected request identifier used for final-response identity verification, the current response, canonical completion fields, and the primary Throwable. These values are never stored in shared service properties, mutable singleton registries, or process-global context. A valid Stopwatch token is stopped at most once; unavailable timing yields a fixed safe zero duration. A successfully started span is ended once after final outcome attributes are set, including failure paths.

Inbound `TraceContextMiddleware` reuses `ContextPropagationInterface` to extract and validate W3C traceparent context on the PSR-15 request side. The current `TracerPortInterface` cannot accept an explicit parent context when starting a span, so extraction does **not** establish automatic parent-child linkage for `http.request`. Any future parent-context support requires a deliberate tracing-contract decision, not an HTTP-local propagation store, second tracer, or changed Kernel UoW lifecycle.

### Decision 6: Keep HTTP completion logging producer-owned and sink-neutral

`HttpAccessLogWriter` is the producer of the static `http.request.completed` event through the canonical PSR-3 `LoggerInterface`. It receives only the bounded completion method, status, outcome, integer-millisecond duration, and optional Kernel-owned correlation id from `HttpKernel`. It emits at most one safe completion record for an enabled request, with `route_template='unknown'` fixed independently of terminal system-endpoint dispatch.

`platform/http` does not own general application route matching, application routing metadata extraction, application routing handoff creation, inferred path templates, or a route-template registry.

Canonical system-endpoint dispatch does not supply route-template metadata to the access-log writer. The writer never reconstructs a route from a raw URI, path, query, handler result, `ContextStore`, or an original immutable request. It does not log request/response headers, cookies, credentials, bodies, raw exception messages, or arbitrary request context.

The HTTP-owned `coretsia.http.cors_state` request attribute is a separate invocation-local CORS decision handoff. It contains original OPTIONS classification and the recorded admission decision, not application routing metadata or a route template.

`HttpKernel` creates and retains the state within the invocation. `CorsMiddleware` completes the admission decision and removes the internal attribute before downstream application processing. `HttpResponseFinalizer` consumes the original state object after the pipeline returns.

The CORS handoff does not authorize ContextStore access, route-template inference, diagnostic export, shared state registration, or additional reset handling. It does not alter the existing protected application routing attribute or activate routing-input protection.

The architectural handoff decision is recorded in [ADR-0044](./ADR-0044-cors-middleware.md); its normative contract is defined by `docs/ssot/http-middleware-wiring.md`.

`docs/ssot/logging-policy.md` remains authoritative for the producer-neutral sink contract: accepted context shapes, canonical admission, redaction, formatting, and failure behavior. The HTTP producer must supply safe values; the sink does not derive or reinterpret HTTP status/outcome relationships. `HttpAccessLogWriter` does not import concrete `platform/logging` classes, create another logging pipeline or redaction owner, or bypass the Foundation noop logger when Logging is unselected.

`HttpsRedirectMiddleware` owns redirect-decision observations independently of final HTTP request completion. It uses the existing meter and PSR-3 logger through the respective `http.metrics.enabled` and `http.access_log.enabled` settings. Redirect decisions do not establish the final HTTP request outcome or introduce another completion observer. Canonical metric names, bounded event fields, enablement, failure isolation, and redaction requirements remain defined by `docs/ssot/observability.md`.

`MaintenanceMiddleware` owns maintenance-decision observations independently of redirect decisions and final HTTP request completion. It uses the existing meter and PSR-3 logger through `http.metrics.enabled` and `http.access_log.enabled`. Completed maintenance decisions and safe state-failure warnings follow `docs/ssot/observability.md` without introducing additional spans, completion observers, or lifecycle hooks.

`CorsMiddleware` owns CORS admission-decision observability independently of maintenance, redirect, terminal endpoint, debug, and finalized HTTP request observations.

It uses the existing tracer, meter, and PSR-3 logger through the independently validated `http.tracing.enabled`, `http.metrics.enabled`, and `http.access_log.enabled` settings.

CORS observations describe completed admission decisions or admission-processing failures, not finalized HTTP response status or Kernel UnitOfWork outcomes. They introduce no additional request-completion observer, shared request-state registry, ContextStore ownership, or reset contribution.

Exact CORS span, metric, warning event, enablement, completed-decision semantics, disclosure requirements, and isolated failure behavior remain governed by `docs/ssot/observability.md`.

`MethodOverrideMiddleware` owns method override decision observations independently of request-level completion. Its decision observations complete before downstream delegation or primary Throwable propagation, reuse the canonical observability ports and independently validated HTTP settings, and follow the bounded schemas, enablement, and failure-isolation rules in `docs/ssot/observability.md`. They do not replace original transport method classification or establish final HTTP status or Kernel UnitOfWork outcomes.

`ContentNegotiationMiddleware` owns negotiation decision observations independently of request-level completion. Successful selection observations complete only after successful context publication and before downstream delegation. Strict rejection and unexpected failures retain their distinct decision classifications. The middleware reuses the canonical observability ports, independently validated HTTP settings, bounded observation schemas, and failure-isolation rules defined by `docs/ssot/observability.md`. Negotiation observations do not establish the actual response representation, final HTTP status, or Kernel UnitOfWork outcome. The selected format is not added to HTTP request-level metric labels, span attributes, or access-log fields.

`FallbackRouter` owns terminal system-endpoint decision observability through `MeterPortInterface`. The validated `http.metrics.enabled` setting controls the canonical `http.system_endpoint_total` counter with exactly the `operation`, `status`, and `outcome` labels.

When metrics are enabled, completed response decisions trigger a counter increment attempt after successful response construction. The intentional error decision triggers a counter increment attempt immediately before throwing, with status `unknown`. Emission failures are isolated without retries, replacement of a completed response, or suppression of the intentional Throwable.

Ordinary system-endpoint decisions remain independent of subsequent response decoration, finalization, request completion, and Kernel lifecycle outcomes. They do not introduce another completion observer, access-log event, request span, or reset boundary.

`DebugRouter` owns separate debug-decision observability. The validated `http.metrics.enabled` setting controls `http.debug_total` with exactly the `operation` and `outcome` labels. Operations are `headers`, `modules`, `config`, and `cache`; outcomes are `allowed` and `blocked`. When enabled, each completed eligible decision attempts exactly one increment with value `1`. Independently, `http.access_log.enabled` controls the PSR-3 warning event `http.debug.blocked` with exactly the producer-supplied field `operation` for a blocked decision.

An allowed decision completes after successful diagnostic response construction; a blocked decision completes before the fixed forbidden exception propagates. Unmatched or ineligible requests, missing authorized config keys, and unrelated handler or response-construction failures do not complete debug decisions. Meter and logger failures are isolated independently without retries. Debug decisions are not duplicated through `http.system_endpoint_total` and remain independent of subsequent response finalization and request completion. They do not introduce additional request spans, route metadata, completion observers, or lifecycle ownership.

Canonical decision observability remains defined by `docs/ssot/observability.md` and `docs/ssot/http-system-endpoints.md`.

### Decision 7: Use declarative, target-local PSR-17 factory selection

The validated Phase B `http` configuration subtree is supplied to `HttpServiceProvider::define()` through `ContainerDefinitionContext::configRoot('http')`. `http.factory` is the one explicit selector; its exact allowed values are `external`, `nyholm`, `guzzlehttp`, `laminas`, and `slim`, with default `external`. It does not accept `auto`, arbitrary class names, installation paths, or implementation-specific constructor expressions.

`HttpServiceProvider` uses the following fixed package-owned class-string mapping for the four PSR-17 factory roles:

```text
nyholm     ResponseFactoryInterface        -> Nyholm\Psr7\Factory\Psr17Factory
           StreamFactoryInterface          -> Nyholm\Psr7\Factory\Psr17Factory
           ServerRequestFactoryInterface   -> Nyholm\Psr7\Factory\Psr17Factory
           UriFactoryInterface             -> Nyholm\Psr7\Factory\Psr17Factory

guzzlehttp ResponseFactoryInterface        -> GuzzleHttp\Psr7\HttpFactory
           StreamFactoryInterface          -> GuzzleHttp\Psr7\HttpFactory
           ServerRequestFactoryInterface   -> GuzzleHttp\Psr7\HttpFactory
           UriFactoryInterface             -> GuzzleHttp\Psr7\HttpFactory

laminas    ResponseFactoryInterface        -> Laminas\Diactoros\ResponseFactory
           StreamFactoryInterface          -> Laminas\Diactoros\StreamFactory
           ServerRequestFactoryInterface   -> Laminas\Diactoros\ServerRequestFactory
           UriFactoryInterface             -> Laminas\Diactoros\UriFactory

slim       ResponseFactoryInterface        -> Slim\Psr7\Factory\ResponseFactory
           StreamFactoryInterface          -> Slim\Psr7\Factory\StreamFactory
           ServerRequestFactoryInterface   -> Slim\Psr7\Factory\ServerRequestFactory
           UriFactoryInterface             -> Slim\Psr7\Factory\UriFactory
```

`Nyholm` and `Guzzle` each use one shared concrete factory service for all four PSR-17 interfaces. `Laminas` and `Slim` use four distinct concrete services. For built-in selections, the provider contributes only the selected class-service definition or definitions and the four corresponding canonical aliases. Installed but unselected implementations do not change definitions or selection.

`http.factory=external` is explicitly application/distribution-owned: `platform/http` contributes no concrete factory classes or replacement aliases. The HTTP runtime requires effective `ResponseFactoryInterface` and `StreamFactoryInterface` services for response production. An entrypoint that constructs a PSR-7 server request additionally requires effective `ServerRequestFactoryInterface` and `UriFactoryInterface` services through its existing declarative DI. The consuming application or distribution selects, installs, and registers compatible implementations; this decision does not prescribe its provider-registration mechanism. No concrete PSR-7/17 library is a mandatory production dependency of `platform/http`. Its external protocol dependencies are the PSR-7/15/17 interfaces and the existing PSR Container and Logging contracts, alongside its declared Coretsia core dependencies.

### Decision 8: Separate canonical container composition from executable HTTP readiness

`ContainerDefinitionBuilder`, `ContainerDefinitionContext`, Foundation service/alias operations, and canonical completeness validation remain the only container-definition system. Definition production is deterministic and does not inspect installed vendor packages, instantiate a factory, or probe `class_exists()`. The canonical later-binding-wins policy remains authoritative for repeated service and alias definitions; `platform/http` does not reject a collision merely because it occurred.

After the canonical target container has been composed, but **before** resolving `HttpKernelInterface` or constructing its executable middleware pipeline, the owning HTTP entrypoint MUST invoke `HttpRuntimeEntrypointGuard::assertEntrypointAllowed()`. This boundary checks explicit `platform.http` participation, delegates Kernel driver-matrix validation, validates the final effective `ResponseFactoryInterface` and `StreamFactoryInterface` bindings, and then establishes selected Routing readiness. For built-in `http.factory` selections it verifies that the selected response/stream implementation classes are Composer-autoloadable, that the effective bindings implement their PSR-17 contracts, and that their concrete classes match the exact selected mapping. `external` accepts any compatible effective application-owned response/stream bindings without a built-in identity constraint.

An entrypoint that constructs a `ServerRequestInterface` MUST additionally invoke `HttpRuntimeEntrypointGuard::assertServerRequestFactoriesAllowed()` before request construction. This separate boundary validates the effective `ServerRequestFactoryInterface` and `UriFactoryInterface` bindings against the same explicit selector and built-in identity policy. An entrypoint that already receives a constructed PSR-7 server request does not require request-construction factory readiness and retains the ordinary response/stream readiness contract.

A later override is permissible under Foundation DI precedence; it becomes a readiness failure only when the final effective binding violates the configured built-in selection or required PSR-17 contract. Missing external bindings fail through canonical container completeness or resolution, rather than a separate HTTP dependency-graph validator. Missing selected vendor classes, incompatible services, and built-in identity mismatches fail deterministically before request construction or executable HTTP runtime construction. No implicit alternative provider is consulted, no installed package is treated as a selection, and Kernel does not select a PSR-7/17 implementation.

After response/stream factory validation, the guard resolves `Coretsia\Contracts\Routing\RoutingArtifactReadinessInterface` and invokes `assertReady()` only when `platform.routing` is enabled in the effective target `ModulePlan`. A missing or incompatible readiness binding, or an inability to establish readiness, prevents HTTP runtime construction. The typed HTTP readiness boundary does not expose container diagnostics or internal Routing artifact failure details. A generic inability to establish selected Routing readiness is not a diagnosis of a particular missing or invalid artifact. If Routing is not enabled, neither the port nor `routes.php` is required. HTTP does not implement Routing artifact validation or application matching; it introduces no direct dependency on `platform/routing`. See `docs/ssot/routing-artifact.md`.

The selected configuration and ordered canonical definitions are source/compiled container inputs. Changing `http.factory` changes the applicable factory definitions and effective aliases, and MUST participate in the existing configuration-derived container artifact fingerprint/invalidation semantics. Source and compiled containers MUST preserve equivalent service identity, factory compatibility, tag metadata, effective middleware order, and terminal resolution; there is no runtime-only factory path or second container.

### Decision 9: Preserve owner-supplied Kernel runtime-driver contributions

`HttpRuntimeEntrypointGuard` is HTTP-owned and accepts the selected target's `ModulePlan`, canonical `ConfigRepositoryInterface`, final effective canonical container, and explicit caller-supplied `RuntimeDriverContributions`. It delegates unchanged to the existing `RuntimeDriverResolver::resolve($config, $contributions)` and preserves Kernel's canonical driver matrix errors. It does not infer implementation availability from a driver value, reinterpret Worker contributions, or extend the Kernel matrix.

An empty `RuntimeDriverContributions::fromDrivers([], [])` is valid only when the owning entrypoint has no additional selected driver contributions. In particular, a selected Worker HTTP driver must not be silently discarded by replacing contributions with an empty set. Module participation, Kernel driver-matrix compatibility, PSR-17 effective factory readiness, conditional Routing artifact readiness, and transport-adapter/executable readiness are distinct checks with distinct owners. Transport-specific checks remain with the consuming HTTP entrypoint or integration.

This owner-local guard avoids a generic `RuntimeEntrypointGuard`, a new `RuntimeCapability::HTTP` marker, a second capability registry, or new Kernel-to-platform package knowledge.

### Decision 10: Preserve error, security, and state ownership boundaries

HTTP-owned exceptions, including bad-body, invalid-JSON, trusted-host, invalid method override, and strict content negotiation failures, are classified by the single shared `HttpExceptionMapper` contribution through `ReservedTags::ERROR_MAPPER` and the contracts-level `ExceptionMapperInterface`. That does not make `platform/http` a second error-normalization owner. A selected outermost Problem Details middleware remains responsible for converting captured Throwables into safe HTTP responses through the canonical error handler, public-model adaptation, ordinary renderer selection, and fixed emergency response policy. Unhandled failures retain their original Throwable precedence through `HttpKernel` completion.

`HttpKernel`, `Pipeline`, the stack builder, `RequestIdPolicy`, `SecurityHeadersPolicy`, `HttpsRedirectPolicy`, `HttpsRedirectMiddleware`, `MaintenanceMiddleware`, `MaintenanceStateStore`, `MethodOverridePolicy`, `MethodOverrideMiddleware`, `ContentNegotiationPolicy`, `ContentNegotiationMiddleware`, and the dedicated finalization services have no shared mutable request state or additional `kernel.reset` registrations. Optional logging, metrics, span, and timer failures are isolated from the HTTP result and from Kernel completion precedence. Raw request values, credentials, exception diagnostics, route parameters, and arbitrary runtime context must not be exported into metric labels, access logs, public error bodies, or span attributes merely because they were visible during request processing.

`RequestIdPolicy` does not participate in middleware discovery, lifecycle hook registration, or reset discovery. It does not establish authenticated identity, authorization information, or upstream trust.

The selected request identifier must remain unchanged throughout the HTTP UnitOfWork on conforming execution paths and is cleared by successful canonical Foundation reset. Neither selected request identifiers nor rejected upstream values are added to HTTP completion logs, metrics, or span attributes.

The dependency boundary prohibits direct production imports of optional concrete `platform/errors`, `platform/problem-details`, `platform/redaction`, `platform/logging`, `platform/tracing`, and `platform/metrics` implementation classes. Optional integration uses existing contracts, tag contributions from selected modules, and Foundation noop fallbacks. Compile-time import rules remain governed by `docs/architecture/DEPENDENCIES.md`.

The HTTP runtime does not depend on concrete HttpApp implementations or require the HttpApp Composer package or runtime module. Canonical application role identities are validated as exact composition identities without introducing reverse implementation dependencies.

HttpApp consumes only the explicitly public HTTP Pipeline composition API. Middleware-producing packages do not consume HTTP-internal composition or execution services merely to register middleware contributions.

### Decision 11: Separate maintenance middleware participation from application-local runtime activation

`http.maintenance.enabled` controls static middleware participation for the effective HTTP target. It defaults to `true` and does not represent active maintenance state. `http.maintenance.retry_after_default_seconds` supplies the configured default retry delay.

`MaintenanceStateStore` owns application-root-local maintenance state access for HTTP and CLI. It resolves the existing Kernel-owned `RuntimePathContext::applicationRoot()` and uses the fixed runtime state directory `var/maintenance` beneath that root, independently of the current working directory or selected application target.

The directory contains the regular `enabled` flag, optional version-1 `message.json`, and persistent `maintenance.lock` anchor. The presence of the regular flag activates maintenance. The optional public message does not control activation.

The state store reuses Foundation `ScopedFileLock` for cooperating shared reads and exclusive mutations, `StableJsonEncoder` for canonical message serialization, and `StableJsonDecoder` for strict message reconstruction. It owns safe filesystem validation and same-directory file publication without introducing another locking or JSON serialization subsystem.

Maintenance state is evaluated on each participating request and is not cached in shared runtime services. Confirmed inactive state delegates normally. Invalid optional message state retains active maintenance and uses the generic response. Unavailable maintenance state fails closed, except for the exact `/_alive` downstream bypass.

`HttpServiceProvider` registers the canonical shared `MaintenanceStateStore::class` binding and maintenance middleware through Foundation declarative DI with explicit dependencies on the existing runtime path context, Foundation lock service, selected PSR-17 factories, observability ports, and validated configuration.

The HTTP runtime provider does not resolve maintenance state or embed application-root paths during definition production. It does not register maintenance command services or `cli.command` tags.

`HttpConsoleServiceProvider` independently owns the canonical declarative definitions and `ReservedTags::CLI_COMMAND` registrations for `maintenance:enable`, `maintenance:disable`, and `maintenance:status`.

The provider is admitted through the validated `platform.http` installed-project Console contribution declaration. All three commands declare project scope with empty static and effective target lists, a null selector, and actual tag priority `0`.

Their availability within successfully resolved Console composition depends on physical installation of the owning package and canonical contribution admission. It does not require HTTP runtime-module enablement, configured Web or API membership, successful Web or API ModulePlan resolution, or enabled maintenance middleware participation. Explicit Console HTTP runtime-module exclusion does not suppress the installed-project contribution.

The Console provider requires the existing Kernel-owned `RuntimePathContext` and Foundation-owned `ScopedFileLock` services. It registers the existing `MaintenanceStateStore` implementation under the dedicated package-internal service identity `platform.http.console.maintenance-state-store`.

Maintenance commands consume this command-side service identity. HTTP middleware independently consumes the native shared `MaintenanceStateStore::class` binding.

Both service identities resolve the same authoritative application-root-local `var/maintenance` directory, state files, persistent lock anchor, version-1 message contract, and Foundation scoped-lock policy.

Both providers remain composable within the same container without replacing each other's service bindings. Their distinct service identities MUST NOT introduce a second physical state store, state schema, state directory, or locking policy.

Maintenance command discovery, resolution, and execution do not require HTTP defaults, HTTP configuration, PSR-17 factory resolution, middleware pipeline construction, `HttpKernel` resolution, or Web/API source-host boot.

The canonical Console contribution admission and command scope contracts are defined by `docs/ssot/modules-and-manifests.md`, `docs/ssot/runtime-container-definitions.md`, and `docs/ssot/tags.md`.

Maintenance activation is shared by participating HTTP targets using the same application root and filesystem. It does not suspend CLI or Worker execution and does not introduce target-specific maintenance state.

Runtime maintenance mutations do not modify compiled configuration, container definitions, or generated artifacts. The existing `var/maintenance` fingerprint exclusion and Kernel artifact ownership remain governed by `docs/ssot/artifacts-and-fingerprint.md`.

Successfully returned maintenance responses follow applicable post-decorator traversal and canonical `HttpKernel` response finalization. Response-construction failures and downstream Throwables retain the existing outermost error-boundary and Kernel completion semantics. Maintenance introduces no additional ContextStore writes, UnitOfWork lifecycle, or reset responsibility.

### Decision 12: Compose application matching and final action dispatch as canonical paired roles

`platform/http-app` owns concrete application matching integration and action dispatch. The canonical contributions are:

```text
Service:  Coretsia\Platform\HttpApp\Middleware\RouterMiddleware
Tag:      http.middleware.app
Priority: 100
Metadata: []

Service:  Coretsia\Platform\HttpApp\Middleware\ActionDispatchMiddleware
Tag:      http.middleware.route
Priority: -1000
Metadata: []
```

The corresponding Foundation tag identifiers are `ReservedTags::HTTP_MIDDLEWARE_APP` and `ReservedTags::HTTP_MIDDLEWARE_ROUTE`.

`HttpMiddlewareStackBuilder` validates the exact role ids, slots, priorities, and empty metadata. Neither role may participate through a manual append list, another slot, toggle metadata, or an incompatible priority. Incomplete paired participation is invalid.

`RouterMiddleware` remains in ordinary effective app-slot order. It is a non-terminal matching contribution: successful application matching and explicit reserved-path recognition attach the immutable request-local routing handoff and delegate through the remaining global middleware. Matching does not resolve or invoke the action.

`ActionDispatchMiddleware` is extracted from ordinary route-slot entries and placed after every ordinary effective tagged and manually appended route middleware, including ordinary tagged entries with priorities below `-1000`. This is an execution-role placement rule, not a different discovery order.

`HttpServiceFactory` derives application dispatch participation from `ModulePlan::hasEnabledModule('platform.http-app')`. Both canonical role ids must be present when enabled and absent otherwise. Composer installation, class availability, manual configuration, or feature toggles do not substitute for effective module participation.

The factory resolves the effective middleware sequence once through `Pipeline::resolveServices()` and validates the already resolved application role identities. Each canonical role id must resolve to its exact canonical runtime class, and that class must not participate under another service id.

A matched application handoff selects and admits the ordered route-specific middleware through HttpApp-owned policy, then constructs an invocation-local Pipeline with the captured action terminal. A reserved handoff delegates to the existing HTTP-owned terminal without route-specific middleware selection, action execution, or action observations.

Ordinary global and selected route-specific middleware retain PSR-15 short-circuit and response-unwind behavior. Successful matching does not bypass remaining ordinary global middleware. Matched action dispatch does not fall through to the system endpoint terminal.

Route-specific selection, explicit service admission, protected routing handoff, argument resolution, action invocation, and response mapping are governed by `docs/ssot/http-app-dispatch.md`.

Both compositions execute inside the existing HttpKernel invocation and Kernel UnitOfWork. Invocation-local composition introduces no shared Pipeline binding, terminal override, nested lifecycle, independent finalization, or reset executor.

HTTP recognizes the exact canonical role identities without importing concrete HttpApp or Problem Details classes. No reverse PHP source, Composer, or module dependency on `platform/http-app` is introduced.

### Decision 13: Reuse the public Pipeline with explicit continuation and routing-input policies

`Coretsia\Platform\Http\Middleware\Pipeline` is the public immutable PSR-15 composition API implementing `RequestHandlerInterface`. Its construction and service-resolution surface is:

```php
/**
 * @param list<MiddlewareInterface> $middleware
 * @param list<non-empty-string> $protectedRequestAttributes
 */
public function __construct(
    array $middleware,
    RequestHandlerInterface $terminal,
    bool $guardedContinuation,
    array $protectedRequestAttributes,
    bool $protectRoutingInputs,
);

/**
 * @param list<non-empty-string> $serviceIds
 * @return list<MiddlewareInterface>
 */
public static function resolveServices(
    ContainerInterface $container,
    array $serviceIds,
): array;

public function handle(ServerRequestInterface $request): ResponseInterface;
```

All constructor arguments are mandatory and explicit. The middleware sequence must be an actual ordered list of MiddlewareInterface instances. An empty list is valid.

`resolveServices()` validates the complete supplied service-id list before resolution, resolves each entry through the supplied canonical container in its original order, and requires a MiddlewareInterface instance for every resolved value. It performs no discovery, sorting, deduplication, independent construction, or consumer-specific admission. Explicit registration requirements for route-specific middleware remain HttpApp-owned.

The protected-attribute policy accepts an actual list of unique non-empty string attribute names. Unguarded execution requires an empty protected-attribute list and disabled routing-input protection. Enabled routing-input protection requires a non-empty protected-attribute list.

The shared global Pipeline uses the continuation policy determined by effective HttpApp participation:

- without HttpApp: `guardedContinuation = false`, `protectedRequestAttributes = []`, `protectRoutingInputs = false`;
- with HttpApp: `guardedContinuation = true`, `protectedRequestAttributes = ['coretsia.http_app.route_dispatch']`, `protectRoutingInputs = true`.

The invocation-local route-specific Pipeline uses the same implementation with guarded execution, `[RouteDispatchState::ATTRIBUTE]`, and routing-input protection enabled.

Ordinary execution preserves PSR-15 nesting and delegation without imposing guarded single-entry or protected-input constraints.

Each guarded middleware invocation receives an invocation-local downstream continuation that permits zero or one entry. Entry is consumed before protected-value validation or downstream execution and is not restored after validation failure or a downstream Throwable.

At each guarded middleware entry, the Pipeline captures configured protected attributes that are present in the incoming request, using `array_key_exists()` semantics, including explicitly present null values. Every captured key and strictly identical value must be preserved during delegation. An equivalent but distinct routing state object is not an admissible replacement.

Previously absent protected attributes may be introduced. The canonical matching contribution owns introduction of the HttpApp routing handoff.

Routing-input protection is an explicit additional policy, independent of generic protected-attribute enforcement. When enabled and at least one configured protected attribute is present at middleware entry, the continuation captures the exact request method, encoded URI path, and URI host returned by the request.

Every subsequent guarded delegation with captured routing inputs must preserve those exact values without decoding, normalization, trimming, or case folding. A changed input must be rejected before entering the next middleware or terminal. Delegating modified routing inputs and restoring them later is not permitted.

The final HttpApp dispatch and action-terminal checks remain additional boundary validation. Terminal-only routing-input validation is insufficient because intermediate middleware may make security or admission decisions using the modified request.

Guarded continuation failures use fixed LogicException messages:

```text
http-pipeline-continuation-expired
http-pipeline-continuation-reused
http-pipeline-protected-attribute-changed
http-pipeline-protected-routing-input-changed
```

The continuation expires through `finally` when its owning middleware process invocation returns or throws, including ordinary short-circuits. Expiration releases the downstream handler reference, captured protected values, and captured routing inputs. Continuations are not cloneable and cannot enter downstream execution after expiration.

All traversal, continuation, and captured request state remains invocation-local. Reusable Pipeline services do not retain executed chains or request data.

This policy permits at most one framework-owned action terminal entry per canonical matched HTTP invocation. It does not provide application transaction rollback, cross-request idempotency, retry safety, or a sandbox against deliberately hostile PHP code.

The Pipeline remains independent of routing implementations, HttpKernel lifecycle, configuration, module discovery, error mapping, ContextStore, and reset orchestration. All returned responses and propagated Throwables retain the existing outer error-boundary and canonical HTTP completion semantics.

### Decision 14: Keep classic SAPI transport in the consuming application

`platform/http` owns PSR-15 middleware composition, the `HttpKernel` request lifecycle, canonical response finalization, and the effective response/stream factory bindings. It does not read classic SAPI globals, construct a server request from SAPI input, emit native SAPI headers or body bytes, or select a consumer transport adapter.

A consuming application or distribution owns any classic SAPI host it supplies. The shipped Skeleton provides Web and API public front controllers that delegate to one shared application-owned `HttpFrontController`. Its application-owned `SapiTransport` receives the effective `ServerRequestFactoryInterface`, `UriFactoryInterface`, and `StreamFactoryInterface` explicitly; it owns only PSR-7 request construction and native response emission. It does not select factories, resolve services through a container, import concrete vendor implementations, execute middleware, finalize responses, or own UnitOfWork/reset lifecycle.

Before constructing the SAPI request or resolving `HttpKernelInterface`, the Skeleton host invokes both HTTP readiness boundaries: `assertEntrypointAllowed()` for HTTP module, Kernel driver, response/stream factory, and selected Routing readiness; and `assertServerRequestFactoriesAllowed()` for request-construction factories. The standalone SAPI host additionally requires the effective `kernel.runtime.http_driver` to be `http.classic`. That host-specific restriction does not extend or duplicate the Kernel driver matrix. Alternative HTTP adapters own their own transport and transport-specific readiness; an adapter that receives an already constructed PSR-7 request does not require the classic SAPI request-construction path.

The classic SAPI host must establish the following effective PHP configuration before request execution:

```ini
enable_post_data_reading = Off
```

`enable_post_data_reading` is a host-owned PHP `INI_PERDIR` directive. Neither the consumer transport nor `platform/http` may attempt to change it during application execution through `ini_set()`.

`SapiTransport` validates the effective directive before native input-stream acquisition or PSR-7 request construction. Enabled, unavailable, or unrecognized effective values fail closed.

Native transport readiness failure follows the consumer-owned fixed HTTP `503` response with reason `http-transport-not-ready`, before canonical HttpKernel execution or HTTP UnitOfWork begin.

Unexpected PSR factory, stream-construction, and incompatible request-mutation failures remain infrastructure failures and follow the consumer-owned fixed HTTP `500` response. They must not be classified as native transport readiness failure or invalid client input.

After successful readiness and native request-input admission, `SapiTransport` transfers the complete unread `php://input` stream to the selected PSR-17 stream factory and the constructed immutable PSR-7 request.

The transport owns native stream acquisition and request construction, not request-body buffering, size admission, body-format decoding, or parsed-body publication.

The consuming application owns the concrete host configuration, readiness implementation, and deployment mechanism. The normative consumer-to-HTTP transport integration contract is governed by `docs/ssot/http-middleware-wiring.md`.

The Skeleton host constructs one PSR-7 request, calls `HttpKernelInterface::handle()` exactly once, and passes the returned finalized response to `SapiTransport::emit()` exactly once. Kernel and `HttpKernel` retain UnitOfWork and reset ownership. The consumer transport does not add a second request lifecycle, middleware pipeline, response finalizer, error-normalization path, or Problem Details renderer. Fixed emergency presentation when no usable canonical runtime response is available remains consumer-owned and does not replace canonical runtime error handling.

### Decision 15: Share bounded request-body reading and keep format parsing in HTTP middleware

`platform/http` owns canonical request-body size admission and body-format parsing independently of the consuming transport implementation.

`RequestBodySizeLimitMiddleware` owns unconditional request-body size admission before method override, content negotiation, and either body parser. The effective `http.request.max_body_bytes` setting is the single shared inbound request-body byte budget.

The package-internal stateless `BoundedRequestBodyReader` centralizes bounded PSR-7 stream reading and preservation for `RequestBodySizeLimitMiddleware`, `JsonBodyParserMiddleware`, and `FormBodyParserMiddleware`.

Seekable bodies retain their original stream identity and cursor position. Complete unread non-seekable bodies are reconstructed through the selected PSR-17 stream factory and published through immutable PSR-7 request mutation.

Non-seekable cursor admission fails closed. `tell()` must succeed and report offset `0` before reading. A detectable non-zero cursor retains `BodyTooLargeException`; unavailable cursor information throws `RuntimeException('http-request-body-stream-invalid')` before reading or stream reconstruction.

The shared reader owns stream mechanics and byte-budget enforcement, not Content-Length admission policy, media-type selection, body-format decoding, ContextStore access, observability, or request lifecycle.

`RequestBodySizeLimitMiddleware` and `FormBodyParserMiddleware` preserve stream and factory infrastructure failures. `JsonBodyParserMiddleware` retains its `BadJsonException::invalid()` normalization for failures originating within its bounded reader call.

`JsonBodyParserMiddleware` and `FormBodyParserMiddleware` participate sequentially and independently at priorities `810` and `800`, after applicable method override and content negotiation.

The form parser consumes the same bounded request-body byte budget as the JSON parser and delegates deterministic URL-encoded decoding to the package-internal stateless `UrlEncodedFormDecoder`.

Each parser owns its eligible Content-Type and format-specific admission policy. Neither parser requires the other parser or CORS to be enabled.

Accepted parsed data is published exclusively through immutable PSR-7 `withParsedBody()` and remains accessible through `getParsedBody()`. Accepted raw request-body availability is preserved for downstream processing.

Invalid URL-encoded form input throws `BadFormException` without downstream delegation or partial parsed-body publication. Its canonical HTTP `400` descriptor is contributed through the existing package-owned `HttpExceptionMapper` and `ReservedTags::ERROR_MAPPER`. The existing `BodyTooLargeException` retains canonical HTTP `413` ownership.

The Errors and Problem Details runtime packages retain canonical exception normalization, reporting, HTTP adaptation, and rendering ownership. HTTP does not introduce another mapper or local error renderer for form parsing.

Native PHP POST parsing, `parse_str()`, `request_parse_body()`, `$_POST`, and `$_FILES` are not canonical HTTP body-parsing mechanisms. HTTP parsing remains independent of PHP SAPI and native PHP input-variable limits.

Multipart parsing and uploaded-file normalization remain outside this decision.

Neither the shared reader nor the form parser introduces another body-parser registry, shared mutable request cache, parser-specific observability pipeline, ContextStore ownership, UnitOfWork lifecycle, or reset contribution.

Exact bounded reading, failure classification, media-type admission, URL-encoded field syntax, configuration limits, and immutable parsed-body publication are governed by `docs/ssot/http-middleware-wiring.md`.

## Consequences

### Positive consequences

- One deterministic PSR-15 chain preserves ordinary short-circuit response decorators and keeps error conversion outside their response-unwind path.
- Canonical terminal system endpoints reuse Foundation-owned reserved-path matching, explicit shared dependencies, deterministic response construction, and the existing error boundary without introducing general application routing or another route registry.
- Terminal endpoint decisions remain independently observable without changing finalized HTTP request status, outcome, or Kernel lifecycle semantics.
- Application matching preserves ordinary downstream global middleware participation, and action dispatch occupies the canonical final effective route position.
- Global and invocation-local route-specific middleware share one public Pipeline and middleware service-resolution implementation.
- Guarded continuations preserve the routing handoff and routing inputs across middleware boundaries and prevent repeated or expired downstream entry without another request lifecycle.
- Middleware producers retain independent Foundation-owned registration and service-resolution boundaries without acquiring unnecessary HTTP implementation dependencies.
- `HttpKernel` observes only finalized response state, including selected Problem Details responses, without introducing another observer pipeline.
- When enabled, HTTP request identity is available before middleware execution and remains independent of middleware ordering, Kernel correlation identity, and correlation response-header enablement.
- Exact invocation-local identity verification prevents substituted context identifiers from being emitted as finalized request-id response headers.
- Independently enabled security headers apply to every successfully returned pipeline response, including mapped and emergency responses produced by the selected outermost error boundary.
- Invocation-local CORS admission survives downstream error conversion and enables deterministic response-header application without independent request-policy re-evaluation or another finalization service.
- HTTPS redirects use validated explicit destination authorities and canonical proxy scheme metadata without introducing another proxy trust or request context policy.
- Application-local maintenance activation and public message updates take effect without rebuilding compiled configuration, reconstructing the HTTP pipeline, or restarting application processes.
- Maintenance short-circuits downstream request processing while preserving request identity preparation, the selected outermost error boundary, applicable response decorators, final-response hardening, and Kernel-owned completion.
- HTTP and CLI share one filesystem-backed maintenance state owner without introducing another runtime-state registry.
- Distinct stateless completion services preserve single-purpose DI boundaries, independent failure isolation, and Kernel-owned UoW/reset semantics.
- Explicit PSR-17 selection maps all four factory roles to either one shared implementation or the selected implementation's canonical role-specific services without requiring a mandatory vendor package.
- Canonical declarative definitions and later-binding-wins semantics remain identical in source and compiled containers.
- Response/stream readiness remains mandatory for executable HTTP runtime construction, while server-request/URI readiness is required only from an entrypoint that constructs a PSR-7 server request.
- Entry-point readiness rejects missing or mismatched selected implementations before request construction or executable HTTP runtime construction without modifying Kernel driver resolution.
- Consumer-owned classic SAPI transport keeps SAPI globals and native response emission outside `platform/http` while reusing the canonical HTTP runtime and finalized response.
- Fail-closed native post-data-reading readiness preserves the consumer-to-HTTP complete-unread-body contract before request construction.
- Shared bounded PSR-7 reading provides consistent byte-budget enforcement and raw-body preservation across request admission and independently enabled JSON and URL-encoded form parsing.
- HTTP access-log events reuse the producer-neutral logging sink and its redaction policy without importing concrete Logging implementations.

### Trade-offs

- The consuming HTTP application or distribution must install compatible PSR-7/17 packages and provide every binding required by its host for `external` selection. A classic SAPI host requires all four factory interfaces; an entrypoint receiving an existing PSR-7 request requires only the response/stream factories used by the HTTP runtime.
- A built-in selection whose vendor classes are not autoloadable can be represented declaratively but cannot pass HTTP executable readiness.
- Middleware that short-circuits within a post slot can prevent inner middleware from running, as required by standard PSR-15 semantics.
- Effective HttpApp participation requires the canonical matching and final dispatch pair, mandatory outermost Problem Details participation, and guarded continuation execution.
- Middleware participating in guarded application composition must not retry or retain downstream continuations. Admission decisions based on original transport inputs, including CORS, must execute before applicable rewriting. Routing-input rewriting must occur before matching and before applicable admission decisions based on effective routing inputs. Canonical method override must preserve preceding admission decisions through the target-method checks defined in `docs/ssot/http-middleware-wiring.md`. Subsequent rewriting must not retroactively change completed CORS admission or preflight classification.
- Guarded continuation failures do not imply rollback of action side effects or application-level idempotency.
- Inbound traceparent extraction cannot automatically establish a request span's parent without a future change to the tracing port contract.
- Terminal system-endpoint dispatch does not establish application route-template metadata; the canonical access-log value remains `route_template='unknown'`.
- Participating HTTP and CLI processes require compatible filesystem access to the application-local maintenance directory and shared lock anchor. Scoped lock operations may block while another cooperating operation holds an incompatible lock.
- Maintenance state is local to cooperating processes using the same application root and filesystem; it does not provide distributed synchronization or crash-transactional durability.
- Classic SAPI deployments must establish native post-data-reading readiness through effective host configuration before PHP request execution. Application code cannot repair an incompatible `INI_PERDIR` setting during the request.
- URL-encoded form parsing rejects ambiguous, conflicting, malformed, and resource-limit-exceeding fields rather than silently normalizing, overwriting, or truncating them.
- Multipart parsing and uploaded-file normalization require separate bounded implementation and admission contracts.

## Rejected alternatives

### Introduce a generic RuntimeEntrypointGuard or new HTTP capability registry

Rejected because Kernel already owns the runtime-driver matrix while platform-specific executability belongs to the owning entrypoint. Another generic guard or capability marker would conflate driver validity with module, factory, or transport availability.

### Add a separate middleware registry, sorter, or duplicate deduplication layer

Rejected because `ReservedTags`, `TagRegistry::all()`, and `HttpMiddlewareStackBuilder` already define discovery, ordering, and effective slot participation. A parallel registry would risk different source/compiled ordering and break first-occurrence semantics.

### Execute the action directly from matching middleware

Rejected because terminal action execution from the app slot bypasses remaining ordinary global application and route middleware. Application matching and final action dispatch must remain separate canonical roles.

### Introduce a second route-specific middleware engine or move PSR-15 execution into Foundation

Rejected because the public HTTP Pipeline already owns ordered middleware composition, service-instance admission, traversal, and continuation enforcement. Foundation owns registration, discovery, ordering primitives, and canonical container resolution without requiring transport execution dependencies.

### Validate routing inputs only at the application action terminal

Rejected because intermediate global or route-specific middleware could consume changed routing inputs and restore them before terminal entry. The existing guarded Pipeline must preserve protected handoff identity and routing inputs at every subsequent guarded delegation.

### Introduce reverse HttpApp dependencies from HTTP

Rejected because optional application dispatch participates through effective module composition and exact canonical role identities. HTTP does not require concrete HttpApp classes, Composer dependencies, or runtime module dependencies to assemble its global pipeline.

### Place response decorators after request-phase middleware or run an observer pipeline

Rejected because post middleware would be skipped on ordinary early returns and a second completion chain could observe intermediate responses. The selected topology retains PSR-15 response unwinding; `HttpKernel` alone owns final-response observability.

### Apply all-response security headers through ordinary post middleware

Rejected because an ordinary post decorator cannot receive a response constructed by the outermost error boundary after downstream Throwable propagation. Moving security-header application into that boundary would also make HTTP hardening depend on optional Problem Details participation.

The canonical `HttpResponseFinalizer` applies configured security headers after the complete pipeline returns and before final-response observability, without another middleware slot, decorator traversal, or completion lifecycle.

### Let middleware or individual recorders own UnitOfWork and reset hooks

Rejected because Kernel already provides `beginUnitOfWork()` / `afterUnitOfWork()` and reset discipline. A duplicate lifecycle would risk stale context, double completion, and changed failure precedence.

### Prepare request identity through PSR-15 middleware

Rejected because request identity must be established before every entered middleware, including the outermost error boundary and response decorators. Middleware placement and short-circuit behavior must not control identity availability.

The existing `HttpKernel` lifecycle and the shared `RequestIdPolicy` provide the preparation boundary without introducing another middleware slot, priority, tag registration, or request lifecycle.

### Require one concrete PSR-7/17 package or infer the best installed implementation

Rejected because a mandatory implementation or vendor scan would make installed Composer packages silently influence runtime selection. Arbitrary configured factory FQCNs, `auto` selection, reflection-based fallback construction, package-local PSR message/factory implementations, and Kernel-owned provider selection are likewise excluded.

### Reject every later factory binding or invent an HTTP definition-conflict policy

Rejected because Foundation's canonical later-binding-wins behavior must remain intact. HTTP verifies the resulting selected class identity and PSR-17 contracts at readiness; it does not override provider precedence.

### Let external selection register fallback factories or dictate application providers

Rejected because external leaves the effective ResponseFactoryInterface and StreamFactoryInterface bindings application/distribution-owned, and also leaves ServerRequestFactoryInterface and UriFactoryInterface bindings host-owned when the consumer constructs requests. A package-owned replacement or prescribed registration mechanism would contradict that explicit boundary.

### Infer routing metadata from HTTP requests for completion logging

Rejected because raw paths, request attributes, and untrusted route parameters are not reliable canonical route templates. System-endpoint decisions do not provide an application route-template handoff. The canonical producer value remains `route_template='unknown'`.

### Write HTTP access logs through a separate logging backend or redactor

Rejected because `LoggerInterface` and the producer-neutral Logging sink already own admission, redaction, and output. A direct `platform/logging` implementation dependency or parallel log pipeline would duplicate policy and weaken package boundaries.

### Store request spans, Stopwatch tokens, or response state in shared services

Rejected because request completion and reentrant pipeline handling require invocation-local state. Shared mutable caches or extra reset registrations would violate the existing lifecycle model.

### Encode active maintenance state in compiled configuration or shared process memory

Rejected because runtime activation must remain observable across cooperating HTTP and CLI processes without recompiling configuration, rebuilding the container, or restarting long-running processes.

The effective target-local configuration controls middleware participation and the default retry delay. Application-local filesystem state independently controls runtime activation.

### Put classic SAPI request construction and response emission in `platform/http`

Rejected because the canonical HTTP runtime accepts an already constructed `ServerRequestInterface` and returns a finalized `ResponseInterface`. Reading SAPI globals and publishing native headers/body bytes are consumer-host responsibilities. A framework-owned SAPI adapter would couple the HTTP runtime to one hosting model and duplicate transport ownership for alternative adapters.

### Use native PHP POST parsing or consumer-specific body-format decoding

Rejected because native PHP parsing can consume the request body before canonical HTTP admission, introduces SAPI-specific parsing behavior, and cannot establish the shared bounded PSR-7 body-reading and deterministic decoding contracts.

Classic SAPI configuration must preserve the complete unread body. The consumer transport transfers that body, while the existing HTTP middleware pipeline owns bounded request-body admission and independently enabled format parsing.

### Introduce separate body-reader implementations or a generic parser registry

Rejected because request-body size admission and both body parsers require the same bounded PSR-7 stream-reading and preservation semantics. The shared internal reader provides that mechanism without another service registry, public parser strategy interface, or mutable body cache.

JSON and URL-encoded form parsing retain independent media-type admission and format-specific failure contracts through their canonical middleware contributions.

## Non-goals

This decision does not implement concrete application route matching algorithms, route artifact ownership, application route admission or authorization, route-specific middleware selection policy, or action resolution or invocation. It does not implement consumer-owned request-from-globals transport adapters or native SAPI response emission; those remain outside `platform/http`. It does not perform application/distribution Composer package installation or introduce a new driver matrix, HTTP capability registry, alternate DI container, PSR request/response implementation, provider-discovery mechanism, runtime factory fallback, or additional middleware tags. It does not define a second error normalization, Problem Details renderer, redaction owner, logging backend, metrics collector, span-parent linkage mechanism, observer registry, UnitOfWork lifecycle, or reset implementation. It does not infer route templates or implement multipart parsing, uploads, uploaded-file normalization, or rate limiting. It does not implement HSTS, CSP nonce generation, request-dependent security headers, TLS termination, or transport-level HTTPS enforcement.

Maintenance does not implement system endpoints, distributed maintenance-state synchronization, crash-transactional filesystem updates, target-specific activation, CLI or Worker suspension, or another generated-artifact lifecycle.

## Verification

Verification must cover the exact outer-to-inner pipeline order, priority-`1000` selected/unselected error boundary, tagged priority and manual append behavior, same-slot deduplication, cross-slot rejection, toggle metadata validation, normal and early-return decorator unwind, and Throwable precedence. It must separately verify that outer error conversion completes through `HttpKernel` finalization, not through an additional post-decorator traversal.

Application composition verification must cover exact canonical role declarations, paired participation, effective ModulePlan consistency, resolved role identity validation without duplicate service resolution, mandatory outermost Problem Details participation with HttpApp, and optional participation without it.

Verification must preserve Foundation discovery ordering, ordinary tagged and manual append order, and final action dispatch placement after all ordinary route middleware. It must cover successful matching through downstream global middleware, invocation-local route-specific composition, ordinary short-circuits, reserved-path delegation, unchanged terminal ownership, and canonical HttpKernel completion.

Public Pipeline verification must cover exact constructor and service-resolution contracts, ordinary and guarded execution modes, explicit continuation policy admission, single-entry consumption before validation, repeated and expired entry rejection, strict protected-attribute presence and value identity, exact routing-input preservation across subsequent delegations, and expiration with release of captured references.

Routing-input mutation tests must reject changed method, encoded path, or host before intermediate downstream middleware entry, including attempts to restore those values later. Source and compiled composition must preserve equivalent continuation policies and effective canonical role participation. HTTP without HttpApp must retain ordinary Pipeline execution and existing error-boundary participation semantics.

Source and compiled container tests must compare service definitions, all four effective PSR-17 aliases, factory sharing/distinction, final provider overrides, middleware tag metadata and ordering, terminal handling, and HTTP lifecycle outcomes. Factory readiness tests must distinguish response/stream readiness from server-request/URI readiness, confirm that request factories are required only by request-constructing hosts, and distinguish declarative selection from missing autoloadable classes, missing external ports, incompatible implementations, and overwritten built-in identities. They must confirm failure before request construction, `UnitOfWork`, `HttpKernel`, terminal construction, and pipeline execution. Consumer-host integration tests must verify that the standalone Skeleton SAPI entrypoint admits only `http.classic`, constructs one request, invokes the canonical HttpKernel once, and emits its finalized response once. Completion tests must cover safe final-response metrics/logging/span handling, independent optional failures, primary Throwable precedence, and the fixed `route_template='unknown'` value independently of terminal system-endpoint dispatch.

Request identity verification must cover separate mandatory writer and accessor dependencies, shared Foundation context identity in source and compiled containers, restricted owner-local read-back, disabled policy behavior, trusted upstream acceptance, canonical Foundation ULID generation, pre-pipeline context availability, exact final-response identity verification, independent identity-header enablement, deterministic fatal completion, shared declarative policy wiring, and canonical UnitOfWork reset isolation.

Response hardening verification must cover independent security-header enablement, mandatory shared policy wiring, canonical header mutation order, immutable response chaining, case-insensitive replacement, preservation of unrelated headers and empty optional settings, strict policy validation, and fatal completion on response mutation failure.

Integration verification must cover security headers on normal, request-phase and post-decorator short-circuit, redirect, returned maintenance, mapped Problem Details, and emergency responses, including independence from correlation and request-id enablement.

HTTPS redirect verification must cover canonical priority and conditional participation, same-slot deduplication, trusted and untrusted proxy handoff, independence from ContextStore enrichment, explicit target authority validation, method and status policy, encoded Location safety, downstream execution semantics, bounded redirect-decision observability, and independent observability failure isolation.

CORS integration verification must cover canonical priority and conditional participation, original-method admission, deterministic preflight construction, higher-priority short-circuit precedence, invocation-local decision handoff isolation, canonical ordinary JSON, HTML and status-only error responses after completed allowed admission, shared Foundation Vary merging, preservation of applicable representation-dependent Accept dimensions, exact immutable response-finalization ordering, and independently isolated decision observability.

Method override verification must cover canonical priority and conditional participation, source and compiled policy identity and resolution, earlier-admission preservation, immutable method replacement before matching, canonical invalid-decision handling, original transport method classification, and independently isolated decision observability according to `docs/ssot/http-middleware-wiring.md` and `docs/ssot/observability.md`.

Content negotiation verification must cover canonical priority and conditional participation, shared Foundation Accept evaluation, HTTP-owned candidate definitions and source precedence, authorized response-format publication, strict HTTP `406` rejection, independent Problem Details renderer availability, and preserved application and terminal response ownership.

Canonical error-boundary integration verification must establish that ordinary JSON, HTML, status-only, and fixed emergency responses retain the same outermost middleware participation, canonical final-response mutation, HTTP request completion, original-Throwable precedence, and Kernel-owned reset behavior independently of ordinary renderer configuration.

Shared request-body verification must cover byte-budget enforcement, bounded stream reads, seekable cursor restoration, complete unread non-seekable body admission, fail-closed cursor lookup, byte-equivalent stream reconstruction, and caller-specific infrastructure failure classification.

Form-parser verification must cover independent JSON and URL-encoded form participation, deterministic Content-Type admission, bounded nested decoding, duplicate and conflicting field rejection, immutable parsed-body publication, raw-body preservation, canonical HTTP `400` and `413` mappings, and unchanged request-completion and reset ownership.

Classic SAPI transport verification must cover effective native post-data-reading readiness, failure before native input-stream acquisition and HttpKernel execution, canonical HTTP `503` readiness responses, distinct HTTP `500` factory infrastructure failures, and installed-consumer HTTP execution with the shipped Web target's URL-encoded form-parser activation.

Maintenance verification must cover exact middleware priority and toggle metadata, static participation and dynamic activation independence, same-slot deduplication, application-root resolution, native shared declarative state-store wiring, source/compiled container parity, strict version-1 message validation, safe filesystem operations, idempotent mutations, retained-message handling, and runtime-state visibility without rebuilding services.

Provider contract verification must establish separate canonical maintenance command ownership, absence of maintenance command registrations from `HttpServiceProvider`, distinct non-conflicting state-store service identities, simultaneous provider composition, and identical application-root-local state and locking semantics.

Maintenance activation through the command-side state store must remain observable through the independently resolved native HTTP state store without introducing another physical state namespace.

Terminal integration verification must cover canonical system-endpoint eligibility and response contracts, reserved endpoint fallback semantics, earlier middleware precedence, unmatched empty-body `404` responses, mandatory shared endpoint dependencies, clock and PSR-17 binding overrides, canonical matcher consumption, intentional Throwable propagation, and independently isolated endpoint-decision observability. Endpoint decisions must not alter canonical response finalization, request-level observations, UnitOfWork completion, or reset discipline.

Debug integration verification must cover exact original-path dispatch, authoritative environment and selected-module eligibility, fail-closed IP and token admission, operation and config-key allowlists, bounded safe response projections, mandatory shared redaction dependencies, source/compiled runtime parity, boot-selected generation status, canonical forbidden normalization and public rendering, earlier middleware precedence, and independently isolated debug decisions without altering finalized request observations or UnitOfWork completion.

HTTP integration verification must cover deterministic maintenance responses, retry-delay selection, HEAD behavior, exact liveness bypass, invalid-message fallback, unavailable-state fail-closed behavior, precedence over downstream request processing, bounded decision observability, applicable post-decorator traversal, canonical finalization, Throwable precedence, and unchanged Kernel completion and reset discipline.

CLI integration verification must cover actual installed-project command discovery, exact project scope and empty effective target applicability, safe structured output, application-root isolation, target-independent runtime activation, and unchanged Kernel fingerprint, generation identity, and generated artifact bytes across maintenance mutations.

Maintenance commands must remain available without an enabled HTTP ModulePlan, including absent Web/API membership, expected Web/API target-local resolution failures, explicit Console HTTP runtime-module exclusion, and disabled maintenance middleware participation, while the owning package remains physically installed.

All three maintenance commands must execute without resolving HTTP runtime services, PSR-17 factories, or booting a Web or API source host.

Sequential HTTP isolation verification follows the requirements defined by `docs/ssot/http-middleware-wiring.md`.

## Related SSoT

- [HTTP Middleware Wiring SSoT](../ssot/http-middleware-wiring.md)
- [HTTP Middleware Catalog SSoT](../ssot/http-middleware-catalog.md)
- [HTTP System Endpoints SSoT](../ssot/http-system-endpoints.md)
- [HTTP Application Dispatch SSoT](../ssot/http-app-dispatch.md)
- [Routing and HttpApp Contracts SSoT](../ssot/routing-and-http-app-contracts.md)
- [Tag Registry](../ssot/tags.md)
- [DI Tags and Middleware Ordering SSoT](../ssot/di-tags-and-middleware-ordering.md)
- [Runtime Container Definitions (SSoT)](../ssot/runtime-container-definitions.md)
- [Config and env SSoT](../ssot/config-and-env.md)
- [Runtime Drivers SSoT](../ssot/runtime-drivers.md)
- [Routing Artifact SSoT](../ssot/routing-artifact.md)
- [UoW and Reset Contracts SSoT](../ssot/uow-and-reset-contracts.md)
- [Context Keys SSoT](../ssot/context-keys.md)
- [Context Store SSoT](../ssot/context-store.md)
- [Context Lifecycle SSoT](../ssot/context-lifecycle.md)
- [Time, IDs, and Duration SSoT](../ssot/time-ids-and-duration.md)
- [UnitOfWork Outcome Policy SSoT](../ssot/uow-outcome-policy.md)
- [Observability Naming, Metrics Catalog, and Labels Allowlist](../ssot/observability.md)
- [Logging Policy SSoT](../ssot/logging-policy.md)
- [Problem Details SSoT](../ssot/problem-details.md)
- [Sensitive Data Redaction SSoT](../ssot/sensitive-data-redaction.md)
- [Artifacts and Fingerprint Behavior](../ssot/artifacts-and-fingerprint.md)

## Related ADRs

- [ADR-0014: DI container, tags, deterministic ordering, and reset orchestration](./ADR-0014-di-container-tags-deterministic-order-reset-orchestration.md)
- [ADR-0015: ContextBag, ContextStore, and CorrelationId](./ADR-0015-context-bag-context-store-correlation-id.md)
- [ADR-0020: Kernel runtime UnitOfWork SPI](./ADR-0020-kernel-runtime-uow-spi.md)
- [ADR-0022: UnitOfWork result and outcome policy](./ADR-0022-unit-of-work-result-outcome-policy.md)
- [ADR-0027: Runtime driver resolution and compatibility matrix](./ADR-0027-runtime-driver-resolution.md)
- [ADR-0029: Kernel compiled container artifact](./ADR-0029-kernel-container-compile-artifact.md)
- [ADR-0030: Canonical Runtime Container Definitions](./ADR-0030-canonical-runtime-container-definitions.md)
- [ADR-0034: CLI Tag-First Command Catalog and Kernel Operations Consumption](./ADR-0034-cli-tag-first-command-catalog.md)
- [ADR-0037: Platform logging PSR-3 backend and sink safety](./ADR-0037-platform-logging-psr3.md)
- [ADR-0038: Platform tracing W3C traceparent propagation](./ADR-0038-platform-tracing-w3c-propagation.md)
- [ADR-0040: Platform Problem Details HTTP adaptation](./ADR-0040-platform-problem-details-http-adaptation.md)
- [ADR-0043: Platform HTTP App router middleware and action invoker](./ADR-0043-platform-http-app-router-middleware-action-invoker.md)
- [ADR-0044: CORS middleware](./ADR-0044-cors-middleware.md)
- [ADR-0045: Method override middleware](./ADR-0045-method-override-middleware.md)
- [ADR-0046: Content negotiation middleware](./ADR-0046-content-negotiation-middleware.md)
