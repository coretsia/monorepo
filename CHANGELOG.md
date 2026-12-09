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

# Changelog

All notable changes to this monorepo are documented in this file.

The format is based on Keep a Changelog, with a single-choice heading rule: released version sections MUST start with "## vMAJOR.MINOR.PATCH" (no brackets). The unreleased section remains "## [Unreleased]".

> Version source of truth: monorepo git tags `vMAJOR.MINOR.PATCH` at the repository root.  
> Per-package independent versions MUST NOT be used.

## [Unreleased]

### Added

- _TBD_

### Changed

- _TBD_

### Deprecated

- _TBD (deprecations follow: warn in N, remove in N+2)_

### Removed

- _TBD_

### Fixed

- _TBD_

### Security

- _TBD_

## v0.16.0

### Added

- Added canonical target-local application provider composition through `apps/providers.php`, supporting application-owned declarative service definitions independently of runtime module selection and Composer dependency synchronization.
- Added a working Web/API Skeleton with application-owned routes and actions, deterministic Hello Coretsia responses, and shared classic PHP SAPI bootstrap.
- Added the public Kernel `ArtifactRuntimeInputResolver` for configured artifact location resolution before artifact-only runtime boot.
- Added vendor-independent PSR-7/17 request construction and response emission, with Nyholm as the replaceable Skeleton-owned default implementation.
- Added application-owned `prepare-web` and `prepare-api` workflows, development serving, and HTTP smoke verification.
- Added installed-consumer end-to-end coverage for application composition, runtime preparation, factory implementations, HTTP transport, and canonical error handling.

### Changed

- Established explicit action service admission through the reserved `http_app.action` tag, using exact logical route handler and container service identity.
- Integrated application-owned provider contributions into canonical source-host composition, compiled container graphs, artifact fingerprints, and cache verification.
- Extended HTTP entrypoint readiness validation with classified factory and non-factory failures and explicit server-request factory admission.
- Unified configured HTTP startup and artifact preparation under the existing Bootstrap Phase A artifact location policy.
- Updated canonical architecture, SSoT, ADR, configuration, and consumer application documentation.

### Removed

- Removed the `http_app.handlers` configuration contract and its separate action-to-service registration mapping.

### Fixed

- Corrected DependencySync recovery snapshot ownership, retention, discard, and bounded empty-directory cleanup.
- Preserved classified Kernel operation failure reasons through canonical CLI diagnostics.
- Fixed request-body stream handling to reject failed or zero-progress reads without losing accepted request bytes.

### Security

- Enforced application provider declaration validation and protected container contribution ownership.
- Enforced strict SAPI request and response admission, including ambiguous header rejection, unread request-body preservation, and prevention of duplicate response emission.
- Added bounded startup failure handling with safe Web and API responses without exposing internal configuration, filesystem, or Throwable diagnostics.

## v0.15.0

### Added

- Introduced the `coretsia/platform-http-app` runtime package with the `platform.http-app` module, validated `http_app` configuration root, deterministic routing integration, route-specific PSR-15 middleware execution, and explicit application action dispatch.
- Added explicit logical action-to-service registration, invokable action resolution, allowlisted argument sources, and strict named argument invocation through the canonical Foundation Container.
- Added ordered route-specific middleware selection through existing route metadata, explicit service admission, and lazy container-owned resolution.
- Added deterministic action response mapping for supported JSON-like values, HTML strings, and existing PSR-7 responses.
- Added canonical application HTTP 404 and 405 exception mapping through the existing error-handling and Problem Details boundaries, including deterministic `Allow` header generation.
- Added action-level tracing, metrics, and diagnostic logging with independent feature flags and observability failure isolation.
- Expanded contract, unit, integration, and artifact-backed end-to-end regression coverage for application dispatch, middleware ordering, source/compiled runtime parity, error handling, and repeated-request isolation.

### Changed

- Updated canonical `micro`, `express`, `hybrid`, and `enterprise` presets to select `platform.http-app`, preserving target-local module overrides and explicit Composer dependency synchronization.
- Extended `RouterInterface` with deterministic allowed-method enumeration across all matching route domains, without implicit HEAD or OPTIONS handling.
- Promoted the HTTP `Pipeline` to a public composition API with explicit continuation policies and shared middleware service resolution for global and route-specific execution.
- Established separate canonical route matching and final action dispatch contributions within the existing nine-slot HTTP middleware pipeline, preserving ordinary middleware ordering and HTTP-owned system endpoint fallback.
- Extended Problem Details HTTP adaptation with bounded 405 method metadata validation and atomic status, body, and `Allow` header construction.
- Preserved existing route artifact schemas, Foundation declarative DI, Kernel-owned UnitOfWork, response finalization, and reset orchestration without introducing parallel runtime mechanisms.
- Updated canonical configuration, package discovery, installation catalogs, architecture dependency definitions, and framework documentation.

### Security

- Enforced explicit handler and middleware registration, strict argument-source admission, and fail-closed dispatch without implicit class-name resolution, recursive argument autowiring, or silent middleware skipping.
- Enforced canonical matching and dispatch participation and mandatory outermost Problem Details middleware when HttpApp is enabled.
- Added guarded middleware continuations with at-most-once entry, expiration after middleware execution, protected routing handoff identity, and exact post-match method, encoded-path, and host preservation.
- Restricted Problem Details 405 `Allow` header generation to validated canonical method lists, with safe emergency HTTP 500 responses for invalid metadata and no disclosure of internal descriptor extensions in public Problem Details JSON.
- Restricted action diagnostics to bounded operational fields without exposing raw request data, route parameters, handler identifiers, service ids, argument values, action results, or raw Throwable details.
- Preserved application-owned authorization and response-cache ordering responsibilities, ordinary middleware short-circuit behavior, and canonical error and observability failure isolation.

## v0.14.0

### Added

- Introduced the `coretsia/platform-routing` runtime package with deterministic route compilation, tag-first provider discovery through `routing.route_provider`, and artifact-only runtime matching.
- Added immutable nested route groups with path and name prefix composition, inherited requirements, metadata validation, and deterministic flattening into canonical `RouteDefinition` descriptors.
- Added the target-local `routes@1` artifact with canonical serialization, owner-specific fingerprints, bounded non-executable decoding, immutable route-table hydration, and coordinated atomic publication.
- Added `CompiledRouter` implementing the existing `RouterInterface`, with canonical encoded-path validation, case-sensitive segment matching, supported placeholder requirements, and deterministic first-match-wins behavior.
- Added `routes:compile` and `routes:validate` CLI commands with explicit Web or API target selection, canonical structured output, and separate artifact publication and read-only source validation operations.
- Added the contracts-level `ContextWriterInterface` and `RoutingArtifactReadinessInterface` for canonical context mutation and conditional HTTP startup readiness.
- Added explicit target-local Kernel source-host composition through `KernelOpsHostBooter::bootForTarget()` and shared Foundation primitives for deterministic PHP-array serialization, bounded parsing, and atomic byte publication.
- Added an immutable, versioned system route table, canonical reserved-path matching, and repository validation of system route declarations.
- Added terminal HTTP system endpoints for `GET /`, `GET /ping`, `GET /_alive`, and `GET /error`, together with HTTP 501 fallback responses for reserved health and metrics endpoints.
- Added application-root-local maintenance mode with atomic state publication, HTTP 503 responses, configurable Retry-After, public messages, HEAD handling, exact `/_alive` bypass, and canonical maintenance CLI commands.
- Added optional HTTP request identity with canonical ULID generation, validated upstream identifier acceptance, and exact final-response identity verification.
- Added configurable response security headers and HTTPS redirect middleware with explicit destination authority, validated method allowlists, and HTTP 307 or 308 responses.
- Added guarded development-only diagnostics at `/_debug/headers`, `/_debug/modules`, `/_debug/config`, and `/_debug/cache`, together with immutable Kernel-owned `RuntimeDiagnosticsInput`.
- Added routing match tracing, metrics, and diagnostic logging, along with bounded maintenance, redirect, system endpoint, and development diagnostic decision observability.
- Expanded contract, unit, integration, architecture, and consumer-project regression coverage, including source/compiled container parity and 1000 sequential HTTP invocations across all four completion outcomes.

### Changed

- Updated the Routing provider contract to preserve provider-emitted declaration order as matching precedence, without implicit route-name sorting or static-route precedence.
- Integrated `platform.routing` into canonical package discovery, Composer workspace metadata, installation catalogs, configuration roots, reserved tags, and architecture dependency definitions, preserving explicit module selection and existing preset roots.
- Unified Routing source and compiled container wiring through canonical declarative definitions, without introducing direct dependencies between HTTP and Routing.
- Kept Routing artifact publication independent of Kernel immutable generation publication, generation fingerprints, and cache verification.
- Refactored Kernel PHP-array serialization, parsing, and ordinary atomic publication to reuse Foundation primitives while preserving existing artifact bytes, exception boundaries, and durable generation publication semantics.
- Bound both context ports to the same shared Foundation-owned `ContextStore` and updated Kernel and HTTP consumers to use contracts-level dependencies.
- Established exclusive Routing ownership of `ContextKeys::PATH_TEMPLATE` and extended HTTP entrypoint readiness with conditional route artifact validation.
- Extended HTTP terminal dispatch, response finalization, and middleware composition with canonical system endpoints, request identity verification, security headers, maintenance handling, and HTTPS redirects.
- Extended `config@1` with frozen application environment metadata and configuration source provenance, including canonical payload changes in artifact fingerprints and preserving source/compiled runtime parity.
- Extended HTTP dependencies with canonical Redaction and PSR clock requirements.
- Preserved Kernel-owned UnitOfWork lifecycle, failure precedence, reset orchestration, middleware slot taxonomy, and CLI output contracts.
- Updated architecture, SSoT, ADR, configuration, command, and package documentation, including canonical documentation links for independently published split repositories.
- Expanded Skeleton ignore rules and synchronized Composer workspace integration, generated package catalogs, architecture definitions, and the Composer lockfile.

### Removed

- Removed concrete `ContextStore` dependency exceptions for Kernel and HTTP runtime consumers.
- Removed obsolete request-id middleware reservations and direct path-template mutation ownership from the reserved HttpApp router middleware declaration.
- Removed duplicated PHP-array serialization, parsing, and ordinary atomic publication logic from Kernel helpers.

### Fixed

- Fixed native Windows Composer executable discovery through `COMPOSER_BINARY`, `PATH`, and `PATHEXT`, including supported PHP scripts, standard launchers, and executable paths containing spaces, while preserving exact argv execution without shell fallback.
- Prevented stale `PATH_TEMPLATE` values from surviving unsuccessful or invalid route matching operations.
- Preserved identical route artifact bytes and protected previously published artifacts against pre-commit failures, without unsafe rollback after successful atomic replacement.
- Hardened sequential HTTP lifecycle regression assertions to verify request-local context isolation and canonical reset behavior without exposing sensitive context values.

### Security

- Enforced unconditional reserved route-template intersection protection, canonical route grammar, duplicate identity and equivalent-domain rejection, and strict encoded-path validation during compilation and runtime artifact admission.
- Enforced bounded route artifact serialization and non-executable decoding, strict schema and fingerprint validation, authoritative target and environment verification, and fail-closed HTTP startup for missing or invalid required route artifacts.
- Restricted route artifact and publication lock access to validated target-local filesystem paths, rejecting traversal, symbolic links, stream wrappers, unsafe roots, and non-regular targets.
- Enforced mandatory rejection-only sensitive-key classification and Placeholder redaction for route declarations, preserving source-provider responsibility for provenance and semantic safety.
- Restricted context mutation through canonical ports and semantic key ownership. Excluded raw request paths, hosts, route parameters, handler values, and sensitive data from routing diagnostics, and prohibited route templates as metric labels.
- Enforced exact request identity preservation during response finalization, with upstream identifier acceptance disabled by default and subject to an application-owned trusted ingress policy.
- Prevented HTTPS open redirects and header injection through strict authority and URI component validation without trusting request-provided destination authorities.
- Enforced bounded maintenance state, public message, Retry-After, and filesystem validation with safe failure diagnostics.
- Restricted development diagnostics to explicit activation in `local` or `dev`, canonical Problem Details integration, exact IP allowlists, trusted-proxy validation, and constant-time token digest verification.
- Enforced bounded configuration diagnostic authorization and shared redaction without exposing raw configuration values, credentials, sensitive headers, private context, or absolute filesystem paths.
- Preserved independent observability failure isolation across Routing, HTTP runtime operations, and Kernel lifecycle execution.

## v0.13.0

### Added

- Introduced the `coretsia/platform-http` runtime package with a deterministic PSR-7/15 HTTP pipeline, canonical middleware composition, and Kernel-owned UnitOfWork lifecycle.
- Added nine canonical HTTP middleware slots with deterministic tag ordering, validated manual middleware registration, response decoration, and correct handling of early short-circuit responses.
- Added explicit PSR-17 factory selection through `http.factory`, supporting `external`, `nyholm`, `guzzlehttp`, `laminas`, and `slim`, with `external` as the default.
- Added HTTP request middleware for W3C trace-context propagation, trusted proxy handling, request context enrichment, trusted host validation, request body-size limits, and JSON body parsing.
- Added safe HTTP 404 terminal fallback behavior before application routing is available.
- Added HTTP response correlation headers, request metrics, structured access logging, and tracing spans through existing observability interfaces.
- Added HTTP exception mapping for malformed JSON, oversized request bodies, and rejected hosts through the canonical error-handling interface.
- Integrated explicitly selected `platform.problem-details` middleware as the outermost HTTP error boundary, including deterministic error responses and emergency fallback handling.
- Expanded unit, contract, integration, and architecture tests for HTTP configuration, middleware ordering, request safety, factory readiness, UnitOfWork completion, error handling, and source/compiled container parity.

### Changed

- Updated canonical `micro`, `express`, `hybrid`, and `enterprise` presets to select `platform.http` and `platform.problem-details`, while preserving target-local module overrides and Kernel-owned dependency resolution.
- Extended runtime package metadata, Composer dependency synchronization, and the installation catalog to include the new HTTP runtime and its required PSR interfaces.
- Added strictly validated `http` configuration for middleware registration, factory selection, correlation headers, tracing, metrics, access logging, proxy trust, host validation, request body limits, and JSON parsing.
- Preserved canonical declarative dependency injection, later-binding-wins semantics, and equivalent source/compiled container behavior.
- Kept concrete PSR-7/17 implementation installation, external factory bindings, and transport-specific HTTP entrypoints under application ownership.
- Preserved Kernel-owned UnitOfWork, Context, reset, and runtime-driver compatibility boundaries without introducing additional lifecycle or container implementations.

### Security

- Enforced deterministic HTTP readiness validation for missing, incompatible, or incorrectly selected PSR-17 implementations and effective factory bindings, without automatic fallback selection.
- Added bounded request body verification for seekable and non-seekable streams, including oversized payload rejection and safe preservation of accepted request bodies.
- Added strict JSON parsing limits, canonical trusted proxy and host validation, and rejection of malformed or ambiguous request metadata.
- Restricted HTTP context enrichment to validated request metadata without overwriting Kernel-owned correlation or UnitOfWork identifiers.
- Prevented raw request bodies, headers, cookies, credentials, exception messages, stack traces, and private runtime context from entering HTTP diagnostics, metrics, tracing attributes, or public error responses.
- Preserved original Throwable precedence during HTTP pipeline, response construction, observability, and UnitOfWork completion failures.

## v0.12.0

### Added

- Introduced the `coretsia/platform-tracing` runtime package with deterministic, bounded, transport-neutral W3C `traceparent` extraction and injection through the existing `ContextPropagationInterface`.
- Added strict W3C version-00 validation, bounded forward-version compatibility, canonical trace-flag handling, and conditional same-carrier `tracestate` preservation without introducing additional tracing lifecycle state.
- Introduced the `coretsia/platform-metrics` runtime package with noop-safe `DefaultMeter` and `NullMetricsRenderer` implementations, explicit module selection, and a fixed six-key global label allowlist.
- Added an empty, strictly validated `metrics` configuration root without recording backends, exporters, collectors, or runtime storage.
- Introduced the `coretsia/platform-problem-details` runtime package with deterministic RFC 9457 JSON error rendering, RFC 7807-compatible response fields, and PSR-15 HTTP error-handling middleware.
- Added declarative Problem Details middleware registration through the existing `http.middleware.system_pre` tag at priority `1000`, without changing HTTP pipeline ownership.
- Introduced a unified Kernel-owned Bootstrap Phase A source resolver with immutable per-attempt snapshots, frozen application environment and source policy, deterministic precedence, and shared environment repository construction.
- Added configuration-defined `activeTargets`, target-local presets, and module overrides through `config/app.php` and strictly validated dotenv JSON lists and maps.
- Added canonical bootstrap installation identity for DependencySync planning, locked replanning, source drift detection, and fresh-process installed-state verification.
- Expanded unit, contract, integration, architecture, and consumer-project regression coverage for tracing propagation, metrics validation, HTTP error rendering, bootstrap configuration, dependency synchronization, source/compiled DI parity, and failure isolation.

### Changed

- Reduced `coretsia/framework` to a Kernel-only Composer bootstrap requiring only PHP and `coretsia/core-kernel`, while preserving canonical Micro runtime module selection through DependencySync.
- Moved application installation membership to configuration-owned `activeTargets`, with a deterministic `web` fallback when no explicit application set is configured.
- Updated the Skeleton launcher to expose `php coretsia plan`, `php coretsia review`, and `php coretsia apply` before the normal CLI runtime is installed.
- Restricted temporary `--preset=<target>=<preset>` overrides to read-only planning and review. Effectful synchronization uses only configuration-owned application membership and effective presets.
- Extended DependencySync to recompute configuration-owned installation intent under the project lock, validate canonical installation identity, and independently verify effective configuration in a fresh PHP process.
- Preserved Composer requirement ownership, protected third-party roots, deterministic reconciliation, recovery behavior, and existing machine-readable JSON response contracts.
- Reused canonical Foundation noop tracing and metrics fallbacks, existing runtime contracts, declarative container bindings, and Kernel-owned lifecycle boundaries without introducing additional runtime state or reset services.
- Updated Composer workspace metadata, package discovery, canonical dependency declarations, generated package indexes, Deptrac configuration, and the release installation catalog for the new runtime packages.
- Updated configuration, architecture, observability, HTTP integration, dependency synchronization, command, and package documentation to reflect the implemented runtime boundaries.
- Aligned Composer workspace versions and public internal package constraints with the `0.12` release line.

### Removed

- Removed direct `coretsia/platform-cli` and `coretsia/platform-logging` Composer requirements from the `coretsia/framework` metapackage.
- Removed `--target` selection from the Skeleton dependency synchronization commands. Application membership is now determined exclusively by effective project configuration.
- Removed support for temporary `--preset` overrides during effectful DependencySync `apply`, while retaining target-specific preset selection through persistent configuration.

### Fixed

- Corrected Deptrac layer identifier generation for hyphenated package names.
- Aligned package scaffold generation and compliance validation with canonical snake_case configuration-root naming.
- Hardened Bootstrap Phase A source validation, PHP configuration inclusion, output-buffer cleanup, error-handler restoration, and safe failure mapping.
- Preserved partial module override shapes until source merging completes, preventing absent fields from unintentionally clearing lower-priority configuration values.
- Ensured invalid lower-priority bootstrap source layers cannot be silently accepted through later overrides.

### Security

- Enforced bounded, fail-closed W3C trace-context validation, rejecting malformed headers, duplicate tracing fields, unsupported value types, invalid identifiers, and unsafe trace flags without exposing raw carrier values.
- Restricted `tracestate` preservation to byte-identical `traceparent` propagation within the same carrier, preventing implicit forwarding of opaque vendor state across independent carriers.
- Enforced strict metrics label admission, rejecting unsupported keys and invalid scalar values without recording sensitive or unbounded metric dimensions.
- Added safe-by-construction HTTP Problem Details responses with fixed public status titles, deterministic HTTP 500 fallbacks, no-store caching, and exclusion of exception messages, stack traces, request payloads, and sensitive diagnostic metadata.
- Preserved original Throwable precedence when HTTP error-response construction fails.
- Strengthened bootstrap environment validation with exact supported-key allowlists, bounded JSON decoding, duplicate-object-key rejection, canonical ModuleId validation, and deterministic source precedence.
- Enforced configuration-owned DependencySync installation intent, detecting application membership and installation-relevant bootstrap changes before Composer effects.
- Preserved isolation of bootstrap, tracing, metrics, HTTP error handling, and DependencySync from unrelated runtime lifecycle state, unsafe diagnostics, and optional observability failures.

## v0.11.0

### Added

- Introduced the `coretsia/platform-logging` runtime package as the canonical PSR-3 structured logging implementation, with the `platform.logging` module and validated `logging` configuration root.
- Added three logging drivers: `stream` for fixed `php://stderr` output, `file` for append-only daily UTC log files, and `null` for the existing Foundation `NoopLogger` fallback.
- Added deterministic JSONL and logfmt serialization with canonical record fields, configurable severity filtering, bounded record sizes, and exactly one LF-terminated frame per successful emission.
- Added automatic daily UTC file partitioning with validated local destinations, canonical application-target filename prefixes, nonblocking exclusive file locks, and emission-scoped file handles.
- Added the contracts-level `AppTargetProviderInterface` for reading the selected canonical application target without introducing another resolver or runtime state owner.
- Added the contracts-level `SensitiveKeyClassifierInterface`, exposing the existing shared sensitive-key classification implementation alongside the canonical redaction service.
- Added structured logging enrichment from the current Kernel UnitOfWork context, including correlation identifiers, UnitOfWork identifiers, and validated operational metadata.
- Expanded unit, contract, integration, CLI, Kernel, and consumer-project regression coverage for logging configuration, module selection, source/compiled container parity, deterministic formatting, shared security services, filesystem behavior, and failure isolation.

### Changed

- Updated `coretsia/framework` to require `coretsia/platform-logging` directly alongside Kernel and CLI, making Logging part of the default framework distribution.
- Updated canonical `micro`, `express`, `hybrid`, and `enterprise` presets to select `platform.logging` by default while preserving target-local module exclusion and Kernel-owned dependency resolution.
- Extended Kernel declarative dependency injection to expose the selected application target and resolve the PSR-3 `LoggerInterface` binding through the enabled Logging module.
- Preserved Foundation `NoopLogger` when Logging is not selected, explicitly excluded, or configured with `logging.driver='null'`.
- Extended the Redaction provider with a shared sensitive-key classifier service alias, preserving the existing classifier instance used by the default redactor.
- Updated CLI command completion logging to use the canonical PSR-3 severity methods while retaining existing command output formats, exit codes, and Kernel UnitOfWork ownership.
- Extended the Skeleton project-root `coretsia` launcher to route explicit dependency synchronization `plan`, `review`, and `apply` operations directly to the existing project adapter before normal CLI host boot.
- Updated Composer package dependencies, installation catalog, package index, module metadata, architectural dependency rules, and consumer documentation for the new Logging runtime.

### Security

- Enforced mandatory whole-record sensitive-data redaction through the shared `SensitiveDataRedactorInterface`, combined with shared sensitive-key classification and logging-specific sink-field admission.
- Added strict validation of operational messages, context fields, canonical record shapes, service identities, file destinations, and serialized output sizes before emission.
- Rejected unsafe structural key paths, unsupported context values, sensitive metadata, symlink destinations, and non-regular file targets without falling back to raw diagnostic output.
- Isolated runtime record-processing, context access, classification, redaction, formatting, locking, and destination write failures from application execution without recursively logging failures. Invalid configuration and invalid PSR-3 levels remain explicit errors.
- Preserved explicit limits on file-write atomicity and durability. Partial writes are not retried or rolled back, and retention, archival, and storage quotas remain deployment responsibilities.
- Maintained separation between structured logging, CLI command output, Kernel runtime state, and producer-owned safe diagnostic data.

## v0.10.0

### Added

- Introduced the `coretsia/platform-errors` runtime package as the canonical format-neutral Throwable-to-`ErrorDescriptor` normalization implementation, with the `platform.errors` module and `errors` configuration root.
- Added deterministic exception mapper discovery and dispatch through the existing Foundation `error.mapper` tag and `TagRegistry`, preserving priority-descending and service-id-ascending ordering, lazy service resolution, candidate failure isolation, and first-non-null descriptor selection.
- Added an untagged `DefaultExceptionMapper` with the fixed safe fallback code `CORETSIA_UNHANDLED_EXCEPTION`, ensuring that unhandled Throwables and mapper failures produce a deterministic normalized descriptor.
- Added the strict contracts-owned `ErrorDescriptor::fromArray()` reconstruction API, preserving the canonical six-field descriptor schema and rejecting malformed payloads with a fixed safe validation error.
- Added configurable error reporting with severity thresholds, exact error-code exclusions, integer-basis-point sampling, and independently controlled mapper-failure diagnostics. Reporting is disabled by default; normalization and redaction remain mandatory.
- Added canonical `error.map` tracing, `error.map_total` counter, and `error.map_duration_ms` duration observations using fixed low-cardinality operation and outcome values.
- Expanded unit, contract, integration, architecture, and consumer-project test coverage for mapper ordering, lazy resolution, failure isolation, safe fallback, redaction, reporting policy, module composition, source/compiled container parity, and CLI integration.
- Added ADR-0036 and updated canonical SSoT, dependency architecture, package documentation, and consumer guidance for error normalization, module selection, and runtime ownership.

### Changed

- Integrated normal CLI Throwable normalization with the canonical `ErrorHandlerInterface` provided by `platform.errors`, while keeping CLI exception classification in the CLI-owned `CliExceptionMapper` registered under `error.mapper`.
- Preserved CLI-specific public error codes, safe reason tokens, JSON/plain/table output, unknown-command suggestions, output buffering, and exit-code behavior. The canonical unhandled-exception fallback is presented as `CORETSIA_CLI_INTERNAL_ERROR` with message `Internal CLI error.`.
- Extended `platform.cli` Composer and runtime module dependencies to include `platform.errors`, while retaining the direct CLI dependency on `platform.redaction`.
- Updated the effective `micro`, `express`, `hybrid`, and `enterprise` module dependency closures to include `platform.errors` transitively without changing canonical preset roots or Kernel dependency-resolution algorithms.
- Extended the release installation catalog and consumer DependencySync package planning to include `coretsia/platform-errors`. The framework and Skeleton baseline install Errors transitively through CLI without adding a direct framework requirement or enabling runtime modules through Composer installation.
- Preserved Kernel UnitOfWork, Context, reset, HTTP rendering, Worker task-settlement, and runtime adapter ownership boundaries without introducing additional normalization or module-composition pipelines.

### Removed

- Removed the CLI-owned `CliErrorHandler` implementation and its dedicated normalization pipeline in favor of canonical handler consumption and CLI-owned mapper contribution.
- Removed the corresponding CLI handler test fixtures, replacing their coverage with canonical exception-mapper and handler integration tests.

### Security

- Enforced mandatory shared sensitive-data redaction for normalized error descriptors through `SensitiveDataRedactorInterface`, followed by strict contracts-owned descriptor reconstruction.
- Added fail-closed normalization behavior for invalid mapper output, registry failures, redaction failures, and descriptor reconstruction failures, using only fixed safe fallback values.
- Isolated correlation enrichment, mapper-failure logging, reporter execution, tracing, metrics, and timing failures from the canonical error-handling result. The runtime handler returns a safe descriptor after successful service construction.
- Preserved mapper-owned safe-by-construction error codes, public messages, and extensions without disclosing raw Throwable messages, stack traces, previous exceptions, credentials, payloads, sensitive context metadata, or absolute local paths.
- Prevented reporting configuration, severity filters, exclusions, sampling, or optional observability failures from disabling mapper dispatch, mandatory redaction, or safe fallback selection.

## v0.9.1

### Added

- Added deterministic configuration-defined CLI workflows through `workflow:list` and `workflow:run`, with validated workflow definitions, ordered command steps, and sequential fail-fast execution.
- Added platform-owned composite command execution for `workflow:run`, preserving exactly one Kernel CLI UnitOfWork per executed normal workflow step without creating an outer workflow UnitOfWork.
- Added lazy workflow catalog resolution, shared command-input validation, and structured workflow results with ordered step exit codes and output records.
- Added deterministic unknown-command suggestions derived from the final visible command catalog, with bounded Levenshtein matching, stable ranking, and a maximum of three suggestions.
- Expanded unit, contract, integration, and architecture test coverage for workflow configuration, discovery, execution, input validation, Kernel lifecycle, output safety, suggestions, and CLI diagnostics.
- Added ADR-0035 and updated CLI architecture, reserved tag, observability, and package documentation to describe composite workflows and their runtime boundaries.

### Changed

- Updated the default adaptive CLI output policy to use human-readable tables in both interactive and non-interactive environments.
- Enhanced the shared table formatter with readable nested maps, indexed lists, structured workflow step results, and whitespace-aware cell wrapping.
- Improved ultra-early `doctor` output with fixed human-readable runtime diagnostics while preserving dependency-free execution, deterministic readiness evaluation, and ANSI-free presentation.
- Consolidated repeatable-option normalization and structural input validation in the shared `CommandInputValidator` for direct and workflow-dispatched commands.
- Extended the existing command catalog and runner to support the single platform-owned composite execution contract while preserving normal command dispatch, lazy service resolution, and Kernel-owned lifecycle orchestration.
- Preserved the canonical `coretsia.cli-output@1` machine-readable JSON envelope and deterministic encoding under explicit `--format=json`.

### Fixed

- Eliminated quadratic array copying when parsing repeated valued CLI options while preserving argument order, option semantics, and deterministic validation errors.
- Improved nested CLI result presentation without serializing structured collections into table cells or changing the underlying output records.

### Security

- Preserved mandatory shared sensitive-data redaction and a single final output formatting boundary for aggregated workflow results, including nested command output records.
- Enforced bounded workflow definitions, strict command identity validation, rejection of nested composite execution, and safe deterministic workflow error diagnostics.
- Preserved fail-closed handling of workflow execution and output failures without exposing partial command output, raw arguments, option values, service identifiers, or exception internals.
- Maintained bounded CLI observability with one top-level composite command observation and separate observations for executed normal steps, without exposing workflow inputs or context-derived identifiers in composite telemetry.

## v0.9.0

### Added

- Added the packaged `coretsia` CLI executable and Composer-installed Skeleton project-root wrapper, providing canonical command invocation from both monorepo and consumer applications.
- Added deterministic command discovery through the Foundation `cli.command` DI tag, with typed command metadata, descriptor-driven input validation, lazy service resolution, and support for commands contributed by enabled external packages.
- Added CLI commands for Kernel-owned configuration validation, debugging, compilation, and hashing, module diagnostics, and cache verification through `KernelOpsInterface` with explicit application-target selection.
- Added an ultra-early `doctor` command for bounded runtime prerequisite diagnostics without requiring Kernel operations-host boot or generated runtime artifacts.
- Added configurable adaptive, JSON, table, and plain output presentation, CLI-global format and color overrides, deterministic output buffering, and fixed semantic ANSI color rendering.
- Added CLI command tracing, execution metrics, and safe completion logging with bounded attributes and failure-isolated observability.
- Expanded contract, unit, integration, and consumer-project test coverage for command discovery, external package commands, Kernel operations, CLI entrypoints, input validation, output determinism, redaction, and runtime module selection.

### Changed

- Replaced configuration-based command registration and direct command construction with container-backed command descriptors and owner-package service providers.
- Integrated normal CLI execution with the canonical Kernel Console source operations host, validated configuration, target-local `ModulePlan`, and exactly one Kernel CLI UnitOfWork per dispatched command.
- Updated `coretsia/framework` to require `coretsia/platform-cli` alongside `coretsia/core-kernel`, with `coretsia/platform-redaction` installed through the CLI Composer dependency closure.
- Updated canonical `micro`, `express`, `hybrid`, and `enterprise` presets to select `platform.cli` through Kernel module policy. Runtime module activation remains separate from Composer installation.
- Updated CLI configuration to use `cli.commands.overrides` for catalog presentation and `cli.output.*` for validated format, color, and table-rendering policies.
- Updated Worker commands to use the shared six-field `cli.command` metadata contract without command-specific discovery or dispatch paths.

### Removed

- Removed the legacy `cli.commands` FQCN registry, direct zero-argument command construction, and standalone CLI configuration-loading and dispatch paths.
- Removed the obsolete `tools/bin/coretsia` repository launcher in favor of delegation to the packaged CLI executable.
- Removed package-local CLI redaction implementation and configuration-based redaction enablement.
- Removed legacy CLI output formatting, command input, exception hierarchy, and global error-code registry implementations superseded by the new runtime boundaries.

### Security

- Enforced mandatory shared sensitive-data redaction for normal CLI output through the contracts-level redaction port, without a configuration or command-line disable switch.
- Added bounded, normalized command output with deterministic JSON-like value handling, ANSI-free JSON rendering, and single-final-newline output ownership.
- Enforced fail-closed command metadata, input, bootstrap, redaction, and rendering validation with stable, path-safe error diagnostics.
- Preserved safe-by-construction Kernel operation results and isolated CLI telemetry from raw arguments, configuration values, runtime paths, credentials, payloads, and exception internals.

## v0.8.0

### Added

- Introduced the config-free `coretsia/platform-redaction` runtime package for deterministic, fail-closed sensitive-data redaction of string and json-like diagnostic/output values.
- Added the contracts-level `SensitiveDataRedactorInterface`, immutable redaction context and result shapes, sensitivity kinds, disclosure modes, and stable redaction failure reasons.
- Added canonical sensitive-key and high-confidence value classification, recursive key-first traversal, complete sensitive-branch replacement, and deterministic domain-separated SHA-256 summaries.
- Added six explicit-target Kernel source-host operations for configuration, cache, and module workflows, reusing canonical bootstrap, module-resolution, configuration, and artifact pipelines without requiring generated runtime artifacts.
- Introduced Kernel-owned application dependency synchronization with explicit application targets, deterministic package planning, managed Composer root reconciliation, safe exact-argv process execution, project locking, durable recovery, and fresh-process installed-state verification.
- Added the versioned release installation catalog, deterministic catalog generation and validation tooling, and the consumer dependency-sync plan/review/apply adapter.
- Added the Foundation `ScopedFileLock` primitive for shared filesystem locking with domain-specific ownership and error handling.
- Expanded contract, unit, integration, and consumer-project test coverage for redaction, source-host operations, mode selection, dependency synchronization, recovery, and runtime isolation.

### Changed

- Refactored Kernel mode infrastructure so Phase A resolves namespace-bound preset policy and per-target overrides into `ModuleSelection`, while Phase B derives a deterministic `ModulePlan` from installed Composer metadata.
- Replaced the legacy mode preset selection model with the required/modules policy and explicit canonical and custom preset namespaces.
- Extended Foundation json-like normalization with an optional aggregate string-byte budget while preserving existing structural validation, traversal order, error precedence, and backward-compatible behavior when the budget is unset.
- Reused Foundation normalization, stable JSON encoding, and declarative container definitions for redaction instead of introducing duplicate validation, serialization, or runtime wiring mechanisms.
- Registered `platform.redaction` in Composer workspace metadata, the installation catalog, package index, and architecture dependency analysis, with `core.foundation` as its runtime module dependency.
- Updated runtime package scaffold synchronization and compliance checks to support packages without configuration roots, default configuration files, or placeholder config metadata.
- Aligned package documentation, public API declarations, runtime packaging conventions, architecture rules, and diagnostic, observability, secrets, configuration, and environment safety policies with the new runtime boundaries.

### Fixed

- Contained and incrementally discarded synchronous PHP output from mode preset sources while preserving caller-owned output buffers, error handlers, source validation, and deterministic invalid-source failure behavior.
- Strengthened documentation registration validation to detect missing, duplicate, and incorrectly ordered entries, with regression fixtures for invalid documentation layouts.

### Security

- Established shared sensitive-data redaction as a defense-in-depth mechanism while retaining producer-owned safe-by-construction diagnostic shapes and destination-specific schema restrictions.
- Enforced bounded redaction input and output, complete sensitive-branch replacement, safe failure messages, and fail-closed handling of invalid input, sensitive map keys, resource-limit violations, and internal failures.
- Made placeholder redaction the default and restricted length and hash metadata disclosure to explicitly approved owner policies; deterministic SHA-256 is not treated as declassification or protection against reconstruction of low-entropy values.
- Preserved restrictions on exporting raw secrets, environment values, payloads, credentials, SQL, local paths, exception internals, and unsafe observability attributes.
- Preserved lower-layer Core and Kernel Ops safe-by-construction ownership; classifier non-matches do not authorize emission to diagnostic or observability sinks.

## v0.7.0

### Added

- Introduced the public `coretsia/framework` aggregate runtime distribution as a standalone Composer metapackage.
- Introduced the public `coretsia/skeleton` application template for creating consumer applications through Composer.
- Added canonical repository tooling support for package discovery, release-line management, repository context resolution, and deterministic gate execution.
- Extended split publishing to support the framework and skeleton distributions alongside existing Coretsia packages.
- Added a repository-wide canonical license-header compliance gate with deterministic diagnostics for source code, documentation, configuration, metadata, and Graphviz artifacts.
- Added the canonical `kernel.modules_resolve` operation span with stable outcomes and observability-isolated tracing failures.
- Documented the cross-cutting production determinism contract in `DETERMINISM.md`, including semantic equivalence, artifact reproducibility, and explicitly excluded nondeterministic operational inputs.

### Changed

- Migrated publishable Composer products to the canonical `packages/**` repository topology.
- Consolidated development dependencies, Composer repositories, repository scripts, and the committed lock file under the root development workspace.
- Moved repository tooling to `tools/**` and mutable/generated repository state to `var/**`.
- Removed monorepo topology assumptions from runtime packages and separated repository source paths from consumer application paths.
- Migrated package discovery, split publishing, architecture checks, CI workflows, Git hooks, repository launchers, fixtures, and tests to the new topology.
- Updated canonical architecture, packaging, development, release, and operational documentation.
- Moved the monorepo release line to `0.7`, with workspace versions synchronized to `0.7.x-dev` and public internal package constraints to `^0.7.0`.
- Replaced the Kernel runtime-driver entrypoint compatibility boundary with `RuntimeDriverResolver`, retaining selector and driver-conflict policy in Kernel while assigning Worker module participation and runtime prerequisites to the Worker-owned entrypoint boundary.
- Consolidated configuration compilation, fingerprinting, artifact production, and cache verification around shared canonical module-resolution and configuration-source inputs.
- Preserved deterministic provider tag metadata across definition graphs, fingerprints, compiled containers, and runtime `TagRegistry` hydration.
- Graduated production-valid Phase 0 spike assets into their canonical Foundation, Kernel, Worker, and repository-tooling owners.
- Aligned architecture documentation, generated artifacts, package indexes, Deptrac graphs, and CI checks with the updated runtime, determinism, license-policy, and production ownership boundaries.

### Removed

- Removed the legacy root `framework/` and `skeleton/` workspace topology.
- Removed obsolete framework-local and skeleton-local development workspace assumptions and Composer lock files.
- Removed obsolete Phase 0 spike implementations, compatibility rails, and superseded repository-tooling paths after migrating their production-valid behavior to canonical owners.

### Fixed

- Canonicalized repository paths before containment checks to avoid false repository-path-outside-root failures on Windows CI.
- Made Worker PROC-host readiness marker publication atomic to prevent partial JSON reads during cross-process integration tests.
- Enforced single-active `UnitOfWork` ownership in `KernelRuntime`, deterministic overlap rejection, exact low-level handle tracking, and lifecycle release only after required reset cleanup.
- Closed the production compile-to-runtime lifecycle with end-to-end compilation, immutable generation, clean verification, artifact-only boot, container hydration, `UnitOfWork`, and reset coverage.
- Made immutable generation directory publication safe under concurrent creation.
- Strengthened production determinism across Foundation, Kernel, and Worker with canonical module-graph permutations, fixed cross-platform artifact vectors, physical-layout-independent generation, deterministic runtime verification projections, and stable worker-child ordering.

### Security

- Replaced executable interpretation of Kernel-generated PHP artifacts with strict canonical data parsing that rejects arbitrary PHP syntax before artifact contents are trusted.
- Secured Supervisor-to-Guardian and Guardian-to-ProcHost bootstrap through an authenticated child-launch boundary with parent-owned loopback listeners, private credentials, child connect-back authentication, and deterministic pre-auth cleanup.
- Removed the reserve-close-rebind authority gap while preserving Guardian generation fencing and worker-process containment.

## v0.6.0

### Added

- Publish-ready `coretsia/platform-worker` split package for long-running worker orchestration, persistent supervision, process isolation, task execution, and deterministic runtime safety.
- Persistent Worker supervisor lifecycle with readiness-gated startup, authenticated control transport, active-generation discovery, bounded shutdown, child reaping, and `max_requests` recycle.
- Worker process guardian with a guardian-held generation fence for PCNTL/PROC process ownership, supervisor-death containment, and cleanup-before-lock-release semantics.
- Cross-package Worker task-source SPI in `core/contracts` through `WorkerTaskType`, `WorkerTaskSourceInterface`, `WorkerTaskInterface`, and `WorkerTaskSourceContextInterface`, with exact-one discovery through the canonical `worker.task_source` reserved tag.
- `UnitOfWorkHandle` as the low-level KernelRuntime lifecycle handle while keeping timing tokens private to Kernel.
- Foundation-owned declarative runtime container definitions shared by source runtime registration, container compilation, and artifact-only boot.
- Immutable fingerprint-addressed artifact generations with transactional publication, generation locking, validated active-generation resolution, and generation-aware cache verification.
- SSoT/ADR document version metadata and documentation version drift validation.
- Expanded contract, unit, integration, crash-recovery, artifact-generation, runtime-driver, and cross-platform regression coverage.

### Changed

- Worker task execution now consumes real work through `WorkerTaskSourceInterface::receive()` instead of synthetic queue or HTTP task factories; `max_requests` counts real acquired task attempts only.
- Queue and HTTP task acquisition are transport/runtime adapter responsibilities. `platform/worker` owns orchestration, lifecycle, source selection, Kernel UnitOfWork execution, and deterministic settlement boundaries.
- Worker startup now fails before READY when the selected task source is missing, ambiguous, invalid, unresolvable, or not ready.
- Runtime-driver ownership is explicit: Kernel reads only Kernel-owned runtime configuration, HTTP selection uses `kernel.runtime.http_driver` with `http.classic` as the safe default, and Worker contributes its runtime driver through `RuntimeDriverContributions`.
- KernelRuntime UnitOfWork lifecycle semantics now preserve explicit before/after/reset responsibility and deterministic primary-failure precedence while keeping timing state private.
- Foundation, Kernel, and Worker runtime wiring now use canonical declarative container definitions, with compiled graphs derived directly from enabled module providers and included in artifact fingerprints.
- Artifact publication now uses atomic immutable generations instead of independently mutable flat artifacts; artifact cache resolution occurs during Bootstrap Phase A and propagates through runtime and worker boot.
- Foundation container and context ownership were tightened with strict `Container::has()` behavior, isolated concrete autowiring, deterministic object-free JSON-like normalization, and bounded context resource limits.
- Runtime and Foundation telemetry now report success only after successful completion and preserve deterministic failure outcomes without replacing primary failures.
- The monorepo release line moved to `0.6`, with workspace versions synchronized to `0.6.x-dev` and public internal package constraints to `^0.6.0`.

### Removed

- Worker-owned placeholder task factories: `TaskFactoryInternalInterface`, `QueueTaskFactory`, `HttpTaskFactory`, and synthetic/no-op task generation.
- Direct PSR HTTP message/server-handler ownership from `platform/worker`; HTTP runtime adapters own their HTTP contracts and transport dependencies.
- Legacy per-driver HTTP runtime booleans in favor of `kernel.runtime.http_driver`.
- Public UnitOfWork started/finished timing tokens; `durationMs` remains the public elapsed-time value.
- Worker-owned HTTP request-handler startup reasons tied to the removed generic HTTP task-factory boundary.

### Fixed

- Runtime entrypoint and driver compatibility checks now execute against validated configuration and explicit package-owned contributions before runtime-specific side effects.
- KernelRuntime failure precedence is deterministic across context initialization, hooks, task execution, reset, and settlement.
- ModulePlan, mode-preset, context, and container invariants now reject contradictory or unsafe state deterministically.
- Artifact fingerprinting, path validation, generation publication, and artifact-only boot now prevent mixed or stale runtime generations.
- Worker lifecycle operations are bound to the active generation, with deterministic handling of stale state, duplicate starts, config drift, readiness, control authentication, and supervisor crash recovery.
- Error descriptor extensions now enforce deterministic shape, semantic-channel, path-safety, recursion, and resource-budget limits.

### Security

- Worker control and process boundaries use per-supervisor authentication, descriptor isolation, and generation fencing until all owned children are terminated and reaped.
- Runtime, context, task-source, and error diagnostics reject or redact unsafe paths, identifiers, transport details, payloads, environment values, exception details, and other sensitive runtime data.
- Observability failures remain isolated from application and lifecycle behavior and cannot replace the canonical primary failure.

## v0.5.0

### Added

- Publish-ready `coretsia/core-kernel` package as the Core Kernel split package for Phase 1 runtime orchestration, boot, module planning, configuration, artifacts, compiled-container boot, and deterministic runtime guards.
- Core Kernel UnitOfWork runtime shapes:
  - `UnitOfWorkContext`;
  - `UnitOfWorkResult`;
  - `UnitOfWorkType`;
  - `Outcome`;
  - deterministic JSON-like context/result export and validation failures.
- Foundation-level JSON-like runtime value normalization through `JsonLikeNormalizer` and `JsonLikeNormalizationException`, reused by Kernel UnitOfWork shape normalization.
- KernelRuntime UnitOfWork SPI and lifecycle orchestration for format-neutral HTTP, CLI, worker, queue, and scheduler runtime adapters.
- Bootstrap Phase A boot services for explicit app target selection, bootstrap preset resolution, dotenv loading, env source precedence, and immutable env repository snapshots.
- Deterministic ModulePlan resolution:
  - Composer installed metadata discovery;
  - framework default mode presets;
  - skeleton mode override support;
  - deterministic module graph resolution;
  - required/optional/disabled module policy;
  - safe module-resolution diagnostics and observability.
- Config Phase B pipeline through `ConfigKernel`, including package defaults, skeleton config, application config, environment overlays, directive processing, rules loading, validation, and safe explain traces.
- Kernel artifact and cache verification pipeline for:
  - `module-manifest.php`;
  - `config.php`;
  - deterministic fingerprint inputs;
  - cache clean/dirty/invalid verification.
- Compiled `container@1` artifact pipeline with descriptor-based container compilation, canonical `container.php` artifact emission, and artifact-only runtime boot through compiled artifacts.
- Runtime driver guard and matrix locks for deterministic HTTP/background driver selection, conflict detection, and ModulePlan compatibility checks.
- Platform worker runtime package with long-running worker lifecycle, worker commands, task factory seams, state persistence, control transport, and KernelRuntime UoW execution boundary.
- AppBuilder boot smoke suite for Core Kernel:
  - micro preset resolves, compiles artifacts, and boots through compiled artifacts;
  - express preset fails deterministically with `CORETSIA_MODULE_REQUIRED_MISSING` until `platform.http` exists;
  - application-only custom preset names such as `worker-only` resolve through skeleton mode files.
- Split publishing coverage for:
  - `framework/packages/core/kernel` -> `coretsia/core-kernel`.

### Changed

- Framework default `express` mode preset now requires `platform.http`, making the HTTP/web runtime cutline explicit before Phase 2 platform HTTP availability.
- Modes SSoT now clarifies:
  - framework canonical preset names: `micro`, `express`, `hybrid`, `enterprise`;
  - owner-defined custom preset names as non-canonical names;
  - custom preset names MUST NOT use canonical framework names;
  - skeleton overrides MAY override framework canonical presets through `skeleton/config/modes/<canonical>.php`;
  - Express boot MUST fail deterministically with `CORETSIA_MODULE_REQUIRED_MISSING` until `platform.http` is present in the installed manifest.
- Runtime and observability boundaries were tightened across contracts, Foundation, Kernel, and worker packages:
  - public `ContextKeys` moved to `core/contracts`;
  - Foundation remains owner of context storage, write validation, reset behavior, and default observability bindings;
  - Kernel owns base UnitOfWork context writes and operation-boundary observability.
- Kernel, Foundation, worker, artifact, config, module-plan, reset, and runtime lifecycle services now consistently use provider-owned observability binding instead of business services depending on nullable observability dependencies or direct Noop implementation knowledge.
- KernelRuntime lifecycle handling was refactored to reduce duplicated control flow while preserving deterministic failure precedence.
- CI workflows were split into focused verification, prototype/tooling rails, and architecture generator idempotence evidence workflows.

### Fixed

- Stopwatch start/stop failures are now failure-silent across Kernel and Foundation runtime timing boundaries.
- ConfigKernel, ModulePlanResolver, KernelRuntime, and PriorityResetOrchestrator now route timing through safe wrappers so unavailable timing collapses deterministically to `0` without changing primary failure precedence.
- Reset observability, context diagnostics, correlation id reads, and container diagnostics were hardened to avoid leaking unsafe raw runtime values.
- Container diagnostics now hash suspicious, sensitive, unsafe, path-like, URL-like, SQL-like, token-like, credential-like, control-character, and overlong service ids while preserving readable safe FQCNs and conservative aliases.
- ConfigKernel observability was aligned with the global label allowlist by removing non-allowlisted count attributes while preserving canonical outcome metric labels.
- Release-line-driven workspace and package constraints were stabilized so package publishing checks do not depend on hardcoded dev-version expectations.

### Security

- Kernel, Foundation, and worker diagnostics now consistently prefer deterministic error codes, fixed reason tokens, sanitized context, and safe placeholders over raw paths, raw metadata, previous throwable messages, runtime values, or environment data.
- AppBuilder and boot smoke tests avoid stdout/stderr assertions, full exception message assertions, secrets, and absolute-path assertions.
- Runtime reset, UnitOfWork, config, artifact, module-plan, compiled-container, worker, and observability boundaries were reinforced to keep telemetry failures failure-silent and prevent diagnostics from changing business behavior or lifecycle failure precedence.

## v0.4.0

### Added

- Publish-ready `coretsia/core-foundation` package as the first runtime split package with Packagist-safe internal dependency constraints.
- Release-line SSoT at `framework/tools/release/release-line.json` for:
  - current release minor;
  - Composer workspace dev version;
  - public internal package dependency constraint.
- Release-line workspace synchronization commands:
  - `composer release-line:workspace:sync`;
  - `composer release-line:workspace:check`.
- Release-line package public constraint synchronization commands:
  - `composer release-line:public-constraints:sync`;
  - `composer release-line:public-constraints:check`.
- Packagist publish-safety gate:
  - `composer package-publish-safety:gate`.
- Generated Composer path repository `options.versions` for all discovered workspace packages.
- Split publishing allowlist coverage for:
  - `framework/packages/core/foundation` -> `coretsia/core-foundation`.

### Changed

- Managed Composer repository synchronization now derives package path repository versions from release-line `devVersion`.
- Framework workspace internal `coretsia/*` `require-dev` constraints are synchronized to release-line `devVersion`.
- Package `composer.json` internal `coretsia/*` dependency constraints are synchronized to release-line `publicConstraint`.
- `composer setup` now applies release-line workspace and package public constraint synchronization before installs.
- `composer ci` now checks release-line workspace and package public constraint drift before installs.
- `composer gates` now includes the Packagist publish-safety gate.
- Packaging and release documentation now define release-line package policy, Packagist-safe internal constraints, and tag-derived package versions.

### Fixed

- Stabilized workspace Composer repository fixtures and tests so release-line-driven package versions do not require hardcoded `0.4.x-dev` expectations.
- Fixed managed Composer repository synchronization tests to account for release-line metadata and fixture-local release-line data.

## v0.3.0

### Added

- Publish-ready `coretsia/core-dto-attribute` package as the canonical DTO marker attribute split package.
- Publish-ready `coretsia/devtools-internal-toolkit` package as the tooling-only deterministic helper split package for Coretsia devtools.
- Split publishing coverage for:
  - `framework/packages/core/dto-attribute` -> `coretsia/core-dto-attribute`;
  - `framework/packages/devtools/internal-toolkit` -> `coretsia/devtools-internal-toolkit`.

### Changed

- Clarify `coretsia/core-dto-attribute` package metadata and README scope around explicit DTO opt-in only.
- Clarify `coretsia/devtools-internal-toolkit` package metadata and README scope around tooling-only deterministic helpers and forbidden runtime usage.
- Extend split publishing automation beyond `coretsia/core-contracts` to support the new public split repositories.

## v0.2.0

### Added

- Publish-ready `coretsia/core-contracts` package as the first public split package.
- Phase 1 contracts baseline for context, observability, errors, runtime reset/UoW, modules, modes, config/env, routing/http-app, validation, mail, database, filesystem, secrets, profiling, and rate-limit ports.
- Cross-cutting noop contract test coverage for contract-only noop implementations.

### Changed

- Lock HTTP middleware taxonomy and cross-cutting runtime invariants in `docs/ssot/http-middleware-catalog.md`.
- Register the HTTP Middleware Catalog SSoT in `docs/ssot/INDEX.md`.

## v0.1.0

### Added

- Initial monorepo structure:
  - `framework/`, `skeleton/`, `docs/`, `framework/tools/`.
- Roadmap scaffolding (`docs/roadmap/**`) and SSoT index layout (`docs/ssot/**`).
- Phase 0 / Prelude rails baseline:
  - gates,
  - determinism expectations,
  - boundary rules.
- Canonical monorepo packaging law:
  - `framework/packages/<layer>/<slug>/`,
  - composer name `coretsia/<layer>-<slug>`,
  - deterministic namespace mapping.
- Canonical repo entrypoints and “run from repo root” workflow:
  - `composer setup`,
  - `composer test`,
  - `composer ci`.
- Managed Composer repositories policy.
- Lock determinism policy.
- Tooling boundary law.
- SSoT-first development workflow.

### Changed

- Documentation strategy: single-source invariants moved into focused SSoT docs; non-SSoT docs must link to SSoT for truth.

### Security

- Deterministic output and redaction policy for tooling/gates:
  - code-first output,
  - no secrets/PII in diagnostics, logs, artifacts, or docs.
