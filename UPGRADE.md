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

# Upgrade Guide

This document contains migration notes between versions of the Coretsia monorepo.

## Policy (normative)

- Version source of truth is the monorepo git tag: `vMAJOR.MINOR.PATCH`.
- Per-package independent versions MUST NOT be used.
- Breaking changes in stable public API require a major version bump.
- The `0.x` development snapshot line does not provide stable API compatibility and may introduce breaking development-surface changes between minor releases.
- Deprecations follow: warn in N, remove in N+2.
- If an upgrade changes runtime behavior, shapes, invariants, determinism, or boundaries, the change MUST be reflected in SSoT docs under `docs/ssot/**`.

## Canonical invariants you must assume during upgrades

### 1) Config subtree rule (cemented)

`config/<name>.php` returns a subtree (no wrapper repeating the root key).

Runtime reads from global config under that root key (e.g. `foundation.container.*`).

If you previously relied on wrapper roots in config files, you must adjust your config files accordingly.

### 2) Managed Composer repositories (must not drift)

The root `composer.json` `repositories` block is managed only by:

```bash
composer sync:repos
```

During upgrades (or rebases), treat manual edits of the root `repositories` block as invalid and expect CI/pre-commit to fail on drift.

### 3) Lock determinism (must not drift)

The monorepo root `composer.lock` is committed. Consumer applications own their own `composer.lock`.
CI uses `composer install` and fails on root workspace lock drift.
If your upgrade changes dependencies, regenerate the affected lock intentionally and commit it where applicable.

### 4) Determinism & redaction baseline

Tooling/gates/artifacts must remain deterministic and must not leak secrets/PII.
Expect upgrades to reject:

- timestamps, absolute paths, env-specific bytes in artifacts/diagnostics
- raw `.env` values, tokens, Authorization/cookies/session ids, raw payloads, raw SQL

## Upgrading (checklist)

1. Pick the target tag

- Decide the target `vMAJOR.MINOR.PATCH` you upgrade to.

2. Read release notes

- Review `CHANGELOG.md` entries between your current tag and the target tag.

3. Review SSoT deltas

- Scan `docs/ssot/**` changes in that range, focusing on:
  - shapes / outcomes / invariants
  - config rules and reserved namespaces (e.g. `@*` directives policy if relevant)
  - runtime driver composition rules (if your app uses long-running runtimes)

4. Sync managed repositories (if needed)

```bash
composer sync:check
```

5. Install dependencies using locks

```bash
composer install
```

6. Run the canonical rails

```bash
composer ci
```

7. Search for deprecations

- Search your app for `@deprecated` usage and follow migration notes.
- Remember: removals happen in `N+2` by policy.

## v0.x development snapshots

The `0.x` line is a development snapshot line. These tags are useful for early package publication, integration testing, and external smoke checks, but they are not stable support lines.

### From v0.15.0 to v0.16.0

#### Compatibility

- No stable API compatibility guarantee is provided for `0.x` development snapshots.
- Existing consumer projects are not automatically updated with newly shipped Skeleton files. Review application bootstrap, target-local configuration, Composer requirements, and operational scripts where applicable.
- Rebuild existing Kernel runtime artifact generations and Routing artifacts using the upgraded code.

#### Application composition and action registration

Application-owned container definition providers may now be declared through `apps/providers.php`. Declare provider classes for each intended application target in their required execution order.

Application providers must implement `ContainerDefinitionProviderInterface` and use the existing declarative definition APIs. Runtime module selection remains independent of application provider declarations.

Remove the `handlers` member from every application-owned `http_app` configuration subtree, including empty registrations. The removed key is rejected by strict configuration validation.

Register invokable action services through declarative DI and admit them using:

```php
$definitions->tag(
    tag: ReservedTags::HTTP_APP_ACTION,
    serviceId: $actionServiceId,
    priority: 0,
    meta: [],
);
```

The action service id must exactly match the logical identifier returned by `RouteDefinition::handler()`.

Review custom `HandlerResolver` construction and declarative constructor definitions to supply the canonical Container and TagRegistry dependencies. Custom Kernel composition integrations must explicitly supply the authoritative application root to provider planning and runtime graph compilation.

See the [HTTP application dispatch policy](docs/ssot/http-app-dispatch.md) and [runtime container definitions policy](docs/ssot/runtime-container-definitions.md).

#### HTTP startup and preparation

Applications adopting the shipped classic SAPI transport must:

- Install an explicitly selected PSR-7/17 implementation and configure the matching target-local `http.factory` value.
- Set `enable_post_data_reading=0` before HTTP request execution.
- Use consistent Bootstrap Phase A inputs for artifact preparation and configured runtime startup.
- Preserve explicit module participation, factory readiness, and Routing artifact readiness checks in custom HTTP entrypoints.

The HTTP package default remains `external`. Applications adopting the Skeleton default must explicitly retain its Nyholm dependency and target-local factory selection.

When adopting the shipped preparation workflows, ensure their command-owning modules remain selected for the Console target. Review custom exclusions and workflow definitions together.

See the [Skeleton documentation](packages/applications/skeleton/README.md) for application setup, supported factory implementations, development serving, and deployment requirements.

#### Migration steps

1. Update Coretsia Composer dependencies to the `0.16` release line and refresh application lockfiles intentionally.
2. Update application provider declarations, action service registration, and affected custom composition integrations.
3. Review effective module selections and authorize DependencySync `apply` after `plan` and `review` when required.
4. Update HTTP entrypoints, factory configuration, and preparation workflows where applicable.
5. Rebuild Kernel runtime artifact generations, validate and compile Routing artifacts, and verify Kernel cache integrity for each affected target.
6. Verify application startup and HTTP execution, then restart or recycle affected long-running runtimes.
7. Run the applicable configuration, architecture, quality, security, and regression checks.

### From v0.14.0 to v0.15.0

#### Compatibility

- No stable API compatibility guarantee is provided for `0.x` development snapshots.
- Canonical presets now select the `platform.http-app` runtime module. Review custom module selections, target-local exclusions, and application dependencies.
- Custom `RouterInterface` implementations, direct HTTP Pipeline construction, middleware composition, and custom HTTP 405 exception mappings require review.
- Rebuild existing Kernel runtime artifact generations because effective module composition, configuration, and declarative container definitions have changed.

#### Module selection and dependency synchronization

The `platform.http-app` module requires `core.foundation`, `platform.errors`, `platform.http`, `platform.problem-details`, and `platform.routing`.

- Review effective module selections for every active application target.
- Explicitly exclude `platform.http-app` from targets that must retain HTTP behavior without application dispatch.
- Do not exclude any required runtime module while `platform.http-app` remains selected. If a target must exclude a required module, exclude HttpApp from that target as well.
- Use DependencySync `plan`, `review`, and `apply` when the required runtime package set changes.

Composer installation alone does not activate HttpApp. Concrete PSR-7/17 implementations, HTTP transport entrypoints, request construction, and response emission remain application or integration responsibilities.

#### Routing and HTTP composition contracts

Custom `RouterInterface` implementations must provide:

```php
public function allowedMethods(string $path, ?string $host = null): array;
```

Return a unique, byte-order-sorted list of explicitly declared methods across all matching route domains, including placeholder requirements. Invalid, non-canonical, reserved, and unmatched paths return an empty list. Do not introduce implicit HEAD or OPTIONS methods. Host-based matching remains unsupported; the host argument is unused. Enumeration must not mutate routing context or emit routing match observations.

Direct construction of the HTTP `Pipeline` now requires three additional explicit arguments: `guardedContinuation`, `protectedRequestAttributes`, and `protectRoutingInputs`.

To preserve ordinary Pipeline behavior outside HttpApp composition:

```php
new Pipeline($middleware, $terminal, false, [], false);
```

Custom composition code that directly calls the internal `HttpServiceFactory::pipeline()` method must supply the effective `ModulePlan` as its final argument. Prefer canonical HTTP provider wiring over direct use of internal factories.

When HttpApp is enabled, use canonical HTTP composition with the framework-owned matching and dispatch contributions and the exact outermost Problem Details middleware. Do not register these roles manually or through alternative service identities.

Review custom terminal `RequestHandlerInterface` bindings. With HttpApp enabled, matched application routes are handled by action dispatch, while ordinary application routing misses produce canonical 404 or 405 exceptions. Neither reaches the HTTP terminal handler. Reserved system paths continue through the existing downstream chain to HTTP-owned terminal behavior.

Applications relying on custom terminal handlers for application dispatch must either adopt HttpApp action registration or exclude `platform.http-app` from the affected target.

#### Application configuration and middleware

Configure application-owned invokable action services through declarative DI and register their logical action identifiers using `http_app.handlers`.

- Use `http_app.route_middleware` to admit explicitly registered route-specific middleware services.
- Declare their execution order through the `http_app_middleware` route metadata member.
- Review `http_app.arguments.*` and `http_app.response.*` policies before enabling application dispatch.

Middleware participating in guarded HttpApp execution may short-circuit without delegation. When delegating, it must invoke the downstream continuation at most once during its owning `process()` invocation and must not retain the continuation beyond that invocation. Retrying the continuation after a response or failure is forbidden.

After route matching, middleware must preserve the framework-owned routing handoff and the exact request method, encoded path, and host. Request rewriting must occur before matching and all applicable admission controls whose decisions depend on the rewritten inputs.

Ensure authorization executes before any middleware capable of returning protected route content, including response caches. Route-specific authorization cannot protect responses returned earlier by global middleware.

Ordinary HTTP composition without HttpApp retains its existing continuation and optional Problem Details behavior.

See the [HTTP application guide](docs/guides/http-app.md) and [HTTP application dispatch policy](docs/ssot/http-app-dispatch.md).

#### Error handling and observability

Custom exception mappers producing HTTP 405 descriptors must supply `extensions.allowed_methods` as a non-empty, unique, byte-order-sorted list containing only explicitly admitted methods: `GET`, `HEAD`, `POST`, `PUT`, `PATCH`, `DELETE`, `OPTIONS`, `TRACE`, and `CONNECT`.

The canonical Problem Details boundary rejects missing or invalid method metadata and selects a safe emergency HTTP 500 response without an `Allow` header. If transport response construction fails, the original Throwable is preserved.

Review observability integrations for the new `http.action` span, `http.action_total` and `http.action_duration_ms` metrics, and `http.action.completed` log event.

Action observations are independent of routing match and finalized HTTP request observations. Their signal families are independently configurable under `http_app.tracing`, `http_app.metrics`, and `http_app.logging`.

#### Migration steps

1. Update Coretsia Composer dependencies to the `0.15` release line and refresh application lockfiles intentionally.
2. Review effective module selections and run DependencySync `plan` and `review` before authorizing `apply` when required.
3. Update custom router implementations, Pipeline construction, HTTP composition, terminal handler integrations, and 405 exception mappings where applicable.
4. Configure application handlers and route-specific middleware where HttpApp dispatch is required. Review middleware continuation, request rewriting, and authorization ordering.
5. Rebuild Kernel artifact generations and validate and compile route artifacts for the intended Routing-enabled HTTP targets.
6. Verify Kernel cache integrity and HTTP entrypoint readiness, then restart or recycle affected long-running runtimes.
7. Run the applicable configuration, architecture, quality, security, and regression checks.

### From v0.13.0 to v0.14.0

#### Compatibility

- No stable API compatibility guarantee is provided for `0.x` development snapshots.
- Introduced `coretsia/platform-routing` with deterministic route compilation, immutable route groups, and artifact-only runtime matching.
- Extended HTTP runtime behavior with system endpoints, maintenance mode, request identity, response hardening, HTTPS redirects, and guarded development diagnostics.
- Updated Kernel and HTTP context dependencies to use contracts-level context ports.
- Rebuild existing Kernel runtime artifact generations because configuration payloads, fingerprint inputs, runtime seeds, and declarative container definitions have changed.
- Package installation or module selection alone does not provide application route dispatch, controller resolution, or executable HTTP transport entrypoints.

#### Routing runtime and module selection

The new `platform.routing` runtime module requires `core.foundation`, `core.kernel`, and `platform.redaction`. Existing canonical preset roots do not automatically select Routing.

- Enable `platform.routing` and the required route-contributing modules in each intended Web or API target.
- Enable `platform.cli` and `platform.routing` in the effective Console ModulePlan when using Routing CLI commands.
- Review custom presets, target-local module overrides, and effective dependency closures. Use DependencySync `plan`, `review`, and `apply` when additional runtime packages are required.

HTTP and Routing remain independent runtime packages without direct dependencies on each other.

#### Route providers and matching behavior

Register `RouteProviderInterface` implementations through the canonical `routing.route_provider` DI tag.

Matching follows TagRegistry ordering and the exact declaration order emitted by each provider. Do not sort routes by name unless that order is the intended matching precedence.

Review existing declarations for:

- canonical static and named-placeholder path segments;
- supported placeholder requirements and case-sensitive HTTP methods;
- duplicate provider identities, route names, and equivalent matching domains;
- unsupported defaults, wildcard segments, optional segments, and arbitrary regular expressions;
- intersections with canonical reserved system endpoint domains.

Grouped declarations must be flattened into ordinary `RouteDefinition` descriptors before crossing the provider contract boundary.

Runtime matching does not perform percent decoding, implicit path aliasing, automatic GET-to-HEAD fallback, or handler invocation.

Use stable logical route and handler identifiers. Exclude request-derived values, credentials, raw environment-derived values, private customer data, and unsafe filesystem path metadata. Successful redaction validation does not establish safe declaration provenance.

See [Routing artifact policy](docs/ssot/routing-artifact.md) and [Routing guide](docs/guides/routing.md).

#### Artifact preparation and runtime readiness

Rebuild Kernel artifact generations using the upgraded code. The `config@1`, `container@1`, and `artifact-generation@1` schema versions remain unchanged, but previously generated artifacts must not be reused.

For a Routing-enabled Web target:

```bash
php coretsia config:compile --target=web
php coretsia routes:validate --app=web
php coretsia routes:compile --app=web
php coretsia cache:verify --target=web
```

Use the corresponding `api` target values for API deployments.

- `routes:validate` performs read-only source validation.
- `routes:compile` validates and atomically publishes the target-local `routes.php` artifact.
- Both commands support the CLI-global `--format=json` option and use exit code `0` for success or `1` for failure.
- Routing owns `routes.php` and `routes.lock` independently of Kernel immutable generations. Kernel compilation and cache verification do not produce or verify route artifacts.
- Deployment tooling must prepare the intended route artifact using the correct environment, effective configuration, and module selection before runtime startup.

Custom HTTP entrypoints must enforce canonical module, runtime driver, PSR-17 factory, and conditional Routing readiness checks before executable pipeline construction or UnitOfWork execution.

Restart or recycle affected long-running runtimes after artifact publication. Existing routers retain their immutable route tables without runtime reloading.

Custom runtime container composition must provide the canonical Kernel-owned `RuntimeDiagnosticsInput`. Custom source-host integrations may use `KernelOpsHostBooter::bootForTarget()`; the existing `boot()` entrypoint retains its Console behavior.

#### Context access and mutation

Replace concrete `ContextStore` dependencies in runtime consumers with the contracts-level ports:

- `ContextAccessorInterface` for permitted reads;
- `ContextWriterInterface` for authorized `set()` and `remove()` operations.

Both ports resolve to the same shared Foundation-owned context storage.

Update affected constructor arguments, service definitions, decorators, and test fixtures:

- `KernelRuntime` and `RequestContextMiddleware` consume `ContextWriterInterface`.
- `RequestIdPolicy` consumes `ContextWriterInterface` followed by `ContextAccessorInterface`.
- `CompiledRouter` owns `PATH_TEMPLATE` mutation through `ContextWriterInterface`.

Custom HTTP middleware and terminal handlers must not mutate `PATH_TEMPLATE` or overwrite selected request identity values. Port availability does not grant semantic ownership of arbitrary context keys.

Foundation storage, structural validation, Kernel UnitOfWork lifecycle, and reset orchestration remain authoritative.

#### HTTP runtime behavior and configuration

Review custom HTTP middleware, terminal handlers, service bindings, and configuration against the following changes:

- System endpoints now provide canonical responses for `GET /`, `GET /ping`, `GET /_alive`, and `GET /error`. Reserved health and metrics endpoints return HTTP 501 when no owning integration produces a response.
- `http.request_id` is disabled by default and remains independent of Kernel correlation identity. Enable upstream acceptance only behind a trusted ingress boundary. Custom `HttpKernel` and `HttpResponseFinalizer` construction must share the mandatory `RequestIdPolicy` instance.
- `http.security_headers` is disabled by default. Configured non-empty headers are applied during final response processing and replace existing values case-insensitively.
- `http.https_redirect` is disabled by default. Enabling redirects requires an explicit `target_authority`, an appropriate method allowlist, and trusted proxy configuration where applicable. HTTPS redirect middleware executes at priority `850`.
- `http.maintenance.enabled` controls middleware participation and is enabled by default. Maintenance middleware executes at priority `900`, returns HTTP 503 while maintenance is active, and preserves exact `/_alive` bypass.
- HTTP now requires the canonical Redaction module and PSR clock interface. Review custom module definitions and Composer requirements.

Maintenance state is shared across participating HTTP targets through the application-root-relative `var/maintenance/` directory. Ensure HTTP runtimes and maintenance CLI processes use the same authoritative application root and appropriate filesystem permissions.

```bash
php coretsia maintenance:enable
php coretsia maintenance:status --format=json
php coretsia maintenance:disable
```

Maintenance transitions do not require artifact recompilation, container rebuilding, or suspension of CLI and Worker execution. Keep private operational data out of public maintenance messages.

#### Guarded development diagnostics

Development diagnostics remain disabled by default through `http.debug.endpoints.enabled=false`.

Enabling diagnostics requires:

- an authoritative frozen application environment of exactly `local` or `dev`;
- explicit Problem Details module selection;
- exact IPv4 or IPv6 addresses in `http.debug.allowlist`;
- a valid token digest in `http.debug.token_sha256`;
- explicit operation selection through `http.debug.paths.enabled`;
- authorized configuration key prefixes through `http.debug.config.allowlist` for configuration diagnostics.

Configure trusted proxy handling where applicable. Generate debug tokens from 32 cryptographically secure random bytes encoded as 64 lowercase hexadecimal characters. Store only the SHA-256 digest and supply the raw token through `X-Debug-Token`.

Do not enable development diagnostics in production or expose debug credentials through output, logs, or artifacts.

#### Observability and platform integration

Review custom tracing, metrics, and logging integrations for Routing match observations and new HTTP decision events.

Routing tracing, metrics, and diagnostic logging are enabled by default and independently configurable under `routing.*`. Validated route templates may appear in permitted tracing and logging fields but must not be used as metric labels.

Native Windows Composer executable discovery now supports `COMPOSER_BINARY`, `PATH`, and `PATHEXT`, including supported PHP scripts and standard launchers. Exact argv execution and existing POSIX behavior remain unchanged.

#### Migration steps

1. Update Coretsia Composer dependencies to the `0.14` release line and refresh application lockfiles intentionally.
2. Review application targets, presets, module overrides, and runtime dependencies. Run DependencySync `plan` and `review` before authorizing `apply` when required.
3. Update custom context dependencies, HTTP policy construction, and runtime container composition.
4. Review route declarations, reserved endpoint ownership, middleware ordering, and optional HTTP security and diagnostics configuration.
5. Rebuild Kernel artifact generations and prepare route artifacts for every Routing-enabled Web or API target.
6. Run Kernel cache verification independently of Routing artifact preparation.
7. Verify HTTP entrypoint readiness and restart or recycle affected long-running runtimes.
8. Run the applicable configuration, architecture, quality, security, and regression checks, including sequential request isolation for long-running HTTP integrations.

### From v0.12.0 to v0.13.0

#### Compatibility

- No stable API compatibility guarantee is provided for `0.x` development snapshots.
- Introduced the `coretsia/platform-http` runtime package with PSR-15 middleware execution, Kernel-owned HTTP UnitOfWork lifecycle, and explicit PSR-17 factory selection.
- Canonical mode presets now select HTTP and Problem Details modules. Review custom presets, target-local module overrides, Composer dependencies, and HTTP service bindings.
- Package installation or module selection alone does not provide an executable HTTP transport entrypoint.

#### HTTP runtime and module selection

The new `platform.http` runtime module requires `core.foundation` and `core.kernel`.

Canonical `micro`, `express`, `hybrid`, and `enterprise` presets now select `platform.http` and `platform.problem-details`. The effective module dependency closure also includes the existing error-handling and redaction dependencies.

Composer package installation does not automatically activate runtime modules. Required runtime packages remain subject to explicit DependencySync `plan`, `review`, and `apply` operations.

#### PSR-17 factory configuration

The `http.factory` configuration key explicitly selects the PSR-17 implementation:

- `external`: application-provided `ResponseFactoryInterface` and `StreamFactoryInterface` bindings; default.
- `nyholm`: `Nyholm\Psr7\Factory\Psr17Factory`.
- `guzzlehttp`: `GuzzleHttp\Psr7\HttpFactory`.
- `laminas`: `Laminas\Diactoros\ResponseFactory` and `Laminas\Diactoros\StreamFactory`.
- `slim`: `Slim\Psr7\Factory\ResponseFactory` and `Slim\Psr7\Factory\StreamFactory`.

Concrete PSR-7/17 implementations must be installed explicitly by the consuming application. The HTTP package does not install, discover, or automatically select an implementation.

For `http.factory='external'`, configure both required PSR-17 services through canonical declarative dependency injection.

Missing, incompatible, or incorrectly selected factory services cause deterministic HTTP readiness failure without falling back to another installed implementation.

#### HTTP middleware and request processing

The `http` configuration root provides strictly validated middleware slots and request-processing options.

- Middleware is registered through canonical DI tags or explicitly configured middleware service ids.
- Request-phase middleware executes in deterministic order, with response decorators applied to returned responses, including applicable early short-circuit responses.
- Request body-size verification uses `http.request.max_body_bytes`, defaulting to `1048576`.
- JSON parsing uses `http.request.json.enabled=true` and `http.request.json.max_depth=32` by default.
- Trusted proxy and trusted host enforcement are disabled by default and require explicit configuration.
- Request context enrichment, tracing, metrics, correlation response headers, and access logging are enabled by default.

Consuming HTTP entrypoints must supply complete unread non-seekable request body streams. Previously consumed bytes cannot be recovered by the HTTP runtime.

Explicitly selected Problem Details middleware provides the outermost HTTP error boundary. Without compatible error-rendering middleware, HTTP-owned exceptions remain Throwables.

#### HTTP runtime readiness and transport integration

Applications implementing HTTP entrypoints must validate the selected HTTP module, runtime driver configuration, and final effective PSR-17 bindings before constructing the executable HTTP pipeline or beginning an HTTP UnitOfWork.

The runtime does not provide a production SAPI front controller, HTTP response emitter, application router, or system endpoint dispatcher.

Transport-specific request construction, response emission, and adapter readiness remain application or integration responsibilities.

#### Migration steps

1. Update Coretsia Composer dependencies to the `0.13` release line and refresh application lockfiles intentionally.
2. Review canonical presets, custom module selections, and target-local overrides for the new HTTP and Problem Details modules.
3. Install a compatible PSR-7/17 implementation when enabling executable HTTP runtime integration.
4. Configure `http.factory` explicitly or provide both required PSR-17 bindings when using the default `external` selection.
5. Review `http.*` middleware, proxy, host, request body, JSON parsing, correlation, and observability configuration.
6. Ensure custom HTTP entrypoints validate runtime readiness before HTTP pipeline construction and UnitOfWork execution.
7. Run DependencySync `plan` and `review` before authorizing `apply` when runtime package requirements change.
8. Run the applicable configuration, architecture, quality, security, and regression checks.

### From v0.11.0 to v0.12.0

#### Compatibility

- No stable API compatibility guarantee is provided for `0.x` development snapshots.
- Framework Composer requirements, Bootstrap Phase A source resolution, and application dependency synchronization have changed.
- Review applications relying on Framework-installed CLI or Logging packages, explicit DependencySync `--target` arguments, or temporary apply-time preset overrides.
- Existing Kernel UnitOfWork, Context, reset, runtime ModulePlan, and deterministic CLI output contracts remain independent of Composer synchronization.

#### Framework installation and configuration

`coretsia/framework` now requires only PHP and `coretsia/core-kernel`. CLI, Logging, and other runtime packages are installed through explicit DependencySync operations according to effective module selection.

Canonical presets continue to select their configured runtime modules, including CLI and Logging in `micro`. Composer installation alone does not activate runtime modules.

Application membership is now configuration-owned through `activeTargets` in `config/app.php` or `CORETSIA_BOOT_ACTIVE_TARGETS` in dotenv.

- Absent `activeTargets` defaults to `['web']`; an explicit empty list is invalid.
- Target-local presets and module overrides support canonical dotenv JSON maps.
- Structured maps merge per target and per field; explicit empty lists clear individual overrides.
- Application environment selection is frozen per resolution attempt.
- Invalid bootstrap keys, malformed values, duplicate JSON keys, and invalid ModuleIds fail closed.

Review existing bootstrap configuration and environment overlays before upgrading.

#### Dependency synchronization

The canonical Skeleton commands are:

```bash
php coretsia plan
php coretsia review
php coretsia apply
```

These operations work before the normal CLI runtime is installed.

DependencySync no longer accepts `--target`. Temporary `--preset=<target>=<preset>` overrides are supported only by `plan` and `review`, not `apply`.

Effectful synchronization uses configuration-owned application membership and presets. Locked replanning and fresh-process verification detect installation-relevant configuration changes before accepting an approved installation state.

Existing Composer ownership, authorization, recovery, and deterministic JSON output contracts remain unchanged.

#### New runtime packages

- **Tracing:** `coretsia/platform-tracing` provides explicit W3C `traceparent` propagation. It does not automatically record spans, generate identifiers, export traces, or provide HTTP tracing middleware. `tracestate` preservation is limited to byte-identical propagation within the same carrier.
- **Metrics:** `coretsia/platform-metrics` provides a noop-safe meter and renderer with strict label validation. It does not record, aggregate, export, or expose metrics.
- **Problem Details:** `coretsia/platform-problem-details` provides deterministic RFC 9457 rendering and PSR-15 error middleware. Integration requires a compatible HTTP runtime and response factories; package installation does not activate an HTTP pipeline.

All three packages require explicit runtime module selection. Review custom presets, module dependencies, and DI integrations before enabling them.

#### Migration steps

1. Update Coretsia Composer dependencies to the `0.12` release line and refresh application lockfiles intentionally.
2. Review Framework installation assumptions, custom presets, and physical runtime package requirements.
3. Configure `activeTargets` and target-local overrides through `config/app.php` or canonical dotenv inputs.
4. Remove DependencySync `--target` arguments and apply-time `--preset` overrides.
5. Run `php coretsia plan` and `php coretsia review` before authorizing `php coretsia apply`.
6. Review tracing, metrics, and Problem Details integrations without assuming automatic recording, exporting, or HTTP middleware activation.
7. Run the applicable configuration, architecture, quality, security, and regression checks.

### From v0.10.0 to v0.11.0

#### Compatibility

- No stable API compatibility guarantee is provided for `0.x` development snapshots.
- The new `platform.logging` runtime module provides active PSR-3 structured logging by default, replacing the effective Foundation `NoopLogger` binding in enabled canonical presets.
- Existing `Psr\Log\LoggerInterface` consumers do not need to depend on or construct the concrete `StreamLogger`.
- Normal CLI output formats, public error codes, exit codes, and Kernel UnitOfWork semantics remain unchanged. Structured diagnostic records may now appear on STDERR independently of command STDOUT.
- Review custom module presets, LoggerInterface bindings, logging producers, and tests that assume successful CLI execution always produces empty STDERR.

#### Installation and module selection

`coretsia/framework` now directly requires `coretsia/platform-logging` alongside Kernel and CLI.

All canonical presets (`micro`, `express`, `hybrid`, `enterprise`) select `platform.logging` by default. The module requires `core.foundation`, `core.kernel`, and `platform.redaction`.

Review custom presets and target-local module overrides:

- `platform.logging` must be physically installed wherever selected; missing required modules fail closed.
- Use target-local `moduleOverrides.exclude` to disable Logging for a specific application target without removing its Composer package.
- Excluding Logging does not disable Redaction when another enabled module still requires it.
- Composer installation does not automatically enable runtime modules. Additional dependencies remain subject to explicit DependencySync `plan`, `review`, and `apply` operations.

#### Logging configuration

The `logging` configuration root provides these defaults:

- `logging.driver`: `stream` by default.
- `logging.file.path`: `''` by default.
- `logging.file.name`: `app` by default.
- `logging.level`: `info` by default.
- `logging.max_record_bytes`: `65536` by default.
- `logging.service_name`: `auto` by default.
- `logging.format`: `jsonl` by default.

Supported drivers are:

- `stream`: writes structured records to fixed `php://stderr`.
- `file`: writes append-only daily UTC files to an explicitly configured, existing absolute local directory.
- `null`: selects Foundation `NoopLogger`; this is the literal string `'null'`, not PHP `null`.

Supported formats are `jsonl` and `logfmt`. File names follow `{app_target}-{file.name}-{YYYY-MM-DD}.{format}`, using the canonical application target and UTC date.

Configuration is strictly validated. Unknown keys, unsupported drivers, invalid file paths, and malformed values fail deterministically rather than silently selecting `NoopLogger`.

File retention, archival, directory provisioning, filesystem permissions, and storage quotas remain deployment responsibilities.

#### Logging security and CLI behavior

Logging uses canonical UnitOfWork correlation enrichment, bounded operational records, mandatory shared redaction, and the new contracts-level `SensitiveKeyClassifierInterface` backed by the existing Redaction implementation.

Producers must use safe static event identifiers and explicitly admitted operational context fields. Raw exception messages, request payloads, credentials, arbitrary context values, and sensitive key paths are not valid logging inputs.

Runtime record-processing and destination I/O failures are isolated from application execution; invalid configuration and invalid PSR-3 levels remain explicit errors. File writes use nonblocking locks, but partial-write recovery, universal multi-process atomicity, and durable filesystem synchronization are not guaranteed.

Normal CLI commands retain their output contracts while default Logging may emit structured records to STDERR. The ultra-early `doctor` execution boundary remains unchanged.

The Skeleton project-root launcher also routes `php coretsia plan`, `review`, and `apply` directly to the existing dependency synchronization adapter before normal CLI host boot. Only `apply` may perform explicitly authorized Composer effects.

#### Migration steps

1. Update Coretsia Composer dependencies to `v0.11.0` and refresh the application lockfile intentionally.
2. Verify Logging installation, custom presets, and target-local module overrides. Use `moduleOverrides.exclude` or `logging.driver='null'` where logging must remain disabled.
3. Review `logging.*` configuration. For file mode, provision a trusted local directory and configure deployment-owned retention and permissions.
4. Review custom logging producers and CLI STDERR expectations. Preserve safe operational fields, mandatory shared redaction, and separation between command output and diagnostic logging.
5. Run explicit DependencySync operations where module requirements change, then execute the applicable configuration, architecture, quality, security, and regression checks.

### From v0.9.1 to v0.10.0

#### Compatibility

- No stable API compatibility guarantee is provided for `0.x` development snapshots.
- Normal CLI Throwable normalization now uses the canonical `ErrorHandlerInterface` provided by the new `platform.errors` runtime module.
- Applications with custom CLI error handling, exception mappers, DI bindings, module selections, or dependency synchronization policies must review their integrations.
- The public `ErrorHandlerInterface` signature and canonical `ErrorDescriptor` field set remain unchanged.
- Existing CLI public error codes, output formats, command behavior, suggestions, exit codes, and Kernel UnitOfWork semantics remain unchanged.

#### Installation and module selection

The new `coretsia/platform-errors` package is installed transitively through `coretsia/platform-cli`. The `coretsia/framework` metapackage retains its direct Kernel and CLI requirements.

Runtime module dependencies are:

```text
platform.cli
    -> core.kernel
    -> platform.errors
    -> platform.redaction

platform.errors
    -> core.foundation
    -> platform.redaction
```

The default `micro` Console `ModulePlan` includes:

```text
core.foundation
core.kernel
platform.cli
platform.errors
platform.redaction
```

Canonical preset roots remain unchanged. `platform.errors` is selected transitively whenever `platform.cli` is enabled, including applicable `express`, `hybrid`, and `enterprise` configurations.

Review custom presets and target-local module overrides:

- Missing or explicitly excluded `platform.errors` causes selected CLI module composition to fail closed.
- Composer package installation does not automatically enable runtime modules.
- Additional physical dependencies remain subject to explicit DependencySync `plan`, `review`, and `apply` operations.
- Do not manually modify DependencySync-managed `lastAppliedRequire` state or introduce implicit Composer synchronization during application boot.

#### CLI error handling

`CliApplication` consumes the contracts-level `ErrorHandlerInterface`. CLI-specific classification is provided by `CliExceptionMapper`, registered through the existing `error.mapper` tag with priority `100` and empty metadata.

Custom exception mappers must implement `ExceptionMapperInterface`, use canonical tag registration, and preserve Foundation `TagRegistry` ordering. The first non-null `ErrorDescriptor` wins; the default fallback remains outside tagged discovery.

The canonical fallback is `CORETSIA_UNHANDLED_EXCEPTION` with message `Unhandled exception.`. CLI-owned `ExceptionRenderer` preserves the public presentation:

```text
CORETSIA_CLI_INTERNAL_ERROR
Internal CLI error.
```

Applications must not register competing global error handlers or implement duplicate mapper discovery and fallback pipelines. Normal CLI output, suggestions, and exit-code behavior remain unchanged. The ultra-early `doctor` boundary remains independent.

#### ErrorDescriptor, redaction, and reporting

`ErrorDescriptor::fromArray(array $payload): self` provides strict reconstruction of the existing canonical descriptor shape. Invalid payloads fail with the fixed safe message `Invalid error descriptor payload.`.

The canonical handler applies mandatory shared redaction through `SensitiveDataRedactorInterface` before descriptor reconstruction. Mapper, redaction, and reconstruction failures select a fixed safe fallback without exposing raw Throwable details.

The new `errors` configuration root controls optional reporting:

- `errors.reporting.enabled`: `false` by default.
- `errors.reporting.min_severity`: `info` by default.
- `errors.reporting.exclude_codes`: `[]` by default.
- `errors.reporting.sample_rate`: `10000` by default, using integer basis points from `0` to `10000`.
- `errors.reporting.mapper_failures.enabled`: `false` by default.

Reporting filters do not affect exception mapping, mandatory redaction, or fallback selection. Redaction cannot be disabled through configuration.

Kernel UnitOfWork, Context, reset, HTTP presentation, and Worker task settlement boundaries remain unchanged.

#### Migration steps

1. Review the `v0.10.0` release notes, update Coretsia Composer dependencies to the target release line, and refresh the application lock intentionally.
2. Verify custom presets, module manifests, and target-local overrides include the transitive `platform.errors` dependency wherever `platform.cli` is selected.
3. Migrate custom CLI error handling to `ErrorHandlerInterface` and register custom exception classifiers through the canonical `error.mapper` tag.
4. Review descriptor reconstruction, safe error-message derivation, and the `errors` reporting configuration. Preserve mandatory shared redaction.
5. Run the canonical configuration, architecture, quality, and test checks appropriate to the upgraded application.

### From v0.8.0 to v0.9.0

#### Compatibility

- No stable API compatibility guarantee is provided for `0.x` development snapshots.
- The CLI runtime, command registration, configuration schema, bootstrap entrypoints, and runtime module dependencies have changed.
- Applications and packages using the previous standalone CLI runtime must migrate to the canonical Kernel-integrated command runtime.

#### CLI installation and module selection

The `coretsia/framework` metapackage now directly requires:

```text
coretsia/core-kernel
coretsia/platform-cli
```

`coretsia/platform-cli` directly requires `coretsia/platform-redaction`, so the Redaction package is installed through the CLI Composer dependency closure.

Canonical Kernel presets select `platform.cli` as a runtime module. The default `micro` preset includes CLI selection without requiring an application-owned preset override.

Review custom presets and target-specific module overrides:

- `platform.cli` must be enabled in the resolved Console `ModulePlan` for normal CLI execution.
- Explicitly excluding `platform.cli` from the Console target causes normal CLI host boot to fail closed.
- Selecting `platform.cli` resolves its declared `core.kernel` and `platform.redaction` module requirements through Kernel.
- Installing a Composer package does not automatically enable its runtime module.
- Additional mode-required packages remain managed through explicit Kernel DependencySync `plan`, `review`, and `apply` operations.

Do not add preset-specific Composer metapackages or perform dependency synchronization during runtime boot.

#### CLI entrypoints

The canonical public executable name is:

```text
coretsia
```

From the monorepo root:

```bash
php coretsia list
php coretsia doctor
php coretsia config:validate --target=web
```

From a Composer-installed Coretsia Skeleton project root:

```bash
php coretsia list
php coretsia doctor
php coretsia config:validate --target=web
```

Direct Composer binary invocation is also supported:

```bash
php vendor/bin/coretsia list
```

On supported Unix environments, the Composer binary may be invoked directly:

```bash
vendor/bin/coretsia list
```

The repository-root wrapper, Skeleton project-root wrapper, and Composer binary proxy all delegate to the same packaged CLI implementation.

The previous `tools/bin/coretsia` repository launcher has been removed. Replace direct references to that path with the canonical repository-root `php coretsia` invocation.

The Skeleton wrapper performs delegation only. It does not parse commands, load application configuration, boot Kernel, or construct a command catalog.

#### Command registration and execution

The previous `cli.commands` list of command class names is no longer supported.

Commands must be registered as container services through their enabled owner-package providers and contributed using the Foundation `cli.command` tag.

Each tagged command must:

- implement `Coretsia\Contracts\Cli\Command\CommandInterface`;
- use its exact command-class FQCN as the service id;
- declare typed public constants `NAME`, `SUMMARY`, `GROUP`, `HIDDEN`, `ARGUMENTS`, and `OPTIONS`;
- provide tag metadata with exactly `name`, `summary`, `group`, `hidden`, `arguments`, and `options`;
- use actual tag priority `0`, without a `priority` metadata field;
- return a portable integer exit code in `0..255` from `run()`.

The names `doctor`, `help`, and `list` are reserved for built-in commands.

Do not instantiate command classes directly as part of command discovery. The CLI catalog reads validated metadata without constructing services and resolves only the selected command during dispatch.

Owner packages remain responsible for constructor dependencies, argument and option declarations, domain validation, and command behavior. External package commands consume contracts-level CLI input and output interfaces without depending on concrete `platform/cli` implementation classes.

Worker commands use this same generic registration and dispatch mechanism. They are available only when their contributing provider is enabled in the Console operations-host module plan.

#### CLI configuration

The `cli` configuration root now uses the following defaults:

```php
return [
    'commands' => [
        'overrides' => [],
    ],
    'output' => [
        'format_default' => 'adaptive',
        'adaptive' => [
            'interactive' => 'table',
            'non_interactive' => 'plain',
        ],
        'color_default' => 'auto',
        'table' => [
            'max_width' => 120,
        ],
    ],
];
```

Remove previous configuration entries:

```text
cli.commands (FQCN list)
cli.output.format
cli.output.redaction.enabled
```

Use `cli.commands.overrides` only for existing command catalog presentation fields:

```text
summary
hidden
group
```

Command identity, service id, argument descriptors, and option descriptors are not configurable through these overrides.

Use `cli.output.format_default` with `adaptive`, `json`, `table`, or `plain`.

The `adaptive` policy selects the configured interactive or non-interactive format from detected stdout capabilities.

Use `cli.output.color_default` with `auto`, `always`, or `never`. JSON output always remains ANSI-free.

CLI-global `--format` and `--color` options override their respective configured defaults and are not passed to owner-package commands.

Redaction, Kernel UnitOfWork, reset, and observability do not expose CLI configuration enable/disable switches.

Configuration loading, merging, and validation remain Kernel-owned. Do not recreate a CLI-local config loader.

#### Kernel operations and command lifecycle

The following built-in commands require an explicit application target:

```text
debug:modules --target=<target>
config:validate --target=<target>
config:debug --target=<target>
config:compile --target=<target>
config:hash --target=<target>
cache:verify --target=<target>
```

Supported targets are `web`, `api`, `console`, and `worker`.

Do not use `--mode` or `--preset` to override Kernel operation preset selection. Kernel resolves the effective preset from target-specific configuration, global preset configuration, and the configured default.

Built-in operations consume `KernelOpsInterface` and render safe Kernel-owned results. They do not read generated artifact internals directly.

Normal CLI execution boots the canonical Console source operations host. Console-host configuration validation occurs before command dispatch and before a requested Kernel operation can run. A Console-host bootstrap failure cannot be bypassed by `config:validate` for another target.

Every dispatched normal command runs inside exactly one Kernel CLI UnitOfWork. Kernel owns context writes, hooks, and reset orchestration.

The exact `coretsia doctor` invocation is the ultra-early exception and does not require the Kernel operations host or a UnitOfWork.

#### Output, errors, and security

Commands must emit user-facing output through `OutputInterface` rather than writing directly to stdout or stderr.

CLI output is buffered per invocation, normalized, redacted through the shared `SensitiveDataRedactorInterface`, formatted once, and emitted through the canonical console writer.

The output formats are:

```text
adaptive
json
table
plain
```

JSON output uses the stable `coretsia.cli-output@1` envelope. Consumers parsing previous CLI text or JSON output should update their parsers to the new deterministic output contract.

Built-in Kernel operation exit codes are:

```text
0  successful operation
1  invalid input, invalid configuration, or handled operation failure
2  cache:verify dirty
3  cache:verify invalid
```

External package commands retain responsibility for their domain-specific valid exit codes.

CLI bootstrap, command input, metadata, rendering, and uncaught execution failures use stable error codes and safe reason tokens. Do not depend on previous exception classes, raw Throwable messages, stack traces, or filesystem paths in CLI diagnostics.

Shared redaction is mandatory for normal CLI output. Remove any application or tooling assumptions that redaction can be disabled through `cli.output.redaction.enabled`.

Kernel operation results remain safe by construction. Shared redaction is defense in depth and does not authorize disclosure of raw configuration, environment values, credentials, artifacts, or sensitive runtime data.

CLI observability failures must not change command execution, exit codes, or Kernel UnitOfWork failure precedence.

### From v0.7.0 to v0.8.0

#### Compatibility

- No stable API compatibility guarantee is provided for `0.x` development snapshots.
- This release introduces new Kernel mode, module selection, application dependency synchronization, source-host operations, and sensitive-data redaction boundaries.
- Review custom mode preset sources, module planning integrations, runtime package metadata, and diagnostic/output consumers that depend on previous development-surface behavior.

#### Mode presets and module selection

Kernel mode resolution now separates the two canonical phases:

- Phase A resolves namespace-bound mode policy and per-target module overrides into an immutable `ModuleSelection`.
- Phase B resolves installed Composer module metadata and the selected module policy into a deterministic `ModulePlan`.

The legacy preset selection model is replaced by the required/modules policy.

Review custom mode preset sources and integrations that construct or inspect mode selection state.

Canonical framework presets and owner-defined custom presets must follow their explicit namespace and ownership rules. Custom preset names must not redefine canonical framework preset identities.

Module selection and module planning are distinct boundaries. Do not infer application module selection solely from installed Composer packages or reconstruct `ModulePlan` directly from preset source data.

#### Application dependency synchronization

Consumer application dependency synchronization is now an explicit Kernel-owned operation separate from runtime boot.

The shipped consumer adapter supports:

```bash
php bin/dependency-sync.php plan --target=web
php bin/dependency-sync.php review --target=web
php bin/dependency-sync.php apply --target=web
```

Replace `web` with the intended application target. Multiple targets may be selected explicitly through repeated `--target` options.

- `plan` computes installation requirements without performing synchronization.
- `review` validates the proposed synchronization without intentionally changing Composer state.
- `apply` performs authorized Composer effects and verifies the resulting installed state.

Dependency synchronization uses a versioned release installation catalog to resolve runtime module identities to Composer packages.

The physical Composer dependency union is project-wide, but module selection, exclusions, and runtime conflicts remain target-local.

Only explicitly tracked DependencySync-managed Coretsia root requirements may be reconciled automatically. Project-owned Coretsia requirements and protected third-party roots retain their ownership.

Composer scripts, plugins, broad dependency updates, and installed-vendor repair require their respective explicit authorizations.

Effectful synchronization uses project locking, durable recovery records, and fresh-process installed verification. A failed Composer operation is not guaranteed to roll back `composer.json`, `composer.lock`, and `vendor/` atomically.

Do not invoke dependency synchronization during HTTP, CLI application, Worker, or other runtime boot.

#### Kernel source-host operations

Kernel now exposes explicit-target source-host operations for configuration, cache, and module workflows.

The new contracts include:

```text
KernelOpsInterface
KernelOpsRequest
OpsResult
KernelOpsFailedException
```

Source-host operations reuse canonical bootstrap, mode and module resolution, configuration loading, fingerprinting, artifact compilation, and cache verification pipelines.

They do not require an existing generated runtime artifact generation.

Integrations that previously assembled equivalent source-host operations directly from internal Kernel services should review the new public boundary.

Operations must preserve explicit application-target selection, safe deterministic result shapes, and the existing context and UnitOfWork ownership rules.

Kernel source-host services are not substitutes for compiled runtime service definitions.

#### Mode preset PHP source output

Synchronous ordinary PHP output produced while loading mode preset sources is now contained and discarded.

Mode preset sources must not rely on `echo`, `print`, or other ordinary PHP output reaching a caller-owned output buffer or transport.

Source loading remains a trusted PHP execution boundary, not an execution sandbox.

Source execution and output-buffer cleanup failures retain the existing generic invalid-source failure boundary without exposing captured output.

Direct stream writes, process termination, deferred output, and arbitrary output-buffer manipulation remain outside the ordinary output-containment guarantee.

#### Sensitive-data redaction

The new shared runtime package is:

```text
coretsia/platform-redaction
```

Its runtime module identity is:

```text
platform.redaction
```

The module requires `core.foundation` and is not automatically enabled merely because its Composer package is installed.

Eligible consumers requiring shared sensitive-data redaction must explicitly select the module through their owning runtime module policy and use the contracts-level `SensitiveDataRedactorInterface`.

Direct known-sensitive string values use `redactValue()` with an explicit `RedactionKind` and `RedactionContext`.

Recursive json-like diagnostic/output values use `redactJsonLike()` where the destination owner permits the shared redaction boundary.

Unclassified values may remain unchanged. A classifier non-match is not evidence of diagnostic safety; known-sensitive values still require explicit classification, omission, or owner-owned safe derivation.

`Placeholder` is the default disclosure mode. `Length`, `Hash`, and `HashAndLength` require explicit owner approval for the metadata disclosed.

One recursive redaction operation applies the same selected disclosure mode to every sensitive branch it replaces.

For boundaries with heterogeneous disclosure requirements, prefer omission or `Placeholder`, or split separately governed values into distinct operations.

Canonical redacted summaries do not automatically authorize emission to `ErrorDescriptor` extensions, logs, spans, metrics, or other diagnostic sinks. Existing owner-defined schemas, semantic-key restrictions, resource budgets, and non-reconstruction requirements remain authoritative.

Lower-layer Core producers and Kernel Ops retain their existing safe-by-construction policies and must not acquire an upward dependency on `platform/redaction`.

#### Json-like normalization limits

`JsonLikeNormalizationLimits` now supports an optional fourth constructor argument:

```php
?int $maxTotalStringBytes = null
```

The aggregate budget counts the byte lengths of string values and string map keys using `strlen()` during the existing deterministic normalization traversal.

A non-null aggregate limit must be positive. Zero is invalid.

Omitting the argument or passing `null` preserves existing normalization behavior without an aggregate string-byte cap.

Existing callers using the original three constructor arguments do not require migration.

Callers that opt into the aggregate budget must handle the additional stable failure reason:

```text
json-like-total-string-bytes-exceeded
```

Existing depth, node, map-key-type, individual-string-byte, and diagnostic-path contracts remain authoritative.

#### Runtime package configuration

Runtime packages without a reserved configuration root are no longer required to provide:

```text
config/
CONFIG_ROOT
configRoot()
extra.coretsia.defaultsConfigPath
```

A runtime package that owns a configuration root must still provide its canonical defaults file and declarative rules file:

```text
config/<root>.php
config/rules.php
```

Optional configuration deprecations remain package-owned.

`defaultsConfigPath`, when declared, identifies the canonical package-relative defaults file for the reserved configuration root.

Runtime module identity, dependency and conflict edges, provider declarations, and optional default-config metadata remain authoritative under validated Composer `extra.coretsia` metadata.

Package-local runtime module helpers are not runtime discovery sources and are not required to implement the application/user `ModuleInterface`.

Do not create placeholder configuration files or metadata for config-free runtime packages.

#### Migration steps

1. Review the `v0.8.0` `CHANGELOG.md` section and relevant changed runtime contracts and documentation.
2. Update custom mode presets and module selection integrations to the namespace-bound required/modules policy and Phase A/Phase B separation.
3. Review application targets, module inclusion/exclusion rules, and Composer requirements before adopting explicit dependency synchronization.
4. Use the consumer dependency-sync plan and review operations before authorizing apply, and preserve recovery receipts when synchronization requires manual recovery.
5. Review custom Kernel source-host integrations for the new explicit-target operations interface and safe result contracts.
6. Remove assumptions that ordinary PHP output from mode preset source files is forwarded to caller-owned output buffers.
7. Adopt `SensitiveDataRedactorInterface` only in eligible runtime consumers and preserve owner-owned diagnostic schemas, omission policies, and safe-by-construction output.
8. Review custom normalization-limit construction if opting into the new aggregate string-byte budget.
9. Remove placeholder configuration requirements from config-free runtime packages while retaining canonical config-root ownership for configuration-bearing packages.
10. Update Composer dependencies to the published target release line and refresh dependency locks intentionally.
11. Run the canonical validation or consumer installation checks appropriate to the upgraded project.

### From v0.6.0 to v0.7.0

#### Compatibility

- No stable API compatibility guarantee is provided for `0.x` development snapshots.
- This release establishes explicit repository, package, distribution, and consumer application ownership boundaries.

#### Repository topology

The legacy framework-centered repository layout has been replaced:

```text
framework/packages/**  → packages/**
framework/tools/**     → tools/**
framework/var/**       → var/**
```

The previous root `framework/` and `skeleton/` workspace directories are no longer part of the canonical repository topology.

The root `composer.json` and `composer.lock` now own the development workspace. Repository tooling runs through the root Composer scripts.

Do not retain tooling scripts or local Composer repositories that depend on the previous framework-local or skeleton-local development workspaces.

#### Public distributions

The new public Composer distributions are:

```text
coretsia/framework
coretsia/skeleton
```

Install the baseline framework runtime in an existing PHP project through:

```bash
composer require coretsia/framework:^0.7
```

Create a new application from the public skeleton through:

```bash
composer create-project coretsia/skeleton my-app "^0.7"
```

These commands use public Composer packages rather than local monorepo path repositories.

#### Consumer application ownership

Consumer applications own their own:

```text
composer.json
composer.lock
vendor/
config/
apps/
var/
```

Runtime packages must resolve application configuration and state from the consumer application root, not from the monorepo source skeleton.

Do not depend on sibling `framework/` or `skeleton/` directories in consumer applications.

#### Runtime and process boundaries

Kernel runtime-driver matrix resolution now uses `RuntimeDriverResolver` instead of the previous Kernel entrypoint compatibility boundary.

Kernel owns runtime-driver selection and conflict policy. Worker module participation and Worker-specific runtime prerequisites belong to the Worker-owned entrypoint boundary.

Review integrations that depend directly on the previous entrypoint compatibility behavior and migrate them to the corresponding canonical owner.

`KernelRuntime` now enforces single-active `UnitOfWork` ownership. Overlapping low-level lifecycle operations are rejected deterministically, and ownership is released only after the required reset cleanup boundary.

Do not depend on overlapping `UnitOfWork` lifecycles or assume that a finished operation releases its ownership before reset cleanup.

#### Artifacts and process bootstrap

Kernel-generated PHP artifacts are parsed as strict canonical data. Arbitrary PHP syntax is not accepted as an artifact representation.

Consumers of generated artifacts must use the canonical artifact verification and runtime boot boundaries rather than executing artifact files directly.

Compilation and verification reuse their canonical module-resolution and configuration-source inputs. Do not independently rediscover or reconstruct these inputs between compilation, fingerprinting, artifact production, and cache verification.

Supervisor-to-Guardian and Guardian-to-ProcHost bootstrap use authenticated child-launch handshakes.

Custom process-host or Worker lifecycle integrations must not depend on the previous reserve-close-rebind bootstrap behavior.

#### Repository tooling and determinism

Obsolete Phase 0 spike implementations and compatibility rails have been removed. Use the canonical Foundation, Kernel, Worker, and repository-tooling implementations instead of former spike entrypoints.

The repository-wide license-header gate now validates supported source, markup, configuration, metadata, and generated artifact formats.

New or modified files and generators must preserve the canonical license-header and text-normalization policies.

Production determinism is governed by `DETERMINISM.md` and the applicable subsystem SSoT documents.

Equivalent semantic application inputs must not acquire different fingerprints, generation identities, or artifact bytes solely because of irrelevant physical repository layout differences.

Clocks, process identifiers, scheduling, security randomness, and transport correlation remain outside deterministic semantic boundaries.

#### Release line

The `0.7` release line uses workspace version `0.7.x-dev` and public internal package constraints `^0.7.0`.

#### Migration steps

1. Review the `v0.7.0` `CHANGELOG.md` section and relevant changed SSoT documents.
2. Migrate repository tooling and development commands to the root Composer workspace.
3. Replace obsolete repository-relative paths with the canonical `packages/**`, `tools/**`, and `var/**` paths.
4. Remove monorepo-only Composer path repositories from consumer application manifests.
5. Update internal Coretsia dependencies to the target release line and refresh dependency locks intentionally.
6. Migrate integrations that depend on the previous Kernel runtime-driver entrypoint boundary, overlapping `UnitOfWork` lifecycles, executable generated artifacts, or legacy Worker process-bootstrap behavior.
7. Replace obsolete Phase 0 spike entrypoints with their canonical production or repository-tooling equivalents.
8. Review custom source and artifact generators for canonical license headers, text normalization, and production determinism requirements.
9. Run the canonical repository validation or consumer installation checks appropriate to the upgraded project.

### From v0.5.0 to v0.6.0

#### Compatibility

- No stable API compatibility guarantee is provided for `0.x` development snapshots.
- This release changes Worker, runtime-driver, UnitOfWork, artifact, and context development boundaries.

#### Breaking changes

- Legacy HTTP runtime-driver booleans are replaced by the canonical `kernel.runtime.http_driver` selector.
- Worker-owned `TaskFactoryInternalInterface`, `QueueTaskFactory`, and `HttpTaskFactory` are removed. External task integrations now use the contracts-owned `WorkerTaskSourceInterface`, `WorkerTaskInterface`, `WorkerTaskSourceContextInterface`, and `WorkerTaskType`.
- Worker task sources are registered through the canonical `worker.task_source` tag with exactly one `task_type` metadata entry. A selected type with zero or multiple matching sources is a startup failure.
- `platform/worker` no longer provides synthetic, queue, or generic HTTP task sources. Transport acquisition and HTTP request/response handling belong to adapter packages.
- Low-level KernelRuntime lifecycle integration now uses `UnitOfWorkHandle`; started/finished timing tokens are no longer exported.
- Runtime boot artifacts now use immutable fingerprint-addressed active generations instead of independently mutable flat artifacts.
- ContextStore and ContextBag now enforce bounded object-free JSON-like values.

#### Notes

- `coretsia/platform-worker` enters the public split-package release track in `v0.6.0`.
- Worker now uses a persistent supervisor and guardian-held generation fence; Coretsia contains supervisor death by cleaning the owned worker generation before releasing its lifecycle lock.
- `max_requests` counts real acquired task attempts. Task sources must use cooperatively interruptible transport-owned waiting rather than synthetic tasks, busy polling, or `sleep`/`usleep` idle loops.
- Successful tasks use `complete(result)` and execution failures use `fail(originalThrowable)`; a `complete()` failure must not automatically invoke `fail()`.
- The `0.6` release line uses workspace version `0.6.x-dev` and public internal package constraints `^0.6.0`.

#### Migration steps

1. Review the `v0.6.0` `CHANGELOG.md` section and relevant changed SSoT documents.
2. Replace legacy HTTP runtime-driver booleans with:

```text
kernel.runtime.http_driver
```

3. Replace Worker task-factory integrations with:

```text
WorkerTaskSourceInterface
WorkerTaskInterface
WorkerTaskSourceContextInterface
WorkerTaskType
```

Do not retain compatibility wrappers around:

```text
TaskFactoryInternalInterface
QueueTaskFactory
HttpTaskFactory
```

4. Register each production task source through:

```text
worker.task_source
```

with exactly one metadata key:

```text
task_type: queue | http
```

Ensure the selected task type resolves exactly one source.

5. Ensure `WorkerTaskSourceInterface::receive()` performs real transport-owned waiting and remains cooperatively interruptible. Do not use synthetic/no-op tasks, busy polling, `sleep`/`usleep`, or `null` to represent a temporarily empty queue.
6. Review task settlement behavior:

```text
receive
→ Kernel UnitOfWork
→ execute
→ complete on success

receive
→ Kernel UnitOfWork failure
→ fail
```

Do not call `fail()` solely because `complete()` failed.

7. Migrate low-level UnitOfWork integrations to `UnitOfWorkHandle` and remove dependencies on exported started/finished timing tokens. Use `durationMs` where public elapsed timing is required.
8. Stop reconstructing runtime boot from independently selected artifact files. Consume the canonical validated active generation.
9. Review ContextStore and ContextBag writes for object-free JSON-like values that remain within the configured/canonical resource limits.
10. If Worker deployment automation assumed the previous short-lived manager lifecycle, update it for the persistent supervisor model. External service managers still own restart policy; Coretsia owns active-generation containment while the guardian remains alive.
11. Run the canonical workspace synchronization and verification flow:

```bash
composer setup
composer ci
```

### From v0.4.0 to v0.5.0

#### Compatibility

- No stable API compatibility guarantee is provided for `0.x` development snapshots.

#### Notes

- Review `CHANGELOG.md` for the `v0.5.0` Core Kernel package publication details.
- This release introduces publish-ready `coretsia/core-kernel` split package coverage.
- Public `ContextKeys` moved to `core/contracts` as the canonical contract-level context key vocabulary.
- Foundation remains responsible for context storage, write validation, reset behavior, and default observability bindings.
- Kernel remains responsible for base UnitOfWork context writes and operation-boundary observability.
- The framework default `express` preset now treats `platform.http` as a required module.
- Until `platform.http` is available in the installed module manifest, resolving or booting the Express fixture is expected to fail deterministically with `CORETSIA_MODULE_REQUIRED_MISSING`.
- Use `micro` for the current Phase 1 kernel boot smoke path when HTTP platform support is not installed.

#### Migration steps

1. Review `CHANGELOG.md`.
2. If your workspace consumes split packages, refresh dependency locks intentionally.
3. If your application, tests, or integration code imports Foundation-owned context key identifiers, update them to the contract-level `ContextKeys` symbol from `core/contracts`.
4. Do not replace Foundation context storage or reset behavior with contract-level code; only the public key vocabulary moved.
5. If your application or test fixture selects the `express` preset, either:
   - ensure `platform.http` is available in the installed module manifest; or
   - use `micro` until HTTP platform support is available.
6. Run:

```bash
composer setup
composer ci
```

### From v0.2.0 to v0.3.0

#### Compatibility

- No stable API compatibility guarantee is provided for `0.x` development snapshots.

#### Notes

- Review `CHANGELOG.md` for the `v0.3.0` package publication details.
- This release introduced additional publish-ready split packages.

#### Migration steps

1. Review `CHANGELOG.md`.
2. Refresh dependency locks intentionally if your workspace consumes split packages.
3. Run:

```bash
composer setup
composer ci
```

### From v0.1.0 to v0.2.0

#### Compatibility

- No stable API compatibility guarantee is provided for `0.x` development snapshots.

#### Notes

- Review `CHANGELOG.md` for the `v0.2.0` contracts baseline and first public split package details.
- This release introduced the first publish-ready split package and the Phase 1 contracts baseline.

#### Migration steps

1. Review `CHANGELOG.md`.
2. Refresh dependency locks intentionally if your workspace consumes split packages.
3. Run:

```bash
composer setup
composer ci
```

## Entry template

> Add a new section per upgrade jump you want to document.

### From X.Y.Z to A.B.C

#### Breaking changes

- *TBD*

#### Deprecations

- *TBD* (warn in N, remove in N+2)

#### Migration steps

1. *TBD*

#### Notes

- *TBD* (include only deterministic, non-sensitive diagnostics; avoid raw values/paths)
