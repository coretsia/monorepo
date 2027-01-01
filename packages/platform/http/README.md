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

# coretsia/platform-http

`platform/http` is the Kernel-integrated PSR-7/15 HTTP request runtime for Coretsia Framework. It provides a deterministic PSR-15 middleware pipeline, explicit PSR-17 response, stream, server-request, and URI factory selection and readiness contracts, canonical terminal system-endpoint dispatch with safe unmatched responses, HTTP-owned request policies, and final-response completion through the existing Kernel UnitOfWork and Foundation ports.

Scope: explicit target-local HTTP module participation, factory readiness, and conditional Routing artifact readiness, declarative HTTP DI bindings, nine reserved middleware slots, tagged discovery and manual middleware append lists, public PSR-15 Pipeline composition, canonical optional application matching and final dispatch roles, guarded continuation and routing-input protection, conditional request safety, optional HTTP request identity preparation, PSR-15 response decoration, request-local inbound W3C trace context, HTTP error descriptors, independently enabled correlation, request-id, CORS, and security-header response finalization, application-root-local maintenance mode and maintenance CLI commands, optional policy-based HTTPS redirects, deterministic CORS admission and preflight handling, shared bounded request-body admission, deterministic method override, preferred response-format negotiation and authorized context publication, independent JSON and URL-encoded form parsing, bounded maintenance-decision, redirect-decision, CORS-decision, method override decision, content negotiation decision, system-endpoint-decision, debug-decision, and final-request observability, consumption of Foundation-owned system-route declarations and concrete reserved-path matching, deterministic terminal system-endpoint responses, and guarded development-only diagnostics.

Out of scope: SAPI request creation and response emission, a packaged front controller, general application routing, application route admission and authorization, application/distribution Composer installation and DI provider registration, optional backend implementations, exception normalization and HTTP error rendering, Kernel driver-matrix policy, additional reset orchestration, and future HTTP features.

This README is a consumer-oriented package summary. The normative wiring, lifecycle, and dependency contracts remain in the linked SSoT and ADR documents.

## Package identity

- Path: `packages/platform/http`
- Package id: `platform/http`
- Composer name: `coretsia/platform-http`
- Module id: `platform.http`
- Namespace: `Coretsia\Platform\Http\*` (PSR-4: `src/`)
- Kind: runtime
- Config root: `http`
- Module class: `Coretsia\Platform\Http\Module\HttpModule`
- Declarative HTTP runtime provider: `Coretsia\Platform\Http\Provider\HttpServiceProvider`
- Installed-project Console contribution provider: `Coretsia\Platform\Http\Provider\HttpConsoleServiceProvider`

Monorepo versioning is repo-wide only via git tags `vMAJOR.MINOR.PATCH`.

Per-package independent versions MUST NOT be used.

Installing the Composer package makes its classes and metadata available; it does not select the `platform.http` module or activate HTTP handling. The consuming target must explicitly select `platform.http` through the existing Kernel module-selection process. The module declares `core.foundation`, `core.kernel`, and `platform.redaction` as required runtime modules. Selection of optional Logging, Tracing, and Metrics modules is independent. Problem Details participation remains optional for HTTP targets without HttpApp and becomes mandatory when `platform.http-app` is enabled in the effective target module plan. Debug endpoint eligibility additionally requires explicitly selected `platform.problem-details` in the runtime `ModulePlan`.

## Dependency policy

This package is runtime-safe and transport-neutral.

- Depends on:
  - `core/contracts`
  - `core/foundation`
  - `core/kernel`
  - `platform/redaction` (runtime-only Composer and module dependency)
  - `psr/http-message` (`^2.0`) for PSR-7 interfaces
  - `psr/http-factory` (`^1.0`) for PSR-17 interfaces
  - `psr/http-server-middleware` (`^1.0`) and `psr/http-server-handler` (`^1.0`) for PSR-15 interfaces
  - `psr/container` (`^2.0`) and `psr/log` (`^3.0`) for canonical container and logging ports
  - `psr/clock` (`^1.0`) for the canonical injected clock contract
- Forbidden:
  - any `core/*` package other than `core/contracts`, `core/foundation`, and `core/kernel`
  - direct PHP source dependencies on other `platform/*` packages
  - `integrations/*`
  - `enterprise/*`
  - `devtools/*`
  - `presets/*`

Production Composer requirements include PHP `^8.4`, the canonical release-line constraints for the three Coretsia core packages, and the runtime-only `coretsia/platform-redaction` dependency. The `platform.redaction` module supplies `SensitiveDataRedactorInterface` and `SensitiveKeyClassifierInterface` through `core/contracts`. This runtime dependency does not grant a direct layered PHP source dependency on Redaction. The PSR requirements above are interface-only; `platform/http` MUST NOT require a concrete PSR-7/17 implementation or provide its own PSR message classes. The consuming application or distribution installs a compatible implementation. Neither HTTP bootstrap nor container compilation runs Composer.

`platform/http` MUST NOT import or consume repository machinery under `tools/**`. It consumes the existing Kernel runtime-driver resolver without owning the driver matrix and MUST NOT import concrete `platform/errors`, `platform/problem-details`, `platform/redaction`, `platform/logging`, `platform/tracing`, or `platform/metrics` implementation classes. Optional integrations use existing contracts and tags, not direct source dependencies or required runtime modules.

HTTP does not require or import concrete HttpApp implementations. Canonical application matching and dispatch roles participate through effective module composition and exact role identities, without a reverse PHP source, Composer, or module dependency on `platform/http-app`.

Middleware-producing packages may implement PSR-15 middleware using their explicitly required PSR interfaces and owner-local dependencies. They register services and contributions through Foundation declarative DI and ReservedTags, without requiring `platform/http` solely for implementation, registration, tagged discovery, or ordering.

Foundation retains canonical registration, discovery, deterministic ordering, container resolution, and service lifecycle ownership. HTTP owns effective slot composition, metadata admission, conditional participation, and PSR-15 execution.

Consumers requiring middleware execution composition may use the explicitly public `Coretsia\Platform\Http\Middleware\Pipeline` API under the canonical dependency policy. HTTP-internal stack builders and runtime factories are not contribution registration APIs.

## Runtime responsibilities

`platform/http` provides:

- `HttpKernelInterface` as the PSR-15 HTTP request-handler entrypoint, implemented by `HttpKernel`;
- `HttpRuntimeEntrypointGuard` for selected-module, Kernel-driver, effective PSR-17 factory, and conditional Routing artifact readiness;
- `HttpServiceProvider` for canonical declarative definitions and tags, and `HttpServiceFactory` for canonical-container pipeline assembly;
- `HttpMiddlewareStackBuilder` for canonical global middleware composition, including validated application matching and final dispatch roles;
- the public `Pipeline` composition and service-resolution API for reusable global and invocation-local route-specific middleware execution, including guarded continuation and routing-input protection;
- `FallbackRouterHandler` as the canonical terminal `RequestHandlerInterface` for system-endpoint dispatch and unmatched response delegation;
- `FallbackRouter` for explicit canonical system-endpoint dispatch and endpoint-decision metrics;
- `FallbackResponses` for deterministic endpoint and unmatched response construction through the selected PSR-17 factories;
- `DebugRouter`, `DebugGuard`, `DebugHeadersHandler`, `DebugModuleListHandler`, `DebugConfigHandler`, and `DebugCacheHandler` for guarded terminal diagnostics and separate debug-decision observability;
- twelve implemented `system_pre` middleware registrations and their HTTP-owned request-safety, maintenance, HTTPS redirect, CORS admission, method override, content negotiation, and request-body parsing policies;
- `CorsPolicy` for immutable CORS admission policy and `CorsRequestState` for invocation-local decision handoff between `HttpKernel`, `CorsMiddleware`, and `HttpResponseFinalizer`;
- `MethodOverridePolicy` for immutable source and target-method validation and `MethodOverrideMiddleware` for earlier-admission preservation and immutable method replacement before matching;
- `ContentNegotiationPolicy` for immutable deterministic preferred response-format selection and `ContentNegotiationMiddleware` for authorized context publication and independent decision observability;
- `SingleQueryParameterReader` for shared bounded single-parameter query interpretation by method override and content negotiation;
- `BoundedRequestBodyReader` for shared bounded PSR-7 body reading and preservation;
- `UrlEncodedFormDecoder` for deterministic bounded URL-encoded field decoding and nested array construction;
- `MaintenanceStateStore` and `MaintenanceMessage` for application-root-local maintenance activation and validated public message state;
- `HttpConsoleServiceProvider` for canonical installed-project CLI contributions of `MaintenanceEnableCommand`, `MaintenanceDisableCommand`, and `MaintenanceStatusCommand`, independently of HTTP runtime-module enablement;
- `RequestIdPolicy` for optional HTTP request identity preparation and owner-local final-response identity verification outside the PSR-15 middleware chain;
- `SecurityHeadersPolicy` for immutable configured security-header values and deterministic application through `HttpResponseFinalizer`;
- the four stateless HTTP response-finalization and request-observability services;
- `HttpExceptionMapper` for the nine HTTP-owned safe failure types through the existing `error.mapper` tag.

The package does not create a separate module resolver, DI layer, middleware registry, exception handler, request context store, or UnitOfWork lifecycle.

## PSR-17 factory selection

The validated, target-local `http.factory` value is the sole explicit factory selector. Its package default is `external`; the exact allowed values are:

```text
external
nyholm
guzzlehttp
laminas
slim
```

`HttpServiceProvider` consumes the effective Phase B `http` configuration subtree through `ContainerDefinitionContext::configRoot('http')`.

The canonical built-in factory mapping covers all four PSR-17 interfaces:

- `nyholm`:
  - `ResponseFactoryInterface`: `Nyholm\Psr7\Factory\Psr17Factory`;
  - `StreamFactoryInterface`: `Nyholm\Psr7\Factory\Psr17Factory`;
  - `ServerRequestFactoryInterface`: `Nyholm\Psr7\Factory\Psr17Factory`;
  - `UriFactoryInterface`: `Nyholm\Psr7\Factory\Psr17Factory`.
- `guzzlehttp`:
  - all four interfaces: `GuzzleHttp\Psr7\HttpFactory`.
- `laminas`:
  - `ResponseFactoryInterface`: `Laminas\Diactoros\ResponseFactory`;
  - `StreamFactoryInterface`: `Laminas\Diactoros\StreamFactory`;
  - `ServerRequestFactoryInterface`: `Laminas\Diactoros\ServerRequestFactory`;
  - `UriFactoryInterface`: `Laminas\Diactoros\UriFactory`.
- `slim`:
  - `ResponseFactoryInterface`: `Slim\Psr7\Factory\ResponseFactory`;
  - `StreamFactoryInterface`: `Slim\Psr7\Factory\StreamFactory`;
  - `ServerRequestFactoryInterface`: `Slim\Psr7\Factory\ServerRequestFactory`;
  - `UriFactoryInterface`: `Slim\Psr7\Factory\UriFactory`.

For built-in selections, `HttpServiceProvider` contributes the selected concrete class-service definitions and canonical aliases for all four PSR-17 interfaces through the existing `ContainerDefinitionBuilder`.

Only the selected implementation participates in definition production. The class identities are fixed package-owned descriptors, not configurable FQCNs. Multiple compatible Composer packages may be installed simultaneously without changing the selected implementation or enabling a fallback.

`http.factory = external` is the explicit application/distribution-owned binding mode. `platform/http` contributes no concrete factory class definitions or replacement aliases in this mode.

The effective `ResponseFactoryInterface` and `StreamFactoryInterface` bindings are required for HTTP runtime execution. `ServerRequestFactoryInterface` and `UriFactoryInterface` are additionally required only when the owning entrypoint constructs PSR-7 server requests.

For a built-in selection, the consumer MUST install the selected concrete implementation; `HttpServiceProvider` supplies its canonical declarative bindings. For `external`, the consumer MUST install a compatible implementation and provide explicit declarative bindings for the factory interfaces required by its entrypoint. Neither `platform/http` nor Kernel introduces a mandatory concrete PSR-7/17 implementation dependency.

### Consumer-owned implementation selection

The package default remains `http.factory = external`.

The shipped Skeleton is a consumer distribution and owns a separate Nyholm selection:

- `packages/applications/skeleton/composer.json` explicitly requires `nyholm/psr7`;
- `packages/applications/skeleton/apps/web/config/http.php` selects `http.factory = nyholm`;
- `packages/applications/skeleton/apps/api/config/http.php` selects `http.factory = nyholm`.

The Skeleton-owned selection MUST NOT be interpreted as a change to the HTTP package default or as a mandatory Framework dependency.

A consuming application MAY replace Nyholm with another supported implementation through ordinary Composer operations and its target-local HTTP configuration. Concrete implementation installation, removal, and replacement remain consumer-owned.

There is no `auto` selector, Composer/vendor scan, runtime provider discovery, reflection-based fallback construction, arbitrary configured factory-class selection, second container, or package-local PSR message/factory implementation.

Canonical source and compiled containers preserve equivalent selected definitions, aliases, class identities, and validation semantics. The target-local `http.factory` value participates in the existing configuration-derived compiled container and artifact fingerprint/invalidation behavior.

PSR-17 factory selection does not itself create a PSR-7 server request from SAPI globals, select a transport adapter, emit an HTTP response, or provide a front controller.

## HTTP readiness boundary

`HttpRuntimeEntrypointGuard` is the supported HTTP-owned readiness API for external HTTP entrypoints.

After canonical provider composition and before resolving `HttpKernelInterface` or constructing an executable HTTP middleware pipeline, the owning entrypoint MUST invoke:

```php
public function assertEntrypointAllowed(
    ConfigRepositoryInterface $config,
    ModulePlan $modulePlan,
    RuntimeDriverContributions $contributions,
    ContainerInterface $container,
): void;
```

The entrypoint supplies the authoritative effective configuration, selected `ModulePlan`, explicit owner-supplied `RuntimeDriverContributions`, and final canonical container.

Empty runtime contributions are appropriate only when the entrypoint has no additional selected owner contributions. HTTP MUST NOT independently reconstruct or discard selected owner contributions.

The guard validates, in order:

1. explicit `platform.http` module participation;
2. the existing Kernel runtime-driver matrix through `RuntimeDriverResolver`;
3. effective `ResponseFactoryInterface` and `StreamFactoryInterface` readiness;
4. conditional selected Routing artifact readiness.

Kernel alone owns runtime-driver matrix validation. Existing Kernel `RuntimeDriverConflictException` and `RuntimeDriverInvalidConfigException` contracts remain authoritative and are not converted into factory or Routing readiness failures.

### Additional request-construction readiness

Entrypoints that construct PSR-7 server requests MUST additionally invoke:

```php
public function assertServerRequestFactoriesAllowed(
    ConfigRepositoryInterface $config,
    ContainerInterface $container,
): void;
```

This method validates the effective `ServerRequestFactoryInterface` and `UriFactoryInterface` bindings using the same canonical factory selection and compatibility policy.

For built-in selections, both concrete classes MUST match the exact selected mapping. For `external`, both effective services MUST implement their respective PSR interfaces without a built-in concrete-class identity restriction.

This additional check is independent of the existing response and stream factory readiness check.

External HTTP entrypoints that already receive a constructed `ServerRequestInterface` remain supported. They MUST invoke `assertEntrypointAllowed()` but do not need to invoke `assertServerRequestFactoriesAllowed()` solely to consume that request.

### Typed readiness failures

Factory-specific failures use `HttpFactoryReadinessException`, which exposes the fixed `reason()` and canonical `selection()` values.

Its reasons are:

- `http-factory-implementation-unavailable`;
- `http-factory-contract-invalid`;
- `http-factory-selection-mismatch`.

The exception distinguishes unavailable selected implementation classes, missing or incompatible effective factory bindings, and effective concrete factory identities that do not match the selected built-in implementation.

An unexpected failure while constructing an existing factory binding remains an infrastructure failure. It MUST NOT be reclassified as an unavailable implementation or a Routing readiness failure.

Non-factory HTTP runtime readiness failures use `HttpRuntimeReadinessException`, which exposes a fixed `reason()`:

- `http-runtime-module-not-enabled`;
- `http-routing-artifact-readiness-invalid`;
- `http-routing-artifact-readiness-unavailable`.

Kernel runtime-driver exceptions retain their existing Kernel-owned classification.

### Conditional Routing readiness

After effective response and stream factory validation, if the selected `ModulePlan` enables `platform.routing`, the guard resolves `RoutingArtifactReadinessInterface` from the final canonical container.

The returned service MUST implement the contracts-level readiness interface. An incompatible service fails with `HttpRuntimeReadinessException::routingInvalid()`.

Failures while resolving the selected readiness service or invoking `assertReady()` fail through `HttpRuntimeReadinessException::routingUnavailable()`.

`routingUnavailable` means that selected Routing readiness could not be established. It does not identify a specific artifact failure cause.

The HTTP readiness boundary MUST NOT inspect Throwable messages, previous Throwable diagnostics, or internal Routing exception classes to reconstruct an owner-artifact failure reason.

Missing or invalid Routing artifacts, failed readiness-service construction, and other failures within the selected readiness resolution/assertion boundary are presented through the same generic HTTP runtime readiness classification.

Selected Routing readiness failure prevents HTTP runtime construction. If `platform.routing` is not selected, the guard MUST NOT resolve the readiness service or require a Routing artifact.

Routing remains the exclusive owner of artifact loading, validation, shared immutable route-table construction, and its own detailed diagnostics. HTTP consumes only the contracts-level readiness port and has no direct source, Composer, or runtime-module dependency on Routing.

### Readiness and runtime error ownership

HTTP readiness validation occurs before `HttpKernelInterface` resolution, executable middleware construction, request execution, and HTTP UnitOfWork lifecycle.

It is not application request error processing.

Readiness failures MUST NOT invoke `ErrorHandlerInterface`, exception mappers, `HttpErrorHandlingMiddleware`, or Problem Details rendering.

After successful runtime construction, application execution errors continue through the canonical error boundary:

- `platform/errors` owns Throwable normalization, canonical descriptor handling, redaction, and eligible reporting;
- `platform/problem-details` owns the outer HTTP error boundary and public Problem Details adaptation and rendering.

`platform/http` MUST NOT introduce a transport-specific startup error renderer, alternative Throwable normalization, or independent Problem Details rendering.

See [Errors Boundary SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/errors-boundary.md) and [Problem Details SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/problem-details.md).

### Classic SAPI transport ownership

`platform/http` remains transport-independent. It does not read SAPI globals, construct incoming server requests, emit native HTTP responses, or provide classic SAPI front controllers.

The Coretsia Skeleton owns its classic SAPI transport implementation:

- `bootstrap/HttpFrontController.php` orchestrates the application-owned classic SAPI entrypoint;
- `bootstrap/SapiTransport.php` owns request construction from admitted SAPI inputs and finalized response emission.

The Skeleton supplies the effective `ServerRequestFactoryInterface`, `UriFactoryInterface`, and `StreamFactoryInterface` explicitly to its transport adapter. It uses the canonical HTTP readiness APIs before request execution.

The classic SAPI host requires the effective `enable_post_data_reading` directive to be disabled before PHP request execution. Its transport validates this readiness condition before constructing a request and transfers the complete unread native request-body stream through the selected PSR-17 stream factory.

The HTTP package remains responsible for its transport-independent PSR-7/15 runtime, canonical request-body size admission, and independently enabled JSON and URL-encoded form parsing, not native PHP input parsing, transport-specific request construction, or response emission.

## PSR-15 pipeline and middleware wiring

`HttpMiddlewareStackBuilder` consumes the final Foundation `TagRegistry` and effective `http.middleware` configuration. It reuses exactly the nine existing `ReservedTags::HTTP_MIDDLEWARE_*` identifiers:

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

The logical request-phase order is `system_pre`, `system`, `app_pre`, `app`, `route_pre`, `route`, followed by the terminal handler. `_post` slots are PSR-15 response decorators, not final-response observers. The actual outer-to-inner middleware chain is:

```text
[selected priority-1000 Problem Details error boundary, mandatory with HttpApp]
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

The final application dispatch contribution remains part of the existing route slot. No additional middleware slot or global terminal replacement is introduced.

Global route_pre and route middleware retain their ordinary participation semantics. Global route_post decorators enter before application matching and are not selected by a matched route. Route-specific response decorators participate through the invocation-local sequence selected by HttpApp.

Within each slot, `TagRegistry::all()` supplies tagged service ids ordered by priority descending and service id ascending (byte-order). Configured ordinary manual class-string ids from `http.middleware.<slot>` are appended after ordinary tagged entries in their original list order. The first occurrence of an effective id within a slot wins; effective cross-slot duplication is invalid. The nine manual append lists default to empty, and they do not replace tagged discovery.

The canonical outermost error-boundary role and final action dispatch role follow explicit HTTP-owned execution-placement rules. Their placement does not change Foundation discovery ordering or the relative order of ordinary tagged and manual entries.

Manual entries are exact canonical DI service ids. They may resolve through explicit definitions or Foundation-permitted concrete-class autowiring; an explicit registration is not required just to list an id. `HttpServiceFactory` resolves the effective middleware sequence through the public `Pipeline::resolveServices()` API using the final `Psr\Container\ContainerInterface`. Missing/unresolvable services or incompatible instances fail deterministically through canonical resolution and HTTP instance validation. HTTP does not independently inspect service definitions, infer autowiring eligibility, instantiate classes by reflection, or create another resolution policy.

HTTP tag metadata is exactly `[]` or a single-key map `['toggle' => '<validated HTTP boolean path>']`. The builder validates permitted metadata, effective toggles, service ids, manual list shapes, and cross-slot participation. Conditional participation excludes disabled tagged middleware at stack assembly; it does not remove declarative registrations. There are no `http.middleware.auto.*` flags.

The compatible, selected `platform.problem-details` module contributes the canonical `Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware` service to `system_pre` at reserved priority `1000` with metadata `[]`. The builder places it outermost, outside every post decorator; no other service may occupy or displace the reserved position.

When `platform.http-app` is enabled in the effective ModulePlan, actual outermost participation of this canonical service id is mandatory. After middleware resolution, HttpServiceFactory validates the exact canonical error-boundary runtime class and rejects its participation under another service id without resolving the service again.

Missing required outermost participation or incompatible resolved error-boundary identity fails with `http-middleware-app-error-boundary-invalid`.

Without HttpApp, Problem Details participation remains optional. Canonical declaration validation and generic MiddlewareInterface admission remain applicable, while the HttpApp-specific resolved error-boundary identity check does not apply.

Composer installation alone does not establish participation. `platform/http` never constructs a substitute external middleware or a replacement error renderer.

`Pipeline` executes each entered PSR-15 middleware through the canonical handler contract with no shared mutable traversal cursor. When a request-phase middleware returns a response early, the outer post decorators already entered still decorate it, unwinding in `route_post`, `app_post`, `system_post` order. A post decorator may itself short-circuit, in which case only decorators already outside it execute on return. A downstream `Throwable` propagates unchanged through ordinary middleware; if the selected outer error boundary converts it to a response, that response does not pass through the decorators again. `HttpKernel` still finalizes it.

The canonical terminal `FallbackRouterHandler` delegates each request exactly once to `FallbackRouter`. It returns a non-null dispatched response unchanged or delegates unmatched response construction to `FallbackResponses::notFound()`, preserving the safe empty-body HTTP `404`.

Terminal execution occurs only when the preceding middleware chain delegates to the terminal handler. Earlier middleware responses retain precedence over terminal dispatch. Returned responses remain subject to applicable post decorators and canonical `HttpKernel` finalization; original Throwables propagate through the existing error and lifecycle boundaries.

With HttpApp enabled, explicit reserved-path handoffs reach this same terminal through the final application dispatch contribution. Unsupported system endpoint methods retain their ordinary terminal non-match and empty-body 404 behavior when terminal execution is reached.

Without HttpApp, the ordinary global chain delegates to the terminal directly without an application routing handoff.

Application matching and action dispatch do not transfer system endpoint ownership or terminal response construction to HttpApp.

Terminal dispatch does not implement general application routing, application route admission or authorization, or route-template metadata handoff. The development-only diagnostic guard applies exclusively to the four explicitly implemented debug operations.

## Canonical application matching and final dispatch

When `platform.http-app` is enabled in the effective HTTP target, its owning provider contributes exactly the canonical application matching and action dispatch roles:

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

The provider uses Foundation `ReservedTags::HTTP_MIDDLEWARE_APP` and `ReservedTags::HTTP_MIDDLEWARE_ROUTE`.

HTTP validates the exact canonical ids, slots, priorities, empty metadata, and paired participation. Neither role may be introduced through a manual append list, another slot, toggle metadata, or an incompatible priority.

`RouterMiddleware` participates in ordinary effective app-slot order. Successful matching attaches an immutable request-local routing handoff and delegates through the remaining global chain without resolving or invoking the action.

`ActionDispatchMiddleware` is the final effective route contribution after every ordinary tagged and manually appended route middleware, including tagged entries whose priority is numerically lower than `-1000`.

`HttpServiceFactory` uses `ModulePlan::hasEnabledModule('platform.http-app')` to require both canonical ids when enabled and neither when disabled. The already resolved instances must have their exact canonical runtime classes, and those classes must not participate under alternate service ids. Role validation does not repeat container resolution.

A matched handoff causes HttpApp to admit the ordered route-specific middleware sequence and construct an invocation-local Pipeline with an application action terminal.

A reserved handoff delegates to the existing HTTP-owned terminal without route-specific middleware selection, action service resolution, action invocation, or action observations.

Ordinary middleware short-circuits remain valid. Successful matching does not skip downstream global middleware, and a matched application route does not fall through to the system endpoint terminal.

The route metadata selection, explicit middleware service admission, routing handoff, argument resolution, invocation, and response mapping policies belong to [HTTP Application Dispatch SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-app-dispatch.md).

## Public Pipeline composition API

`Coretsia\Platform\Http\Middleware\Pipeline` is the explicitly public immutable PSR-15 composition API implementing `RequestHandlerInterface`.

Its public construction, resolution, and execution surface is:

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

The interface names refer to the canonical PSR container, HTTP message, and HTTP server contracts. All five constructor arguments are mandatory and have no default values.

The constructor accepts an actual ordered list of MiddlewareInterface instances and an explicitly supplied terminal handler. An empty middleware list is valid. It does not discover services, interpret middleware tags, evaluate configuration, or construct middleware instances.

### Ordered service resolution

`Pipeline::resolveServices()` accepts an actual list of non-empty service-id strings.

It validates the complete input list before resolving services, calls the supplied canonical ContainerInterface for each entry in its original order, and requires every returned value to implement MiddlewareInterface.

The returned list preserves the supplied order and multiplicity. The resolver performs no sorting, deduplication, tagged discovery, metadata interpretation, independent autowiring, or consumer-specific admission.

Invalid service-id lists fail with `InvalidArgumentException('http-middleware-service-id-invalid')`. Incompatible resolved values fail with `InvalidArgumentException('http-middleware-instance-invalid')`. Canonical container resolution failures retain their existing semantics.

HttpServiceFactory and the HttpApp route-specific dispatcher reuse this same implementation. HttpApp-specific explicit service registration and forbidden-role admission remain separate consumer-owned policies.

### Explicit continuation policies

The constructor accepts these continuation-policy arguments:

- `guardedContinuation`: selects ordinary or guarded continuation execution.
- `protectedRequestAttributes`: an actual list of unique non-empty attribute-name strings.
- `protectRoutingInputs`: explicitly enables preservation of the request method, encoded URI path, and URI host when a protected request attribute is present.

Unguarded execution requires an empty protected-attribute list and disabled routing-input protection. Enabled routing-input protection requires a non-empty protected-attribute list.

Invalid middleware lists fail with `InvalidArgumentException('http-pipeline-middleware-invalid')`. Invalid continuation-policy combinations or protected-attribute lists fail with `InvalidArgumentException('http-pipeline-continuation-policy-invalid')`.

The global Pipeline policy is selected through effective HttpApp participation.

Without HttpApp:

```php
$pipeline = new Pipeline(
    $middleware,
    $terminal,
    false,
    [],
    false,
);
```

With HttpApp:

```php
$pipeline = new Pipeline(
    $middleware,
    $terminal,
    true,
    ['coretsia.http_app.route_dispatch'],
    true,
);
```

These examples describe the construction policy applied by HttpServiceFactory. Applications using the canonical HTTP runtime do not replace its shared Pipeline binding.

HttpApp constructs its admitted invocation-local route-specific sequence using the same Pipeline API, with guarded execution, `[RouteDispatchState::ATTRIBUTE]`, and routing-input protection enabled.

### Guarded continuation execution

Ordinary execution preserves PSR-15 traversal and delegation without imposing guarded single-entry or protected-input constraints.

Guarded execution gives each entered middleware invocation its own downstream continuation. Middleware may short-circuit without delegating or enter that continuation at most once.

Single entry is consumed before protected-value validation and downstream execution. Neither validation failure nor a downstream Throwable restores continuation eligibility.

The continuation expires through `finally` when its owning middleware process invocation returns or throws. Expiration releases its downstream handler reference, captured protected attribute values, and captured routing-input values.

Guarded continuations cannot be cloned, reused, or entered after expiration. Middleware must not retain them for later invocation.

### Protected attributes and routing inputs

At guarded middleware entry, the Pipeline captures configured protected request attributes that are present in the incoming request, including explicitly present null values.

At delegation, each captured attribute must still be present and its associated value must be strictly identical. Replacing a protected object with an equivalent but distinct instance is invalid.

A previously absent protected attribute may be introduced. For HttpApp, RouterMiddleware owns introduction of the immutable routing handoff under `coretsia.http_app.route_dispatch`.

Routing-input protection is separate from generic protected-attribute enforcement. When `protectRoutingInputs` is enabled and at least one configured protected attribute is present at middleware entry, the continuation also captures:

```text
ServerRequestInterface::getMethod()
ServerRequestInterface::getUri()->getPath()
ServerRequestInterface::getUri()->getHost()
```

These values are captured and compared exactly, without decoding, trimming, normalization, case folding, or empty-host conversion.

Once the routing handoff is introduced, every subsequent guarded global and route-specific delegation must preserve its exact identity and the protected routing inputs.

Changed routing inputs are rejected before the next middleware or terminal is entered. Delegating modified values and attempting to restore them later is forbidden. Terminal validation alone does not replace continuation-boundary protection.

Unrelated request attributes, parsed-body adaptations, and other legitimate non-routing request changes remain supported.

The fixed guarded continuation failure reasons are:

```text
http-pipeline-continuation-expired
http-pipeline-continuation-reused
http-pipeline-protected-attribute-changed
http-pipeline-protected-routing-input-changed
```

These failures use LogicException and prevent further downstream execution. They propagate through the canonical outer error boundary rather than becoming application routing misses or method-mismatch exceptions.

The policy permits at most one framework-owned action terminal entry per canonical matched HTTP invocation. It does not provide application transaction rollback, cross-request idempotency, retry safety, or a sandbox against deliberately hostile application PHP code.

### Composition and lifecycle boundaries

The reusable global Pipeline retains only its immutable construction-time middleware sequence, terminal handler, and explicit continuation policy.

Each handle invocation creates its own traversal state. Invocation-local route-specific Pipeline instances, captured action terminals, and continuation state are not registered as reusable container services or stored in generated artifacts.

Both compositions reuse the same PSR-15 execution engine. Neither owns service discovery, routing policy, exception normalization, ContextStore mutation, response finalization, UnitOfWork hooks, or reset orchestration.

Foundation retains canonical service construction and shared/non-shared lifecycle semantics. HTTP retains PSR-15 execution ownership. HttpApp retains route-specific selection and application action dispatch policy.

See [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md) for the authoritative composition and continuation contract.

## System route declarations and reserved-path matching

`Coretsia\Foundation\Routing\SystemRouteTable` is the canonical Foundation-owned versioned registry of system-route declarations and reserved path ownership consumed by HTTP.

`SystemRouteTable::entries()` returns the immutable canonical declaration list. Each entry contains exactly `owner`, `pattern`, `status`, and `type`. `SystemRouteTable::SCHEMA_VERSION` identifies the canonical declaration set, and `SystemRouteTable::ALIVE_PATH` identifies the exact liveness path `/_alive`.

Declaration status identifies reserved ownership independently of runtime endpoint availability:

- `active` identifies a materialized system-endpoint capability without implying unconditional runtime exposure;
- `reserved` protects a route declaration without asserting that an endpoint implementation exists;
- `dev_only` protects a development-only route declaration without activating its endpoint or authorizing access.

Each declaration identifies its semantic owner package. Endpoint implementation, module participation, runtime exposure, and access policy remain separate responsibilities.

`Coretsia\Foundation\Routing\ReservedPathMatcher` consumes `SystemRouteTable::entries()` as its only declaration source and exposes the canonical static API:

```php
public static function normalize(string $path): string
public static function match(string $path): ?array
```

Both operations accept an encoded concrete URI path component. `normalize()` returns the validated normalized path without performing reservation matching. `match()` returns the complete matching canonical declaration or `null` for a valid non-matching path.

Routing independently consumes the same Foundation-owned `normalize()` operation for canonical concrete application-path validation. A concrete application path is canonical only when the normalized result equals the supplied path byte-for-byte. Invalid or non-canonical input produces a non-match in Routing; reserved-path recognition remains independent of application route-template matching. Application route compilation and route-template matching remain outside HTTP.

The matcher normalizes an empty path to `/`, ensures exactly one leading slash, collapses consecutive slashes, and preserves trailing slashes, case, and valid percent-encoded octets without decoding them.

Matching semantics are:

- `exact` matches the complete normalized path using strict case-sensitive equality;
- `prefix` matches the complete slash-terminated canonical pattern as a segment-prefix boundary;
- `/health` and `/health/` are distinct exact and prefix declarations; `/healthz` does not match either declaration.

Invalid concrete path input raises `InvalidArgumentException` with the fixed diagnostic `http-reserved-path-invalid`.

Concrete reserved-path matching identifies reserved ownership only. It does not implement general application routing, route-template overlap analysis, route admission, endpoint dispatch, endpoint activation, authorization, or response construction.

`FallbackRouter` consumes `ReservedPathMatcher` as the canonical concrete path-matching authority. It accepts only the exact case-sensitive method `GET`, obtains the original URI path, and invokes the matcher exactly once for each eligible request.

The returned declaration's canonical owner, pattern, type, and status determine whether an explicitly implemented terminal behavior may be selected. Unsupported methods, unmatched paths, invalid matcher inputs, and declarations without implemented terminal behavior remain unmatched.

Only the matcher's `InvalidArgumentException` with diagnostic `http-reserved-path-invalid` is treated as an unmatched result. URI access, clock access, response construction, and unrelated Throwables remain outside that exception boundary.

The registry and matcher remain stateless and do not own response construction, observability, ContextStore participation, or reset registration. Those explicitly supported endpoint decisions and responses belong to the terminal services.

Maintenance liveness bypass remains independent of reserved-path normalization and compares the original PSR-7 URI path directly against `SystemRouteTable::ALIVE_PATH`.

Canonical declaration and versioning requirements are governed by the [System Route Table SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/system-route-table.md). Concrete path normalization, matching, and consumer boundaries are governed by the [Reserved Path Matching SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/reserved-path-matching.md).

## Terminal system endpoints

`platform/http` materializes the explicitly supported active system endpoints, provides deterministic fallback responses for the reserved health and metrics declarations, and dispatches guarded development-only diagnostics under the canonical `/_debug/` prefix declaration.

Terminal dispatch uses the canonical registry and matcher without maintaining an independent route table or path normalization policy. All normally constructed matched endpoint responses use `Cache-Control: no-store`.

The response contracts below describe terminal responses before applicable middleware response decoration and canonical finalization.

### Active HTTP endpoints

The active declarations owned by `platform/http` provide:

- `GET /ping`:
  - HTTP status `200`;
  - `Content-Type: application/json`;
  - a compact JSON map containing only boolean `ok=true` and integer `ts`;
  - exactly one final LF.
- `GET /_alive`:
  - HTTP status `200`;
  - `Content-Type: text/plain; charset=utf-8`;
  - exact body `ALIVE` without a trailing newline.
- `GET /error`:
  - throws the fixed `IntentionalErrorException` without constructing a terminal response;
  - uses the existing canonical error normalization and selected Problem Details boundary.

For a logical Unix timestamp of `1700000000`, the ping response body is:

```json
{"ok":true,"ts":1700000000}
```

Each claimed ping request obtains its timestamp exactly once through the injected `Psr\Clock\ClockInterface::now()->getTimestamp()` call. The dispatcher does not cache timestamps, construct its own clock, or derive time from request data.

When `platform.problem-details` is explicitly selected, a successfully adapted ordinary response from the canonical outer error boundary uses HTTP `500` and `Cache-Control: no-store`.

The ordinary representation follows the configured Problem Details renderer availability and selection policy. When JSON is selected, the response uses `Content-Type: application/problem+json` and the following exact public JSON body followed by one LF:

```json
{"status":500,"title":"Internal Server Error","type":"about:blank"}
```

When HTML is selected, the response uses the fixed deterministic HTML error page with `Content-Type: text/html; charset=utf-8`. When both ordinary renderers are disabled, the response retains status `500` with an empty body, no Content-Type or Content-Encoding, and `Content-Length: 0`.

The fixed emergency JSON `500` response remains available independently of ordinary renderer availability. An ordinary normalized status `500` does not by itself establish emergency fallback.

The public representation does not disclose the exception code, reason, trace, request data, or configuration.

Without the selected Problem Details boundary, the original intentional Throwable propagates through the canonical HTTP execution and completion boundary.

If the selected Problem Details boundary cannot construct a valid error response, it preserves and rethrows the original intentional Throwable according to the canonical Problem Details failure policy.

### Reserved endpoint fallback responses

If no earlier owner-controlled response is returned and the corresponding canonical declarations remain reserved:

- `GET /health`, `GET /health/`, and descendants matched by the canonical health prefix return:
  - HTTP status `501`;
  - `Content-Type: application/json`;
  - exact body `{"error":"owner missing"}` followed by one LF.
- `GET /metrics` returns:
  - HTTP status `501`;
  - `Content-Type: text/plain; charset=utf-8`;
  - exact body `owner missing` followed by one LF.

These responses preserve the declared ownership of `platform/health` and `platform/metrics`. They do not implement or activate those owners' endpoints.

The `501` response indicates that the reserved capability has not produced an owner-controlled response before terminal fallback. It does not establish that a Composer package is missing, a module is unselected, or an observability backend is unavailable.

Selecting `platform.metrics` alone does not activate an HTTP metrics endpoint. Terminal dispatch does not inspect package installation, module availability, renderer services, or backend state.

The canonical health segment-prefix boundary excludes `/healthz`, `/healthz/ready`, and encoded slash aliases such as `/health%2Fready`. The exact metrics declaration excludes `/metrics/` and descendant paths.

### Development-only debug endpoints

The canonical exact `/_debug` and prefix `/_debug/` declarations retain status `dev_only`. Only the canonical prefix permits delegation from `FallbackRouter` to `DebugRouter`. The router accepts exactly the case-sensitive method `GET` and original URI paths `/_debug/headers`, `/_debug/modules`, `/_debug/config`, and `/_debug/cache`. The reserved root, unknown operations, trailing or repeated slashes, and encoded aliases remain unmatched.

Debug eligibility requires all of the following:

- `http.debug.endpoints.enabled=true`;
- the authoritative frozen `RuntimeDiagnosticsInput::appEnv()` value is exactly `local` or `dev`;
- the runtime `ModulePlan` contains enabled `platform.problem-details`.

The environment comes from Kernel's resolved bootstrap environment in source mode and validated `config@1` metadata in artifact-only mode. Process environment changes, merged kernel defaults, and subsequent generation selection do not override it. Installing Problem Details without selecting its module is insufficient.

An ineligible request remains unmatched. An eligible recognized operation must be individually enabled, have an allowlisted client IP, and supply exactly one valid `X-Debug-Token` header value. The token consists of 64 lowercase hexadecimal characters representing 32 cryptographically secure random bytes; the configured non-empty digest consists of 64 lowercase hexadecimal characters and is compared against the SHA-256 digest of the token with `hash_equals()`. Only the digest belongs in configuration. An empty digest or IP allowlist denies access.

The client identity is resolved through the existing trusted-proxy policy. An untrusted immediate peer must have a canonical `REMOTE_ADDR` in the exact debug IP allowlist; forwarded metadata cannot authorize that peer. A configured trusted immediate peer requires enabled proxy processing and a valid canonical `client_ip` from the canonical trusted-proxy request attribute. That client IP must match the allowlist. Missing or invalid peer/client identity, disabled trusted-proxy processing for a trusted peer, and missing trusted-proxy client metadata deny access.

Denied recognized eligible operations throw the fixed `DebugForbiddenException`; the selected canonical error boundary constructs the ordinary forbidden response with status `403` and `Cache-Control: no-store` according to the configured Problem Details renderer availability and selection policy.

When JSON is selected, the response uses `Content-Type: application/problem+json` and the following exact JSON body followed by one LF:

```json
{"status":403,"title":"Forbidden","type":"about:blank"}
```

When HTML is selected, the forbidden response uses the fixed escaped HTML representation. When both ordinary renderers are disabled, it retains status `403` without a public response body. Renderer selection does not grant additional diagnostic disclosure permissions.

The public response contains no internal guard reason, token, digest, or request diagnostics. Canonical error-boundary failure handling remains applicable.

Every successful diagnostic response has status `200`, `Content-Type: application/json`, `Cache-Control: no-store`, and a compact stable JSON map followed by exactly one LF.

- `GET /_debug/headers` returns exactly one `headers` map. The fixed members `accept`, `content-type`, and `user-agent` contain boolean presence flags. The fixed members `authorization`, `cookie`, `set-cookie`, and `x-debug-token` contain `null` when absent or the canonical Placeholder summary when present. Header matching is case-insensitive. A present Authorization header, for example, produces:

  ```json
  {"hash":null,"kind":"authorization","length":null,"mode":"placeholder","redacted":true,"schemaVersion":1}
  ```

  The corresponding kinds are `authorization`, `cookie`, `cookie`, and `token`. No header values, arbitrary header names, sensitive lengths, hashes, or cardinalities are disclosed.
- `GET /_debug/modules` returns only `{"modules":[...]}`, containing the unique enabled module ids from the current runtime `ModulePlan` in byte order. Excluded and unselected modules are absent. The handler performs no Composer or manifest discovery.
- `GET /_debug/config?key=<logical-path>` returns only `{"source":null,"type":"int"}` for an existing integer value with unavailable applicable source metadata, or the same two-member map with a safe source projection, for example:

  ```json
  {"source":{"precedence":0,"redacted":false,"type":"package_default"},"type":"int"}
  ```

  The public value type is one of `null`, `bool`, `int`, `string`, `list`, or `map`. A non-null source contains exactly integer `precedence`, boolean `redacted`, and the canonical `ConfigSourceType` string `type`. The repository's `sourceOf()` supplies effective source metadata from canonical source-host or hydrated artifact records. No config values, source identifiers, source paths, value lengths, hashes, or collection counts are returned. The original URI query must contain exactly one literal `key=<logical-path>` selector. Encoded, repeated, malformed, array-valued, additional, or unauthorized selectors are forbidden. The entire `http.debug` subtree and sensitive key segments are denied before value access. A missing authorized key remains unmatched without a completed debug decision.
- `GET /_debug/cache` returns exactly one `artifacts` map, for example for a successfully booted artifact-only runtime:

  ```json
  {"artifacts":{"config":"loaded","container":"loaded","generation-manifest":"loaded","module-manifest":"loaded"}}
  ```

  All four fixed members contain `unavailable` in source-host runtime. The status is read only from the immutable Kernel-owned `RuntimeDiagnosticsInput`. The handler does not read `current`, scan or inspect artifacts, disclose generation ids, fingerprints, paths or file hashes, or write cache state.

The header and config handlers reuse the canonical redaction ports with `RedactionMode::Placeholder`. Redaction failures or incompatible output fail closed through the existing error boundary. No alternate disclosure or redaction mechanism is introduced.

Debug endpoints are intended only for private development access. Do not expose them publicly, reuse credentials, log raw tokens, store raw tokens in configuration or artifacts, or allow shared caching. Earlier middleware responses, including active maintenance responses, retain precedence; debug paths receive no maintenance bypass.

### Unmatched requests

Unsupported methods, invalid matcher inputs, unmatched paths, ineligible diagnostics, missing authorized config keys, and declarations without explicitly implemented terminal behavior produce the safe HTTP `404` response with exactly an empty body.

Terminal dispatch does not introduce implicit HEAD aliases, automatic OPTIONS handling, HTTP `405` responses, or `Allow` headers.

The unmatched response receives no endpoint-specific `Content-Type` or `Cache-Control` header from `FallbackResponses`. Canonical response finalization remains applicable.

### Declarative service wiring and response construction

`HttpServiceProvider` registers the following shared stateless services through canonical Foundation declarative DI:

- `FallbackResponses`, consuming the canonical `ResponseFactoryInterface` and `StreamFactoryInterface`;
- `DebugGuard`, constructed by `HttpServiceFactory::debugGuard()` from `ConfigRepositoryInterface`, `RuntimeDiagnosticsInput`, `ModulePlan`, and the shared `TrustedProxyPolicy`;
- `DebugHeadersHandler`, consuming `SensitiveDataRedactorInterface` and `FallbackResponses`;
- `DebugModuleListHandler`, consuming `ModulePlan` and `FallbackResponses`;
- `DebugConfigHandler`, consuming `ConfigRepositoryInterface`, `DebugGuard`, `SensitiveDataRedactorInterface`, `SensitiveKeyClassifierInterface`, and `FallbackResponses`;
- `DebugCacheHandler`, consuming `RuntimeDiagnosticsInput` and `FallbackResponses`;
- `DebugRouter`, consuming the guard, all four handlers, `MeterPortInterface`, `LoggerInterface`, and the validated metrics and access-log enablement booleans;
- `FallbackRouter`, consuming `FallbackResponses`, `ClockInterface`, `MeterPortInterface`, the validated `http.metrics.enabled` boolean, and `DebugRouter`;
- `FallbackRouterHandler`, consuming `FallbackRouter` and `FallbackResponses`.

The existing `RequestHandlerInterface` alias resolves to `FallbackRouterHandler`.

All debug services and their mandatory dependencies participate in the same declarative source and compiled runtime graph independently of debug activation. Kernel supplies the runtime seeds; HTTP does not construct them or expose bootstrap services to definition production. The guard validates policy semantics even when debug activation is disabled.

The clock is a mandatory dependency. The canonical Foundation clock binding and explicit application-owned overrides remain governed by the existing declarative service and alias precedence. The terminal services consume the final effective PSR-17 factory bindings under the canonical HTTP readiness policy.

`FallbackResponses` constructs responses and body streams exclusively through the injected PSR-17 factories. JSON maps reuse the canonical Foundation `StableJsonEncoder::encodeStableMap()` serialization with deterministic map ordering and exactly one final LF.

Every immutable response mutation consumes and validates its returned `ResponseInterface`. Incompatible mutation results fail with the fixed diagnostic `http-fallback-response-invalid`; original factory and mutation Throwables propagate unchanged.

The terminal services do not construct alternative PSR implementations, maintenance responses, or Problem Details responses. They do not independently apply correlation, request-id, CORS, or security headers.

Terminal dispatch introduces no middleware registrations, additional ContextStore ownership, request-local service state, UnitOfWork hooks, or reset responsibilities.

The normative endpoint behavior is governed by the [HTTP System Endpoints SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-system-endpoints.md).

## Configuration

The HTTP config root is:

```text
http
```

The defaults file is:

```text
config/http.php
```

It returns the `http` subtree only.

It MUST NOT wrap the subtree in a repeated root key such as:

```php
['http' => [...]]
```

Baseline defaults include:

```php
[
    'factory' => 'external',
    'middleware' => [
        'system_pre' => [],
        'system' => [],
        'system_post' => [],
        'app_pre' => [],
        'app' => [],
        'app_post' => [],
        'route_pre' => [],
        'route' => [],
        'route_post' => [],
    ],
    'correlation' => [
        'enabled' => true,
        'header_name' => 'X-Correlation-Id',
    ],
    'request_id' => [
        'enabled' => false,
        'header_name' => 'X-Request-Id',
        'accept_from_upstream' => false,
        'max_length' => 128,
    ],
    'tracing' => [
        'enabled' => true,
    ],
    'metrics' => [
        'enabled' => true,
    ],
    'access_log' => [
        'enabled' => true,
    ],
    'debug' => [
        'endpoints' => [
            'enabled' => false,
        ],
        'allowlist' => ['127.0.0.1', '::1'],
        'token_sha256' => '',
        'paths' => [
            'enabled' => ['headers', 'modules', 'config', 'cache'],
        ],
        'config' => [
            'allowlist' => [],
        ],
    ],
    'maintenance' => [
        'enabled' => true,
        'retry_after_default_seconds' => 60,
    ],
    'proxy' => [
        'enabled' => false,
        'trusted_proxies' => [],
    ],
    'context' => [
        'enrich' => [
            'enabled' => true,
        ],
    ],
    'hosts' => [
        'enabled' => false,
        'allowed' => [],
    ],
    'security_headers' => [
        'enabled' => false,
        'x_content_type_options' => 'nosniff',
        'x_frame_options' => 'deny',
        'referrer_policy' => 'no-referrer',
        'permissions_policy' => '',
        'csp' => '',
    ],
    'https_redirect' => [
        'enabled' => false,
        'status' => 308,
        'allow_methods' => ['GET', 'HEAD'],
        'target_authority' => '',
    ],
    'cors' => [
        'enabled' => false,
        'allowed_origins' => [],
        'allowed_methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
        'allowed_headers' => [],
        'exposed_headers' => ['X-Correlation-Id', 'X-Request-Id'],
        'allow_credentials' => false,
        'max_age' => 600,
    ],
    'method_override' => [
        'enabled' => false,
        'allow_from_headers' => true,
        'allow_from_query' => false,
        'only_if_original_post' => true,
        'allowed_methods' => ['PUT', 'PATCH', 'DELETE'],
        'param_name' => '_method',
        'header_name' => 'X-Http-Method-Override',
    ],
    'negotiation' => [
        'enabled' => false,
        'supported' => ['json', 'html'],
        'default' => 'json',
        'allow_query_param' => true,
        'query_param_name' => '_format',
        'strict_accept' => false,
    ],
    'request' => [
        'max_body_bytes' => 1048576,
        'json' => [
            'enabled' => true,
            'max_depth' => 32,
        ],
        'form' => [
            'enabled' => false,
            'max_fields' => 1024,
            'max_depth' => 16,
        ],
    ],
]
```

Important config rules:

- `http.factory` is `external` by default and accepts only `external`, `nyholm`, `guzzlehttp`, `laminas`, or `slim`; installed packages never determine the choice implicitly.
- `http.middleware.<slot>` contains manually appended middleware class-string service ids, not replacements for Foundation `TagRegistry` registrations. All nine lists default to `[]`.
- `http.correlation.enabled=true` enables the completed-response correlation header; `http.correlation.header_name=X-Correlation-Id` is the default header name. Kernel owns the correlation identity.
- `http.request_id.enabled=false` by default; enabling it activates HTTP request identity preparation and completed-response request-id header application, independently of correlation response-header enablement.
- `http.request_id.header_name=X-Request-Id` is the default configured request-id header name used for both upstream acceptance and response-header application.
- `http.request_id.accept_from_upstream=false` by default; enabling it requires an explicitly trusted ingress boundary.
- `http.request_id.max_length=128` by default and must be an integer within the inclusive range `26..128`, measured in bytes for accepted upstream identifiers.
- `http.request_id.enabled` controls request identity preparation and response-header application only. It does not activate middleware, change declarative service registrations, alter middleware ordering, or introduce an additional reset lifecycle.
- `http.tracing.enabled=true` controls inbound `TraceContextMiddleware` participation, the optional `http.request` span, and the independent `http.cors`, `http.method_override`, and `http.negotiation` decision spans.
- `http.metrics.enabled=true` and `http.access_log.enabled=true` independently control request-level completion observability, HTTPS redirect-decision observations, maintenance-decision observations, CORS-decision observations, method override decision observations, content negotiation decision observations, and debug-decision observations. Ordinary system-endpoint counters are controlled only by `http.metrics.enabled`.
- `http.debug.endpoints.enabled=false` by default; activation does not change middleware participation or declarative service registration.
- `http.debug.allowlist` defaults to `['127.0.0.1', '::1']` and accepts at most 64 unique canonical IPv4 or IPv6 addresses using the existing trusted-proxy normalization policy. CIDRs, wildcards, hostnames, ports, duplicates, and noncanonical spellings are invalid. An empty list denies all clients.
- `http.debug.token_sha256=''` by default; a non-empty digest must contain exactly 64 lowercase hexadecimal characters.
- `http.debug.paths.enabled` defaults to `['headers', 'modules', 'config', 'cache']`; only unique names from that list are valid. An empty list denies every recognized eligible operation.
- `http.debug.config.allowlist=[]` by default; it accepts at most 64 unique logical key prefixes. Both prefixes and requested paths use a lowercase root matching `[a-z][a-z0-9_]{0,63}`, followed by zero or more dot-separated segments matching `[A-Za-z_][A-Za-z0-9_]{0,63}`, with a total limit of 256 bytes. An entry authorizes only its exact key and dot-separated descendants. An empty list denies config diagnostics.
- Invalid debug policy values are rejected even when debug endpoints are disabled. Configuration changes require booting the runtime with the intended effective configuration.
- `http.maintenance.enabled=true` by default; it controls target-local maintenance middleware participation independently of the application-local runtime flag.
- `http.maintenance.retry_after_default_seconds=60` by default and must be an integer within the inclusive range `1..86400`. A valid public message may supply an explicit retry-delay override within the same range.
- `http.proxy.enabled=false` by default; `http.proxy.trusted_proxies` is an empty list of trusted immediate-peer IP/CIDR entries.
- `http.context.enrich.enabled=true` enables bounded request-derived enrichment through existing `ContextKeys`.
- `http.hosts.enabled=false` by default; `http.hosts.allowed` is an empty host allowlist.
- `http.security_headers.enabled=false` by default; enabling it activates canonical security-header application through `HttpResponseFinalizer`, independently of middleware participation.
- `http.https_redirect.enabled=false` by default; enabling it activates tagged HTTPS redirect participation.
- `http.https_redirect.status=308` by default and accepts only integer `307` or `308`.
- `http.https_redirect.allow_methods=['GET', 'HEAD']` by default and accepts only unique supported canonical uppercase methods. An empty list permits no redirects.
- `http.https_redirect.target_authority` defaults to an empty string and requires an explicitly configured canonical authority when redirect is enabled.
- `http.cors.enabled=false` by default; enabling it activates tagged CORS participation and invocation-local CORS response finalization.
- `http.cors.allowed_origins=[]` by default; only explicitly admitted canonical serialized origins or the supported wildcard policy authorize Origin-bearing requests.
- `http.cors.allowed_methods=['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']` by default; methods must use their exact canonical uppercase representation without duplicates.
- `http.cors.allowed_headers=[]` by default; every requested preflight header name requires explicit membership in this allowlist.
- `http.cors.exposed_headers=['X-Correlation-Id', 'X-Request-Id']` by default; configured names are validated and normalized to ASCII lowercase.
- `http.cors.allow_credentials=false` by default; credentials cannot be enabled together with wildcard origin admission.
- `http.cors.max_age=600` by default and must be an integer within the inclusive range `0..86400`.
- `http.method_override.enabled=false` by default; enabling it activates tagged method override participation independently of both body parsers.
- `http.method_override.allow_from_headers=true` and `http.method_override.allow_from_query=false` by default; disabling both sources permits no override.
- `http.method_override.only_if_original_post=true` by default; disabling the restriction admits only the exact original methods `POST`, `PUT`, `PATCH`, and `DELETE`.
- `http.method_override.allowed_methods=['PUT', 'PATCH', 'DELETE']` by default; only unique canonical uppercase values from that set are valid. An empty list denies all override targets.
- `http.method_override.param_name=_method` by default and must match `\A[A-Za-z_][A-Za-z0-9_-]{0,63}\z`.
- `http.method_override.header_name=X-Http-Method-Override` by default and must be a valid ASCII HTTP field-name token of `1..128` bytes.
- `http.negotiation.enabled=false` by default; enabling it activates tagged content negotiation independently of request-context enrichment and both body parsers.
- `http.negotiation.supported=['json', 'html']` by default; the configured list must be non-empty, contain unique exact lowercase supported formats, and preserve its declared preference order.
- `http.negotiation.default=json` by default and must be an exact member of the configured supported-format list.
- `http.negotiation.allow_query_param=true` by default; an exact supported query format takes precedence over Accept when query participation is enabled.
- `http.negotiation.query_param_name=_format` by default and must match `\A[A-Za-z_][A-Za-z0-9_-]{0,63}\z`.
- `http.negotiation.strict_accept=false` by default; malformed or unsuccessful evaluation of present Accept selects the configured default unless strict mode is enabled. Absent Accept selects the configured default independently of strict mode.
- `http.request.max_body_bytes=1048576` by default; the validated shared byte budget must be from `1` to `16777216`. Request-body size admission and both body parsers consume the same effective value.
- `http.request.json.enabled=true` enables eligible JSON parsing through `JsonBodyParserMiddleware`; `http.request.json.max_depth=32` by default and must be from `1` to `512`.
- `http.request.form.enabled=false` by default; enabling it activates eligible URL-encoded form parsing through `FormBodyParserMiddleware` after the JSON parser, independently of JSON and CORS enablement.
- `http.request.form.max_fields=1024` by default and must be an integer within the inclusive range `1..4096`.
- `http.request.form.max_depth=16` by default and must be an integer within the inclusive range `1..32`.
- Unknown configuration keys, invalid values, and reserved `@*` directives are rejected through the existing Phase B configuration rules and canonical `ConfigValidator`. HTTP-owned policies enforce additional semantic header, host, proxy, CORS, HTTPS redirect, method override, and content negotiation constraints. CORS semantic validation and parser constructor validation apply independently of feature enablement. HTTPS redirect, method override, and content negotiation policies validate their semantic configuration whenever resolved, independently of their enablement. Selected middleware, including explicitly appended disabled middleware, resolves mandatory shared policies during pipeline construction before HTTP UnitOfWork execution; unselected policies do not require eager resolution solely for semantic validation.
- No `http.middleware.auto.*` flags, optional concrete implementation class defaults, application routing declarations, route-specific middleware selection, or transport adapter configuration belongs to the HTTP middleware composition policy.

The twelve implemented baseline `system_pre` registrations, in canonical priority order, are:

- `TraceContextMiddleware` — `940`, `['toggle' => 'http.tracing.enabled']`.
- `MaintenanceMiddleware` — `910`, `['toggle' => 'http.maintenance.enabled']`.
- `TrustedProxyMiddleware` — `890`, `['toggle' => 'http.proxy.enabled']`.
- `RequestContextMiddleware` — `880`, `['toggle' => 'http.context.enrich.enabled']`.
- `TrustedHostMiddleware` — `870`, `['toggle' => 'http.hosts.enabled']`.
- `HttpsRedirectMiddleware` — `860`, `['toggle' => 'http.https_redirect.enabled']`.
- `CorsMiddleware` — `850`, `['toggle' => 'http.cors.enabled']`.
- `RequestBodySizeLimitMiddleware` — `840`, unconditional metadata `[]`.
- `MethodOverrideMiddleware` — `830`, `['toggle' => 'http.method_override.enabled']`.
- `ContentNegotiationMiddleware` — `820`, `['toggle' => 'http.negotiation.enabled']`.
- `JsonBodyParserMiddleware` — `810`, `['toggle' => 'http.request.json.enabled']`.
- `FormBodyParserMiddleware` — `800`, `['toggle' => 'http.request.form.enabled']`.

These are declarative registrations, not the effective enabled middleware count. Conditional participation follows the validated target-local configuration.

`ConfigKernel` Phase B supplies the validated target-local `http` subtree to canonical declarative DI through `ContainerDefinitionContext`.

Unimplemented catalog reservations do not participate as executable middleware registrations. Implemented optional middleware owners contribute their own declarative service definitions and tags under their applicable module activation policies.

The canonical HttpApp matching and final dispatch roles participate through effective module composition, not manual defaults or independent HTTP feature toggles.

## Maintenance middleware

`MaintenanceMiddleware` provides application-root-local HTTP maintenance short-circuiting through the shared immutable `MaintenanceStateStore`.

It participates in `http.middleware.system_pre` at priority `910`, after `TraceContextMiddleware` and before trusted-proxy, request-context enrichment, trusted-host, HTTPS redirect, CORS admission, and request-body processing.

Tagged participation is controlled by `http.maintenance.enabled`, which defaults to `true`. The feature toggle does not itself activate maintenance.

Disabled maintenance middleware also delegates without accessing runtime state when explicitly included through a manual append list. Same-slot tagged and manual participation is deduplicated by the canonical middleware stack builder.

### Runtime activation and state

Maintenance activation is determined from the current application-local runtime flag on each participating request.

`MaintenanceStateStore` resolves the application root through the existing Kernel-owned `RuntimePathContext` and uses the fixed paths:

```text
var/maintenance/enabled
var/maintenance/message.json
var/maintenance/maintenance.lock
```

- `enabled` is the regular activation flag. Its presence activates maintenance; existing regular flag contents are not interpreted. Newly published flags contain zero bytes.
- `message.json` is the optional public maintenance message.
- `maintenance.lock` is the persistent Foundation scoped-lock anchor shared by cooperating HTTP and CLI operations.

The state store reuses Foundation `ScopedFileLock` and stable JSON primitives. Runtime state paths are not configurable and are not resolved relative to the current working directory.

The application root must be an existing accessible directory identified by a fully qualified absolute local path. The runtime state directory must be operator-controlled, and its `var` and `var/maintenance` components must be real directories, not symlinks. Participating HTTP and CLI processes require compatible filesystem permissions for directory inspection, optional message reading, and read/write opening of the shared lock anchor.

Runtime activation is shared by participating web and api targets using the same application root and filesystem. Each target independently controls static middleware participation through its effective `http.maintenance.enabled` configuration.

The runtime flag does not suspend CLI command execution or Worker processing.

Runtime maintenance mutations do not require `config:compile`, container rebuilding, or application process restart. The `var/maintenance` fingerprint exclusion and existing Kernel artifact ownership must be preserved. The configured artifact cache directory must not overlap the maintenance runtime state directory.

### Public maintenance message

The optional message uses the version-1 JSON object schema:

```json
{
  "schemaVersion": 1,
  "message": "Scheduled maintenance.",
  "retryAfterSeconds": 300
}
```

`schemaVersion` must be integer `1`, and `message` must be a string. Both fields are required. `retryAfterSeconds` is optional and must be omitted when no explicit retry-delay override is supplied.

The message must contain non-empty valid UTF-8 text of at most 1024 bytes without control characters, Unicode line separators, or leading/trailing whitespace.

An explicit retry delay must be an integer within the inclusive range `1..86400`.

Unknown fields, duplicate object keys, unsupported schema versions, invalid field types, malformed JSON, and JSON input exceeding 8192 bytes are rejected.

The message is serialized through canonical Foundation stable JSON encoding.

Maintenance message text is intentionally public HTTP response content. It must not contain secrets, credentials, personal data, internal paths, or other sensitive values.

### Maintenance response and liveness bypass

Confirmed inactive maintenance delegates to the downstream handler without maintenance-decision observations.

Active maintenance short-circuits ordinary requests before subsequent request-processing middleware and terminal system-endpoint dispatch, including downstream HTTPS redirect processing.

The maintenance response has:

- HTTP status `503`;
- `Content-Type: text/plain; charset=utf-8`;
- `Cache-Control: no-store`;
- `Retry-After` containing the selected retry delay in decimal seconds;
- the validated public message followed by exactly one LF, or `Service Unavailable` followed by exactly one LF.

A valid message with an explicit `retryAfterSeconds` overrides `http.maintenance.retry_after_default_seconds`. A valid message without an override uses the configured default.

The exact `HEAD` request method returns an empty body with the same status and headers.

A missing, malformed, oversized, unreadable, or otherwise invalid optional message uses the generic response and configured default retry delay without deactivating maintenance.

Unavailable maintenance state fails closed using the same generic response and retry delay, rather than assuming inactive state.

The only automatic bypass is the exact case-sensitive comparison of the original PSR-7 URI `getPath()` value against `SystemRouteTable::ALIVE_PATH` (`/_alive`). Maintenance does not invoke `ReservedPathMatcher` or normalize the path. Query strings do not affect this comparison. Missing or repeated leading slashes, trailing slashes, additional segments, different casing, percent-encoded substitutes, and debug paths do not receive an automatic bypass.

The exact liveness bypass remains available when maintenance state is unavailable. It delegates exactly once to the downstream handler and returns its response unchanged or propagates its original Throwable.

Maintenance does not implement the liveness endpoint or guarantee its response status.

If subsequent middleware delegates an exact `GET /_alive` request to the terminal handler, the canonical liveness endpoint returns HTTP `200` with body `ALIVE`. The maintenance bypass applies independently of the request method and does not bypass unrelated downstream HTTP policies.

Unsupported methods using the exact liveness path retain maintenance bypass eligibility but remain unmatched by terminal dispatch. Terminal matcher normalization does not expand maintenance bypass eligibility.

Successfully returned maintenance responses remain subject to applicable post decorators and canonical `HttpKernel` correlation, request-id, CORS, and security-header finalization. When maintenance short-circuits before enabled CORS admission, the invocation-local CORS state remains undecided and finalization grants no owned Access-Control response headers. A successfully finalized `503` response retains the canonical `handled_error` outcome.

Response-construction and mutation failures retain the existing outermost error-boundary and Kernel Throwable precedence. Maintenance does not introduce another error pipeline, ContextStore mutation boundary, UnitOfWork, or reset operation.

### Maintenance commands

Maintenance commands are contributed through `HttpConsoleServiceProvider`, declared in installed `extra.coretsia.consoleProviders` metadata with `availability: installed-project`.

The normal Console source host admits this contribution while the owning `platform.http` package remains physically installed with valid module metadata.

Maintenance commands have project scope, empty effective target applicability, and no execution-target selector. They are available independently of Web/API project membership, HTTP runtime-module enablement, successful Web/API module-plan resolution, or Console HTTP runtime-module exclusions.

`HttpServiceProvider` owns the native HTTP runtime graph and does not register maintenance CLI commands. Console maintenance contribution does not enable `platform.http` in the Console runtime plan.

Run the commands through the canonical CLI launcher from the application root:

```bash
php coretsia maintenance:enable
php coretsia maintenance:enable --message="Scheduled maintenance."
php coretsia maintenance:enable --message="Scheduled maintenance." --retry-after=300
php coretsia maintenance:status --format=json
php coretsia maintenance:disable
```

`HttpConsoleServiceProvider` supplies a dedicated command-side `MaintenanceStateStore` service under the package-internal identity `platform.http.console.maintenance-state-store`.

The native HTTP runtime binding remains owned by `HttpServiceProvider`.

Both service identities use the same authoritative application root, canonical maintenance state directory, state files, and Foundation `ScopedFileLock` boundary. Separate container service identities do not establish a second physical maintenance state store or locking policy.

Command availability and execution are independent of HTTP middleware feature enablement and do not require executable HTTP response factories.

Project-scoped maintenance commands appear in unfiltered CLI listings and are omitted from target-filtered listings.

`maintenance:enable` accepts the optional non-repeatable `--message` and `--retry-after` options. `--retry-after` is allowed only together with `--message` and must contain a canonical positive decimal integer in `1..86400`, without signs, leading zeroes, whitespace, fractions, or exponent notation.

The maintenance commands accept no positional arguments or target overrides such as `--target`.

Do not supply sensitive values through command-line message arguments because shell history and process inspection may expose them.

Successful enablement and disablement return exit code `0` with the respective structured payload:

```json
{"enabled":true}
```

```json
{"enabled":false}
```

The status payload contains:

- `enabled`: the current runtime flag state;
- `message_state`: `ignored` when inactive, or `absent`, `valid`, or `invalid` when active;
- `retry_after_seconds`: present only when an active valid message supplies an explicit retry delay.

Status reports runtime activation, not effective middleware participation for any individual HTTP target. It does not expose public message contents or filesystem paths.

Inactive state and active state with an absent or valid message return exit code `0`. Active state with an invalid message returns exit code `1` while retaining the structured status payload. Unavailable state returns exit code `1` and a fixed safe diagnostic instead of a fabricated status snapshot.

Structured JSON outputs remain inside the canonical `coretsia.cli-output@1` envelope.

Enable and disable operations are logically idempotent. Disablement removes the activation flag while retaining the optional message file. Enabling without a message removes a retained regular message file. Repeated identical enablement preserves existing flag and message files.

Filesystem operations may block while another cooperating operation holds an incompatible scoped lock. A reported operation failure does not guarantee rollback of already completed filesystem mutations. Check `maintenance:status` after an unsuccessful state-changing command.

Maintenance state is local to cooperating processes using the same application root and filesystem. It does not provide distributed state synchronization or crash-transactional durability.

Canonical maintenance execution and state boundaries are governed by the [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md).

## HTTPS redirect middleware

`HttpsRedirectMiddleware` provides optional HTTP-to-HTTPS redirects through the immutable shared `HttpsRedirectPolicy`.

It participates in `http.middleware.system_pre` at priority `860`, after maintenance, trusted-proxy, request-context, and trusted-host processing, and before CORS admission and request-body processing. Tagged participation is controlled by `http.https_redirect.enabled`. A maintenance response short-circuit prevents HTTPS redirect execution.

The middleware also respects disabled policy behavior when explicitly included through a manual append list. Same-slot tagged and manual participation is deduplicated by the canonical middleware stack builder.

Only the effective `http` scheme and explicitly allowed request methods are eligible for redirection.

When proxy participation is enabled, the middleware consumes the canonical request-local metadata supplied by `TrustedProxyMiddleware`. Missing or invalid metadata falls back to the direct PSR-7 URI scheme. Redirect decisions do not depend on ContextStore enrichment.

Supported redirect statuses are `307` and `308`. The method allowlist accepts `GET`, `HEAD`, `POST`, `PUT`, `PATCH`, `DELETE`, and `OPTIONS` as unique canonical uppercase values.

The destination authority must be configured explicitly. It accepts canonical DNS names, IPv4 addresses, bracketed IPv6 addresses, and optional explicit ports through the existing trusted-host authority grammar.

For example, override the following values in the target-local `http` configuration subtree:

```php
[
    'https_redirect' => [
        'enabled' => true,
        'status' => 308,
        'allow_methods' => ['GET', 'HEAD'],
        'target_authority' => 'secure.example:8443',
    ],
]
```

Location uses the configured authority and the original encoded request path and query. Empty paths become `/`. Request userinfo, fragments, source ports, and request-derived authorities are not copied into Location.

Malformed encoded URI components, raw whitespace, control characters, non-ASCII bytes, backslashes, and ambiguous path prefixes cause the redirect to be skipped.

A completed redirect response bypasses downstream request handling, including CORS admission and request-body processing. Skipped decisions delegate to the downstream handler. Response construction failures retain canonical HTTP error-boundary behavior. A redirect returned before enabled CORS admission remains an undecided CORS response and does not receive owned CORS grant headers.

HTTPS redirect eligibility and authority validation remain governed by [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md).

## CORS middleware

`CorsMiddleware` provides deterministic cross-origin admission through the mandatory shared immutable `CorsPolicy`.

It participates in `http.middleware.system_pre` at priority `850` with exact metadata `['toggle' => 'http.cors.enabled']`, after maintenance, trusted-proxy, request-context, trusted-host, and HTTPS redirect processing, and before request-body admission and parsing.

CORS is disabled by default. Explicit manual participation through `http.middleware.system_pre` does not override policy enablement. A manually appended disabled `CorsMiddleware` delegates the unchanged request without inspecting Origin, requiring invocation-local CORS state, or emitting CORS decision observations.

### Origin and request admission

The complete CORS configuration is structurally validated through the canonical `ConfigValidator`. `CorsPolicy` additionally validates origin syntax, methods, header names, collection limits, duplicates, and wildcard/credentials invariants during construction, including when CORS is disabled.

Explicit origins use exact canonical serialized ASCII HTTP(S) origins, such as:

```text
https://client.example
https://client.example:8443
```

Origin validation reuses `TrustedHostPolicy` authority validation. Origins must not contain userinfo, paths, query strings, fragments, whitespace, or explicit default ports.

The serialized opaque origin `null` requires its own explicit allowlist entry. A wildcard `*` must be the sole origin entry, cannot authorize `null`, and cannot be combined with credentials.

An empty origin allowlist blocks every Origin-bearing request.

Preflight admission requires the original transport method `OPTIONS`, an Origin header, and an Access-Control-Request-Method header. The requested method must be supported and explicitly allowed. Every requested Access-Control-Request-Headers name must belong to `http.cors.allowed_headers`; no Fetch-safelisted header name is implicitly exempted.

Requested header names are validated, normalized to ASCII lowercase, deduplicated case-insensitively, and ordered deterministically.

Non-preflight admission validates the original request method against `http.cors.allowed_methods` without applying the requested preflight header allowlist to the complete actual request-header collection.

Ordinary OPTIONS requests without Access-Control-Request-Method use non-preflight admission. Origin-less requests delegate normally without completing an admission decision.

CORS admission is not authentication, authorization, CSRF protection, or transport security.

### Preflight and final-response application

An admitted preflight constructs a bodyless HTTP `204` response through the selected PSR-17 response and stream factories. It does not execute downstream request-body size admission, method override, content negotiation, JSON parsing, URL-encoded form parsing, application matching, or terminal handling. Applicable outer response decorators retain their ordinary execution semantics.

Higher-priority maintenance, trusted-host, and HTTPS redirect middleware may return or fail before CORS admission. An earlier `204` response does not establish successful preflight admission.

Blocked admission throws `CorsBlockedException::blocked()`. The existing `HttpExceptionMapper` provides its canonical HTTP `403` descriptor; a selected compatible Problem Details boundary owns error-response construction.

When CORS is enabled, `HttpKernel` prepares a fresh invocation-local `CorsRequestState` before the entire PSR-15 pipeline and supplies it through the reserved `coretsia.http.cors_state` request attribute.

`CorsMiddleware` records completed decisions and removes the internal handoff attribute before downstream application processing. `HttpKernel` retains the same state object for final-response application.

The CORS middleware does not mutate Access-Control response headers or Vary. `HttpResponseFinalizer` exclusively owns CORS-required response-header mutations after the entire pipeline returns. Other response owners may contribute their applicable representation-dependent Vary dimensions before HTTP finalization.

The finalizer removes existing owned CORS response headers and applies only the completed allowed decision. Non-preflight grants remain applicable to canonical error responses returned after successful admission. Preflight grants apply only when the returned response retains status `204`.

Undecided and blocked requests receive no owned CORS grants. Vary merging remains cache-correct even when admission has not completed.

Completed non-preflight decisions vary on Origin. Completed preflight decisions vary on Origin, Access-Control-Request-Method, and Access-Control-Request-Headers. Undecided original OPTIONS requests use the conservative preflight Vary profile; other undecided requests use the Origin profile.

`HttpResponseFinalizer` delegates Vary field-value validation and merging to Foundation `Coretsia\Foundation\Http\Header\VaryHeaderMerger::merge()`, supplying the actual existing Vary field-value array or `null` for an absent header, together with the HTTP-owned required CORS dimensions.

Existing valid Vary tokens retain their first-occurrence casing and order and are deduplicated case-insensitively. Missing required dimensions are appended in the supplied order. An existing wildcard or malformed Vary value, including a present empty field-value array, produces the fixed `Vary: *` representation.

The shared Foundation mechanism preserves applicable Problem Details Accept dimensions together with other valid existing dimensions. HTTP retains ownership of CORS dimension selection, response mutation, finalization order, and failure semantics.

Disabled CORS performs no CORS-owned response-header removal, application, or Vary mutation.

Finalization does not independently re-evaluate CORS admission or infer admission from a returned status. CORS state remains invocation-local, not a ContextStore entry, shared DI service, routing handoff, or reset contribution.

See the [CORS guide](https://github.com/coretsia/monorepo/blob/main/docs/guides/cors.md) and the [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md) for the exact configuration, admission, response-header, Vary, and failure contracts.

## Method override middleware

`MethodOverrideMiddleware` provides opt-in deterministic HTTP method replacement through the mandatory shared immutable `MethodOverridePolicy`.

It participates in `http.middleware.system_pre` at priority `830` with exact metadata `['toggle' => 'http.method_override.enabled']`, after maintenance, trusted ingress, HTTPS redirect, CORS admission, and request-body size admission, and before content negotiation, both body parsers, and application matching. Earlier responses and Throwables retain their ordinary precedence.

Method override is disabled by default. Declarative registration is independent of enablement. A manually appended disabled middleware delegates the unchanged request without source inspection or decision observations; same-slot tagged and manual participation is deduplicated.

`HttpServiceProvider` declares the shared policy through `HttpServiceFactory::methodOverridePolicy()` and supplies the middleware's mandatory shared CORS and HTTPS redirect policies and existing observability dependencies. Selected middleware, including disabled manual participation, resolves those policies before HTTP UnitOfWork execution. HTTPS redirect semantic validation applies whenever its shared policy is resolved, even if redirect participation is disabled. Source and compiled containers preserve equivalent definitions and shared policy identities.

### Enablement and supported sources

For header-only override, merge the following values into the target-local `http` configuration subtree, preserving existing application-owned configuration:

```php
[
    'method_override' => [
        'enabled' => true,
        'allow_from_headers' => true,
        'allow_from_query' => false,
        'only_if_original_post' => true,
        'allowed_methods' => ['PUT', 'PATCH', 'DELETE'],
        'param_name' => '_method',
        'header_name' => 'X-Http-Method-Override',
    ],
]
```

For an eligible POST request, a single `X-Http-Method-Override: PATCH` header selects PATCH for downstream matching when the target is allowed and earlier-admission preservation checks succeed.

Query-source participation requires explicitly setting `allow_from_query` to `true`. Set `allow_from_headers` to `false` if only the query source is intended; for example, a POST request with `?_method=DELETE` selects DELETE under the same target-policy constraints. Set `http.method_override.enabled` to `false` to disable the feature, including manually appended middleware. Prepare the intended target and restart its runtime after configuration changes. Do not edit package defaults or register another middleware instance.

Query-based tunneling changes the effective method through a URL parameter and must be explicitly assessed against URL exposure, intermediary behavior, and application authorization and CSRF policies. Header-only or query-only operation does not establish authentication, authorization, CSRF protection, or transport security.

### Source resolution and request replacement

Only exact original POST is eligible by default. With `only_if_original_post=false`, the eligible original methods are limited to POST, PUT, PATCH, and DELETE. Ineligible requests do not inspect override sources.

The header source requires exactly one non-empty string field value; repeated, combined, malformed, whitespace-containing, or unsupported values are rejected. The query source consumes only the original encoded URI query through the package-internal `SingleQueryParameterReader` shared with content negotiation, bounded to `8192` bytes and `1024` ampersand-separated segments including empty segments. It decodes inspected names and the selected override value exactly once, rejects duplicate or bracketed override parameters, malformed encoding in inspected names or selected values, and missing or empty selected values. Unrelated parameter values remain undecoded. Neither source reads the request body, parsed-body data, superglobals, or PSR-7 parsed query parameters.

Accepted target tokens contain only `1..16` ASCII alphabetic bytes and are normalized to uppercase before exact target-allowlist membership. Every present enabled source must be valid. Equal normalized targets produce one decision; conflicting targets or malformed enabled sources fail without implicit precedence. No present enabled source, an ineligible original method, or an accepted target equal to the original method requires no method replacement.

### Preserve earlier admission decisions

- With enabled CORS and an Origin header, the accepted target must also satisfy the shared `CorsPolicy::allowsMethod()` membership check. The original transport method has already been admitted by CORS.
- With enabled HTTPS redirect, the shared `HttpsRedirectPolicy::effectiveScheme()` resolves the original request's effective scheme using canonical proxy metadata or the direct URI scheme. If it is `http`, a target selected by `HttpsRedirectPolicy::allowsMethod()` is rejected.
- Failed preservation checks throw `InvalidMethodOverrideException::invalid()` before request mutation or downstream delegation. Method override does not repeat CORS admission or construct redirect responses. Completed allowed CORS admission remains authoritative for final response headers, including canonical handled-error responses.

Successful method replacement uses exactly one immutable `withMethod()` call and delegates once. The URI, request target, headers, query parameters, server parameters, cookies, attributes, uploaded files, parsed body, and body stream remain intact; the configured override header and encoded query parameter are not removed or rewritten. The effective method is used by downstream middleware and application matching; `HttpKernel` retains original transport method classification for request-level spans, counters, and access logs. No new routing handoff, ContextStore access, reset contribution, or UnitOfWork ownership is introduced.

Invalid decisions use the existing HTTP-owned mapper and the canonical HTTP `400` descriptor. A selected compatible Problem Details boundary adapts the descriptor and constructs an ordinary JSON, HTML, or status-only error response according to its configured renderer availability and selection policy; otherwise the exception propagates through canonical fatal completion. Unexpected infrastructure failures and downstream Throwables retain their original classification.

Exact configuration, source limits, admission preservation, and immutable replacement rules remain governed by the [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md#method-override-policy-must), [HTTP Middleware Catalog SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-catalog.md), and [ADR-0045: Method override middleware](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0045-method-override-middleware.md).

## Content negotiation middleware

`ContentNegotiationMiddleware` provides opt-in deterministic preferred response-format selection through the mandatory shared immutable `ContentNegotiationPolicy`.

It participates in `http.middleware.system_pre` at priority `820` with exact metadata `['toggle' => 'http.negotiation.enabled']`, after maintenance, trusted ingress, HTTPS redirect, CORS admission, request-body size admission, and applicable method override, and before both body parsers and application matching. Earlier responses and Throwables retain their ordinary precedence.

Content negotiation is disabled by default. Declarative registration is independent of enablement. A manually appended disabled middleware delegates the unchanged request without source inspection, context publication, or decision observations; same-slot tagged and manual participation is deduplicated.

`HttpServiceProvider` declares the shared policy through `HttpServiceFactory::contentNegotiationPolicy()` and supplies the middleware's mandatory shared context writer and existing observability dependencies. Selected middleware, including disabled manual participation, resolves and validates its policy before HTTP UnitOfWork execution. Source and compiled containers preserve equivalent definitions and shared dependency identities.

### Enablement and supported formats

To enable content negotiation, merge the following values into the target-local `http` configuration subtree, preserving existing application-owned configuration:

```php
[
    'negotiation' => [
        'enabled' => true,
        'supported' => ['json', 'html'],
        'default' => 'json',
        'allow_query_param' => true,
        'query_param_name' => '_format',
        'strict_accept' => false,
    ],
]
```

The supported-format list contains only unique exact lowercase `json` and `html` values, in the configured preference order. The configured default must belong to that list.

With the configuration above:

- `?_format=html` selects `html` independently of Accept.
- `Accept: text/html` selects `html` when no valid supported query selection takes precedence.
- `Accept: application/json` selects `json` when no valid supported query selection takes precedence.
- Absent Accept or unsuccessful lenient Accept evaluation selects the configured default when no valid supported query selection takes precedence.

Set `http.negotiation.allow_query_param` to `false` for Accept-only selection, or set `http.negotiation.strict_accept` to `true` to reject malformed or unsuccessful evaluation of present Accept instead of applying lenient fallback.

Set `http.negotiation.enabled` to `false` to disable the feature, including manually appended middleware. Prepare the intended target and restart its runtime after configuration changes. Do not edit package defaults or register another middleware instance.

### Source resolution and format selection

A valid supported query selection takes precedence over Accept. The query source consumes only the original encoded URI query through the bounded package-internal `SingleQueryParameterReader` shared with method override. Disabled query participation does not inspect the URI query.

Query values must exactly match a configured supported format. Absent, malformed, ambiguous, or unsupported query values fall through to Accept evaluation rather than independently causing strict rejection.

`ContentNegotiationPolicy` delegates bounded Accept media-range parsing and candidate-quality evaluation to Foundation `Coretsia\Foundation\Http\Negotiation\AcceptMediaTypeSelector::select()`, supplying separate PSR-7 header field values and the ordered candidate map derived from the validated supported-format list.

The shared Foundation evaluator owns the fixed aggregate limits of `128` field values, `8192` bytes including logical comma separators, and `128` comma-separated segments including empty segments. Media-range parsing preserves quoted parameter semantics and rejects malformed input without partially accepting an invalid collection.

HTTP retains ownership of candidate definitions, query precedence, configured defaults, strict rejection, and canonical response-format publication.

The canonical format candidates are `application/json` without media parameters and `text/html` with UTF-8 charset. JSON structured syntax suffixes, including `application/problem+json`, are not implicit JSON aliases.

Matching exact media types take precedence over type wildcards and global wildcards. Matching media parameters determine specificity within the same media-range category. Equally specific duplicate matching ranges use the lowest quality. A more-specific zero-quality exclusion cannot be overridden by a less-specific wildcard.

The supported format with the highest positive effective quality wins. Equal qualities use the configured supported-format order, independently of header arrival order, the configured default, or cross-candidate specificity.

Absent Accept selects the configured default independently of strict mode. Malformed or unsuccessful evaluation of present Accept selects the default in lenient mode or throws `NotAcceptableException::notAcceptable()` in strict mode.

Canonical strict rejection prevents subsequent body parsing, application matching, action dispatch, and terminal handling. Completed allowed CORS admission remains authoritative for applicable final-response headers.

### Context publication and response representation

After successful enabled selection, `ContentNegotiationMiddleware` publishes exactly one `json` or `html` value through `ContextWriterInterface::set(ContextKeys::HTTP_RESPONSE_FORMAT, $format)` before delegating the unchanged request exactly once.

The existing `http_response_format` key is optional and remains unit-of-work-local. Its sole authorized semantic writer is `ContentNegotiationMiddleware`. Publication is independent of `http.context.enrich.enabled` and HTTP request identity preparation.

Disabled negotiation, earlier short-circuiting, and canonical strict rejection perform no negotiation context write. The middleware does not read, remove, snapshot, clear, or reset context. Successful canonical Kernel-owned reset clears the selected format through the existing Foundation `ContextStore`.

The selected format is a preferred response-format category, not an actual response representation. Negotiation does not convert downstream responses, override explicit application response mapping, change fixed terminal responses, or mutate response status, Content-Type, Vary, headers, or body.

The canonical `ProblemDetailsRendererSelector` is an authorized read-only consumer of the published response-format preference when both ordinary error renderers are enabled. Problem Details independently owns ordinary renderer availability, representation selection, bounded Accept fallback, status-only responses, and its applicable representation-dependent Accept Vary dimension.

HTTP negotiation does not directly select a Problem Details renderer, construct error responses, override renderer availability, or generate representation-dependent Vary on behalf of response owners.

The exact error representation policy is governed by the [Problem Details SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/problem-details.md).

Canonical strict rejection uses the existing HTTP-owned mapper and the HTTP `406` descriptor without publishing a successful response-format preference. A selected compatible Problem Details boundary constructs the normalized ordinary response according to its configured renderer availability; otherwise the exception propagates through canonical fatal completion.

Problem Details does not repeat strict negotiation. Unexpected request-access, context-publication, and downstream failures retain their original Throwable semantics.

Exact configuration, resource limits, source interpretation, Accept grammar, selection, and publication rules remain governed by the [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md#content-negotiation-policy-must), [HTTP Middleware Catalog SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-catalog.md), [Context Keys SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-keys.md), [Context Store SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-store.md), and [ADR-0046: Content negotiation middleware](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0046-content-negotiation-middleware.md).

## Request body admission and parsing

`RequestBodySizeLimitMiddleware` provides unconditional request-body size admission at priority `840`, before method override, content negotiation, and both body parsers. It validates applicable Content-Length and Transfer-Encoding constraints and verifies the actual PSR-7 body bytes rather than trusting the declared length.

`BoundedRequestBodyReader` is the shared package-internal implementation used by the size-admission middleware and both body parsers. All three consume the same effective `http.request.max_body_bytes` setting, which defaults to `1048576` bytes.

The reader uses bounded chunks of at most 8192 bytes and detects overflow using the configured byte budget plus one byte.

Accepted seekable streams retain their identity and original cursor position.

Non-seekable streams must arrive complete and unread. Before reading, `tell()` must succeed and report offset `0`. A non-zero cursor throws `BodyTooLargeException`; unavailable cursor information throws the fixed `RuntimeException('http-request-body-stream-invalid')` before reading or stream reconstruction.

Accepted non-seekable bodies are reconstructed through the selected PSR-17 stream factory and published through immutable PSR-7 request mutation.

Stream and factory infrastructure failures remain distinct from invalid body-format input. `RequestBodySizeLimitMiddleware` and `FormBodyParserMiddleware` preserve these infrastructure failures; `JsonBodyParserMiddleware` normalizes failures originating within its bounded reader call through `BadJsonException::invalid()`.

### JSON and URL-encoded form parsing

`JsonBodyParserMiddleware` participates conditionally at priority `810`, controlled by `http.request.json.enabled`, which defaults to `true`. It decodes eligible JSON media types within the shared byte budget and configured `http.request.json.max_depth` limit.

`FormBodyParserMiddleware` is the next sequential request-body parser, at priority `800` with exact metadata `['toggle' => 'http.request.form.enabled']`. It accepts `application/x-www-form-urlencoded` case-insensitively, with no parameters or exactly one supported UTF-8 charset parameter.

Both parsers use `BoundedRequestBodyReader`, preserve accepted raw request-body availability, and publish parsed data through immutable PSR-7 `withParsedBody()`. Application processing consumes the accepted representation through `ServerRequestInterface::getParsedBody()`.

JSON and form parsing have independent activation. Neither requires CORS enablement. A disabled parser remains a complete no-op when manually appended.

Admitted CORS preflight responses short-circuit before both parsers.

The form-parser package defaults are:

```php
[
    'request' => [
        'form' => [
            'enabled' => false,
            'max_fields' => 1024,
            'max_depth' => 16,
        ],
    ],
]
```

A consuming target can enable form parsing through its target-local `config/http.php` without changing the shared byte budget or JSON parser settings:

```php
[
    'request' => [
        'form' => [
            'enabled' => true,
        ],
    ],
]
```

### Deterministic URL-encoded decoding

The package-internal `UrlEncodedFormDecoder` owns field decoding. Supported syntax includes scalar fields, named nested maps, explicit numeric indexes, and terminal anonymous append notation.

For example:

```text
name=Coretsia&user[language]=en&tags[]=php&tags[]=http
```

The accepted parsed representation is:

```php
[
    'name' => 'Coretsia',
    'user' => [
        'language' => 'en',
    ],
    'tags' => ['php', 'http'],
]
```

Decoding splits literal ampersand-separated pairs at the first equals sign, validates percent escapes, decodes names and values exactly once, and converts `+` to ASCII space. Decoded names and values must be valid UTF-8 without NUL bytes. All leaf values remain strings.

The field-count limit counts submitted pairs before insertion. The depth limit counts bracket segments after the top-level name. Decoded field names are limited to 256 bytes, and numeric array indexes are limited to canonical values within `0..4095`.

Duplicate scalar fields, conflicting scalar/container assignments, duplicate explicit paths, malformed encoding, invalid bracket syntax, unsupported non-terminal anonymous append notation, and resource-limit violations are rejected instead of silently overwritten or truncated.

Invalid form input throws `BadFormException::invalid()` and maps to canonical HTTP `400`. Shared upstream body-size admission retains the existing `BodyTooLargeException` HTTP `413` mapping.

When the enabled JSON parser rejects a generic Content-Type envelope before form parsing, that failure retains the canonical `BadJsonException` classification. Form-specific Content-Type and decoding failures belong to `BadFormException`.

No invalid form input publishes partial parsed-body data or reaches downstream application handling.

Form parsing does not depend on PHP SAPI, native PHP POST parsing, `parse_str()`, `request_parse_body()`, `$_POST`, `$_FILES`, `max_input_vars`, or `max_input_nesting_level`.

Multipart parsing and uploaded-file normalization remain outside this package's scope.

Request-body parsing introduces no parser-specific spans, metrics, logs, ContextStore reads or writes, lifecycle hooks, reset ownership, or shared mutable request state.

The exact body-reader and parser admission contracts are governed by the [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md).

## Security-header finalization

`HttpResponseFinalizer` applies optional configured security headers after successful correlation and request-id finalization and applicable CORS header application and Vary merging, independently of middleware participation.

`SecurityHeadersPolicy` is its mandatory shared immutable configuration dependency. Security-header application does not occupy any of the nine middleware slots or require Problem Details module selection.

`SecurityHeadersPolicy` exposes an ordered map of configured non-empty header values when enabled. `HttpResponseFinalizer` applies these values in the following fixed mutation order:

1. `X-Content-Type-Options` — default configured value: `nosniff`.
2. `X-Frame-Options` — default configured value: `deny`.
3. `Referrer-Policy` — default configured value: `no-referrer`.
4. `Permissions-Policy` — default configured value: empty string.
5. `Content-Security-Policy` — default configured value: empty string.

Security headers are disabled by default.

For example, enable them through target-local HTTP configuration overrides:

```php
[
    'security_headers' => [
        'enabled' => true,
        'x_frame_options' => 'sameorigin',
        'referrer_policy' => 'strict-origin-when-cross-origin',
        'permissions_policy' => 'geolocation=()',
        'csp' => "default-src 'self'",
    ],
]
```

The effective merged configuration retains the remaining required defaults.

Supported frame options are `deny` and `sameorigin`, emitted as `DENY` and `SAMEORIGIN`.

Optional Permissions-Policy and CSP values accept empty strings. Non-empty values are limited to 4096 bytes of printable ASCII without leading or trailing whitespace.

Configured non-empty values replace matching existing response-header values case-insensitively through immutable PSR-7 `withHeader()` operations.

Empty optional settings preserve existing application-provided headers. A disabled policy does not perform security-header mutations.

The finalizer applies security headers to every successfully returned pipeline response, including ordinary responses, request-phase and post-decorator short-circuits, HTTPS redirects, returned maintenance responses, admitted CORS preflight responses, and mapped or emergency responses produced by the selected outermost error boundary.

Response status, body, Location, Content-Type, Cache-Control, and unrelated headers remain unchanged by security-header application.

The deterministic mutation sequence does not guarantee serialized PSR-7 header iteration or transport wire order.

Mutation failures propagate through the canonical HTTP fatal completion path. The finalizer does not synthesize fallback responses or execute another middleware traversal.

## HTTP request identity

`Coretsia\Platform\Http\RequestId\RequestIdPolicy` owns optional HTTP request identity preparation and final-response identity verification.

HTTP request identity is distinct from Kernel-owned correlation and UnitOfWork identities:

- `ContextKeys::REQUEST_ID` identifies the HTTP request when request identity preparation is enabled.
- `ContextKeys::CORRELATION_ID` carries the Kernel-owned correlation identity.
- `ContextKeys::UOW_ID` identifies the Kernel-owned UnitOfWork.

HTTP request identity does not replace or modify Kernel-owned identities. Disabling either HTTP identity-header policy does not disable the other policy or Kernel identity generation.

`HttpServiceProvider` registers one shared `RequestIdPolicy` through canonical Foundation declarative DI, independently of `http.request_id.enabled`. Both `HttpKernel` and `HttpResponseFinalizer` require the same policy instance as a mandatory non-nullable constructor dependency without a fallback or default instance.

The policy consumes mandatory `Coretsia\Contracts\Context\ContextWriterInterface` and `Coretsia\Contracts\Context\ContextAccessorInterface` dependencies, in that constructor order, followed by the explicitly selected Foundation `UlidGenerator` service through `IdGeneratorInterface`. Both context ports alias the same shared Foundation-owned `ContextStore` in source and compiled containers. `HttpServiceProvider` requires both ports and MUST NOT require the concrete store or redefine either binding. Changes to `foundation.ids.default` do not change HTTP request-id generation.

### Trusted upstream acceptance

Upstream request identifier acceptance is disabled by default.

Enabling `http.request_id.accept_from_upstream` requires an explicitly trusted ingress boundary that removes arbitrary client-supplied request-id headers or replaces them with owner-approved safe opaque identifiers.

Untrusted direct-client ingress must keep upstream acceptance disabled.

Header presence and identifier syntax do not establish upstream trust, semantic value safety, authenticated identity, or uniqueness. `RequestIdPolicy` does not perform per-request sender authentication, trusted-proxy detection, authorization, or authenticated identity resolution.

When request identity preparation is enabled:

- With upstream acceptance disabled, the policy generates an identifier without reading the configured request-id request header.
- With upstream acceptance enabled, the policy inspects the configured PSR-7 header through `ServerRequestInterface::getHeader()`.
- Exactly one valid string header value may be accepted.
- Missing or invalid upstream input is replaced by one locally generated Foundation ULID without rejecting the request solely because of the invalid identifier.
- A valid accepted identifier is preserved exactly and does not cause identifier generation.

Generated identifiers are canonical uppercase 26-character ULIDs.

### Identifier and header-name validation

The configured header name must be a non-empty ASCII HTTP header token of at most 128 bytes and match the following complete-name grammar case-insensitively:

```text
\A(?:[A-Za-z0-9]+-)*request-id\z
```

Unrelated HTTP header names and correlation-id header names are not accepted.

An accepted upstream identifier must have a byte length within the inclusive range `1..http.request_id.max_length` and match the following complete-value grammar without Unicode or case-insensitive matching modifiers:

```text
\A[A-Za-z0-9._-]+\z
```

Empty, multiple, non-string, comma-separated, whitespace-containing, control-character-containing, non-ASCII, oversized, or otherwise invalid effective header values are not accepted.

The policy does not assume a specific header-value array index, join multiple values, coerce non-string values, trim, normalize, decode, or change identifier case. Validation applies to effective PSR-7 header values, not original wire-level header bytes.

Generated identifiers must match the canonical ULID grammar:

```text
\A[0-7][0-9A-HJKMNP-TV-Z]{25}\z
```

The complete `http.request_id` configuration is structurally validated regardless of feature enablement. Semantic header-name and maximum-length validation also applies during policy construction when request identity preparation is disabled.

Invalid semantic configuration and invalid generator output fail deterministically using fixed safe reason tokens.

### Request identity ownership and preservation

`HttpKernel` invokes its mandatory shared `RequestIdPolicy::initialize()` after successful Kernel UnitOfWork begin and before the entire PSR-15 pipeline executes, including any selected outermost error boundary and post decorators.

The policy is invoked regardless of `http.request_id.enabled`. When disabled, `initialize()` immediately returns `null` without reading request headers, accessing either context port, or generating an identifier.

`RequestIdPolicy` is the sole authorized HTTP runtime writer of `ContextKeys::REQUEST_ID`. After successful enabled identity selection, it writes the selected identifier exactly once through `ContextWriterInterface` and returns that exact value to `HttpKernel`.

`HttpKernel` retains the selected identifier only in an invocation-local variable and passes it to `HttpResponseFinalizer`.

Subsequent middleware, terminal handlers, and lifecycle hooks must not modify, replace, or remove the selected identifier. The policy may read back only its own `ContextKeys::REQUEST_ID` through `ContextAccessorInterface` solely for final-response identity verification, as defined by the [Context Store SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-store.md). It MUST NOT read unrelated keys or change or remove the selected identifier during verification.

Other HTTP runtime context consumers use the appropriate contracts-level port for their authorized reads or mutations, without concrete store access.

Request identity preparation is not PSR-15 middleware and does not occupy any of the nine middleware slots. It cannot be bypassed by a request-phase or post-decorator short-circuit response.

When disabled, the policy does not read request headers, access either context port, generate an identifier, or apply a request-id response header. Application-owned response headers remain unchanged by the disabled request-id policy.

The normative configuration, trust, validation, lifecycle, and response-header requirements are defined in the [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md).

## HttpKernel and UnitOfWork lifecycle

`HttpKernel::handle()` accepts one `Psr\Http\Message\ServerRequestInterface` and coordinates at most one PSR-15 pipeline execution per invocation. The pipeline executes exactly once when Kernel UnitOfWork begin and pre-pipeline request preparation succeed. It calls `KernelRuntimeInterface::beginUnitOfWork('http')` before the pipeline and attempts one matching `afterUnitOfWork()` with the exact handle after HTTP completion. The Kernel owns hook execution, context lifetime, and reset; HTTP never registers a second reset pipeline or implements UnitOfWork internals.

The reusable global Pipeline and any admitted invocation-local route-specific Pipeline execute within the same canonical HttpKernel invocation and Kernel UnitOfWork.

Matched application responses, reserved-path terminal responses, and global or route-specific middleware short-circuits return through the existing global chain and canonical response-finalization boundary.

Invocation-local composition does not introduce another HttpKernel, independent HTTP completion observation, nested UnitOfWork, or reset lifecycle. Canonical reset discovery remains independent of the middleware selected or executed for an individual route.

The fixed completion sequence after successful begin, when request preparation, pipeline execution, and response finalization succeed, is:

```text
KernelRuntimeInterface::beginUnitOfWork('http')
  -> request-local Stopwatch start and optional http.request span start
  -> RequestIdPolicy::initialize() and invocation-local identity selection
  -> enabled CORS: prepare invocation-local CorsRequestState
  -> complete PSR-15 Pipeline::handle()
  -> HttpResponseFinalizer::finalize() with the selected request identifier and CORS state
  -> final HTTP status and outcome derivation
  -> optional request-local Stopwatch stop
  -> HttpRequestMetricsRecorder::record()
  -> HttpAccessLogWriter::write()
  -> HttpRequestSpanRecorder::finish()
  -> KernelRuntimeInterface::afterUnitOfWork() and Kernel-owned reset
  -> return finalized ResponseInterface or rethrow primary Throwable
```

`HttpKernel` retains the selected request identifier, invocation-local CORS state, response, Throwable, timing token, optional `SpanInterface` handle, and canonical method/status/outcome/duration only in invocation-local variables. HTTP-owned shared runtime services do not retain mutable request-local state. The selected request identifier and preferred response format, when independently published by their authorized HTTP owners, remain in the canonical Foundation-owned `ContextStore` until successful UnitOfWork reset. A valid Stopwatch token is stopped at most once; unavailable timing yields a safe integer zero duration.

A successfully finalized response with status below `400` is `success`; finalized `400..599` responses are `handled_error`, including normal short-circuits and responses returned by the outer error boundary. An uncaught request identity preparation, CORS state preparation, pipeline, or finalization Throwable is `fatal_error`, with fixed observability status `unknown` even if an intermediate response had been produced. Only the successfully finalized response supplies the final status. HTTP request-level observations use one bounded original transport method classification (`GET`, `HEAD`, `POST`, `PUT`, `PATCH`, `DELETE`, `OPTIONS`, `TRACE`, `CONNECT`, or `OTHER`), status, outcome, and non-negative duration. Method override does not replace that classification with the effective routing method.

Timing and optional observability failures are independently isolated and cannot replace the final response or earlier primary Throwable. A primary request identity preparation, CORS state preparation, pipeline, or finalization Throwable remains authoritative over later completion failures; otherwise Kernel completion failure is preserved. The matching Kernel `afterUnitOfWork()` is attempted after every successful begin, including fatal HTTP completion paths.

An uncaught request processing failure before identity preparation prevents both identity preparation and pipeline execution. Failed request identity or invocation-local CORS state preparation prevents pipeline execution. An uncaught pipeline Throwable prevents response finalization. An uncaught response-finalization Throwable prevents returning an intermediate response. An authoritative Kernel completion or reset failure prevents returning the finalized response without retroactively reclassifying or repeating HTTP completion observations.

Sequential HTTP UnitOfWork isolation is verified by `HttpKernelInvokesKernelRuntimeUowHooksTest::testLongRunningSequentialRequestsPreserveIsolationAcrossOutcomes()`.

The integration regression executes two independent sequences of 1000 deterministic sequential HTTP invocations:

- `http.request_id.enabled=false`;
- `http.request_id.enabled=true`.

Each sequence runs in one PHP process using the same concrete `HttpKernel`, `KernelRuntime`, `Pipeline`, mandatory shared `RequestIdPolicy`, `ContextStore`, and Foundation `ResetOrchestrator` instances throughout the sequence.

Each sequence exercises four outcomes, 250 times each:

- Successful HTTP `200` responses with Kernel outcome `success`.
- Completed HTTP `503` responses with Kernel outcome `handled_error`.
- Uncaught pipeline Throwables with Kernel outcome `fatal_error`.
- Correlation-header finalization Throwables with Kernel outcome `fatal_error`.

Both sequences enable correlation response-header finalization and verify exactly 750 correlation-header mutation attempts per sequence.

The enabled request-id sequence verifies exactly 500 request-id header mutation attempts. The disabled request-id sequence verifies zero request-id header mutation attempts and zero request identifier generation calls.

Each invocation uses a new synthetic PSR-7 request with deterministic UnitOfWork and correlation identities and validated request-local HTTP metadata. Enabled request identity uses distinct deterministic test-only generated identifiers.

The regression verifies current-request context enrichment through the existing `RequestContextMiddleware`, request identity availability before middleware enrichment and during eligible after-UoW hooks when enabled, request identity absence when disabled, canonical Kernel after-UoW outcome delivery, exact finalized response identities, successful reset execution, and subsequent request recovery after exceptional HTTP completion.

Request-id response-header mutation is not attempted after pipeline failure or correlation-header finalization failure.

`KernelRuntime` and Foundation remain the sole owners of UnitOfWork lifecycle, reset responsibility, effective reset discovery, and reset execution. HTTP does not introduce another reset coordinator, lifecycle hook registry, or request-local state container. After successful canonical reset in either sequence, the tested canonical `ContextKeys`, including `ContextKeys::REQUEST_ID`, are absent and registered resettable-service state is cleared. A reset attempt or failed reset does not establish successful cleanup.

This regression verifies isolation of the examined request-local context and registered resettable services only. It does not prove the absence of unregistered process-wide mutable state or memory leaks, nor does it certify transport-adapter readiness, process recycling, or Worker HTTP task-source integration. The canonical enforcement requirements are defined in the [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md).

## Observability

`HttpServiceProvider` registers four separate, stateless HTTP-owned completion services with explicit constructor dependencies and injects them into `HttpKernel`. None is PSR-15 middleware, appears in the nine HTTP slots, creates another lifecycle hook, or registers independent reset logic.

- `HttpResponseFinalizer` uses `CorrelationIdProviderInterface`, the mandatory shared `RequestIdPolicy`, and the mandatory shared `SecurityHeadersPolicy` to apply independently enabled response-header policies to the fully returned immutable `ResponseInterface`. It also consumes the invocation-local `CorsRequestState` supplied by `HttpKernel`, without another constructor dependency or admission evaluation. The exact mutation sequence is correlation-header application, request-id verification and application, CORS-owned header removal and applicable admitted header application, Vary merging, and security-header application. The finalizer neither trusts arbitrary inbound correlation headers nor generates or replaces either identity.
- `HttpRequestMetricsRecorder` uses `MeterPortInterface` to increment `http.request_total` and observe `http.request_duration_ms`, with only the canonical `method`, `status`, and `outcome` labels and integer-millisecond duration. It does not aggregate or export metrics.
- `HttpAccessLogWriter` uses the canonical PSR-3 `LoggerInterface` to emit at most one bounded `http.request.completed` record when enabled. It consumes the bounded original transport method, final status, outcome, duration, optional validated Kernel-owned correlation id, and fixed `route_template='unknown'`. It does not read routes or infer templates from raw URIs, request attributes, or `ContextStore`.
- `HttpRequestSpanRecorder` uses `TracerPortInterface` to start and finish the request-local `http.request` span through the returned `SpanInterface`. It sets only safe, bounded method/status/outcome attributes; it does not record raw HTTP Throwables or retain span handles in service properties.

`TraceContextMiddleware` separately owns inbound W3C `traceparent` extraction through the existing `ContextPropagationInterface`. Accepted trace context remains request-local in the PSR-7 `coretsia.http.trace_context` attribute and is not written to a tracing `ContextStore`. The current `TracerPortInterface` has no explicit parent-context argument, so inbound extraction does not guarantee automatic parent-child linkage for the `http.request` span.

For request-id response-header application, `HttpResponseFinalizer` reads the current identifier through `RequestIdPolicy::current()` and requires strict equality with the identifier initially selected by `HttpKernel`.

Missing, invalid, or substituted enabled context identity, a missing invocation-local selected identity when enabled, or an inconsistent selected identity when disabled causes deterministic fatal completion with `http-request-id-context-invalid`. The finalizer does not repair context or regenerate identity.

When both identifiers are `null`, request-id response-header application is not applicable, but applicable CORS finalization and enabled security-header application still proceed. When both are non-null and strictly equal, the finalizer applies the exact selected value through `ResponseInterface::withHeader()`, replacing any existing value for the configured request-id response header.

Disabled correlation response-header application, or an absent or invalid correlation identifier returned by the correlation provider, does not skip enabled request-id finalization. A correlation-header finalization failure prevents subsequent request-id response-header mutation.

A correlation or request-id finalization failure prevents subsequent CORS and security-header mutations. CORS finalization failure prevents subsequent security-header mutations and follows the canonical HTTP fatal completion path.

`RequestIdPolicy` is a mandatory shared policy dependency, not a fifth completion service, additional observer, middleware registration, resettable service, or lifecycle hook.

The canonical Foundation noop-safe logging, tracing, and metrics ports preserve HTTP execution when optional backends are not selected. HTTP uses no second logging pipeline, redaction owner, recording tracer, metrics exporter, or external lifecycle telemetry. Kernel-owned UnitOfWork and operation observations remain separate from the HTTP-owned `http.request` span and the two HTTP request metrics.

Selected request identifiers and rejected upstream identifier values are not added to HTTP request metrics, metric labels, access-log context, request span attributes, span names, or error descriptor extensions.

Request identity preparation and verification do not introduce additional metrics, spans, logging events, or observability dependencies.

### Maintenance decisions

Enabled `MaintenanceMiddleware` observes maintenance decisions independently of final HTTP request completion.

- `http.metrics.enabled` controls the `http.maintenance_total` counter with exactly the `outcome` label.
- Allowed outcome values are `served` and `bypassed`.
- `http.access_log.enabled` controls the fixed maintenance decision and state-failure log events.
- The PSR-3 info event `http.maintenance.served` has exactly the producer-supplied context fields `outcome = served` and integer `status = 503`.
- The PSR-3 warning event `http.maintenance.message_invalid` has exactly the producer-supplied context field `reason = invalid-message`.
- The PSR-3 warning event `http.maintenance.state_unavailable` has exactly the producer-supplied context field `reason = state-unavailable`.

When metrics are enabled, the middleware attempts exactly one counter increment with value `1` per completed decision. When access logging is enabled, it attempts exactly one applicable log emission for each served decision or warning condition. Canonical logging admission, context enrichment, and redaction remain unchanged.

A completed served decision is recorded only after successful maintenance response construction and required immutable response mutations.

A completed bypassed decision is recorded before downstream execution. Bypassed decisions do not emit the served log event.

Invalid-message and unavailable-state warnings are independent of successful response construction and downstream execution, including liveness bypass.

Disabled maintenance middleware and confirmed inactive maintenance state do not produce maintenance observations.

Metric and log failures are isolated independently without retries or duplicate emissions. Maintenance decisions do not introduce additional spans or determine the final HTTP request outcome.

Maintenance-decision observations contain no public message text, message-file contents, retry-delay values, filesystem paths, raw request data, permissions, filesystem diagnostics, or Throwable diagnostics.

Maintenance observability remains governed by the [Observability SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability.md).

### HTTPS redirect decisions

Enabled `HttpsRedirectMiddleware` observes completed redirect decisions independently of final HTTP request completion.

- `http.metrics.enabled` controls the `http.https_redirect_total` counter with exactly the `outcome` label.
- `http.access_log.enabled` controls the PSR-3 info event `http.https_redirect.decided`.
- Allowed outcome values are `redirected` and `skipped`.
- Redirected log records additionally contain the configured integer status `307` or `308`.
- Skipped log records do not contain a status field.

Redirected decisions are recorded only after successful response construction and Location mutation. Skipped decisions are recorded before downstream handler execution.

Disabled or bypassed middleware and failed redirect-response construction or Location mutation do not emit completed decisions.

Metric and log failures are isolated independently without retries or duplicate emissions. Redirect observability does not introduce additional spans or determine the final HTTP request outcome.

Redirect-decision observations contain no raw URL, path, query, authority, Location, request headers, cookies, credentials, URL-derived hashes or lengths, or exception diagnostics.

### CORS decisions

Enabled `CorsMiddleware` observes admission decisions independently of finalized HTTP request completion.

- `http.tracing.enabled` controls the `http.cors` span with exactly `operation = preflight|simple` and completion `outcome = allowed|blocked|failed`.
- `http.metrics.enabled` controls the `http.cors.preflight_total` counter with exactly the string label `outcome = ok|blocked`.
- `http.metrics.enabled` independently controls the `http.cors.blocked_total` counter with exactly integer `status = 403` and string `outcome = blocked`.
- `http.access_log.enabled` controls the fixed PSR-3 warning event `http.cors.blocked` with exactly the producer-supplied context fields `operation = preflight|simple`, `outcome = blocked`, and integer `status = 403`.

An allowed preflight increments only the preflight counter. A blocked preflight increments both counters. A blocked non-preflight increments only the blocked counter. An allowed non-preflight emits no CORS counter.

Each applicable counter receives one increment attempt with value `1` per completed decision. The status `403` denotes the blocked-policy HTTP hint, not the finalized response status.

Allowed preflight decisions complete only after successful bodyless response construction. Unexpected policy or response-construction failures produce no completed-decision counters or blocked warnings.

Disabled, bypassed, and Origin-less requests produce no CORS-specific observations.

Span start, outcome update, span end, each counter increment, and warning emission are independently isolated without retries. A successfully started span receives exactly one end attempt, including when outcome update fails. The CORS span completes before downstream handler execution, successful preflight return, or propagation of the primary Throwable.

CORS observations contain no raw Origin, requested header names or values, hashes, lengths, request identifiers, or Throwable diagnostics. They do not duplicate canonical HTTP request completion observations, introduce an observer registry, or alter Kernel UnitOfWork and reset ownership.

Exact measurement, enablement, disclosure, and failure-isolation contracts remain governed by the [Observability SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability.md).

### Method override decisions

Enabled `MethodOverrideMiddleware` observes method replacement decisions independently of HTTP request-level completion.

- `http.tracing.enabled` controls the `http.method_override` span with completion outcomes `applied|skipped|invalid|failed`.
- `http.metrics.enabled` controls the `http.method_override.applied_total` and `http.method_override.invalid_total` counters for completed applied and invalid decisions, respectively.
- `http.access_log.enabled` controls the fixed PSR-3 warning event `http.method_override.invalid` for completed invalid decisions.

Skipped and unexpected failed decisions produce no decision counter or invalid warning. Disabled middleware and requests short-circuited before its execution produce no override observations. Decision observations complete before downstream delegation or primary Throwable propagation and do not establish final HTTP status or UnitOfWork outcome.

Observability failures are independently isolated without retries and cannot replace the override decision, downstream result, or primary Throwable. Exact bounded attributes, labels, warning context, enablement, span lifecycle, noop compatibility, and disclosure requirements remain governed by the [Observability SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability.md#http-method-override-observability-policy).

### Content negotiation decisions

Enabled `ContentNegotiationMiddleware` observes preferred response-format decisions independently of HTTP request-level completion.

- `http.tracing.enabled` controls the `http.negotiation` span with completion outcomes `json|html|not_acceptable|failed`.
- `http.metrics.enabled` controls the `http.negotiation.selected_total` and `http.negotiation.not_acceptable_total` counters for successfully published formats and canonical strict rejections, respectively.
- `http.access_log.enabled` controls the fixed PSR-3 warning event `http.negotiation.not_acceptable` for canonical strict rejection.

Successful selection observations complete only after successful context publication and before downstream delegation. Unexpected failed decisions, including failed context publication, produce no selection or rejection counter and no canonical rejection warning. Disabled middleware and requests short-circuited before its execution produce no negotiation observations.

Decision observations do not establish the actual response representation, finalized HTTP status, or UnitOfWork outcome. The selected format is not added to HTTP request-level metric labels, span attributes, or access-log fields.

Observability failures are independently isolated without retries and cannot replace the negotiation decision, downstream result, or primary Throwable. Exact bounded attributes, labels, warning context, enablement, span lifecycle, noop compatibility, and disclosure requirements remain governed by the [Observability SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability.md#http-content-negotiation-observability-policy).

### System-endpoint decisions

`FallbackRouter` observes completed claimed terminal endpoint decisions independently of middleware decision observations and final HTTP request completion.

`http.metrics.enabled` controls the canonical `http.system_endpoint_total` counter with exactly the `operation`, `status`, and `outcome` labels.

The allowed label combinations are:

- `operation` = `ping` or `alive`; `status` = integer `200`; `outcome` = `served`.
- `operation` = `health` or `metrics`; `status` = integer `501`; `outcome` = `owner_unavailable`.
- `operation` = `error`; `status` = string `unknown`; `outcome` = `intentional_error`.

Response decisions are recorded only after successful response construction and required immutable response mutations. Clock and response construction failures do not produce completed endpoint decisions.

When metrics are enabled, the dispatcher attempts the counter increment for the intentional error decision immediately before throwing the canonical intentional exception. Its status remains `unknown` because HTTP error rendering has not yet produced a response.

When metrics are enabled, the dispatcher attempts exactly one counter increment with value `1` per completed claimed endpoint decision. Meter failures are isolated without retries, replacement of a completed response, or suppression of the intentional Throwable. An increment attempt does not establish successful backend recording.

Disabled metrics, unsupported methods, invalid matcher inputs, unmatched paths, debug operations, and requests short-circuited before terminal dispatch do not produce `http.system_endpoint_total` observations.

Completed endpoint decisions remain independent of subsequent response decoration, response finalization, and request completion failures.

The canonical `http.request_total` and `http.request_duration_ms` metrics, `http.request` span, and `http.request.completed` log event retain their existing `HttpKernel`-owned completion semantics. Endpoint decisions do not introduce additional request observations, span handles, raw route labels, or lifecycle registrations.

Endpoint-decision labels contain no raw paths, query strings, headers, credentials, identifiers, configuration, environment values, backend diagnostics, or Throwable data.

System-endpoint observability remains governed by the [Observability SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability.md).

### Debug decisions

`DebugRouter` observes completed eligible debug decisions independently of ordinary system-endpoint decisions and final HTTP request completion.

- `http.metrics.enabled` controls `http.debug_total` with exactly the `operation` and `outcome` labels.
- Allowed operation values are `headers`, `modules`, `config`, and `cache`; allowed outcomes are `allowed` and `blocked`.
- `http.access_log.enabled` independently controls the PSR-3 warning event `http.debug.blocked` with exactly the producer-supplied context field `operation`.

When enabled, the router attempts exactly one counter increment with value `1` per completed eligible decision and exactly one warning per blocked decision. Allowed decisions complete only after successful response construction; blocked decisions complete before throwing the canonical forbidden exception. Unmatched or ineligible requests, missing authorized config keys, earlier middleware responses, and unrelated diagnostic handler or response-construction failures do not complete debug decisions.

Metric and logger failures are isolated independently without retries. Completed debug decisions remain independent of subsequent response decoration, finalization, and request completion. They are not duplicated through `http.system_endpoint_total` and do not add request spans, route metadata, lifecycle hooks, or completion observers.

Debug observations contain no request paths, query selectors, client IPs, token values or digests, headers, config values, source metadata, artifact metadata, or Throwable diagnostics. Canonical decision observability remains governed by the [Observability SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability.md).

## Errors

The HTTP-owned `HttpExceptionMapper` implements the existing `ExceptionMapperInterface` and is contributed under `ReservedTags::ERROR_MAPPER` (`error.mapper`) at priority `100` with metadata `[]`. It maps only:

- `BadJsonException` to HTTP `400` with `CORETSIA_HTTP_BAD_JSON`;
- `BadFormException` to HTTP `400` with `CORETSIA_HTTP_BAD_FORM`;
- `BodyTooLargeException` to HTTP `413` with `CORETSIA_HTTP_PAYLOAD_TOO_LARGE`;
- `CorsBlockedException` to HTTP `403` with `CORETSIA_HTTP_CORS_BLOCKED`;
- `InvalidMethodOverrideException` to HTTP `400` with `CORETSIA_HTTP_METHOD_OVERRIDE_INVALID`;
- `NotAcceptableException` to HTTP `406` with `CORETSIA_HTTP_NOT_ACCEPTABLE`;
- `TrustedHostRejectedException` to HTTP `400` with `CORETSIA_HTTP_TRUSTED_HOST_REJECTED`;
- `IntentionalErrorException` to HTTP `500` with `CORETSIA_HTTP_INTENTIONAL_ERROR`;
- `DebugForbiddenException` to HTTP `403` with `CORETSIA_HTTP_DEBUG_FORBIDDEN`.

The invalid form descriptor uses the fixed reason `http-bad-form`, severity `ErrorSeverity::Error`, HTTP status hint `400`, and empty extensions.

The blocked CORS descriptor uses the fixed reason `http-cors-blocked`, severity `ErrorSeverity::Error`, HTTP status hint `403`, and empty extensions.

The invalid method override descriptor uses the fixed reason `http-method-override-invalid`, severity `ErrorSeverity::Error`, HTTP status hint `400`, and empty extensions.

The not-acceptable descriptor uses the fixed reason `http-not-acceptable`, severity `ErrorSeverity::Error`, HTTP status hint `406`, and empty extensions.

None of these four exceptions accepts caller-provided messages, rejected request data, or previous Throwables. All four mappings reuse the single existing HTTP-owned `HttpExceptionMapper`.

Successfully finalized canonical `400`, `403`, and `406` responses retain the `handled_error` UnitOfWork outcome. Without a selected compatible HTTP error boundary, the original exceptions propagate through the existing fatal HTTP completion path.

Canonical final-response completion remains applicable to ordinary JSON, HTML, and status-only error responses. HTTP request outcomes and request-completion observations remain independent of the selected error representation and Problem Details render-metric enablement.

Unexpected CORS policy, preflight-response construction, method override processing, content negotiation request-access or context-publication, request-body stream, and stream-factory infrastructure failures are not independently classified as blocked CORS admission, invalid method override, canonical strict negotiation rejection, or invalid URL-encoded form input.

A selected compatible Problem Details boundary preserves the canonical strict negotiation rejection as an ordinary HTTP `406` response with `Cache-Control: no-store` after successful normalization and adaptation.

Without a canonical response-format context preference, dual-renderer mode selects JSON without evaluating Accept again. JSON-only mode selects JSON, HTML-only mode selects HTML, and disabling both ordinary renderers produces a status-only response with an empty body.

The selected ordinary representation does not change the adapted `406` status or initiate another negotiation decision. The fixed emergency JSON `500` fallback remains governed independently by the canonical Problem Details failure policy.

The intentional error descriptor uses the fixed reason `http-intentional-error`, severity `ErrorSeverity::Error`, HTTP status hint `500`, and empty extensions. The intentional exception accepts no caller-provided message, request data, or previous Throwable.

The debug forbidden descriptor uses the fixed reason `http-debug-forbidden`, severity `ErrorSeverity::Error`, HTTP status hint `403`, and empty extensions. The exception accepts no caller-provided message, request data, or previous Throwable. A successfully finalized forbidden response retains the canonical handled-error UnitOfWork outcome.

Other Throwables return `null` from this mapper. Descriptor codes and messages are fixed and safe; raw parser errors, rejected hosts, request bodies, and untrusted header values are not exported. The canonical Errors subsystem owns exception normalization and mapper resolution; an explicitly selected Problem Details integration owns safe HTTP error adaptation and rendering. Without that outer boundary, downstream Throwables propagate. HTTP does not construct an independent `ErrorHandlerInterface`, exception registry, emergency response renderer, or replacement normalization path.

When HttpApp participates, its application routing exceptions are mapped through the HttpApp-owned canonical exception mapper and adapted by the mandatory outermost Problem Details boundary.

Application 404/405 classification and validated Allow-header materialization remain owned by HttpApp and Problem Details respectively. The HTTP-owned terminal continues to return its ordinary empty-body 404 for non-matching system endpoint dispatch.

Guarded continuation failures retain their fixed safe reasons and propagate through the same canonical error boundary. They do not introduce another exception mapper, normalization path, or HTTP renderer.

## Security / Redaction

HTTP request safety uses the selected and validated request policies: immediate-peer trust for forwarded metadata, bounded and canonical host admission, deterministic CORS admission using original transport inputs, bounded body-size verification (including actual stream bytes), admission-preserving method replacement, and JSON and URL-encoded form decoding only for eligible content types within the configured byte, depth, and applicable field-count limits. `RequestContextMiddleware` alone writes validated request-derived `CLIENT_IP`, `SCHEME`, `HOST`, `PATH`, and `USER_AGENT` through its mandatory `ContextWriterInterface` dependency; those values are not automatically exportable to observability sinks. `HttpServiceProvider` wires the shared writer, the validated `http.context.enrich.enabled` flag, and the validated `http.proxy.enabled` flag in constructor order. The middleware does not read context, write unrelated keys, or consume reset or lifecycle operations.

`RequestIdPolicy` alone writes `ContextKeys::REQUEST_ID` when enabled. Accepted or generated identifiers must remain safe opaque values and must not encode credentials, tokens, cookies, session ids, direct user identifiers, or raw payload data.

Request identity remains separate from generic middleware context enrichment. It is not exported as Kernel UnitOfWork context or result payload data. Successful canonical Foundation reset clears it together with all other UnitOfWork-local context values after eligible after-UoW handling.

HTTP does not directly execute reset, discover reset tags, retry reset, or remove request identity through `ContextWriterInterface`. A failed reset does not establish successful context cleanup.

Request, response, and exception data must not disclose raw URLs, query strings, headers, cookies, Authorization values, credentials, tokens, payloads, parsed bodies, request-derived identifiers, private context, stack traces, or exception messages through public errors, metrics, access logs, or spans. HTTP emits only safe, bounded maintenance-decision, redirect-decision, CORS-decision, method override decision, content negotiation decision, system-endpoint-decision, debug-decision, and request-completion fields. Diagnostic responses expose only their explicitly bounded projections. HTTP consumes the shared Redaction ports for diagnostic redaction; canonical PSR-3 Logging retains sink-side admission, redaction, and serialization. HTTP does not instantiate another redactor or depend directly on concrete Redaction or Logging implementation classes.

A non-seekable inbound request body must arrive complete and unread from its owning transport adapter; already consumed bytes cannot be recovered by HTTP middleware. Its `tell()` operation must succeed and report offset `0` before reading. A non-zero cursor retains `BodyTooLargeException`; cursor lookup failure uses `RuntimeException('http-request-body-stream-invalid')` before reading or reconstruction.

Accepted bounded body verification, JSON parsing, and URL-encoded form parsing preserve downstream raw-body availability without an unbounded buffering layer, spooling subsystem, or shared request cache.

HTTP-owned policies do not rely on superglobals, native PHP body parsing, or mutable process-global request state.

CORS admission, method override, and form parsing do not read or write ContextStore. The invocation-local CORS handoff is protocol state, not a ContextKey or diagnostic export permission.

Raw origins, requested header names and values, form field names and values, raw payloads, percent escapes, hashes, lengths, and rejected-input diagnostics must not enter CORS-specific observations or policy-authored form exceptions and error descriptors.

Method override exceptions, descriptors, and observations must not expose raw or rejected override values, header or query source data, body content, source names, hashes, lengths, or Throwable diagnostics. The original request data is not removed or rewritten to satisfy diagnostic restrictions.

Content negotiation exceptions, descriptors, normalized error responses, and observations must not expose raw Accept values, raw query values, rejected format tokens, source names, hashes, lengths, or arbitrary Throwable diagnostics.

Content negotiation context publication is restricted to the existing `ContextKeys::HTTP_RESPONSE_FORMAT` key and exact `json` or `html` values through `ContextWriterInterface`. It does not grant context read, removal, snapshot, clearing, or reset authority, or additional diagnostic export permissions.

None of these policies introduces another context store, UnitOfWork lifecycle boundary, or reset contribution.

Application middleware must preserve the canonical routing handoff and protected routing inputs throughout subsequent guarded delegations.

CORS admission and preflight classification use the original transport request method. Preceding middleware and response decorators must preserve that method until CORS admission completes.

Method or URI rewriting must occur before application matching and before applicable admission decisions based on effective routing inputs. Admission decisions based on original transport inputs execute before applicable rewriting. Canonical method override must preserve earlier admission decisions through the shared policy checks defined by the [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md#method-override-policy-must). Subsequent rewriting must not retroactively change completed CORS admission or preflight classification.

Rewriting must not bypass maintenance, trusted-host, HTTPS, CORS, authorization, or other request-safety policies.

Protected response caches must not short-circuit with protected content before applicable authorization has admitted the request. Route-specific authorization does not protect an earlier global middleware short-circuit.

The routing handoff is request-local state, not a ContextKey or diagnostic export permission. Neither middleware registration nor execution grants additional context access or disclosure rights.

Guarded continuation execution protects the framework-owned downstream execution path; application middleware remains trusted PHP code rather than sandboxed code.

## Non-goals

This package does not provide:

- SAPI front controllers, request-from-globals adapters, response emitters, browser-serving instructions, or deployment transport selection;
- concrete application route matching algorithms, routing artifacts, application route admission or authorization, route-specific middleware selection policy, action resolution and invocation, or application-owned response mapping;
- an independent route-specific middleware engine, middleware registration SPI, or replacement application dispatch lifecycle;
- automatic module activation, Composer installation, arbitrary PSR factory-class configuration, provider scanning, or factory fallbacks;
- consumer-specific DI provider registration, application target setup, or alternate container compilation;
- automatic response representation conversion, independent HTML error rendering, representation-dependent Vary generation on behalf of response owners, or generic query parsing;
- rate limiting, session, authentication, multipart upload, uploaded-file normalization, or debugging middleware;
- maintenance-specific system endpoint implementation, target-specific runtime activation, distributed maintenance-state synchronization, crash-transactional filesystem updates, or CLI and Worker suspension;
- HSTS, CSP nonce generation, request-dependent security-header values, TLS termination, or transport-level HTTPS enforcement;
- request identity preparation through PSR-15 middleware, authenticated identity resolution, or automatic upstream trust detection;
- separate exception normalization, Problem Details rendering, logging backend/redactor, metrics exporter, tracing parent-context registry, or observability observer pipeline;
- any independent Kernel UnitOfWork, reset orchestration, runtime driver matrix, or mutable request-state registry.

## References

- [Coretsia](https://coretsia.dev/)
- [Coretsia monorepo](https://github.com/coretsia/monorepo)
- [Platform HTTP package source](https://github.com/coretsia/monorepo/tree/main/packages/platform/http)
- [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md)
- [CORS guide](https://github.com/coretsia/monorepo/blob/main/docs/guides/cors.md)
- [HTTP Middleware Catalog SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-catalog.md)
- [HTTP System Endpoints SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-system-endpoints.md)
- [HTTP Application Dispatch SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-app-dispatch.md)
- [Routing and HttpApp Contracts SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/routing-and-http-app-contracts.md)
- [System Route Table SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/system-route-table.md)
- [Reserved Path Matching SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/reserved-path-matching.md)
- [Routing Artifact SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/routing-artifact.md)
- [Errors Boundary SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/errors-boundary.md)
- [Runtime Drivers SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/runtime-drivers.md)
- [Context Keys SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-keys.md)
- [Context Store SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-store.md)
- [DI Tags and Middleware Ordering SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/di-tags-and-middleware-ordering.md)
- [Runtime Container Definitions SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/runtime-container-definitions.md)
- [Config and env SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/config-and-env.md)
- [UoW and Reset Contracts SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/uow-and-reset-contracts.md)
- [UnitOfWork Outcome Policy SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/uow-outcome-policy.md)
- [Observability SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability.md)
- [Logging Policy SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/logging-policy.md)
- [Problem Details SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/problem-details.md)
- [Sensitive Data Redaction SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/sensitive-data-redaction.md)
- [Artifact Generations SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/artifact-generations.md)
- [Artifacts and Fingerprint Behavior SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/artifacts-and-fingerprint.md)
- [ADR-0041: Platform HTTP runtime pipeline and wiring](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0041-platform-http-runtime-pipeline-wiring.md)
- [ADR-0043: Platform HTTP App router middleware and action invoker](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0043-platform-http-app-router-middleware-action-invoker.md)
- [ADR-0044: CORS middleware](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0044-cors-middleware.md)
- [ADR-0045: Method override middleware](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0045-method-override-middleware.md)
- [ADR-0046: Content negotiation middleware](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0046-content-negotiation-middleware.md)
- [Compile-time package dependencies](https://github.com/coretsia/monorepo/blob/main/docs/architecture/DEPENDENCIES.md)
