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

# HTTP Middleware Wiring SSoT

```yaml
owner: platform/http
```

## Scope

This document is the Single Source of Truth for the platform/http execution semantics of the existing nine HTTP middleware slots: canonical PSR-15 composition, deterministic tagged and manual service-id ordering, HTTP-owned tag metadata, response decoration, canonical terminal system-endpoint integration, outermost error-boundary placement, optional HTTP request identity preparation, application-local maintenance policy, HTTPS redirect policy, CORS admission and invocation-local decision handoff, bounded PSR-7 request-body admission, deterministic method override policy, preferred response-format negotiation, JSON and URL-encoded form parsing, canonical HTTP-owned exception mapping, security-header finalization, and the boundary between middleware execution and HttpKernel final-response completion. It also defines the normative transport integration contract between consumer-owned request construction/response emission and the canonical HTTP runtime, including the shipped Skeleton classic SAPI host.

This document also owns the canonical application matching and final action dispatch composition roles, effective module participation checks, the public Pipeline composition API, and guarded continuation execution for global and invocation-local route-specific middleware.

Concrete application matching, route metadata interpretation, middleware admission, routing handoff, argument resolution, invocation, and response mapping remain governed by `docs/ssot/http-app-dispatch.md`. Canonical action-service identity and tag admission are governed by `docs/ssot/tags.md`, `docs/ssot/routing-and-http-app-contracts.md`, and `docs/adr/ADR-0043-platform-http-app-router-middleware-action-invoker.md`.

The implementation boundary is:

```text
packages/platform/http/src/Middleware/HttpMiddlewareStackBuilder.php
packages/platform/http/src/Middleware/Pipeline.php
packages/platform/http/src/Provider/HttpServiceFactory.php
packages/platform/http/src/Provider/HttpServiceProvider.php
packages/platform/http/src/Provider/HttpConsoleServiceProvider.php
packages/platform/http/src/Routing/FallbackResponses.php
packages/platform/http/src/Routing/FallbackRouter.php
packages/platform/http/src/Routing/FallbackRouterHandler.php
packages/platform/http/src/HttpKernel.php
packages/platform/http/src/RequestId/RequestIdPolicy.php
packages/platform/http/src/Maintenance/MaintenanceMessage.php
packages/platform/http/src/Maintenance/MaintenanceStateStore.php
packages/platform/http/src/Maintenance/MaintenanceMiddleware.php
packages/platform/http/src/Console/MaintenanceEnableCommand.php
packages/platform/http/src/Console/MaintenanceDisableCommand.php
packages/platform/http/src/Console/MaintenanceStatusCommand.php
packages/platform/http/src/HttpsRedirect/HttpsRedirectPolicy.php
packages/platform/http/src/Middleware/HttpsRedirectMiddleware.php
packages/platform/http/src/Cors/CorsPolicy.php
packages/platform/http/src/Cors/CorsRequestState.php
packages/platform/http/src/Middleware/CorsMiddleware.php
packages/platform/http/src/Body/BoundedRequestBodyReader.php
packages/platform/http/src/Body/UrlEncodedFormDecoder.php
packages/platform/http/src/Middleware/RequestBodySizeLimitMiddleware.php
packages/platform/http/src/MethodOverride/MethodOverridePolicy.php
packages/platform/http/src/Middleware/MethodOverrideMiddleware.php
packages/platform/http/src/Query/SingleQueryParameterReader.php
packages/platform/http/src/Negotiation/ContentNegotiationPolicy.php
packages/platform/http/src/Middleware/ContentNegotiationMiddleware.php
packages/platform/http/src/Middleware/JsonBodyParserMiddleware.php
packages/platform/http/src/Middleware/FormBodyParserMiddleware.php
packages/platform/http/src/Exception/BodyTooLargeException.php
packages/platform/http/src/Exception/BadJsonException.php
packages/platform/http/src/Exception/BadFormException.php
packages/platform/http/src/Exception/CorsBlockedException.php
packages/platform/http/src/Exception/InvalidMethodOverrideException.php
packages/platform/http/src/Exception/NotAcceptableException.php
packages/platform/http/src/Error/HttpExceptionMapper.php
packages/platform/http/config/http.php
packages/platform/http/config/rules.php
packages/platform/http/src/SecurityHeaders/SecurityHeadersPolicy.php
packages/platform/http/src/Response/HttpResponseFinalizer.php
packages/platform/http/src/Observability/HttpRequestMetricsRecorder.php
packages/platform/http/src/Observability/HttpAccessLogWriter.php
packages/platform/http/src/Observability/HttpRequestSpanRecorder.php
```

The shipped consumer-owned classic SAPI integration is implemented at:

```text
packages/applications/skeleton/apps/web/public/index.php
packages/applications/skeleton/apps/api/public/index.php
packages/applications/skeleton/apps/web/public/.htaccess
packages/applications/skeleton/apps/api/public/.htaccess
packages/applications/skeleton/apps/web/config/http.php
packages/applications/skeleton/apps/api/config/http.php
packages/applications/skeleton/bootstrap/HttpFrontController.php
packages/applications/skeleton/bootstrap/SapiTransport.php
packages/applications/skeleton/bootstrap/SapiTransportException.php
packages/applications/skeleton/bootstrap/StartupFailureResponder.php
packages/applications/skeleton/composer.json
```

This document specifies HTTP wiring and completion behavior, not a new tag registry, container, UnitOfWork implementation, error-normalization pipeline, or HTTP error renderer.

## Normative language

The words MUST, MUST NOT, SHOULD, SHOULD NOT, and MAY are normative.

## Goal

A selected HTTP target MUST execute one deterministic PSR-15 middleware chain when Kernel UnitOfWork begin and pre-pipeline request preparation succeed.

The runtime MUST preserve applicable response decorators for ordinary short-circuit responses. Request-level observability MUST consume the successfully finalized response or the canonical fatal completion result, independently of terminal system-endpoint decision observability.

Uncaught failures during Kernel-owned HTTP request preparation, pipeline execution, response finalization, or final response status validation MUST follow the canonical fatal completion path. Consumer transport readiness and SAPI request-construction failures occur before the canonical HttpKernel lifecycle and use the consumer-owned emergency presentation boundary.

The runtime MUST reuse Foundation tagged-service discovery and declarative DI, Kernel-owned UnitOfWork hooks, and the canonical Problem Details boundary when selected, without introducing another observer pipeline or request lifecycle.

When `platform.http-app` participates in the effective target module plan, canonical guarded application dispatch and outermost Problem Details participation are mandatory.

## Authority and source-of-truth boundaries (MUST)

- `docs/ssot/tags.md` owns the reserved HTTP middleware tag names. `Coretsia\Foundation\Tag\ReservedTags` is their sole code-level identifier registry.
- `docs/ssot/http-middleware-catalog.md` owns middleware taxonomy, catalog placement, optional owner participation, and cross-cutting HTTP policy. This document owns the concrete composition and execution semantics of those slots.
- `docs/ssot/http-system-endpoints.md` owns canonical terminal system-endpoint dispatch, reserved endpoint fallback responses, guarded development-only diagnostics, unmatched response semantics, and endpoint-decision measurement boundaries. This document owns their integration into the canonical PSR-15 pipeline and declarative HTTP service graph.
- `docs/ssot/di-tags-and-middleware-ordering.md` owns `TagRegistry::all()` ordering and Foundation's first-registration-wins tag deduplication.
- Foundation owns declarative service and tag registration, reserved tag identifiers, tagged discovery, deterministic discovery ordering, and canonical container service resolution. Middleware contribution registration MUST NOT require HTTP execution machinery.
- `platform/http` owns HTTP-specific metadata admission, conditional participation, global slot composition, canonical execution-role placement, and the reusable public PSR-15 Pipeline composition API. Foundation MUST NOT own PSR-15 execution.
- `docs/ssot/http-app-dispatch.md` owns concrete application matching integration, request-local routing handoff, route-specific middleware selection and admission, argument resolution, invocation, and response mapping. Canonical action-service identity and tag admission are governed by `docs/ssot/tags.md` and `docs/adr/ADR-0043-platform-http-app-router-middleware-action-invoker.md`. This document owns integration with canonical global HTTP composition and guarded continuation policy.
- `docs/ssot/runtime-drivers.md` owns Kernel driver compatibility and the HTTP-owned readiness boundaries. This document defines the normative consumer-to-HTTP transport integration contract, including readiness requirements, complete unread request-body admission, and execution ordering. The Skeleton owns its concrete classic SAPI readiness implementation, PSR-7 request construction, host PHP INI configuration and deployment configuration, and native response emission.
- `docs/ssot/errors-boundary.md` owns canonical Throwable normalization and reporting. `docs/ssot/problem-details.md` owns canonical HTTP Problem Details adaptation and rendering.
- `docs/ssot/runtime-container-definitions.md` owns declarative container operations, service binding precedence, and source/compiled container construction semantics.
- `docs/ssot/uow-and-reset-contracts.md` and `docs/ssot/uow-outcome-policy.md` own Kernel UnitOfWork and completion contracts. HTTP consumes those contracts without implementing its own hooks or reset orchestration.
- `docs/ssot/context-keys.md` owns the canonical context key registry and writer ownership. `docs/ssot/context-store.md` owns shared context access, controlled mutation through the contracts-level ports, and structural safe-write validation.
- `docs/ssot/context-lifecycle.md` owns context lifetime and canonical reset boundaries. `docs/ssot/time-ids-and-duration.md` owns Foundation identifier generation and correlation id semantics.
- This document owns HTTP-specific request-id configuration, trusted ingress requirements, identifier selection and validation, maintenance runtime-state consumption and execution policy, HTTPS redirect execution policy, CORS admission, invocation-local CORS decision handoff, and canonical response-header application, including ownership of CORS-required Vary dimensions. Foundation owns the shared Vary field-value parsing and merging mechanism.
- This document owns shared bounded PSR-7 request-body reading, canonical HTTP request-body admission, JSON and URL-encoded form-parser integration semantics, and the HTTP-owned URL-encoded decoding policy. Concrete native input-stream acquisition and host request construction remain consumer-owned.
- This document owns HTTP method override configuration, original-method eligibility, deterministic source interpretation, earlier-admission preservation, and immutable request method replacement. Method override decision observability remains governed by `docs/ssot/observability.md`.
- This document owns HTTP content negotiation configuration, shared bounded query interpretation, trusted HTTP response-format candidate definitions, preferred response-format selection, strict rejection, and authorized context publication. Foundation owns the shared bounded Accept media-range parsing and quality evaluation mechanism. Context ownership and lifecycle remain governed by `docs/ssot/context-keys.md`, `docs/ssot/context-store.md`, and `docs/ssot/context-lifecycle.md`. Content negotiation decision observability remains governed by `docs/ssot/observability.md`.
- This document owns package-specific HTTP exception mappings through `HttpExceptionMapper`. The canonical ErrorDescriptor shape is governed by `docs/ssot/error-descriptor.md`; canonical error normalization, reporting, adaptation, and rendering remain owned by their respective runtime packages.
- `docs/ssot/artifacts-and-fingerprint.md` owns Kernel-generated artifact and fingerprint exclusion policy. Maintenance runtime state MUST remain independent of generated artifacts.
- `docs/ssot/observability.md` owns canonical metric and span names, allowed labels, and disclosure policy. `docs/ssot/problem-details.md` owns canonical error response adaptation and rendering.
- `docs/architecture/DEPENDENCIES.md` governs compile-time package dependencies. HTTP wiring MUST NOT import concrete implementations from optional `platform/*` runtime packages.

## Core invariants (MUST)

- `platform/http` MUST reuse the existing nine `ReservedTags::HTTP_MIDDLEWARE_*` identifiers without adding aliases, competing tag names, or another slot registry.
- The effective target-local `http.middleware` configuration contains exactly nine manual append lists. These lists MUST NOT replace tagged discovery or introduce skeleton/application defaults for middleware supplied by optional packages.
- A middleware service MUST participate in at most one effective HTTP slot. Repetition within its own slot follows first-occurrence semantics; participation in different slots is invalid.
- The global slot participation rule applies to the effective global HTTP chain. It MUST NOT prevent an independently admitted route-specific middleware service from participating in an invocation-local HttpApp chain.
- Canonical application matching and action dispatch roles MUST participate as a validated pair when `platform.http-app` is enabled and MUST be absent otherwise.
- Successful application matching MUST preserve downstream ordinary global app, route_pre, and route middleware participation.
- The canonical final action dispatch contribution MUST follow all ordinary effective route middleware, including manually appended entries.
- Effective HttpApp participation MUST require the canonical outermost Problem Details error boundary and guarded continuation execution.
- Tag ordering, middleware instance resolution, PSR-15 traversal, and HTTP request completion have separate owners. None may recreate another owner's registry or lifecycle.
- The resolved pipeline and HTTP completion services MUST have equivalent construction and execution semantics in source and compiled containers.
- Consumer request readiness and PSR-7 request construction MUST complete before `HttpKernelInterface::handle()` enters the canonical middleware and error-boundary pipeline.
- The consumer front controller MUST NOT own UnitOfWork, reset, canonical Throwable normalization, or Problem Details rendering.
- Per-request requests, responses, selected request identity evidence, Throwables, traversal positions, timing tokens, and span handles MUST remain invocation-local, not shared mutable DI service state.
- HTTP request identity preparation MUST execute after successful Kernel UnitOfWork begin and before the entire PSR-15 chain when enabled.
- `RequestIdPolicy` MUST operate outside all nine HTTP middleware slots.
- HTTP request identity MUST remain independent of Kernel-owned correlation and UnitOfWork identity.
- CORS admission MUST use the original transport request method and MUST execute before applicable method rewriting, request-body parsing, and application matching.
- Enabled CORS MUST use a fresh invocation-local decision handoff prepared exclusively by `HttpKernel` before the entire PSR-15 chain. This handoff MUST remain independent of ContextStore, routing state, guarded continuation ownership, and Kernel reset registration.
- CORS admission and final-response CORS header application MUST have separate owners. Final-response application MUST NOT independently re-evaluate admission or infer admission from an HTTP status.
- Request-body size admission MUST precede method override, content negotiation, and both conditionally participating body parsers. Method override MUST precede content negotiation, and both MUST execute before request-body parsing and application matching. Method override, content negotiation, JSON parsing, URL-encoded form parsing, and CORS admission MUST retain independent feature enablement.
- Method override MUST preserve completed original-transport admission decisions, MUST NOT inspect request-body contents, and MUST NOT introduce another routing-method resolution mechanism.
- Content negotiation MUST preserve preceding request admission and method override decisions. It MUST publish only the selected preferred response format through the existing authorized context writer and MUST NOT determine or mutate the actual response representation.
- HTTP request-level observability MUST retain the original transport method classification independently of immutable method replacement within the middleware chain.
- Body-format parsing MUST remain HTTP middleware-owned and MUST NOT depend on native SAPI parsing or PHP input-variable configuration.
- Static maintenance middleware participation MUST remain independent of application-local runtime maintenance activation.
- Maintenance runtime state MUST NOT be cached in shared HTTP services or materialized into compiled configuration and container definitions.
- Maintenance state access MUST reuse the existing Kernel-owned runtime path context and Foundation filesystem locking and stable JSON primitives.
- Maintenance decisions MUST remain independent of canonical final-response completion, ContextStore ownership, and Kernel lifecycle and reset responsibility.

## Canonical nine-slot taxonomy (MUST)

The only HTTP middleware slots are:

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

The `system`, `app`, and `route` groups define the request-processing phases. Each group's `_pre` slot precedes its main request slot. Each `_post` slot is a PSR-15 response decorator, not a Kernel final-response observer.

`platform/http` MUST use the corresponding `ReservedTags::HTTP_MIDDLEWARE_*` constants in production registrations and discovery. This document neither declares new tag identifiers nor changes the ownership of existing registrations.

## Canonical PSR-15 topology (MUST)

The logical request-phase sequence is:

```text
system_pre -> system -> app_pre -> app -> route_pre -> route -> terminal
```

To preserve response decoration even when a request-phase middleware returns early, `HttpMiddlewareStackBuilder` MUST construct the following exact outer-to-inner chain of *effective* middleware service ids:

```text
[priority-1000 Problem Details error boundary, mandatory with HttpApp]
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

Within every slot, multiple middleware execute in their effective slot order. The post slots are entered before the request-phase slots because they wrap the request chain. For a normally returned `ResponseInterface`, their response decoration unwinds in the reverse order:

```text
terminal or ordinary short-circuit response
  -> route_post
  -> app_post
  -> system_post
  -> [selected error boundary passes through]
  -> HttpKernel final-response completion
```

The diagrams express nesting and return flow; they MUST NOT be interpreted as authorization to re-sort the nine reserved tags or move a post decorator into a request-phase slot.

The optional final action dispatch contribution remains part of the existing `route` slot. It is not a tenth slot or a replacement terminal service binding.

The global `route_pre` and `route` slots retain their ordinary participation semantics. They MUST NOT be treated as matched-route-only middleware lists or be forced to remain empty.

Global `route_post` decorators enter before application matching and wrap the downstream request chain according to ordinary PSR-15 semantics. They are not selected by a matched route.

Route-specific response decorators participate through the ordered invocation-local middleware sequence selected by HttpApp. They do not require an additional global slot or a route-specific post tag.

`Pipeline` MUST execute the resolved `MiddlewareInterface` sequence through PSR-15 `RequestHandlerInterface`, using invocation-local traversal state and the selected terminal handler. Pipeline traversal MUST NOT discover services, sort tags, manage UnitOfWork, or store a mutable cursor across invocations.

`FallbackRouterHandler` remains the canonical HTTP-owned terminal `RequestHandlerInterface`, independently of HttpApp participation. It MUST delegate the request exactly once to `FallbackRouter` and return a non-null dispatched response unchanged. A non-matching dispatch result MUST delegate to `FallbackResponses::notFound()`, preserving the safe empty-body HTTP `404` response.

When HttpApp participates, the final action dispatch contribution delegates a validated reserved-path handoff to this terminal. A successfully matched application route terminates through the invocation-local action terminal instead and MUST NOT reach the HTTP-owned fallback.

When HttpApp is absent, the existing global HTTP chain continues to delegate directly to `FallbackRouterHandler` without introducing application matching, action resolution, or guarded application dispatch.

`FallbackRouter` consumes the canonical Foundation-owned system-route declarations through `ReservedPathMatcher` and implements only the explicitly supported system-endpoint dispatch behavior defined by `docs/ssot/http-system-endpoints.md`. It delegates the canonical `dev_only` prefix declaration to `DebugRouter`, which consumes `DebugGuard` and the four diagnostic handlers. These services execute within the same terminal handler, outside all nine middleware slots. Their eligibility, authorization, unmatched and forbidden semantics MUST follow that SSoT. The HTTP-owned fallback dispatcher MUST NOT implement general application routing, route admission, action dispatch, or general application endpoint authorization.

Terminal execution MUST occur only when the preceding middleware chain delegates to the terminal handler. Earlier middleware responses MUST retain precedence over terminal dispatch.

Terminal responses remain subject to applicable response decorators and canonical `HttpKernel` final-response completion. Terminal Throwables MUST propagate unchanged to the existing error and lifecycle boundaries.

## Canonical application dispatch composition (MUST)

The canonical application dispatch roles are owned by `platform/http-app` and integrated by the HTTP composition boundary.

Their exact service ids and runtime class identities are:

```text
Coretsia\Platform\HttpApp\Middleware\RouterMiddleware
Coretsia\Platform\HttpApp\Middleware\ActionDispatchMiddleware
```

The canonical contributions are:

| Service id                        | Reserved tag                          | Priority | Metadata |
|-----------------------------------|---------------------------------------|----------|----------|
| `RouterMiddleware::class`         | `ReservedTags::HTTP_MIDDLEWARE_APP`   | `100`    | `[]`     |
| `ActionDispatchMiddleware::class` | `ReservedTags::HTTP_MIDDLEWARE_ROUTE` | `-1000`  | `[]`     |

The service ids in this table refer to the exact fully qualified identities declared above.

`HttpMiddlewareStackBuilder` MUST enforce:

- the exact matching service id in `http.middleware.app`, priority `100`, metadata `[]`;
- the exact action dispatch service id in `http.middleware.route`, priority `-1000`, metadata `[]`;
- rejection of either canonical role under another HTTP slot, with another priority, with toggle metadata, or in any manual append list;
- rejection of incomplete matching and dispatch participation;
- ordinary within-slot first-occurrence and cross-slot duplicate participation rules.

`RouterMiddleware` MUST remain in canonical effective app-slot order. It is the non-terminal application matching contribution, not the application action terminal.

`ActionDispatchMiddleware` MUST be extracted from ordinary effective route-slot entries and placed after all ordinary tagged and manually appended route middleware.

Its final placement is an HTTP-owned execution-role rule, not a change to Foundation discovery ordering. The ordinary route entries MUST preserve their effective order, including tagged entries whose priority is numerically lower than `-1000`.

`HttpServiceFactory` MUST determine HttpApp participation through the effective `ModulePlan::hasEnabledModule('platform.http-app')` result.

- When enabled, both canonical application dispatch role ids MUST be present in the effective chain.
- When disabled, neither role id may be present.
- Installation, class availability, manual configuration, and independent feature toggles MUST NOT substitute for effective module participation.
- The effective middleware sequence MUST be resolved exactly once through the public `Pipeline::resolveServices()` API.
- The already resolved instances MUST be validated against their corresponding effective service ids. Each canonical application role id MUST resolve to its exact canonical runtime class, and that runtime class MUST NOT appear under another service id.
- Role validation MUST NOT perform a second service resolution or import concrete HttpApp implementation classes into `platform/http`.

Invalid application dispatch role declarations fail with `InvalidArgumentException('http-middleware-app-dispatch-invalid')`.

An incomplete contribution pair fails with `InvalidArgumentException('http-middleware-app-dispatch-pair-invalid')`.

A mismatch between effective module participation, role ids, or resolved role class identities fails with `InvalidArgumentException('http-middleware-app-dispatch-binding-invalid')`.

### Application dispatch execution

When the effective request reaches `RouterMiddleware`, the matching contribution MUST use the effective format-neutral Routing port and attach the canonical request-local routing handoff for a successful match or explicit reserved-path delegation.

A successful match MUST delegate through the remaining global chain without resolving or invoking the action. Application routing misses are classified through the canonical HttpApp error policy.

The final `ActionDispatchMiddleware` contribution MUST consume the validated routing handoff.

- A matched handoff selects and admits the complete ordered route-specific middleware sequence before execution and constructs an invocation-local guarded Pipeline with the captured application action terminal.
- A reserved handoff delegates exactly once to the existing HTTP-owned terminal without route-specific middleware selection or action invocation.
- Missing, malformed, replaced, or inconsistent routing state MUST NOT trigger rematching or implicit fallback.
- Ordinary global and selected route-specific middleware MAY short-circuit with a `ResponseInterface`. Downstream middleware and actions that are not entered MUST NOT execute.
- A successfully matched application route MUST NOT delegate to the HTTP-owned system fallback.
- An empty route-specific middleware sequence MUST use the same application action terminal.

The invocation-local route-specific Pipeline MUST preserve selected metadata order and reuse the same public HTTP composition and guarded continuation implementation as the global Pipeline.

Route-specific metadata, service admission, request-local state, argument resolution, action invocation, response mapping, and application error semantics are governed by `docs/ssot/http-app-dispatch.md`.

No additional middleware engine, action invocation guard, global middleware slot, terminal service override, nested UnitOfWork, or reset lifecycle is introduced.

## Outermost error boundary (MUST)

`Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware` is the only recognized priority-`1000` error boundary. Its exact fully qualified class identity is also its canonical service id.

It MUST be registered under `ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE` with priority `1000` and metadata exactly `[]`, only when `platform.problem-details` is selected in a compatible HTTP target.

Canonical Problem Details participation is mandatory when `platform.http-app` is enabled. Without HttpApp, Problem Details participation remains optional under its existing activation policy.

- The priority-`1000` position is reserved; no other `system_pre` service may have priority `1000` or greater.
- The designated boundary MUST NOT be registered in another HTTP slot, at another priority, with toggle metadata, or through a manual append list.
- Package installation alone MUST NOT select `platform.problem-details` or contribute its middleware to an unselected target.
- When selected, the boundary MUST be outside all response decorators and request-phase middleware, despite its registration using the existing `system_pre` tag.
- When HttpApp is enabled, `HttpServiceFactory` MUST require the canonical error-boundary service id to occupy the actual outermost effective middleware position before resolving the middleware sequence.
- When HttpApp is enabled, the factory MUST validate the already resolved instances: the canonical error-boundary id MUST resolve to its exact canonical runtime class, and that class MUST NOT participate under another service id.
- These resolved error-boundary identity checks MUST NOT perform a second container lookup or import the concrete Problem Details implementation into `platform/http`.
- Missing required outermost participation or a mismatch between the canonical error-boundary service id and resolved runtime class when HttpApp is enabled fails with `InvalidArgumentException('http-middleware-app-error-boundary-invalid')`.
- Generic middleware service resolution and `MiddlewareInterface` admission retain the failure semantics of `Pipeline::resolveServices()`.
- A target without HttpApp MAY omit the Problem Details boundary. Canonical error-boundary declaration validation and generic middleware instance admission remain applicable, but the HttpApp-specific resolved error-boundary identity check does not apply. When the boundary is absent, downstream Throwables MUST propagate according to ordinary PSR-15 semantics; HTTP MUST NOT synthesize a replacement boundary.

Error normalization remains owned by the canonical `ErrorHandlerInterface` flow; `platform/problem-details` owns descriptor adaptation and HTTP rendering. `platform/http` MUST NOT construct another handler, mapper registry, error renderer, or fallback presentation policy.

## Consumer-owned request construction and response emission (MUST)

The canonical HTTP middleware and error-boundary pipeline begins only after a consumer host has established readiness and supplied a constructed `ServerRequestInterface`. `platform/http` owns the PSR-15 execution pipeline, `HttpKernel` request lifecycle, and canonical response finalization. It does not read SAPI globals, construct requests from `php://input`, or emit native SAPI headers and body bytes.

The shipped Skeleton provides two public entrypoints, `apps/web/public/index.php` and `apps/api/public/index.php`, which delegate to the shared application-owned `App\Bootstrap\HttpFrontController`. The front controller is the consumer host boundary; `App\Bootstrap\SapiTransport` is the consumer-owned adapter for classic SAPI request construction and response emission. Neither belongs to the `platform/http` implementation package.

Before constructing the SAPI request or resolving `HttpKernelInterface`, the Skeleton front controller MUST:

1. Establish configured artifact-only runtime hydration and the authoritative target `ModulePlan`.
2. Confirm selected `platform.http` participation.
3. Invoke `HttpRuntimeEntrypointGuard::assertEntrypointAllowed()` to validate HTTP module participation, the canonical Kernel driver matrix, effective response/stream factories, and selected Routing readiness.
4. Invoke `HttpRuntimeEntrypointGuard::assertServerRequestFactoriesAllowed()` to validate the effective `ServerRequestFactoryInterface` and `UriFactoryInterface` bindings required by this request-constructing host.
5. Require the effective `kernel.runtime.http_driver` to equal `http.classic`, because this standalone host implements classic SAPI only. This host restriction MUST NOT be added to or duplicated inside the Kernel driver matrix.

Both readiness operations MUST complete before request construction and before resolving `HttpKernelInterface`. Alternative HTTP adapters own their transport-specific readiness and MUST NOT inherit classic SAPI request-construction requirements when they receive an already constructed PSR-7 request.

The selected `http.factory` value remains the sole factory selector. Built-in selections provide the canonical mappings for `ResponseFactoryInterface`, `StreamFactoryInterface`, `ServerRequestFactoryInterface`, and `UriFactoryInterface`. In `external` mode, `platform/http` contributes no concrete factory definitions or replacement aliases: the HTTP runtime still requires explicit compatible response/stream bindings, and a classic SAPI host additionally requires explicit compatible server-request/URI bindings. The shipped Skeleton explicitly selects `nyholm` in each target-local `config/http.php` and owns its `nyholm/psr7` Composer requirement. Installed packages MUST NOT select or replace an implementation implicitly.

`SapiTransport` receives `ServerRequestFactoryInterface`, `UriFactoryInterface`, and `StreamFactoryInterface` through explicit constructor dependencies. It MUST NOT select a factory, resolve services through a container, instantiate a concrete vendor implementation, or introduce a second request/response implementation. It constructs the PSR-7 request from the authoritative classic SAPI inputs and preserves the admitted request method, request target, URI, and available server/header data under its transport contract.

For the classic SAPI integration, complete unread request-body admission is mandatory. The host MUST configure `enable_post_data_reading=0` before request execution.

`enable_post_data_reading` is a host-owned PHP `INI_PERDIR` directive, not a Coretsia configuration key. The front controller, transport, HTTP runtime, and body parsers MUST NOT attempt to modify it through `ini_set()`.

Before request construction or acquisition of the native request-body stream, `SapiTransport` MUST validate the effective directive value returned by `ini_get('enable_post_data_reading')`.

Readiness normalization MUST accept only the following string values after ASCII lowercase conversion:

```text
''
0
off
false
no
```

The boolean result `false`, enabled values, unknown values, and values containing additional whitespace MUST fail closed. The empty string represents an effective disabled PHP directive and MUST NOT be confused with the boolean failure result of `ini_get()`.

A failed native post-data-reading readiness check MUST throw `SapiTransportException::notReady()` with the fixed reason `http-transport-not-ready`. The consumer front controller MUST use `StartupFailureResponder` to emit HTTP `503` before request construction, `HttpKernel` resolution, or HTTP UnitOfWork execution.

Factory construction, stream creation, and incompatible PSR-7 request mutation failures MUST remain infrastructure failures. They MUST use the fixed consumer infrastructure response with HTTP `500`, not establish native transport readiness failure or invalid client input.

After successful readiness and native request-input admission, `SapiTransport` opens `php://input` as a readable binary stream and passes that resource through `StreamFactoryInterface::createStreamFromResource()` as the request body. It MUST NOT buffer, parse, decode, truncate, or reconstruct the body.

Successful request construction transfers stream ownership to the returned request; failed construction closes the transport-owned stream. The constructed request MUST preserve the complete unread body.

JSON and URL-encoded form parsing belong exclusively to the canonical HTTP middleware pipeline. The consumer transport MUST NOT populate parsed-body data from `$_POST`, invoke native body-format parsing, or implement a competing decoder.

Multipart parsing and uploaded-file normalization remain unimplemented.

The shipped Skeleton Web target enables URL-encoded form parsing through its target-local `config/http.php` override of `http.request.form.enabled`. The API target retains the HTTP package default-disabled form-parser policy. Both targets retain the HTTP package-owned byte budget, form field-count limit, and nesting-depth limit.

The shipped Apache mod_php entrypoint configuration MUST disable native post-data reading before PHP request execution. Other classic SAPI hosts MUST establish the same effective readiness condition through their own supported host configuration.

After readiness and successful request construction, the front controller resolves the canonical `HttpKernelInterface`, calls `handle()` exactly once, and passes the returned finalized `ResponseInterface` to `SapiTransport::emit()` exactly once. `HttpKernel` owns Kernel UnitOfWork begin/completion, canonical middleware execution, and `HttpResponseFinalizer`; Kernel/Foundation retain reset ownership. `SapiTransport` performs only native response emission, including bounded body-stream reads. It MUST NOT perform response mapping, response finalization, Throwable normalization, Problem Details adaptation, or a second UnitOfWork/reset attempt.

`HttpErrorHandlingMiddleware` executes as the canonical outermost middleware contribution inside the HTTP Pipeline when `platform.problem-details` is selected, and its participation is mandatory when HttpApp is enabled. It handles runtime Throwables through the existing `ErrorHandlerInterface` flow: `platform/errors` remains the sole canonical normalization and reporting owner, while `platform/problem-details` remains the sole canonical HTTP Problem Details adaptation and rendering owner. The consumer front controller MUST NOT resolve or invoke `ErrorHandlerInterface`, `ExceptionMapperInterface`, Problem Details adapters, renderers, or `HttpErrorHandlingMiddleware` directly. The middleware is not entered until readiness and request construction have succeeded and `HttpKernel::handle()` begins.

`StartupFailureResponder` is a consumer-owned fixed emergency transport presenter for cases where no usable canonical runtime response can be returned, including pre-runtime readiness/request-construction failures and a Throwable that escapes `HttpKernel::handle()` without a returned response. It is loaded before consumer Composer autoload admission and requires neither Composer nor PSR implementations. It emits the bounded Web HTML or API JSON emergency representation and suppresses the body for `HEAD`. It does not replace the canonical runtime error path, normalize arbitrary Throwables, or render Problem Details. The consumer front controller MUST NOT reclassify or render a response returned by the canonical runtime. `SapiTransport` emits a returned canonical response under its native transport policy; if emission fails before commitment, the host MAY use the fixed emergency infrastructure response. If native response emission has committed, an emission failure MUST NOT trigger a second response.

The consumer front controller and SAPI transport MUST NOT start or complete UnitOfWork, perform reset orchestration, retry middleware, rerun error normalization, or repeat response finalization. Response emission occurs only after `HttpKernel::handle()` has returned its finalized response and completed the canonical HTTP/Kernel request lifecycle.

## Tagged discovery and manual append lists (MUST)

For each of the nine slots, `HttpMiddlewareStackBuilder` MUST enumerate tagged services exclusively through `TagRegistry::all(ReservedTags::HTTP_MIDDLEWARE_*)`. Foundation returns entries sorted by:

```text
priority DESC, service id ASC (byte-order strcmp)
```

`TagRegistry` retains the first registration for each `(tag, serviceId)` pair; subsequent registrations of that pair do not replace its priority or metadata. HTTP consumers MUST preserve this discovery order and MUST NOT add a competing sort or tag registry.

The effective `http.middleware.<slot>` list is a manually configured append list for that same slot. Its entries MUST be a list of valid middleware class-strings, interpreted as exact canonical DI service ids. For each slot, ordinary effective tagged entries come first, followed by ordinary manual ids in configured list order. Canonical outermost error-boundary placement and final action dispatch placement follow their explicit HTTP-owned execution-role rules without reordering ordinary discovery entries.

- The first effective occurrence of a service id within a slot wins. A repeated tagged/manual or manual/manual occurrence in the same slot MUST NOT execute twice.
- An effective service id already participating in a different slot MUST be rejected, including duplicates across tagged and manual origins. Disabled tagged entries do not participate in the effective chain.
- Tagged service ids and manual class-string ids MUST satisfy their respective HTTP validation policies; malformed ids, unknown slots, malformed lists, or invalid metadata MUST fail deterministically.
- Manual ids MUST NOT require an explicitly registered definition merely to be listed. The canonical container decides whether an explicit binding or Foundation-permitted concrete-class autowiring can resolve them.
- `HttpMiddlewareStackBuilder` MUST NOT instantiate, reflect over, or probe candidate middleware services. It produces the effective service-id sequence only.
- `HttpServiceFactory` MUST use `Pipeline::resolveServices()` with the effective canonical `Psr\Container\ContainerInterface` to resolve each effective service id and admit its `MiddlewareInterface` instance before constructing the reusable global Pipeline.
- Effective canonical role-binding validation MUST inspect the already resolved sequence without resolving services again.

## Public Pipeline composition API (MUST)

`Coretsia\Platform\Http\Middleware\Pipeline` is the public immutable HTTP-owned PSR-15 composition API implementing `RequestHandlerInterface`.

Its canonical public construction and service-resolution API is:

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

The constructor arguments are mandatory and explicit.

- `middleware` MUST be an actual ordered list containing only `MiddlewareInterface` instances. An empty list is valid.
- `terminal` MUST be the supplied PSR-15 request handler.
- `guardedContinuation` explicitly selects ordinary or guarded continuation execution.
- `protectedRequestAttributes` MUST be a list of unique non-empty string attribute names.
- `protectRoutingInputs` explicitly selects routing-input preservation when a protected request attribute is present.

An unguarded composition MUST use an empty protected-attribute list and disabled routing-input protection. Enabled routing-input protection requires a non-empty protected-attribute list.

Invalid middleware lists fail with `InvalidArgumentException('http-pipeline-middleware-invalid')`.

Invalid continuation-policy combinations or protected-attribute lists fail with `InvalidArgumentException('http-pipeline-continuation-policy-invalid')`.

`Pipeline::resolveServices()` MUST:

- accept an actual list of non-empty service-id strings;
- validate the supplied list before service resolution;
- resolve each entry through the supplied canonical `ContainerInterface::get()` in its existing list order;
- require the resolved value to implement `MiddlewareInterface`;
- preserve the supplied order without sorting, deduplication, discovery, or metadata interpretation.

Invalid service-id lists fail with `InvalidArgumentException('http-middleware-service-id-invalid')`.

Incompatible resolved values fail with `InvalidArgumentException('http-middleware-instance-invalid')`.

Canonical container resolution failures retain their existing semantics. The API MUST NOT create another container, perform independent autowiring, or impose consumer-specific explicit registration requirements.

The consumer owns its service-id selection and additional admission policy. HttpApp-specific explicit registration and forbidden-role admission remain governed by `docs/ssot/http-app-dispatch.md`.

### Global and invocation-local composition

The reusable global Pipeline MUST consume the effective HTTP middleware sequence and the existing HTTP-owned terminal handler.

`HttpServiceFactory` MUST select its continuation policy exclusively from effective HttpApp participation:

| Effective `platform.http-app` participation | `guardedContinuation` | `protectedRequestAttributes`           | `protectRoutingInputs` |
|---------------------------------------------|-----------------------|----------------------------------------|------------------------|
| Disabled                                    | `false`               | `[]`                                   | `false`                |
| Enabled                                     | `true`                | `['coretsia.http_app.route_dispatch']` | `true`                 |

The protected request attribute is the exact HttpApp-owned `RouteDispatchState::ATTRIBUTE` value. HTTP MUST NOT depend directly on the concrete HttpApp state class.

For an admitted matched application route, HttpApp MUST construct an invocation-local Pipeline using:

- the exact admitted ordered route-specific middleware sequence;
- an invocation-local application action terminal;
- `guardedContinuation = true`;
- `protectedRequestAttributes = [RouteDispatchState::ATTRIBUTE]`;
- `protectRoutingInputs = true`.

The route-specific Pipeline MUST NOT replace the reusable global Pipeline or be registered as another shared container service.

### Ordinary and guarded PSR-15 execution

Ordinary Pipeline execution MUST preserve the supplied middleware nesting, terminal delegation, response unwind, and Throwable propagation without introducing guarded single-entry or protected-input constraints.

Guarded execution adds the canonical application continuation policy to the same PSR-15 traversal implementation.

The mode is an explicit composition policy. Guarded execution MUST NOT be treated as an unconditional PSR-15 requirement or an independently configurable HttpApp feature toggle.

### Guarded continuation entry and expiration

Each guarded middleware `process()` invocation receives its own invocation-local downstream continuation.

The middleware MAY return a response without entering the continuation or delegate at most once while its `process()` invocation remains active.

The continuation MUST consume its single entry before validating protected attributes, validating routing inputs, or entering downstream execution.

The entry remains consumed if validation or downstream execution throws.

Repeated entry MUST fail without further downstream execution. Middleware MUST NOT retry a continuation after either a response or a Throwable.

The continuation MUST expire through `finally` when its owning `process()` invocation returns or throws, including when middleware short-circuits without delegation.

Expiration MUST release:

- the downstream handler reference;
- captured protected request-attribute values;
- captured routing-input values.

The continuation MUST NOT be cloneable. Middleware MUST NOT retain a downstream continuation beyond its owning `process()` invocation.

Expired continuation entry MUST fail before downstream execution, including attempts made during a later HTTP invocation.

### Protected request attributes

At each guarded middleware entry, Pipeline MUST capture only the configured protected attributes whose exact keys are present in the incoming request attribute map.

Presence MUST be tested with `array_key_exists()` semantics, including explicitly present `null` values.

At delegation, every captured key MUST still be present and its associated value MUST be strictly identical to the captured value.

The policy MUST preserve exact object identity for protected object values. An equivalent but distinct object is not an admissible replacement.

An attribute absent at middleware entry is not captured by that continuation. The policy permits introduction of previously absent protected attributes without permitting replacement or removal of captured attributes.

The canonical matching contribution alone owns introduction of the HttpApp routing handoff. Once present, its exact key and original state identity MUST be preserved by every subsequent guarded global and route-specific continuation.

Generic protected-attribute enforcement MUST NOT depend on the concrete state class, interpret attribute contents, or create another routing state or ownership token.

### Protected routing inputs

Protected-attribute enforcement and routing-input protection are separate explicit policies.

When `protectRoutingInputs` is enabled and at least one configured protected attribute is present at middleware entry, the continuation MUST also capture the exact tuple:

```text
ServerRequestInterface::getMethod()
ServerRequestInterface::getUri()->getPath()
ServerRequestInterface::getUri()->getHost()
```

The captured tuple MUST retain the exact method, encoded URI path, and URI host returned by the request, without decoding, trimming, case folding, or empty-host normalization.

A continuation with no captured protected attribute does not capture routing inputs. Introduction of the protected routing handoff activates routing-input protection at subsequent middleware entries.

Every subsequent guarded delegation with captured routing inputs MUST preserve that exact tuple.

The continuation MUST reject a changed method, encoded path, or host before entering the next middleware or terminal. Delegating changed inputs with the intention of restoring them in a later middleware is forbidden.

The same protection applies throughout both the global and invocation-local route-specific compositions.

Legitimate unrelated request-attribute and parsed-body adaptations remain supported when they preserve all protected values and routing inputs.

The HttpApp-owned handoff and action-terminal validation remain additional dispatch-boundary checks. They MUST NOT substitute for continuation-boundary protection or introduce automatic rematching.

### Continuation failure semantics

The HTTP-owned guarded continuation MUST enforce the following checks in order:

| Violation                       | Exact `LogicException` message                  |
|---------------------------------|-------------------------------------------------|
| Expired continuation            | `http-pipeline-continuation-expired`            |
| Previously entered continuation | `http-pipeline-continuation-reused`             |
| Changed protected attribute     | `http-pipeline-protected-attribute-changed`     |
| Changed protected routing input | `http-pipeline-protected-routing-input-changed` |

All violations MUST fail before entering downstream execution. A failed validation does not restore continuation eligibility.

Failures MUST expose only their fixed safe reason messages. Protected attribute values, raw routing inputs, downstream service identities, and captured continuation state MUST NOT be exported.

These failures propagate through the existing canonical error boundary. They MUST NOT be converted into application routing misses, method mismatch exceptions, or a separate continuation-specific error taxonomy.

The guarded policy permits at most one framework-owned action terminal entry per canonical matched HTTP invocation. It does not provide application transaction rollback, cross-request idempotency, retry safety, or a sandbox against deliberately hostile application PHP code.

### Invocation-local state ownership

The reusable Pipeline MUST retain only its immutable resolved middleware sequence, terminal handler, and explicit composition policy.

Each `handle()` invocation MUST construct its own traversal chain. Guarded continuations, traversal state, captured request attributes, and captured routing-input tuples MUST remain invocation-local.

Expired continuations MUST NOT retain a downstream execution chain or captured request-local values.

Pipeline traversal MUST NOT discover services, sort tags, evaluate module selection or configuration, implement application routing policy, own ContextStore mutation, invoke UnitOfWork lifecycle hooks, or orchestrate reset.

Foundation retains service registration, discovery, resolution, and shared/non-shared lifecycle ownership. PSR-15 execution and continuation enforcement remain HTTP-owned.

## HTTP tag metadata and conditional participation (MUST)

HTTP middleware tag metadata has exactly two allowed shapes:

```php
[]
['toggle' => 'http.tracing.enabled']
```

The non-empty form MUST contain exactly the single string key `toggle`, whose value is one of the existing validated boolean configuration paths:

```text
http.correlation.enabled
http.tracing.enabled
http.metrics.enabled
http.access_log.enabled
http.maintenance.enabled
http.proxy.enabled
http.context.enrich.enabled
http.hosts.enabled
http.https_redirect.enabled
http.cors.enabled
http.method_override.enabled
http.negotiation.enabled
http.request.json.enabled
http.request.form.enabled
```

Unknown keys, extra metadata fields, unsupported toggle names, or missing/non-boolean effective toggle values MUST be rejected. A disabled toggle excludes that tagged entry from the effective chain; it MUST NOT change the declarative provider definitions or tag registrations. Metadata and canonical error-boundary and application dispatch role declaration constraints MUST be validated independently of conditional participation.

The twelve baseline `system_pre` tag contributions are:

- `TraceContextMiddleware` at priority `940`, conditional on `http.tracing.enabled`;
- `MaintenanceMiddleware` at priority `910`, conditional on `http.maintenance.enabled`;
- `TrustedProxyMiddleware` at priority `890`, conditional on `http.proxy.enabled`;
- `RequestContextMiddleware` at priority `880`, conditional on `http.context.enrich.enabled`;
- `TrustedHostMiddleware` at priority `870`, conditional on `http.hosts.enabled`;
- `HttpsRedirectMiddleware` at priority `860`, conditional on `http.https_redirect.enabled`;
- `CorsMiddleware` at priority `850`, with exact metadata `['toggle' => 'http.cors.enabled']`;
- `RequestBodySizeLimitMiddleware` at priority `840`, unconditional with exact metadata `[]`;
- `MethodOverrideMiddleware` at priority `830`, with exact metadata `['toggle' => 'http.method_override.enabled']`;
- `ContentNegotiationMiddleware` at priority `820`, with exact metadata `['toggle' => 'http.negotiation.enabled']`;
- `JsonBodyParserMiddleware` at priority `810`, conditional on `http.request.json.enabled`;
- `FormBodyParserMiddleware` at priority `800`, with exact metadata `['toggle' => 'http.request.form.enabled']`.

The priority-`1000` Problem Details boundary and the canonical HttpApp matching and dispatch pair are governed by effective module participation, not by HTTP toggle metadata.

The Problem Details boundary is mandatory with effective HttpApp participation and otherwise remains optional. All three canonical roles require empty metadata `[]`.

Other optional middleware owners contribute their own registrations only under their applicable activation policy. Future-only catalog reservations are not executable registrations.

`http.middleware.auto.*` flags MUST NOT exist. `http.correlation.enabled`, `http.metrics.enabled`, and `http.access_log.enabled` govern their respective HTTP completion services; their inclusion in the metadata allowlist MUST NOT be interpreted as creating correlation, metrics, or access-log middleware.

`http.request_id.enabled` and `http.security_headers.enabled` are not middleware participation toggles and MUST NOT be included in the HTTP middleware tag metadata allowlist.

`http.maintenance.enabled` controls tagged maintenance middleware participation. A manually appended `MaintenanceMiddleware` MUST also respect its injected feature enablement. Disabled middleware MUST delegate without accessing maintenance state or producing maintenance-decision observations.

Runtime maintenance activation MUST NOT change declarative middleware registrations, tag metadata, or effective pipeline construction.

`http.https_redirect.enabled` controls tagged HTTPS redirect participation. A manually appended `HttpsRedirectMiddleware` MUST also respect its injected policy enablement. A disabled policy MUST delegate without performing redirect-decision observability.

`http.cors.enabled` controls tagged CORS participation. A manually appended `CorsMiddleware` MUST respect the same mandatory shared `CorsPolicy`. A disabled policy MUST immediately delegate the unchanged request without inspecting Origin, requiring the CORS handoff attribute, or producing CORS decision observations.

Enabled CORS participation MUST require the canonical invocation-local handoff prepared by `HttpKernel`. Same-slot manual append deduplication remains governed by the existing effective middleware composition rules.

`http.method_override.enabled` controls tagged method override participation. It defaults to `false`. A manually appended `MethodOverrideMiddleware` MUST respect its mandatory shared `MethodOverridePolicy`. Disabled middleware MUST delegate the unchanged request exactly once without inspecting override sources or emitting method override decision observations.

No other `http.method_override.*` configuration key is a middleware participation toggle. Same-slot manual append deduplication remains governed by canonical effective middleware composition.

`http.negotiation.enabled` controls tagged content negotiation participation. It defaults to `false`. A manually appended `ContentNegotiationMiddleware` MUST respect its mandatory shared `ContentNegotiationPolicy`. Disabled middleware MUST delegate the unchanged request exactly once without inspecting negotiation sources, writing context, or emitting content negotiation decision observations.

No other `http.negotiation.*` configuration key is a middleware participation toggle. Same-slot manual append deduplication remains governed by canonical effective middleware composition.

`http.request.json.enabled` and `http.request.form.enabled` independently control tagged JSON and URL-encoded form-parser participation. Manually appended parser middleware MUST respect its own injected feature enablement.

A disabled parser MUST immediately delegate the unchanged request without inspecting Content-Type, reading the body, or modifying parsed-body data.

`RequestBodySizeLimitMiddleware` remains unconditional and owns request-body size admission before method override, content negotiation, and either parser. Both parsers MUST independently enforce the same effective `http.request.max_body_bytes` limit for standalone and manually appended usage. Neither method override nor content negotiation may introduce another request-body byte budget or body-reading boundary.

Request identity preparation MUST NOT reserve or consume a middleware slot, priority, tag registration, or manual append-list entry.

## Declarative composition and container parity (MUST)

`HttpServiceProvider` MUST register HTTP-owned services, middleware tags, and the pipeline construction definition through the canonical Foundation declarative DI operations. `HttpMiddlewareStackBuilder` consumes the final `TagRegistry` and validated HTTP configuration; `HttpServiceFactory` constructs `Pipeline` from effective service ids resolved through the final canonical container.

The shared global Pipeline definition MUST use the canonical `HttpServiceFactory::pipeline()` factory with explicit service references to the effective ContainerInterface, ConfigRepositoryInterface, HttpMiddlewareStackBuilder, RequestHandlerInterface, and ModulePlan.

The factory MUST determine effective role participation, validate required outermost error-boundary placement, resolve the effective sequence through the public Pipeline API, validate resolved canonical role identities, and supply the explicit continuation-policy arguments before constructing the reusable Pipeline.

Source and compiled execution MUST preserve equivalent effective module participation, canonical role identities, guarded continuation mode, protected request attributes, and routing-input protection.

Invocation-local route-specific Pipeline instances and their captured action terminals MUST NOT enter reusable container definitions or generated artifacts.

- Source and compiled containers MUST retain equivalent middleware service definitions, tag metadata and priorities, effective ordering, factory bindings, and terminal-handler resolution.
- `HttpServiceProvider` MUST require the existing Foundation-owned `Psr\Clock\ClockInterface` service without registering an HTTP-owned clock or replacing the canonical binding.
- `HttpServiceProvider` MUST register one shared immutable `FallbackResponses` service with explicit references to the canonical `ResponseFactoryInterface` and `StreamFactoryInterface` services.
- `HttpServiceProvider` MUST register shared immutable `DebugGuard`, `DebugHeadersHandler`, `DebugModuleListHandler`, `DebugConfigHandler`, `DebugCacheHandler`, and `DebugRouter` services independently of debug activation, with the mandatory explicit dependencies defined by `docs/ssot/http-system-endpoints.md`.
- `DebugGuard` MUST be constructed through `HttpServiceFactory::debugGuard()` from the effective `ConfigRepositoryInterface`, Kernel-owned `RuntimeDiagnosticsInput` and `ModulePlan`, and the shared `TrustedProxyPolicy`. Policy construction MUST validate the debug settings even when disabled. Configuration-sensitive policy input MUST NOT be serialized as compiled definition literals.
- The header and config handlers MUST consume the required canonical Redaction ports through `core/contracts`. HTTP MUST NOT import concrete Redaction implementation classes. Guard eligibility MUST require explicit selection of Problem Details in the runtime module plan; installation alone is insufficient.
- `DebugRouter` MUST consume the shared guard and diagnostic handlers, `MeterPortInterface`, PSR-3 `LoggerInterface`, and the validated `http.metrics.enabled` and `http.access_log.enabled` booleans.
- `HttpServiceProvider` MUST register one shared immutable `FallbackRouter` service with explicit references to `FallbackResponses`, `ClockInterface`, `MeterPortInterface`, and `DebugRouter`, together with the validated `http.metrics.enabled` boolean.
- `FallbackRouterHandler` MUST consume the shared `FallbackRouter` and `FallbackResponses` services through mandatory non-nullable constructor dependencies. The canonical `RequestHandlerInterface` alias MUST resolve to `FallbackRouterHandler`.
- Source and compiled containers MUST preserve equivalent terminal service definitions and shared dependency identities, including final application-owned clock and PSR-17 factory binding overrides under the existing canonical binding and readiness policies.
- Terminal endpoint service registration MUST remain independent of observability enablement. These services MUST NOT participate in middleware tags, manual append lists, middleware priorities or toggle metadata, Kernel lifecycle hooks, ContextStore ownership, or reset registration. Debug activation MUST NOT alter middleware participation or ordering.
- `HttpServiceProvider` MUST register one shared `RequestIdPolicy` through canonical declarative DI independently of `http.request_id.enabled`.
- `HttpKernel` and `HttpResponseFinalizer` MUST consume the same `RequestIdPolicy` instance as a mandatory non-nullable constructor dependency.
- `HttpServiceProvider` MUST require `Coretsia\Contracts\Context\ContextWriterInterface` and `Coretsia\Contracts\Context\ContextAccessorInterface`. Both ports MUST resolve to the same shared Foundation-owned context store in source and compiled containers. HTTP MUST NOT require the concrete store or register or replace either port binding.
- `RequestContextMiddleware` MUST receive `ContextWriterInterface`, the validated `http.context.enrich.enabled` flag, and the validated `http.proxy.enabled` flag in that constructor order. It MUST write only validated HTTP-owned `CLIENT_IP`, `SCHEME`, `HOST`, `PATH`, and `USER_AGENT` values through the writer. Disabled enrichment MUST delegate without writing; unavailable values are omitted and optional write failures MUST NOT weaken the context policy or prevent downstream handling. It MUST NOT consume context reads or lifecycle APIs.
- `RequestIdPolicy` MUST receive `ContextWriterInterface`, `ContextAccessorInterface`, the explicitly selected Foundation `UlidGenerator::class` service through `IdGeneratorInterface`, and the validated request-id enablement, header, upstream-acceptance, and maximum-length settings, in that constructor order.
- Source and compiled containers MUST preserve equivalent effective request-id policy configuration. Within each container, `HttpKernel` and `HttpResponseFinalizer` MUST consume the same shared `RequestIdPolicy` instance, which MUST consume that container's canonical context ports and `UlidGenerator` service.
- Request-id policy registration and constructor injection MUST remain unconditional. An absent policy dependency, nullable dependency, fallback policy instance, or alternative enablement mechanism MUST NOT be supported.
- `HttpServiceProvider` MUST register shared immutable `SecurityHeadersPolicy` and `HttpsRedirectPolicy` services independently of feature enablement.
- `HttpResponseFinalizer` MUST consume the shared `SecurityHeadersPolicy` as a mandatory non-nullable constructor dependency without a default or fallback instance.
- `HttpsRedirectMiddleware` MUST consume the shared `HttpsRedirectPolicy`, canonical PSR-17 response factory, meter, PSR-3 logger, and validated HTTP proxy and observability settings through explicit constructor injection.
- `HttpServiceProvider` MUST register one shared immutable `CorsPolicy` through the canonical `HttpServiceFactory::corsPolicy()` factory with an explicit reference to the effective `ConfigRepositoryInterface`, independently of CORS enablement.
- `HttpKernel` and `CorsMiddleware` MUST consume the same shared `CorsPolicy` instance within their canonical container through mandatory non-nullable constructor dependencies, without default values or fallback policy construction.
- `CorsPolicy` MUST receive the validated enabled flag, allowed origins, allowed methods, allowed headers, exposed headers, credentials flag, and maximum age, in that constructor order.
- `CorsMiddleware` MUST receive the shared `CorsPolicy`, canonical PSR-17 `ResponseFactoryInterface` and `StreamFactoryInterface`, `TracerPortInterface`, `MeterPortInterface`, PSR-3 `LoggerInterface`, and the validated tracing, metrics, and access-log enablement flags, in that constructor order.
- `CorsRequestState` MUST be created exclusively for each enabled HTTP invocation. It MUST NOT be registered as a service or materialized into source or compiled container definitions.
- `HttpResponseFinalizer` MUST retain its mandatory `CorrelationIdProviderInterface`, correlation enablement flag, correlation header name, shared `RequestIdPolicy`, and shared `SecurityHeadersPolicy` constructor dependencies, in that order. The finalizer receives CORS decision state exclusively through its invocation-local `finalize()` argument, not through another constructor dependency or shared registry.
- `RequestBodySizeLimitMiddleware` MUST receive the canonical `StreamFactoryInterface` and validated `http.request.max_body_bytes` value, in that constructor order.
- `HttpServiceProvider` MUST register one shared immutable `MethodOverridePolicy` through the canonical `HttpServiceFactory::methodOverridePolicy()` class-method factory with an explicit reference to the effective `ConfigRepositoryInterface`.
- `MethodOverridePolicy` MUST receive the validated enabled flag, header-source enablement, query-source enablement, original-POST restriction, allowed methods, parameter name, and header name, in that constructor order.
- `HttpServiceProvider` MUST register one shared immutable `MethodOverrideMiddleware` through the canonical declarative class-service definition.
- `MethodOverrideMiddleware` MUST receive the shared `MethodOverridePolicy`, shared `CorsPolicy`, shared `HttpsRedirectPolicy`, `TracerPortInterface`, `MeterPortInterface`, PSR-3 `LoggerInterface`, and the validated `http.proxy.enabled`, `http.tracing.enabled`, `http.metrics.enabled`, and `http.access_log.enabled` flags, in that constructor order.
- All method override constructor dependencies MUST be mandatory, non-nullable, and explicitly supplied without default values, fallback policies, or deferred service-locator access.
- Method override service definitions and the `ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE` contribution at priority `830` with exact metadata `['toggle' => 'http.method_override.enabled']` MUST remain independent of feature enablement.
- Within each source or compiled container, method override MUST consume the same shared CORS and HTTPS redirect policy instances as their respective HTTP-owned consumers. Source and compiled containers MUST preserve equivalent method override configuration, constructor dependencies, registration metadata, effective participation, and validation semantics.
- `HttpServiceProvider` MUST register one shared immutable `ContentNegotiationPolicy` through the canonical `HttpServiceFactory::contentNegotiationPolicy()` class-method factory with an explicit reference to the effective `ConfigRepositoryInterface`.
- `ContentNegotiationPolicy` MUST receive the validated enabled flag, supported-format list, default format, query-source enablement, query parameter name, and strict Accept flag, in that constructor order.
- `HttpServiceProvider` MUST register one shared immutable `ContentNegotiationMiddleware` through the canonical declarative class-service definition.
- `ContentNegotiationMiddleware` MUST receive the shared `ContentNegotiationPolicy`, `ContextWriterInterface`, `TracerPortInterface`, `MeterPortInterface`, PSR-3 `LoggerInterface`, and the validated `http.tracing.enabled`, `http.metrics.enabled`, and `http.access_log.enabled` flags, in that constructor order.
- All content negotiation constructor dependencies MUST be mandatory, non-nullable, and explicitly supplied without default values, fallback policies, or deferred service-locator access.
- Content negotiation service definitions and the `ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE` contribution at priority `820` with exact metadata `['toggle' => 'http.negotiation.enabled']` MUST remain independent of feature enablement.
- Content negotiation MUST reuse the existing shared Foundation-owned context writer binding. Source and compiled containers MUST preserve equivalent negotiation configuration, constructor dependencies, shared context identity, registration metadata, effective participation, and validation semantics.
- `JsonBodyParserMiddleware` MUST receive the canonical `StreamFactoryInterface`, validated JSON enablement flag, JSON maximum depth, and shared request-body byte budget, in that constructor order.
- `FormBodyParserMiddleware` MUST receive the canonical `StreamFactoryInterface`, validated form enablement flag, maximum field count, maximum nesting depth, and shared request-body byte budget, in that constructor order.
- CORS and request-body middleware dependencies MUST be explicit, non-optional, and without fallback instances or default constructor values. Their declarative service registration MUST remain independent of feature enablement.
- Source and compiled containers MUST preserve equivalent CORS policy configuration, shared policy identity, parser configuration, effective PSR-17 factory bindings, tag metadata, and canonical middleware priorities.
- `BoundedRequestBodyReader` and `UrlEncodedFormDecoder` MUST remain stateless package-internal implementation primitives, not registered DI services or public parser strategy interfaces.
- `SingleQueryParameterReader` MUST remain a stateless package-internal implementation primitive shared by method override and content negotiation. It MUST NOT be registered as a DI service or introduce a generic query-parser abstraction.
- `HttpServiceProvider` MUST require the existing Kernel-owned `RuntimePathContext` service and MUST NOT register, replace, construct, or alias it.
- `HttpServiceProvider` MUST require the Foundation-owned `ScopedFileLock` service and register one shared immutable `MaintenanceStateStore` through canonical declarative DI, using explicit runtime path-context and scoped-lock service references.
- `MaintenanceMiddleware` MUST consume the shared `MaintenanceStateStore`, canonical PSR-17 `ResponseFactoryInterface` and `StreamFactoryInterface`, `MeterPortInterface`, PSR-3 `LoggerInterface`, and validated maintenance and observability settings through mandatory explicit constructor dependencies.
- Maintenance middleware and state-store service registration MUST remain independent of static feature enablement and dynamic runtime activation.
- The complete effective `http.maintenance` configuration map MUST be structurally validated independently of feature enablement.
- `HttpConsoleServiceProvider` MUST own the canonical declarative service definitions and `ReservedTags::CLI_COMMAND` registrations for `MaintenanceEnableCommand`, `MaintenanceDisableCommand`, and `MaintenanceStatusCommand`. All three commands MUST declare project scope and priority `0`.
- Within a successfully resolved Console composition, the physically installed maintenance command provider MUST be admitted through its validated installed-project contribution declaration independently of HTTP runtime module enablement, explicit Console HTTP runtime-module exclusion, and static HTTP maintenance feature enablement. Expected non-Console target-local module-resolution failures MUST NOT suppress this contribution.
- `HttpConsoleServiceProvider` MUST require the existing Kernel-owned `RuntimePathContext` and Foundation-owned `ScopedFileLock` services and register `MaintenanceStateStore` under the package-internal service id `platform.http.console.maintenance-state-store`.
- The three maintenance command services MUST consume this dedicated command-side service identity. `HttpServiceProvider` MUST independently retain the canonical shared `MaintenanceStateStore::class` binding consumed by `MaintenanceMiddleware`.
- Both providers MUST remain composable within the same container without replacing each other's maintenance state-store bindings. Their distinct service identities MUST NOT introduce a second physical state store, state schema, state directory, or locking policy.
- Maintenance command resolution and execution MUST NOT require HTTP module defaults, executable HTTP response factories, middleware pipeline construction, `HttpKernel` resolution, or Web/API source-host composition.
- Maintenance definition production MUST NOT inspect filesystem state, resolve maintenance command services, embed resolved application-root paths, or materialize active maintenance state into service descriptors.
- Source and compiled containers MUST preserve equivalent maintenance dependencies, configuration, tag metadata, and runtime-state consumption semantics.
- Structural validation MUST apply to the complete effective `http.security_headers`, `http.https_redirect`, `http.cors`, `http.method_override`, `http.negotiation`, and `http.request` configuration maps independently of feature enablement.
- Semantic CORS configuration validation MUST execute when the mandatory shared `CorsPolicy` is constructed, including when CORS is disabled.
- JSON and URL-encoded form-parser constructor validation MUST apply independently of parser enablement.
- Semantic security-header policy validation MUST execute when the mandatory shared policy is constructed, independently of enablement.
- Semantic HTTPS redirect configuration validation MUST execute whenever the shared `HttpsRedirectPolicy` is resolved, independently of HTTPS redirect enablement.
- Selected HTTPS redirect or method override middleware MUST resolve its mandatory shared `HttpsRedirectPolicy` dependency during canonical pipeline construction, before HTTP UnitOfWork execution. Invalid semantic HTTPS redirect configuration MUST prevent this resolution even when HTTPS redirect itself is disabled.
- When no selected middleware or explicitly resolved service requires `HttpsRedirectPolicy`, the disabled redirect policy MUST NOT require eager resolution solely for semantic validation.
- Semantic method override configuration validation MUST execute whenever `MethodOverridePolicy` is resolved, independently of method override enablement.
- Selected method override middleware, including explicitly appended disabled middleware, MUST resolve and validate its mandatory policy before HTTP UnitOfWork execution. Disabled and unselected method override MUST NOT introduce eager policy resolution solely for semantic validation.
- Semantic content negotiation configuration validation MUST execute whenever `ContentNegotiationPolicy` is resolved, independently of content negotiation enablement.
- Selected content negotiation middleware, including explicitly appended disabled middleware, MUST resolve and validate its mandatory policy before HTTP UnitOfWork execution. Disabled and unselected content negotiation MUST NOT introduce eager policy resolution solely for semantic validation.
- Declarative provider definition production MUST NOT instantiate these policies or introduce another configuration-validation lifecycle.
- Canonical Foundation service and alias precedence, including later-binding-wins semantics, MUST remain unchanged. HTTP MUST NOT introduce a second definition-conflict policy.
- The selected target's `http.factory` and effective PSR-17 bindings MUST be validated through the HTTP-owned entrypoint readiness boundary before resolving executable HTTP services. Installed but unselected implementations MUST NOT alter the selected factory or provide an implicit fallback.
- The selected HTTP target and effective module participation MUST govern optional middleware provider registration. An unselected optional module MUST NOT contribute a middleware merely because its package is installed.
- Runtime-only closure definitions, filesystem discovery, reflection-based factory selection, alternate containers, observer registries, or another middleware pipeline MUST NOT be introduced.

## Maintenance policy (MUST)

### Static participation and runtime activation

`MaintenanceMiddleware` owns application-local HTTP maintenance decisions.

The effective `http.maintenance` configuration map contains exactly two required keys with the following defaults:

```php
[
    'enabled' => true,
    'retry_after_default_seconds' => 60,
]
```

`enabled` MUST be a boolean.

`retry_after_default_seconds` MUST be an integer within the inclusive range `1..86400`.

These settings control target-local middleware participation and the default retry delay. They MUST NOT represent active runtime maintenance state.

All participating HTTP targets using the same application root and filesystem MUST consume the same application-local maintenance activation. A disabled HTTP target MUST continue normal request processing regardless of the shared runtime flag.

Disabled middleware MUST delegate immediately without accessing maintenance state.

### Runtime state ownership and access

`MaintenanceStateStore` owns maintenance state access for participating HTTP middleware and maintenance commands.

The native HTTP runtime binding and the dedicated Console command-side binding MUST use the same `MaintenanceStateStore` implementation, the authoritative application root supplied by their respective `RuntimePathContext` instances, the canonical application-root-local state directory, and the existing Foundation `ScopedFileLock` boundary.

Both service identities MUST observe and mutate the same physical maintenance state when operating on the same application root and filesystem. A maintenance state change performed through the command-side binding MUST be observable by participating HTTP middleware without reconstructing its native shared service.

The state directory MUST be resolved through the existing Kernel-owned `RuntimePathContext::applicationRoot()` using the following fixed application-root-relative paths:

```text
var/maintenance/enabled
var/maintenance/message.json
var/maintenance/maintenance.lock
```

The presence of a regular `enabled` flag determines active maintenance. The optional message file MUST NOT independently activate maintenance.

The application root MUST be a fully qualified absolute local path identifying an existing accessible application directory. Relative and drive-relative application roots MUST fail through the maintenance state-unavailable boundary. State-changing operations MAY create missing runtime directory components beneath the application root but MUST NOT create the application root itself.

The runtime state directory MUST be operator-controlled and MUST NOT be writable by untrusted users or processes. The `var` and `var/maintenance` components MUST be real directories, not symlinks. Required flag and lock-anchor entries MUST be regular files and MUST NOT be followed if they are symlinks.

The state store MUST reuse Foundation `ScopedFileLock` for cooperating shared reads and exclusive mutations, and the canonical `StableJsonEncoder` and `StableJsonDecoder` primitives for maintenance message serialization and reconstruction.

Maintenance state evaluation MUST observe current filesystem state on each participating request without retaining a mutable runtime snapshot in shared services.

Confirmed absence of the runtime state directory or enabled flag represents inactive maintenance. Failed filesystem inspection MUST NOT be interpreted as confirmed absence.

An invalid optional message MUST NOT deactivate an existing maintenance flag. Unsafe optional message entries MUST be classified as invalid during active-state reads without following symlinks or reading non-regular files. Inactive-state reads and disable operations MUST NOT inspect retained optional message entries. Enable operations MAY inspect retained optional message entries under the exclusive lock but MUST NOT follow, read, replace, or remove unsafe entries.

Application-root resolution, directory validation, flag and lock-anchor validation, and unsuccessful required filesystem operations MUST fail through the fixed `MaintenanceStateUnavailableException` boundary.

Mutable maintenance state MUST remain outside compiled configuration and container definitions. The `var/maintenance` application fingerprint exclusion MUST be preserved according to `docs/ssot/artifacts-and-fingerprint.md`. The configured artifact cache directory MUST NOT overlap the maintenance runtime state directory.

Maintenance activation and deactivation MUST NOT require configuration recompilation or reconstruction of shared HTTP runtime services.

### Public maintenance message

`MaintenanceMessage` owns the immutable version-1 public message schema.

The optional message file MUST contain a JSON object with exactly the required `schemaVersion` and `message` fields and, when supplied, the optional `retryAfterSeconds` field.

- `schemaVersion` MUST be integer `1`.
- `message` MUST contain non-empty valid UTF-8 text of at most 1024 bytes, without control characters, Unicode line separators, or leading/trailing whitespace.
- `retryAfterSeconds`, when present, MUST be an integer within the inclusive range `1..86400`.

Unknown fields, duplicate object keys, unsupported schema versions, invalid field types, malformed JSON, and JSON input exceeding 8192 bytes MUST be rejected.

Canonical message publication MUST use Foundation stable JSON encoding with deterministic key ordering and exactly one final LF.

Invalid message diagnostics MUST NOT expose rejected values or original JSON decoder diagnostics.

The message is intentionally public response content and MUST NOT contain sensitive information.

### Request execution and liveness bypass

`MaintenanceMiddleware` MUST execute in the canonical `system_pre` position at priority `910`, after `TraceContextMiddleware` and before trusted-proxy interpretation, request-context enrichment, trusted-host validation, HTTPS redirect decisions, CORS admission, and request-body processing.

Confirmed inactive maintenance state MUST delegate to the downstream handler without maintenance-decision observations.

Active maintenance MUST prevent downstream request processing, except for the exact case-sensitive URI path:

```text
/_alive
```

The bypass MUST compare the PSR-7 URI path exactly. Query strings MUST NOT affect path matching. Trailing slashes, additional path segments, different casing, and percent-encoded substitutes MUST NOT match. Debug paths MUST NOT receive an automatic bypass.

The exact liveness bypass MUST remain available when maintenance state is unavailable.

A bypassed request MUST invoke the downstream handler exactly once and return its response unchanged or propagate its original Throwable.

Maintenance MUST NOT implement a system endpoint, create a synthetic liveness response, or guarantee a downstream HTTP status.

### Maintenance response construction

Active maintenance on a non-bypassed request MUST return a response constructed through the existing PSR-17 response and stream factories with:

```text
status: 503
Content-Type: text/plain; charset=utf-8
Cache-Control: no-store
Retry-After: <decimal seconds>
```

A valid public message with an explicit `retryAfterSeconds` MUST override the configured default retry delay. A valid message without that field MUST use the configured default.

Missing or invalid optional message state, including malformed, oversized, unreadable, or unsafe message entries, MUST use the configured default retry delay and the generic body.

Unavailable maintenance state MUST fail closed using the same generic response and default retry delay, except for the exact liveness bypass.

For methods other than the exact `HEAD` method, the response body MUST contain the validated public message followed by exactly one LF, or the generic body `Service Unavailable` followed by exactly one LF.

For `HEAD`, the body MUST be empty while preserving the maintenance status and headers.

Response construction MUST use canonical immutable PSR-7 mutations and consume each successfully returned `ResponseInterface`.

Response-construction failures MUST propagate through the existing PSR-15 Throwable path. Maintenance MUST NOT generate a replacement error response or introduce another error boundary.

### Maintenance-decision observability

Maintenance decisions MUST be observed independently of final HTTP request completion.

The canonical `http.maintenance_total` counter and fixed maintenance log events MUST follow the enablement, completed-decision, bounded-context, disclosure, and failure-isolation requirements in `docs/ssot/observability.md`.

A completed served decision MUST be observed only after successful maintenance response construction. A completed bypassed decision MUST be observed before invoking the downstream handler.

Applicable invalid-message and unavailable-state warning logs MUST remain independent of successful response construction and downstream execution.

Disabled middleware and confirmed inactive maintenance state MUST NOT emit maintenance-decision observations.

Maintenance observability MUST NOT introduce additional spans, ContextStore writes, completion observers, lifecycle hooks, or reset services.

### Final-response completion

Successfully returned maintenance responses MUST follow applicable outer post-decorator traversal and the canonical `HttpKernel` final-response completion sequence.

Enabled correlation, request-id, CORS finalization, and security-header policies MUST remain applicable to the returned maintenance response. When maintenance short-circuits before CORS admission, the CORS state remains undecided; finalization MUST remove owned CORS grant headers and apply the required fallback Vary profile without granting cross-origin access.

A successfully finalized HTTP `503` response MUST retain the canonical `handled_error` request outcome.

Subsequent post-decorator, response-finalization, or Kernel completion failures MUST preserve the existing Throwable precedence and completion semantics. An already completed maintenance decision MUST NOT be retried or reclassified because of a subsequent failure.

Maintenance MUST NOT introduce another UnitOfWork, ContextStore mutation boundary, reset attempt, or response-finalization pipeline.

## HTTPS redirect policy (MUST)

### Participation and scheme resolution

`HttpsRedirectMiddleware` owns optional HTTP-to-HTTPS redirect decisions using the immutable shared `HttpsRedirectPolicy`.

Redirect eligibility MUST use the exact effective scheme and request method.

The shared `HttpsRedirectPolicy::effectiveScheme()` method owns effective scheme resolution for HTTPS redirect and method override execution.

Its exact public API is:

`public function effectiveScheme(ServerRequestInterface $request, UriInterface $uri, bool $proxyEnabled): string`

When proxy participation is enabled, the policy MUST accept an effective proxy scheme only from `TrustedProxyMiddleware::ATTRIBUTE` containing an array with a non-empty string `client_ip` and a `scheme` equal to `http` or `https`.

Otherwise, the policy MUST use the scheme of the supplied PSR-7 URI instance. It MUST NOT obtain another URI instance through `getUri()`.

`HttpsRedirectMiddleware` MUST supply the URI instance obtained by its existing execution. Method override MUST consume the same policy API without introducing another effective-scheme resolution algorithm.

`HttpsRedirectPolicy::allowsMethod()` MUST remain the shared exact configured method membership API. Neither consumer may reconstruct a separate HTTPS redirect method allowlist.

Canonical forwarding-header interpretation, client IP validation, and immediate-peer trust remain owned by `TrustedProxyPolicy` and `TrustedProxyMiddleware`.

HTTPS redirect MUST NOT independently parse raw forwarding headers, consume ContextKeys, depend on ContextStore enrichment, or trust the reserved proxy attribute when proxy participation is disabled.

Only effective `http` is eligible for redirection.

### Redirect configuration and destination authority

`http.https_redirect.enabled` defaults to `false`.

`http.https_redirect.status` MUST be either integer `307` or `308` and defaults to `308`.

`http.https_redirect.allow_methods` defaults to `['GET', 'HEAD']` and MUST contain only unique canonical uppercase method values from:

- `GET`;
- `HEAD`;
- `POST`;
- `PUT`;
- `PATCH`;
- `DELETE`;
- `OPTIONS`.

An empty method allowlist MUST permit no redirects.

`http.https_redirect.target_authority` defaults to an empty string. An enabled policy MUST require a non-empty explicitly configured authority.

Every non-empty configured authority MUST satisfy the existing canonical authority grammar owned by `TrustedHostPolicy`, independently of redirect enablement.

A non-empty target authority MUST consist of a canonical DNS name, IPv4 address, or bracketed IPv6 address, optionally followed by an explicit port. It MUST NOT contain a scheme prefix, userinfo, path, query, or fragment.

The destination authority MUST NOT be derived from the request URI, Host header, forwarded host, ContextStore, or `http.hosts.allowed`.

### Location construction and response execution

The Location value MUST consist exclusively of `https://`, the validated configured target authority, the original encoded request path, and the original encoded query when non-empty.

An empty request path MUST be normalized to `/`.

The normalized path MUST begin with `/` and MUST NOT begin with `//`.

Path characters MUST conform to RFC 3986 `pchar` or `/`. Query characters MUST conform to RFC 3986 `pchar`, `/`, or `?`.

Every percent-encoded sequence MUST contain exactly two hexadecimal digits. Accepted encoded components MUST NOT be decoded, re-encoded, normalized, or reconstructed from parsed request parameters.

Raw whitespace, control characters, non-ASCII bytes, backslashes, raw fragment delimiters (`#`), malformed percent encoding, and a raw query delimiter (`?`) within the path component MUST cause the redirect to be skipped.

Request userinfo, fragments, and source ports MUST NOT be copied into Location. Ports are supplied exclusively by the configured destination authority.

An ineligible scheme, disallowed method, or invalid Location component MUST delegate to the downstream handler without constructing a redirect response.

An eligible redirect MUST use the canonical PSR-17 response factory and immutable PSR-7 `withHeader()` application of Location. The mutation result MUST implement `ResponseInterface`.

A non-response Location mutation result MUST fail with `RuntimeException` and the fixed reason `http-https-redirect-response-invalid`.

A successfully constructed redirect MUST return without invoking the downstream handler.

Response construction and mutation failures MUST propagate through the canonical PSR-15 error boundary or uncaught HTTP failure path.

### Redirect-decision observability

Redirect-decision observations MUST follow `docs/ssot/observability.md`.

A completed redirected decision requires successful response construction and Location mutation. A completed skipped decision MUST be recorded before downstream handler invocation.

The `http.metrics.enabled` and `http.access_log.enabled` settings independently control the canonical redirect-decision counter and PSR-3 info event.

Disabled or bypassed middleware MUST NOT emit redirect-decision observations. Failed redirect-response construction or Location mutation MUST NOT emit a completed decision.

Optional metric and log failures MUST be isolated independently without retries.

Redirect decisions MUST NOT establish the final HTTP request status or outcome, introduce additional spans, write ContextStore values, register reset services, or create another request lifecycle.

## CORS policy (MUST)

### Configuration and validation

`CorsPolicy` owns immutable, deterministic CORS admission policy within `platform/http`. `CorsMiddleware` owns its execution at priority `850` in `http.middleware.system_pre`.

The complete effective CORS configuration contains exactly:

| Configuration key             | Type         | Default value                                                  |
|-------------------------------|--------------|----------------------------------------------------------------|
| `http.cors.enabled`           | bool         | `false`                                                        |
| `http.cors.allowed_origins`   | list<string> | `[]`                                                           |
| `http.cors.allowed_methods`   | list<string> | `['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']` |
| `http.cors.allowed_headers`   | list<string> | `[]`                                                           |
| `http.cors.exposed_headers`   | list<string> | `['X-Correlation-Id', 'X-Request-Id']`                         |
| `http.cors.allow_credentials` | bool         | `false`                                                        |
| `http.cors.max_age`           | int          | `600`                                                          |

The HTTP package owns these defaults under the existing `http` configuration root.

Structural validation MUST apply to the complete effective CORS map, including when disabled. The existing declarative configuration rules and canonical ConfigValidator MUST validate required keys, reject additional keys, enforce actual boolean and integer types, validate list shapes and item types, restrict configured methods to the supported vocabulary, and enforce maximum-age bounds.

Configured origin and header-name entries MUST be non-empty strings without whitespace under structural validation.

`CorsPolicy` exclusively owns HTTP-specific semantic validation of origin and authority syntax, header-name grammar, collection cardinality, individual byte limits, duplicate rejection, and wildcard/credentials invariants. Semantic validation MUST execute independently of feature enablement.

Invalid semantic CORS configuration MUST prevent successful resolution of `HttpKernel` through its mandatory shared `CorsPolicy` constructor dependency, before the first HTTP UnitOfWork. Middleware participation and policy enablement MUST NOT defer or bypass this validation.

All configured collections MUST be lists. No scalar coercion, silent trimming, duplicate elimination, or invalid-entry omission is permitted.

The exact limits are:

| Policy input                         | Allowed limit |
|--------------------------------------|---------------|
| Configured origins                   | 64 entries    |
| Configured methods                   | 7 entries     |
| Configured allowed header names      | 64 entries    |
| Configured exposed header names      | 64 entries    |
| Individual serialized origin         | 261 bytes     |
| Individual configured header name    | 128 bytes     |
| Requested preflight header aggregate | 8192 bytes    |
| Requested preflight header entries   | 64 entries    |
| Maximum age in seconds               | `0..86400`    |

Requested-header limits MUST be enforced before deduplication.

Invalid semantic configuration MUST throw `InvalidArgumentException` with the applicable fixed reason:

```text
http-cors-allowed-origins-invalid
http-cors-allowed-methods-invalid
http-cors-allowed-headers-invalid
http-cors-exposed-headers-invalid
http-cors-credentials-invalid
http-cors-max-age-invalid
```

Rejected configuration values MUST NOT be included in policy-authored diagnostics.

### Origin, method, and header-name policy

Configured serialized origins MUST use the exact `http://` or `https://` scheme and a canonical ASCII authority.

Authority validation MUST reuse the existing `TrustedHostPolicy` constructor semantics. CORS MUST NOT introduce another hostname, IPv4, IPv6, or authority validator.

Canonical authorities MAY contain a lowercase hostname, canonical IPv4 address, bracketed canonical IPv6 address, and an optional canonical non-default port, subject to `TrustedHostPolicy` validation.

Userinfo, paths, query strings, fragments, whitespace, control bytes, noncanonical authorities, explicit HTTP port `80`, and explicit HTTPS port `443` MUST be rejected.

Origin validation MUST NOT perform DNS resolution, IDNA conversion, URL decoding, wildcard-subdomain matching, or regular-expression allowlist evaluation.

Duplicate configured origins MUST be rejected.

The following special origin values are supported:

- `null` denotes the serialized opaque origin and MUST be admitted only through an explicit exact allowlist entry;
- `*` is valid only as the sole configured origin entry;
- wildcard admission MUST require a syntactically valid serialized HTTP(S) origin and MUST NOT authorize `null`;
- wildcard configuration MUST NOT be combined with `allow_credentials=true`;
- an empty configured origin list MUST deny every Origin-bearing request.

The exact supported method vocabulary is:

```text
GET
HEAD
POST
PUT
PATCH
DELETE
OPTIONS
```

Configured methods MUST use their exact canonical uppercase representation and MUST NOT contain duplicates. An empty configured method list admits no applicable request.

Configured allowed and exposed header names MUST satisfy the complete ASCII HTTP field-name token grammar. They MUST be normalized using ASCII lowercase and stored in deterministic `strcmp` order.

Case-insensitive configured header-name duplicates and the wildcard header name `*` MUST be rejected. Exposed header names MUST NOT include `set-cookie` or `set-cookie2`.

### Original-method classification and admission

CORS admission and preflight classification MUST use the original transport request method.

All middleware and response decorators entered before CORS admission MUST preserve that method. `MethodOverrideMiddleware` participates at priority `830`, after CORS admission and request-body size admission, and before request-body parsing and application matching.

Subsequent method rewriting MUST NOT retroactively change a completed CORS decision or its preflight classification.

`CorsPolicy::allowsMethod(string $method): bool` owns exact configured method membership through the existing immutable allowed-method map. Preflight admission, non-preflight admission, and method override target-method verification MUST reuse this API.

Method membership verification MUST NOT perform another origin evaluation, reclassify the request operation, or modify the completed CORS decision.

`CorsPolicy::operation()` MUST select exactly:

- `null` when CORS is disabled or Origin is absent;
- `preflight` when Origin is present, the original request method is exactly `OPTIONS`, and Access-Control-Request-Method is present;
- `simple` for all other Origin-bearing requests.

The operation name `simple` denotes any non-preflight CORS request, not an assertion of Fetch CORS-safelisted request classification.

Ordinary OPTIONS requests with Origin but without Access-Control-Request-Method MUST use non-preflight admission.

`CorsMiddleware` MUST be the exclusive admission caller of `CorsPolicy::operation()` and `CorsPolicy::evaluate()`. It MUST invoke `evaluate()` exactly once for each Origin-bearing request that reaches enabled admission.

Policy evaluation MUST be pure, deterministic, and independent of response construction. It MUST return either an admitted response-header map or `null` for blocked admission.

An unsupported or inconsistent evaluation operation MUST throw `InvalidArgumentException('http-cors-operation-invalid')`.

Request Origin admission MUST:

- read all values through PSR-7 `getHeader('Origin')`;
- require exactly one non-empty valid serialized origin;
- reject multiple values, comma-separated origins, wildcard request values, and malformed or noncanonical origins;
- apply the same syntax validation used for configured origins;
- require exact byte-for-byte membership for explicit origin allowlists;
- apply wildcard matching only after successful origin validation.

Origin MUST NOT be derived from Host, the request URI, Forwarded, X-Forwarded-Host, or ContextStore.

Preflight admission MUST require exactly one Access-Control-Request-Method value using the exact canonical supported representation and belonging to the configured allowed methods.

Access-Control-Request-Headers MAY be absent. When present, all field values MUST be parsed as one comma-separated list. The aggregate byte count MUST include separators between field values.

Only ASCII space and tab are permitted as surrounding list-item whitespace. Empty items, invalid tokens, control bytes, wildcard header names, malformed lists, and resource-limit violations MUST block admission.

Valid requested header names MUST be normalized using ASCII lowercase, deduplicated case-insensitively, and ordered using `strcmp`. Every requested header name MUST belong to the configured allowed headers. No Fetch-safelisted header name is implicitly exempted from this requirement.

Non-preflight admission MUST require the actual original request method to belong to the configured allowed methods. It MUST NOT validate the complete actual request-header collection against the preflight requested-header allowlist.

CORS MUST NOT inspect request-body contents, cookie values, Authorization values, or unrelated request headers for admission. CORS is not authentication, authorization, CSRF protection, or a replacement for transport security.

Malformed or disallowed client inputs MUST produce a blocked decision. Unexpected PSR-7 or infrastructure Throwables MUST propagate unchanged and MUST NOT be converted into blocked admission.

### Invocation-local decision handoff

The exact reserved PSR-7 request attribute is:

```text
coretsia.http.cors_state
```

`CorsRequestState::ATTRIBUTE` is its canonical code-level identifier.

After successful Kernel UnitOfWork begin and request identity preparation, enabled CORS MUST cause `HttpKernel` to create exactly one fresh `CorsRequestState` using the exact original-method classification:

```php
$request->getMethod() === 'OPTIONS'
```

`HttpKernel` MUST attach the state through immutable PSR-7 `withAttribute()` before entering the entire pipeline, including the selected outermost error boundary and response decorators.

`HttpKernel` MUST retain the original state object locally and pass that same object to `HttpResponseFinalizer` after the pipeline returns. It MUST NOT mutate the original transport request.

When CORS is disabled, no CORS state preparation or attribute mutation is applicable, and finalization MUST receive no CORS state.

Enabled `CorsMiddleware` MUST require a compatible `CorsRequestState` at the reserved request attribute. Missing or incompatible state MUST throw `LogicException('http-cors-request-state-invalid')` as an infrastructure/composition failure.

`CorsRequestState` MUST retain only the immutable original OPTIONS classification and its one-shot decision.

The decision representation is:

- `null`: undecided; admission has not completed;
- `array{operation: 'preflight'|'simple', headers: null}`: completed blocked admission;
- `array{operation: 'preflight'|'simple', headers: array<string, string>}`: completed allowed admission.

`CorsMiddleware` exclusively owns decision completion. `HttpResponseFinalizer` exclusively consumes the completed admission decision for final-response CORS header application.

Completing a preflight decision is valid only when the original OPTIONS classification is true. Unsupported operations and incompatible preflight classification MUST throw `InvalidArgumentException('http-cors-operation-invalid')`.

A second valid completion attempt MUST throw `LogicException('http-cors-decision-already-completed')` without replacing the recorded decision.

Trusted middleware and response decorators MUST NOT replace, remove, complete, or retain the reserved handoff object. Its canonical removal before downstream processing belongs exclusively to `CorsMiddleware`.

The handoff MUST NOT be registered in the container, TagRegistry, ContextStore, or an additional routing-state registry. It MUST NOT implement `ResetInterface` or receive lifecycle or reset tags.

Pipeline continuation guarding remains unchanged. The CORS handoff attribute is not a protected routing attribute and MUST NOT activate routing-input protection or introduce additional guarded-continuation behavior.

### Middleware execution and preflight response construction

A disabled CORS policy MUST immediately delegate the unchanged request without inspecting CORS inputs or producing CORS decision observations.

An enabled Origin-less request MUST delegate exactly once through the immutable request returned by removal of the reserved CORS attribute. Its admission state remains undecided.

Allowed non-preflight admission MUST complete the allowed decision and remove the reserved handoff attribute before invoking the downstream handler exactly once.

Downstream Throwables MUST propagate unchanged. `CorsMiddleware` MUST NOT perform final-response header mutation during response unwind.

An allowed preflight MUST construct its response through the selected PSR-17 factories:

- call `ResponseFactoryInterface::createResponse(204)` exactly once;
- call `StreamFactoryInterface::createStream('')` exactly once;
- apply the empty stream through immutable PSR-7 `withBody()`;
- require the initial and returned response to retain status `204`, and the returned response to retain the exact supplied body stream.

`CorsMiddleware` MUST NOT introduce Content-Length, Transfer-Encoding, Content-Type, Access-Control response headers, Vary, or a response payload.

Incompatible response construction or factory/mutation failure MUST throw `RuntimeException('http-cors-preflight-response-invalid')` without retaining the underlying Throwable in the exception.

Successful preflight admission MUST complete the allowed decision only after successful response construction and MUST return without invoking downstream request-body admission, parsers, application middleware, matching, or terminal execution.

Applicable outer response decorators MUST retain ordinary traversal and response-unwind behavior. A decorator retaining response status `204` MUST preserve bodyless response semantics and MUST NOT introduce a response payload or prohibited body-framing headers.

A decorator replacing the admitted preflight response status with a non-`204` status MUST NOT cause preflight grant headers to be applied during finalization.

A blocked decision MUST be recorded with `headers=null` and MUST throw exactly `CorsBlockedException::blocked()` without downstream delegation or local HTTP error-response construction.

Its fixed exception message is:

```text
CORETSIA_HTTP_CORS_BLOCKED: http-cors-blocked
```

Canonical exception normalization and selected HTTP error rendering remain governed by the HTTP-owned exception mapping and outermost error-boundary contracts.

### Response-header ownership and finalization

`CorsPolicy::RESPONSE_HEADER_NAMES` owns the exact canonical ordered set of CORS response headers:

| Order | Response header                    | Admitted value and applicability                                                                                      |
|-------|------------------------------------|-----------------------------------------------------------------------------------------------------------------------|
| 1     | `Access-Control-Allow-Origin`      | Exact admitted origin or `*` for wildcard policy.                                                                     |
| 2     | `Access-Control-Allow-Credentials` | Exactly `true` when credentials are allowed; otherwise omitted.                                                       |
| 3     | `Access-Control-Allow-Methods`     | Preflight only: exact requested admitted method.                                                                      |
| 4     | `Access-Control-Allow-Headers`     | Preflight only: admitted lowercase requested header names in `strcmp` order, joined by `, `; omitted when empty.      |
| 5     | `Access-Control-Expose-Headers`    | Non-preflight only: normalized configured exposed header names in `strcmp` order, joined by `, `; omitted when empty. |
| 6     | `Access-Control-Max-Age`           | Preflight only: decimal representation of the configured maximum age.                                                 |

The admitted response-header map MUST follow this order and MUST NOT contain Vary or unvalidated request bytes.

`HttpResponseFinalizer` MUST consume the same `CorsPolicy::RESPONSE_HEADER_NAMES` constant for canonical removal/application ordering and reserved correlation response-header collision protection. A duplicate independently maintained ownership list MUST NOT be introduced.

When CORS is enabled, finalization MUST remove every existing owned CORS response header case-insensitively, in the canonical order, using immutable PSR-7 `withoutHeader()` for each present owned header.

Downstream-provided owned CORS headers MUST NOT establish or override admitted grants.

After removal, grant-header application MUST follow these rules:

- undecided admission: no owned CORS grant headers;
- completed blocked admission: no owned CORS grant headers;
- completed allowed non-preflight admission: apply the admitted non-preflight header map;
- successfully constructed allowed preflight admission: apply the admitted preflight header map only when the returned response status is exactly `204`.

A response with status `204` returned before CORS admission MUST NOT establish successful preflight admission.

An allowed non-preflight decision MUST remain applicable when a downstream Throwable is converted into a canonical error response by the selected outermost error boundary.

Responses returned or rendered before CORS admission, and responses produced after blocked admission, MUST NOT grant owned Access-Control headers merely because their original request carries an otherwise allowed Origin or their status indicates successful execution.

Each applicable admitted header MUST be applied through immutable PSR-7 `withHeader()` in canonical ownership order. Inapplicable headers MUST remain absent.

Finalization MUST NOT re-read request Origin, method, or requested headers, re-evaluate `CorsPolicy`, or infer admission from a returned status.

### Vary merge and cache correctness

`CorsPolicy::varyHeaders()` owns the required Vary dimensions:

- `simple`: `['Origin']`;
- `preflight`: `['Origin', 'Access-Control-Request-Method', 'Access-Control-Request-Headers']`.

`HttpResponseFinalizer` owns immutable response mutation for the HTTP-owned CORS Vary dimensions.

`Coretsia\Foundation\Http\Header\VaryHeaderMerger` owns the shared deterministic Vary field-value evaluation and merging mechanism. It does not own CORS admission, required Vary dimension selection, cache-control policy, PSR response access, or response mutation.

Problem Details independently uses the same mechanism for its owner-specific Accept Vary dimension according to `docs/ssot/problem-details.md`.

A completed decision MUST use its recorded operation, including completed blocked decisions.

When admission remains undecided, finalization MUST use the conservative preflight Vary profile for an original OPTIONS request and the simple Vary profile for every other original method.

An undecided Vary profile MUST NOT establish successful admission.

For every enabled CORS finalization, the finalizer MUST merge Vary after owned CORS header removal and applicable grant-header application.

The finalizer MUST obtain existing Vary field values through PSR-7 header access. An absent Vary header MUST be represented by null; a present Vary header MUST be represented by its actual field-value array.

The finalizer MUST delegate merging to:

`VaryHeaderMerger::merge($fieldValues, $requiredHeaders)`

The required-header list MUST be supplied by `CorsPolicy::varyHeaders()` according to the completed decision or conservative undecided-operation policy.

The shared Foundation mechanism MUST:

- process comma-separated field-name lists in their original field-value and item order;
- preserve the spelling and first-occurrence order of valid existing tokens;
- trim only surrounding ASCII space and tab;
- validate the complete ASCII HTTP field-name token grammar;
- deduplicate tokens case-insensitively;
- append missing required dimensions in their canonical order;
- return the merged field value using `, ` as the token separator.

An existing wildcard token `*` MUST remain authoritative, with the merged field value exactly `*`.

A present Vary header with no values, a non-string field value, an empty list item, an invalid field-name token, or an invalid required-header list MUST produce the same fixed fail-safe field value `*`.

The finalizer MUST apply the returned field value through exactly one immutable `withHeader('Vary', ...)` operation and validate that the result implements `ResponseInterface`.

The finalizer MUST preserve existing valid Vary dimensions, including an Accept dimension contributed by the selected Problem Details boundary, before appending missing CORS-required dimensions. It MUST NOT implement another Vary parser or merger.

A disabled CORS policy MUST cause no CORS-owned header reads, removals, applications, or Vary mutations by the finalizer.

### Finalization order and failure boundaries

The canonical response mutation sequence is correlation header, request-id header, CORS-owned header removal, applicable CORS grant-header application, Vary merge, and security-header application.

Every immutable mutation MUST consume the response returned by the preceding successful mutation. Each mutation result MUST implement `ResponseInterface`.

A correlation or request-id verification/mutation failure MUST prevent all subsequent CORS and security-header mutations.

An incompatible CORS removal, grant-header application, or Vary mutation result MUST throw `RuntimeException('http-cors-response-invalid')`.

Unexpected PSR-7 mutation Throwables MUST propagate unchanged. CORS finalization failure MUST prevent subsequent security-header application and follow the existing HttpKernel fatal completion path outside the selected pipeline error boundary.

CORS finalization MUST preserve response status, body, cookies, Location, Allow, and unrelated headers.

Deterministic PSR-7 mutation ordering MUST NOT be interpreted as a guarantee of serialized header iteration or transport-specific wire-header ordering.

### Decision observability and lifecycle isolation

CORS decision observability belongs exclusively to `CorsMiddleware` and remains independent of final HTTP request completion.

The exact `http.cors` span, `http.cors.preflight_total` and `http.cors.blocked_total` counters, `http.cors.blocked` warning event, bounded attributes and labels, independent feature enablement, completed-decision measurement boundaries, and failure isolation are governed by `docs/ssot/observability.md`.

Disabled, Origin-less, and bypassed CORS admission MUST NOT produce CORS decision observations.

Unexpected policy or preflight construction failures MUST NOT produce completed-decision counters or blocked warnings. When an admission span has successfully started, it MUST receive exactly one end attempt, independently of attribute-update failures, before downstream execution or propagation of the primary Throwable.

CORS decision observations MUST NOT contain raw origins, request-header names or values, request identifiers, hashes, lengths, or Throwable data.

CORS MUST NOT introduce request-level completion observations, ContextStore reads or writes, UnitOfWork ownership, additional reset invocations, or retained mutable per-request state.

## Shared single-query-parameter interpretation (MUST)

`SingleQueryParameterReader` owns bounded selection of one configured parameter from the original encoded URI query for method override and content negotiation.

The parameter name MUST satisfy the exact grammar:

```text
\A[A-Za-z_][A-Za-z0-9_-]{0,63}\z
```

Each consuming policy MUST validate its configured parameter name through `SingleQueryParameterReader::isValidName()` during semantic configuration validation.

The complete encoded query MUST NOT exceed `8192` bytes. It MUST contain no more than `1024` ampersand-separated segments, including empty segments.

The shared reader MUST:

- split the encoded query exclusively on `&`, never on `;`;
- validate the byte and segment limits even when the selected parameter is absent;
- count all resulting segments toward the fixed segment limit;
- ignore empty segments after applying the limit;
- split each non-empty segment at its first `=`;
- decode each inspected parameter name exactly once using URL-encoded query semantics, including `+` as space;
- compare decoded parameter names exactly and case-sensitively with the configured parameter name;
- reject malformed percent encoding and invalid UTF-8 in inspected names;
- reject every decoded name beginning with the configured parameter name followed by `[`, including incomplete bracketed, array, and nested-array representations;
- reject repeated occurrences of the configured parameter, including percent-encoded aliases of the same name;
- decode only the selected parameter value, exactly once;
- reject malformed percent encoding, invalid UTF-8, missing `=`, and empty decoded values for the selected parameter.

An empty encoded query, an in-bounds query containing only empty segments, or a successfully inspected query without the selected parameter MUST resolve to absence.

Unrelated parameter values MUST remain undecoded. Unrelated bracketed parameters and unrelated parameters without `=` MUST remain permitted.

`SingleQueryParameterReader::read()` MUST distinguish exactly three results:

- `null`: the selected parameter is absent;
- `false`: the query is invalid, ambiguous, or exceeds the fixed resource limits;
- a non-empty decoded string: the selected parameter is uniquely and validly represented.

Consumers MUST distinguish these results through strict comparisons or explicit string-type admission. Each consuming policy owns interpretation of the selected value and the consequences of absent or invalid input.

The encoded query MUST NOT be reconstructed, normalized, or modified.

The shared reader MUST NOT depend on PSR-7, feature-specific policies or exceptions, configuration repositories, DI, ContextStore, or observability services.

It MUST NOT reuse `UrlEncodedFormDecoder`, apply request-body field and nesting policies, return a query parameter map, or introduce generic query parsing.

## Method override policy (MUST)

### Configuration and ownership

`MethodOverridePolicy` owns deterministic source resolution and semantic configuration validation. `MethodOverrideMiddleware` owns earlier-admission preservation, immutable method replacement, and decision observability.

The effective target-local `http.method_override` configuration map contains exactly seven required keys:

| Configuration key                            | Type         | Default value                |
|----------------------------------------------|--------------|------------------------------|
| `http.method_override.enabled`               | bool         | `false`                      |
| `http.method_override.allow_from_headers`    | bool         | `true`                       |
| `http.method_override.allow_from_query`      | bool         | `false`                      |
| `http.method_override.only_if_original_post` | bool         | `true`                       |
| `http.method_override.allowed_methods`       | list<string> | `['PUT', 'PATCH', 'DELETE']` |
| `http.method_override.param_name`            | string       | `_method`                    |
| `http.method_override.header_name`           | string       | `X-Http-Method-Override`     |

Structural validation MUST apply independently of feature enablement. All seven keys are required. Unknown keys and reserved directives MUST be rejected by the existing canonical configuration rules and directive policy.

The four boolean settings MUST contain actual boolean values. `allowed_methods` MUST be a list containing only the exact uppercase values `PUT`, `PATCH`, and `DELETE`. The configured source names MUST be non-empty whitespace-free strings.

Semantic validation belongs exclusively to `MethodOverridePolicy` and MUST execute whenever the policy is resolved:

- the allowed-method list MUST contain unique canonical uppercase methods;
- an empty allowed-method list MUST deny every override target;
- `param_name` MUST satisfy the shared parameter-name grammar through `SingleQueryParameterReader::isValidName()`;
- `header_name` MUST satisfy the complete ASCII HTTP field-name token grammar and contain `1..128` bytes.

Disabling both sources is a valid policy configuration that permits no override.

Invalid semantic policy configuration MUST throw `InvalidArgumentException` using only the applicable fixed reason token:

```text
http-method-override-allowed-methods-invalid
http-method-override-param-name-invalid
http-method-override-header-name-invalid
```

Rejected configuration values MUST NOT appear in exception messages.

The policy MUST consume the effective target-local configuration through the canonical declarative factory. Fallback configuration repositories, implicit defaults during policy construction, and additional semantic configuration validators MUST NOT be introduced.

### Original-method eligibility

Method override MUST remain disabled by default.

Disabled middleware MUST delegate the unchanged request exactly once without invoking override source resolution or producing decision observations.

An enabled middleware invocation MUST evaluate `MethodOverridePolicy::resolve()` exactly once.

When both override sources are disabled, the policy MUST return null without inspecting the request.

When `only_if_original_post` is `true`, only the exact original request method `POST` is eligible.

When `only_if_original_post` is `false`, only the exact original methods `POST`, `PUT`, `PATCH`, and `DELETE` are eligible.

Original-method eligibility MUST be evaluated without trimming, case folding, or normalization. Ineligible original methods MUST return null without inspecting either override source.

### Header source

Header-source participation is controlled exclusively by `http.method_override.allow_from_headers`.

The configured header MUST be inspected through PSR-7 `hasHeader()` and `getHeader()`.

An absent configured header means absence of the header override source.

A present configured header MUST contain exactly one string field value. Empty, repeated, comma-separated, whitespace-containing, control-byte-containing, malformed, and unsupported method values MUST be rejected.

The middleware and policy MUST NOT use `getHeaderLine()` to collapse multiple override values.

### Query source

Query-source participation is controlled exclusively by `http.method_override.allow_from_query` and remains explicitly opt-in.

The original encoded PSR-7 URI query returned by `getUri()->getQuery()` is the sole authoritative query source.

When query participation is disabled, the policy MUST NOT obtain the URI or inspect its query for method override selection.

Query processing MUST NOT consume `getQueryParams()`, `$_GET`, `parse_str()`, request-body contents, or parsed-body data.

`MethodOverridePolicy` MUST reuse `SingleQueryParameterReader::read()` according to the Shared single-query-parameter interpretation policy in this document.

The policy MUST interpret the shared reader result as follows:

- `null` means absence of the query override source;
- `false` MUST fail closed through `InvalidMethodOverrideException::invalid()`;
- a returned string MUST undergo the canonical target-method normalization and allowlist validation.

An absent query source MUST NOT invalidate an otherwise valid enabled header source.

An invalid enabled query source MUST NOT be ignored in favor of an otherwise valid header source.

The method override policy MUST NOT introduce another bounded query reader or alter the shared query interpretation rules.

### Target normalization and source agreement

A selected override value MUST contain only ASCII alphabetic characters and have a length of `1..16` bytes.

The policy MUST normalize an accepted method token through ASCII uppercase conversion and require exact membership in the configured target-method allowlist.

Trimming, truncation, partial acceptance, repair, and normalization of rejected values are forbidden.

All present enabled sources MUST independently resolve to valid canonical target methods.

When both enabled sources resolve to the same normalized method, they establish one override decision.

When both enabled sources resolve to different normalized methods, the policy MUST throw `InvalidMethodOverrideException::invalid()`.

A malformed or ambiguous enabled source MUST NOT be ignored in favor of another valid source. Disabled sources MUST NOT participate in source evaluation or conflict resolution.

Absent enabled sources, ineligible original methods, and a successfully selected target identical to the original method MUST resolve to null.

### Earlier-admission preservation

`MethodOverrideMiddleware` participates in `http.middleware.system_pre` at priority `830`, after maintenance, trusted-proxy, request-context, trusted-host, HTTPS redirect, CORS admission, and unconditional request-body size admission.

The middleware MUST execute before content negotiation, both request-body parsers, and application matching.

Earlier responses and Throwables retain canonical precedence. Active maintenance short-circuits, returned HTTPS redirect responses, admitted CORS preflight responses, blocked CORS admission, and rejected request-body size admission MUST prevent method override execution.

For each non-null target method, before request mutation:

- when CORS is enabled and Origin is present, the middleware MUST require `CorsPolicy::allowsMethod()` to admit the exact normalized target;
- when HTTPS redirect is enabled, the middleware MUST consume `HttpsRedirectPolicy::effectiveScheme()` using the original request, its URI, and the injected proxy enablement;
- when that effective scheme is exactly `http`, a target method admitted by `HttpsRedirectPolicy::allowsMethod()` MUST be rejected.

Failure of either applicable target-method verification MUST throw `InvalidMethodOverrideException::invalid()` without mutating the request or invoking the downstream handler.

These checks MUST reuse the mandatory shared immutable policies. They MUST NOT repeat CORS origin admission, reevaluate completed CORS state, reconstruct a redirect Location, construct an HTTPS redirect response, or introduce another proxy interpretation algorithm.

Completed allowed CORS admission remains authoritative for subsequent final-response CORS header application, including canonical handled-error responses caused by invalid method override.

Method override MUST NOT invalidate completed maintenance, trusted-host, request-context, HTTPS redirect, CORS, or request-body size decisions.

Method override is not authentication, application authorization, CSRF protection, or a substitute for transport security.

Query-source activation is an explicit deployment decision. Consumers MUST account for URL-based method tunneling, query exposure at transport and intermediary boundaries, and authorization policies that distinguish transport and effective application methods.

### Immutable request replacement and routing

A null policy decision MUST delegate the unchanged request exactly once.

An admitted non-null target MUST be applied through exactly one `ServerRequestInterface::withMethod()` call before downstream delegation.

The resulting request MUST implement `ServerRequestInterface`. An unexpected non-server-request mutation result MUST fail with `RuntimeException('http-method-override-request-invalid')`.

Method replacement MUST preserve the URI, request target, query parameters, server parameters, headers, cookies, attributes, uploaded files, parsed body, and body stream.

The original PSR-7 request MUST remain unchanged. The configured override header and encoded query parameter MUST NOT be removed, rewritten, or redacted from the request.

The effective request method becomes authoritative for downstream middleware and application matching. `RouterMiddleware` and `RouteDispatchState` MUST consume that effective method without another method override resolution or normalization mechanism, according to `docs/ssot/http-app-dispatch.md`.

After canonical matching, guarded continuation protection MUST preserve the exact effective method, encoded path, host, and routing handoff identity.

`HttpKernel` retains the canonical classification of the original transport request method for request-level completion observability. Method override MUST NOT replace that classification.

### Error handling and decision observability

Malformed sources, conflicting enabled sources, unsupported or disallowed targets, exceeded query limits, and failed earlier-admission preservation MUST propagate through `InvalidMethodOverrideException::invalid()` and the existing `HttpExceptionMapper`.

An invalid decision MUST NOT invoke the downstream handler.

Unexpected PSR-7 and infrastructure failures MUST retain their original Throwable classification. Downstream responses and Throwables MUST propagate unchanged and MUST NOT be reclassified as method override decisions.

An explicitly selected compatible Problem Details boundary owns normalized HTTP error adaptation and ordinary error presentation according to the configured renderer availability and selection policy defined by `docs/ssot/problem-details.md`. Ordinary presentation MAY produce JSON, HTML, or a status-only response. Without that boundary, the original exception MUST follow canonical fatal HTTP completion.

Completed decision observations MUST follow the exact span, counter, warning, enablement, lifecycle, and disclosure contracts defined by `docs/ssot/observability.md`.

Method override diagnostics, ErrorDescriptor instances, and normalized error responses MUST NOT expose raw override source names or values, query strings, body contents, rejected method tokens, payload fragments, hashes, lengths, or arbitrary Throwable diagnostics.

### Context and lifecycle ownership

Method override policy and middleware MUST remain immutable shared services. All request-specific decisions and observations MUST remain invocation-local.

Neither service may read or write ContextStore, introduce new ContextKeys or request handoff attributes, construct responses, perform routing, invoke an error mapper, or own UnitOfWork execution.

No `kernel.reset`, `kernel.stateful`, additional lifecycle hook, or independent reset mechanism may be introduced.

## Content negotiation policy (MUST)

### Configuration and ownership

`ContentNegotiationPolicy` owns deterministic preferred response-format selection and semantic configuration validation. `ContentNegotiationMiddleware` owns authorized context publication and decision observability.

The effective target-local `http.negotiation` configuration map contains exactly six required keys:

| Configuration key                    | Type         | Default value      |
|--------------------------------------|--------------|--------------------|
| `http.negotiation.enabled`           | bool         | `false`            |
| `http.negotiation.supported`         | list<string> | `['json', 'html']` |
| `http.negotiation.default`           | string       | `json`             |
| `http.negotiation.allow_query_param` | bool         | `true`             |
| `http.negotiation.query_param_name`  | string       | `_format`          |
| `http.negotiation.strict_accept`     | bool         | `false`            |

Structural validation MUST apply independently of feature enablement. All six keys are required. Unknown keys and reserved directives MUST be rejected by the existing canonical configuration rules and directive policy.

The three boolean settings MUST contain actual boolean values. `supported` MUST be a list containing only the exact lowercase values `json` and `html`. The `default` value MUST be one of those exact lowercase strings. The configured query parameter name MUST be a non-empty whitespace-free string.

Semantic validation belongs exclusively to `ContentNegotiationPolicy` and MUST execute whenever the policy is resolved:

- the supported-format list MUST be non-empty and contain unique canonical formats;
- configured supported-format order MUST be preserved without sorting;
- the configured default MUST be an exact member of the supported-format list;
- `query_param_name` MUST satisfy the shared parameter-name grammar through `SingleQueryParameterReader::isValidName()`.

Invalid semantic policy configuration MUST throw `InvalidArgumentException` using only the applicable fixed reason token:

```text
http-negotiation-supported-invalid
http-negotiation-default-invalid
http-negotiation-query-param-name-invalid
```

Rejected configuration values MUST NOT appear in exception messages.

The policy MUST consume the effective target-local configuration through the canonical declarative factory. Fallback configuration repositories, implicit defaults during policy construction, and additional semantic configuration validators MUST NOT be introduced.

Selected middleware, including explicitly appended disabled middleware, MUST resolve and validate its mandatory policy dependency before HTTP UnitOfWork execution. Disabled and unselected participation MUST NOT introduce eager policy resolution solely for semantic validation.

### Feature enablement and source precedence

Content negotiation MUST remain disabled by default.

Disabled middleware MUST delegate the unchanged request exactly once without invoking negotiation source resolution, writing context, or producing decision observations.

A disabled policy MUST resolve to null without inspecting the request.

An enabled middleware invocation MUST evaluate `ContentNegotiationPolicy::resolve()` exactly once.

The policy MUST apply the following selection precedence:

1. a valid supported query format, when query participation is enabled;
2. deterministic Accept evaluation;
3. the configured default when Accept is absent or unsuccessful Accept evaluation permits lenient fallback.

An unsuccessful evaluation of a present Accept header MUST cause canonical strict rejection when `http.negotiation.strict_accept` is enabled.

### Query source

Query-source participation is controlled exclusively by `http.negotiation.allow_query_param`.

When query participation is disabled, the policy MUST NOT obtain the URI or inspect its query for content negotiation.

The original encoded PSR-7 URI query returned by `getUri()->getQuery()` is the sole authoritative query source.

The policy MUST reuse `SingleQueryParameterReader::read()` according to the Shared single-query-parameter interpretation policy in this document.

The policy MUST accept a returned string as a query format only when it exactly matches a member of the configured supported-format list.

The policy MUST NOT trim, repair, case-fold, or partially accept a query format value.

A valid supported query format MUST win without reading Accept.

An absent, invalid, ambiguous, or unsupported query format MUST fall through to Accept evaluation.

Unlike invalid method override input, invalid query input does not independently establish a canonical negotiation rejection.

Query processing MUST NOT consume `getQueryParams()`, `$_GET`, `parse_str()`, request-body contents, or parsed-body data.

### Accept source and resource limits

When Accept evaluation is reached, the policy MUST first inspect header presence through `ServerRequestInterface::hasHeader('Accept')` and MUST obtain field values through `ServerRequestInterface::getHeader('Accept')` only when the header is present.

An absent Accept header MUST select the configured default independently of strict mode and supported-format order.

A present Accept header MUST be evaluated as one ordered media-range collection across all returned PSR-7 header field values.

`ContentNegotiationPolicy` MUST delegate bounded media-range parsing and candidate-quality evaluation to `Coretsia\Foundation\Http\Negotiation\AcceptMediaTypeSelector::select()`.

The HTTP policy MUST supply the individual Accept field values and an ordered trusted candidate map derived from the validated supported-format list.

The shared Foundation mechanism owns the resource limits, field-value admission, media-range grammar, parameter parsing, specificity, integer quality evaluation, and ordered candidate selection defined below.

HTTP retains ownership of PSR-7 access, candidate definitions, query precedence, default selection, and strict rejection. The policy MUST NOT maintain another Accept parser, duplicate resource-limit implementation, or compatibility evaluation path.

The policy MUST NOT use `getHeaderLine()` to collapse unbounded input.

The complete Accept collection MUST remain within the following fixed limits:

- `128` header field values;
- `8192` aggregate bytes, including logical comma separators between field values;
- `128` comma-separated segments, including empty segments.

Field count, field-value types, and aggregate byte limits MUST be validated before media-range processing.

Each field value MUST be tokenized independently before its segments are combined into the ordered collection. Quoted strings and quoted-pair sequences MUST NOT extend across separate header field values.

Only ASCII SP, HTAB, and printable ASCII bytes are permitted. Non-string field values, non-ASCII bytes, and other control bytes MUST invalidate the complete Accept decision.

Commas and semicolons MUST act as separators only outside quoted parameter values.

Empty segments MUST count toward the fixed segment limit and MUST be ignored after limit validation.

An empty present header or a collection containing no non-empty media ranges MUST NOT select an acceptable format.

Malformed ranges, unterminated quoted strings, invalid quoted-pair sequences, and exceeded resource limits MUST invalidate the complete Accept decision.

Syntactically valid unsupported media ranges MUST NOT invalidate other ranges.

### Media ranges and parameter grammar

Media types, subtypes, and parameter names MUST satisfy the complete ASCII HTTP token grammar.

Media types and parameter names MUST be interpreted case-insensitively.

The shared Accept evaluation mechanism MUST support:

- exact media types;
- type wildcards in the form `type/*`;
- the global wildcard `*/*`.

Malformed wildcard forms such as `*/json` MUST be rejected. Partial subtype tokens such as `*+json` MUST NOT act as suffix wildcards.

Optional whitespace MUST consist only of SP and HTAB around media ranges and comma and semicolon separators. Whitespace around the media-type `/` separator or parameter `=` separator MUST be rejected.

Media parameter values MUST be syntactically valid HTTP tokens or quoted strings.

Quoted-string values MUST contain only valid ASCII quoted-string and quoted-pair characters. Surrounding quotes MUST be removed and valid quoted-pair sequences MUST be decoded exactly once before parameter matching.

Quoted parameter values MUST NOT be percent-decoded, repeatedly decoded, repaired, or otherwise normalized.

Duplicate parameter names MUST be rejected case-insensitively.

### Quality values

A media range MAY contain exactly one unquoted `q` parameter, which MUST be its final parameter.

Without a quality parameter, the effective range quality is `1000`.

The only admitted quality forms are:

- `0`;
- `1`;
- `0.` followed by zero to three decimal digits;
- `1.` followed by zero to three zero digits.

Quality MUST be normalized to an exact integer in the inclusive range `0..1000` without floating-point arithmetic.

Signed values, exponent notation, omitted leading digits, excess decimal precision, quoted quality values, and values above one MUST be rejected.

### Canonical format candidates

The HTTP policy MUST construct the ordered trusted candidate map from the validated `http.negotiation.supported` list.

The canonical candidate definitions are:

```php
[
    'json' => [
        'type' => 'application',
        'subtype' => 'json',
        'parameters' => [],
    ],
    'html' => [
        'type' => 'text',
        'subtype' => 'html',
        'parameters' => ['charset' => 'utf-8'],
    ],
]
```

Only configured supported formats MUST be supplied to the shared Foundation evaluator, preserving their configured order.

These definitions represent HTTP-owned preferred response-format categories. They MUST NOT be replaced by Problem Details actual error representation candidates.

A media range otherwise matching the HTML candidate MUST match when it has no media parameters or exactly one `charset` parameter whose decoded value equals `UTF-8` case-insensitively.

The same charset matching rule MUST apply to exact media types, type wildcards, and the global wildcard.

Other syntactically valid media parameters MUST NOT match either candidate unless explicitly supported by this mapping.

`application/problem+json` and arbitrary structured syntax suffixes MUST NOT be treated as implicit JSON aliases.

The mapping defines preferred response-format selection categories only. It does not determine downstream response representation or response Content-Type.

### Candidate quality and deterministic selection

The shared Foundation evaluator MUST derive each supplied candidate's effective quality only from matching media ranges and matching media parameters.

Matching range specificity MUST be evaluated in the following descending order:

1. exact media type;
2. matching `type/*`;
3. global `*/*`.

Within the same media-range specificity, a greater number of matching media parameters MUST take precedence.

The candidate quality MUST be derived exclusively from its highest-specificity matching ranges.

When multiple matching ranges have equal highest specificity, the lowest quality among those ranges MUST determine the candidate quality.

A quality of zero MUST explicitly exclude the candidate. A less-specific wildcard MUST NOT revive a candidate excluded by a more-specific range.

The shared evaluator MUST return the supplied candidate identifier having the highest positive effective quality, or null when no positive-quality candidate is selected or Accept input is invalid.

The HTTP policy MUST consume the selected identifier as the preferred response format. A null evaluation result for a present Accept header MUST be interpreted according to the HTTP-owned lenient fallback or strict rejection policy.

Equal positive qualities MUST be resolved exclusively through the configured `http.negotiation.supported` order. Header arrival order, the configured default, and media-range specificity MUST NOT introduce additional cross-candidate tie-break rules.

When Accept is present but malformed or no supported candidate has positive effective quality:

- `http.negotiation.strict_accept=false` MUST select the configured default;
- `http.negotiation.strict_accept=true` MUST throw `NotAcceptableException::notAcceptable()`.

Absent Accept and lenient fallback after unsuccessful evaluation of present Accept remain distinct policy cases.

### Earlier-admission preservation and middleware placement

`ContentNegotiationMiddleware` participates in `http.middleware.system_pre` at priority `820`, after maintenance, trusted-proxy interpretation, request-context enrichment, trusted-host validation, HTTPS redirect, CORS admission, unconditional request-body size admission, and applicable method override.

The middleware MUST execute before both request-body parsers and before application matching.

Earlier responses and Throwables retain canonical precedence.

Active maintenance short-circuits, trusted-host rejection, returned HTTPS redirect responses, admitted CORS preflight responses, blocked CORS admission, rejected request-body size admission, and invalid method override decisions MUST prevent content negotiation execution.

Content negotiation MUST NOT repeat earlier admission operations or invalidate completed admission and method override decisions.

Once earlier admission succeeds, canonical strict negotiation rejection MUST prevent subsequent request-body parsing, application matching, action dispatch, and terminal handling.

Completed allowed CORS admission remains authoritative for subsequent final-response CORS header application, including canonical handled-error responses caused by strict negotiation rejection.

### Context publication and downstream execution

`ContentNegotiationMiddleware` is the sole authorized runtime writer of:

```text
Coretsia\Contracts\Context\ContextKeys::HTTP_RESPONSE_FORMAT
```

The exact canonical context key is `http_response_format`.

After successful enabled policy resolution, the middleware MUST publish the selected format through exactly one authorized call:

```php
$this->context->set(ContextKeys::HTTP_RESPONSE_FORMAT, $format);
```

The published value MUST be exactly `json` or `html`.

Publication MUST occur inside the active HTTP UnitOfWork, before downstream execution, including application routing when invoked.

Content negotiation publication MUST remain independent of `http.context.enrich.enabled`, HTTP request identity preparation, and Kernel-owned correlation identity.

The policy MUST NOT access ContextStore. The middleware MUST consume only its mandatory `ContextWriterInterface` dependency for the authorized publication and MUST NOT read, remove, clear, snapshot, or reset context.

`ProblemDetailsRendererSelector` is an independently owned read-only consumer of `ContextKeys::HTTP_RESPONSE_FORMAT` through the existing effective `ContextAccessorInterface` binding, exclusively when both ordinary error renderers are enabled.

This read authority MUST NOT transfer context publication, semantic HTTP negotiation, context storage, or reset ownership to Problem Details.

Canonical strict rejection MUST NOT write the response format or invoke the downstream handler.

Successful selection observations MUST complete only after successful context publication and before downstream delegation.

After successful publication, the middleware MUST delegate the unchanged request exactly once. Downstream responses and Throwables MUST propagate unchanged.

Content negotiation MUST NOT inspect request-body contents or parsed-body data, or mutate the request method, URI, headers, body, parsed-body data, or request attributes.

### Response representation ownership

The selected format is a preferred response-format category, not a declaration of the actual response representation.

Explicit application action response mapping remains governed by `docs/ssot/http-app-dispatch.md`. Existing fixed terminal responses remain governed by `docs/ssot/http-system-endpoints.md`.

Content negotiation MUST NOT override an explicitly selected application response mapping, convert downstream responses, or mutate response status, headers, Content-Type, Vary, or body.

The selected canonical Problem Details boundary owns ordinary JSON, HTML, and status-only public error presentation according to `docs/ssot/problem-details.md`.

Problem Details renderer availability and selection remain independent of HTTP negotiation middleware participation and configuration.

When both ordinary error renderers are enabled, an exact canonical response-format context preference takes precedence over bounded Accept fallback. Single-renderer and status-only selection MUST bypass context and Accept evaluation.

HTTP content negotiation MUST NOT select the Problem Details renderer directly, construct error representations, repeat error normalization, or control ordinary renderer availability.

Problem Details independently owns its applicable Accept Vary dimension. HTTP retains ownership of CORS-required Vary dimensions and canonical final-response completion.

Content negotiation MUST NOT generate Vary automatically. Response owners that produce representations based on the negotiated preference remain responsible for applicable HTTP cache variation.

### Error handling and decision observability

Canonical strict rejection MUST propagate the original `NotAcceptableException` from the middleware. When a compatible Problem Details boundary is selected, canonical error normalization MUST use the existing `HttpExceptionMapper`.

The exception MUST expose only the fixed error code `CORETSIA_HTTP_NOT_ACCEPTABLE`, reason `http-not-acceptable`, and message:

```text
CORETSIA_HTTP_NOT_ACCEPTABLE: http-not-acceptable
```

No caller-controlled diagnostic values or previous Throwable may be attached to the exception.

Only `NotAcceptableException` thrown by negotiation policy resolution establishes the canonical strict negotiation rejection decision.

Context publication MUST occur outside the policy-rejection catch scope.

Unexpected PSR-7 access failures, context writer failures, and other infrastructure failures MUST retain their original Throwable identity and classification. Failed context publication MUST NOT record a successful selection or be reclassified as canonical strict negotiation rejection.

Downstream execution MUST occur outside negotiation decision exception handling and observability scope.

An explicitly selected compatible Problem Details boundary owns adaptation of the canonical HTTP `406` descriptor and ordinary public error presentation.

For canonical strict rejection without a published response-format context preference, the ordinary response MUST retain the adapted HTTP `406` status. Its representation MUST follow Problem Details renderer availability:

- both ordinary renderers enabled: JSON without another Accept evaluation;
- JSON-only mode: JSON;
- HTML-only mode: HTML;
- both ordinary renderers disabled: status-only response.

The ordinary absent-context HTTP `406` response MUST NOT be classified as an emergency response solely because of its status or null renderer selection.

Normalization, adaptation, required metadata validation, or rendering failure remains governed by the fixed emergency JSON HTTP `500` policy in `docs/ssot/problem-details.md`, independently of ordinary renderer availability.

Without the selected compatible error boundary, the original exception MUST follow canonical fatal HTTP completion.

Decision span lifecycle, counter semantics, warning events, exact bounded outcomes, independent enablement, failure isolation, and disclosure requirements MUST follow `docs/ssot/observability.md`.

Negotiation diagnostics, observability, ErrorDescriptor instances, and normalized error responses MUST NOT expose raw Accept values, query names or values, query strings, rejected media ranges, rejected format tokens, payload fragments, hashes, lengths, or arbitrary Throwable diagnostics.

### Context and lifecycle ownership

Content negotiation policy and middleware MUST remain immutable shared services. All request-specific decisions and observations MUST remain invocation-local.

The existing Foundation-owned context storage MUST remain shared between its writer and accessor ports in both source and compiled containers.

Successful canonical Foundation reset MUST clear the selected response format together with all other UnitOfWork-local context values after eligible after-UoW lifecycle handling.

Neither service may introduce new ContextKeys, request handoff attributes, response construction, route lookup, independent exception mapping, or UnitOfWork ownership.

No `kernel.reset`, `kernel.stateful`, additional lifecycle hook, or independent reset mechanism may be introduced.

## Shared request-body admission (MUST)

### Byte-budget ownership and middleware placement

`RequestBodySizeLimitMiddleware` owns unconditional HTTP request-body size admission at priority `840` in `http.middleware.system_pre`.

The canonical shared request-body byte budget is:

| Configuration key              | Type | Default value | Allowed range |
|--------------------------------|------|---------------|---------------|
| `http.request.max_body_bytes`  | int  | `1048576`     | `1..16777216` |

The same effective byte budget MUST be supplied to `RequestBodySizeLimitMiddleware`, `JsonBodyParserMiddleware`, and `FormBodyParserMiddleware`. Parser-specific byte budgets MUST NOT be introduced.

Canonical request-body admission, method override, content negotiation, and parsing execute in the following relative order:

1. CORS admission at priority `850`, when enabled;
2. unconditional request-body size admission at priority `840`;
3. method override at priority `830`, when enabled;
4. content negotiation at priority `820`, when enabled;
5. JSON parsing at priority `810`, when enabled;
6. URL-encoded form parsing at priority `800`, when enabled.

An admitted CORS preflight MUST short-circuit before request-body size admission, method override, content negotiation, and both parsers. Rejected body-size admission MUST prevent method override, negotiation, and parser execution. Invalid method override MUST prevent negotiation and parser execution. Canonical strict negotiation rejection MUST prevent both parsers from executing.

Allowed non-preflight requests and Origin-less requests retain normal downstream processing behavior subject to the applicable method override, content negotiation, and body-parser policies.

`RequestBodySizeLimitMiddleware` MUST validate Content-Length before bounded body reading.

When present, Content-Length MUST contain exactly one non-empty decimal field value of at most 64 bytes. Multiple values, malformed values, a declared length exceeding the effective byte budget, or simultaneous Content-Length and Transfer-Encoding presence MUST throw `BodyTooLargeException::tooLarge()`.

The declared Content-Length MUST NOT be treated as proof of the actual readable body size. Accepted requests MUST undergo bounded verification of the actual PSR-7 body stream.

### Shared bounded PSR-7 body reader

`BoundedRequestBodyReader` owns bounded request-body reading and preservation for the body-size middleware and both parsers.

The reader exposes the package-internal operations `read()` and `readPreserving()`. The latter returns the preserved request and complete bounded body bytes.

The reader MUST validate the supplied byte budget before accessing the body. Invalid byte-budget configuration MUST throw `InvalidArgumentException('http-request-body-limit-invalid')`.

Reading MUST:

- consume bounded chunks of at most 8192 bytes;
- request no more than the remaining byte budget plus one byte;
- detect overflow without reading the remainder of an oversized body;
- reject unreadable streams, incompatible oversized read results, and repeated empty reads without EOF;
- throw `BodyTooLargeException::tooLarge()` for actual byte-budget violations.

For seekable streams, the reader MUST capture the original cursor, read from offset zero, and restore the original cursor before returning or propagating failure.

The original request and body-stream identity MUST remain unchanged on successful seekable-body preservation.

When cursor restoration also fails, an existing primary reading failure MUST remain authoritative. A restoration-only failure MUST use the fixed infrastructure failure contract.

For non-seekable streams, `tell()` MUST succeed and report offset `0` before any body reading.

A detectably consumed non-seekable stream reporting a non-zero cursor MUST throw `BodyTooLargeException::tooLarge()` before body reading or reconstruction.

Failure to obtain the non-seekable cursor MUST throw `RuntimeException('http-request-body-stream-invalid')` before body reading or stream reconstruction.

Successful non-seekable request-body preservation MUST reconstruct the complete byte-equivalent stream through the selected `StreamFactoryInterface` and return the immutable request produced by `withBody()`.

The immutable mutation result MUST implement `ServerRequestInterface`. An incompatible result MUST throw `RuntimeException('http-request-body-stream-invalid')` without publishing an invalid preserved-request result.

The exact `readPreserving()` result remains `array{request: ServerRequestInterface, body: string}`.

Unexpected body-stream access, cursor lookup, rewind, read, cursor restoration, stream-factory, and body reconstruction failures MUST use `RuntimeException('http-request-body-stream-invalid')` without retaining the underlying Throwable.

Caller-specific failure classification MUST remain:

- `RequestBodySizeLimitMiddleware` and `FormBodyParserMiddleware` propagate `BodyTooLargeException` for byte-budget violations and detectably consumed non-seekable streams;
- `RequestBodySizeLimitMiddleware` and `FormBodyParserMiddleware` preserve actual stream-operation and factory failures, including non-seekable cursor lookup failures, as infrastructure failures;
- `JsonBodyParserMiddleware` retains its `BadJsonException::invalid()` normalization for failures originating within its bounded reader call.

The unconditional upstream body-size admission remains authoritative for canonical HTTP `413` classification before either parser executes.

The reader MUST NOT perform Content-Type admission, Content-Length policy, body-format decoding, native SAPI stream acquisition, ContextStore access, observability, or lifecycle handling.

No shared mutable body cache, spooling service, additional DI registry, or retained request-local body state is permitted.

### JSON parser integration

`JsonBodyParserMiddleware` participates conditionally at priority `810`.

Its configuration is:

| Configuration key              | Type | Default value | Allowed range |
|--------------------------------|------|---------------|---------------|
| `http.request.json.enabled`    | bool | `true`        | actual bool   |
| `http.request.json.max_depth`  | int  | `32`          | `1..512`      |

The parser MUST validate its depth and shared byte-budget settings independently of enablement. Invalid constructor configuration MUST throw `InvalidArgumentException('http-request-json-config-invalid')`.

JSON parsing retains its existing eligible JSON media-type and UTF-8 parameter admission semantics. It MUST preserve the accepted raw request body and publish accepted JSON object or array roots through immutable PSR-7 `withParsedBody()`.

Absent Content-Type and syntactically valid unrelated media types MUST delegate without JSON body decoding.

JSON parser participation MUST remain independent of form-parser and CORS enablement.

The JSON parser retains ownership of generic Content-Type envelope failures encountered when its enabled execution precedes URL-encoded form parsing.

## URL-encoded form-parser policy (MUST)

### Configuration and participation

`FormBodyParserMiddleware` owns Content-Type admission, bounded body acquisition, and immutable publication of decoded URL-encoded form data.

It participates in `http.middleware.system_pre` at priority `800` with exact tag metadata `['toggle' => 'http.request.form.enabled']`.

The complete effective form-parser configuration contains exactly:

| Configuration key               | Type | Default value | Allowed range |
|---------------------------------|------|---------------|---------------|
| `http.request.form.enabled`     | bool | `false`       | actual bool   |
| `http.request.form.max_fields`  | int  | `1024`        | `1..4096`     |
| `http.request.form.max_depth`   | int  | `16`          | `1..32`       |

The parser MUST consume the shared `http.request.max_body_bytes` setting, whose default and bounds are defined by the shared request-body admission contract.

The HTTP package owns all form-parser defaults. Target-local application configuration MAY independently enable form parsing without changing JSON or CORS participation.

Structural configuration validation and semantic constructor validation MUST apply independently of feature enablement.

Invalid form-parser constructor limits MUST throw `InvalidArgumentException('http-request-form-config-invalid')`.

Disabled form parsing, including manually appended disabled middleware, MUST immediately delegate the unchanged request exactly once without inspecting Content-Type, reading the body, or accessing or modifying existing parsed-body data.

### Content-Type admission

The enabled form parser MUST accept only the media type:

```text
application/x-www-form-urlencoded
```

Media-type comparison MUST be ASCII case-insensitive.

When Content-Type is present, the parser MUST require exactly one string field value of at most 512 bytes and valid media-type token syntax.

A present header without values, multiple values, an empty media type, or malformed media-type syntax MUST fail closed.

Absent Content-Type and syntactically valid unrelated media types MUST delegate the unchanged request exactly once without reading the body.

Unrelated media types MUST NOT receive form-specific parameter validation.

The eligible form media type MUST accept either no parameters or exactly one case-insensitive `charset` parameter whose value is the case-insensitive token or quoted token `UTF-8`.

Only ASCII space and tab are permitted as surrounding optional whitespace in media-type and parameter parsing.

Duplicate charset parameters, unsupported charset values, unknown parameters, empty parameters, and malformed parameter syntax MUST be rejected.

Every Content-Type admission failure owned by `FormBodyParserMiddleware` MUST throw exactly `BadFormException::invalid()`.

When `JsonBodyParserMiddleware` is enabled in the canonical pipeline, generic Content-Type envelope failures it already rejects MUST retain `BadJsonException::invalid()` classification. This includes present-but-empty headers, multiple values, values exceeding 512 bytes, and malformed media-type syntax.

When JSON parsing is disabled, those generic envelope failures encountered by the enabled form parser MUST use `BadFormException::invalid()`.

Malformed, duplicate, unsupported, empty, or unknown form-specific parameters MUST use `BadFormException::invalid()` independently of JSON parser enablement.

The form parser MUST NOT modify JSON admission behavior or introduce competing body-format dispatch.

### Bounded body acquisition

For an eligible request, `FormBodyParserMiddleware` MUST use `BoundedRequestBodyReader::readPreserving()` with the selected stream factory and effective shared byte budget.

It MUST independently enforce the byte budget, including for standalone and manually appended usage.

Accepted seekable-body identity and original cursor position MUST be preserved. Accepted complete unread non-seekable bodies MUST remain available through byte-equivalent PSR-17 stream reconstruction and immutable request replacement.

Non-seekable cursor admission and failure classification MUST follow the shared request-body admission contract. A non-zero cursor retains `BodyTooLargeException`; failure of `tell()` remains `RuntimeException('http-request-body-stream-invalid')`.

Byte-budget violations MUST retain the canonical `BodyTooLargeException` classification. Stream and factory infrastructure failures MUST NOT be reclassified as form-validation failures.

### Deterministic URL-encoded decoding

`UrlEncodedFormDecoder` exclusively owns URL-encoded field decoding and nested array construction from the complete bounded body supplied by the middleware.

The decoder MUST receive the validated maximum field count and maximum nesting depth. It MUST NOT repeat middleware-owned configuration validation or access PSR-7 requests and streams.

The zero-byte body MUST produce an empty array.

For non-empty bodies, the decoder MUST:

- process literal ampersand-separated field pairs incrementally;
- count submitted pairs before insertion or deduplication;
- stop as soon as the configured field-count limit is exceeded;
- reject empty pairs, including leading, consecutive, and trailing separators;
- split each pair at its first literal `=` before percent decoding;
- treat a pair without `=` as a field with an empty string value;
- treat semicolon as ordinary field-name or field-value data;
- validate every percent escape before decoding;
- decode each field name and value exactly once, including conversion of `+` to ASCII space;
- interpret bracket notation only after field-name decoding.

The decoder MUST NOT materialize an unbounded complete pair list.

Decoded names and values MUST be valid UTF-8 and MUST NOT contain NUL bytes.

A decoded field name MUST contain between 1 and 256 bytes.

Accepted values MUST remain strings. Numeric, boolean, null, and JSON coercion are forbidden.

Dots, spaces, hyphens, and other accepted field-name characters MUST NOT undergo PHP variable-name normalization.

The supported field syntax includes:

- scalar fields, such as `name=Coretsia`;
- named nested maps, such as `user[name]=Coretsia`;
- explicit numeric indexes, such as `items[2]=http`;
- terminal anonymous append notation, such as `tags[]=php&tags[]=http`.

The configured nesting-depth limit counts bracket segments, excluding the top-level field name.

Explicit numeric bracket indexes MUST use canonical non-negative decimal notation within `0..4095`. Signed, leading-zero, negative, and out-of-range numeric bracket indexes MUST be rejected.

Top-level decoded names that PHP coerces to integer array keys MUST satisfy the same canonical non-negative decimal syntax and `0..4095` bounds. Top-level names that PHP retains as string keys MUST remain strings.

Terminal `[]` notation MUST append at the next non-negative auto-index of its specific parent array, starting at `0` when that parent has no integer keys. An append whose next index exceeds `4095` MUST be rejected.

Non-terminal anonymous append syntax and malformed bracket paths MUST be rejected.

The decoder MUST preserve accepted field insertion order and MUST reject:

- malformed encoding and invalid field names;
- duplicate scalar fields and duplicate explicit assignments, including equivalent decoded paths;
- scalar/container conflicts in either insertion order;
- ambiguous or mixed paths that would overwrite previously admitted data;
- field-count, nesting-depth, field-name-length, and numeric-index limit violations.

The decoder MUST NOT silently overwrite, discard, normalize, or truncate submitted values.

Malformed, ambiguous, duplicate, or resource-limit-exceeding decoded form input MUST throw exactly `BadFormException::invalid()`.

### Immutable parsed-body publication

The middleware MUST pass the complete bounded body and validated decoding limits to `UrlEncodedFormDecoder::decode()`.

The decoder's returned array MUST be the sole parsed-body representation published through PSR-7 `withParsedBody()`.

The middleware MUST delegate the returned immutable request exactly once.

Successful parsing MUST preserve the request method, URI, query parameters, cookies, attributes, headers, uploaded files, and raw body availability.

For an eligible form request, the admitted decoded array is authoritative parsed-body data.

Invalid form input MUST NOT publish partial parsed-body data, invoke downstream handling, or construct a local error response or ErrorDescriptor.

`BadFormException` MUST propagate unchanged to the existing canonical HTTP error boundary.

The fixed exception message is:

```text
CORETSIA_HTTP_BAD_FORM: http-bad-form
```

Downstream Throwables MUST propagate unchanged.

### Parser independence and lifecycle boundaries

JSON and URL-encoded form-parser enablement MUST remain independent of each other and of CORS enablement.

Admitted CORS preflight MUST short-circuit before both parsers. Canonical form-validation error responses produced after completed allowed non-preflight CORS admission remain eligible for the admitted CORS response headers.

Form parsing MUST NOT inspect or modify the CORS decision handoff.

`FormBodyParserMiddleware` and `UrlEncodedFormDecoder` MUST NOT call `parse_str()` or `request_parse_body()`, access `$_POST`, `$_FILES`, `$_REQUEST`, or `php://input`, or depend on `max_input_vars`, `max_input_nesting_level`, `arg_separator.input`, or `enable_post_data_reading`.

They MUST NOT modify PHP INI settings or install a process-global parser error handler.

URL-encoded form decoding remains independent of native PHP request-body parsing and consumer-specific transport implementation.

Multipart parsing and uploaded-file normalization remain unimplemented.

No parser-specific ContextStore access, context keys, spans, metrics, logs, UnitOfWork ownership, lifecycle hooks, or reset contributions are permitted.

Rejected field names, values, payload fragments, percent escapes, hashes, lengths, and decoder diagnostics MUST NOT enter policy-authored exceptions, error descriptors, public error responses, or parser-specific observability.

All request-local decoding state MUST remain invocation-local. No request, stream, parsed body, raw body, or Throwable may be retained in shared parser services.

The existing HttpKernel completion path, canonical ErrorHandler, and Kernel-owned reset discipline remain authoritative.

## HTTP-owned exception mapping (MUST)

`Coretsia\Platform\Http\Error\HttpExceptionMapper` owns package-specific, format-neutral ErrorDescriptor mappings for canonical HTTP-owned exceptions.

The mapper MUST remain the single HTTP package-owned exception-mapper contribution registered through `ReservedTags::ERROR_MAPPER` at priority `100` with exact metadata `[]`.

The existing canonical mapper MUST provide the following exact descriptor values for CORS admission, invalid method override, strict content negotiation rejection, invalid form input, and request-body size violations:

| Exception                        | Code                                    | Message                        | Severity               | HTTP hint | Extensions |
|----------------------------------|-----------------------------------------|--------------------------------|------------------------|-----------|------------|
| `CorsBlockedException`           | `CORETSIA_HTTP_CORS_BLOCKED`            | `http-cors-blocked`            | `ErrorSeverity::Error` | `403`     | `[]`       |
| `InvalidMethodOverrideException` | `CORETSIA_HTTP_METHOD_OVERRIDE_INVALID` | `http-method-override-invalid` | `ErrorSeverity::Error` | `400`     | `[]`       |
| `NotAcceptableException`         | `CORETSIA_HTTP_NOT_ACCEPTABLE`          | `http-not-acceptable`          | `ErrorSeverity::Error` | `406`     | `[]`       |
| `BadFormException`               | `CORETSIA_HTTP_BAD_FORM`                | `http-bad-form`                | `ErrorSeverity::Error` | `400`     | `[]`       |
| `BodyTooLargeException`          | `CORETSIA_HTTP_PAYLOAD_TOO_LARGE`       | `http-payload-too-large`       | `ErrorSeverity::Error` | `413`     | `[]`       |

The canonical ErrorDescriptor shape and its invariants are governed by `docs/ssot/error-descriptor.md`.

Other package-owned exception mappings retain their canonical classification.

CORS, method override, content negotiation, and form-parser exceptions MUST NOT implement `ExceptionMapperInterface`, construct ErrorDescriptor instances, or contribute independent `error.mapper` registrations.

Blocked CORS admission, invalid method override, strict content negotiation rejection, and invalid URL-encoded form input MUST propagate through the existing canonical exception-mapper discovery and ErrorHandler normalization path.

`platform/errors` remains the canonical owner of Throwable normalization and error reporting. `platform/problem-details` remains the canonical owner of HTTP error adaptation and Problem Details rendering when its compatible HTTP boundary is explicitly selected.

The package-owned mapper MUST NOT construct HTTP responses, render Problem Details, independently report errors, or introduce a production dependency on either optional runtime package.

Without a selected compatible HTTP error boundary, an uncaught HTTP-owned exception MUST propagate through the existing HttpKernel fatal completion path with original Throwable precedence.

Unexpected CORS policy, preflight construction, method override PSR-7 access or mutation, content negotiation PSR-7 access or context publication, request-body stream, and stream-factory infrastructure failures MUST NOT be mapped to blocked CORS admission, invalid method override, strict content negotiation rejection, or invalid form input merely because they occur during those operations.

Policy-authored exception messages and descriptor fields MUST NOT expose rejected origins, request-header names or values, field names or values, body fragments, hashes, lengths, request identifiers, or underlying Throwable diagnostics.

Canonical normalization and reporting MUST NOT be duplicated.

## HTTP request identity policy (MUST)

### Configuration and activation

The HTTP request identity policy is configured exclusively through the existing `http` config root:

| Config key                             | Type   | Default          | Meaning                                                                    |
|----------------------------------------|--------|------------------|----------------------------------------------------------------------------|
| `http.request_id.enabled`              | bool   | `false`          | Enables HTTP request identity preparation and response-header application. |
| `http.request_id.header_name`          | string | `'X-Request-Id'` | Header name used for upstream acceptance and response-header application.  |
| `http.request_id.accept_from_upstream` | bool   | `false`          | Permits acceptance of validated identifiers from trusted ingress.          |
| `http.request_id.max_length`           | int    | `128`            | Maximum accepted identifier byte length; inclusive range `26..128`.        |

The `http.request_id` subtree MUST be a required map containing exactly these four required keys. Additional keys, reserved `@*` directives, and invalid value types MUST be rejected through canonical config validation.

The `enabled` and `accept_from_upstream` values MUST be booleans without coercion. The `header_name` value MUST be a non-empty whitespace-free string. The `max_length` value MUST be an integer without coercion.

Structural configuration validation MUST apply regardless of whether request identity preparation is enabled.

The configured header name MUST be a non-empty ASCII HTTP header token, contain at most 128 bytes, and match the following complete-name grammar case-insensitively:

```text
\A(?:[A-Za-z0-9]+-)*request-id\z
```

Unrelated HTTP header names and correlation-id header names MUST NOT be accepted.

`http.request_id.max_length` MUST be an integer within the inclusive range `26..128`.

`RequestIdPolicy` MUST validate semantic constructor settings even when request identity preparation is disabled. Invalid semantic header-name or maximum-length configuration MUST fail during policy construction, before HTTP UnitOfWork execution, with `InvalidArgumentException` and the applicable fixed reason:

```text
http-request-id-header-invalid
http-request-id-max-length-invalid
```

`http.request_id.enabled` is the sole request identity policy activation mechanism. It MUST NOT control service registration, dependency injection, middleware participation, or reset discovery.

Request-id enablement and correlation response-header enablement are independent. Neither policy enables, disables, replaces, or generates the identity owned by the other.

### Ownership and shared dependencies

The HTTP request identity owner is:

```text
Coretsia\Platform\Http\RequestId\RequestIdPolicy
```

`RequestIdPolicy` MUST be a shared immutable policy service with no mutable request-local state.

It MUST receive mandatory `ContextWriterInterface` and `ContextAccessorInterface` constructor dependencies, in that order, through the existing Foundation-owned shared bindings. It MUST NOT construct, alias, or register another context store.

`RequestIdPolicy` is the sole authorized HTTP runtime writer of `ContextKeys::REQUEST_ID` and MUST write it exclusively through `ContextWriterInterface`.

Its read access through `ContextAccessorInterface` MUST be limited to owner-local read-back of `ContextKeys::REQUEST_ID` solely for final-response identity verification. Both context ports remain governed by `docs/ssot/context-store.md`.

The policy MUST NOT read or modify Kernel-owned `ContextKeys::CORRELATION_ID`, `ContextKeys::UOW_ID`, or `ContextKeys::UOW_TYPE`.

Production request-id generation MUST use the existing Foundation-owned `UlidGenerator::class` service through `IdGeneratorInterface`. The declarative HTTP dependency MUST explicitly select `UlidGenerator::class`.

Changes to the generic Foundation default id-generator selection MUST NOT change HTTP request-id generation format.

The policy MUST NOT introduce another generator contract, ULID implementation, entropy source, generation fallback, identity provider, or request-local registry.

### Trusted upstream acceptance

Upstream identifier acceptance is disabled by default.

Enabling `http.request_id.accept_from_upstream` requires an explicitly trusted ingress deployment boundary.

The trusted ingress boundary MUST remove arbitrary client-supplied request-id headers or replace them with owner-approved safe opaque identifiers.

Untrusted direct-client ingress MUST keep upstream acceptance disabled.

Header presence, header name, identifier syntax, and identifier format MUST NOT be interpreted as proof of upstream trust or semantic value safety.

The request-id policy MUST NOT perform per-request sender authentication, trusted-proxy detection, authorization, or authenticated identity resolution.

Accepted upstream identifiers are not guaranteed to be globally unique.

### Request identity preparation

For each HTTP invocation that reaches the pre-pipeline identity preparation boundary, `HttpKernel` MUST invoke exactly once:

```text
RequestIdPolicy::initialize()
```

The invocation MUST occur after successful Kernel UnitOfWork begin, including eligible before-UoW handling, and before entering the entire PSR-15 pipeline, including any selected outermost error boundary and response decorators.

The policy MUST be invoked regardless of `http.request_id.enabled`.

An earlier uncaught request processing failure after successful Kernel UnitOfWork begin MUST prevent both identity preparation and pipeline execution and follow the canonical fatal completion path.

When disabled, `initialize()` MUST return `null` immediately without reading request headers, accessing either context port, or generating an identifier.

When enabled and upstream acceptance is disabled, the policy MUST generate a local identifier without reading the configured request-id request header.

When upstream acceptance is enabled, the policy MUST inspect only the configured case-insensitive PSR-7 request header through `ServerRequestInterface::getHeader()`.

An upstream identifier is accepted only when the effective PSR-7 header values contain exactly one string value that satisfies both:

- byte length within the inclusive range `1..http.request_id.max_length`;
- complete-value grammar:

```text
\A[A-Za-z0-9._-]+\z
```

Validation MUST use ASCII matching without Unicode or case-insensitive matching modifiers.

The single string value MUST be extracted without assuming a specific array index.

The policy MUST NOT use `getHeaderLine()`, concatenate multiple header values, coerce non-string values, trim, normalize, decode, or change the case of the accepted identifier.

The policy validates effective PSR-7 header values. It does not claim access to original wire-level header bytes or pre-PSR-7 normalization state.

Missing, empty, multiple, comma-separated, whitespace-containing, control-character-containing, non-ASCII, non-string, oversized, or otherwise invalid header values MUST NOT be accepted.

Missing or invalid upstream input MUST select one generated replacement. It MUST NOT introduce an HTTP rejection response solely because the supplied request identifier is invalid.

A valid accepted upstream identifier MUST remain unchanged.

Generated identifiers MUST be canonical uppercase 26-character ULIDs matching:

```text
\A[0-7][0-9A-HJKMNP-TV-Z]{25}\z
```

Invalid generator output MUST fail with:

```text
http-request-id-generation-invalid
```

through `RuntimeException`.

The generator MUST NOT be invoked when a valid upstream identifier is accepted.

When request identity preparation is enabled, the canonical generator MUST be invoked exactly once if upstream acceptance is disabled or if upstream input is missing or invalid.

Generator failures, invalid generator output, and unsuccessful identity selection MUST NOT write `ContextKeys::REQUEST_ID`.

Unexpected PSR-7 header-access failures and Foundation generator or context writer failures MUST propagate unchanged through canonical HTTP fatal completion.

After successful enabled identity selection, the policy MUST write the selected identifier exactly once through its `ContextWriterInterface` dependency:

```php
$this->context->set(ContextKeys::REQUEST_ID, $requestId)
```

and return exactly that identifier.

The original PSR-7 request MUST remain unmodified.

`HttpKernel` MUST retain the returned identifier only as invocation-local evidence for final-response identity verification.

The selected identifier MUST remain available through the PSR-15 pipeline, response finalization, and eligible after-UoW lifecycle handling on conforming execution paths.

Subsequent middleware, terminal handlers, and lifecycle hooks MUST NOT modify, replace, or remove the selected identifier.

Test-only removal or replacement of `ContextKeys::REQUEST_ID` is permitted exclusively for deterministic verification of identity-integrity failures. This does not grant additional production context mutation permissions.

### Final-response identity verification

After the entire PSR-15 pipeline returns a response, `HttpKernel` MUST pass the initially selected invocation-local identifier to `HttpResponseFinalizer`.

The finalizer MUST apply the enabled correlation response-header policy before request-id response-header finalization.

When correlation response-header application is disabled or the correlation provider returns `null` or an invalid identifier, correlation finalization MUST leave the response unchanged and MUST NOT skip enabled request-id identity verification or response-header application.

The finalizer MUST obtain the current request identity through `RequestIdPolicy::current()`.

When disabled, `current()` MUST return `null` without accessing the context accessor.

When enabled, `current()` MUST read only `ContextKeys::REQUEST_ID` through `ContextAccessorInterface::get()` and apply the same identifier syntax and byte-length validation used for upstream acceptance.

Missing, non-string, empty, oversized, or otherwise invalid current identity MUST fail deterministically.

The current identifier and the initially selected invocation-local identifier MUST match exactly using strict equality.

Syntactically valid replacement values MUST NOT be accepted merely because they satisfy identifier validation.

Missing, invalid, or substituted enabled context identity, a missing invocation-local selected identity when enabled, or an inconsistent selected identity when disabled MUST fail with `RuntimeException` and the fixed reason:

```text
http-request-id-context-invalid
```

The finalizer MUST NOT repair context, regenerate identity, normalize the current identifier, or emit a substituted identifier.

When both identifiers are `null`, request-id response-header finalization is not applicable. This condition MUST NOT bypass applicable CORS response-header application and Vary merging or enabled security-header application.

When both identifiers are non-null and strictly equal, the finalizer MUST apply the validated configured header name and exact selected identifier through immutable PSR-7 `ResponseInterface::withHeader()`.

This operation MUST replace any existing value for the configured request-id response header, not append another value.

The finalizer MUST consume the response returned by preceding correlation-header finalization and MUST preserve the response status, body, and unrelated headers.

When request identity is disabled, application-owned response headers MUST NOT be added, removed, or modified by the request-id policy.

A request-id header mutation returning an object that does not implement `ResponseInterface` MUST fail with `RuntimeException` and the fixed reason:

```text
http-request-id-response-invalid
```

PSR-7 mutation failures MUST propagate unchanged.

A correlation-header finalization failure MUST prevent subsequent request-id response-header mutation, CORS finalization, and security-header application.

A request-id verification or mutation failure MUST prevent subsequent CORS finalization and security-header application.

Both independently enabled identity-header policies apply to successfully returned normal responses, request-phase short-circuit responses, post-decorator short-circuit responses, and handled-error responses returned by the selected outermost error boundary.

### Failure, reset, and disclosure boundaries

Uncaught request identity preparation, pipeline, and response-finalization failures MUST use the existing `HttpKernel` fatal completion path.

Request identity policy failures MUST NOT introduce another error normalization path, exception mapper, Problem Details renderer, rejection outcome, or fallback response.

Policy-authored exception messages MUST contain only fixed safe reason tokens. Rejected identifiers, selected identifiers, raw header contents, and dependency exception messages MUST NOT be exported through request-id diagnostics.

Identity preparation or finalization failure after successful Kernel UnitOfWork begin MUST NOT bypass the existing after-UoW phase or canonical reset responsibility.

Successful Foundation reset MUST clear `ContextKeys::REQUEST_ID` together with all other UnitOfWork-local context values.

HTTP MUST NOT directly execute reset, discover reset tags, retry reset, or invoke `ContextWriterInterface::remove()` for request identity cleanup. HTTP MUST NOT access concrete store clearing or reset operations.

`RequestIdPolicy` MUST NOT implement `MiddlewareInterface` or `ResetInterface`.

It MUST NOT participate in lifecycle hook registration or be registered under any `http.middleware.*`, `kernel.reset`, `kernel.stateful`, or effective Foundation reset discovery tag.

The selected request identifier MUST NOT be added to Kernel UnitOfWork context or result payloads.

The policy MUST NOT consume logger, meter, or tracer ports.

Request identifiers and rejected upstream values MUST NOT be added to existing HTTP completion logs, metrics, span attributes, span names, or error descriptor extensions.

## Security-header finalization (MUST)

`SecurityHeadersPolicy` owns immutable configuration-based response security-header values. `HttpResponseFinalizer` exclusively owns their application to completed pipeline responses.

`http.security_headers.enabled` defaults to `false` and MUST operate independently of correlation, request-id, HTTPS redirect, and CORS enablement.

The policy MUST expose only enabled, non-empty header values in the following fixed application order:

| Order | Response header           | Configuration key                              | Default value |
|-------|---------------------------|------------------------------------------------|---------------|
| 1     | `X-Content-Type-Options`  | `http.security_headers.x_content_type_options` | `nosniff`     |
| 2     | `X-Frame-Options`         | `http.security_headers.x_frame_options`        | `deny`        |
| 3     | `Referrer-Policy`         | `http.security_headers.referrer_policy`        | `no-referrer` |
| 4     | `Permissions-Policy`      | `http.security_headers.permissions_policy`     | empty         |
| 5     | `Content-Security-Policy` | `http.security_headers.csp`                    | empty         |

The policy MUST accept only `nosniff` for `x_content_type_options` and `deny` or `sameorigin` for `x_frame_options`. Frame-option response values MUST be emitted as `DENY` or `SAMEORIGIN`.

Supported `referrer_policy` values are:

- `no-referrer`;
- `no-referrer-when-downgrade`;
- `origin`;
- `origin-when-cross-origin`;
- `same-origin`;
- `strict-origin`;
- `strict-origin-when-cross-origin`;
- `unsafe-url`.

Non-empty `permissions_policy` and `csp` values MUST contain at most 4096 bytes, use printable ASCII only, and contain no leading or trailing whitespace.

Invalid policy configuration MUST fail through fixed safe diagnostic tokens without disclosing configured values.

A disabled policy MUST expose an empty header map.

Security-header application MUST execute after successful correlation and request-id finalization and applicable CORS response-header application and Vary merging.

Identity-header verification or mutation failure, CORS header-removal or application failure, and Vary mutation failure MUST prevent all subsequent security-header mutations.

Each configured non-empty security header MUST be applied through exactly one immutable PSR-7 `withHeader()` operation, consuming the response returned by the preceding successful mutation.

Each mutation result MUST implement `ResponseInterface`. A non-response result MUST fail with `RuntimeException` and the fixed reason `http-security-header-response-invalid`.

Mutation failures MUST propagate unchanged through canonical HTTP fatal completion and MUST prevent subsequent header applications.

Configured non-empty values MUST replace existing matching response-header values case-insensitively. Empty optional settings MUST NOT remove or modify existing application-provided headers.

Security-header application MUST preserve the response status, body, and unrelated headers.

The canonical mutation order MUST NOT be interpreted as a guarantee of PSR-7 serialized header iteration or transport wire order.

Enabled security-header application MUST cover every successfully returned pipeline response, including normal responses, request-phase and post-decorator short-circuits, HTTPS redirects, returned maintenance responses, admitted CORS preflight responses, mapped CORS and form-validation errors, other mapped Problem Details responses, and emergency responses returned by the pipeline.

An uncaught pipeline Throwable MUST NOT cause the finalizer to synthesize a response.

Security-header policies and their application MUST NOT introduce HSTS, CSP nonce generation, request-dependent values, middleware participation, additional observability, ContextStore mutation, or reset responsibility.

## HttpKernel lifecycle and final-response completion (MUST)

`HttpKernel` is the sole HTTP request lifecycle and final-response coordinator. It consumes the existing `KernelRuntimeInterface::beginUnitOfWork('http')` and matching `afterUnitOfWork()` hooks with the exact returned handle. Kernel owns hook execution, context lifetime, and reset discipline; HTTP MUST NOT reimplement them.

After a successful UnitOfWork begin, the canonical completion sequence when request preparation, pipeline execution, and response finalization succeed is:

```text
KernelRuntimeInterface::beginUnitOfWork('http')
  -> optional request-local Stopwatch start and http.request span start
  -> RequestIdPolicy::initialize() and invocation-local identity selection
  -> enabled CORS: create invocation-local CorsRequestState and attach the reserved request attribute
  -> complete PSR-15 Pipeline::handle() (including any selected error boundary)
  -> HttpResponseFinalizer::finalize() with the selected request identifier and invocation-local CORS state
  -> derive final status and outcome
  -> optional Stopwatch stop
  -> HttpRequestMetricsRecorder::record()
  -> HttpAccessLogWriter::write()
  -> HttpRequestSpanRecorder::finish()
  -> KernelRuntimeInterface::afterUnitOfWork() and Kernel-owned reset
  -> return final ResponseInterface or rethrow primary Throwable
```

A response returned by the selected outermost error boundary is a completed pipeline response and MUST pass through the same `HttpResponseFinalizer` and request-level observability sequence as any normally returned or short-circuit response.

This requirement applies equally to ordinary JSON responses, ordinary HTML responses, ordinary status-only responses, and fixed emergency responses.

The absence of a public response body or representation Content-Type MUST NOT bypass applicable identity-header, CORS, Vary, security-header, HTTP request completion, or Kernel lifecycle processing.

Responses returned by successful application action dispatch or ordinary global and route-specific middleware short-circuits remain ordinary completed global Pipeline responses.

The invocation-local application Pipeline MUST NOT perform independent HTTP response finalization, request-level completion observability, UnitOfWork begin or completion, or reset execution.

HttpApp-owned action observations remain independent of Routing match observations, terminal system-endpoint decisions, and finalized HTTP request completion. They MUST NOT establish or replace the final HTTP status or request outcome.

CORS admission decisions are observed independently by `CorsMiddleware` according to `docs/ssot/observability.md`. Their operation, outcome, counters, and warning events MUST NOT establish the finalized HTTP status or UnitOfWork outcome, duplicate request-level completion observations, or introduce another lifecycle boundary.

Method override decisions are observed independently by `MethodOverrideMiddleware` according to `docs/ssot/observability.md`. Their completed outcomes, counters, and warning events MUST NOT establish the final HTTP status or UnitOfWork outcome, duplicate request-level completion observations, or introduce another lifecycle boundary.

Content negotiation decisions are observed independently by `ContentNegotiationMiddleware` according to `docs/ssot/observability.md`. Preferred response-format selection and canonical strict rejection MUST NOT establish the actual response representation, final HTTP status, or UnitOfWork outcome.

The selected format MUST NOT be added to canonical HTTP request-level metric labels, span attributes, or access-log fields. Negotiation MUST NOT alter original transport method classification, duplicate request-level completion observations, or introduce another lifecycle boundary.

Problem Details render observations remain independently owned by `platform/problem-details` according to `docs/ssot/observability.md`. Successfully constructed ordinary JSON or HTML error-render outcomes MUST NOT replace finalized HTTP request outcomes or negotiation decision outcomes.

Ordinary status-only responses remain subject to canonical HTTP request completion observations despite producing no error-render counter increment.

Ordinary terminal system-endpoint decisions are observed by `FallbackRouter` through the canonical meter port. `DebugRouter` separately observes completed eligible debug decisions through `http.debug_total` and the fixed blocked warning `http.debug.blocked`, with independent metric and logging enablement and failure isolation. Both policies are governed by `docs/ssot/http-system-endpoints.md` and `docs/ssot/observability.md`. These decisions MUST NOT establish the final HTTP status or request outcome, replace request-level observability, or introduce another lifecycle boundary. Debug decisions MUST NOT be duplicated through `http.system_endpoint_total`.

The finalizer owns independently enabled application of the Kernel-owned correlation response header, the HTTP-owned request-id response header, CORS response headers and Vary, and configured security headers through immutable PSR-7 response mutations.

The exact finalization sequence is:

1. correlation response-header application;
2. request-id identity verification and response-header application;
3. CORS-owned response-header removal, applicable admitted header application, and Vary merging;
4. configured security-header application.

Each stage MUST consume the response returned by the preceding successful stage.

CORS finalization MUST consume the invocation-local state supplied by `HttpKernel` without independently evaluating request admission or inferring admission from an HTTP status.

Final HTTP status derivation and request-level observability MUST occur only after every applicable finalization stage succeeds.

Identity-header failure MUST prevent subsequent CORS and security-header mutations. CORS header-removal, grant-header application, or Vary mutation failure MUST prevent subsequent security-header mutations.

An uncaught CORS finalization Throwable MUST follow the existing HttpKernel fatal completion path outside the selected PSR-15 error boundary. The finalizer MUST NOT return the intermediate response, retry admission or finalization, or construct another error response.

Only the status of the successfully finalized response determines the HTTP result: statuses below `400` are `success`; finalized `400..599` responses are `handled_error`. An uncaught request identity preparation, invocation-local CORS state preparation, pipeline, or response-finalization Throwable is `fatal_error`, with observability status fixed to `unknown`. A merely intermediate pipeline response MUST NOT be reported as final if response finalization fails.

`HttpKernel` MUST derive one bounded method classification from the original transport request before pipeline execution and retain it for all enabled request-level recorders, together with the final status, outcome, and non-negative duration. Immutable method replacement within the pipeline MUST NOT change this classification. Metrics and access logging MUST consume these final values, not an intermediate response, raw request data, or a middleware-local outcome. Recording failures MUST be isolated so that they do not replace the final response or primary Throwable. `afterUnitOfWork()` MUST still be attempted once after every successful begin, following request-level completion and before Kernel-owned reset.

If request identity preparation or invocation-local CORS state preparation fails after successful UnitOfWork begin, the PSR-15 pipeline and response finalization MUST NOT execute.

If the pipeline fails without returning a response, response-header finalization MUST NOT execute.

A successful pipeline return does not guarantee a successfully completed HTTP invocation. An uncaught finalization failure MUST prevent returning an intermediate response.

A subsequent Kernel completion or reset failure MUST prevent returning a finalized response when that failure is authoritative under canonical failure precedence.

HTTP completion observations recorded before Kernel completion MUST NOT be retroactively reclassified or emitted again because reset fails. Kernel completion and reset failure precedence remain governed by `docs/ssot/uow-outcome-policy.md`.

A failed reset attempt MUST NOT be treated as proof of successful context cleanup.

## Dedicated HTTP completion services (MUST)

The four HTTP-owned services are distinct, stateless DI services and MUST NOT be registered in any of the nine HTTP middleware slots:

- `HttpResponseFinalizer` owns independently enabled correlation, request-id, CORS, and security-header response finalization. It consumes the existing `CorrelationIdProviderInterface`, mandatory shared `RequestIdPolicy`, and mandatory shared `SecurityHeadersPolicy` constructor dependencies, together with the invocation-local selected request identifier and `CorsRequestState` supplied by `HttpKernel` during finalization. It MUST verify exact request identity, consume the recorded CORS decision without policy re-evaluation, and apply immutable response mutations in the exact order: correlation header, request-id header, CORS-owned header removal and applicable admitted header application, Vary merging, and security headers.
- `HttpRequestMetricsRecorder` owns final-response request metrics through `MeterPortInterface`, using only approved bounded labels.
- `HttpAccessLogWriter` owns at most one safe access-log operation through the existing PSR-3 `LoggerInterface`, without exporting raw request values.
- `HttpRequestSpanRecorder` owns the request-local `http.request` span start and finish through `TracerPortInterface` and `SpanInterface`.

`RequestIdPolicy` is a separate HTTP request identity preparation and owner-local verification policy dependency. It is not a fifth completion-observability service or an additional completion stage.

`SecurityHeadersPolicy` is a separate immutable configuration dependency of `HttpResponseFinalizer`, not a completion service, middleware registration, observer, or additional completion stage.

`CorsPolicy` is a separate immutable configuration dependency shared by `HttpKernel` and `CorsMiddleware`. It is not a completion service or an additional response-finalization owner.

`CorsRequestState` is an invocation-local decision handoff supplied to the existing finalizer, not a DI service, completion service, observer, middleware registration, or reset contribution.

These services MUST NOT become PSR-15 response decorators, create a parallel post-response observer chain, or retain request-local response/span/timer state in shared services. Inbound `TraceContextMiddleware` remains a separate PSR-15 concern and does not create a second tracing lifecycle.

## Short-circuit and Throwable semantics (MUST)

- A request-phase middleware MAY return a `ResponseInterface` without invoking its next handler. All post decorators already entered outside that middleware MUST still decorate that ordinary returned response in canonical unwind order.
- Maintenance, trusted-host, HTTPS redirect, and other preceding middleware MAY return or fail before CORS admission executes. When CORS is enabled, such paths MUST leave the invocation-local admission state undecided and MUST NOT establish CORS grants. When CORS is disabled, no invocation-local CORS state is created.
- An admitted CORS preflight MUST return without invoking downstream request middleware or terminal handling. Already entered outer response decorators retain ordinary response-unwind behavior and MUST preserve bodyless `204` semantics unless replacing the response status.
- Completed allowed non-preflight CORS admission MUST survive downstream Throwable propagation and canonical conversion by the selected outermost error boundary. The existing finalizer MUST consume that same invocation-local decision.
- When CORS is enabled, blocked or undecided admission MUST NOT grant owned Access-Control response headers. A successfully constructed allowed preflight decision MUST NOT grant preflight headers on a final response whose status is not `204`. Disabled CORS MUST NOT cause the finalizer to remove or apply owned Access-Control response headers or mutate Vary. Independently owned Vary dimensions already present on the returned pipeline response MUST remain unaffected by disabled CORS.
- Response-finalization failures, including CORS failures, occur outside the selected pipeline error boundary and MUST preserve the existing HttpKernel fatal completion path.
- Successful application route matching MUST delegate through the remaining global middleware rather than short-circuiting with the action response from the app slot.
- Selected route-specific middleware MAY return an ordinary short-circuit response before action terminal entry. The action and subsequent middleware MUST NOT execute. Already entered global and route-specific decorators retain their ordinary response-unwind behavior.
- A matched application route that reaches its admitted action terminal returns through the existing global Pipeline. A validated reserved-path handoff delegates to the existing HTTP-owned fallback terminal.
- Guarded continuation failures MUST prevent further downstream execution without introducing another error-normalization or rendering path.
- A post decorator MAY itself short-circuit. Only post decorators already entered outside that point may decorate the returned response; middleware not entered MUST NOT execute.
- A downstream `Throwable` MUST propagate unchanged through the ordinary PSR-15 chain. Post decorators MUST NOT be assumed to receive a `ResponseInterface` when their downstream handler throws.
- When an explicitly selected outermost Problem Details boundary captures a downstream Throwable, its resulting response is produced outside the ordinary post-decorator unwind. It MUST still pass through `HttpKernel` final-response completion.
- If the boundary cannot produce a response and propagates a `Throwable`, `HttpKernel` MUST retain the primary Throwable and preserve Kernel completion precedence. HTTP middleware composition MUST NOT add another exception normalization or rendering path.

## Security and state invariants (MUST)

Final-response metrics, access logs, and span attributes MUST use safe, bounded canonical fields. Raw paths, query strings, headers, cookies, credentials, request or response bodies, arbitrary context, and exception messages MUST NOT be added merely because a middleware or response was observed.

`Pipeline`, `HttpMiddlewareStackBuilder`, `RequestIdPolicy`, `SecurityHeadersPolicy`, `HttpsRedirectPolicy`, `HttpsRedirectMiddleware`, `MaintenanceMiddleware`, `MaintenanceStateStore`, `CorsPolicy`, `CorsMiddleware`, `RequestBodySizeLimitMiddleware`, `MethodOverridePolicy`, `MethodOverrideMiddleware`, `SingleQueryParameterReader`, `ContentNegotiationPolicy`, `ContentNegotiationMiddleware`, `JsonBodyParserMiddleware`, `FormBodyParserMiddleware`, `BoundedRequestBodyReader`, `UrlEncodedFormDecoder`, the four completion services, and `HttpKernel` MUST NOT retain mutable per-request state or install additional reset handlers. Source and compiled execution MUST preserve response identity, ordinary short-circuit decoration, and original Throwable precedence under the same effective configuration.

`CorsRequestState` MUST remain exclusively invocation-local. The shared services MUST NOT retain its identity or decision after the owning invocation, register it for reset, or use ContextStore as an alternative admission handoff.

Middleware execution remains a trusted application-code boundary.

Admission controls whose decisions depend on original transport inputs MUST execute against those inputs before applicable rewriting.

CORS admission and preflight classification MUST use the original transport request method. Preceding middleware and response decorators MUST preserve that method until CORS admission completes.

Method or URI rewriting MUST occur before the canonical matching contribution. Admission controls that consume effective routing inputs MUST execute after the applicable rewriting. Admission controls that consume original transport inputs MUST execute before rewriting, and their decisions MUST remain valid through subsequent request adaptations.

Canonical method override MUST enforce the target-method preservation checks defined by the Method override policy in this document without repeating completed admission operations.

Subsequent method rewriting MUST NOT bypass, replace, or retroactively change a completed CORS admission decision or its preflight classification.

Pre-match rewriting MUST NOT bypass maintenance, trusted-host, HTTPS, CORS, security, or request-context policies.

Protected response caches MUST NOT return protected content before applicable authorization has admitted the request. Route-specific authorization cannot protect an earlier global middleware short-circuit.

The canonical routing handoff and protected routing inputs MUST be preserved throughout all subsequent guarded delegations. Application middleware MUST NOT overwrite or remove the framework-owned routing handoff or retain downstream continuation handlers beyond their owning invocation.

Guarded continuation enforcement MUST NOT introduce request-global storage, an additional reset contribution, or a second action invocation guard.

Maintenance runtime state MUST remain filesystem-backed and application-root-local. Maintenance services MUST NOT read or write ContextKeys or ContextStore, introduce request-local attributes, or reset runtime maintenance state at UnitOfWork completion. Maintenance-decision diagnostics MUST NOT expose raw runtime state contents or filesystem details; only the bounded fields defined by `docs/ssot/observability.md` are permitted.

## Enforcement rails

Integration verification MUST cover deterministic per-slot ordering and deduplication, cross-slot failures, exact metadata and toggles, selected/unselected priority-`1000` boundary placement, returned short-circuit response unwind, exception conversion as a separate path, final-response completion and outcome classification, and source/compiled container parity.

Consumer classic SAPI integration verification MUST cover Web/API delegation to the shared front controller, readiness-before-request-construction ordering, the host-owned `http.classic` restriction, explicit factory selection and external binding failure, fixed pre-runtime emergency responses, canonical HttpKernel invocation and response emission at most once, preservation of returned canonical runtime error responses, HEAD body suppression, and unchanged UnitOfWork/reset ownership.

Request-body verification MUST establish that the complete unread `php://input` stream is transferred to the PSR-7 request without buffering or parsing, and that stream and factory infrastructure failures retain their infrastructure classification.

Native transport readiness verification MUST cover the exact effective `enable_post_data_reading` disabled-value normalization and fail-closed handling of unavailable, enabled, and unsupported values.

Installed-consumer end-to-end verification MUST exercise a real classic SAPI HTTP server with native post-data reading enabled and establish the canonical HTTP `503` transport-readiness response for both Web and API entrypoints, before canonical HttpKernel execution.

Factory and stream-construction failure verification MUST distinguish the canonical consumer HTTP `500` infrastructure response from HTTP `503` native transport readiness failure.

Installed-consumer end-to-end verification MUST also exercise the shipped Web target's URL-encoded form-parser activation through the canonical HTTP middleware pipeline, including accepted nested form fields, raw body preservation, canonical HTTP `400` form-validation errors, canonical HTTP `413` body-size violations, and independent target-local configuration.

Representative host-boundary verification is provided by `tools/tests/Contract/SkeletonHttpEntrypointsContractTest.php`, `tools/tests/Integration/SkeletonHttpEntrypointReadinessTest.php`, and `tools/tests/Integration/SkeletonHttpTransportE2ETest.php`. Direct SapiTransport body-stream and response-stream contract verification remains independently required.

Application dispatch composition verification MUST cover:

- exact matching and final dispatch role identities, slot declarations, priorities, empty metadata, and rejection of manual substitutes;
- paired role participation and consistency with the effective target ModulePlan;
- required outermost Problem Details participation when HttpApp is enabled and optional participation otherwise;
- exact resolved canonical application matching and dispatch role class identities, and, when HttpApp is enabled, exact resolved canonical error-boundary class identity, including rejection of alternate service ids and incompatible role bindings without duplicate service resolution;
- final action dispatch placement after ordinary tagged and manually appended route middleware while preserving canonical discovery order and ordinary deduplication;
- successful matched dispatch through downstream global middleware, ordered invocation-local route-specific execution, ordinary middleware short-circuits, and reserved-path delegation;
- source and compiled global Pipeline continuation-policy parity and unchanged ordinary execution without HttpApp;
- exact public Pipeline constructor and ordered service-resolution API admission;
- repeated and expired continuation rejection, including validation or downstream failure after entry consumption;
- exact protected request-attribute presence and value identity preservation;
- routing-input protection activated by the presence of a protected attribute, exact method, encoded-path, and host preservation, and rejection before downstream execution;
- invocation-local continuation expiration and release of downstream references and captured values;
- at-most-once application action terminal entry without changes to canonical HttpKernel completion or Kernel-owned reset responsibility.

Terminal integration verification MUST cover canonical system-endpoint dispatch, guarded development diagnostics and canonical forbidden error flow, unmatched empty-body `404` responses, earlier middleware precedence, exact maintenance liveness bypass without a debug bypass, mandatory shared endpoint service wiring, source/compiled container parity, effective clock and PSR-17 factory bindings, original Throwable propagation, and independent system-endpoint and debug-decision observability according to `docs/ssot/http-system-endpoints.md`.

Tests MUST distinguish an intermediate middleware result from the completed `HttpKernel` result and MUST NOT treat optional observability failures as permission to change responses or primary Throwables.

Response hardening verification MUST cover independent feature enablement, mandatory shared policy injection, deterministic immutable header mutation, case-insensitive replacement, preservation of unrelated response data, policy validation, all successfully returned pipeline response paths, and canonical fatal completion on mutation failure.

CORS verification MUST cover exact configuration defaults and semantic limits, source/compiled shared-policy identity, canonical registration and toggle metadata, original-method admission, exact preflight and non-preflight decisions, disabled manual participation, and invocation-local handoff isolation.

CORS response verification MUST exercise the production `HttpResponseFinalizer` and establish deterministic immutable mutation ordering, canonical owned-header removal and replacement, exact admitted grant headers, shared Foundation Vary merging, preservation of representation-dependent Accept Vary dimensions, higher-priority short-circuit precedence, canonical ordinary JSON, HTML and status-only handled-error responses after completed admission, and fatal completion on response-finalization failure.

CORS observability verification MUST establish exact bounded span, metric, and warning arguments, independent enablement, noop compatibility, isolated sink failures, completed-decision measurement boundaries, and independence from finalized HTTP request observations.

Shared request-body verification MUST cover exact byte-budget boundaries, bounded chunk reading, seekable cursor restoration, non-seekable cursor admission, byte-equivalent stream reconstruction, caller-specific failure classification, and raw body preservation.

URL-encoded form-parser verification MUST cover independent JSON and form participation, default-disabled and manually appended disabled behavior, Content-Type envelope and form-specific parameter classification, immutable parsed-body publication, deterministic nested decoding, duplicate and ambiguous field rejection, exact resource limits, canonical HTTP `400` normalization, existing HTTP `413` classification, and infrastructure failure preservation.

Method override verification MUST cover exact configuration defaults and structural and semantic validation, bounded query interpretation, original-method eligibility, independent source enablement, deterministic conflict rejection, immutable method replacement, and disabled tagged and manual participation.

Method override composition verification MUST establish canonical slot and priority ordering, mandatory shared policy identity, source/compiled container parity, semantic validation of selected middleware dependencies before HTTP UnitOfWork execution, preservation of earlier admission decisions, and actual application matching using the effective method.

Method override error-flow verification MUST exercise the existing HTTP-owned mapper and selected canonical Problem Details boundary, establish exact normalized HTTP `400` descriptors and responses, preserve original Throwable propagation without that boundary, and verify unchanged HTTP completion and Kernel-owned reset behavior.

Method override observability verification MUST establish exact bounded span, metric, and warning arguments, independent enablement, noop-safe bindings, isolated observability failures, original transport method classification, and complete rejected-data disclosure protection.

Content negotiation policy verification MUST cover exact configuration defaults and structural and semantic validation, shared bounded query interpretation, query precedence, disabled source participation, absent and present Accept distinctions, delegation to the shared Foundation Accept evaluator, canonical HTTP candidate definitions, media-range and parameter grammar, exact resource limits, integer quality evaluation, specificity, zero-quality exclusion, duplicate-range minimum quality, configured-order tie-breaks, lenient fallback, and canonical strict rejection.

Content negotiation composition verification MUST establish canonical slot and priority ordering, source/compiled container parity, mandatory shared policy and context writer identity, semantic validation of selected middleware dependencies before HTTP UnitOfWork execution, disabled tagged and manual participation, same-slot deduplication, preservation of earlier admission and method override decisions, and precedence over subsequent request-body parsing.

Content negotiation context verification MUST establish exactly one authorized format publication, independence from HTTP context enrichment, selected format visibility through actual application routing and action dispatch, unchanged request and downstream response identity at the negotiation boundary, preservation of explicit application response mapping and terminal response behavior, and unchanged Kernel-owned reset and repeated-request isolation.

Content negotiation error-flow verification MUST exercise the existing HTTP-owned mapper and selected canonical Problem Details boundary, establish exact normalized HTTP `406` descriptors independently of renderer availability, verify absent-context ordinary JSON, HTML and status-only responses across all four renderer enablement combinations, and distinguish ordinary rejection responses from fixed emergency JSON fallback.

Verification MUST establish absence of repeated Accept evaluation, preservation of completed allowed CORS admission, applicable Accept and CORS Vary merging, original Throwable propagation without the selected boundary, infrastructure failure classification, and unchanged canonical HTTP request completion and Kernel-owned reset behavior.

Content negotiation observability verification MUST establish exact bounded span, metric, and warning arguments, successful context publication as the selected-counter boundary, independent enablement, noop-safe bindings, isolated observability failures, unchanged request-level completion observations, and complete rejected-data disclosure protection.

Canonical CORS and form error-flow verification MUST exercise source and compiled containers with the existing Errors and Problem Details runtime composition, establish exact package-owned mapper discovery and ErrorDescriptor values, preserve original Throwable precedence without the selected error boundary, and verify canonical HTTP completion and Kernel-owned reset isolation.

HTTPS redirect verification MUST cover exact registration and conditional participation, same-slot deduplication, actual trusted-proxy handoff, malformed metadata fallback, independence from context enrichment, explicit authority validation, method and status restrictions, encoded Location preservation and rejection, downstream invocation counts, and bounded independently isolated redirect-decision observations.

Maintenance verification MUST cover exact registration and metadata, conditional participation, disabled manual participation, same-slot deduplication, application-root-local state resolution, shared declarative dependencies, source/compiled container parity, strict message validation, safe filesystem operations, repeated runtime mutations without rebuilding services, and application-root isolation.

Maintenance HTTP integration verification MUST cover deterministic response construction, configured and message-specific retry delays, HEAD behavior, invalid-message fallback, unavailable-state fail-closed behavior, exact liveness delegation, precedence over downstream request middleware, applicable post-decorator traversal, independent maintenance-decision observability, canonical security-header finalization, original Throwable precedence, and unchanged Kernel reset discipline.

Maintenance CLI integration verification MUST cover canonical command discovery and execution, independent HTTP factory readiness, rejection of target overrides, safe structured output, runtime activation shared across participating HTTP targets, and unchanged Kernel fingerprint and generated artifacts.

Sequential HTTP UnitOfWork regression MUST exercise an independent sequence of 1000 deterministic sequential invocations for each request-id policy configuration:

- `http.request_id.enabled=false`;
- `http.request_id.enabled=true`.

Each sequence MUST execute in one PHP process through one shared `HttpKernel`, concrete `KernelRuntime`, `Pipeline`, mandatory shared `RequestIdPolicy`, `ContextStore`, and Foundation `ResetOrchestrator`, without rebuilding those runtime instances between invocations.

Verification MUST use the existing `RequestContextMiddleware`, deterministic test-only request identifier generation, and canonical Foundation reset discovery for registered test-only `ResetInterface` services.

It MUST NOT introduce another UnitOfWork lifecycle, context store, reset executor, or HTTP-specific reset wrapper.

Each independent sequence MUST cover exactly:

- 250 completed HTTP `200` responses (`success`);
- 250 completed HTTP `503` responses (`handled_error`);
- 250 uncaught pipeline Throwables (`fatal_error`);
- 250 response-finalization Throwables caused by correlation-header mutation failure (`fatal_error`).

Each outcome MUST be verified through the canonical Kernel after-UoW phase rather than inferred solely from HTTP status.

Both sequences MUST enable correlation response-header finalization and verify exactly 750 correlation-header mutation attempts per sequence.

Request-id response-header mutation MUST be attempted exactly 500 times in the enabled request-id sequence and zero times in the disabled request-id sequence.

Request-id response-header mutation MUST NOT occur after pipeline failure or correlation-header finalization failure.

An exceptional HTTP invocation MUST NOT prevent the next sequential invocation from executing its expected lifecycle when canonical reset succeeds.

During request processing, Kernel-owned UnitOfWork identity and validated request-local HTTP context enrichment MUST reflect the current invocation.

When request identity is enabled, the regression MUST verify:

- the current invocation identifier is present in `ContextKeys::REQUEST_ID` before middleware context enrichment;
- eligible after-UoW hooks observe the selected identifier before reset;
- successfully finalized responses contain the exact selected request identifier;
- subsequent invocations do not inherit a previous request identifier.

When request identity is disabled, `ContextKeys::REQUEST_ID` MUST remain absent throughout conforming execution paths, including before middleware enrichment and during eligible after-UoW hooks. Request-id response-header mutation and identifier generation MUST NOT occur.

After each successful canonical reset in either configuration, every canonical `ContextKeys` entry, including `ContextKeys::REQUEST_ID`, MUST be absent and each registered resettable test service MUST have its request-local state cleared.

Before subsequent HTTP enrichment, optional HTTP context enrichment keys from the preceding request MUST remain absent. Kernel-owned base keys and enabled HTTP request identity for the new UnitOfWork are established independently.

Identifier and header verification MUST use strict boolean predicates with fixed safe assertion messages. Actual request identifiers, raw header values, and complete context snapshots MUST NOT appear in assertion diagnostics.

For each UnitOfWork crossing the Kernel reset-responsibility boundary, verification MUST establish exactly one canonical reset attempt. A reset attempt MUST NOT be treated as successful cleanup when reset execution fails. Reset-responsibility boundaries, lifecycle failure precedence, effective reset discovery, and reset ordering remain Kernel/Foundation-owned. The regression establishes isolation only for examined canonical context keys and registered resettable-service state; it does not establish process-wide memory-leak freedom, cleanup of unregistered mutable state, or transport-adapter and Worker integration readiness.

Existing middleware ordering, outermost error-boundary placement, completed-response observability, Throwable precedence, and HTTP completion contracts MUST remain unchanged.

## Non-goals

This SSoT does not introduce or redefine:

- reserved tags, priority registries, config roots, or `http.middleware.auto.*` flags;
- concrete application route matching algorithms, application endpoints, route admission, action resolution and invocation policy, general application endpoint authorization, or implementation of consumer-specific transport adapters; the Skeleton classic SAPI integration is documented here as an ownership and execution-order contract, but SAPI request construction and native response emission remain consumer-owned;
- debugging middleware, debug-specific slots, priorities, or an alternative terminal dispatcher;
- a second DI container, middleware resolver, observer pipeline, lifecycle hook registry, or reset implementation;
- a replacement canonical error handler, `ErrorDescriptor` model, Problem Details renderer, or diagnostic redaction boundary;
- metrics aggregation, logging backend, tracing exporter, span-parent linkage contract, or mutable request cache;
- optional middleware implementations or automatic activation based on installed packages;
- system endpoint implementation through maintenance middleware, target-specific maintenance activation, distributed maintenance-state synchronization, or crash-transactional filesystem updates.

## Cross-references

- [SSoT Index](./INDEX.md)
- [HTTP Middleware Catalog SSoT](./http-middleware-catalog.md)
- [HTTP Application Dispatch SSoT](./http-app-dispatch.md)
- [Routing and HttpApp Contracts SSoT](./routing-and-http-app-contracts.md)
- [ADR-0043: Platform HTTP App router middleware and action invoker](../adr/ADR-0043-platform-http-app-router-middleware-action-invoker.md)
- [HTTP System Endpoints SSoT](./http-system-endpoints.md)
- [Tag Registry](./tags.md)
- [DI Tags and Middleware Ordering SSoT](./di-tags-and-middleware-ordering.md)
- [Runtime Container Definitions (SSoT)](./runtime-container-definitions.md)
- [Runtime Drivers SSoT](./runtime-drivers.md)
- [Errors Boundary SSoT](./errors-boundary.md)
- [Error Descriptor SSoT](./error-descriptor.md)
- [Artifacts and Fingerprint Behavior SSoT](./artifacts-and-fingerprint.md)
- [Config and env SSoT](./config-and-env.md)
- [UoW and Reset Contracts SSoT](./uow-and-reset-contracts.md)
- [Context Keys SSoT](./context-keys.md)
- [Context Store SSoT](./context-store.md)
- [Time, IDs, and Duration SSoT](./time-ids-and-duration.md)
- [Context Lifecycle SSoT](./context-lifecycle.md)
- [Reset Tags SSoT](./reset-tags.md)
- [Stateful Services SSoT](./stateful-services.md)
- [UnitOfWork Outcome Policy SSoT](./uow-outcome-policy.md)
- [Observability Naming, Metrics Catalog, and Labels Allowlist](./observability.md)
- [Problem Details SSoT](./problem-details.md)
- [Compile-time package dependencies](../architecture/DEPENDENCIES.md)
