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

# coretsia/platform-problem-details

`platform/problem-details` is the HTTP Problem Details adaptation and deterministic error rendering package for Coretsia. It converts the canonical, format-neutral `ErrorDescriptor` into a safe public HTTP response through an explicitly selected PSR-15 error-boundary middleware.

Scope: deterministic `application/problem+json` responses with RFC7807-compatible `type`, `title`, and `status` members; deterministic HTML error pages; independently configurable ordinary renderers; context-preferred and bounded Accept-based renderer selection; ordinary status-only responses; bounded HTTP status and 405 Allow-header adaptation; fixed emergency HTTP `500` fallback; owner-specific error-render metrics; reuse of the canonical `ErrorHandlerInterface`; and declarative registration in the existing HTTP middleware slot.

Out of scope: exception normalization, additional exception mappers, error reporting, independent redaction, semantic HTTP content negotiation, customizable HTML templates or public error details, PSR response or stream factory implementations, HTTP pipeline execution, observability backends, Kernel UnitOfWork lifecycle, and reset orchestration.

This README is a consumer-oriented package summary. [docs/ssot/problem-details.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/problem-details.md) is authoritative for the exact HTTP representation, failure, and disclosure policies.

## Package identity

- Path: `packages/platform/problem-details`
- Package id: `platform/problem-details`
- Composer name: `coretsia/platform-problem-details`
- Module id: `platform.problem-details`
- Namespace: `Coretsia\Platform\ProblemDetails\*` (PSR-4: `src/`)
- Kind: runtime
- Config root: `problem_details`

Monorepo versioning is repo-wide only via git tags `vMAJOR.MINOR.PATCH`.

Per-package independent versions MUST NOT be used.

## Dependency policy

The package declares these production Composer dependencies:

- PHP `^8.4`
- `coretsia/core-contracts`
- `coretsia/core-foundation`
- `coretsia/platform-errors`
- `psr/http-message` `^2.0`
- `psr/http-factory` `^1.0`
- `psr/http-server-middleware` `^1.0`
- `psr/http-server-handler` `^1.0`

The package's `composer.json` is authoritative for exact internal Coretsia dependency constraints. The only direct Coretsia production-source dependencies are `core/contracts` and `core/foundation`, as governed by [docs/architecture/DEPENDENCIES.md](https://github.com/coretsia/monorepo/blob/main/docs/architecture/DEPENDENCIES.md). The declared PSR dependencies supply interfaces, not a concrete HTTP server or a PSR-7/PSR-17 implementation.

`core/contracts` owns `ErrorHandlerInterface`, the format-neutral `ErrorDescriptor`, `ContextAccessorInterface`, `ContextKeys`, and `MeterPortInterface`. `core/foundation` provides `StableJsonEncoder`, `AcceptMediaTypeSelector`, `VaryHeaderMerger`, canonical shared context and noop-safe observability bindings, canonical declarative container definitions, and the reserved HTTP middleware tag. `platform/errors` is a required runtime Composer/module dependency, supplying the canonical handler binding and its existing `platform.redaction` dependency. This runtime requirement does not authorize imports of concrete Errors or Redaction implementation classes.

Production source MUST NOT import concrete `platform/errors`, `platform/redaction`, or `platform/http` implementations, `core/kernel` classes, or logging, tracing, and metrics implementations. The package does not own a second serializer, mapper registry, reporter, redactor, response factory, HTTP middleware catalog, or HTTP pipeline.

## Runtime responsibilities

The package exposes the following runtime components:

- `ProblemDetails`: final readonly HTTP presentation model accepting only an error status and deriving its public type and title internally;
- `Adapter\ErrorDescriptorToProblemDetailsAdapter`: stateless adaptation of the canonical descriptor's optional HTTP status hint and separate validation of bounded 405 method metadata for the Allow header;
- `Renderer\ProblemDetailsJsonRenderer`: stateless JSON rendering through the existing Foundation `StableJsonEncoder`;
- `Renderer\ProblemDetailsHtmlRenderer`: stateless deterministic HTML rendering of the canonical public status and title;
- `Renderer\ProblemDetailsRendererSelector`: immutable ordinary renderer selection policy consuming renderer enablement, the canonical response-format context preference, and bounded Accept evaluation;
- `Http\Middleware\HttpErrorHandlingMiddleware`: PSR-15 boundary for downstream `Throwable` handling, ordinary renderer invocation, PSR response construction, fixed emergency fallback, and optional completed error-render observations;
- `Module\ProblemDetailsModule`: runtime module identity, config-root identity, and provider declaration;
- `Provider\ProblemDetailsServiceProvider`: the sole declarative provider of the five runtime services and one HTTP middleware tag.

The canonical flow for a caught downstream failure is:

```text
Throwable
  → ErrorHandlerInterface::handle() (platform/errors)
  → ErrorDescriptor (core/contracts)
      → ErrorDescriptorToProblemDetailsAdapter::map()
          → ProblemDetails
      → ErrorDescriptorToProblemDetailsAdapter::allowHeader()
          → validated Allow value or null
      → ProblemDetailsRendererSelector::select()
          → json → ProblemDetailsJsonRenderer
          → html → ProblemDetailsHtmlRenderer
          → null → status-only response
  → HTTP error response construction
      → PSR response and stream factories (compatible HTTP target)
  → optional completed error-render counter
```

`ProblemDetails` is a public HTTP presentation model, not a second normalized exception descriptor. Its adaptation consumes only the HTTP status hint. The separate Allow-header operation consumes only the bounded `allowed_methods` extension for status 405.

The adapter does not map raw `Throwable` objects, select exception mappers, reinterpret descriptor messages, or expose arbitrary extensions. Normalization, shared redaction, and eligible error reporting stay with `platform/errors`.

## Module selection and DI

Installing `coretsia/platform-problem-details` does not activate `HttpErrorHandlingMiddleware`. A compatible HTTP target MUST explicitly select `platform.problem-details` through its target-local Kernel `ModulePlan`. An unselected target receives neither the package's middleware binding nor its tag registration.

Problem Details participation is mandatory when `platform.http-app` is enabled in the effective HTTP target. The HTTP composition boundary requires actual outermost participation of the canonical error-boundary service and validates its exact resolved runtime class identity without resolving the service again.

For HTTP targets without HttpApp, Problem Details participation remains optional. Canonical contribution declaration validation remains applicable; the HttpApp-specific resolved error-boundary identity check does not apply.

These composition requirements are governed by [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md).

The module requires:

```text
core.foundation
platform.errors
```

`platform.errors` in turn requires the existing `platform.redaction` runtime module. The compatible HTTP target MUST provide concrete services for the required PSR factory ports. The canonical handler, shared context accessor, and effective meter bindings must also be available:

```text
Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface
Coretsia\Contracts\Context\ContextAccessorInterface
Coretsia\Contracts\Observability\Metrics\MeterPortInterface
Psr\Http\Message\ResponseFactoryInterface
Psr\Http\Message\StreamFactoryInterface
```

`ProblemDetailsServiceProvider` declares exactly five shared class services through the Foundation `ContainerDefinitionBuilder`: the adapter, JSON renderer, HTML renderer, renderer selector, and `HttpErrorHandlingMiddleware`. Constructor dependencies use canonical service references and explicit renderer and metric enablement values from the validated `problem_details` configuration subtree.

The selector receives the existing shared context accessor and both ordinary renderer enablement flags. The middleware receives the canonical handler, adapter, both renderers, selector, PSR response and stream factories, effective meter, and metric enablement flag.

All five class services remain registered independently of renderer and metric enablement. These settings control invocation and ordinary public presentation, not module selection or middleware participation.

The provider contributes exactly one `ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE` tag for the middleware, with priority `1000` and metadata `[]`:

```text
Tag:      http.middleware.system_pre
Service:  Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware
Priority: 1000
Metadata: []
```

The tag's HTTP-specific metadata and effective pipeline placement semantics are owned by `platform/http`, not by this package. Foundation owns reserved tag identifiers, tagged-service discovery, deterministic discovery ordering, and duplicate-registration handling. No package-local owner, path, or mode metadata is introduced. Kernel owns target-local module selection and provider ordering; source and compiled container definitions retain equivalent service and tag descriptors.

A missing required handler, context accessor, meter, or PSR factory binding MUST fail through the existing container composition/compilation boundary. The package does not silently create a concrete PSR factory or activate an HTTP runtime. Actual outermost execution is governed by canonical HTTP composition and verified through the compatible HTTP runtime. Standalone middleware tests validate package-local behavior but do not replace runtime integration verification.

## Configuration

The package owns the reserved `problem_details` config root. Its only canonical defaults file is `config/problem_details.php`, returning exactly the package-owned configuration subtree:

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

Both ordinary renderers are enabled by default. Error-render metrics are disabled by default.

The existing `config/rules.php` declares a strict ruleset with `schemaVersion = 1`, `configRoot = 'problem_details'`, required `renderers`, `renderers.enabled`, and `metrics` maps, and required boolean values for:

- `problem_details.renderers.enabled.json`;
- `problem_details.renderers.enabled.html`;
- `problem_details.metrics.enabled`.

Unknown keys, invalid map shapes, missing required keys, and non-boolean values are rejected by the existing Kernel `ConfigValidator`. Additional keys are forbidden at every declared map level.

### Ordinary renderer enablement

Use application-owned configuration overrides rather than editing package defaults. All four combinations of the independent renderer flags are supported.

Both renderers enabled (default):

```php
'renderers' => [
    'enabled' => [
        'json' => true,
        'html' => true,
    ],
],
```

JSON only:

```php
'renderers' => [
    'enabled' => [
        'json' => true,
        'html' => false,
    ],
],
```

HTML only:

```php
'renderers' => [
    'enabled' => [
        'json' => false,
        'html' => true,
    ],
],
```

Status-only responses:

```php
'renderers' => [
    'enabled' => [
        'json' => false,
        'html' => false,
    ],
],
```

Merge the intended renderer configuration into the existing `problem_details` subtree, preserving its other settings. Prepare and restart the affected runtime after changing effective configuration.

When both ordinary renderers are disabled, successfully adapted errors retain their HTTP status and applicable validated Allow header without rendering a public body.

Renderer enablement does not disable canonical error normalization, mandatory redaction, reporting eligibility, status adaptation, Allow-header validation, middleware participation, or the fixed emergency JSON response.

There are no configurable HTML templates, custom titles, renderer class names, public `detail`, `instance`, or extension fields, debug disclosure settings, custom exception-mapping settings, or redaction and emergency-response overrides. Config loading does not enable the module or change application presets.

## Ordinary renderer selection

`Renderer\ProblemDetailsRendererSelector` is a final readonly policy with the following public selection methods:

```php
public function select(ServerRequestInterface $request, int $status): ?string
public function canVaryByAccept(): bool
```

Selection returns exactly `json`, `html`, or `null`. A null result denotes intentionally disabled ordinary public-body rendering, not a negotiation failure or emergency fallback.

Renderer availability takes precedence over context and Accept preferences:

- When both ordinary renderers are disabled, selection returns `null`.
- When only JSON is enabled, selection returns `json`.
- When only HTML is enabled, selection returns `html`.
- When both are enabled, selection follows the canonical context preference and bounded Accept fallback policy.

Single-renderer and status-only modes do not read context or Accept.

With both ordinary renderers enabled, selection applies the following precedence:

1. An exact canonical `json` or `html` value from `ContextKeys::HTTP_RESPONSE_FORMAT` selects the corresponding renderer without reading Accept.
2. An unexpected non-null context value selects JSON without normalization or Accept evaluation.
3. An absent context preference and adapted HTTP status `406` select JSON without Accept evaluation.
4. Otherwise, the original request's Accept field values are evaluated through Foundation `AcceptMediaTypeSelector`.
5. If no positive-quality supported representation is selected, JSON is used.

The Accept candidates are `application/problem+json` without media parameters and `text/html` with UTF-8 charset, in that preference order. Equal positive effective qualities select JSON.

The shared Foundation evaluator owns media-range parsing, specificity, quality evaluation, explicit exclusions, and the fixed limits of `128` field values, `8192` aggregate bytes including logical comma separators, and `128` comma-separated segments.

Missing, malformed, unsupported, oversized, or entirely excluded Accept input selects JSON in dual-renderer mode. Context-access and Accept-access or evaluation failures also select JSON without changing the adapted error status.

Problem Details does not interpret query parameters, introduce an `application/json` alias for `application/problem+json`, or initiate another negotiation exception. The HTTP-owned preference is not the actual response representation or its Content-Type.

`canVaryByAccept()` returns `true` only when both ordinary renderers are enabled.

Exact selection and ownership requirements remain governed by the [Problem Details SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/problem-details.md), [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md), and [Context Keys SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-keys.md).

## RFC9457 response and deterministic JSON

RFC9457 is the normative JSON Problem Details format. The JSON renderer emits the RFC7807-compatible baseline of exactly three public fields, ordered as follows:

```json
{"status":404,"title":"Not Found","type":"about:blank"}
```

- `status`: an integer HTTP error status in the inclusive range `400..599`;
- `title`: the fixed English HTTP status title derived exclusively from `status`;
- `type`: the fixed URI reference `about:blank`.

`ProblemDetails::__construct(int $status)` does not accept an arbitrary public title, type, detail, instance, or extension map. Standard HTTP error statuses use the package's one canonical status/title mapping. An accepted non-standard error status uses `HTTP Error`; status `500` always uses `Internal Server Error`. There is no localization, caller-supplied title override, or custom type URI catalog.

The baseline omits `detail`, `instance`, arbitrary extension members, and all descriptor `code`, `message`, `severity`, and `schemaVersion` data. It also omits request and correlation identifiers, debug data, raw exception details, and diagnostic context. A redacted descriptor is not permission to expose its other fields.

`ProblemDetailsJsonRenderer` calls `StableJsonEncoder::encodeStableMap()` rather than introducing another serializer. JSON is compact, map keys are ordered deterministically, and every body has exactly one final LF (`\n`) and no additional formatting. Repeated rendering of the same accepted status produces identical bytes, independent of request or runtime state.

The actual HTTP response status MUST match the JSON `status` member. The canonical JSON representation Content-Type is `application/problem+json`.

## Deterministic HTML rendering

`ProblemDetailsHtmlRenderer` consumes the same immutable public `ProblemDetails` model and renders only its canonical status and title in a fixed minimal HTML document.

Both dynamic values are escaped using `htmlspecialchars()` with `ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5`, explicit `UTF-8` encoding, and double encoding enabled.

The renderer produces deterministic UTF-8 bytes, LF line endings, no BOM, and exactly one final LF. Its canonical representation Content-Type is `text/html; charset=utf-8`.

The built-in HTML error page is available in every application environment when ordinary HTML rendering is enabled. Its template, title mapping, and disclosure policy are not configurable or replaceable through application configuration.

The renderer does not consume descriptor messages, extensions, request data, diagnostic context, environment configuration, external resources, scripts, or arbitrary HTML.

## Response headers and Vary

Every generated error response sets `Cache-Control: no-store`.

Ordinary rendered responses use the selected renderer's exact Content-Type and body. Ordinary status-only responses preserve the adapted HTTP status and applicable validated Allow header, construct an empty stream, remove any factory-supplied Content-Type and Content-Encoding, and set `Content-Length: 0`.

For ordinary rendered responses when both ordinary renderers are enabled, the middleware adds the fixed `Accept` Vary dimension through Foundation `VaryHeaderMerger`, supplying the existing Vary field-value array or `null` for an absent header.

Foundation owns Vary token validation, case-insensitive deduplication, preservation of first-occurrence casing and order, deterministic required-header insertion, wildcard handling, and malformed-value fallback to `Vary: *`.

Single-renderer, status-only, and fixed emergency responses do not introduce an additional representation-dependent Accept dimension.

Problem Details owns its applicable representation-dependent Vary dimension. HTTP retains ownership of CORS-required dimensions, correlation and request-id headers, security-header application, and final-response completion.

## HTTP status adaptation and safe fallback

`ErrorDescriptorToProblemDetailsAdapter::map(ErrorDescriptor $descriptor): ProblemDetails` reads only `ErrorDescriptor::httpStatus()` as an optional transport hint for the public model. Integer hints in `400..599` are accepted; a `null` hint, an informational, success, or redirection hint, or another unsupported hint maps to HTTP `500` and `Internal Server Error`. The descriptor retains its own input validation policy.

The adapter separately exposes `allowHeader(ErrorDescriptor $descriptor): ?string`. For any descriptor whose HTTP status hint is not exactly `405`, the operation returns `null` independently of extension contents.

For status `405`, the adapter consumes only `extensions.allowed_methods` and requires:

- an actual non-empty list containing at most nine entries;
- exact string values belonging to `GET`, `HEAD`, `POST`, `PUT`, `PATCH`, `DELETE`, `OPTIONS`, `TRACE`, or `CONNECT`;
- unique entries in strictly ascending byte-order `strcmp` order.

The adapter does not trim, normalize, coerce, sort, deduplicate, or infer additional methods. It joins the validated list using exactly `', '`.

Missing or invalid required metadata fails with `InvalidArgumentException('problem-details-allow-invalid')` without publishing rejected values.

This is a closed protocol-metadata policy, not a general descriptor-to-header mapping. The method list does not become part of the public ProblemDetails model or either rendered representation. Allow-header validation remains mandatory independently of ordinary renderer availability.

`HttpErrorHandlingMiddleware::process()` returns a normally returned downstream response unchanged. When the downstream handler throws, the middleware calls `ErrorHandlerInterface::handle()` exactly once for the original `Throwable`, adapts the normalized descriptor through exactly one `map()` invocation, and independently derives the optional validated Allow value through exactly one `allowHeader()` invocation.

The renderer selector receives the original request and adapted HTTP status after successful public-model adaptation and Allow-header validation. The middleware invokes only the selected ordinary renderer. A null selection constructs an ordinary status-only response without invoking either renderer.

The adapted status, body, Content-Type, selected format, and Allow value are committed together only after all required adaptation and rendering operations succeed. The middleware then uses the injected response and stream factories to construct the HTTP response through immutable response mutation.

A successfully adapted status 405 response MUST set `Allow` to the exact validated value, including when both ordinary renderers are disabled. Every other generated response, including an emergency 500, MUST contain no Allow header. Any factory-supplied stale Allow header is removed from those responses.

If normalization, adaptation, required Allow-header validation, or rendering fails, the middleware does not retry normalization, adaptation, redaction, reporting, or rendering. It instead attempts a fixed emergency response with HTTP `500`, `Content-Type: application/problem+json`, `Cache-Control: no-store`, no Allow header, and the following exact body followed by one LF:

```text
{"status":500,"title":"Internal Server Error","type":"about:blank"}
```

The emergency body is a fixed canonical byte sequence constructed without invoking either ordinary renderer. Its availability is independent of both ordinary renderer enablement flags.

A successfully adapted ordinary status `500` response remains subject to ordinary renderer selection. An ordinary status-only response is not classified as an emergency response.

The emergency response does not introduce an additional Accept Vary dimension or produce an error-render metric increment.

If PSR response creation, stream creation, header mutation, or body replacement fails, the middleware rethrows the **original downstream `Throwable`** instead of replacing it with the transport failure. Failure to construct a response must not be represented as successful error handling. No secondary normalization, logging, reporting, or instrumentation pass is triggered by the fallback.

## Deterministic examples

The following examples use synthetic status hints and contain no private information. Ordinary JSON examples assume JSON-only rendering, and the ordinary HTML example assumes HTML-only rendering. The displayed headers describe responses constructed by the Problem Details boundary before independently applicable HTTP finalization. Each displayed JSON or HTML body has exactly one final LF; Markdown code fences are not part of the response bytes.

A status `405` hint with validated descriptor extension metadata `['allowed_methods' => ['GET', 'POST']]` yields:

```text
HTTP 405
Content-Type: application/problem+json
Cache-Control: no-store
Allow: GET, POST

{"status":405,"title":"Method Not Allowed","type":"about:blank"}
```

The Allow value is HTTP protocol metadata. The `allowed_methods` extension is not serialized into the JSON body.

With HTML-only rendering, the same status `405` hint and validated metadata yield:

```text
HTTP 405
Content-Type: text/html; charset=utf-8
Cache-Control: no-store
Allow: GET, POST
```

The exact HTML body is:

```html
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Error 405 - Method Not Allowed</title>
</head>
<body>
    <main>
        <h1>405 Method Not Allowed</h1>
    </main>
</body>
</html>
```

With both ordinary renderers disabled, the same successfully adapted error yields:

```text
HTTP 405
Content-Length: 0
Cache-Control: no-store
Allow: GET, POST
```

The body is empty, and Content-Type and Content-Encoding are absent.

When both ordinary renderers are enabled, the selected ordinary JSON or HTML response retains its corresponding representation and includes the applicable Accept Vary dimension.

A status `405` descriptor without valid required method metadata produces the fixed emergency HTTP `500` response below, without an Allow header.

An accepted standard error status hint `422` yields:

```text
HTTP 422
Content-Type: application/problem+json
Cache-Control: no-store

{"status":422,"title":"Unprocessable Content","type":"about:blank"}
```

An accepted non-standard error status hint `430` yields:

```text
HTTP 430
Content-Type: application/problem+json
Cache-Control: no-store

{"status":430,"title":"HTTP Error","type":"about:blank"}
```

A `null` or non-error status hint adapts to an ordinary HTTP `500`, subject to the configured ordinary renderer availability and selection policy.

A failed handler, adapter, required Allow-header validation, or renderer with working PSR factories yields the following fixed emergency response independently of ordinary renderer availability:

```text
HTTP 500
Content-Type: application/problem+json
Cache-Control: no-store

{"status":500,"title":"Internal Server Error","type":"about:blank"}
```

If response or stream construction fails, there is no generated Problem Details response; the original downstream `Throwable` propagates. A successful downstream request does not pass through the error adapter or renderer.

## Context and UnitOfWork

`ProblemDetailsRendererSelector` consumes the existing shared `ContextAccessorInterface` binding. When both ordinary renderers are enabled, it may read only `ContextKeys::HTTP_RESPONSE_FORMAT` through `get()` for ordinary renderer selection.

The canonical response-format preference remains HTTP-owned, and `ContentNegotiationMiddleware` is its sole authorized semantic writer. Problem Details does not write, remove, snapshot, clear, or reset context, introduce new `ContextKeys`, consume unrelated context values, or derive public identifiers from correlation or request context.

Renderer selection and response construction retain no request-local mutable state between invocations.

Kernel remains the owner of UnitOfWork lifecycle, correlation identity, and reset orchestration. Foundation retains its context/reset infrastructure. The presentation model, adapter, renderers, selector, provider, and middleware introduce no reset services, `ResetInterface` implementation, `kernel.reset` tag, mutable registry, or process-lifetime response cache.

## Observability

`platform/problem-details` owns exactly one optional completed error-render counter:

```text
http.error_render_total
```

`HttpErrorHandlingMiddleware` is its sole emitter and consumes the existing effective `MeterPortInterface` binding, including Foundation noop behavior.

The counter is enabled exclusively through `problem_details.metrics.enabled`, which defaults to `false`.

When enabled, exactly one increment of `1` is attempted after successful construction of an ordinary JSON or HTML error response, including application of its required headers and body.

The exact labels are:

- `status`: actual constructed ordinary HTTP error status, integer `400..599`;
- `outcome`: actual successfully rendered representation, exactly `json` or `html`.

Successful downstream pass-through, ordinary status-only responses, fixed emergency responses, disabled metrics, and failed response construction within the Problem Details boundary do not emit this counter. No status-only, emergency, or failed-render outcome is introduced.

A completed error-render observation does not establish successful HTTP finalization, request completion, or UnitOfWork completion. Subsequent failures at those boundaries do not invalidate, reclassify, or repeat the completed error-render observation.

Meter failures are isolated from the constructed response and do not initiate another increment attempt, normalization, rendering, reporting, or diagnostic pass.

The canonical `platform/errors` handler remains responsible for existing eligible error reporting, mapping diagnostics, redaction, timing, and optional observability collaborators. The error-render counter does not alter canonical error observations, HTTP negotiation decision observations, or HTTP request completion outcome semantics.

Ordinary status-only responses remain subject to canonical HTTP request completion observations.

The package introduces no spans, tracing backend, logging pipeline, diagnostics exporter, persistent telemetry, or independent observability backend. Its renderers and middleware do not log or re-report rendering failures.

Exact metric ownership, labels, emission boundaries, and failure isolation remain governed by the [Observability SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability.md).

## Errors

`platform/errors` owns Throwable normalization and its canonical mapper/fallback policies. `platform/problem-details` consumes only the resulting descriptor; it does not register another exception mapper, reporter, error-handler implementation, or error exception hierarchy.

HTTP-specific status and protocol-metadata adaptation is deterministic. A null or unsupported status hint maps to safe HTTP `500`. Status 405 requires valid bounded `allowed_methods` metadata; invalid or missing metadata fails closed instead of producing an incomplete method-not-allowed response.

Failure of the canonical handler, adapter, required Allow-header validation, or renderer selects the fixed emergency JSON representation without Allow if the injected PSR factories and required immutable response mutations can construct a response. Emergency JSON availability is independent of ordinary renderer enablement. If response construction fails, the original downstream `Throwable` takes precedence over every error generated during HTTP response construction.

Successful requests are returned unchanged. Neither normal nor emergency rendering invokes `ErrorHandlerInterface::handle()` a second time.

## Security / Redaction

Both public Problem Details representations are safe by construction. Their shared immutable model consumes only the admitted HTTP status hint and exposes exactly status, title, and type. JSON serializes those three public members; HTML renders only the escaped canonical status and title. Ordinary status-only responses expose no public response body.

The separately validated 405 Allow value is bounded HTTP protocol metadata, not a diagnostic disclosure channel. Neither this metadata nor arbitrary descriptor extensions are serialized into the public body, and no other descriptor extension is mapped to an HTTP header.

The adapter and renderers must never serialize raw `Throwable` messages, stack traces, previous exceptions, `ErrorDescriptor.message`, descriptor extensions, request headers, cookies, authorization values, session identifiers, request/response bodies, raw SQL, credentials, tokens, absolute local paths, private customer data, or other PII.

Mandatory shared descriptor redaction remains owned by `platform/errors` through the existing `platform.redaction` dependency. This package does not implement an alternative redactor, sensitive-key classifier, hashing engine, configurable disclosure policy, or diagnostic masking layer. Redacted values are not automatically approved for publication; `detail`, `instance`, and arbitrary extensions remain absent from the public schema.

The same closed public disclosure policy applies in every application environment, including `local` and `dev`, independently of application debug settings, renderer selection, and renderer or metric enablement.

For security vulnerabilities, report privately using the package's unmodified [Security Policy](./SECURITY.md). Do not file a public issue containing a suspected vulnerability or sensitive reproduction data.

## Non-goals

- Semantic HTTP content negotiation, independent Accept parsing, customizable HTML templates, localized titles, custom problem types, or arbitrary public `detail`, `instance`, and extension fields.
- A second Throwable handler, exception mapper registry, error reporter, redaction engine, serializer, or response-format registry.
- Concrete PSR-7/PSR-17 implementations, HTTP server adapters, route registration, middleware pipeline execution, or ownership of HTTP tag semantics.
- Debug disclosure modes, environment-derived error messages, request/correlation identifiers in public output, or diagnostic payload forwarding.
- Direct ContextStore access, context mutation, UnitOfWork lifecycle hooks, reset orchestration, mutable registries, telemetry backends, spans, metrics beyond the owner-specific completed error-render counter, logging, or persistence.
- Arbitrary descriptor-to-header mapping, configurable protocol-metadata disclosure, or ownership of HTTP runtime composition.

## References

- [Coretsia monorepo](https://github.com/coretsia/monorepo)
- [Problem Details SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/problem-details.md)
- [ErrorDescriptor SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/error-descriptor.md)
- [Errors Boundary SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/errors-boundary.md)
- [HTTP Middleware Catalog SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-catalog.md)
- [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md)
- [HTTP Application Dispatch SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-app-dispatch.md)
- [Context Keys SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-keys.md)
- [Context Store SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-store.md)
- [Observability SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability.md)
- [Observability and Errors SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability-and-errors.md)
- [Sensitive Data Redaction SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/sensitive-data-redaction.md)
- [Modules and Manifests SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/modules-and-manifests.md)
- [Runtime Container Definitions SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/runtime-container-definitions.md)
- [Config Roots Registry](https://github.com/coretsia/monorepo/blob/main/docs/ssot/config-roots.md)
- [Tags Registry](https://github.com/coretsia/monorepo/blob/main/docs/ssot/tags.md)
- [ADR-0040: Platform Problem Details HTTP adaptation](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0040-platform-problem-details-http-adaptation.md)
- [Package Dependencies](https://github.com/coretsia/monorepo/blob/main/docs/architecture/DEPENDENCIES.md)
