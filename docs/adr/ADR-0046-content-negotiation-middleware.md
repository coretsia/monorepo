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

# ADR-0046: Content negotiation middleware

```yaml
adrVersion: 1
status: pre-accepted
owner: platform/http
```

## Context

An HTTP application may need a deterministic preferred response format based on an explicit query selection or the client's Accept header. Ambiguous query parameters, malformed media ranges, overlapping wildcard preferences, and equal qualities require a single bounded selection policy.

Preferred response-format selection is distinct from response construction and error rendering. A selected format does not establish the actual representation, Content-Type, or final HTTP response status. Application response mapping, terminal responses, and Problem Details must retain their respective ownership and presentation contracts.

HTTP owns PSR-15 composition, package-specific request policies, and authorized HTTP context publication. Foundation owns declarative service registration and shared context storage. Kernel owns UnitOfWork and reset orchestration. Negotiation must reuse these boundaries without repeating request admission or introducing another representation or lifecycle mechanism.

This ADR records the architectural decisions for content negotiation. Exact configuration, source interpretation, resource limits, selection, and publication contracts are defined by `docs/ssot/http-middleware-wiring.md`. The middleware catalog, context, and observability SSoTs remain authoritative for their respective contracts.

## Decision

### Decision 1: Apply content negotiation inside the canonical HTTP pipeline

`platform/http` owns the immutable `ContentNegotiationPolicy` and PSR-15 `ContentNegotiationMiddleware`.

The middleware participates through the canonical contribution:

```text
Service:  Coretsia\Platform\Http\Middleware\ContentNegotiationMiddleware
Tag:      http.middleware.system_pre
Priority: 820
Metadata: ['toggle' => 'http.negotiation.enabled']
```

`HttpServiceProvider` declares the contribution through `ReservedTags::HTTP_MIDDLEWARE_SYSTEM_PRE`. Foundation `TagRegistry` retains deterministic discovery ordering; HTTP retains effective middleware selection, toggle admission, and same-slot manual append deduplication.

Maintenance, trusted-proxy interpretation, request-context enrichment, trusted-host validation, HTTPS redirect at priority `860`, CORS admission at `850`, unconditional request-body size admission at `840`, and applicable method override at `830` precede content negotiation. JSON parsing at `810`, URL-encoded form parsing at `800`, and application matching follow it.

Earlier short-circuit responses and Throwables retain their canonical precedence. An admitted CORS preflight, rejected admission, or invalid method override prevents negotiation execution. Canonical strict negotiation rejection prevents subsequent body parsing, application matching, and terminal handling.

Content negotiation is disabled by default. Registration remains independent of feature enablement. Manually appending disabled middleware does not activate the policy; it delegates the unchanged request without inspecting negotiation sources, writing context, or producing decision observations.

### Decision 2: Separate structural configuration validation from immutable semantic policy

The HTTP package owns `http.negotiation.*` within the canonical `http` configuration root. The effective target-local configuration is structurally validated through the existing configuration system independently of feature enablement.

The immutable policy validates the non-empty unique supported-format list, exact default membership, and query parameter name. Supported formats are restricted to lowercase `json` and `html`; configured supported-format order is preserved. When enabled with the defaults, query selection participates, `json` is the default, and unsuccessful Accept evaluation permits lenient fallback. Exact keys, defaults, grammars, and validation contracts remain governed by the HTTP wiring SSoT.

`HttpServiceProvider` declares one shared policy through `HttpServiceFactory::contentNegotiationPolicy()`, using the effective `ConfigRepositoryInterface`. It declares one shared middleware with mandatory explicit constructor dependencies, including the canonical context writer, tracer, meter, PSR-3 logger, and validated HTTP observability settings.

Semantic validation executes whenever the policy is resolved, independently of its enablement. Selected middleware, including explicitly appended disabled middleware, resolves its mandatory policy during canonical pipeline construction before HTTP UnitOfWork execution. Disabled unselected negotiation does not require eager policy resolution solely for semantic validation.

Source and compiled containers preserve equivalent definitions, effective configuration, tag metadata, and shared dependency identities within their respective container instances. No additional configuration root, reserved tag, service registry, or artifact is introduced.

### Decision 3: Give a valid enabled query selection precedence over Accept

Query selection is independently controlled by `http.negotiation.allow_query_param` and uses the configured parameter name, `_format` by default.

The original encoded PSR-7 URI query is the sole query authority. Negotiation and method override reuse the stateless package-internal `SingleQueryParameterReader` for bounded single-parameter selection. The reader enforces fixed byte and segment limits, one-time decoding, exact parameter-name comparison, and rejection of repeated, bracketed, or malformed selected input. Unrelated values remain undecoded.

The reader owns only shared query interpretation. Each consuming policy owns its source enablement, value admission, and failure semantics. Invalid method override input remains a canonical method override rejection; absent, invalid, ambiguous, or unsupported negotiation query values fall through to Accept evaluation.

An exact supported query value wins without reading Accept. Disabled query participation does not inspect the URI query. No generic query parser, parsed query map, request-body source, or body-decoder reuse is introduced.

### Decision 4: Resolve Accept through bounded media-range evaluation

`ContentNegotiationPolicy` delegates bounded media-range parsing and candidate-quality evaluation to the shared stateless `Coretsia\Foundation\Http\Negotiation\AcceptMediaTypeSelector` mechanism.

Foundation owns aggregate field-count, byte, and segment limits, token and quoted-parameter processing, media-range specificity, integer quality evaluation, and ordered candidate selection. Each field value is tokenized independently without allowing quoted strings or quoted-pair sequences to cross field boundaries. Malformed media ranges or exceeded limits invalidate the complete Accept decision; syntactically valid unsupported ranges do not invalidate other ranges.

HTTP retains ownership of PSR-7 header access, trusted candidate definitions, configured supported-format order, query precedence, default selection, and strict rejection. The Foundation mechanism does not consume PSR-7 messages or implement semantic HTTP negotiation.

The HTTP policy supplies trusted candidates in the configured supported-format order: `json` matches `application/json` without media parameters and `html` matches `text/html` with `charset=utf-8`.

Exact media types and matching wildcards participate according to the canonical candidate and parameter matching rules. Structured syntax suffixes, including `application/problem+json`, are not implicit JSON aliases.

Problem Details independently supplies its actual error representation candidates to the same Foundation mechanism. Those candidate definitions do not alter HTTP-owned preferred response-format selection semantics.

Each supported candidate derives its effective integer quality from the most specific matching ranges. Exact media types take precedence over type wildcards and global wildcards; matching media parameters resolve specificity within the same media-range category. Equally specific duplicate matching ranges use the lowest quality.

Zero quality excludes a candidate from Accept selection. Less-specific wildcards cannot revive a candidate excluded by a more-specific range.

The highest positive effective quality wins. Equal positive qualities are resolved exclusively by the configured supported-format order, not by header arrival order, the configured default, or cross-candidate specificity.

Absent Accept selects the configured default independently of strict mode. Present Accept that is malformed or selects no acceptable supported candidate selects the configured default in lenient mode or causes canonical `NotAcceptableException` rejection in strict mode. The default is not an additional Accept candidate or tie-break rule.

Exact grammar, resource limits, parameter matching, integer quality admission, specificity, and fallback rules remain governed by `docs/ssot/http-middleware-wiring.md`.

### Decision 5: Publish only the selected preferred format through the existing context writer

`ContentNegotiationMiddleware` is the sole authorized semantic writer of the existing `ContextKeys::HTTP_RESPONSE_FORMAT` key (`http_response_format`). After successful enabled selection, it publishes exactly one `json` or `html` value through `ContextWriterInterface::set()` before downstream execution, including application routing when invoked.

Publication is independent of HTTP request-context enrichment, request identity preparation, and Kernel-owned correlation identity. Disabled participation, earlier short-circuiting, and canonical strict rejection produce no negotiation context write.

The middleware receives no context read, removal, snapshot, clearing, or reset authority. The policy does not access ContextStore. Both existing context ports retain the same shared Foundation-owned store, and Foundation retains structural safe-write validation without implementing HTTP format semantics.

`Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsRendererSelector` is an authorized read-only consumer of the published preference when both ordinary error renderers are enabled. It consumes the same effective shared context accessor without acquiring publication, mutation, storage, or reset ownership. Its read authority is governed by `docs/ssot/context-keys.md`, `docs/ssot/context-store.md`, and `docs/ssot/problem-details.md`.

No raw Accept or query values, arbitrary format categories, request metadata, new ContextKeys, or request handoff attributes are introduced by negotiation.

### Decision 6: Keep preferred format selection separate from response representation

Successful publication precedes exactly one downstream delegation of the unchanged request. Negotiation leaves downstream responses and Throwables unchanged and does not inspect or parse request-body data.

The selected format does not override explicit application action response mapping, change fixed terminal responses, construct representations, or mutate response status, headers, Content-Type, Vary, or body.

Problem Details owns ordinary error representation selection independently of HTTP negotiation execution.

When both ordinary error renderers are enabled, an exact canonical response-format context preference takes precedence over bounded Accept fallback. When only one ordinary renderer is enabled, that renderer is selected without reading the context preference or Accept. When both are disabled, an ordinary status-only response is constructed.

Canonical renderer availability, selection, actual representation candidates, public disclosure, emergency fallback, and representation-dependent Vary policy remain governed by `docs/ssot/problem-details.md`.

Content negotiation middleware does not render Problem Details, select its ordinary renderer, or perform response mutation on its behalf.

Response owners producing representations based on the negotiated preference remain responsible for applicable HTTP cache variation. The middleware does not generate Vary automatically or duplicate existing response-finalization policies.

### Decision 7: Reuse canonical exception mapping and optional HTTP error rendering

`NotAcceptableException` represents canonical strict rejection using the fixed error code `CORETSIA_HTTP_NOT_ACCEPTABLE` and reason `http-not-acceptable`. Its exception message and descriptor contain no rejected source data or caller-controlled diagnostics.

The existing `HttpExceptionMapper` maps the exception to the canonical safe descriptor with `ErrorSeverity::Error`, HTTP hint `406`, and empty extensions. The mapper remains the single HTTP package-owned `ReservedTags::ERROR_MAPPER` contribution at priority `100` with metadata `[]`.

Canonical strict rejection propagates the original exception without context publication or downstream delegation. Unexpected PSR-7 and context writer failures retain their original Throwable identity and classification; context publication occurs outside the policy-rejection catch scope. A failed write does not establish a successful selection or canonical strict-rejection decision.

Canonical error normalization and reporting belong to `platform/errors`. The selected compatible Problem Details boundary owns adaptation of the canonical HTTP `406` hint and ordinary error presentation according to `docs/ssot/problem-details.md`.

Canonical strict rejection occurs without successful response-format context publication. In the absence of a canonical context preference, Problem Details must not repeat Accept evaluation for the adapted `406` status.

For ordinary absent-context HTTP `406` responses:

- both ordinary renderers enabled: JSON;
- JSON-only mode: JSON;
- HTML-only mode: HTML;
- both ordinary renderers disabled: status-only response.

The adapted HTTP status remains `406` for every successfully constructed ordinary response, independently of its representation.

This ordinary absent-context selection policy is distinct from fixed emergency JSON fallback. Normalization, adaptation, required metadata validation, or rendering failure retains the fixed emergency HTTP `500` JSON response independently of ordinary renderer availability.

Without a selected compatible error boundary, the original exception propagates through canonical fatal HTTP completion.

Completed allowed CORS admission remains available to the existing response finalizer, including when strict negotiation rejection is rendered through the selected canonical error boundary.

### Decision 8: Keep content negotiation decision observations independent of HTTP completion

`ContentNegotiationMiddleware` owns the decision span `http.negotiation`, the counters `http.negotiation.selected_total` and `http.negotiation.not_acceptable_total`, and the fixed PSR-3 warning `http.negotiation.not_acceptable`.

Decision observability reuses the existing independently validated HTTP tracing, metrics, and access-log toggles and their noop-safe ports. Successful selection observations require successful context publication. Canonical strict rejection and unexpected infrastructure failure remain distinct decision outcomes.

Decision observations complete before downstream delegation or primary Throwable propagation. Observability failures remain independently isolated and do not replace policy decisions, context publication, downstream results, or primary Throwables.

The selected format is not added to request-level metric labels, span attributes, or access-log fields. A strict-rejection HTTP hint is not the finalized HTTP response status. Original transport method classification, final request observations, and UnitOfWork outcome remain governed by the canonical HTTP and Kernel completion boundaries.

Exact span lifecycle, outcomes, metric-specific labels, counter semantics, warning context, enablement, failure isolation, and disclosure rules remain governed by `docs/ssot/observability.md`. Rejected sources, hashes, lengths, and arbitrary Throwable diagnostics remain outside negotiation telemetry.

### Decision 9: Preserve invocation isolation and Kernel lifecycle ownership

The shared policy and middleware retain only immutable configuration and dependencies. Request data, decisions, and span handles remain invocation-local.

The selected format lives in the existing UnitOfWork-local context. Successful canonical Foundation reset clears it after eligible after-UoW lifecycle handling, along with other context keys. No HTTP-owned cleanup, new reset contribution, shared request registry, or additional UnitOfWork is required.

Kernel retains UnitOfWork begin, completion, context lifecycle, and reset orchestration. HTTP retains canonical request preparation and final-response completion. Negotiation neither owns another lifecycle boundary nor consumes downstream results as new negotiation decisions.

## Consequences

### Positive consequences

- opt-in preferred response-format selection is bounded and deterministic before application matching;
- shared query interpretation preserves distinct source-admission and rejection semantics without generic query parsing;
- shared Foundation Accept evaluation preserves specificity, explicit exclusion, and caller-supplied candidate-order tie-breaks without duplicating media-range parsing across HTTP and Problem Details;
- preceding request admission and method override decisions remain authoritative;
- the existing context writer and key expose a bounded preference without another request handoff or storage mechanism;
- strict rejection reuses canonical error normalization and optional rendering while keeping decision observability independent of request completion;
- explicit response mappings, terminal responses, shared context identity, and Kernel-owned reset remain unchanged.

### Trade-offs

- fixed input limits and strict grammar may reject otherwise recoverable or unsupported Accept representations rather than repair them;
- equal qualities follow configuration order rather than header order, and more-specific exclusions take precedence over wildcards;
- strict negotiation may reject a request before body parsing or application matching, even if the application could otherwise construct a response;
- the selected preference does not automatically materialize a representation; response owners must explicitly consume it where appropriate and account for applicable cache variation;
- the shared query reader requires preserving both consuming policies' separate interpretation and failure contracts.

## Rejected alternatives

### Interpret parsed query parameters or introduce a generic query parser

Parsed query maps may lose repeated or encoded source representations. A generic parser would expand the query-processing contract beyond selecting one bounded parameter. The shared reader provides the required mechanics without taking ownership of policy-specific values or errors.

### Use substring matching, floating-point qualities, or header arrival order

Partial media matching and approximate quality comparison would weaken deterministic admission. Header arrival order would introduce an additional preference rule outside configured supported-format order. The bounded media-range evaluator preserves explicit specificity, exact integer qualities, and deterministic tie-breaking.

### Treat absent Accept as strict rejection or reject invalid query selection immediately

Absent Accept does not express an unacceptable representation. Invalid query selection likewise does not independently establish negotiation rejection. The configured default for absent Accept and explicit Accept evaluation after unsuccessful query selection preserve the selected source-precedence contract.

### Negotiate before request admission or after application matching

Early negotiation could replace established admission precedence. Negotiating after matching or body parsing would delay canonical strict rejection and publication of the preferred format. The canonical priority preserves the required execution boundaries.

### Automatically convert responses or render Problem Details inside negotiation middleware

Preferred format selection is not representation ownership. Automatically converting application responses, fixed terminal responses, or public error representations inside negotiation middleware would bypass their semantic owners and duplicate presentation policy.

Problem Details consumes the canonical preference through its own renderer selection policy, independently of application response mapping and terminal response construction.

### Add a separate mapper, context store, or observer pipeline

The existing HTTP mapper and canonical error flow provide the required classification and optional rendering boundary. The shared context writer and existing key provide the required publication mechanism. Additional registries, stores, and observer pipelines would duplicate established ownership and introduce unnecessary lifecycle responsibilities.

## Non-goals

This decision does not introduce request-body content negotiation, generic query parsing, arbitrary representation categories, automatic response conversion, error rendering inside negotiation middleware, automatic Vary generation by negotiation middleware, an alternate configuration engine, additional exception mapping or observability infrastructure, context keys, request handoff attributes, application authorization, or lifecycle ownership.

Ordinary Problem Details representation selection and rendering remain independently owned by Problem Details.

## Verification evidence

Content negotiation verification must cover:

- exact defaults, mandatory policy configuration, semantic validation, disabled source participation, bounded encoded query interpretation, and deterministic query precedence;
- absent and present Accept distinctions, bounded media-range processing, quoted parameter admission, specificity, exact integer qualities, explicit exclusion, duplicate ranges, supported-format ordering, and strict/default decisions;
- canonical registration, priority ordering, toggle admission, disabled manual participation, same-slot deduplication, shared policy and context identity, and source/compiled container parity;
- preservation of earlier admission and method override decisions, precedence over subsequent body parsing, authorized context publication, and visibility through actual application routing and action dispatch;
- original request and downstream response preservation, explicit response mapping, and fixed terminal response behavior;
- canonical HTTP `406` descriptor, absent-context ordinary JSON, HTML and status-only presentation across all renderer availability combinations, fixed emergency JSON independence, absence of repeated Accept evaluation, original Throwable propagation without the selected boundary, infrastructure failure classification, and allowed CORS response finalization;
- exact bounded decision observations, independent enablement, noop-safe bindings, failure isolation, disclosure protection, and unchanged request-level completion;
- repeated-request context isolation and canonical Kernel after-UoW and reset behavior.

Canonical integration verification must exercise the production middleware, shared context binding, application routing and dispatch, mapper, and selected error boundary through both source and compiled containers. Standalone policy selection tests do not replace this evidence.

## Related SSoT

- [HTTP Middleware Wiring SSoT](../ssot/http-middleware-wiring.md)
- [HTTP Middleware Catalog SSoT](../ssot/http-middleware-catalog.md)
- [Middleware ContextKeys Map SSoT](../ssot/middleware-context-keys-map.md)
- [Context Keys SSoT](../ssot/context-keys.md)
- [ContextStore SSoT](../ssot/context-store.md)
- [Context Lifecycle SSoT](../ssot/context-lifecycle.md)
- [Observability SSoT](../ssot/observability.md)
- [HTTP Application Dispatch SSoT](../ssot/http-app-dispatch.md)
- [HTTP System Endpoints SSoT](../ssot/http-system-endpoints.md)
- [Config and env SSoT](../ssot/config-and-env.md)
- [Runtime Container Definitions SSoT](../ssot/runtime-container-definitions.md)
- [DI tags and middleware ordering SSoT](../ssot/di-tags-and-middleware-ordering.md)
- [Errors Boundary SSoT](../ssot/errors-boundary.md)
- [Error Descriptor SSoT](../ssot/error-descriptor.md)
- [Problem Details SSoT](../ssot/problem-details.md)
- [UoW and Reset Contracts SSoT](../ssot/uow-and-reset-contracts.md)

## Related ADRs

- [ADR-0014: DI container, tags, deterministic ordering, and reset orchestration](./ADR-0014-di-container-tags-deterministic-order-reset-orchestration.md)
- [ADR-0015: ContextBag, ContextStore, and CorrelationId](./ADR-0015-context-bag-context-store-correlation-id.md)
- [ADR-0030: Canonical Runtime Container Definitions](./ADR-0030-canonical-runtime-container-definitions.md)
- [ADR-0036: Platform errors ErrorHandler and ExceptionMapper registry](./ADR-0036-platform-errors-errorhandler-exception-mapper.md)
- [ADR-0040: Platform Problem Details HTTP adaptation](./ADR-0040-platform-problem-details-http-adaptation.md)
- [ADR-0041: Platform HTTP runtime pipeline and wiring](./ADR-0041-platform-http-runtime-pipeline-wiring.md)
- [ADR-0043: Platform HTTP App router middleware and action invoker](./ADR-0043-platform-http-app-router-middleware-action-invoker.md)
- [ADR-0044: CORS middleware](./ADR-0044-cors-middleware.md)
- [ADR-0045: Method override middleware](./ADR-0045-method-override-middleware.md)
