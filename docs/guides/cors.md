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

# CORS middleware

Goal: configure deterministic cross-origin admission for an HTTP target, exercise preflight and non-preflight requests, and preserve cache-correct CORS headers on canonical HTTP responses.

Scope: Consumer applications based on `coretsia/skeleton`. Configuration paths and commands in this guide are relative to the **Skeleton application root**, not the Coretsia monorepo root. All origins and request data in the examples are synthetic and are intended for an isolated development application.

This is an operational guide. Normative admission, configuration, invocation-local state, and response-finalization contracts belong to `docs/ssot/http-middleware-wiring.md`; middleware placement belongs to `docs/ssot/http-middleware-catalog.md`. The architectural decision is recorded in `docs/adr/ADR-0044-cors-middleware.md`.

---

## 1) Prerequisites and activation

CORS is owned by `platform/http`. The selected target must already have `platform.http` in its effective `ModulePlan`, a compatible runtime driver, and working PSR-7/17 factory bindings. CORS configuration does not install packages, select runtime modules, or choose a transport.

CORS is disabled by default. Neither shipped Skeleton target enables it. When disabled, the middleware performs no CORS admission, even if manually appended, and finalization does not remove or apply CORS headers or change Vary on behalf of the CORS policy.

The canonical Errors and compatible outermost Problem Details boundary provide HTTP error normalization and rendering when selected. This composition is mandatory for HttpApp; CORS itself does not require the optional error-rendering packages. Use a target with the canonical error boundary selected for the HTTP error-response examples below.

`CorsMiddleware` participates in `http.middleware.system_pre` at priority `850` with metadata `['toggle' => 'http.cors.enabled']`. Set the configuration flag rather than registering a second middleware instance or adding another pipeline.

---

## 2) Configure the CORS policy

The package defaults are:

- `http.cors.enabled`: `false`.
- `http.cors.allowed_origins`: `[]`.
- `http.cors.allowed_methods`: `['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']`.
- `http.cors.allowed_headers`: `[]`.
- `http.cors.exposed_headers`: `['X-Correlation-Id', 'X-Request-Id']`.
- `http.cors.allow_credentials`: `false`.
- `http.cors.max_age`: `600`.

Use an application-owned configuration override. For the shipped Web target, retain the factory selection and form-parser activation:

File: `apps/web/config/http.php`

```php
<?php

declare(strict_types=1);

return [
    'factory' => 'nyholm',
    'cors' => [
        'enabled' => true,
        'allowed_origins' => [
            'https://client.example',
            'http://client.example:8081',
        ],
        'allowed_methods' => ['GET', 'POST', 'OPTIONS'],
        'allowed_headers' => ['Content-Type', 'Authorization'],
        'exposed_headers' => ['X-Correlation-Id', 'X-Request-Id'],
        'allow_credentials' => false,
        'max_age' => 600,
    ],
    'request' => [
        'form' => [
            'enabled' => true,
        ],
    ],
];
```

The file returns the `http` subtree only. Merge the CORS settings into existing target-local configuration, preserving unrelated application-owned overrides. Use `apps/api/config/http.php` for an API-target policy; retain that target's own factory selection and parser settings. Do not edit package defaults.

The effective configuration is resolved through the canonical config merge. Plain list overrides replace the lower-priority lists; they do not implicitly append entries. Verify the complete effective allowlists for the intended target.

### 2.1 Exact origin allowlist

An origin consists of its scheme and authority, not a URL path. Explicit allowed origins are compared byte-for-byte with the validated request Origin.

- Use exact lowercase `http://` or `https://` and a canonical ASCII authority (lowercase hostname, canonical IPv4 or bracketed canonical IPv6).
- Include a canonical port only when it differs from the scheme's default. For example, use `https://client.example`, not `https://client.example:443`; use `http://client.example`, not `http://client.example:80`.
- `http://client.example:8081` and `https://client.example` are different origins.
- Do not include userinfo, paths (including a trailing slash), query strings, fragments, whitespace, or control bytes.
- Wildcard subdomains and regular expressions are not supported. No DNS resolution, IDNA conversion, or URL decoding is performed.

Authority syntax reuses `TrustedHostPolicy`. The Origin allowlist is independent of the trusted-host policy that admits the destination host. An empty origin allowlist denies every Origin-bearing request when CORS is enabled. Requests without Origin are not blocked by CORS.

The serialized opaque origin `null` can be admitted only by explicitly including the string `'null'` in `allowed_origins`, not the PHP value `null`. Different opaque origins can serialize to the same value, including sandboxed documents. An explicit `'null'` entry therefore does not identify a unique trusted site. Avoid admitting it unless the application explicitly requires that behavior and its independent security policies account for the risk.

### 2.2 Wildcard and credentials

For a deliberately public cross-origin policy, the following is a fragment of the `cors` configuration map:

```php
'allowed_origins' => ['*'],
'allow_credentials' => false,
```

`*` must be the sole configured origin. It admits only syntactically valid serialized HTTP(S) origins, not the opaque origin `null`. It produces `Access-Control-Allow-Origin: *` instead of reflecting the request origin. Wildcard request Origin values are not valid origins.

Credentialed cross-origin response access requires an explicit origin allowlist, for example:

```php
'allowed_origins' => ['https://client.example'],
'allow_credentials' => true,
```

This policy returns the exact admitted origin and `Access-Control-Allow-Credentials: true`. Combining wildcard origin admission with `allow_credentials = true` is rejected. Credential handling and identity verification remain application and browser responsibilities; this flag does not authenticate requests or control whether an incoming request contains credentials.

### 2.3 Methods and requested header names

The supported method vocabulary is exactly `GET`, `HEAD`, `POST`, `PUT`, `PATCH`, `DELETE`, and `OPTIONS`. Select the necessary subset using exact uppercase values without duplicates.

`allowed_headers` controls names requested through Access-Control-Request-Headers during preflight, not actual request-header values. Every requested preflight header name must be explicitly admitted, including a name that might be Fetch-safelisted. An empty allowlist admits no requested header names; a preflight without requested headers can still be admitted.

The example explicitly admits `Content-Type` and `Authorization`. Allowing the latter as a CORS request-header name does not authenticate a request, validate an authorization value, or grant permissions.

Configured header names must be valid ASCII HTTP field-name tokens. The policy normalizes them to lowercase and sorts them deterministically. Case-insensitive duplicates and the wildcard name `*` are rejected. Valid requested names are normalized, deduplicated, and sorted; unknown names, malformed lists, and resource-limit violations block admission.

Non-preflight admission checks the actual original request method, not the entire actual header collection against `allowed_headers`.

HTTP method override is disabled by default. When enabled through `http.method_override.enabled`, it runs after CORS admission and request-body size admission, before body parsing and application matching. CORS still admits the original transport method; for an admitted Origin-bearing request, the normalized override target must also belong to `http.cors.allowed_methods`.

For example, to allow a cross-origin `POST` to reach a `PATCH` route using the default `X-Http-Method-Override` header, merge `PATCH` into the effective method allowlist and `X-Http-Method-Override` into the requested-header allowlist. For the example above, use `['GET', 'POST', 'PATCH', 'OPTIONS']` and `['Content-Type', 'Authorization', 'X-Http-Method-Override']`, respectively. Enable method override for the intended target and prepare it again. A browser preflight still requests the actual transport method (`POST`) and the relevant header names; an admitted preflight does not execute method override or authorize the target action.

A disallowed override target fails through `InvalidMethodOverrideException` with the canonical HTTP hint `400`, rather than a second CORS admission decision. A selected compatible Problem Details boundary can render the error while the finalizer retains the completed allowed CORS headers. Use the exact method override policy in `docs/ssot/http-middleware-wiring.md` for source selection and target validation.

### 2.4 Exposed response header names

`exposed_headers` controls the admitted non-preflight Access-Control-Expose-Headers value. It does not cause the named response headers to be generated. The default list names the canonical correlation and request-id response headers; request-id finalization itself is disabled by default.

If the application changes `http.correlation.header_name` or `http.request_id.header_name`, configure `http.cors.exposed_headers` to contain the effective names that the browser needs to read. For example, these are entries of the application-owned `http` subtree:

```php
'correlation' => [
    'enabled' => true,
    'header_name' => 'X-Example-Correlation-Id',
],
'request_id' => [
    'enabled' => true,
    'header_name' => 'X-Example-Request-Id',
],
'cors' => [
    'exposed_headers' => ['X-Example-Correlation-Id', 'X-Example-Request-Id'],
],
```

Merge these entries into the effective policy example in section 2, retaining its other CORS settings. The identity policies retain independent enablement and trusted-ingress requirements. Do not enable upstream request-id acceptance solely for CORS.

Exposed names are normalized and sorted like allowed header names. `set-cookie`, `set-cookie2`, and `*` are forbidden. An empty exposed list omits Access-Control-Expose-Headers. Preflight responses do not include that header.

### 2.5 Validation and resource limits

The canonical `ConfigValidator` validates the complete effective configuration structure, required keys, types, list shapes, supported methods, maximum-age bounds, and rejection of unknown keys. The package-internal immutable `CorsPolicy` validates HTTP-specific semantics during construction, including when disabled. Invalid semantic configuration prevents successful HTTP runtime resolution before request execution.

The exact limits are:

- At most 64 configured origins, seven methods, 64 allowed header names, and 64 exposed header names.
- At most 261 bytes per serialized origin and 128 bytes per configured header name.
- At most 8192 aggregate bytes and 64 requested preflight header entries before deduplication.
- `max_age` is an integer in the inclusive range `0..86400`, in seconds.

Configured collections must be lists of strings without silent trimming, coercion, duplicate elimination, or invalid-entry omission. Semantic policy failures use `InvalidArgumentException` with fixed reasons:

```text
http-cors-allowed-origins-invalid
http-cors-allowed-methods-invalid
http-cors-allowed-headers-invalid
http-cors-exposed-headers-invalid
http-cors-credentials-invalid
http-cors-max-age-invalid
```

Structural validation can reject an invalid configuration before policy construction; those failures follow the canonical config validation contract, not the semantic reason list above.

---

## 3) Prepare and start the selected target

Follow the existing consumer installation and preparation requirements in the Coretsia Skeleton README (`packages/applications/skeleton/README.md` in the monorepo). For the shipped Web target, after editing the configuration, prepare and start the target:

```bash
php coretsia workflow:run prepare-web
composer serve -- --target=web
```

For the equivalent API target, use `prepare-api` and `composer serve -- --target=api`. Run one server at a time when using the default listener. Changes to the effective configuration require the applicable preparation workflow and runtime restart; they do not mutate an already booted policy or its compiled artifact.

The examples below assume the isolated Web runtime is listening at `http://127.0.0.1:8080`, with the configuration in section 2, a selected compatible error boundary, and no earlier middleware short-circuit. Use the actual private listener and an admitted destination host and scheme in your development environment.

---

## 4) Exercise CORS admission

### 4.1 Allowed preflight

Send a synthetic preflight requesting POST and the two configured header names:

```bash
curl --disable --include --request OPTIONS \
    --header 'Origin: https://client.example' \
    --header 'Access-Control-Request-Method: POST' \
    --header 'Access-Control-Request-Headers: Content-Type, Authorization' \
    'http://127.0.0.1:8080/_alive'
```

The preflight does not require an application route accepting POST at that path. It is admitted before application matching and does not establish that the subsequent application request will succeed.

Expected status: HTTP `204`, with an empty body. The relevant CORS response headers are:

```text
Access-Control-Allow-Origin: https://client.example
Access-Control-Allow-Methods: POST
Access-Control-Allow-Headers: authorization, content-type
Access-Control-Max-Age: 600
Vary: Origin, Access-Control-Request-Method, Access-Control-Request-Headers
```

This example assumes no existing Vary dimensions. Other independently enabled response-header policies may add their own headers. Header-name casing and serialized wire-header order are not guaranteed by the deterministic PSR-7 mutation contract.

The response contains the admitted requested method, not the entire configured method list. Access-Control-Allow-Headers is omitted when no header names were requested. Access-Control-Allow-Credentials is omitted because credentials are disabled in the example.

The middleware constructs a bodyless response through the selected PSR-17 factories and records the allowed decision only after successful construction. No downstream request-body size admission, JSON parser, form parser, routing, or action execution occurs. Applicable outer response decorators retain their ordinary response-unwind behavior.

### 4.2 Non-preflight and ordinary OPTIONS

Send an admitted GET request to the shipped liveness endpoint:

```bash
curl --disable --include \
    --header 'Origin: https://client.example' \
    'http://127.0.0.1:8080/_alive'
```

If the request reaches the liveness handler, the status is `200` and the body is `ALIVE`. The relevant CORS response headers, assuming no existing Vary, are:

```text
Access-Control-Allow-Origin: https://client.example
Access-Control-Expose-Headers: x-correlation-id, x-request-id
Vary: Origin
```

CORS grants access to the eligible response, not a successful application result. Non-preflight requests continue through the normal downstream admission and dispatch path.

A preflight requires the original method `OPTIONS`, Origin, and Access-Control-Request-Method. Send an ordinary OPTIONS request without the requested-method header:

```bash
curl --disable --include --request OPTIONS \
    --header 'Origin: https://client.example' \
    'http://127.0.0.1:8080/_alive'
```

With OPTIONS allowed, this request is admitted as non-preflight. Its final status belongs to the downstream handler or selected error boundary; CORS does not construct a preflight `204` for it. If OPTIONS is not allowed, ordinary Origin-bearing OPTIONS is blocked. Preflight admission instead checks the requested method against the allowlist.

The internal operation name `simple` denotes any non-preflight CORS request. It does not assert browser Fetch-safelisted request classification. Requests without Origin continue without a completed CORS decision or a CORS grant, although enabled finalization still merges the required Vary dimensions.

### 4.3 Blocked admission

Use an unlisted synthetic origin:

```bash
curl --disable --include \
    --header 'Origin: https://other.example' \
    'http://127.0.0.1:8080/_alive'
```

A disallowed or malformed origin, disallowed actual or requested method, or disallowed requested preflight header name blocks admission before downstream execution. Multiple or comma-separated Origin values are not accepted.

The middleware throws `CorsBlockedException::blocked()`. The existing HTTP-owned `HttpExceptionMapper` maps it to `CORETSIA_HTTP_CORS_BLOCKED`, fixed reason `http-cors-blocked`, and HTTP hint `403`. With the selected canonical Problem Details boundary and successful finalization, the response has HTTP `403` and no owned Access-Control grant headers. Without a compatible selected boundary the original exception propagates through the fatal HTTP completion path; the middleware does not render a local error response.

Unexpected policy or infrastructure failures are not blocked-policy decisions. A failed preflight construction uses `http-cors-preflight-response-invalid` and does not establish a grant.

---

## 5) Submit cross-origin URL-encoded forms

CORS admission and URL-encoded form parsing are independent policies. `http.cors.enabled` controls CORS; `http.request.form.enabled` controls the form parser. The HTTP package defaults the form parser to disabled. The shipped Web target enables it independently; the shipped API target retains the disabled package default.

For another target that needs form parsing, merge the following into its existing `http` subtree without removing its factory or CORS settings:

```php
'request' => [
    'form' => [
        'enabled' => true,
    ],
],
```

`RequestBodySizeLimitMiddleware` performs shared body admission, followed by the independently enabled JSON and URL-encoded form parsers. `FormBodyParserMiddleware` accepts `application/x-www-form-urlencoded` with no parameters or exactly one supported UTF-8 charset parameter. The package defaults are `http.request.max_body_bytes = 1048576`, `http.request.form.max_fields = 1024`, and `http.request.form.max_depth = 16`.

Assume an application-owned action has been admitted for `POST /profile`. This is a synthetic example route, not a shipped Skeleton route. Send an admitted cross-origin form request:

```bash
curl --disable --include --request POST \
    --header 'Origin: https://client.example' \
    --header 'Content-Type: application/x-www-form-urlencoded' \
    --data 'user[name]=Example&tags[]=php&tags[]=http' \
    'http://127.0.0.1:8080/profile'
```

The accepted form representation is available through PSR-7 `getParsedBody()`:

```php
[
    'user' => [
        'name' => 'Example',
    ],
    'tags' => ['php', 'http'],
]
```

Values remain strings. The raw body remains available through the PSR-7 request stream. The action owns validation, authorization, and its response; the CORS policy does not establish an action result. Curl exercises server-side HTTP behavior, not browser preflight scheduling or browser enforcement. A browser can send a URL-encoded request without preflight when its Fetch requirements are satisfied. When it does send preflight, every requested header name must still be admitted explicitly, and neither body parser executes during that preflight.

Duplicate scalar fields, ambiguous paths, malformed percent escapes, invalid UTF-8, and form-specific limit violations use `BadFormException` and the canonical `CORETSIA_HTTP_BAD_FORM` HTTP `400` mapping. Oversized bodies use the existing `BodyTooLargeException` HTTP `413` mapping. Generic Content-Type envelope failures already rejected by the enabled JSON parser retain its `BadJsonException` classification.

For example, send a duplicate scalar field after successful non-preflight CORS admission:

```bash
curl --disable --include --request POST \
    --header 'Origin: https://client.example' \
    --header 'Content-Type: application/x-www-form-urlencoded' \
    --data 'name=Example&name=Other' \
    'http://127.0.0.1:8080/profile'
```

With form parsing enabled, the canonical error boundary selected, and successful finalization, the response has HTTP `400` and retains the admitted non-preflight Access-Control-Allow-Origin, applicable exposed headers, and merged Vary. No partial parsed body reaches the action. The same grant eligibility applies to a canonical `413` or other downstream error response after completed non-preflight admission.

Multipart parsing and uploaded-file normalization are not implemented by this parser. Do not enable native PHP POST parsing to obtain form or multipart support. The canonical request-body admission, bounded stream preservation, and parser contracts are defined in `docs/ssot/http-middleware-wiring.md`; see also the HTTP package README (`packages/platform/http/README.md`, section `#request-body-admission-and-parsing`) and the Skeleton README (`packages/applications/skeleton/README.md`, section `#request-body-parsing`) in the monorepo.

---

## 6) Response finalization and cache correctness

### 6.1 Admission and final response are separate

Maintenance, trusted-proxy, request-context, trusted-host, and HTTPS redirect processing precede CORS. A maintenance `503`, trusted-host rejection, HTTPS redirect, or earlier decorator response may return or fail before CORS admission executes. With CORS enabled, these paths leave admission undecided and grant no owned CORS response headers, even if the original Origin would satisfy the allowlist. An earlier `204` does not establish successful preflight admission.

`HttpKernel` owns a fresh invocation-local `CorsRequestState`. `CorsMiddleware` records the completed decision and removes the internal handoff attribute before downstream processing. The existing `HttpResponseFinalizer` consumes that same state after the entire pipeline, including the selected outermost error boundary. It does not re-evaluate the original request or infer admission from the status.

When enabled, the finalizer removes existing owned Access-Control response headers case-insensitively and applies only the admitted header map. Blocked and undecided states grant none. Completed allowed non-preflight decisions remain applicable to returned canonical error responses; allowed preflight decisions grant headers only when the returned response retains status `204`. Disabled CORS performs no such removal, application, or Vary mutation.

Finalization applies correlation, request-id, CORS headers and Vary, and security headers in that order. If finalization fails, the intermediate response is not a successfully finalized HTTP response. The existing fatal completion path remains authoritative.

### 6.2 Vary merging

Enabled CORS finalization merges these required request dimensions:

- Completed non-preflight decisions (allowed or blocked): `Origin`.
- Completed preflight decisions (allowed or blocked): `Origin`, `Access-Control-Request-Method`, `Access-Control-Request-Headers`.
- Undecided original OPTIONS requests: the conservative preflight dimensions.
- Other undecided requests: `Origin`.

The undecided profiles protect cache correctness without granting cross-origin access. They also apply to Origin-less requests and earlier short-circuit responses.

For example, a preflight response whose existing Vary is `Accept-Encoding, origin` becomes:

```text
Vary: Accept-Encoding, origin, Access-Control-Request-Method, Access-Control-Request-Headers
```

Valid existing tokens retain spelling and first-occurrence order. Duplicate names are removed case-insensitively, and missing required names are appended in canonical order. An existing wildcard token or malformed Vary (including empty items) produces `Vary: *`.

Preserve these dimensions in downstream caches and reverse proxies. They prevent reuse of one origin's or preflight request's response as an inappropriate response for another. Vary does not itself authorize caching, establish a CORS grant, or replace application cache-control requirements. `http.cors.max_age` controls the admitted preflight Access-Control-Max-Age value, not general HTTP cache lifetime.

---

## 7) Security and observability

- Use narrowly scoped origins, methods, and header names. CORS is not a replacement for authentication, authorization, CSRF protection, or transport security. In particular, a client can submit requests without Origin, and browsers can send some cross-origin requests without preflight.
- Preserve the original transport method until CORS admission completes. Subsequent method rewriting must not retroactively change admission or preflight classification. Method override is not a replacement for application authorization or CSRF protection; application security must account for the effective method.
- Do not independently add CORS grant headers in application middleware or configure an intermediary to override the canonical final response. Keep the decision handoff invocation-local; it is not application routing metadata or ContextStore data.
- `http.tracing.enabled` controls the `http.cors` span; `http.metrics.enabled` controls `http.cors.preflight_total` and `http.cors.blocked_total`; `http.access_log.enabled` controls the `http.cors.blocked` warning. These signals are independent of finalized HTTP request observations. Disabled, bypassed, and Origin-less admission emits no CORS-specific observations.
- A blocked-policy HTTP hint `403` in CORS observations does not prove that a `403` response was rendered and finalized. Unexpected infrastructure failures do not produce completed-decision counters or blocked warnings. Sink failures cannot replace the primary response or Throwable.
- CORS observations must not expose raw origins, requested header names or values, request identifiers, hashes, lengths, or Throwable diagnostics. Exact signal schemas and failure isolation belong to `docs/ssot/observability.md`.

---

## 8) Common failures and fixes

### 8.1 CORS headers are missing

Check the effective target-local `http.cors.enabled`, prepared configuration, and runtime selection. An Origin-less request does not establish admission. Check whether a higher-priority middleware or decorator returned before admission. A response status alone is not proof that CORS executed. Do not fix this by manually adding grant headers to an error response.

### 8.2 Preflight is blocked

Check canonical origin syntax, exact origin membership, the requested method, and every requested header name against the effective allowlists. Ensure that wildcard and credentials settings are compatible. A valid Fetch-safelisted name is not an implicit allowlist entry. Do not expose raw rejected inputs through application diagnostics.

### 8.3 Preflight succeeds but the application request fails

Verify the actual application route, method, request-body admission, format parsing, validation, authentication, and authorization. Preflight does not execute or authorize an application action. A downstream canonical error can retain admitted CORS headers; a browser-visible application error is not necessarily an admission failure.

### 8.4 Form data is not parsed

Verify the target-local `http.request.form.enabled` flag, eligible Content-Type, and complete unread transport body. Use `getParsedBody()` rather than native PHP POST variables. Ensure the selected classic SAPI host satisfies the `enable_post_data_reading` readiness requirement. The CORS feature flag does not activate the parser.

### 8.5 Configuration is rejected

Check the complete merged configuration, including disabled policies, for actual booleans, integers, lists, duplicate entries, unsupported origins, and invalid header names. Use the fixed semantic reasons from section 2.5 and the canonical structural diagnostics. Correct the application-owned configuration and prepare the target again; do not change package validation or generated artifacts by hand.

---

## 9) Related documentation

- `docs/ssot/http-middleware-wiring.md` — canonical CORS admission, response finalization, Vary, shared body admission, method override, and parser contracts.
- `docs/ssot/http-middleware-catalog.md` — middleware slot, priority, and conditional participation.
- `docs/ssot/middleware-context-keys-map.md` — invocation-local handoff and ContextStore boundaries.
- `docs/ssot/config-merge-order.md` — effective configuration merge and list semantics.
- `docs/ssot/observability.md` — exact bounded CORS signal schemas and failure isolation.
- `docs/ssot/error-descriptor.md` — canonical format-neutral error descriptors.
- `docs/adr/ADR-0044-cors-middleware.md` — CORS architectural decision.
- `docs/adr/ADR-0045-method-override-middleware.md` — method override architectural decision.
- `docs/adr/ADR-0041-platform-http-runtime-pipeline-wiring.md` — canonical HTTP runtime composition and completion.
