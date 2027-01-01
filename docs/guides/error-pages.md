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

# HTTP error pages

Goal: configure ordinary JSON and HTML error rendering for an HTTP target, exercise representation selection, and preserve safe public responses independently of the application environment.

Scope: Consumer applications based on `coretsia/skeleton`. Configuration paths and commands in this guide are relative to the **Skeleton application root**, not the Coretsia monorepo root. The examples are intended for an isolated development application.

This is an operational guide. Normative error adaptation, renderer selection, response construction, and public disclosure policy belong to `docs/ssot/problem-details.md`; HTTP content negotiation and final-response completion belong to `docs/ssot/http-middleware-wiring.md`.

---

## 1) Prerequisites and activation

Install the applicable runtime packages and select the canonical error boundary for the intended HTTP target. Composer installation alone does not enable a runtime module.

- The intended `web` or `api` target needs `platform.http` and `platform.problem-details` in its effective `ModulePlan` for the examples in this guide.
- Problem Details requires `core.foundation` and `platform.errors` through the module dependency graph. Errors brings its required `platform.redaction` participation.
- The selected HTTP runtime must supply compatible PSR-7/17 response and stream factory bindings.
- The canonical outermost Problem Details error boundary is mandatory for HttpApp. It delegates normalization, mandatory descriptor redaction, and eligible reporting to the existing canonical error handler.

The shipped Micro preset selects HTTP, HttpApp, and Problem Details by default for Web and API through their target-local roots. Verify the effective modules for the intended HTTP target, including its target-local bootstrap overrides. Explicitly include the required runtime modules for that target when its effective preset does not select them. Reconcile physical Composer dependencies through the canonical DependencySync workflow when changing module selection.

Renderer configuration does not select a runtime module, install a transport, or remove the error-handling middleware. There is no need to register an additional renderer, error handler, or middleware instance.

The boundary handles Throwables raised downstream. A response returned normally, including an application-owned response with an error status or a fixed terminal response, passes through unchanged by Problem Details. HTTP completion still applies its own finalization policy.

---

## 2) Configure ordinary error rendering

The package defaults are:

- `problem_details.renderers.enabled.json`: `true`.
- `problem_details.renderers.enabled.html`: `true`.
- `problem_details.metrics.enabled`: `false`.

Both ordinary renderers are enabled by default. To configure an independent error presentation policy for the Web target, use an application-owned target-local override:

File: `apps/web/config/problem_details.php`

```php
<?php

declare(strict_types=1);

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

The file returns the `problem_details` configuration subtree only. Do not wrap it in a second `problem_details` key. Use `apps/api/config/problem_details.php` for an independent API-target policy. Merge the settings into existing application-owned configuration and do not edit package defaults.

The effective merged configuration requires the `renderers`, `renderers.enabled`, and `metrics` maps and all three declared boolean values. Unknown keys, invalid map shapes, missing required keys, and non-boolean values such as `'false'` or `0` are rejected.

### 2.1 Enable both ordinary renderers

Use `'json' => true` and `'html' => true` in the `enabled` map shown above.

This is the default policy. The canonical response-format context preference takes precedence over bounded Accept evaluation. JSON is the safe fallback when no available representation can be selected through those inputs.

### 2.2 Enable JSON only

Use `'json' => true` and `'html' => false`.

Every successfully adapted ordinary error uses the JSON renderer with `Content-Type: application/problem+json`. A preference for HTML cannot enable the disabled renderer.

### 2.3 Enable HTML only

Use `'json' => false` and `'html' => true`.

Every successfully adapted ordinary error uses the fixed HTML error page with `Content-Type: text/html; charset=utf-8`. A preference for JSON cannot enable the disabled ordinary JSON renderer.

Neither single-renderer mode reads the response-format context preference or Accept header for Problem Details selection.

### 2.4 Disable ordinary public-body rendering

Use `'json' => false` and `'html' => false`.

A successfully adapted ordinary error retains its HTTP status but has no rendered public body:

- The body is an empty stream.
- `Content-Type` and `Content-Encoding` are absent.
- `Content-Length` is exactly `0`.
- `Cache-Control` is `no-store`.
- An applicable validated `Allow` header is retained for an ordinary HTTP `405` response.

Neither renderer is invoked, and representation selection reads neither context nor Accept. This is an ordinary error response without public-body rendering, not an emergency fallback.

All four combinations preserve canonical error normalization, redaction, reporting eligibility, status adaptation, and Allow-header validation. The renderer flags cannot disable the fixed emergency JSON response described in section 6.

---

## 3) Understand renderer selection and content negotiation

The HTTP negotiation middleware and the Problem Details selector have separate responsibilities.

HTTP-owned negotiation, when enabled, resolves a preferred format from a valid supported query selection, Accept evaluation, or its configured default. It publishes the canonical `json` or `html` value under `ContextKeys::HTTP_RESPONSE_FORMAT` (`http_response_format`). The preference is not an actual response representation or a guarantee of a particular Content-Type.

Problem Details owns the representation of a successfully adapted ordinary error. Availability of its ordinary renderers takes precedence over the preferred format.

### 3.1 Canonical context preference

When both ordinary renderers are enabled:

1. The exact canonical context value `json` or `html` selects the corresponding renderer without another Accept read.
2. An unexpected non-null context value selects JSON without normalization or another Accept evaluation.
3. If the preference is absent and the adapted status is `406`, JSON is selected without evaluating Accept.
4. Otherwise, when the preference is absent, the selector evaluates the original request's Accept field values through the shared bounded Foundation mechanism.

Context-access and Accept-access or evaluation failures select JSON safely without replacing the adapted status.

The HTTP content negotiation middleware is the sole semantic writer of the context preference. Problem Details reads it through the canonical shared context accessor only. It does not reparse a query parameter, publish another preference, or retain a selected format between requests. The canonical UnitOfWork completion resets the context.

### 3.2 Bounded Accept fallback

The actual ordinary error representation candidates are:

- JSON: `application/problem+json`, without media parameters.
- HTML: `text/html; charset=utf-8`.

The shared Foundation Accept evaluation observes media-type and matching parameter specificity, quality values, explicit exclusions, and wildcards. Equally preferred positive qualities select JSON. The fixed bounds are 128 header field values, 8192 logical header bytes including inter-field comma separators, and 128 comma-separated segments including empty segments.

For example, when both renderers are enabled and there is no context preference or adapted `406` status:

- `Accept: text/html` selects HTML.
- `Accept: application/problem+json` selects JSON.
- `Accept: application/problem+json;q=0.8, text/html;q=0.9` selects HTML.
- `Accept: */*` selects JSON.

A missing, malformed, unsupported, oversized, or entirely excluded Accept collection falls back to JSON. Problem Details does not initiate strict Accept rejection.

HTTP negotiation evaluates its own `application/json` and `text/html; charset=utf-8` candidates in configured supported-format order. Problem Details fallback does not treat `application/json` as an alias for `application/problem+json` or introduce structured-syntax suffix matching. Consequently, an earlier HTTP negotiation decision may differ from the decision that a direct Problem Details Accept evaluation would produce.

### 3.3 HTTP 406 and renderer availability

When HTTP negotiation rejects a present Accept collection in strict mode, the canonical error status is `406` and no negotiation preference is published by that decision.

With no canonical context preference, an ordinary `406` response selects JSON when both renderers are enabled. The absent-context rule also applies when the `406` originates from another downstream error. A canonical context preference for HTML remains eligible for an application-generated `406` when both renderers are enabled.

JSON-only mode renders JSON, HTML-only mode renders HTML, and status-only mode has no rendered body. None of these selections changes the adapted `406` to another status or initiates another strict negotiation attempt.

For the HTTP-owned strict rejection and preferred-format settings, consult `docs/ssot/http-middleware-wiring.md`.

---

## 4) Prepare and start the selected target

With the consumer dependencies installed and the Web target belonging to effective project membership, prepare the runtime artifacts required by its effective `ModulePlan`.

When the Web target enables `platform.routing`, use the admitted Skeleton preparation workflow:

```bash
php coretsia workflow:run prepare-web
```

The workflow must appear in `php coretsia workflow:list`. If Routing is enabled but the workflow is unavailable, resolve the command and target admission prerequisites before continuing. Do not skip required Routing artifact preparation.

When the Web target does not enable `platform.routing`, prepare and verify the Kernel generation directly:

```bash
php coretsia config:compile --target=web
php coretsia cache:verify --target=web
```

After successful artifact preparation, start the Web runtime:

```bash
composer serve -- --target=web
```

For an equivalent API target in effective project membership, use `prepare-api` when Routing is enabled, or `config:compile --target=api` and `cache:verify --target=api` when Routing is not enabled. Start the API runtime with `composer serve -- --target=api`. Run one server at a time when using the default listener. Changing renderer or metric configuration requires preparation of the applicable runtime artifacts and runtime restart; it does not mutate a booted service or compiled artifact.

The examples below assume an isolated Web runtime listening at `http://127.0.0.1:8080`, the canonical error boundary selected, and no earlier middleware short-circuit. Use the actual private listener in your development environment.

The canonical `GET /error` system endpoint deliberately raises an error that adapts to HTTP `500`. It does not require an application route declaration. Use it only to exercise the existing error boundary; a successfully adapted intentional error is an ordinary error, not an emergency fallback solely because its status is `500`.

---

## 5) Exercise ordinary error responses

### 5.1 JSON and HTML with both renderers enabled

Use the configuration in section 2. HTTP content negotiation is disabled by default. For these first examples, ensure the effective `http.negotiation.enabled` is `false` so that Problem Details evaluates Accept without an earlier context preference.

Request JSON:

```bash
curl -i -H 'Accept: application/problem+json' http://127.0.0.1:8080/error
```

Expected HTTP status and relevant headers:

```http
HTTP/1.1 500 Internal Server Error
Content-Type: application/problem+json
Cache-Control: no-store
Vary: Accept
```

Exact JSON body followed by one LF:

```json
{"status":500,"title":"Internal Server Error","type":"about:blank"}
```

Request HTML:

```bash
curl -i -H 'Accept: text/html' http://127.0.0.1:8080/error
```

Expected HTTP status and relevant headers:

```http
HTTP/1.1 500 Internal Server Error
Content-Type: text/html; charset=utf-8
Cache-Control: no-store
Vary: Accept
```

Exact HTML body followed by one LF:

```html
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Error 500 - Internal Server Error</title>
</head>
<body>
    <main>
        <h1>500 Internal Server Error</h1>
    </main>
</body>
</html>
```

Both representations use the same immutable public model. JSON contains only the canonical `status`, `title`, and `type` members. HTML contains only the canonical status and title as escaped dynamic text in a fixed minimal document. The generated HTML uses UTF-8, LF line endings, no BOM, and exactly one final LF.

The status and title remain canonical for other adapted errors; application route misses and method mismatches handled by HttpApp produce ordinary `404` and `405` responses through the same boundary.

The headers shown here are the relevant representation and cache-policy headers, not the complete finalized HTTP response. Valid existing Vary dimensions are preserved and merged through the shared Foundation mechanism. An existing wildcard or malformed Vary input produces `Vary: *`. HTTP retains ownership of CORS-required dimensions, security headers, response identity, and final-response completion.

### 5.2 Select a preferred format through HTTP negotiation

To exercise context precedence, enable HTTP negotiation for the same target.

File: `apps/web/config/http.php`

```php
<?php

declare(strict_types=1);

return [
    'factory' => 'nyholm',
    'request' => [
        'form' => [
            'enabled' => true,
        ],
    ],
    'negotiation' => [
        'enabled' => true,
        'supported' => ['json', 'html'],
        'default' => 'json',
        'allow_query_param' => true,
        'query_param_name' => '_format',
        'strict_accept' => false,
    ],
];
```

The file returns the `http` subtree only. The example retains the shipped Web factory selection and form-parser activation. Merge only the intended negotiation settings into existing target-local configuration. Prepare and restart the target as in section 4.

With both ordinary error renderers enabled:

```bash
curl -i -H 'Accept: application/json' 'http://127.0.0.1:8080/error?_format=html'
curl -i -H 'Accept: text/html' 'http://127.0.0.1:8080/error?_format=json'
```

The first request selects the preferred format `html` through HTTP negotiation and produces the HTML error page. The second selects `json` and produces the JSON Problem Details body with Content-Type `application/problem+json`, not `application/json`.

In each case, Problem Details consumes the published context preference without reparsing the query or evaluating Accept again. The adapted HTTP status remains `500`.

### 5.3 Verify single-renderer and status-only responses

Keep the HTTP negotiation configuration from section 5.2. Apply each of the ordinary renderer configurations in sections 2.2, 2.3, and 2.4 separately, preparing and restarting the runtime after each change.

Use these requests:

```bash
curl -i -H 'Accept: text/html' 'http://127.0.0.1:8080/error?_format=html'
curl -i -H 'Accept: application/json' 'http://127.0.0.1:8080/error?_format=json'
```

In JSON-only mode, both requests produce the ordinary JSON error response. In HTML-only mode, both produce the ordinary HTML error page. With both renderers disabled, both retain status `500` and have the following relevant response headers and an empty body:

```http
HTTP/1.1 500 Internal Server Error
Cache-Control: no-store
Content-Length: 0
```

There is no representation Content-Type or Content-Encoding in the status-only response.

Problem Details adds the Accept Vary dimension only to ordinary responses when both renderers are enabled. Single-renderer and status-only responses do not add this dimension on behalf of Problem Details; they do not remove Vary values owned by another policy.

### 5.4 Exercise strict Accept rejection

With the negotiation configuration from section 5.2, set `http.negotiation.strict_accept` to `true` and prepare and restart the runtime.

Send a request without a query format:

```bash
curl -i -H 'Accept: image/png' http://127.0.0.1:8080/error
```

HTTP negotiation rejects the unsupported preference before the intentional error endpoint executes. The canonical response status is `406`, not `500`. With both ordinary renderers enabled or with JSON only, the ordinary response body is exactly:

```json
{"status":406,"title":"Not Acceptable","type":"about:blank"}
```

The JSON body ends in one LF. With HTML only, the fixed HTML page contains `Error 406 - Not Acceptable` in its title and `406 Not Acceptable` in its heading. With both renderers disabled, the ordinary response retains status `406` and has an empty body.

The original strict-rejection decision remains unchanged regardless of presentation.

---

## 6) Fixed emergency JSON response

A failure in canonical normalization, public-model adaptation, required Allow-header validation, or ordinary rendering retains the fixed emergency HTTP `500` response.

Its Content-Type is `application/problem+json`, with `Cache-Control: no-store` and no Allow header. The body is exactly the following JSON followed by one LF:

```json
{"status":500,"title":"Internal Server Error","type":"about:blank"}
```

The emergency body is fixed rather than produced by either renderer. It remains available even in HTML-only or status-only mode. It does not initiate another normalization, redaction, reporting, or rendering pass, and it does not add an Accept Vary dimension on behalf of Problem Details.

An ordinary normalized `500` may have the same JSON bytes, an HTML body, or no public body. Status `500` alone does not identify an emergency fallback.

If response or stream creation, required header mutation, or body replacement fails, the original downstream Throwable is preserved rather than returning a partially constructed error response. Failures outside the runtime error boundary follow their respective runtime or host failure policies.

---

## 7) Security and observability

### 7.1 Fixed public disclosure policy

The built-in HTML error-page template is fixed and is available for ordinary rendering in every application environment when HTML is enabled. Application configuration cannot replace it, supply a template path or renderer class, customize titles, or introduce arbitrary markup. It renders no scripts, external resources, or diagnostic payloads.

Neither JSON nor HTML permits public diagnostics in any environment, including `local` and `dev`, regardless of the application debug setting. Descriptor messages, codes, severity, extensions, exception messages, stack traces, request data, identifiers, credentials, and other private values are not public error content. Public `detail` and `instance` members are not supported.

Canonical descriptor redaction and eligible reporting remain independent of public presentation. Redacted internal data is not authorization to disclose it in an error page. Use the canonical internal reporting boundary to diagnose failures rather than exposing diagnostic information through the public renderer.

Keep `Cache-Control: no-store` on generated error responses. Preserve the applicable validated `Allow` header for ordinary `405` responses; it is not an arbitrary extension-disclosure mechanism.

### 7.2 Optional error-render metrics

To enable the owner-specific render counter, set the following value in the existing target-local `problem_details.php` override:

```php
'metrics' => [
    'enabled' => true,
],
```

Retain the intended renderer flags, then prepare and restart the runtime. The default is `false`.

When enabled, `platform/problem-details` attempts exactly one increment of the `http.error_render_total` counter by `1` after successfully constructing an ordinary JSON or HTML error response, including its body and required headers.

Its labels are:

- `status`: the actual constructed ordinary error response status, an integer in `400..599`.
- `outcome`: `json` or `html`, representing the actual successfully rendered body.

The counter records actual rendering rather than the raw HTTP context preference. For example, an HTML-only ordinary `500` response constructed after a JSON preference uses `status = 500` and `outcome = html`.

No increment occurs for disabled render metrics, ordinary status-only responses, successful downstream pass-through, fixed emergency responses, or failed response construction within the Problem Details boundary. There is no status-only or emergency outcome. The effective canonical meter may be a Foundation noop; an enabled flag alone does not configure a metrics backend. Meter failures do not invalidate the constructed response.

The counter describes completed error-response construction, not successful HTTP finalization or request completion. Subsequent HTTP finalization or UnitOfWork completion failures do not invalidate or repeat the completed render observation.

Canonical HTTP request completion metrics, spans, access logs, and negotiation observations retain their respective ownership and semantics, including for status-only errors. Renderer and render-metric enablement do not control error normalization, reporting eligibility, or request-level observability.

---

## 8) Common failures and fixes

### 8.1 A browser receives JSON instead of HTML

Check the effective renderer flags and whether HTTP negotiation has already published a canonical JSON preference. With both renderers enabled, an exact canonical context preference takes precedence over Accept.

An unexpected non-null context value, a context-access failure, or an adapted `406` without a canonical context preference selects JSON without Accept evaluation. When the context preference is absent and the adapted status is not `406`, check the actual representation candidates, qualities, resource limits, and Accept fallback behavior.

To require HTML for ordinary errors independently of the preferred format, enable HTML only.

### 8.2 A client receives JSON although ordinary JSON is disabled

Check whether the response comes from the selected canonical error boundary and whether ordinary adaptation and rendering completed. The fixed emergency JSON `500` response is independent of renderer enablement. An explicit downstream or terminal response also does not become a Problem Details response simply because of its status.

### 8.3 Configuration is rejected or has no effect

Verify that the intended target includes `platform.problem-details`, that its dependencies and factory bindings are available, and that the application-owned file returns only the declared subtree. Use actual booleans and the strict supported map shape. Prepare the correct target and restart it with the effective configuration. Do not modify generated artifacts or package validation by hand.

---

## 9) Related documentation

- `docs/ssot/problem-details.md` — canonical error adaptation, public representations, renderer selection, response construction, and disclosure policy.
- `docs/ssot/errors-boundary.md` — canonical Throwable normalization, redaction, reporting, and failure precedence.
- `docs/ssot/http-middleware-wiring.md` — HTTP content negotiation, strict rejection, and final-response completion.
- `docs/ssot/http-system-endpoints.md` — intentional error endpoint and fixed terminal responses.
- `docs/ssot/http-app-dispatch.md` — application 404/405 errors and canonical error-boundary participation.
- `docs/ssot/context-keys.md` — canonical response-format preference and authorized consumers.
- `docs/ssot/context-store.md` — shared context access and UnitOfWork reset.
- `docs/ssot/observability.md` — owner-specific render metric and independent HTTP observations.
- `docs/ssot/modules-and-manifests.md` — target-local runtime module selection.
- `docs/ssot/config-merge-order.md` — effective configuration merge.
- `docs/adr/ADR-0040-platform-problem-details-http-adaptation.md` — Problem Details architectural decision.
- `docs/adr/ADR-0046-content-negotiation-middleware.md` — HTTP negotiation architectural decision.
