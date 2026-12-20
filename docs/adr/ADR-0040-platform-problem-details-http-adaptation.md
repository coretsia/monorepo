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

# ADR-0040: Platform Problem Details HTTP adaptation

```yaml
adrVersion: 1
status: pre-accepted
owner: platform/problem-details
```

## Context

`core/contracts` defines the format-neutral `ErrorHandlerInterface` and `ErrorDescriptor`. The selected `platform.errors` runtime module owns canonical Throwable normalization, mapper dispatch, mandatory shared redaction, and eligible error reporting. Those responsibilities must remain independent of the HTTP response format. An HTTP adapter must not reinterpret raw exceptions or make `ErrorDescriptor` depend on PSR HTTP types.

HTTP clients need a deterministic, bounded, and safe error representation. A normalized descriptor cannot be returned directly because its message and extensions are not a public-disclosure contract. The canonical HTTP middleware taxonomy places the Problem Details boundary outermost through its `http.middleware.system_pre` contribution. Participation is mandatory when `platform.http-app` is enabled and otherwise optional. `platform/http` remains the owner of middleware execution and pipeline ordering.

RFC9457 provides the normative JSON Problem Details format. Its `type`, `title`, and `status` members form the fixed public JSON schema. A minimal deterministic HTML representation can consume the same safe public model without expanding its disclosure surface. HTTP applications also need to preserve canonical error handling when ordinary public-body rendering is intentionally disabled.

Foundation provides stable JSON encoding, bounded Accept media-range evaluation, deterministic Vary field-value merging, shared context bindings, and declarative service definitions. Kernel provides explicit target-local module selection and source/compiled container composition. Problem Details owns ordinary renderer availability and selection without taking over HTTP negotiation, context storage, response finalization, or error normalization.

The HTTP target must provide compatible PSR response and stream factories. Package installation alone does not establish effective HTTP middleware participation. Actual outermost placement is governed by `docs/ssot/http-middleware-wiring.md` and must be verified through the canonical HTTP runtime.

## Decision

### Decision 1: Reuse the canonical error handler and keep HTTP presentation separate

`platform/problem-details` consumes the existing `Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface` binding supplied by the selected `platform.errors` module. For each caught downstream `Throwable`, its PSR-15 middleware invokes `ErrorHandlerInterface::handle()` exactly once and consumes only the returned normalized `ErrorDescriptor`.

`platform/errors` remains the sole owner of Throwable mapping, mapper discovery, fallback descriptor selection, mandatory redaction, and optional reporting. The HTTP adapter must not create another `ErrorHandler`, exception mapper registry, reporter, redactor, or exception hierarchy. It must not alter the contracts-level `ErrorDescriptor` schema or add HTTP types to `core/contracts`.

The transport-specific `ProblemDetails` model is necessary because a public HTTP error representation has stricter disclosure rules than a format-neutral diagnostic descriptor. It is not a second normalized error model and cannot be used to replace internal error handling.

### Decision 2: Adopt a fixed public model with RFC9457 JSON members

`ProblemDetails` is a `final readonly` HTTP response model. Its public constructor accepts only an integer error status in `400..599`. Its canonical public model exposes exactly the three members:

```text
status: accepted HTTP error status
title: canonical English HTTP error title derived from status
type: about:blank
```

The public JSON map is emitted with keys in deterministic order `status`, `title`, `type`. The problem type is the fixed URI reference `about:blank`, with no user-defined type URI or title override. No `detail`, `instance`, arbitrary extension, correlation identifier, descriptor code, message, severity, or debug member is admitted.

`ErrorDescriptorToProblemDetailsAdapter::map(ErrorDescriptor $descriptor): ProblemDetails` uses only `ErrorDescriptor::httpStatus()` as an optional transport hint for the public model. Integer hints in `400..599` are accepted; a null, informational, success, redirection, or other unsupported hint produces status `500` with title `Internal Server Error`. The descriptor's own input validation remains authoritative and is not relaxed by the adapter.

The adapter separately exposes `allowHeader(ErrorDescriptor $descriptor): ?string`. It returns `null` when `httpStatus()` is not exactly `405`, regardless of extension metadata. For status `405`, it consumes only `extensions.allowed_methods`.

The required method metadata must be an actual non-empty list of at most nine exact strings belonging to `GET`, `HEAD`, `POST`, `PUT`, `PATCH`, `DELETE`, `OPTIONS`, `TRACE`, or `CONNECT`. Entries must already be unique and strictly ascending by byte-order `strcmp`. The vocabulary defines membership, not ordering. The adapter must not trim, uppercase, coerce, sort, deduplicate, infer implicit methods, or otherwise repair the list.

Missing, null, empty, malformed, oversized, duplicate-containing, unsorted, or unsupported method metadata fails with `InvalidArgumentException('problem-details-allow-invalid')` without exporting rejected values. The validated list is joined using exactly `', '`; for example, `['GET', 'POST']` produces `GET, POST`.

The validated Allow value is the sole descriptor-extension-derived HTTP header. It is not a public model member and `allowed_methods` is never emitted in any rendered body. Required Allow-header validation and materialization remain independent of ordinary renderer availability. No general descriptor-to-header mapping or configurable header registry is permitted. Routing supplies declared method information; HttpApp owns application method-mismatch classification and descriptor mapping; Problem Details owns independent metadata validation and HTTP Allow-header materialization.

Standard accepted HTTP errors use the fixed English status/title mapping owned solely by `ProblemDetails`. An accepted non-standard status uses exactly `HTTP Error`; `500` uses exactly `Internal Server Error`. The adapter and renderers do not maintain another title table, and neither title nor type depends on Throwable content, request data, locale, environment, or configuration. The canonical mapping is specified by `docs/ssot/problem-details.md`.

### Decision 3: Use deterministic JSON and HTML renderers with shared Accept evaluation

`ProblemDetailsJsonRenderer` delegates to `StableJsonEncoder::encodeStableMap()` and emits `application/problem+json`. The shared encoder owns canonical map-key ordering, compact serialization, safe-value validation, and exactly one final LF.

For a synthetic status `422`, the HTTP body is exactly the following JSON object followed by one LF:

```text
{"status":422,"title":"Unprocessable Content","type":"about:blank"}
```

`ProblemDetailsHtmlRenderer` consumes only the canonical public status and title. It renders the fixed minimal HTML5 document defined by `docs/ssot/problem-details.md` and emits exactly `text/html; charset=utf-8`.

Dynamic HTML text is escaped using `htmlspecialchars()` with explicit `ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5`, `UTF-8`, and double encoding enabled. HTML bytes use LF line endings, no BOM, and exactly one final LF.

Both renderers are stateless. Equivalent public models produce identical bytes without clocks, randomness, application context, environment-dependent disclosure, or mutable state.

`ProblemDetailsRendererSelector` is a final readonly policy consuming the effective shared `ContextAccessorInterface` and both explicit ordinary renderer availability flags.

With both renderers enabled, an exact canonical `json` or `html` response-format context preference takes precedence over Accept. An unexpected non-null context value or absent-context HTTP `406` selects JSON without another Accept evaluation.

When fallback Accept evaluation is applicable, the selector delegates to Foundation `AcceptMediaTypeSelector` using the ordered actual representation candidates:

- `json`: `application/problem+json` without media parameters;
- `html`: `text/html` with `charset=utf-8`.

Equal positive qualities select JSON. Missing, malformed, unsupported, oversized, or entirely excluded Accept values fall back to JSON. Context-access and Accept-access or evaluation failures also safely select JSON without changing the adapted HTTP status.

When only one ordinary renderer is enabled, that renderer is selected without reading context or request headers. When both are disabled, the selector returns null without reading either input.

The selector does not repeat HTTP-owned query selection, strict negotiation rejection, or context publication. HTTP preference selection and actual Problem Details representation selection remain independently owned policies.

The package does not introduce a renderer interface, renderer registry, alternative JSON serializer, view engine, configurable HTML template, duplicated Accept parser, or additional public presentation model.

### Decision 4: Provide one PSR-15 Throwable boundary with deterministic failure precedence

`HttpErrorHandlingMiddleware` implements the existing PSR-15 `MiddlewareInterface`. Successful downstream handling passes its response through unchanged.

When downstream handling throws, the middleware invokes the canonical error handler exactly once. After successful normalization it adapts the returned descriptor into the immutable public model through exactly one `map()` invocation.

Only after successful public-model adaptation does the middleware obtain the validated optional Allow value through exactly one `allowHeader()` invocation. Ordinary representation selection executes after successful Allow-header validation, using the original request received by the outer error boundary and the adapted HTTP status.

The selected JSON or HTML renderer consumes the same safe public model. The middleware obtains the body and exact content type from the selected renderer. A null selection produces an ordinary status-only response without invoking either renderer.

The adapted status, body, content type, selected format, and Allow value are committed together only after every required ordinary adaptation and rendering operation succeeds.

Every generated error response uses the injected PSR response and stream factories and applies `Cache-Control: no-store`.

Ordinary rendered responses preserve the adapted HTTP status and the selected renderer's exact body and content type.

Ordinary status-only responses preserve the adapted status, use an empty stream, remove any factory-supplied `Content-Type` and `Content-Encoding` headers, and set `Content-Length: 0`.

A successfully adapted HTTP `405` response applies the exact validated Allow value independently of renderer availability. Every other generated response, including emergency `500`, contains no Allow header; a factory-supplied Allow header is removed from those responses.

For an ordinary rendered response when both ordinary renderers are enabled, the middleware adds the fixed Accept Vary dimension using Foundation `VaryHeaderMerger`. Existing dimensions, first-occurrence casing, deterministic ordering, wildcard handling, and malformed-input fail-closed behavior are preserved by the shared mechanism.

Single-renderer, ordinary status-only, and fixed emergency responses do not receive an additional representation-dependent Vary dimension from Problem Details. HTTP retains ownership of CORS-required dimensions and canonical final-response mutation.

Request-dependent representation selection is delegated exclusively to `ProblemDetailsRendererSelector`. Raw request data, exception messages, diagnostic context, and arbitrary descriptor extensions do not enter public output.

Handler, adapter, required Allow-header validation, or rendering failure retains the fixed emergency HTTP `500` response without retrying normalization, adaptation, or rendering.

The emergency body is exactly the following literal JSON object followed by one LF:

```text
{"status":500,"title":"Internal Server Error","type":"about:blank"}
```

The emergency response uses `Content-Type: application/problem+json` and `Cache-Control: no-store`, contains no Allow header, and does not invoke either ordinary renderer.

Emergency JSON availability remains independent of ordinary renderer enablement. A successfully adapted ordinary status `500` or status-only response must not be classified as an emergency response solely because of its status or null renderer selection.

If response creation, stream creation, header mutation, response-interface validation, or body replacement fails, the original downstream `Throwable` is rethrown. Collaborator or transport failures must not replace it or be reported as a successfully constructed response.

No rendering failure initiates another exception-mapping, error-reporting, redaction, logging, tracing, rendering, or metrics pass. The middleware does not install a global PHP exception handler or take ownership of the HTTP runtime lifecycle.

### Decision 5: Activate only through a compatible target-local module plan

The runtime module is `platform.problem-details`, with package id `platform/problem-details`, Composer package `coretsia/platform-problem-details`, namespace `Coretsia\Platform\ProblemDetails`, and config root `problem_details`.

The target-local Kernel `ModulePlan` must explicitly select `platform.problem-details` in a compatible HTTP target. Installing the Composer package without selecting the module must not register or activate its middleware. An unselected target receives neither the middleware service nor its tag contribution.

When `platform.http-app` is selected, its required runtime dependencies include `platform.problem-details`. The HTTP composition boundary must require actual outermost participation of the canonical `HttpErrorHandlingMiddleware` service and validate its exact resolved runtime class identity without resolving it again. When HttpApp is absent, Problem Details participation remains optional under its existing activation policy. Canonical declaration validation remains applicable; HttpApp-specific resolved error-boundary identity validation is conditional on effective HttpApp participation.

Module requirements are `core.foundation` and `platform.errors`. The latter provides the canonical error handler and brings the existing `platform.redaction` module requirement. Production source may depend on `core/contracts`, `core/foundation`, and the declared PSR HTTP interfaces, but must not import concrete `platform/errors`, `platform/redaction`, or `platform/http` implementations, `core/kernel` classes, or logging, tracing, and metrics backends. The Composer/module dependency on `platform.errors` is a runtime binding requirement, not a source-import permission. Exact compile-time package import permissions remain governed by `docs/architecture/DEPENDENCIES.md`.

A selected compatible HTTP target must provide `ResponseFactoryInterface` and `StreamFactoryInterface`. Problem Details consumes the canonical error handler and the effective shared context accessor and meter bindings.

Missing required bindings must fail through existing container validation or compilation, not trigger package-owned fallback dependencies or implicit runtime activation.

Ordinary renderer and metric availability must not change target-local module selection or canonical middleware participation.

### Decision 6: Contribute declarative bindings and reuse the platform/http-owned middleware slot

`ProblemDetailsServiceProvider` declares exactly five package-owned shared class services:

- `ErrorDescriptorToProblemDetailsAdapter`;
- `ProblemDetailsJsonRenderer`;
- `ProblemDetailsHtmlRenderer`;
- `ProblemDetailsRendererSelector`;
- `HttpErrorHandlingMiddleware`.

It requires the existing effective `ErrorHandlerInterface`, `ContextAccessorInterface`, `MeterPortInterface`, PSR `ResponseFactoryInterface`, and PSR `StreamFactoryInterface` bindings.

The provider reads the validated `problem_details` configuration subtree through `ContainerDefinitionContext::configRoot('problem_details')`.

The selector receives the shared context accessor and both explicit ordinary renderer enablement booleans. The middleware receives the canonical error handler, adapter, both renderers, selector, PSR response and stream factories, effective meter, and explicit metric enablement boolean.

All service dependencies are wired through canonical `ContainerValueReference::service()` references.

Every ordinary renderer enablement combination preserves the same five shared class-service declarations, required bindings, and canonical middleware tag contribution. No conditional renderer service registration, context store, meter implementation, renderer registry, fallback dependency, or transport factory is introduced.

The provider contributes exactly one existing `ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE` registration for `HttpErrorHandlingMiddleware` at priority `1000`, using metadata `[]`. The slot identifier is `http.middleware.system_pre`; its semantic owner is `platform/http`, as defined in `docs/ssot/http-middleware-catalog.md` and `docs/ssot/tags.md`. No package-local mirror tag, owner/path/mode metadata, competing middleware catalog, or pipeline implementation is introduced. The contribution must use the canonical service id and exact empty metadata; HTTP owns its outermost placement.

Provider definitions are the sole declarative wiring source. Kernel preserves target-local provider order and composes equivalent source and compiled service definitions and tag descriptors. No runtime closures, service locators, parallel imperative container graphs, or mutable provider registries are required.

### Decision 7: Configure ordinary renderer availability and keep disclosure policy closed

The reserved `problem_details` configuration root has one canonical defaults file, `config/problem_details.php`, returning exactly:

```php
return [
    'renderers' => [
        'enabled' => [
            'json' => true,
            'html' => true,
        ],
    ],
    'metrics' => [
        'enabled' => false,
    ],
];
```

The declarative rules preserve `schemaVersion = 1`, `configRoot = problem_details`, required nested map shapes, required boolean values, and `additionalKeys = false` at every map level.

The existing Kernel configuration validator rejects missing required keys, invalid types, and unknown root or nested keys.

Ordinary renderer availability supports all four combinations:

- JSON and HTML enabled: canonical context preference, bounded Accept evaluation, or JSON fallback according to Decision 3;
- only JSON enabled: JSON;
- only HTML enabled: HTML;
- both ordinary renderers disabled: status-only response.

Renderer availability neither disables canonical error handling nor changes reporting eligibility, status adaptation, mandatory Allow-header validation, or fixed emergency JSON availability.

Metric enablement controls only the owner-specific completed error-render counter.

There is no configurable public `debug`, `show_detail`, `show_detail_in_local`, custom title, rendering template, renderer class, type registry, mapper override, redaction override, emergency-response override, or environment-derived disclosure switch.

The package does not add a configuration root, introduce a second config validator, modify target presets, or use renderer configuration to activate middleware.

### Decision 8: Preserve security, observability, context, and reset ownership

The public model is safe by construction. JSON admits only the validated status, canonical title, and fixed type. HTML consumes only the escaped canonical status and title within its fixed document structure. Ordinary status-only responses contain no public body.

The separately validated HTTP `405` Allow value remains bounded protocol metadata, not a public diagnostic field or permission to forward arbitrary descriptor extensions.

Mandatory shared redaction remains owned by `platform/errors`. Successful redaction alone does not authorize exposing descriptor messages, extensions, request payloads, personal information, stack traces, credentials, or local paths. Problem Details neither re-redacts nor introduces a sensitive-key classifier or hashing scheme.

Public disclosure remains closed in every environment, including local, development, and production, independently of debug configuration.

Kernel owns UnitOfWork lifecycle, correlation identity, and reset orchestration. Foundation owns the shared context store and canonical reset execution.

`ProblemDetailsRendererSelector` is authorized to consume only `ContextKeys::HTTP_RESPONSE_FORMAT` through `ContextAccessorInterface::get()` when both ordinary renderers are enabled. HTTP remains the semantic owner and `ContentNegotiationMiddleware` remains the sole authorized semantic writer of the key.

Single-renderer and status-only selection do not read context. Problem Details does not consume unrelated context keys, mutate context, retain selected preferences across requests, derive public request identifiers, require concrete ContextStore, or introduce reset hooks.

The sole package-owned render metric is `http.error_render_total`. Its emitter is `HttpErrorHandlingMiddleware`, which consumes the effective shared `MeterPortInterface` binding, including Foundation noop behavior.

When `problem_details.metrics.enabled` is true, exactly one counter increment of `1` is attempted after successful ordinary JSON or HTML response construction, including required headers and body. Its exact labels are integer `status` in `400..599` and actual rendered `outcome` equal to `json` or `html`.

Downstream pass-through, ordinary status-only responses, fixed emergency responses, disabled metrics, and failed response construction produce no render counter increment.

Meter failures do not invalidate the constructed response or trigger another normalization, reporting, rendering, or diagnostic pass. Metric and disclosure contracts remain governed by `docs/ssot/observability.md`.

The render counter does not replace or reinterpret HTTP request completion or negotiation decision observations. Canonical error reporting remains within the error handler's ownership.

No additional logging pipeline, spans, error-event stream, exporter, tracer lifecycle, reporter, mutable request registry, context store, or reset mechanism is introduced.

Repeated independent requests retain identical public disclosure rules without leaking earlier request state.

### Decision 9: Keep public formats closed and verify canonical HTTP integration

Ordinary public presentation is limited to the canonical RFC9457 JSON representation, the fixed deterministic HTML document, or status-only responses when both ordinary renderers are disabled.

Custom problem-type URI catalogs, localized or caller-supplied titles, public `detail` or `instance`, arbitrary extensions, configurable HTML templates, and diagnostic disclosure are outside the public presentation policy. None may be enabled through descriptor fields, runtime environment, or debug configuration.

Standalone middleware tests and source/compiled definition parity checks validate package-local behavior but do not establish actual outermost execution.

Integration verification must cover canonical outermost HTTP ordering, all four ordinary renderer enablement combinations, exact context preference consumption, shared bounded Accept evaluation, canonical HTTP `404`, `405`, and strict-rejection `406` error flow, exact Allow-header materialization, ordinary status-only responses, fixed emergency JSON availability, and original-Throwable precedence.

Verification must also establish canonical CORS and Vary merging, response security and identity-header finalization, independent error-render and HTTP request completion observations, mandatory descriptor redaction, reporting eligibility, and repeated-request isolation through the canonical HTTP runtime and UnitOfWork reset.

## Consequences

### Positive consequences

- one canonical Throwable normalization and reporting owner serves HTTP clients without another exception-mapping pipeline;
- deterministic RFC9457 JSON and HTML responses consume the same closed public model without exposing arbitrary diagnostic fields;
- ordinary renderer availability is independently configurable, including intentional status-only presentation without disabling canonical error handling;
- shared Foundation Accept evaluation and Vary merging preserve deterministic behavior without another parser or merger;
- status/title mapping, stable JSON and HTML bytes, emergency fallback, and original-Throwable precedence are deterministic;
- explicit module selection and a single existing priority-`1000` tag preserve HTTP slot ownership and unselected-target isolation;
- declarative service definitions preserve source/compiled container equivalence without runtime closures or service locators;
- the package remains stateless, consumes the shared response-format preference through restricted read authority, and owns only its bounded completed error-render counter without another redaction, telemetry backend, context store, or reset owner.

### Trade-offs

- JSON exposes only the safe `type`, `title`, and `status` members; HTML exposes only the canonical status and title; applications cannot configure detailed error text, custom problem types, or HTML templates;
- ordinary renderer availability does not disable the fixed emergency JSON representation;
- dual-renderer selection uses canonical context preference or bounded Accept evaluation with JSON fallback without introducing another strict rejection boundary;
- an HTTP target must explicitly select the module and supply compatible response and stream factories;
- when PSR response construction fails, the original downstream Throwable propagates instead of a Problem Details response;
- the HTTP composition boundary owns actual outermost placement and effective participation checks; package-local middleware verification does not replace runtime integration verification;
- status 405 requires valid bounded method metadata; invalid or missing metadata produces the fixed emergency 500 instead of an incomplete 405 response.

## Rejected alternatives

### Return `ErrorDescriptor` directly as a public HTTP response

Rejected because format-neutral descriptor messages and extensions are not authorized public error fields. Transport output needs its own fixed disclosure schema without changing canonical error contracts.

### Introduce an HTTP-specific exception handler or mapper registry

Rejected because `platform/errors` already owns one canonical normalization and mapper-dispatch pipeline. A second handler would duplicate reporting and fallback decisions and could normalize the same Throwable more than once.

### Add a renderer interface, serializer registry, or ad-hoc JSON writer

Rejected because two stateless concrete renderers, the immutable selector, and the shared Foundation stable encoder provide the required ordinary presentation and byte determinism. Additional renderer registries, alternate serializers, duplicate Accept parsing, or duplicate Vary merging would introduce unnecessary mechanisms and split existing ownership.

### Copy redacted descriptor messages or allow public debug overrides

Rejected because redaction is not permission to publish arbitrary diagnostics. Debug switches, `detail`, `instance`, extension passthrough, and custom public titles expand the disclosure surface beyond the fixed schema.

### Activate middleware on package installation or place it in platform/http defaults

Rejected because target-local module selection controls runtime participation. Package installation does not imply a compatible HTTP target or PSR factory bindings, and `platform/http` must not import optional package middleware by default.

### Introduce another HTTP middleware tag or package-owned tag metadata schema

Rejected because `ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE` and its owner-defined semantics already exist. Owner/path/mode metadata or a competing slot catalog would split middleware ordering authority.

### Retry the handler, render the rendering failure, or replace the original Throwable

Rejected because retries may duplicate normalization and reporting, recurse into a failed renderer, or disclose secondary diagnostics. The fixed emergency body and original-Throwable precedence preserve fail-closed behavior.

### Add a ContextStore, observability pipeline, or reset lifecycle to rendering

Rejected because presentation is stateless and requires only the existing shared context accessor and meter bindings. Narrow response-format read authority and the owner-specific completed error-render counter do not require context storage, reporting, tracing, logging, another telemetry backend, UnitOfWork ownership, or state cleanup.

### Make public error contents or templates configurable

Rejected because renderer availability controls presentation rather than disclosure authority. Both ordinary renderers must consume the same safe public model. Configurable templates, custom titles, public diagnostic fields, environment-derived disclosure, and arbitrary problem metadata would expand the public disclosure surface beyond that model.

## Non-goals

This decision does not establish a second `ErrorDescriptor` schema, exception hierarchy, canonical error handler, reporter, mapper registry, JSON serializer, redaction engine, telemetry backend, middleware slot owner, or HTTP pipeline.

It does not introduce arbitrary renderer implementations, configurable HTML templates, view engines, another semantic HTTP negotiation policy, custom type catalogs, arbitrary public fields, diagnostic disclosure switches, request context storage, UnitOfWork hooks, mutable registries, or reset services.

It does not introduce another Accept parser, Vary-header merger, HTTP response finalizer, arbitrary descriptor-to-header mapping, or transfer HTTP composition ownership to Problem Details.

## Related SSoT

- `docs/ssot/problem-details.md`
- `docs/ssot/error-descriptor.md`
- `docs/ssot/errors-boundary.md`
- `docs/ssot/observability-and-errors.md`
- `docs/ssot/observability.md`
- `docs/ssot/context-keys.md`
- `docs/ssot/context-store.md`
- `docs/ssot/sensitive-data-redaction.md`
- `docs/ssot/http-middleware-catalog.md`
- `docs/ssot/http-middleware-wiring.md`
- `docs/ssot/http-app-dispatch.md`
- `docs/ssot/tags.md`
- `docs/ssot/config-roots.md`
- `docs/ssot/modules-and-manifests.md`
- `docs/ssot/runtime-container-definitions.md`

## Related ADRs

- `docs/adr/ADR-0003-observability-errordescriptor-health-profiling-ports.md`
- `docs/adr/ADR-0005-routing-httpapp-ports.md`
- `docs/adr/ADR-0010-sensitive-data-redaction-boundary.md`
- `docs/adr/ADR-0014-di-container-tags-deterministic-order-reset-orchestration.md`
- `docs/adr/ADR-0024-kernel-module-plan-resolution.md`
- `docs/adr/ADR-0029-kernel-container-compile-artifact.md`
- `docs/adr/ADR-0030-canonical-runtime-container-definitions.md`
- `docs/adr/ADR-0036-platform-errors-errorhandler-exception-mapper.md`
- `docs/adr/ADR-0041-platform-http-runtime-pipeline-wiring.md`
- `docs/adr/ADR-0043-platform-http-app-router-middleware-action-invoker.md`
- `docs/adr/ADR-0046-content-negotiation-middleware.md`
