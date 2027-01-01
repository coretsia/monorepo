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

# Observability Naming, Metrics Catalog, and Labels Allowlist (SSoT)

```yaml
owner: repo
```

This document is the canonical SSoT for observability naming, the canonical metrics catalog, metric label allowlist, and redaction invariants across logs, metrics, and spans.

## Goal

A single SSoT defines observability naming, the canonical metrics catalog, metric-specific labels, and the global label allowlist to prevent metric, log, and span drift and to prevent PII leaks.

## Invariants (MUST)

- Observability names and labels MUST follow the single-choice rules defined in this document.
- Metrics, spans, and logs MUST NOT leak raw request or persistence data that can reveal secrets, PII, or unstable high-cardinality values.
- The label allowlist is explicit and closed; labels outside the allowlist are forbidden unless and until this SSoT is updated.
- Runtime metric names emitted through `MeterPortInterface` MUST exist in the canonical metrics catalog in this document.
- Metric labels MUST satisfy both the global label allowlist and the metric-specific catalog row.
- The global label allowlist is necessary but not sufficient for metrics; metric-specific catalog labels are authoritative for each registered metric.
- Runtime span names emitted through `TracerPortInterface::startSpan(...)` or `TracerPortInterface::inSpan(...)` MUST follow the canonical span naming policy in this document.
- Span names MUST NOT be registered in the canonical metrics catalog.
- Redaction policy is global for logs, metrics, and spans.
- Reset observability safety policy is defined in `docs/ssot/observability-and-errors.md`; this document owns only the canonical reset span name, reset metric names, metric-specific labels, and global redaction law.
- Safe derivations such as hashes, lengths, and explicitly safe identifiers MAY be used when they preserve privacy and bounded cardinality.

## Observability dependency model (MUST)

Operation-boundary runtime services MUST depend on public observability ports/interfaces only:

```text
Psr\Log\LoggerInterface
Coretsia\Contracts\Observability\Tracing\TracerPortInterface
Coretsia\Contracts\Observability\Metrics\MeterPortInterface
Coretsia\Foundation\Time\Stopwatch
```

Operation-boundary and business services MUST NOT instantiate Noop observability implementations directly.

Provider, composition, and default binding layers MAY instantiate Noop implementations when establishing baseline bindings.

Services MUST NOT know whether an injected observability dependency is backed by a real adapter or by a Noop/no-op implementation.

Real-vs-Noop/default binding is owned by provider, composition, or default binding layers.

Operation-boundary services SHOULD receive non-null observability dependencies.

Services SHOULD NOT branch on observability availability.

Observability failures MUST NOT change business behavior, runtime lifecycle failure precedence, reset semantics, artifact write behavior, fingerprint calculation behavior, container compile behavior, config compilation behavior, module plan resolution behavior, or cache verification semantics.

For operation-boundary services, `Stopwatch` start/stop failures are observability failures when timing is used only for duration metrics, logs, spans, or exported lifecycle metadata.

Such failures are `observability-isolated`: they MUST NOT replace the primary operation result or exception, and they MUST NOT be treated as proof that the primary operation succeeded or failed.

Primary operation failures remain fail-fast and MUST be surfaced according to the owner package failure policy.

When timing is unavailable, owner packages MAY collapse duration values to `0` or omit the timing signal according to owner policy. The unavailable timer sentinel MUST NOT be passed to `Stopwatch::stop()`.

Owner packages MUST NOT attempt recursive self-reporting of observability dependency failures through the same failing observability boundary.

Low-level helpers, pure value objects, normalizers, builders, and deterministic serialization utilities SHOULD NOT emit observability directly.

Observability SHOULD live at operation-boundary services.

## Naming Rules (MUST)

### Spans

Span names MUST use this shape:

```text
<domain>.<singular_operation>
```

Example:

```text
http.request
```

Rules:

- `domain` MUST be stable and technology-neutral at the observability boundary.
- `singular_operation` MUST be singular and describe the operation kind, not raw request data.
- The canonical `http.cors` span uses `cors` as the lowercase protocol acronym for Cross-Origin Resource Sharing. This acronym is not a plural operation and does not weaken the singular-operation naming requirement.
- Span names emitted through `TracerPortInterface::startSpan(...)` or `TracerPortInterface::inSpan(...)` MUST follow this shape.
- Canonical span names are listed in [Baseline Canonical Events](#baseline-canonical-events-must).
- Reset span exception-recording safety is governed by `docs/ssot/observability-and-errors.md`.
- Plural span operation drift such as `foundation.resets` is forbidden.
- Span names MUST NOT be added to the canonical metrics catalog.
- Span names MUST NOT embed raw path fragments, identifiers, query strings, SQL, or user-controlled bytes.

### Metrics

Metric names MUST use this shape:

```text
<domain>.<singular_operation>_<measure>
```

Example:

```text
http.request_total
```

Rules:

- `domain` MUST be stable and technology-neutral at the observability boundary.
- `singular_operation` MUST be singular and describe the operation kind, not raw request data.
- `measure` MUST encode the metric family or unit, for example `total` or `duration_ms`.
- CORS decision metrics use the fixed qualified domain `http.cors`, with `preflight` and `blocked` as their canonical singular operation segments and `total` as the counter measure.
- Method override decision metrics use the fixed qualified domain `http.method_override`, with `applied` and `invalid` as their canonical operation segments and `total` as the counter measure.
- Content negotiation decision metrics use the fixed qualified domain `http.negotiation`, with `selected` and `not_acceptable` as their canonical singular operation segments and `total` as the counter measure.
- Metric names MUST be stable and low-cardinality.
- Metric names MUST NOT encode request-specific values, identifiers, or raw payload fragments.
- Runtime metric names emitted through `MeterPortInterface` MUST be registered in the canonical metrics catalog in this document.

## Label Allowlist (MUST)

The reserved baseline allowlist is single-choice:

- `method`
- `status`
- `driver`
- `operation`
- `table`
- `outcome`

### Label Rules (MUST)

- Only allowlisted label keys may be emitted by default.
- Allowed labels MUST still carry safe, bounded-cardinality values.
- Allowlisted keys do not permit raw sensitive values.
- New canonical label keys require direct modification of this SSoT.
- Metric label values are safe bounded scalar labels, not generic json-like payloads.
- Metric label values MUST be `string`, `int`, or `bool`.
- `null` MUST NOT be emitted as a metric label value; omit the label key instead.
- Metric label values MUST NOT be lists, maps, floats, objects, resources, closures, raw payloads, or transport/runtime objects.

## Canonical metrics catalog

Metric names MUST use:

```text
<domain>.<singular_operation>_<measure>
```

The operation segment MUST be singular. The measure suffix owns the metric kind or unit, for example `total` or `duration_ms`.

Runtime metric names emitted through `MeterPortInterface` MUST exist in this catalog.

Metric labels MUST satisfy both:

1. the global label allowlist
2. the metric-specific catalog row

Catalog metric types are exactly:

- `counter`
- `observe`

The method/type mapping is canonical:

- `MeterPortInterface::increment(...)` MUST be used only with `counter` metrics.
- `MeterPortInterface::observe(...)` MUST be used only with `observe` metrics.

| Metric name                              | Owner                      | Type    | Labels                           |
|------------------------------------------|----------------------------|---------|----------------------------------|
| http.request_total                       | `platform/http`            | counter | `method`, `status`, `outcome`    |
| http.request_duration_ms                 | `platform/http`            | observe | `method`, `status`, `outcome`    |
| http.action_total                        | `platform/http-app`        | counter | `method`, `status`, `outcome`    |
| http.action_duration_ms                  | `platform/http-app`        | observe | `method`, `status`, `outcome`    |
| http.https_redirect_total                | `platform/http`            | counter | `outcome`                        |
| http.maintenance_total                   | `platform/http`            | counter | `outcome`                        |
| http.cors.preflight_total                | `platform/http`            | counter | `outcome`                        |
| http.cors.blocked_total                  | `platform/http`            | counter | `status`, `outcome`              |
| http.method_override.applied_total       | `platform/http`            | counter | `outcome`                        |
| http.method_override.invalid_total       | `platform/http`            | counter | `status`, `outcome`              |
| http.negotiation.selected_total          | `platform/http`            | counter | `outcome`                        |
| http.negotiation.not_acceptable_total    | `platform/http`            | counter | `status`, `outcome`              |
| http.error_render_total                  | `platform/problem-details` | counter | `status`, `outcome`              |
| http.system_endpoint_total               | `platform/http`            | counter | `operation`, `status`, `outcome` |
| http.debug_total                         | `platform/http`            | counter | `operation`, `outcome`           |
| routing.match_total                      | `platform/routing`         | counter | `method`, `outcome`              |
| routing.match_duration_ms                | `platform/routing`         | observe | `method`, `outcome`              |
| cli.command_total                        | `platform/cli`             | counter | `operation`, `outcome`           |
| cli.command_duration_ms                  | `platform/cli`             | observe | `operation`, `outcome`           |
| error.map_total                          | `platform/errors`          | counter | `operation`, `outcome`           |
| error.map_duration_ms                    | `platform/errors`          | observe | `operation`, `outcome`           |
| foundation.reset_total                   | `core/foundation`          | counter | `outcome`                        |
| foundation.reset_duration_ms             | `core/foundation`          | observe | `outcome`                        |
| kernel.uow_total                         | `core/kernel`              | counter | `operation`, `outcome`           |
| kernel.uow_duration_ms                   | `core/kernel`              | observe | `operation`, `outcome`           |
| kernel.modules_resolve_total             | `core/kernel`              | counter | `operation`, `outcome`           |
| kernel.modules_resolve_duration_ms       | `core/kernel`              | observe | `operation`, `outcome`           |
| kernel.operation_total                   | `core/kernel`              | counter | `operation`, `outcome`           |
| kernel.operation_duration_ms             | `core/kernel`              | observe | `operation`, `outcome`           |
| kernel.config_merge_total                | `core/kernel`              | counter | `outcome`                        |
| kernel.config_merge_duration_ms          | `core/kernel`              | observe | `outcome`                        |
| kernel.config_explain_total              | `core/kernel`              | counter | `outcome`                        |
| kernel.config_explain_duration_ms        | `core/kernel`              | observe | `outcome`                        |
| kernel.artifacts_write_total             | `core/kernel`              | counter | `outcome`                        |
| kernel.artifacts_write_duration_ms       | `core/kernel`              | observe | `outcome`                        |
| kernel.fingerprint_calculate_total       | `core/kernel`              | counter | `outcome`                        |
| kernel.fingerprint_calculate_duration_ms | `core/kernel`              | observe | `outcome`                        |
| kernel.container_compile_total           | `core/kernel`              | counter | `outcome`                        |
| kernel.container_compile_duration_ms     | `core/kernel`              | observe | `outcome`                        |
| kernel.cache_verify_total                | `core/kernel`              | counter | `outcome`                        |
| kernel.cache_verify_duration_ms          | `core/kernel`              | observe | `outcome`                        |
| worker.process_total                     | `platform/worker`          | counter | `status`                         |
| worker.task_total                        | `platform/worker`          | counter | `operation`, `outcome`           |
| worker.task_duration_ms                  | `platform/worker`          | observe | `operation`, `outcome`           |

Reset metric names and reset metric labels remain unchanged by the reset observability safety policy.

Reset metrics MAY use only the metric-specific label already registered in this catalog:

```text
outcome
```

Reset observability failure diagnostics, sanitized reset exception recording, and reset summary-only log/span policy are governed by:

```text
docs/ssot/observability-and-errors.md
```

This cross-reference MUST NOT introduce additional reset metric names, reset metric labels, reset span names, or reset logging payload fields.

### Kernel module resolution observability policy

Kernel ModulePlan resolution observability is owned by `core/kernel`.

The canonical span is:

```text
kernel.modules_resolve
```

The span MUST wrap exactly one complete requested-target `ModuleResolutionOrchestrator::resolve()` operation.

`ModuleResolutionOrchestrator::resolveForContainerComposition()` MUST delegate requested Console target resolution to that operation exactly once and reuse its resulting installed ModuleManifest and Console ModulePlan.

The requested-target span MUST NOT extend over additional project target plan resolution or Console provider composition.

Additional project target plans MUST be resolved through the shared target-local selection and dependency-closure mechanisms without invoking `resolve()` again or starting additional module-resolution spans.

`ModulePlanResolver` is a pure Phase B coordinator and MUST NOT start a nested module-resolution span.

`ModuleResolutionOrchestrator` owns only the following safe summary span attributes:

```text
operation
outcome
```

No additional ModulePlan-owned span attributes are allowed on this boundary.

The only allowed `operation` value is:

```text
resolve
```

Allowed `outcome` values are:

```text
success
preset_not_found
preset_invalid
selection_invalid
manifest_invalid
discovery_source_unsupported
conflict
required_missing
cycle
unexpected_failure
```

When `TracerPortInterface::startSpan()` succeeds, the initial ModulePlan-owned span attributes MUST contain only:

```text
operation = resolve
```

On completion, the orchestrator MUST attempt one final span attribute update with:

```text
operation = resolve
outcome = <stable outcome token>
```

If the final span attribute update succeeds, the ModulePlan-owned final span attributes MUST contain only `operation` and `outcome`.

If the final span attribute update fails, the failure MUST be swallowed and `SpanInterface::end()` MUST still be attempted exactly once.

The canonical metrics are:

```text
kernel.modules_resolve_total
kernel.modules_resolve_duration_ms
```

These metric families MUST use only the following labels:

```text
operation
outcome
```

The canonical module-resolution metrics and outcome requirements apply exclusively to the requested-target `ModuleResolutionOrchestrator::resolve()` operation.

For each requested-target resolution, the orchestrator MUST attempt one counter increment and one duration observation through the canonical metric families, subject to observability failure isolation.

`success` MUST be emitted only after full successful resolution of the requested target's `ModulePlan`.

Known deterministic `ModuleResolutionException` failures within `resolve()` MUST emit their mapped outcome token.

Unexpected non-`ModuleResolutionException` throwables within `resolve()` MUST emit `unexpected_failure` and MUST be rethrown unchanged.

Additional project target plan resolution during `resolveForContainerComposition()` MUST NOT emit module-resolution spans, counter increments, duration observations, or outcome tokens.

An expected non-Console target-local `ModuleResolutionException` isolated by the Console composition boundary MUST be reported only through the canonical safe module-resolution warning:

```text
coretsia.kernel.modules.resolve_failed
```

The warning MUST use the canonical safe failure context:

- `code`: the stable module-resolution error code;
- `reason`: the stable failure reason;
- `presetName`: the canonically filtered safe preset name;
- `moduleIds`: optional canonically filtered, deduplicated, and byte-order-sorted module identifiers.

The isolated failure MUST NOT emit an additional `kernel.modules_resolve` span, metric pair, or module-resolution outcome.

An isolated invalid target-local bootstrap override selection does not constitute a `ModuleResolutionException` warning or an independently observed module-resolution operation.

The isolated failure MUST NOT replace or modify the outcome already emitted for successful requested Console target resolution.

Requested-target failure, shared manifest failure, and unexpected implementation failure remain subject to the canonical fail-closed resolution policy.

A successful requested Console module-resolution outcome describes only the requested Console ModulePlan resolution. It does not establish successful resolution or runtime readiness of every effective project target.

The canonical span name, metric names, permitted labels, safe span attributes, and outcome tokens MUST NOT be extended for Console project-plan projection.

The `kernel.modules_resolve` span MUST NOT expose module ids, preset names, app targets, filesystem paths, raw Composer metadata, raw preset payloads, raw exception messages, previous throwables, stack traces, secrets, or PII.

`SpanInterface::recordException()` MUST NOT be called on this boundary. Failure classification is represented only by the bounded canonical `outcome` attribute. This ModulePlan-resolution owner policy does not change the global `SpanInterface` contract.

ModulePlan resolution observability failures and stopwatch failures MUST NOT change `ModulePlan` resolution behavior or failure precedence. This includes failures from `TracerPortInterface::startSpan()`, `SpanInterface::setAttributes()`, `SpanInterface::end()`, `MeterPortInterface`, `LoggerInterface`, and `Stopwatch`.

Observability failures MUST NOT trigger recursive observability reporting on this boundary.

Within the requested-target `resolve()` observability boundary, canonical application shadowing (`CanonicalPresetOverrideException`) maps to the bounded `preset_invalid` outcome; invalid effective module selection (`InvalidModuleSelectionException`) maps to `selection_invalid`.

Module-id context from a dependency-excluded failure uses `excludedModuleId` and `requiredByModuleId` only after canonical safe-id filtering, deduplication and `strcmp` sorting; no path or raw input reaches metrics, span attributes or safe logs.

The same safe warning context filtering applies to expected non-Console `ModuleResolutionException` failures isolated during Console composition.

The orchestrator isolates tracer, meter, logger and stopwatch failures and finalizes a started requested-target span exactly once without replacing the primary module-resolution exception.

Failure of an isolated target's warning emission MUST NOT prevent valid Console composition or introduce recursive observability reporting.

### Kernel operations façade observability policy

Kernel operation façade observability is owned by `core/kernel`.

The canonical aggregate span is:

```text
kernel.operation
```

The canonical metrics are:

```text
kernel.operation_total
kernel.operation_duration_ms
```

Both metric families MUST use exactly:

```text
operation
outcome
```

Allowed `operation` values are exactly:

```text
config.validate
config.debug
config.compile
config.hash
cache.verify
modules.debug
```

Allowed `outcome` values are exactly:

```text
success
handled_error
failure
```

The bounded `kernel.operation` span attributes are limited to:

```text
operation
app_target
preset
outcome
```

`app_target` MAY be emitted only after canonical app-target validation completes.

`preset` MAY be emitted only after the same façade-owned operation has completed `ModuleResolution` successfully or after a successful `KernelArtifactOperation` result has returned its `effectivePreset`.

`preset` MUST be omitted for `ModuleResolutionException` and every earlier failure for which safe preset eligibility has not been established.

Observability MUST NOT independently validate a preset, execute Bootstrap Phase A, or repeat module resolution only to make `preset` available.

`app_target` and `preset` are bounded span attributes only. They MUST NOT be emitted as metric labels.

Generation ids, fingerprints, artifact identities, artifact names, filesystem paths, config values, env values, and exception messages MUST NOT be emitted as `kernel.operation` metric labels or span attributes.

`kernel.operation` is an aggregate façade lifecycle signal. It MUST NOT replace, suppress, or rename existing lower-level Kernel telemetry.

Existing Bootstrap/module/config/artifact/fingerprint/container/cache observability remains owned and emitted by its current lower-level services through the same final source-host `LoggerInterface`, `TracerPortInterface`, `MeterPortInterface`, and Foundation `Stopwatch` instances.

Failures in `kernel.operation` observability MUST NOT alter the Kernel operation result or exception semantics.

### Kernel config metrics label policy

Kernel config metrics are operation-specific by metric name.

The following metrics MUST use only the `outcome` label:

- `kernel.config_merge_total`
- `kernel.config_merge_duration_ms`
- `kernel.config_explain_total`
- `kernel.config_explain_duration_ms`

They MUST NOT use the `operation` label.

Rationale: the operation is already encoded in the metric name (`config_merge` or `config_explain`), so adding `operation` would duplicate the operation dimension and create avoidable label drift.

### Kernel artifact/fingerprint/container-compile/cache observability policy

Kernel artifact, fingerprint, container compile, and cache verification observability is operation-specific by metric and span name.

The following spans are canonical:

- `kernel.artifacts_write`
- `kernel.fingerprint_calculate`
- `kernel.container_compile`
- `kernel.cache_verify`

The corresponding metrics are registered in the canonical metrics catalog above.

These metric families MUST use only the `outcome` label:

- `kernel.artifacts_write_*`
- `kernel.fingerprint_calculate_*`
- `kernel.container_compile_*`
- `kernel.cache_verify_*`

They MUST NOT use the `operation` label.

For artifact write, fingerprint calculation, and container compile metric families, allowed `outcome` values are:

- `success`
- `failure`

For cache verification metric families, allowed `outcome` values are:

- `clean`
- `dirty`
- `invalid`
- `failure`

Rationale: cache verification reports artifact cache state, not only command execution success. These values are bounded, non-sensitive, and owned by `CacheVerifier`.

They MUST NOT introduce any of the following metric labels:

- `path`
- `artifact`
- `app`
- `env`
- `fingerprint`

Rationale: the operation is already encoded in the metric name (`artifacts_write`, `fingerprint_calculate`, `container_compile`, or `cache_verify`). Adding operation-like, artifact-like, app-like, env-like, path-like, or fingerprint-like labels would create unnecessary cardinality, privacy risk, and label drift.

Ownership is canonical:

- `ArtifactWriter` owns `kernel.artifacts_write`.
- `FingerprintCalculator` owns `kernel.fingerprint_calculate`.
- `ContainerCompiler` owns `kernel.container_compile`.
- `CacheVerifier` owns `kernel.cache_verify`.

Artifact/fingerprint/container-compile/cache services MUST depend on observability ports/interfaces only, plus Foundation `Stopwatch` where duration measurement is required.

Artifact/fingerprint/container-compile/cache services MUST NOT instantiate Noop observability implementations.

Artifact/fingerprint/container-compile/cache services MUST NOT know whether observability dependencies are real adapters or Noop/no-op adapters.

Real-vs-Noop/default binding is outside artifact/fingerprint/container-compile/cache service responsibility.

Observability failures MUST NOT change deterministic artifact, fingerprint, container compile, or cache verification behavior.

Lifecycle logs are emitted through `LoggerInterface`.

The logger implementation MAY be real or Noop, but artifact/fingerprint/container-compile/cache services MUST NOT know which one they received.

Logger calls MUST be observability-isolated and MUST NOT change artifact/fingerprint/container-compile/cache behavior.

Artifact/fingerprint/cache logs MAY include normalized relative paths, artifact basenames, safe bucket names, safe reason tokens, counts, durations, and bounded outcome tokens.

Container compile logs MAY include only safe compile summary data:

- safe counts;
- duration milliseconds;
- outcome.

Artifact/fingerprint/container-compile/cache logs MUST NOT include secrets, raw payloads, raw config values, raw config dumps, raw env values, dotenv values, source file contents, closure dumps, source snippets, full fingerprints, absolute paths, temp paths, OS error messages, PHP warning text, stack traces, throwable messages, previous throwable messages, mtimes, permissions, owners, hostnames, user names, process ids, or random bytes.

### HTTP HTTPS redirect observability policy

HTTPS redirect-decision observability is owned by `platform/http` through `HttpsRedirectMiddleware`.

The canonical metric is:

```text
http.https_redirect_total
```

This metric is a `counter` and MUST use exactly the following label:

```text
outcome
```

Allowed `outcome` values are exactly:

```text
redirected
skipped
```

`outcome = redirected` requires successful redirect-response construction and successful immutable Location-header application.

`outcome = skipped` means that enabled HTTPS redirect middleware has completed its decision to delegate to the downstream handler without constructing a redirect response. This includes requests with an ineligible scheme, a disallowed method, or invalid Location components.

A completed skipped decision MUST be recorded before downstream handler invocation.

Redirect-response construction or Location-header mutation failures MUST NOT be classified as completed redirected or skipped decisions.

Disabled or bypassed HTTPS redirect middleware MUST NOT produce redirect-decision metrics or logs, including when disabled middleware is explicitly included through a manual middleware append list.

`HttpsRedirectMiddleware` MUST attempt exactly one counter increment with value `1` per completed redirect decision when `http.metrics.enabled` is `true`.

When `http.access_log.enabled` is `true`, `HttpsRedirectMiddleware` MUST attempt exactly one PSR-3 `info` log per completed redirect decision using the fixed event identifier:

```text
http.https_redirect.decided
```

The producer-supplied log context MUST contain only:

- `outcome`: exactly `redirected` or `skipped`;
- `status`: the configured integer `307` or `308`, present only when `outcome = redirected`.

The `status` field MUST NOT be supplied for skipped decisions and MUST NOT be emitted as a redirect-decision metric label.

Redirect-decision logs MUST use the existing PSR-3 logger and remain subject to the canonical logging admission and shared redaction policies defined by `docs/ssot/logging-policy.md` and `docs/ssot/sensitive-data-redaction.md`.

HTTPS redirect-decision telemetry is independent of finalized HTTP request observability.

The canonical request metrics `http.request_total` and `http.request_duration_ms`, the `http.request` span, and the `http.request.completed` log event retain their finalized request outcome semantics.

Redirect-decision outcomes MUST NOT replace or reinterpret finalized HTTP request outcomes:

```text
success
handled_error
fatal_error
```

A completed redirect decision MUST NOT be invalidated or reclassified by subsequent downstream execution, response finalization, or HTTP request completion failures.

Metric and logger calls MUST be observability-isolated independently and MUST NOT be retried. Failure of one emission MUST NOT suppress the other permitted emission, replace a completed response, suppress downstream handler execution, or interfere with canonical HTTP request completion.

HTTPS redirect-decision metrics and logs MUST NOT contain:

- raw URLs, paths, or queries;
- Location-header values, hostnames, userinfo, or fragments;
- raw request headers, cookies, authorization values, or tokens;
- hashes or lengths derived from untrusted URL or query values;
- Throwable messages, previous Throwable messages, or stack traces.

HTTPS redirect middleware MUST NOT emit an additional span, duration metric, request completion event, or Kernel lifecycle signal.

Security-header policies and response security-header application MUST NOT emit independent observability signals.

### HTTP maintenance observability policy

Maintenance-decision observability is owned by `platform/http` through `MaintenanceMiddleware`.

The canonical metric is:

```text
http.maintenance_total
```

This metric is a `counter` and MUST use exactly the following label:

```text
outcome
```

Allowed `outcome` values are exactly:

```text
served
bypassed
```

`outcome = served` requires successful construction of an HTTP `503` maintenance response, including all required immutable response mutations. This includes generic maintenance responses when the optional message is invalid or maintenance state is unavailable.

`outcome = bypassed` means that active maintenance or fail-closed maintenance due to unavailable state delegates the exact liveness path `/_alive` to the downstream handler. A completed bypassed decision MUST be recorded before downstream handler invocation.

Disabled maintenance middleware, including disabled middleware explicitly included through a manual middleware append list, and confirmed inactive maintenance state MUST NOT produce maintenance-decision metrics or logs.

Maintenance-response construction failures MUST NOT be classified as completed served decisions.

`MaintenanceMiddleware` MUST attempt exactly one counter increment with value `1` per completed maintenance decision when `http.metrics.enabled` is `true`.

When `http.access_log.enabled` is `true`, `MaintenanceMiddleware` MUST attempt exactly one PSR-3 `info` log per completed served decision using the fixed event identifier:

```text
http.maintenance.served
```

The producer-supplied log context MUST contain exactly:

- `outcome`: `served`;
- `status`: integer `503`.

Bypassed decisions MUST NOT produce a served log. The `status` field MUST NOT be emitted as a maintenance-decision metric label.

When `http.access_log.enabled` is `true`, the middleware MUST attempt exactly one applicable PSR-3 `warning` log per enabled invocation that encounters an invalid optional maintenance message or unavailable maintenance state:

- `http.maintenance.message_invalid` with exactly `reason = invalid-message`;
- `http.maintenance.state_unavailable` with exactly `reason = state-unavailable`.

These warning logs MUST be attempted independently of successful response construction or downstream execution, including for the exact liveness bypass. Disabled middleware and confirmed inactive maintenance state MUST NOT produce maintenance warning logs.

Maintenance-decision logs MUST use the existing PSR-3 logger and remain subject to the canonical logging admission and shared redaction policies defined by `docs/ssot/logging-policy.md` and `docs/ssot/sensitive-data-redaction.md`.

Maintenance-decision telemetry is independent of finalized HTTP request observability.

The canonical request metrics `http.request_total` and `http.request_duration_ms`, the `http.request` span, and the `http.request.completed` log event retain their finalized request outcome semantics:

```text
success
handled_error
fatal_error
```

A successfully finalized maintenance response with status `503` retains the canonical HTTP request outcome `handled_error`. Maintenance-decision outcomes MUST NOT replace or reinterpret finalized HTTP request outcomes. A completed maintenance decision MUST NOT be invalidated or reclassified by subsequent downstream execution, response finalization, or HTTP request completion failures.

Metric and logger calls MUST be observability-isolated independently and MUST NOT be retried. Failure of one emission MUST NOT suppress another permitted emission, replace a completed response, suppress downstream handler execution, or interfere with canonical HTTP request completion.

Maintenance-decision metrics and logs MUST NOT contain:

- raw maintenance message text, message-file contents, or Retry-After values;
- raw request paths, queries, headers, cookies, authorization values, or tokens;
- filesystem paths, permissions, modification times, or raw filesystem diagnostics;
- Throwable messages, previous Throwable messages, or stack traces.

Maintenance middleware MUST NOT emit an additional span, duration metric, request completion event, or Kernel lifecycle signal. Maintenance commands retain canonical CLI command observability without emitting HTTP maintenance-decision signals.

### HTTP CORS observability policy

CORS decision observability is owned by `platform/http` through `CorsMiddleware`.

`CorsPolicy` owns pure admission evaluation, `CorsRequestState` owns invocation-local decision storage, and `HttpResponseFinalizer` owns final-response CORS header application. None of these dependencies owns CORS decision observability.

The canonical CORS admission and invocation-local decision handoff contracts are governed by `docs/ssot/http-middleware-wiring.md`.

#### CORS span lifecycle

The canonical CORS decision span is:

```text
http.cors
```

When `http.tracing.enabled` is `true`, `CorsMiddleware` MUST attempt exactly one span start per Origin-bearing request that reaches enabled CORS admission and receives a valid operation classification.

The span MUST start before policy evaluation with exactly the following attribute:

```text
operation
```

Allowed string values are exactly:

```text
preflight
simple
```

`simple` denotes every non-preflight CORS admission operation, not an assertion of Fetch CORS-safelisted request classification.

A successfully started span MUST receive exactly one completion attribute update:

```text
outcome
```

Allowed string values are exactly:

```text
allowed
blocked
failed
```

The completion outcome semantics are:

- `allowed`: successful non-preflight admission with the completed decision recorded and the internal handoff attribute removed before delegation, or successful preflight admission with the bodyless HTTP `204` response constructed and the completed decision recorded;
- `blocked`: the selected admission operation has completed with a blocked decision recorded in the invocation-local state;
- `failed`: an unexpected policy, preflight-response construction, or admission-processing Throwable occurs after successful span start, before normal admission completion.

Failures occurring before operation classification or successful span start MUST NOT cause a synthetic span or a replacement span to be created.

The span MUST be completed before downstream handler invocation, successful preflight response return, or propagation of the primary Throwable.

Span start, completion attribute update, and span end MUST be isolated independently.

A successfully started span MUST receive exactly one `end()` attempt, including when the completion attribute update fails.

A failed span-start attempt MUST NOT prevent policy evaluation, completed-decision metrics, blocked-decision logging, downstream delegation, preflight response return, or propagation of the primary Throwable.

Downstream execution and subsequent response decoration, canonical error rendering, and final-response finalization MUST NOT extend the CORS span lifetime or retroactively modify its completed outcome.

No additional span attributes, span events, or Throwable recording are permitted.

#### CORS decision metrics

The canonical preflight-decision metric is:

```text
http.cors.preflight_total
```

This metric is a `counter` and MUST use exactly the following label:

```text
outcome
```

Allowed string values are exactly:

```text
ok
blocked
```

The canonical blocked-decision metric is:

```text
http.cors.blocked_total
```

This metric is a `counter` and MUST use exactly the following labels:

```text
status
outcome
```

Allowed label values are exactly:

- `status`: integer `403`;
- `outcome`: string `blocked`.

The integer `status = 403` denotes the canonical blocked-policy HTTP hint, not an observed finalized HTTP response status.

When `http.metrics.enabled` is `true`, each applicable counter MUST receive exactly one increment attempt with value `1` per completed decision.

The exact completed-decision metric combinations are:

| Completed decision    | `http.cors.preflight_total` | `http.cors.blocked_total`         |
|-----------------------|-----------------------------|-----------------------------------|
| Allowed preflight     | `outcome = ok`              | —                                 |
| Blocked preflight     | `outcome = blocked`         | `status = 403, outcome = blocked` |
| Blocked non-preflight | —                           | `status = 403, outcome = blocked` |
| Allowed non-preflight | —                           | —                                 |

`outcome = ok` for the preflight counter requires successful construction of the bodyless HTTP `204` response and successful completion of the allowed preflight decision.

Blocked-decision counters require a completed blocked admission decision. A rejected request that has not completed admission MUST NOT be counted merely because its eventual response has status `403`.

A completed blocked preflight MUST attempt the preflight counter increment before independently attempting the blocked counter increment.

Unexpected policy or preflight-response construction failures MUST NOT produce completed-decision counter increments.

Completed-decision metrics MUST NOT be reclassified, duplicated, or retried because of subsequent downstream execution, response decoration, canonical error rendering, or final-response completion failure.

No CORS duration metric or additional CORS metric label is permitted.

#### CORS blocked-decision logging

When `http.access_log.enabled` is `true`, `CorsMiddleware` MUST attempt exactly one PSR-3 `warning` log per completed blocked decision using the fixed event identifier:

```text
http.cors.blocked
```

The producer-supplied log context MUST contain exactly:

- `operation`: string `preflight` or `simple`;
- `outcome`: string `blocked`;
- `status`: integer `403`.

The `status` field denotes the blocked-policy HTTP hint and MUST NOT be interpreted as a finalized response status.

Allowed decisions, incomplete admission, and unexpected policy or preflight-response construction failures MUST NOT produce blocked-decision warnings.

The producer MUST NOT supply arbitrary diagnostic context, additional event fields, request identifiers, or Throwable data.

The warning attempt MUST NOT replace or prevent propagation of the canonical `CorsBlockedException`.

PSR-3 sink admission, normalization, and enrichment remain governed by `docs/ssot/logging-policy.md`.

#### Independent enablement and failure isolation

CORS observability MUST use the existing injected observability ports and MUST remain compatible with their canonical Noop bindings.

The effective HTTP observability configuration controls each signal independently:

- `http.tracing.enabled = false` suppresses the CORS span and all associated span operations;
- `http.metrics.enabled = false` suppresses both CORS counters;
- `http.access_log.enabled = false` suppresses the CORS blocked-decision warning.

Disabling one signal MUST NOT suppress another independently enabled signal.

Disabled CORS, including disabled middleware explicitly included through a manual middleware append list, bypassed CORS admission, and Origin-less requests MUST NOT produce CORS-specific spans, metrics, or logs.

Higher-priority middleware short-circuits and pre-admission failures MUST NOT establish completed CORS decisions or cause CORS decision observations to be emitted.

Each span operation, metric increment, and log emission MUST be independently isolated and MUST NOT be retried.

Failure of the preflight counter MUST NOT suppress the blocked counter or an independently enabled blocked-decision warning.

Failure of a span operation, counter increment, or warning emission MUST NOT replace the primary response or Throwable, modify the completed admission decision, suppress downstream handler execution, or interfere with canonical HTTP request completion.

Observability failures MUST NOT be recursively reported through CORS observability sinks.

#### Relationship to finalized HTTP request observations

CORS decision observations describe admission outcomes, not final HTTP response outcomes.

The canonical request metrics `http.request_total` and `http.request_duration_ms`, the `http.request` span, and the `http.request.completed` log event remain coordinated by `HttpKernel` and retain their finalized request outcome semantics.

A completed allowed preflight decision does not establish the final HTTP status or UnitOfWork outcome. Subsequent response decoration or finalization may change the resulting HTTP execution outcome.

A completed blocked decision does not establish that a canonical HTTP `403` response has been rendered or successfully finalized.

A successfully finalized HTTP `403` response has outcome `handled_error`. An uncaught blocked-admission exception without a selected compatible error boundary, or a subsequent fatal response-finalization failure, retains the canonical `fatal_error` semantics.

CORS decision observability MUST NOT duplicate request-level spans, counters, duration measurements, completion logs, error normalization, or UnitOfWork observations.

The existing HTTP request completion, canonical error reporting, Kernel lifecycle, and reset ownership remain unchanged.

#### CORS disclosure policy

CORS decision observations MUST use only the exact bounded span attributes, metric labels, and producer-supplied warning context defined above.

CORS spans, metrics, and warning context MUST NOT contain:

- raw Origin values, whether admitted or rejected;
- requested header names, request-header values, or raw header collections;
- raw request methods outside the fixed operation vocabulary, request paths, queries, cookies, tokens, or body contents;
- hashes or lengths derived from request data;
- request, correlation, UnitOfWork, actor, tenant, or other request-specific identifiers;
- Throwable objects, messages, previous Throwable messages, stack traces, or arbitrary failure diagnostics.

Generic safe-pattern allowances and shared redaction mechanisms MUST NOT widen these exact CORS sink schemas. In particular, hashing, length-only summaries, and safe identifiers MUST NOT be used to introduce additional CORS diagnostic attributes, labels, or producer context.

All CORS decision observations and span handles MUST remain invocation-local.

No additional CORS metric, duration metric, span event, observer registry, shared mutable request state, ContextStore ownership, or lifecycle/reset contribution is permitted.

### HTTP method override observability policy

Method override decision observability is owned by `platform/http` through `MethodOverrideMiddleware`. Exact configuration, source admission, earlier-admission preservation, and immutable request replacement semantics are governed by `docs/ssot/http-middleware-wiring.md`.

#### Method override span lifecycle

The canonical method override decision span is:

```text
http.method_override
```

When `http.tracing.enabled` is `true`, the middleware MUST attempt to start this span exactly once for each request reaching enabled method override execution, with exactly empty initial attributes `[]`.

The only completion attribute is `outcome`, with exactly the following values:

| Outcome   | Meaning                                                                |
|-----------|------------------------------------------------------------------------|
| `applied` | Successful immutable request method replacement.                       |
| `skipped` | No method replacement is required.                                     |
| `invalid` | Canonical InvalidMethodOverrideException decision.                     |
| `failed`  | Unexpected PSR-7 or infrastructure failure during override processing. |

A completed decision MUST require successful completion of the corresponding decision operation. An attempted but unsuccessful request mutation MUST NOT be classified as `applied`.

The span MUST complete before downstream handler invocation or propagation of the primary Throwable.

Span start, completion attribute assignment, and span end MUST be independently observability-isolated. A successfully started span MUST receive exactly one end attempt, including when completion attribute assignment fails.

The middleware MUST NOT call `recordException()`, add span events, or emit additional span attributes.

Disabled method override middleware and requests short-circuited before method override execution MUST NOT produce method override decision spans.

#### Method override decision metrics

The canonical method override decision metrics are:

```text
http.method_override.applied_total
http.method_override.invalid_total
```

Both metrics MUST be counters. Their exact metric-specific label sets and counter increments are:

| Metric                               | Increment | Exact labels                                |
|--------------------------------------|-----------|---------------------------------------------|
| `http.method_override.applied_total` | `1`       | `['outcome' => 'applied']`                  |
| `http.method_override.invalid_total` | `1`       | `['status' => 400, 'outcome' => 'invalid']` |

The integer `400` denotes the canonical HTTP hint of InvalidMethodOverrideException. It MUST NOT be interpreted as proof that an HTTP `400` response has been rendered or successfully finalized.

When `http.metrics.enabled` is `true`, the applicable counter increment MUST be attempted exactly once per completed applied or invalid decision.

Skipped and unexpected failed decisions MUST NOT produce method override decision counters.

Counter failures MUST be independently isolated without retries or additional diagnostic emission.

#### Invalid method override logging

When `http.access_log.enabled` is `true`, the middleware MUST attempt exactly one PSR-3 `warning` log per completed invalid decision using the fixed event identifier:

```text
http.method_override.invalid
```

The exact producer-supplied context is:

```php
['status' => 400, 'outcome' => 'invalid']
```

Applied, skipped, and unexpected failed decisions MUST NOT produce this warning.

Method override warning logs MUST use the existing PSR-3 logger and remain subject to the canonical logging admission and shared redaction policies defined by `docs/ssot/logging-policy.md` and `docs/ssot/sensitive-data-redaction.md`.

#### Independent enablement and failure isolation

Method override decision tracing, metrics, and logging MUST independently respect `http.tracing.enabled`, `http.metrics.enabled`, and `http.access_log.enabled`.

The middleware MUST consume the canonical tracing, metrics, and logging dependencies, including their existing noop-safe bindings.

Every observability operation MUST be independently isolated. Observability failures MUST NOT replace a valid method override decision, suppress its canonical exception, alter an unexpected primary Throwable, or prevent downstream execution.

Completed decision observations MUST NOT be retried, extended, or reclassified because of subsequent downstream execution, error normalization, response decoration, final-response finalization, or Kernel completion failures.

All decision state and span handles MUST remain invocation-local.

#### Relationship to finalized HTTP request observations

Method override decision observations describe method replacement or rejection, not the final HTTP response outcome.

`HttpKernel` MUST retain the canonical bounded classification of the original transport request method for the `http.request` span, `http.request_total` and `http.request_duration_ms` metrics, and `http.request.completed` log event.

Routing and action observations consume the effective request method presented at their respective execution boundaries.

A completed invalid override decision does not establish the final HTTP status or UnitOfWork outcome. A successfully finalized canonical HTTP `400` response has outcome `handled_error`; an uncaught override exception without a selected compatible error boundary retains canonical `fatal_error` semantics and status `unknown`.

Method override observability MUST NOT duplicate HTTP request completion, routing observations, action observations, canonical error normalization, or Kernel lifecycle execution.

#### Method override disclosure policy

Method override observations MUST use only the exact bounded span attributes, metric labels, and producer-supplied warning context defined above.

Method override diagnostics MUST NOT contain:

- raw override header names or values;
- raw query parameter names, values, or query strings;
- raw request or parsed-body contents;
- rejected method tokens, payload fragments, lengths, or hashes;
- request-specific identifiers;
- Throwable objects, arbitrary exception messages, previous Throwable messages, stack traces, or infrastructure failure diagnostics.

Generic safe-pattern allowances and shared redaction mechanisms MUST NOT widen these exact diagnostic schemas.

No additional method override metric, duration metric, span event, observer registry, ContextStore ownership, shared mutable request state, lifecycle hook, or reset contribution is permitted.

### HTTP content negotiation observability policy

Content negotiation decision observability is owned by `platform/http` through `ContentNegotiationMiddleware`. Exact configuration, source interpretation, format selection, strict rejection, and context publication semantics are governed by `docs/ssot/http-middleware-wiring.md`.

#### Content negotiation span lifecycle

The canonical content negotiation decision span is:

```text
http.negotiation
```

When `http.tracing.enabled` is `true`, the middleware MUST attempt to start this span exactly once for each request reaching enabled negotiation execution, before policy resolution, with exactly empty initial attributes `[]`.

The only completion attribute is `outcome`, with exactly the following values:

- `json`: successful context publication of the selected JSON response-format preference;
- `html`: successful context publication of the selected HTML response-format preference;
- `not_acceptable`: canonical NotAcceptableException decision produced by negotiation policy;
- `failed`: unexpected request-access, context-publication, or infrastructure failure.

Successful selection MUST require successful publication of the selected format through `ContextWriterInterface`. A failed context write MUST NOT be classified as `json`, `html`, or `not_acceptable`.

The `not_acceptable` outcome is established only when policy resolution throws the canonical NotAcceptableException.

The span MUST complete before downstream handler invocation or propagation of the primary Throwable.

Span start, completion attribute assignment, and span end MUST be independently observability-isolated. A successfully started span MUST receive exactly one completion attribute assignment attempt and exactly one end attempt, including when completion attribute assignment fails.

The middleware MUST NOT call `recordException()`, add span events, or emit additional span attributes.

Disabled content negotiation middleware and requests short-circuited before negotiation execution MUST NOT produce content negotiation decision spans.

#### Content negotiation decision metrics

The canonical successful-selection metric is:

```text
http.negotiation.selected_total
```

This metric is a `counter` and MUST use exactly the following label:

```text
outcome
```

Allowed string values are exactly:

- `json`;
- `html`.

The canonical not-acceptable decision metric is:

```text
http.negotiation.not_acceptable_total
```

This metric is a `counter` and MUST use exactly the following labels:

```text
status
outcome
```

Allowed label values are exactly:

- `status`: integer `406`;
- `outcome`: string `not_acceptable`.

Both counters MUST use an increment value of `1`.

The integer `406` denotes the canonical HTTP hint of NotAcceptableException. It MUST NOT be interpreted as proof that an HTTP `406` response has been rendered or successfully finalized.

When `http.metrics.enabled` is `true`, the applicable counter increment MUST be attempted exactly once per completed successful selection or canonical strict rejection.

Successful selection includes a supported query selection, a supported Accept selection, the configured default selected for absent Accept, and lenient default fallback. The selected counter increment MUST occur only after successful context publication and before downstream delegation.

Failed context publication and unexpected infrastructure failures MUST NOT produce either content negotiation decision counter.

Disabled content negotiation and requests short-circuited before negotiation execution MUST NOT produce content negotiation decision counters.

Counter failures MUST be independently isolated without retries or additional diagnostic emission.

No additional metric label keys are permitted.

#### Not-acceptable decision logging

When `http.access_log.enabled` is `true`, the middleware MUST attempt exactly one PSR-3 `warning` log per canonical strict rejection using the fixed event identifier:

```text
http.negotiation.not_acceptable
```

The exact producer-supplied context is:

```php
['status' => 406, 'outcome' => 'not_acceptable']
```

The `status` field denotes the canonical exception HTTP hint, not the finalized HTTP response status.

Successful selection, including configured default selection and lenient fallback, disabled participation, and unexpected infrastructure failures MUST NOT produce this warning.

Content negotiation warning logs MUST use the existing PSR-3 logger and remain subject to the canonical logging admission and shared redaction policies defined by `docs/ssot/logging-policy.md` and `docs/ssot/sensitive-data-redaction.md`.

#### Independent enablement and failure isolation

Content negotiation decision tracing, metrics, and logging MUST independently respect `http.tracing.enabled`, `http.metrics.enabled`, and `http.access_log.enabled`.

The middleware MUST consume the canonical tracing, metrics, and logging dependencies, including their existing noop-safe bindings.

Observability enablement MUST NOT control format selection or context publication.

Every observability operation MUST be independently isolated. Failure of a span operation MUST NOT suppress an independently enabled counter increment or warning emission. Failure of a counter increment MUST NOT suppress an independently enabled warning emission.

Observability failures MUST NOT prevent successful context publication or downstream execution, replace a valid negotiation decision, suppress the canonical NotAcceptableException, or alter an unexpected primary Throwable.

Completed decision observations MUST NOT be retried, extended, or reclassified because of subsequent downstream execution, error normalization, response decoration, final-response finalization, or Kernel completion failures.

Observability failures MUST NOT be recursively reported through content negotiation observability sinks.

All decision state and span handles MUST remain invocation-local.

#### Relationship to finalized HTTP request observations

Content negotiation decision observations describe preferred response-format selection and publication or canonical policy rejection.

They do not establish the actual response representation, response `Content-Type`, final HTTP response status, HTTP request outcome, or UnitOfWork outcome.

A successful selection of `json` or `html` does not imply that a corresponding response representation has been produced.

The canonical request metrics `http.request_total` and `http.request_duration_ms`, the `http.request` span, and the `http.request.completed` log event remain coordinated by `HttpKernel` and retain their finalized request outcome semantics.

The selected response format MUST NOT be added to request-level metric labels, span attributes, or access-log fields. Content negotiation MUST NOT alter the canonical bounded classification of the original transport request method.

A completed `not_acceptable` decision does not establish that an HTTP `406` response has been rendered or successfully finalized.

A successfully finalized canonical HTTP `406` response has outcome `handled_error`. An uncaught NotAcceptableException without a selected compatible error boundary retains canonical `fatal_error` semantics and status `unknown`.

Content negotiation observability MUST NOT duplicate HTTP request completion, routing observations, action observations, canonical error normalization, or Kernel lifecycle execution.

#### Content negotiation disclosure policy

Content negotiation observations MUST use only the exact bounded span attributes, metric labels, and producer-supplied warning context defined above.

Content negotiation diagnostics MUST NOT contain:

- raw Accept header values or raw header collections;
- raw query parameter names, query values, or query strings;
- rejected format tokens, media-range fragments, or parameter values;
- raw request paths, URI fragments, cookies, tokens, or payload contents;
- hashes or lengths derived from request data;
- request-specific identifiers;
- Throwable objects, arbitrary exception messages, previous Throwable messages, stack traces, or infrastructure failure diagnostics.

Generic safe-pattern allowances and shared redaction mechanisms MUST NOT widen these exact diagnostic schemas.

No additional content negotiation metric, duration metric, span event, observer registry, context storage mechanism, shared mutable request state, lifecycle hook, or reset contribution is permitted.

### HTTP error-render observability policy

HTTP error-render observability is owned by `platform/problem-details` through `HttpErrorHandlingMiddleware`.

Canonical error normalization, descriptor redaction, reporting, renderer availability, error representation selection, and emergency response semantics are governed by `docs/ssot/problem-details.md` and the corresponding error-boundary SSoTs.

#### Error-render metrics

The canonical error-render metric is:

```text
http.error_render_total
```

This metric is a `counter` and MUST use exactly the following labels:

```text
status
outcome
```

Allowed label values are exactly:

- `status`: integer in the inclusive `400..599` range, representing the actual constructed ordinary error response status;
- `outcome`: string `json` or `html`, representing the actual successfully rendered ordinary response body.

The counter MUST use an increment value of `1`.

When `problem_details.metrics.enabled` is `true`, exactly one counter increment MUST be attempted for each successfully constructed ordinary JSON or HTML error response.

The counter increment MUST occur only after successful canonical error normalization, public-model adaptation, required Allow-header validation, selected rendering, response and stream construction, required immutable header mutations, and response body replacement.

Successful renderer selection or body serialization alone does not establish a completed error-render event.

The following cases MUST NOT produce an error-render counter increment:

- disabled error-render metrics;
- successful downstream response pass-through;
- ordinary status-only responses when both ordinary renderers are disabled;
- fixed emergency JSON responses;
- failed response, stream, header, or body construction.

An ordinary normalized HTTP `500` response is eligible for the counter when an ordinary JSON or HTML representation is successfully constructed. Its status alone MUST NOT classify it as an emergency response.

Ordinary status-only responses are non-rendering events. No `none`, `disabled`, `status_only`, `failed`, or emergency outcome is admitted.

#### Independent enablement and failure isolation

Error-render metrics are controlled exclusively by `problem_details.metrics.enabled`, which defaults to `false`.

The middleware MUST consume the existing effective `MeterPortInterface` binding, including Foundation noop behavior.

Metric enablement MUST NOT control canonical error handling, reporting eligibility, status adaptation, renderer availability, renderer selection, public disclosure, or response construction.

Counter failures MUST be isolated from the already constructed response. They MUST NOT change the resulting status, headers, body, original error classification, or subsequent HTTP processing.

Counter failures MUST NOT trigger another increment attempt, error normalization, error report, rendering pass, or diagnostic event.

No additional error-render span, duration metric, log event, exporter, observability backend, mutable registry, or reset contribution is permitted.

#### Relationship to finalized HTTP request observations

Error-render observations describe successfully constructed ordinary error representations. They do not establish the finalized HTTP response status, HTTP request completion outcome, or UnitOfWork outcome.

The `json` and `html` error-render outcomes MUST NOT replace or reinterpret content negotiation decision outcomes or finalized HTTP request outcomes.

The canonical request metrics `http.request_total` and `http.request_duration_ms`, the `http.request` span, and the `http.request.completed` log event remain coordinated by `HttpKernel` and retain their finalized request outcome semantics.

Ordinary status-only error responses remain eligible for canonical HTTP request completion observations. A successfully finalized status-only error response retains the same HTTP request outcome semantics as a successfully finalized rendered error response.

An error-render event completed before subsequent HTTP finalization MUST NOT be retried or reclassified because of response finalization or Kernel completion failures.

#### Error-render disclosure policy

Error-render metrics MUST contain only the exact bounded `status` and `outcome` labels defined above.

The actual rendered representation MUST determine the `outcome` value. A raw context preference or Accept value MUST NOT be exported as an independent diagnostic value.

Error-render observations MUST NOT contain:

- raw Accept values, media-range fragments, query values, or request payloads;
- raw context values or request-specific identifiers;
- descriptor messages, codes, severity, or extension values;
- Throwable objects, exception messages, stack traces, or rejected metadata;
- hashes or lengths derived from request or diagnostic data.

Generic safe-pattern allowances and shared redaction mechanisms MUST NOT widen this exact metric schema.

### HTTP system endpoint observability policy

System-endpoint decision observability is owned by `platform/http` through `FallbackRouter` at the terminal dispatch boundary, not an HTTP middleware. Terminal behavior is defined by [HTTP System Endpoints SSoT](./http-system-endpoints.md).

The canonical metric is:

```text
http.system_endpoint_total
```

This metric is a `counter` and MUST use exactly the following label keys:

```text
operation
status
outcome
```

The allowed label combinations are exactly:

- `operation` = `ping` or `alive`; `status` = integer `200`; `outcome` = `served`.
- `operation` = `health` or `metrics`; `status` = integer `501`; `outcome` = `owner_unavailable`.
- `operation` = `error`; `status` = string `unknown`; `outcome` = `intentional_error`.

The `served` and `owner_unavailable` outcomes require successful endpoint response construction, including all required immutable response mutations. Clock or response construction failures MUST NOT be classified as completed endpoint decisions.

When `http.metrics.enabled` is `true`, `FallbackRouter` MUST attempt the counter increment for the `intentional_error` decision immediately before throwing the canonical intentional exception. Its status MUST be the fixed string `unknown`, not integer `500`, because no HTTP response has been constructed by the terminal dispatcher. Subsequent error rendering belongs to the selected canonical error boundary.

`FallbackRouter` MUST attempt exactly one `MeterPortInterface::increment()` call with value `1` per completed claimed endpoint decision when `http.metrics.enabled` is `true`.

Disabled metrics, unsupported methods, invalid matcher inputs, unmatched paths, debug operations, and requests short-circuited before terminal dispatch MUST NOT produce `http.system_endpoint_total` observations.

Metric emission failures MUST be observability-isolated and MUST NOT be retried, replace a completed response, suppress the intentional Throwable, or interfere with canonical HTTP request completion. An increment attempt does not establish successful backend recording.

System-endpoint decision telemetry is independent of finalized HTTP request observability.

The canonical request metrics `http.request_total` and `http.request_duration_ms`, the `http.request` span, and the `http.request.completed` log event remain coordinated by `HttpKernel` and retain their finalized request outcome semantics:

```text
success
handled_error
fatal_error
```

Endpoint-decision outcomes MUST NOT replace or reinterpret finalized HTTP request outcomes. A successfully finalized `501` or `500` response retains outcome `handled_error`, independently of ordinary renderer availability, response representation, or the absence of a rendered body. A completed endpoint decision MUST NOT be invalidated or reclassified by subsequent middleware response decoration, response finalization, or HTTP request completion failures.

System-endpoint decision labels MUST NOT contain raw paths, query strings, headers, credentials, request or correlation identifiers, Throwable messages, configuration, environment values, or backend availability data.

Ordinary system-endpoint services MUST NOT emit additional spans, duration metrics, logs, request completion events, or Kernel lifecycle signals.

### HTTP debug observability policy

Debug-decision observability is owned by `platform/http` through `DebugRouter` at the canonical terminal dispatch boundary, not an HTTP middleware. Eligibility, guard decisions, diagnostic response construction, and unmatched behavior are governed by [HTTP System Endpoints SSoT](./http-system-endpoints.md).

The canonical metric is:

```text
http.debug_total
```

This metric is a `counter` and MUST use exactly the following label keys and allowed values:

- `operation`: `headers`, `modules`, `config`, or `cache`;
- `outcome`: `allowed` or `blocked`.

No other label keys or values are permitted. Each operation permits both outcomes.

When `http.metrics.enabled` is `true`, `DebugRouter` MUST attempt exactly one `MeterPortInterface::increment()` call with value `1` for each completed eligible debug decision. When disabled, it MUST NOT attempt the counter increment.

An `allowed` decision requires successful diagnostic response construction, including all required immutable response mutations. A `blocked` decision is observed immediately before throwing or rethrowing the canonical forbidden exception for an access or config-key policy denial.

When `http.access_log.enabled` is `true`, `DebugRouter` MUST attempt exactly one PSR-3 `warning` log per completed blocked decision using the fixed event identifier:

```text
http.debug.blocked
```

Its producer-supplied context MUST contain exactly the `operation` field with the same bounded operation value as the counter. Allowed decisions MUST NOT emit this warning. Disabled access logging MUST NOT attempt warning emission. Canonical Logging admission, enrichment, redaction, and sink ownership remain unchanged.

Unsupported methods, invalid matcher inputs, unmatched paths, disabled or ineligible diagnostics, missing authorized config keys, and earlier middleware short-circuits MUST NOT produce debug-decision metrics or warning events. Unrelated diagnostic handler failures and failed response construction MUST NOT be recorded as completed allowed or blocked decisions.

Metric and warning emission MUST be independently failure-isolated, without retries. A failure of one observation MUST NOT prevent the other attempt when enabled, replace the completed response, suppress the canonical forbidden exception, or interfere with HTTP completion. Canonical noop ports remain valid and an attempted observation does not guarantee backend recording.

Debug-decision observations MUST NOT be duplicated through `http.system_endpoint_total`. Completed decisions remain independent of subsequent response decoration, error rendering, finalization, and HTTP completion failures. The canonical request metrics, `http.request` span, `http.request.completed` event, and UnitOfWork outcome retain their finalized request semantics. A successfully finalized forbidden response has outcome `handled_error`.

Debug labels and warning context MUST NOT contain raw paths, queries, headers, IP addresses, credentials, token digests, config keys or values, module or generation metadata, request identifiers, guard reasons, or Throwable data. No debug-specific span, duration metric, additional request completion event, or lifecycle signal is permitted.

### HTTP action observability policy

Action dispatch observability is owned by `platform/http-app` through the invocation-local action terminal of `ActionDispatchMiddleware`.

Successful route matching alone does not constitute action execution.

Action observations MUST begin only after all preceding delegating global and route-specific middleware have admitted action terminal execution and the terminal has successfully validated the captured routing handoff identity and unchanged routing inputs.

The action observation boundary covers:

- handler resolution;
- argument resolution;
- action invocation;
- action return-value mapping into a `ResponseInterface`.

Handler admission, handler resolution, and argument resolution failures after admitted terminal entry remain part of the action observation lifecycle.

Route matching, allowed-method enumeration, route-specific middleware selection, admission, construction, and execution are outside the action observation boundary.

Unmatched routes, reserved paths, method-not-allowed decisions, invalid routing handoffs, middleware admission failures, middleware execution failures before terminal entry, and middleware short-circuits before terminal entry MUST NOT produce action observations.

Canonical guarded continuation enforcement permits at most one action observation lifecycle per admitted HTTP action execution.

Repeated or expired continuation entry MUST NOT duplicate action observations. A continuation-policy failure before action terminal entry MUST NOT produce action observations. A continuation-policy failure after completed action execution MUST NOT rewrite or reclassify previously completed action observations.

The canonical span is:

```text
http.action
```

The canonical metrics are:

```text
http.action_total
http.action_duration_ms
```

Both metric families MUST use exactly the following labels:

```text
method
status
outcome
```

Allowed `method` values are exactly:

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
OTHER
```

Method classification MUST use exact byte-for-byte membership in the bounded method vocabulary. Unsupported methods and method observation failures map to `OTHER` for observability only.

Method classification MUST NOT uppercase, trim, normalize, or otherwise transform the effective request method. The `OTHER` sentinel MUST NOT change routing or dispatch semantics.

Allowed `outcome` values are exactly:

```text
returned
threw
```

`returned` means that action dispatch and response mapping successfully returned a `ResponseInterface`. It does not require a successful HTTP status or successful completion of the entire HTTP request.

`threw` means that action dispatch or response mapping failed after admitted action terminal entry.

The `status` label and span attribute MUST be:

- the mapped response's integer HTTP status in `100..599` for `outcome = returned`, when safely available;
- exactly the string `unknown` when response status observation fails or produces an inadmissible value;
- exactly the string `unknown` for `outcome = threw`.

`ResponseInterface::getStatusCode()` observation MUST be independently failure-isolated. A response status observation failure MUST NOT replace the returned response, change the action outcome to `threw`, or initiate error mapping.

The observed action status MUST NOT be represented as the finalized HTTP request status. The action boundary MUST NOT predict the eventual canonical error response status.

#### Action span lifecycle

When `http_app.tracing.enabled` is `true`, the action terminal MUST attempt exactly one `TracerPortInterface::startSpan()` call per admitted terminal entry using the canonical `http.action` span name.

The initial span attributes MUST contain only:

```text
method
```

On completion, the terminal MUST independently attempt to set only the following completion attributes:

```text
outcome
status
```

Their values MUST follow the same bounded semantics as the canonical action metric labels.

`SpanInterface::recordException()` MUST NOT be called on the action boundary. Throwable objects, messages, traces, and derived exception attributes MUST NOT be exported.

Every successfully started span MUST receive exactly one `end()` attempt through `finally`, including when action dispatch, response mapping, completion attribute updates, or other observation attempts fail.

A failed span start MUST NOT prevent action execution or otherwise eligible metrics and logs. A failed completion attribute update MUST NOT suppress the remaining attribute update or span finalization. A failed span end MUST NOT be retried.

#### Action metrics and timing

When `http_app.metrics.enabled` is `true`, the terminal MUST attempt exactly one `MeterPortInterface::increment()` call for `http.action_total` with value `1` per admitted terminal entry, including both `returned` and `threw` outcomes.

Duration measurement MUST use the existing Foundation `Stopwatch`.

`Stopwatch::start()` MUST be attempted only when metrics are enabled and immediately before action dispatch and response mapping.

A successfully started measurement requires a valid positive start token. Unavailable or invalid start tokens MUST NOT be supplied to `Stopwatch::stop()`.

`Stopwatch::stop()` MUST be attempted only for a successfully started valid measurement, including when dispatch or response mapping fails.

Timing MUST stop before response status observation and completion signal emission.

The action duration MUST cover handler resolution, argument resolution, action invocation, and response mapping only. Route matching, route-specific middleware admission, construction, and execution, response finalization, and error normalization MUST NOT be included in `http.action_duration_ms`.

A successful measurement in the integer millisecond range `0..4294967295` MUST be observed through `MeterPortInterface::observe()` using `http.action_duration_ms` and the same bounded labels as the action counter.

An unavailable or out-of-range measurement MUST be omitted, never replaced with a synthetic zero. A successfully measured duration of zero milliseconds remains valid.

Counter increment and duration observation MUST be independently failure-isolated. Failure of either measurement or metric emission MUST NOT suppress another otherwise eligible signal.

#### Action completion log

When `http_app.logging.enabled` is `true`, the terminal MUST attempt exactly one PSR-3 `debug` completion log per admitted action terminal entry using the fixed event identifier:

```text
http.action.completed
```

The same event identifier and producer field schema apply to both `returned` and `threw` outcomes.

The producer-supplied context MUST contain exactly:

- `method`: the bounded canonical method value;
- `status`: the safely observed integer action response status or `unknown`;
- `outcome`: exactly `returned` or `threw`.

No duration field, handler identifier, service identifier, route metadata, argument value, response value, exception object, or Throwable message may be added to this producer context.

The effective PSR-3 logger binding MUST be used. Canonical Logging admission, filtering, enrichment, redaction, formatting, and sink selection remain governed by `docs/ssot/logging-policy.md` and `docs/ssot/sensitive-data-redaction.md`.

Producer-supplied context remains distinct from sink-enriched context. An attempted completion log does not guarantee sink emission.

The action terminal MUST NOT emit an additional handled-error log, a duplicate HTTP access log, or a second action completion event for the same admitted terminal entry.

#### Feature flags and failure isolation

The boolean settings are:

```text
http_app.tracing.enabled
http_app.metrics.enabled
http_app.logging.enabled
```

Each setting defaults to `true` and independently controls only its owned signal family.

Disabled tracing MUST NOT attempt span creation. Disabled metrics MUST NOT attempt Stopwatch measurement or metric emission. Disabled logging MUST NOT attempt the action completion log.

When all three signal families are disabled, no action observation work is required. Action execution and response mapping remain unchanged.

Method observation, response status observation, tracer start, individual span attribute updates, span end, Stopwatch start, Stopwatch stop, counter increment, duration observation, and logger calls MUST be independently observability-isolated.

Failure of one observation MUST NOT suppress another otherwise eligible signal, change a returned response, replace the primary Throwable, or cause a failed action to be retried.

Failed signals MUST NOT be retried or recursively reported.

The action boundary MUST use the effective observability dependencies supplied through canonical DI. Existing Foundation noop bindings remain valid; no package-local fallback observability implementation is introduced.

Span handles, timer tokens, action results, and observation state MUST remain invocation-local.

Action observations MUST NOT contain raw request paths, hosts, queries, headers, cookies, bodies, route parameter values, handler identifiers, service identifiers, reflection signatures, resolved arguments, action return values, credentials, private customer data, or raw Throwable data.

#### Relationship to routing and HTTP request observations

The existing `routing.match` span, Routing metrics, and `routing.match.completed` event retain their independent matching-operation semantics.

A successful routing match MUST NOT imply that an action was admitted, resolved, invoked, or mapped into a response. Allowed-method enumeration MUST NOT create additional routing match observations.

The canonical `http.request` span, `http.request_total`, `http.request_duration_ms`, and `http.request.completed` event retain their finalized HTTP request semantics.

A completed action with `outcome = returned` MAY subsequently produce a different finalized HTTP response status or request outcome through response decoration, continuation-policy failure, error adaptation, response finalization, or lifecycle failure.

An action with `outcome = threw` remains an action failure with `status = unknown`, independently of the response later produced by the canonical error boundary.

Action observations MUST NOT replace, duplicate, or reinterpret Routing observations, finalized HTTP request observations, canonical error reporting, or Kernel UnitOfWork outcomes.

HTTP Pipeline continuation enforcement introduces no dedicated spans, metrics, or logs. Eligible continuation-policy failures remain subject to the existing canonical error and finalized HTTP request observation boundaries.

Middleware-owned observations remain the responsibility of the corresponding middleware owner. No generic middleware metrics, middleware span names, service-id labels, additional observation registry, ContextKeys, UnitOfWork, or reset participation are introduced by action observability.

### Routing match observability policy

Routing match observability is owned by `platform/routing` through `RoutingMatchObserver`.

The canonical span is:

```text
routing.match
```

The canonical metrics are:

```text
routing.match_total
routing.match_duration_ms
```

Both metrics MUST use exactly the following labels:

```text
method
outcome
```

Allowed `method` values are exactly:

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
OTHER
```

Method classification MUST use exact byte-for-byte matching. All unsupported or malformed values map to `OTHER` for observability only; this sentinel MUST NOT be accepted as a routing method.

Allowed `outcome` values are exactly:

```text
matched
not_matched
```

`matched` means the matching operation returned a canonical `RouteMatch`; `not_matched` means it returned `null`, including invalid, non-canonical, unsupported, reserved, and unmatched input. Completion requires successful completion of the associated `PATH_TEMPLATE` mutation. Unexpected matching or context mutation failures MUST propagate unchanged and MUST NOT produce completed-match metrics or logs.

The initial span attributes MUST contain only `method`. On completion, the observer MUST attempt to set `outcome` and, only for `matched`, `path_template` to the complete validated declared template. A successfully started span MUST be ended once, including on unexpected matching failure. Raw Throwable objects MUST NOT be recorded.

When `routing.metrics.enabled` is `true`, the observer MUST attempt exactly one counter increment with value `1` per completed operation. Duration measurement uses Foundation `Stopwatch` only when metrics are enabled. A successful measurement in the integer millisecond range `0..4294967295` MUST be observed with the same labels; an unavailable or out-of-range measurement MUST be omitted, not replaced by a synthetic zero.

When `routing.logging.enabled` is `true`, the observer MUST attempt exactly one PSR-3 `debug` log per completed matching operation with the fixed event identifier:

```text
routing.match.completed
```

The producer-supplied log context MUST contain only:

- `method`: one of the bounded method values above;
- `outcome`: exactly `matched` or `not_matched`;
- `path_template`: the complete validated declared template, present only when `outcome = matched`.

`path_template` MUST NOT be a metric label. Routing signals MUST NOT contain raw paths, hosts, queries, matched parameter values, handler identifiers, raw request data, or Throwable messages.

The boolean settings `routing.tracing.enabled`, `routing.metrics.enabled`, and `routing.logging.enabled` default to `true` and independently control Routing signals. Tracer start, span attribute updates, span end, stopwatch start/stop, counter increment, duration observation, and logger calls MUST be independently observability-isolated. Failure of one signal MUST NOT suppress another otherwise eligible signal, change the matching result, or replace the primary failure. Span and timer handles are invocation-local. Failed signals MUST NOT be retried.

Routing MUST use the effective PSR-3 logger binding; the Foundation noop logger emits nothing. Log admission, filtering, enrichment, formatting, and sink selection remain governed by `docs/ssot/logging-policy.md`, and redaction by `docs/ssot/sensitive-data-redaction.md`. Producer-supplied context is distinct from sink-enriched context. A log attempt does not guarantee sink emission.

Routing matching telemetry is independent of finalized HTTP request and CLI command completion telemetry. `routing.match.completed` does not establish a response status, HTTP request outcome, command exit code, or UnitOfWork outcome. Routing MUST NOT duplicate `http.request.completed`, CLI `cli.command` lifecycle logs, or their metrics and spans.

### CLI command observability policy

CLI command execution observability is owned by `platform/cli` through `CommandRunner`.

The canonical span is:

```text
cli.command
```

The canonical metrics are:

```text
cli.command_total
cli.command_duration_ms
```

These metric families MUST use exactly the following labels:

```text
operation
outcome
```

`operation` MUST be the canonical command name from the selected `CommandDescriptor`.

Allowed `outcome` values are exactly:

```text
success
failure
```

A returned process exit code `0` maps to `success`. A non-zero return or thrown exception maps to `failure`. A thrown exception uses exit code `1` in the CLI span and safe completion/failure log.

CLI command outcomes MUST NOT reinterpret the Kernel-owned UoW lifecycle outcome.

The following keys MUST NOT be emitted as labels for either CLI command metric:

```text
format
exit_code
app_target
preset
correlation_id
uow_id
```

For every normal CLI command, the `cli.command` span MUST start before the Kernel CLI UnitOfWork and cover its complete lifecycle, including after-hooks and reset. For the sole built-in composite `workflow:run` command, the top-level `cli.command` span MUST start before lazy composite command service resolution and cover the complete composite execution, including all executed workflow steps, without creating an outer Kernel CLI UnitOfWork. Every executed workflow step receives its own normal `cli.command` span covering its independent Kernel CLI UnitOfWork lifecycle. A successfully started span MUST be ended exactly once, including when execution throws.

Initial span attributes MUST contain only:

```text
operation
format
```

The final span attribute update MUST contain only:

```text
operation
format
outcome
exit_code
```

`format` MAY be a bounded span attribute with only `json`, `table`, or `plain` values.

`exit_code` MAY be a bounded integer span attribute representing the selected command's process exit code (`0` through `255`), or `1` for a thrown failure.

Neither `format` nor `exit_code` is a metric label. `app_target`, `preset`, `correlation_id`, and `uow_id` MUST NOT be added as CLI command span attributes.

CLI command duration MUST be measured in non-negative integer milliseconds through Foundation `Stopwatch`. Timing failure uses `0`.

`CommandRunner` MUST attempt exactly one counter increment and one duration observation per selected normal or composite command execution. The top-level `workflow:run` composite invocation contributes one observation to each existing metric family, independently of how many normal workflow steps execute. Each executed workflow step contributes its own normal command observations through the same `CommandRunner` boundary.

A successfully started command span MUST be ended exactly once, even when its final attribute update fails.

Tracer, span, meter, logger, stopwatch, and optional context-read failures MUST NOT change command behavior, exit codes, or primary exception precedence.

CLI command completion/failure logs MUST contain only:

- `operation`
- `outcome`
- `exit_code`

Normal command logs MAY additionally contain previously captured, validated safe `correlation_id` and `uow_id` values obtained inside that command's Kernel CLI UnitOfWork. Top-level composite `workflow:run` logs MUST NOT contain `correlation_id`, `uow_id`, or any other context-derived correlation or UnitOfWork identifiers, because the composite invocation has no outer Kernel CLI UnitOfWork. These identifiers MUST NOT become metric labels or CLI command span attributes for either normal or composite commands.

CLI command spans, metrics, and logs MUST NOT contain:

- raw argv, arguments, or option values;
- command output records;
- filesystem paths or endpoints;
- raw config or environment values;
- request or runtime payloads;
- headers, cookies, or tokens;
- Throwable messages, previous Throwable messages, or stack traces.

`CommandRunner` owns the CLI command execution observability boundary independently of Kernel-owned `kernel.uow` and `kernel.operation` telemetry.

CLI transport services, formatters, writers, and built-in commands MUST NOT duplicate Kernel-owned observability or emit additional command lifecycle metrics.

`CommandRunner` is the sole owner of CLI command lifecycle observability for both normal commands and the single platform-owned composite command. `WorkflowRunner` MUST NOT emit duplicate step-level or workflow-level command lifecycle signals. `WorkflowRunCommand` MUST NOT emit command lifecycle signals independently.

One validated, selected user invocation of `workflow:run` produces:

- exactly one top-level `cli.command` lifecycle observation for the canonical `workflow:run` descriptor, without an outer Kernel CLI UnitOfWork;
- zero or more normal `cli.command` lifecycle observations, exactly one for each workflow step actually dispatched through `CommandRunner`;
- no command lifecycle observations for unexecuted workflow steps.

The top-level composite span and every normal step span retain the existing initial `operation|format` attributes and final `operation|format|outcome|exit_code` attributes. The `format` value MUST remain bounded to `json|table|plain`. The top-level composite `operation` value is the fixed canonical command name `workflow:run`, not the configured workflow name. The existing `cli.command_total` and `cli.command_duration_ms` metrics retain exactly `operation|outcome` labels, with one increment and one duration observation attempted per selected command execution.

Configured workflow names, workflow definition values, step arguments, and option values MUST NOT become metric labels, CLI command span attributes, or completion-log fields. The top-level composite span and logs MUST NOT inherit correlation or UnitOfWork identifiers from any executed step. No workflow-specific metrics, span names, or additional lifecycle labels are introduced.

All composite and normal command telemetry remains independently best-effort. Tracer, span, meter, logger, stopwatch, and permitted context-read failures MUST NOT mask the primary command exception, change its exit code, skip command execution, or interfere with Kernel-owned after-UoW hooks and reset.

### Error normalization observability policy

Error normalization observability is owned by `platform/errors`.

The canonical span is `error.map`. The canonical metrics are `error.map_total` (`counter`) and `error.map_duration_ms` (`observe`), registered in the catalogs above.

Both metric families MUST use exactly the existing `operation` and `outcome` label keys. The only allowed `operation` value is `map`; allowed `outcome` values are `ok` and `fallback`.

`outcome = ok` requires a descriptor produced by a registered mapper and accepted after mandatory redaction and canonical descriptor validation.

`outcome = fallback` means the final returned descriptor was selected through the canonical fallback path, including mapper exhaustion or fail-closed redaction or validation failure.

An individual mapper failure followed by a descriptor from another registered mapper that passes redaction and validation MUST produce `outcome = ok`. Mapper-failure diagnostics MUST NOT independently determine or change the final normalization outcome.

The final outcome MUST be selected after redaction, validation, and fallback selection. Reporter-only severity, code-exclusion, and sampling filters MUST NOT change this outcome or suppress mapping telemetry when global reporting is enabled.

The `error.map` span MUST start before mapper dispatch with only `operation = map` and MUST finalize with only `operation = map` and `outcome = ok|fallback`. It covers normalization only, not reporter execution. No raw Throwable data, mapper details, context metadata, or additional metric label keys are permitted.

### Worker observability policy

Worker observability is owned by `platform/worker`.

The following spans are canonical:

- `worker.process`
- `worker.task`

The corresponding worker metrics are registered in the canonical metrics catalog above.

Worker observability dependencies MUST be injected through public ports/interfaces plus Foundation `Stopwatch` where duration measurement is required.

Worker services MAY depend on:

- `Psr\Log\LoggerInterface`
- `Coretsia\Contracts\Observability\Tracing\TracerPortInterface`
- `Coretsia\Contracts\Observability\Metrics\MeterPortInterface`
- `Coretsia\Foundation\Time\Stopwatch`

Worker services MAY use `Coretsia\Contracts\Observability\Tracing\SpanInterface` only as a runtime span handle returned by `TracerPortInterface`.

`SpanInterface` MUST NOT be injected as a worker service dependency.

Worker services MUST end spans they create, and span finalization failures MUST be observability-isolated when they would otherwise alter worker control-flow semantics.

Worker services MUST NOT instantiate Noop logger, tracer, meter, or observability adapter implementations directly.

Worker services MUST NOT know whether observability dependencies are real adapters or Noop/no-op adapters.

Real-vs-Noop/default binding is outside worker service responsibility.

Worker service factories and providers MUST pass logger, tracer, meter, and stopwatch dependencies from DI/container wiring.

Worker services MUST NOT construct logger, tracer, meter, stopwatch, span, or adapter instances internally.

Worker observability failures MUST NOT change worker process, worker task, or worker control-flow semantics.

Logger, tracer, meter, span, and stopwatch calls in worker services MUST be observability-isolated where observability failure would otherwise alter worker lifecycle behavior.

Worker process metrics MUST use only the metric-specific label already registered in this catalog:

```text
status
```

Worker task metrics MUST use only the metric-specific labels already registered in this catalog:

```text
operation
outcome
```

For `worker.process_total`, the complete bounded `status` vocabulary is:

```text
start_success
start_failure
stop_success
stop_failure
status_success
status_failure
recycle_success
recycle_failure
```

The active foreground supervisor lifecycle values are:

- `start_success` — all configured children became ready and the supervisor published `running`;
- `start_failure` — startup failed before the ready pool was established;
- `stop_success` — every child exited, all child resources were closed, supervisor-owned runtime artifacts were cleaned, and the guardian acknowledged release of the canonical generation fence;
- `stop_failure` — the supervisor could not complete deterministic shutdown or cleanup;
- `status_success` — a live status request returned valid supervisor state;
- `status_failure` — status classification or live control communication failed.

The bounded recycle values are:

- `recycle_success` — an expected ready-child exit was reaped, the same slot was replaced, and the replacement became ready;
- `recycle_failure` — an expected recycle attempt failed to restore a ready replacement for the slot.

`recycle_success` and `recycle_failure` are reserved canonical values.

They MUST NOT be emitted until the corresponding supervisor metric emission is implemented and covered by deterministic tests.

A recycle failure may subsequently cause supervisor shutdown, but it MUST NOT introduce dynamic or reason-derived `status` values.

Worker recycle metrics MUST NOT add labels for:

- worker index;
- child generation;
- pid;
- exit code;
- signal;
- driver;
- readiness token;
- endpoint;
- failure reason.

Worker index, child generation, pid, exit code, and signal MUST NOT be encoded into the `status` label value.

The following are forbidden examples:

```text
recycle_success_slot_2
recycle_failure_generation_4
recycle_failure_exit_17
recycle_failure_sigterm
```

Only the exact bounded values registered above are allowed.

For worker task metrics and worker task spans, allowed `operation` values are:

- `queue`
- `http`

For worker task metrics and worker task spans, allowed `outcome` values are:

- `success`
- `failure`

Worker metrics MUST NOT introduce any of the following metric labels:

- `worker_id`
- `pid`
- `path`
- `socket`
- `socket_path`
- `tcp_host`
- `tcp_port`
- `endpoint`
- `endpoint_hash`
- `payload`
- `headers`
- `token`
- `exception_class`
- `error_reason`
- `reason`

Worker process spans MAY include only safe lifecycle attributes:

- `pid`
- `outcome`

Recycle does not introduce a new span name.

If recycle is represented inside `worker.process`, the span attribute allowlist remains:

```text
pid
outcome
```

Worker slot, child generation, exit code, and signal are not baseline span attributes.

Worker task spans MAY include only safe task summary attributes:

- `operation`
- `outcome`

Worker id MUST NOT be emitted as a metric label.

Worker id MUST NOT be emitted as a span attribute unless a future SSoT update defines a bounded, non-sensitive worker id policy.

Pid MAY be emitted as a span attribute for worker process spans only.

Pid MUST NOT be emitted as a metric label.

Worker lifecycle logs are summary-only.

Worker lifecycle logs MAY include only:

- `status`
- `outcome`
- `duration_ms`
- `pid`
- `worker_count`
- `driver`
- `control_transport`
- `endpoint_hash`

Recycle summary logs, if introduced, use the same lifecycle log allowlist.

They MUST NOT include worker index, child generation, raw process command, readiness endpoint, readiness token, raw exit diagnostics, or throwable messages.

Worker task logs, if introduced, MUST be summary-only and MAY include only:

- `operation`
- `outcome`
- `duration_ms`

Worker logs MUST NOT include payloads, raw socket paths, raw TCP endpoints, absolute paths, config dumps, environment values, headers, cookies, authorization values, tokens, command lines, stack traces, throwable messages, previous throwable messages, OS error messages, or PHP warning text.

The private worker lifecycle locator is not an observability payload.

The following locator data MUST NOT be emitted:

```text
socket_path
tcp_host
tcp_port
raw locator JSON
```

This prohibition applies to:

```text
logs
spans and span attributes
metrics and metric labels
CLI output
worker state snapshots
exception messages
```

The locator may be used internally only for active-supervisor discovery and transport connection.

Only the lowercase hexadecimal SHA-256 `endpoint_hash` may represent endpoint identity, and only in the defined safe log and state-summary contexts.

`endpoint_hash` MUST NOT be used as a metric label or span attribute.

Worker observability MUST NOT use raw endpoint identifiers.

When endpoint correlation is required, worker observability MAY use only the already-redacted lowercase hexadecimal SHA-256 `endpoint_hash`, and only in logs or safe state summaries.

`endpoint_hash` MUST NOT be used as a metric label.

## Forbidden Data (MUST NOT LEAK)

The following data is forbidden in logs, metrics, span names, span attributes, and label values unless transformed into a safe representation:

- raw path
- raw query
- headers
- cookies
- body
- auth identifiers
- session identifiers
- tokens
- raw SQL
- raw config dump
- raw lifecycle locator JSON
- raw env value
- closure dump
- source snippet
- raw artifact payload
- fingerprint
- OS error message
- throwable message
- previous throwable message
- stack trace

## Forbidden Label Keys (MUST)

The following label keys are forbidden in the baseline policy:

- `app`
- `artifact`
- `env`
- `field`
- `fingerprint`
- `path`
- `path_template`
- `property`
- `request_id`
- `correlation_id`
- `tenant_id`
- `user_id`

Rationale:

- these keys commonly create high-cardinality, privacy-sensitive, or schema-drift-prone observability dimensions
- correlation and request identifiers may still exist in system-specific tracing or log correlation mechanisms, but they are not part of the canonical metrics label baseline defined here

## Allowed Safe Patterns (MUST)

The following patterns are allowed when a raw value would otherwise be unsafe:

- `hash(value)`
- `len(value)`
- safe ids

### Safe Pattern Rules (MUST)

- `hash(value)` MUST use a deterministic, non-reversible, policy-approved representation appropriate for observability.
- `len(value)` MUST expose only size, not content.
- Safe ids MUST be explicitly non-sensitive, bounded-cardinality identifiers whose semantics are safe to expose.
- Safe transformations MUST NOT be used to smuggle unstable or user-identifying data back into labels or names.
- Worker `endpoint_hash` is a safe redacted representation for logs and state summaries only. It MUST NOT be emitted as a metric label.

## Baseline Canonical Events (MUST)

### Canonical Spans

- `http.request`
- `http.action`
- `http.cors`
- `http.method_override`
- `http.negotiation`
- `routing.match`
- `cli.command`
- `error.map`
- `foundation.reset`
- `kernel.uow`
- `kernel.modules_resolve`
- `kernel.operation`
- `kernel.config_merge`
- `kernel.config_explain`
- `kernel.artifacts_write`
- `kernel.fingerprint_calculate`
- `kernel.container_compile`
- `kernel.cache_verify`
- `worker.process`
- `worker.task`

Canonical span names are validated by span naming policy and MUST NOT be registered in the canonical metrics catalog.

### Canonical Metrics

Canonical metric names and their metric-specific labels are registered in the canonical metrics catalog above.

The canonical metrics catalog is the authoritative registry for:

- metric name;
- owner;
- metric type;
- allowed metric-specific labels.

No additional baseline labels are allowed for canonical metrics beyond their catalog rows.

Reset observability safety policy, including sanitized reset exception recording, summary-only logs/metrics/spans, and reset failure diagnostic limits, is defined in:

```text
docs/ssot/observability-and-errors.md
```

This document does not add reset logging payload fields beyond the reset summary policy owned by `docs/ssot/observability-and-errors.md`.

## Redaction Law (MUST)

- Redaction rules apply equally to logs, metrics, spans, span attributes, and metric labels.
- Producers MUST prefer omission over unsafe emission.
- When raw values are unsafe, producers MUST either drop them or convert them to an allowed safe pattern.
- Redaction MUST NOT be bypassed merely because a sink is internal.
- The canonical shared generic redaction mechanism is defined by `docs/ssot/sensitive-data-redaction.md`. This document retains authority over sink naming, schemas, attribute types, cardinality, metric labels, and allowlists.
- Canonical `RedactedValue::toArray()` summaries MAY be emitted in logs, spans, and span events only when the corresponding owner-defined sink schema and boundary policy explicitly permit that shape.
- Structural validity of a canonical redacted summary MUST NOT override existing sink-specific schema, type, attribute-key, cardinality, or safe-derivation constraints.
- `RedactionMode::Length`, `RedactionMode::Hash`, and `RedactionMode::HashAndLength` are owner-approved metadata disclosures, not automatic declassification or emission permission.
- `Hash` and `HashAndLength` summaries MUST satisfy the existing deterministic, non-reversible, policy-approved safe-derivation requirement. Deterministic SHA-256 MUST NOT be presumed non-reversible for low-entropy or guessable input.
- Existing span and span-event attribute allowlists remain authoritative. Shared redaction MUST NOT introduce new attribute keys or widen an existing span or span-event schema.
- Raw payloads, headers, cookies, tokens, SQL, environment values, provider payloads, and absolute local paths remain forbidden as span attributes. Redaction MUST NOT authorize their raw emission.
- Metrics remain subject to the canonical global label allowlist and metric-specific catalog labels. Redaction MUST NOT introduce arbitrary metric labels or additional label dimensions.
- Canonical redacted summary maps MUST NOT be emitted as metric label values.
- `platform/redaction` emits no baseline logs, spans, span events, or metrics. Its services MUST NOT own observability emission or sink policy.

## Non-goals / Clarifications (MUST)

- This SSoT defines naming, the canonical metrics catalog, the global label allowlist, metric-specific labels, and redaction invariants; it does not define every future span schema.
- Owner packages may introduce additional observability signals later, but they MUST conform to this naming and redaction law unless this SSoT is updated.
- This baseline intentionally optimizes for determinism, bounded cardinality, and privacy over ad hoc debugging convenience.

## Cross-references

- [SSoT Index](./INDEX.md)
- [HTTP System Endpoints SSoT](./http-system-endpoints.md) — terminal system-endpoint behavior and endpoint-decision measurement boundary.
- [HTTP Middleware Wiring SSoT](./http-middleware-wiring.md) — CORS admission, invocation-local decision handoff, and canonical final-response application.
- [Problem Details SSoT](./problem-details.md) — canonical public error representations, renderer selection, and completed error-render metric boundary.
- [Observability and errors](./observability-and-errors.md) — reset observability safety policy, sanitized reset exception recording, and summary-only reset logs/metrics/spans.
- [Routing Artifact SSoT](./routing-artifact.md) — canonical matching and owner-artifact lifecycle.
- [Logging Policy SSoT](./logging-policy.md) — PSR-3 sink admission and enrichment.
- [Sensitive Data Redaction SSoT](./sensitive-data-redaction.md) — canonical shared redaction mechanics, summaries, hashing, and disclosure policy.
