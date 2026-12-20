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

# Problem Details SSoT

```yaml
ssotVersion: 1
status: pre-stable
owner: platform/problem-details
```

## Scope

This document is the Single Source of Truth for the `platform.problem-details` HTTP error presentation policy: canonical `ErrorDescriptor` adaptation, immutable public `ProblemDetails` model, deterministic RFC9457 JSON and HTML representations, independent renderer availability, renderer selection, ordinary status-only responses, bounded HTTP Allow-header materialization, PSR-15 Throwable handling, fixed emergency JSON responses, explicit module activation, owner-specific render metrics, and public disclosure restrictions.

The implementation boundary is:

```text
packages/platform/problem-details/src/ProblemDetails.php
packages/platform/problem-details/src/Adapter/ErrorDescriptorToProblemDetailsAdapter.php
packages/platform/problem-details/src/Renderer/ProblemDetailsJsonRenderer.php
packages/platform/problem-details/src/Renderer/ProblemDetailsHtmlRenderer.php
packages/platform/problem-details/src/Renderer/ProblemDetailsRendererSelector.php
packages/platform/problem-details/src/Http/Middleware/HttpErrorHandlingMiddleware.php
packages/platform/problem-details/src/Module/ProblemDetailsModule.php
packages/platform/problem-details/src/Provider/ProblemDetailsServiceProvider.php
packages/platform/problem-details/config/problem_details.php
packages/platform/problem-details/config/rules.php
```

This SSoT defines HTTP error presentation policy. It MUST NOT redefine the format-neutral `ErrorDescriptor` field schema, the canonical Throwable normalization and reporting pipeline, shared redaction rules, Foundation serialization, Accept evaluation or Vary-header merging mechanisms, HTTP semantic content negotiation, context storage, or HTTP middleware slot taxonomy. Those remain owned by their respective authorities.

## Normative language

The words MUST, MUST NOT, SHOULD, SHOULD NOT, and MAY are normative.

## Goal

Provide deterministic, fail-closed HTTP error responses for caught downstream failures, using the canonical error handler exactly once and exposing only safe-by-construction public fields.

Ordinary error responses MUST support RFC9457 JSON, minimal HTML, or status-only presentation according to configured renderer availability and canonical renderer selection policy.

The fixed emergency JSON response MUST remain available independently of ordinary renderer availability.

The package MUST operate without a second exception mapper, error reporter, redaction engine, JSON serializer, HTTP pipeline, observability backend, or reset lifecycle.

## Authority and ownership (MUST)

`core/contracts` owns `ErrorHandlerInterface`, the format-neutral `ErrorDescriptor`, and `ErrorHandlingContext`. `platform/errors` owns canonical Throwable-to-`ErrorDescriptor` mapping, mandatory descriptor redaction, and eligible error reporting. `platform/redaction` supplies the shared redaction implementation through the existing `platform.errors` module dependency.

`platform/problem-details` owns HTTP-specific adaptation, the immutable `ProblemDetails` presentation model, deterministic JSON and HTML rendering, ordinary renderer selection, status-only error presentation, validated Allow-header materialization, the PSR-15 error-boundary middleware, and its owner-specific completed error-render counter.

It MUST consume the existing `ErrorHandlerInterface` binding and MUST NOT construct an alternative error handler, mapper registry, fallback exception mapper, reporter, redactor, or exception hierarchy.

`core/foundation` owns the shared stable JSON encoder, bounded Accept media-range evaluation through `AcceptMediaTypeSelector`, deterministic Vary field-value merging through `VaryHeaderMerger`, and the canonical context storage and noop-safe observability bindings.

Problem Details consumes those mechanisms without taking ownership of their implementations or the HTTP-owned semantic negotiation policy.

`platform/http` is the semantic owner of HTTP middleware execution, slot ordering, tag metadata semantics, request/response lifecycle, and pipeline integration. `platform/problem-details` MUST NOT create a competing HTTP middleware catalog, runtime pipeline, tag identifier, route registry, or transport lifecycle.

The canonical ownership flow is:

```text
Downstream Throwable
  → HttpErrorHandlingMiddleware (platform/problem-details)
      → ErrorHandlerInterface::handle() (platform/errors)
          → ErrorDescriptor (core/contracts)
      → ErrorDescriptorToProblemDetailsAdapter::map()
          → ProblemDetails
      → ErrorDescriptorToProblemDetailsAdapter::allowHeader()
          → validated Allow value or null
      → ProblemDetailsRendererSelector
          → json → ProblemDetailsJsonRenderer
          → html → ProblemDetailsHtmlRenderer
          → null → status-only response
      → PSR response and stream factories (compatible HTTP target)
      → completed ordinary render observation, when applicable
  → canonical HTTP final-response completion
```

`ProblemDetails` is a transport-specific response model, not a replacement for `ErrorDescriptor`. Neither `ErrorDescriptor` nor `ErrorHandlerInterface` may gain a PSR HTTP dependency because of this adapter.

## Module selection and declarative DI (MUST)

The runtime module id is `platform.problem-details`, the package id is `platform/problem-details`, and the Composer name is `coretsia/platform-problem-details`. The package namespace is `Coretsia\Platform\ProblemDetails`.

Physical package installation alone MUST NOT activate `HttpErrorHandlingMiddleware`. The module MUST be explicitly selected in the target-local Kernel `ModulePlan` for a compatible HTTP target. An unselected target MUST NOT receive the problem-details middleware service or its HTTP middleware tag contribution.

The module requires `core.foundation` and `platform.errors` through canonical module composition. `platform.errors` supplies its existing `platform.redaction` dependency. A compatible HTTP target MUST provide services for the PSR `ResponseFactoryInterface` and `StreamFactoryInterface` ports before the selected middleware can construct responses. Missing required services MUST fail through the existing container composition or compilation boundary; the package MUST NOT silently supply an ad-hoc transport factory.

The selected `ProblemDetailsServiceProvider` MUST declaratively register exactly five package-owned shared class services:

```text
Coretsia\Platform\ProblemDetails\Adapter\ErrorDescriptorToProblemDetailsAdapter
Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsJsonRenderer
Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsHtmlRenderer
Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector
Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware
```

Its required service references are:

```text
Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface
Coretsia\Contracts\Context\ContextAccessorInterface
Coretsia\Contracts\Observability\Metrics\MeterPortInterface
Psr\Http\Message\ResponseFactoryInterface
Psr\Http\Message\StreamFactoryInterface
```

The provider MUST read the validated `problem_details` configuration subtree through `ContainerDefinitionContext::configRoot('problem_details')`.

The selector MUST receive the effective shared context accessor and both explicit ordinary renderer enablement booleans.

The middleware MUST receive the canonical error handler, adapter, both renderers, selector, PSR response and stream factories, effective meter, and explicit metric enablement boolean.

All service dependencies MUST use canonical `ContainerValueReference::service()` references.

Every renderer enablement combination MUST preserve the same five shared class-service declarations, required services, and canonical middleware tag contribution. Renderer availability controls invocation and public presentation only.

The provider MUST NOT register another context store, redactor, meter implementation, renderer registry, transport factory, or fallback service. It MUST NOT require the optional `http` configuration root or direct `platform.http` module participation.

The provider MUST contribute exactly one existing `ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE` registration for `HttpErrorHandlingMiddleware` at priority `1000`. The tag value is `http.middleware.system_pre`; tag metadata MUST be exactly `[]`. HTTP retains ownership of slot semantics and actual outermost middleware execution. No package-local `owner`, `path`, or `mode` metadata is authorized.

The provider's canonical declarative definitions MUST yield equivalent source and compiled service bindings and tag descriptors. Provider ordering and target-local module selection remain Kernel-owned. There is no parallel imperative container graph, runtime closure, or mutable provider registry.

Production-source imports from concrete `platform/errors`, `platform/redaction`, `platform/http`, `core/kernel`, logging, tracing, or metrics implementations MUST NOT be introduced. Direct source dependencies remain limited to `core/contracts`, `core/foundation`, and the explicitly declared PSR interfaces. The `platform/errors` Composer/module edge is a runtime binding requirement, not permission to import its concrete classes.

## Configuration and ownership (MUST)

The reserved package-owned config root is `problem_details`. Its only canonical defaults path is `config/problem_details.php`, returning exactly the package-owned configuration subtree without a second root wrapper.

The canonical defaults are:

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

The strict declarative `config/rules.php` policy MUST enforce:

- `schemaVersion = 1`;
- `configRoot = 'problem_details'`;
- required `renderers`, `renderers.enabled`, and `metrics` map subtrees;
- `additionalKeys = false` at the root and every nested map;
- required boolean `renderers.enabled.json`, `renderers.enabled.html`, and `metrics.enabled` values;
- admission of all four ordinary renderer enablement combinations.

Missing required keys, invalid map shapes, non-boolean flag values, and unknown keys MUST be rejected by the existing Kernel configuration validator.

Both ordinary renderers are enabled by default. Disabling either renderer makes it unavailable for ordinary error presentation. Disabling both renderers selects ordinary status-only responses.

Ordinary renderer availability MUST NOT control canonical error normalization, mandatory redaction, reporting eligibility, status adaptation, Allow-header validation, middleware registration, or fixed emergency JSON response availability.

Metric enablement controls only the owner-specific completed error-render counter.

Configurable HTML templates, custom titles, public detail, instance, extensions, local or debug disclosure, stacktrace settings, renderer class names, emergency-response overrides, custom exception mapping, and redaction overrides MUST NOT be supported.

The package MUST use declarative configuration rules without environment-derived disclosure behavior, executable validators, or configuration callbacks.

This package MUST NOT create another config root, change application presets, or activate itself through configuration or installation side effects.

## Canonical HTTP response schema (MUST)

RFC9457 is the normative JSON Problem Details format. The canonical JSON representation uses only the three members supported by RFC7807-compatible clients:

```json
{
  "status": 404,
  "title": "Not Found",
  "type": "about:blank"
}
```

The canonical response-model map is exactly:

```text
status: integer in 400..599
title: fixed English HTTP error title derived from status
type: "about:blank"
```

The map MUST contain these three keys in stable JSON key order and no additional public members.

`ProblemDetails` MUST be `final readonly`. Public construction MUST accept only the integer HTTP error status, never a caller-supplied `title`, `type`, `detail`, `instance`, or arbitrary text or extension map. The status is the sole input to title derivation. The `type` URI reference MUST always be exactly `about:blank`.

`detail`, `instance`, arbitrary extension members, descriptor `code`, `message`, `severity`, `schemaVersion`, request identifiers, correlation identifiers, and debug metadata MUST NOT appear in any public representation.

The HTML renderer consumes only the canonical status and title of the same immutable public `ProblemDetails` model. Ordinary status-only presentation consumes the adapted status without rendering a public response body.

Mandatory descriptor redaction does not authorize public disclosure of diagnostic data.

The status represented in an ordinary rendered body MUST equal the actual HTTP response status returned by the middleware.

The canonical ordinary representation content types are:

- JSON: `application/problem+json`;
- HTML: `text/html; charset=utf-8`.

Ordinary status-only responses MUST have an empty body and no representation Content-Type.

Every generated error response, including ordinary status-only and fixed emergency responses, MUST set `Cache-Control: no-store`.

## Renderer selection (MUST)

`ProblemDetailsRendererSelector` MUST be a final readonly policy with explicit dependencies on `ContextAccessorInterface` and both ordinary renderer enablement booleans.

The canonical public API is:

```php
public function select(ServerRequestInterface $request, int $status): ?string
public function canVaryByAccept(): bool
```

Renderer availability MUST take precedence over context and Accept preferences.

| JSON enabled | HTML enabled | Ordinary selection                                              |
|--------------|--------------|-----------------------------------------------------------------|
| `true`       | `true`       | Context preference, bounded Accept evaluation, or JSON fallback |
| `true`       | `false`      | `json`                                                          |
| `false`      | `true`       | `html`                                                          |
| `false`      | `false`      | `null`                                                          |

`null` denotes intentionally disabled ordinary public-body rendering only. It MUST NOT represent a negotiation error, malformed input, or emergency fallback.

Single-renderer and status-only selection MUST NOT read context or request headers.

`canVaryByAccept()` MUST return `true` only when both ordinary renderers are enabled.

When both ordinary renderers are enabled, selection MUST follow this exact precedence:

1. Read `ContextKeys::HTTP_RESPONSE_FORMAT` through `ContextAccessorInterface::get()`.
2. Return the exact canonical `json` or `html` context preference without reading Accept.
3. Select JSON for an unexpected non-null context value, without coercion, normalization, or Accept evaluation.
4. When the context preference is absent and the adapted status is `406`, select JSON without reading Accept.
5. Otherwise, evaluate the original request's Accept field values through the shared bounded Foundation mechanism.
6. Select JSON when no positive-quality supported representation is selected.

The absent-context HTTP `406` rule applies independently of the origin of that status. A canonical context-selected HTML preference remains eligible for a downstream application-generated `406`.

A disabled renderer MUST NOT be selected by context or Accept preferences.

Context-access, Accept-header access, and Accept evaluation failures MUST safely select JSON in dual-renderer mode without replacing the adapted HTTP status or initiating another HTTP error.

### Shared Accept evaluation

The selector MUST delegate all media-range parsing and quality evaluation to `Coretsia\Foundation\Http\Negotiation\AcceptMediaTypeSelector`.

The trusted actual representation candidates MUST be supplied in exactly this preference order:

```php
[
    'json' => [
        'type' => 'application',
        'subtype' => 'problem+json',
        'parameters' => [],
    ],
    'html' => [
        'type' => 'text',
        'subtype' => 'html',
        'parameters' => ['charset' => 'utf-8'],
    ],
]
```

The Foundation mechanism owns bounded parsing, quality evaluation, media-type and media-parameter specificity, explicit exclusions, and equal-quality candidate ordering.

Equal positive candidate qualities MUST select JSON.

A missing, malformed, unsupported, oversized, or entirely excluded Accept value MUST select JSON when both ordinary renderers are enabled.

The selector MUST use only `hasHeader('Accept')` and `getHeader('Accept')` on the original request. It MUST NOT consume `getHeaderLine()`, query parameters, raw query strings, cookies, request bodies, or unrelated headers.

The selector MUST NOT implement another Accept parser, structured-syntax suffix matching rule, or `application/json` alias for `application/problem+json`.

HTTP-owned negotiation retains responsibility for supported response-format policy, query precedence, configured defaults, strict rejection, and context publication.

Problem Details selection MUST NOT change the adapted HTTP status, throw a negotiation exception, normalize a Throwable, construct a response, mutate context, emit observations, or retain invocation-local selection state.

## Accepted status hints and title mapping (MUST)

`ErrorDescriptor.httpStatus` is an optional transport hint only. The adapter MUST accept integers in the inclusive `400..599` range. `null`, informational, success, redirection, or otherwise unsupported hints MUST produce the safe HTTP `500` fallback. The canonical descriptor may itself reject values outside its own format-neutral HTTP hint contract; adaptation MUST NOT weaken that contract.

`ProblemDetails` MUST reject direct construction with statuses outside `400..599`. For accepted standard HTTP errors, titles MUST use the following fixed English phrases, consistent with the supported RFC9110 status semantics:

```text
400 Bad Request
401 Unauthorized
402 Payment Required
403 Forbidden
404 Not Found
405 Method Not Allowed
406 Not Acceptable
407 Proxy Authentication Required
408 Request Timeout
409 Conflict
410 Gone
411 Length Required
412 Precondition Failed
413 Content Too Large
414 URI Too Long
415 Unsupported Media Type
416 Range Not Satisfiable
417 Expectation Failed
421 Misdirected Request
422 Unprocessable Content
423 Locked
424 Failed Dependency
425 Too Early
426 Upgrade Required
428 Precondition Required
429 Too Many Requests
431 Request Header Fields Too Large
451 Unavailable For Legal Reasons
500 Internal Server Error
501 Not Implemented
502 Bad Gateway
503 Service Unavailable
504 Gateway Timeout
505 HTTP Version Not Supported
506 Variant Also Negotiates
507 Insufficient Storage
508 Loop Detected
510 Not Extended
511 Network Authentication Required
```

An accepted error status absent from this fixed standard-title set, including `418`, `430`, `512`, and `599`, MUST use exactly `HTTP Error`. The safe fallback status `500` MUST use exactly `Internal Server Error`.

There MUST be one canonical status/title implementation mapping, owned by `ProblemDetails`. The adapter, renderer, middleware, configuration, and test utilities MUST NOT introduce a second runtime lookup table or derive titles from `ErrorDescriptor.message`, `ErrorDescriptor.code`, request data, `Throwable`, locale, environment, or application configuration.

## HTTP Allow-header materialization (MUST)

`ErrorDescriptorToProblemDetailsAdapter::map(ErrorDescriptor $descriptor): ProblemDetails` MUST consume only the optional HTTP status hint when constructing the public `ProblemDetails` model.

The adapter MUST separately expose:

```php
public function allowHeader(ErrorDescriptor $descriptor): ?string
```

For every descriptor whose `httpStatus()` is not exactly `405`, `allowHeader()` MUST return `null`. Extension metadata MUST NOT contribute an Allow header for a non-405 descriptor.

For a descriptor with `httpStatus() === 405`, the adapter MUST consume only the exact `extensions.allowed_methods` member.

The admitted value MUST satisfy all of the following requirements:

- an actual non-empty PHP list containing at most nine entries;
- every entry is an exact string;
- every entry belongs to the closed admitted method vocabulary;
- no duplicate entries;
- strictly ascending byte-order `strcmp` ordering.

The complete admitted method vocabulary is:

```text
GET
HEAD
POST
PUT
PATCH
DELETE
OPTIONS
TRACE
CONNECT
```

This vocabulary defines membership only. The supplied list MUST already satisfy canonical `strcmp` ordering.

The adapter MUST validate the exact entry type before membership and ordering checks. It MUST NOT trim, uppercase, normalize, sort, deduplicate, coerce, or otherwise repair supplied metadata.

Missing, null, empty, malformed, oversized, unsorted, duplicate-containing, or unsupported method metadata MUST fail closed with exactly:

```php
InvalidArgumentException('problem-details-allow-invalid')
```

Unsupported methods, the observability-only `OTHER` sentinel, whitespace-containing strings, and CR/LF-containing strings MUST NOT be admitted.

Rejected values MUST NOT appear in exception messages or custom exception state.

The validated list MUST be joined using exactly `', '` as the separator.

For example:

```php
['GET', 'POST']
```

produces exactly:

```text
GET, POST
```

The adapter MUST NOT infer additional methods, introduce implicit HEAD or OPTIONS entries, or perform route matching.

`allowed_methods` is the sole descriptor extension admitted for HTTP Allow-header materialization. It MUST NOT be included in the public `ProblemDetails` model or either rendered response body.

Required HTTP `405` metadata validation MUST remain independent of ordinary renderer availability. A successfully validated Allow value MUST be applied to ordinary JSON, HTML, and status-only HTTP `405` responses.

No arbitrary descriptor-to-header mapping, configurable header registry, or additional public extension-disclosure policy is permitted.

The adapter consumes bounded metadata from the format-neutral `ErrorDescriptor` contract. It MUST NOT depend on concrete `platform/http-app` or `platform/routing` implementations.

The producer-owned extension contract remains governed by [ErrorDescriptor SSoT](./error-descriptor.md).

## Deterministic JSON serialization (MUST)

`ProblemDetailsJsonRenderer::render(ProblemDetails $problem): string` MUST delegate to the existing `StableJsonEncoder::encodeStableMap()` and MUST NOT implement a second serializer or use ad-hoc `json_encode()` as an alternative production writer.

The renderer MUST preserve the Foundation stable-JSON contract: recursive map-key sorting by byte-order comparison, list-order preservation, compact JSON encoding, and exactly one final LF (`\n`). The baseline Problem Details representation has no lists or nested maps. Its exact canonical byte order is:

```text
{"status":404,"title":"Not Found","type":"about:blank"}
```

The line above is terminated by one LF; there is no leading whitespace, indentation, trailing space, or second newline in the generated body. Repeated rendering of the same accepted status MUST yield identical bytes, independent of descriptor insertion order, request, locale, clock, randomness, or process state.

`StableJsonEncoder` remains the single authority for JSON-safe value validation. Unsupported floats (including NaN and infinity), objects, closures, resources, malformed map keys, and invalid encoding MUST NOT be coerced into public output. The fixed `ProblemDetails` model MUST admit only its safe scalar fields, so raw nested payloads cannot reach the renderer through its public API.

The renderer MUST NOT construct PSR responses, inspect application context, write output streams, emit diagnostics, record metrics or spans, log, or retain mutable state.

`ProblemDetailsJsonRenderer::contentType(): string` MUST return exactly `application/problem+json`.

## Deterministic HTML rendering (MUST)

`ProblemDetailsHtmlRenderer` MUST be final and stateless. It MUST expose:

```php
public function render(ProblemDetails $problem): string
public function contentType(): string
```

The fixed content type MUST be exactly:

```text
text/html; charset=utf-8
```

The renderer MUST consume only `ProblemDetails::status()` and `ProblemDetails::title()`. The canonical status/title mapping remains owned by `ProblemDetails`.

The exact document structure, indentation, and element order are:

```html
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Error {status} - {title}</title>
</head>
<body>
    <main>
        <h1>{status} {title}</h1>
    </main>
</body>
</html>
```

`{status}` and `{title}` denote escaped dynamic values from the canonical public model.

All dynamically inserted values MUST be escaped as UTF-8 text using `htmlspecialchars()` with explicit `ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5` flags, encoding `UTF-8`, and double encoding enabled.

Escaping MUST remain private to the renderer.

The generated document MUST use deterministic UTF-8 bytes, LF line endings, no BOM, and exactly one final LF after the closing html element.

Equivalent public models MUST produce identical HTML bytes across repeated invocations.

The renderer MUST NOT consume an `ErrorDescriptor`, Throwable, request, context, environment, debug configuration, redactor, clock, or random source.

The renderer MUST NOT support configurable templates, arbitrary HTML, scripts, inline event handlers, external resources, view engines, diagnostic fields, or another status/title mapping.

The renderer MUST NOT construct PSR responses, write output streams, emit logs, metrics or spans, or retain mutable state.

## PSR-15 Throwable boundary (MUST)

`HttpErrorHandlingMiddleware` MUST implement PSR-15 `MiddlewareInterface` and delegate successful downstream processing unchanged. It MUST catch downstream `Throwable` at the outer HTTP error boundary without installing a global PHP exception handler or altering HTTP pipeline execution ownership.

For each caught downstream `Throwable`, it MUST invoke the canonical `ErrorHandlerInterface::handle()` exactly once with that original object. Only the returned normalized `ErrorDescriptor` may be adapted into `ProblemDetails`. Neither an adapter failure nor a renderer failure may cause a second `handle()` call or another exception-mapping, reporting, or redaction pass.

After successful canonical normalization, the middleware MUST obtain the public `ProblemDetails` model through exactly one `ErrorDescriptorToProblemDetailsAdapter::map()` invocation. Only after successful public-model adaptation MUST it obtain the validated optional Allow value through exactly one `ErrorDescriptorToProblemDetailsAdapter::allowHeader()` invocation.

After successful Allow-header validation, the middleware MUST invoke `ProblemDetailsRendererSelector::select()` using the original request received by the outer error boundary and the adapted HTTP error status.

When selection returns `json`, only `ProblemDetailsJsonRenderer` MUST be invoked. When selection returns `html`, only `ProblemDetailsHtmlRenderer` MUST be invoked.

Both renderers MUST consume the same safe-by-construction public `ProblemDetails` model. The selected response content type MUST be obtained from the invoked renderer.

When selection returns `null`, the middleware MUST NOT invoke either renderer. The successfully adapted ordinary response MUST use an empty body without a representation Content-Type.

The adapted status, body, content type, selected format, and validated Allow value MUST be committed together only after all required ordinary adaptation and rendering operations succeed.

The middleware MUST maintain invocation-local construction state that distinguishes a successfully adapted ordinary response from the fixed emergency response. Neither status `500` nor a null renderer selection alone establishes emergency fallback.

The middleware MUST construct responses using only the injected PSR response and stream factories. Every generated response MUST set `Cache-Control: no-store` and apply the selected body through immutable response mutation.

Ordinary rendered responses MUST use the selected renderer's exact content type and rendered bytes.

For ordinary status-only responses, the middleware MUST:

- preserve the adapted HTTP error status;
- construct an empty stream through the injected stream factory;
- remove any factory-supplied `Content-Type` and `Content-Encoding` headers;
- set `Content-Length` to exactly `0`;
- preserve applicable validated Allow metadata;
- apply `Cache-Control: no-store`.

All response-interface validation and immutable response mutation requirements MUST remain applicable to every generated response.

The middleware MUST apply the exact validated `Allow` header only to a successfully adapted HTTP `405` response.

For every other generated response, including the emergency HTTP `500` response, the middleware MUST ensure that no Allow header is present. An existing Allow header supplied by a response factory MUST be removed from such responses.

### Vary-header policy

For an ordinary rendered response when both ordinary renderers are enabled, the middleware MUST add the fixed `Accept` Vary dimension.

The middleware MUST use `Coretsia\Foundation\Http\Header\VaryHeaderMerger::merge()` with the actual existing Vary field-value array, or `null` when the header is absent, and the trusted required-header list `['Accept']`.

Foundation owns Vary token parsing, case-insensitive deduplication, first-occurrence casing, deterministic ordering, wildcard handling, and malformed-input fail-closed behavior.

Problem Details MUST NOT implement another Vary parser or merger.

Single-renderer responses, ordinary status-only responses, and fixed emergency responses MUST NOT receive an additional representation-dependent Vary dimension from Problem Details.

Existing response Vary dimensions remain subject to the canonical shared merging mechanism when merging is required.

CORS-required Vary dimensions, security headers, response identity headers, and final-response completion remain owned by the HTTP runtime and MUST be applied through its canonical finalization policy.

The middleware MUST NOT directly read or forward raw request headers, cookies, request bodies, query secrets, exception messages, traces, previous exceptions, arbitrary descriptor extensions, or runtime context metadata.

Request-dependent representation selection MUST occur exclusively through `ProblemDetailsRendererSelector` under its narrowly scoped context and Accept read authority.

The validated Allow value remains the only descriptor-extension-derived response header permitted by this boundary.

No response is constructed or modified by the error boundary on the successful downstream path.

## Failure isolation and emergency response (MUST)

Failure of `ErrorHandlerInterface`, adaptation, rendering, or required HTTP `405` allowed-method metadata admission MUST retain the fixed safe emergency JSON response, without retrying normalization, adaptation, rendering, redaction, or reporting.

Emergency JSON availability MUST remain independent of both ordinary renderer enablement flags.

Missing or invalid required `allowed_methods` metadata MUST NOT produce an HTTP `405` response without a valid Allow header. The adapted status, body, content type, selected format, and optional Allow value MUST remain uncommitted when any required ordinary adaptation or rendering operation fails.

A successfully adapted ordinary status-only response MUST NOT initiate emergency fallback. A successfully adapted ordinary status `500` response MUST remain subject to ordinary renderer selection.

The exact emergency body is the following literal JSON object followed by one LF:

```text
{"status":500,"title":"Internal Server Error","type":"about:blank"}
```

The emergency HTTP response MUST use status `500`, `Content-Type: application/problem+json`, and `Cache-Control: no-store`. It MUST NOT contain an Allow header, rejected method metadata, or a partially rendered ordinary error body.

The body MUST be the fixed canonical byte sequence, not dynamically serialized error information, a diagnostic message, or an alternate JSON encoding implementation.

Neither ordinary renderer may be invoked to construct the emergency body.

The emergency response MUST NOT receive an additional representation-dependent Vary dimension or produce an error-render metric increment.

Both ordinary and emergency responses MUST use the injected PSR response and stream factories. If response creation, stream creation, response header mutation, or body replacement fails, the middleware MUST preserve and rethrow the **original downstream `Throwable`**. It MUST NOT substitute a factory, renderer, adapter, or handler failure as the primary application error or claim a successfully constructed response when no valid response exists.

The emergency path MUST NOT create a second error reporter, log, metric, span, warning event, reset hook, recursive HTTP response, or alternative exception hierarchy. Error reporting remains entirely within the canonical handler's existing responsibility and failure isolation.

## Security and redaction (MUST)

Public Problem Details MUST be safe by construction. The public `ProblemDetails` model consumes only the validated `httpStatus` hint.

The adapter MUST NOT forward `ErrorDescriptor.message`, `code`, `severity`, `extensions`, `schemaVersion`, raw Throwable or previous-exception details, stack traces, request or response payloads, or arbitrary diagnostic context into any public representation.

The sole admitted descriptor-extension consumption for HTTP presentation is the exact `allowed_methods` member for validated HTTP `405` Allow-header materialization independently of ordinary renderer availability.

This protocol-specific admission does not authorize publication of arbitrary descriptor extensions, arbitrary response-header names or values, or raw request metadata. Redacted metadata remains subject to the same closed output policy.

Secrets, credentials, authorization headers, cookies, session identifiers, tokens, passwords, SQL, absolute local paths, private customer data, profile payloads, and other PII MUST NOT be exposed in any public error representation.

JSON MUST contain only the canonical `status`, `title`, and `type` members. HTML MUST contain only the canonical escaped status and title within the fixed document structure. Ordinary status-only responses MUST contain no response-body bytes.

Public `detail`, `instance`, custom titles, stack traces, and diagnostic information MUST remain unavailable in every environment, including `local`, `dev`, and production, independently of debug configuration and mandatory descriptor redaction.

Raw Accept and context preference values MUST NOT be retained or exported to public bodies, descriptor extensions, logs, spans, metrics, or other diagnostic payloads.

The bounded actual error-render outcome defined by the observability policy is not an export of the raw selection input.

`platform/errors` remains authoritative for descriptor normalization and mandatory use of the shared redactor. `platform/problem-details` MUST NOT re-redact, classify sensitive keys independently, hash or truncate arbitrary data for public output, or introduce a second redaction policy. Safe error responses MUST rely on the restricted output schema rather than treating redacted input as implicitly publishable.

## Context, UnitOfWork, observability, and reset (MUST)

Kernel remains the owner of UnitOfWork lifecycle, correlation identity, and reset orchestration. Foundation remains the owner of the shared context store and its canonical reset execution.

`ProblemDetailsRendererSelector` is the only package-owned runtime consumer authorized to read `ContextKeys::HTTP_RESPONSE_FORMAT` through:

```php
ContextAccessorInterface::get(ContextKeys::HTTP_RESPONSE_FORMAT)
```

The read MUST occur only when both ordinary renderers are enabled and an error representation must be selected.

The provider MUST inject the existing effective shared context accessor. The package MUST NOT require concrete `ContextStore`, create context keys, consume unrelated context values, write or remove context entries, access snapshots, derive public identifiers, or start, finish, clear, or reset a UnitOfWork.

`ContentNegotiationMiddleware` remains the sole authorized semantic writer of the response-format preference.

Successful canonical Foundation reset MUST clear the preference before the next UnitOfWork. Shared renderers, selector, and middleware MUST NOT retain previous request-local selection or response construction state.

`ProblemDetails`, the adapter, renderers, selector, provider, and middleware MUST NOT own mutable request-local registries, static output caches, reset state, or `ResetInterface` implementations. No `kernel.reset` or other lifecycle tag may be contributed.

### Error-render metrics

The package owns exactly one render counter:

```text
http.error_render_total
```

`HttpErrorHandlingMiddleware` is the sole emitter of this metric and MUST consume the existing effective `MeterPortInterface` binding.

The metric is enabled exclusively through `problem_details.metrics.enabled`.

When enabled, exactly one increment of `1` MUST be attempted after successful construction of an ordinary JSON or HTML error response, including application of its required headers and body.

The exact labels are:

- `status`: actual constructed ordinary HTTP error status, integer `400..599`;
- `outcome`: actual rendered representation, exactly `json` or `html`.

Successful downstream pass-through, ordinary status-only responses, fixed emergency responses, disabled metrics, and failed response construction MUST NOT produce this counter increment.

Meter failures MUST NOT invalidate the constructed response, trigger another increment attempt, or initiate another normalization, rendering, reporting, or diagnostic pass.

The error-render counter MUST NOT alter canonical error mapping metrics, HTTP negotiation decision observations, HTTP request completion metrics, or their outcome semantics.

Ordinary status-only responses remain subject to canonical HTTP request completion observations.

Metric naming, label admission, emission boundaries, and failure isolation are governed by [Observability SSoT](./observability.md).

### Spans and logs

The package MUST NOT introduce additional spans, logs, error-event streams, duration metrics, tracing or metrics backends, exporters, warning diagnostics, or recursive self-instrumentation.

Canonical error reporting, timing, error spans, error metrics, and error logs remain owned by `platform/errors` and its canonical collaborators.

Canonical HTTP request observations remain owned by the HTTP runtime.

Repeated independent requests MUST preserve identical public disclosure rules without leaking state from earlier failures.

## Deterministic examples

The following responses use synthetic, non-sensitive inputs and show the headers owned by the Problem Details boundary. Subsequent canonical HTTP finalization remains applicable.

Every shown JSON or HTML body ends in exactly one LF. Ordinary status-only responses contain zero body bytes.

With both ordinary renderers enabled and JSON selected, a canonical descriptor with `httpStatus = 422` produces:

```text
HTTP 422
Content-Type: application/problem+json
Cache-Control: no-store
Vary: Accept

{"status":422,"title":"Unprocessable Content","type":"about:blank"}
```

With both ordinary renderers enabled and HTML selected, a canonical descriptor with `httpStatus = 404` produces:

```text
HTTP 404
Content-Type: text/html; charset=utf-8
Cache-Control: no-store
Vary: Accept

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Error 404 - Not Found</title>
</head>
<body>
    <main>
        <h1>404 Not Found</h1>
    </main>
</body>
</html>
```

A canonical method mismatch descriptor with `httpStatus = 405` and `extensions.allowed_methods = ['GET', 'POST']`, with both ordinary renderers enabled and JSON selected, produces:

```text
HTTP 405
Content-Type: application/problem+json
Cache-Control: no-store
Allow: GET, POST
Vary: Accept

{"status":405,"title":"Method Not Allowed","type":"about:blank"}
```

The same successfully adapted descriptor with both ordinary renderers disabled produces:

```text
HTTP 405
Cache-Control: no-store
Allow: GET, POST
Content-Length: 0
```

No representation Content-Type, Content-Encoding, or response-body bytes are present in the ordinary status-only response.

The validated method list affects only the Allow header, independently of ordinary renderer availability.

An accepted non-standard `httpStatus = 430` in JSON-only mode produces:

```text
HTTP 430
Content-Type: application/problem+json
Cache-Control: no-store

{"status":430,"title":"HTTP Error","type":"about:blank"}
```

Single-renderer and status-only responses do not introduce an additional Accept Vary dimension.

A descriptor with `httpStatus = null` or an admitted non-error status hint is successfully adapted to ordinary status `500`. Its ordinary representation remains subject to renderer availability and selection.

Missing or invalid required `allowed_methods` metadata for HTTP `405`, or failure in the canonical handler, adapter, or renderer, produces the fixed emergency response independently of ordinary renderer availability:

```text
HTTP 500
Content-Type: application/problem+json
Cache-Control: no-store

{"status":500,"title":"Internal Server Error","type":"about:blank"}
```

The emergency response contains no Allow header, invokes neither ordinary renderer, introduces no additional Accept Vary dimension, and produces no error-render metric increment.

If response creation, stream creation, or required immutable response mutation fails, the original downstream `Throwable` is rethrown.

Successful downstream requests pass through without generated Problem Details output or an error-render metric increment.

## Enforcement rails

Verification MUST establish:

- exact `ProblemDetails` immutability, constructor status-only API, fixed `about:blank` type, fixed canonical status/title mapping, and rejection of arbitrary public titles or members;
- deterministic RFC9457 JSON rendering, exact `application/problem+json` content type, fixed map ordering, final LF, stable repeated bytes, and rejection of unsafe JSON values by the canonical encoder;
- deterministic HTML rendering, exact `text/html; charset=utf-8` content type, fixed document structure, canonical status and title, explicit UTF-8 escaping, LF line endings, no BOM, and exactly one final LF;
- accepted 4xx/5xx hints, non-standard 4xx/5xx titles, null and non-error adaptation to ordinary status `500`, and absence of descriptor messages, arbitrary extension values, or request data in every public representation;
- all four renderer enablement combinations, disabled-renderer exclusion, exact context preference precedence, single-renderer and status-only input bypass, bounded Accept fallback, actual representation candidates, absent-context HTTP `406` selection, and safe selection-input failure behavior;
- shared Foundation Accept evaluation, exact resource limits, media-type and media-parameter specificity, explicit exclusions, deterministic candidate ordering, and absence of duplicated Accept parsing;
- exact HTTP `405` allowed-method list admission, strict method vocabulary and string types, canonical ordering and uniqueness, deterministic `', '` header formatting, and rejection of malformed, missing, oversized, unsupported, or CR/LF-containing metadata;
- successful PSR-15 pass-through, exactly one canonical handler invocation per caught downstream Throwable, one public-model adaptation, one Allow validation, selected renderer invocation only, and status parity between the rendered body and constructed response;
- ordinary status-only behavior, including adapted status preservation, validated Allow materialization, empty body, removal of Content-Type and Content-Encoding, exact Content-Length `0`, no renderer invocation, and no error-render metric increment;
- exact `Cache-Control: no-store` for all generated error responses and application of Allow only to successfully adapted ordinary status `405` responses;
- shared Foundation Vary-header merging, preservation of existing dimensions, wildcard and malformed-value handling, deterministic ordering, and addition of Accept only for ordinary dual-renderer responses;
- fixed emergency JSON response bytes after handler, adapter, renderer, or required HTTP `405` metadata admission failure, independently of ordinary renderer availability;
- absence of stale Allow headers, partially adapted response bodies, recursive rendering, duplicate normalization, duplicate redaction, or duplicate reporting;
- original Throwable precedence if response construction, stream construction, response-interface validation, header mutation, or body replacement fails;
- strict canonical `problem_details` defaults, schema version `1`, required nested maps and boolean keys, admission of every renderer enablement combination, unknown-key rejection, and canonical config-root ownership;
- explicit target-local module selection, selected and unselected module isolation, five shared class-service declarations, required effective context and meter bindings, canonical handler and PSR factory services, exactly one priority-`1000` middleware tag with metadata `[]`, and source/compiled container definition parity;
- narrowly scoped read-only response-format context access, absence of context mutation, canonical UnitOfWork reset, and sequential request isolation through shared runtime services;
- exact `http.error_render_total` metric name, counter increment value, actual integer status and rendered outcome labels, independent enablement, successful ordinary response construction boundary, excluded non-rendering events, and meter failure isolation;
- preservation of canonical HTTP request completion, content negotiation observations, reporting eligibility, and mandatory descriptor redaction independently of ordinary renderer availability;
- absence of additional logging, tracing, observability backends, reset hooks, mutable registries, or forbidden concrete package imports.

The corresponding package unit, contract, and integration acceptance tests MUST use synthetic `ErrorDescriptor` and `Throwable` fixtures, deterministic PSR doubles, and independent failure scenarios. Security tests MUST include private-looking descriptor messages and extensions, raw request payload and exception data, repeated requests, JSON, HTML and status-only presentation, safe emergency output, and verification that no public `detail`, `instance`, or debug-disclosure mode is available in any environment.

Full outermost HTTP pipeline integration MUST be verified through the canonical HTTP runtime using the effective middleware composition and actual canonical error-boundary implementation.

Integration verification MUST establish all four renderer enablement combinations in source and compiled container modes, canonical HTTP `404`, `405`, and strict-rejection `406` error flow, deterministic Allow-header materialization, context-selected and Accept-selected representation behavior, canonical CORS and Vary finalization, security and identity headers, request completion observations, completed error-render observations, and repeated-request isolation through canonical UnitOfWork reset.

Standalone middleware tests and source/compiled DI tests do not replace end-to-end runtime verification.

## Non-goals

- An alternative `ErrorDescriptor` schema, exception-mapping registry, canonical error handler, error reporter, or redaction engine.
- Custom HTML templates, view engines, branding, custom problem-type URI catalogs, user-defined titles, or public `detail`, `instance`, diagnostic, and extension disclosure.
- Alternative JSON serializers, renderer interfaces or registries, arbitrary HTTP status/title overrides, localized error titles, arbitrary descriptor-to-header mapping, or configurable public disclosure policy.
- Another semantic HTTP negotiation policy, Accept parser, or Vary-header merging mechanism.
- An HTTP pipeline owner, middleware registry, route catalog, response factory implementation, response finalizer, or transport-server adapter.
- Concrete ContextStore access, context mutation, correlation-id generation, UnitOfWork lifecycle management, stateful caches, or reset hooks.
- Additional metrics beyond the canonical error-render counter, spans, logs, error-event streams, observability exporters, persistent telemetry, or recursive self-instrumentation.

## Cross-references

- [SSoT Index](./INDEX.md)
- [ErrorDescriptor SSoT](./error-descriptor.md) — canonical format-neutral descriptor fields and HTTP status-hint contract.
- [Errors Boundary SSoT](./errors-boundary.md) — canonical Throwable normalization, error mapping, reporting ownership, and runtime adapter law.
- [Observability and Errors SSoT](./observability-and-errors.md) — error observability and failure-isolation boundaries.
- [Observability SSoT](./observability.md) — canonical error-render counter, metric-specific labels, and emission boundary.
- [Context Keys SSoT](./context-keys.md) — HTTP response-format key ownership and authorized consumers.
- [Context Store SSoT](./context-store.md) — shared context accessor binding and read-only access restrictions.
- [Sensitive Data Redaction SSoT](./sensitive-data-redaction.md) — mandatory shared redaction and disclosure restrictions.
- [HTTP Middleware Catalog SSoT](./http-middleware-catalog.md) — existing system-pre slot, priority, selection policy, and middleware execution ownership.
- [HTTP Middleware Wiring SSoT](./http-middleware-wiring.md) — canonical content negotiation, context publication, CORS Vary dimensions, and final-response completion.
- [ADR-0040: Platform Problem Details HTTP adaptation](../adr/ADR-0040-platform-problem-details-http-adaptation.md)
- [ADR-0046: Content negotiation middleware](../adr/ADR-0046-content-negotiation-middleware.md)
- [Tag Registry](./tags.md) — reserved middleware tag identifier and owner.
- [Config Roots Registry](./config-roots.md) — reserved `problem_details` root.
- [Runtime Container Definitions SSoT](./runtime-container-definitions.md) — declarative service descriptions and source/compiled parity.
- [Modules and manifests SSoT](./modules-and-manifests.md) — module metadata and target-local ModulePlan selection.
- [Architecture Dependencies](../architecture/DEPENDENCIES.md) — allowed compile-time package dependency directions.
