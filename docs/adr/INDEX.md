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

# ADR Index

This document is the single navigation entrypoint for all ADR (Architecture Decision Record) documents.

## Invariants (MUST)

- This index MUST be the only canonical navigation entrypoint for ADR docs.
- ADR docs MUST be registered here exactly once.
- This index MUST NOT contain forward references:
  - links MUST point only to existing files.
- This index MUST NOT contain unstable fields:
  - no dates, no “last updated”, no timestamps.
- Stable document version metadata is allowed:
  - `adrVersion` is a deterministic positive integer;
  - current pre-accepted ADR documents use `adrVersion: 1`;
  - `adrVersion` is not a date, timestamp, or freshness marker.
- Ordering MUST be deterministic:
  - sections order is fixed;
  - entries inside a section are sorted by `relative-path` using byte-order `strcmp` (locale-independent).
- Entry format is single-choice (one line per file):
  - `- [<title>](<relative-path>) — owner: <package_id|repo> — adrVersion: <int> — scope: <tokens>`

## Architecture Decision Records

- [ADR-0001: Module descriptor, manifest reader, and mode preset contracts](./ADR-0001-module-descriptor-manifest-modepreset-ports.md) — owner: core/contracts — adrVersion: 1 — scope: contracts,manifest,module,module-descriptor,mode-preset
- [ADR-0002: Config, env, source tracking, and directive invariants](./ADR-0002-config-env-source-tracking-directives-invariants.md) — owner: core/contracts — adrVersion: 1 — scope: config,contracts,directives,env,source-tracking
- [ADR-0003: Observability, ErrorDescriptor, health, and profiling ports](./ADR-0003-observability-errordescriptor-health-profiling-ports.md) — owner: core/contracts — adrVersion: 1 — scope: contracts,error-descriptor,errors,health,observability,profiling
- [ADR-0004: Foundation json-like runtime values](./ADR-0004-foundation-json-like-runtime-values.md) — owner: core/foundation — adrVersion: 1 — scope: foundation,json-like,normalization,runtime,serialization
- [ADR-0005: Routing and HttpApp ports](./ADR-0005-routing-httpapp-ports.md) — owner: core/contracts — adrVersion: 1 — scope: contracts,http-app,routing,ports
- [ADR-0006: Reset interface and UoW hooks](./ADR-0006-reset-interface-uow-hooks.md) — owner: core/contracts — adrVersion: 1 — scope: contracts,reset,uow,hooks,runtime
- [ADR-0007: Validation ports](./ADR-0007-validation-ports.md) — owner: core/contracts — adrVersion: 1 — scope: contracts,errors,validation,ports
- [ADR-0008: Filesystem ports](./ADR-0008-filesystem-ports.md) — owner: core/contracts — adrVersion: 1 — scope: contracts,filesystem,ports
- [ADR-0009: Database and migrations ports](./ADR-0009-database-and-migrations-ports.md) — owner: core/contracts — adrVersion: 1 — scope: contracts,database,migrations,ports
- [ADR-0010: Sensitive data redaction boundary](./ADR-0010-sensitive-data-redaction-boundary.md) — owner: platform/redaction — adrVersion: 1 — scope: classification,contracts,redaction,security
- [ADR-0011: Rate limit ports](./ADR-0011-ratelimit-ports.md) — owner: core/contracts — adrVersion: 1 — scope: contracts,ports,rate-limit,redaction
- [ADR-0012: Mail port](./ADR-0012-mail-port.md) — owner: core/contracts — adrVersion: 1 — scope: contracts,mail,ports,redaction
- [ADR-0013: Secrets port](./ADR-0013-secrets-port.md) — owner: core/contracts — adrVersion: 1 — scope: contracts,secrets,redaction
- [ADR-0014: DI container, tags, deterministic ordering, and reset orchestration](./ADR-0014-di-container-tags-deterministic-order-reset-orchestration.md) — owner: core/foundation — adrVersion: 1 — scope: container,di,ordering,reset,runtime,tags
- [ADR-0015: ContextBag, ContextStore, and CorrelationId](./ADR-0015-context-bag-context-store-correlation-id.md) — owner: core/foundation — adrVersion: 1 — scope: context,context-bag,context-store,correlation-id,runtime
- [ADR-0016: Clock, IDs, and Stopwatch](./ADR-0016-clock-ids-stopwatch.md) — owner: core/foundation — adrVersion: 1 — scope: clock,duration,ids,runtime,time
- [ADR-0017: Persistent worker supervisor and application worker](./ADR-0017-persistent-worker-supervisor-application-worker.md) — owner: platform/worker — adrVersion: 1 — scope: application-worker,control,long-running,process-driver,supervisor,worker
- [ADR-0018: Platform routing compiled routes](./ADR-0018-platform-routing-compiled-routes.md) — owner: platform/routing — adrVersion: 1 — scope: artifacts,compilation,grouping,matching,readiness,routing
- [ADR-0019: Enhanced reset for long-running services](./ADR-0019-enhanced-reset-long-running.md) — owner: core/foundation — adrVersion: 1 — scope: long-running,observability,reset,runtime
- [ADR-0020: Kernel runtime UnitOfWork SPI](./ADR-0020-kernel-runtime-uow-spi.md) — owner: core/kernel — adrVersion: 1 — scope: contracts,hooks,kernel,runtime,spi,uow
- [ADR-0021: UnitOfWork context shape](./ADR-0021-unit-of-work-context-shape.md) — owner: core/kernel — adrVersion: 1 — scope: context,kernel,shape,uow
- [ADR-0022: UnitOfWork result and outcome policy](./ADR-0022-unit-of-work-result-outcome-policy.md) — owner: core/kernel — adrVersion: 1 — scope: lifecycle,outcome,result,uow
- [ADR-0023: Kernel Bootstrap Phase A](./ADR-0023-kernel-bootstrap-phase-a.md) — owner: core/kernel — adrVersion: 1 — scope: bootstrap,config,env,kernel,phase-a
- [ADR-0024: Kernel module plan resolution](./ADR-0024-kernel-module-plan-resolution.md) — owner: core/kernel — adrVersion: 1 — scope: composer,discovery,kernel,module-plan,presets,resolution
- [ADR-0025: Kernel module conflicts and exclusion policy](./ADR-0025-kernel-conflicts-exclusion-policy.md) — owner: core/kernel — adrVersion: 1 — scope: conflicts,exclusion,graph,kernel,module-plan,policy
- [ADR-0026: Config Kernel Merge, Directives, and Reserved Namespaces](./ADR-0026-config-kernel-merge-directives-reserved-namespaces.md) — owner: core/kernel — adrVersion: 1 — scope: config,directives,kernel,merge,reserved-namespaces
- [ADR-0027: Runtime driver resolution and compatibility matrix](./ADR-0027-runtime-driver-resolution.md) — owner: core/kernel — adrVersion: 1 — scope: kernel,matrix,resolution,runtime,runtime-drivers
- [ADR-0028: Kernel Artifacts, Fingerprint, and Cache Verification](./ADR-0028-kernel-artifacts-fingerprint-cache-verify.md) — owner: core/kernel — adrVersion: 1 — scope: artifacts,cache-verify,fingerprint,kernel
- [ADR-0029: Kernel compiled container artifact](./ADR-0029-kernel-container-compile-artifact.md) — owner: core/kernel — adrVersion: 1 — scope: artifacts,boot,container,kernel,runtime
- [ADR-0030: Canonical Runtime Container Definitions](./ADR-0030-canonical-runtime-container-definitions.md) — owner: core/foundation — adrVersion: 1 — scope: container,definitions,di,foundation,runtime
- [ADR-0031: Atomic Artifact Generations](./ADR-0031-atomic-artifact-generations.md) — owner: core/kernel — adrVersion: 1 — scope: artifacts,atomic,generations,kernel,publication,storage
- [ADR-0032: Process-Exec Descriptor Safety](./ADR-0032-process-exec-descriptor-safety.md) — owner: repo — adrVersion: 1 — scope: descriptors,exec,fork,process,runtime,safety
- [ADR-0033: Application Dependency Synchronization from Configuration-Owned Installation Intent](./ADR-0033-application-dependency-sync-installation-intent.md) — owner: core/kernel — adrVersion: 1 — scope: composer,dependency-sync,installation-intent,kernel,modules,verification
- [ADR-0034: CLI Tag-First Command Catalog and Kernel Operations Consumption](./ADR-0034-cli-tag-first-command-catalog.md) — owner: platform/cli — adrVersion: 1 — scope: catalog,cli,commands,discovery,kernel-ops,output,redaction,tags
- [ADR-0035: CLI Composite Workflows and Deterministic Suggestions](./ADR-0035-cli-composite-workflows.md) — owner: platform/cli — adrVersion: 1 — scope: catalog,cli,composite,output,suggestions,uow,workflows
- [ADR-0036: Platform errors ErrorHandler and ExceptionMapper registry](./ADR-0036-platform-errors-errorhandler-exception-mapper.md) — owner: platform/errors — adrVersion: 1 — scope: error-handler,errors,exception-mapper,normalization,redaction,registry,runtime
- [ADR-0037: Platform logging PSR-3 backend and sink safety](./ADR-0037-platform-logging-psr3.md) — owner: platform/logging — adrVersion: 1 — scope: admission,logging,redaction,runtime,serialization
- [ADR-0038: Platform tracing W3C traceparent propagation](./ADR-0038-platform-tracing-w3c-propagation.md) — owner: platform/tracing — adrVersion: 1 — scope: context,foundation,propagation,security,traceparent,tracing,w3c
- [ADR-0039: Platform metrics noop baseline](./ADR-0039-platform-metrics-noop-baseline.md) — owner: platform/metrics — adrVersion: 1 — scope: admission,container,di,labels,metrics,noop,runtime
- [ADR-0040: Platform Problem Details HTTP adaptation](./ADR-0040-platform-problem-details-http-adaptation.md) — owner: platform/problem-details — adrVersion: 1 — scope: errors,http,problem-details,rfc7807,rfc9457,security
- [ADR-0041: Platform HTTP runtime pipeline and wiring](./ADR-0041-platform-http-runtime-pipeline-wiring.md) — owner: platform/http — adrVersion: 1 — scope: container,di,http,middleware,pipeline,psr-17,runtime
- [ADR-0042: System route table and reserved-path matching](./ADR-0042-system-route-table-and-reserved-path-matching.md) — owner: core/foundation — adrVersion: 1 — scope: http,matching,ownership,registry,reserved-paths,routing,versioning
- [ADR-0043: Platform HTTP App router middleware and action invoker](./ADR-0043-platform-http-app-router-middleware-action-invoker.md) — owner: platform/http-app — adrVersion: 1 — scope: actions,dispatch,http,http-app,middleware,routing
- [ADR-0044: CORS middleware](./ADR-0044-cors-middleware.md) — owner: platform/http — adrVersion: 1 — scope: cors,http,middleware,observability,preflight,response-finalization
- [ADR-0045: Method override middleware](./ADR-0045-method-override-middleware.md) — owner: platform/http — adrVersion: 1 — scope: http,method-override,middleware,observability,routing,security
- [ADR-0046: Content negotiation middleware](./ADR-0046-content-negotiation-middleware.md) — owner: platform/http — adrVersion: 1 — scope: content-negotiation,context,http,middleware,observability,response-format

## Cross-references

- [SSoT Index](../ssot/INDEX.md) — owner: repo — scope: navigation
