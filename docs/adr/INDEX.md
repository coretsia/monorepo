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
- Every ADR document MUST be registered here exactly once.
- This index MUST contain at least one document registration.
- This index MUST NOT contain forward references:
  - links MUST point only to existing files.
- This index MUST NOT contain unstable fields:
  - no dates, no “last updated”, no timestamps.

### Document metadata (MUST)

Every ADR document MUST contain a fenced `yaml` metadata block immediately following its document H1, with only blank lines permitted between the heading and the metadata block.

The metadata block MUST contain exactly the following keys in the specified order:

```yaml
status: accepted
owner: core/contracts
```

- `status` MUST use one of the canonical ADR status values defined below.
- `owner` MUST identify the responsible package by its canonical `package_id`, or use `repo` for repository-owned documentation.
- Each metadata value MUST be a single non-empty unquoted scalar.
- Missing, duplicate, unknown, wrong-order, or malformed metadata keys and values MUST be rejected.
- `adrVersion` MUST NOT be defined as ADR document metadata.

These metadata rules apply only to the document metadata block, not to runtime fields, schema versions, or examples in the document body.

This index itself is exempt from the document metadata block requirement.

### ADR status vocabulary (single-choice)

The canonical ADR status vocabulary is:

- proposed: Decision proposed.
- accepted: Decision accepted.
- superseded: Decision replaced by another ADR.
- rejected: Decision rejected.
- deprecated: Decision no longer recommended.

ADR status describes the architectural decision lifecycle and MUST remain independent of the monorepo release version and stability.

Status values are case-sensitive. Alternative status values and aliases MUST NOT be used.

### Supersession references (MUST)

An ADR with `status: superseded` MUST contain exactly one section headed `## Superseded by`.

That section MUST contain exactly one visible Markdown link to an existing replacement ADR in the same ADR directory.

- The replacement link MUST use the canonical ADR filename, optionally prefixed with `./`.
- The replacement MUST be a different ADR.
- Missing replacement documents, self-references, and supersession cycles MUST be rejected.
- Comments, code examples, images, and links outside the supersession section MUST NOT be interpreted as supersession references.

Supersession references are expressed in the document body. Additional metadata keys MUST NOT be introduced for supersession.

### Document registration (MUST)

- Entry format is single-choice (one line per document):
  - `- [<title>](./<filename>.md) — owner: <package_id|repo> — scope: <tokens>`
- The registered owner MUST equal the document metadata owner.
- Scope MUST consist of comma-separated lower-case alphanumeric tokens, optionally composed of hyphen-separated segments, without whitespace.
- Each registration MUST point to an existing regular Markdown document directly within `docs/adr/`.
- Registration paths MUST use canonical filenames with exact case. Traversal, path aliases, symlinks, and nested Markdown documents are forbidden.
- Every local ADR document, except this index, MUST have exactly one registration.
- Duplicate and malformed registrations MUST be rejected.
- ADR identifiers MUST remain stable.
- ADR status MUST be defined in the ADR document metadata and MUST NOT be duplicated in the index.
- Ordering MUST be deterministic:
  - section order is fixed;
  - entries inside a section are sorted by `relative-path` using byte-order `strcmp` (locale-independent).
- Cross-index navigation references are navigation entries, not ADR document registrations.

### Documentation version policy (MUST)

ADR documents inherit the documentation version of the selected monorepo source commit or release tag. Independent ADR document versions MUST NOT be introduced.

Documentation publication is governed by the [Packaging strategy](../architecture/PACKAGING.md#127-documentation-split-publishing-must).

## Architecture Decision Records

- [ADR-0001: Module descriptor, manifest reader, and mode preset contracts](./ADR-0001-module-descriptor-manifest-modepreset-ports.md) — owner: core/contracts — scope: contracts,manifest,module,module-descriptor,mode-preset
- [ADR-0002: Config, env, source tracking, and directive invariants](./ADR-0002-config-env-source-tracking-directives-invariants.md) — owner: core/contracts — scope: config,contracts,directives,env,source-tracking
- [ADR-0003: Observability, ErrorDescriptor, health, and profiling ports](./ADR-0003-observability-errordescriptor-health-profiling-ports.md) — owner: core/contracts — scope: contracts,error-descriptor,errors,health,observability,profiling
- [ADR-0004: Foundation json-like runtime values](./ADR-0004-foundation-json-like-runtime-values.md) — owner: core/foundation — scope: foundation,json-like,normalization,runtime,serialization
- [ADR-0005: Routing and HttpApp ports](./ADR-0005-routing-httpapp-ports.md) — owner: core/contracts — scope: contracts,http-app,routing,ports
- [ADR-0006: Reset interface and UoW hooks](./ADR-0006-reset-interface-uow-hooks.md) — owner: core/contracts — scope: contracts,reset,uow,hooks,runtime
- [ADR-0007: Validation ports](./ADR-0007-validation-ports.md) — owner: core/contracts — scope: contracts,errors,validation,ports
- [ADR-0008: Filesystem ports](./ADR-0008-filesystem-ports.md) — owner: core/contracts — scope: contracts,filesystem,ports
- [ADR-0009: Database and migrations ports](./ADR-0009-database-and-migrations-ports.md) — owner: core/contracts — scope: contracts,database,migrations,ports
- [ADR-0010: Sensitive data redaction boundary](./ADR-0010-sensitive-data-redaction-boundary.md) — owner: platform/redaction — scope: classification,contracts,redaction,security
- [ADR-0011: Rate limit ports](./ADR-0011-ratelimit-ports.md) — owner: core/contracts — scope: contracts,ports,rate-limit,redaction
- [ADR-0012: Mail port](./ADR-0012-mail-port.md) — owner: core/contracts — scope: contracts,mail,ports,redaction
- [ADR-0013: Secrets port](./ADR-0013-secrets-port.md) — owner: core/contracts — scope: contracts,secrets,redaction
- [ADR-0014: DI container, tags, deterministic ordering, and reset orchestration](./ADR-0014-di-container-tags-deterministic-order-reset-orchestration.md) — owner: core/foundation — scope: container,di,ordering,reset,runtime,tags
- [ADR-0015: ContextBag, ContextStore, and CorrelationId](./ADR-0015-context-bag-context-store-correlation-id.md) — owner: core/foundation — scope: context,context-bag,context-store,correlation-id,runtime
- [ADR-0016: Clock, IDs, and Stopwatch](./ADR-0016-clock-ids-stopwatch.md) — owner: core/foundation — scope: clock,duration,ids,runtime,time
- [ADR-0017: Persistent worker supervisor and application worker](./ADR-0017-persistent-worker-supervisor-application-worker.md) — owner: platform/worker — scope: application-worker,control,long-running,process-driver,supervisor,worker
- [ADR-0018: Platform routing compiled routes](./ADR-0018-platform-routing-compiled-routes.md) — owner: platform/routing — scope: artifacts,compilation,grouping,matching,readiness,routing
- [ADR-0019: Enhanced reset for long-running services](./ADR-0019-enhanced-reset-long-running.md) — owner: core/foundation — scope: long-running,observability,reset,runtime
- [ADR-0020: Kernel runtime UnitOfWork SPI](./ADR-0020-kernel-runtime-uow-spi.md) — owner: core/kernel — scope: contracts,hooks,kernel,runtime,spi,uow
- [ADR-0021: UnitOfWork context shape](./ADR-0021-unit-of-work-context-shape.md) — owner: core/kernel — scope: context,kernel,shape,uow
- [ADR-0022: UnitOfWork result and outcome policy](./ADR-0022-unit-of-work-result-outcome-policy.md) — owner: core/kernel — scope: lifecycle,outcome,result,uow
- [ADR-0023: Kernel Bootstrap Phase A](./ADR-0023-kernel-bootstrap-phase-a.md) — owner: core/kernel — scope: bootstrap,config,env,kernel,phase-a
- [ADR-0024: Kernel module plan resolution](./ADR-0024-kernel-module-plan-resolution.md) — owner: core/kernel — scope: composer,discovery,kernel,module-plan,presets,resolution
- [ADR-0025: Kernel module conflicts and exclusion policy](./ADR-0025-kernel-conflicts-exclusion-policy.md) — owner: core/kernel — scope: conflicts,exclusion,graph,kernel,module-plan,policy
- [ADR-0026: Config Kernel Merge, Directives, and Reserved Namespaces](./ADR-0026-config-kernel-merge-directives-reserved-namespaces.md) — owner: core/kernel — scope: config,directives,kernel,merge,reserved-namespaces
- [ADR-0027: Runtime driver resolution and compatibility matrix](./ADR-0027-runtime-driver-resolution.md) — owner: core/kernel — scope: kernel,matrix,resolution,runtime,runtime-drivers
- [ADR-0028: Kernel Artifacts, Fingerprint, and Cache Verification](./ADR-0028-kernel-artifacts-fingerprint-cache-verify.md) — owner: core/kernel — scope: artifacts,cache-verify,fingerprint,kernel
- [ADR-0029: Kernel compiled container artifact](./ADR-0029-kernel-container-compile-artifact.md) — owner: core/kernel — scope: artifacts,boot,container,kernel,runtime
- [ADR-0030: Canonical Runtime Container Definitions](./ADR-0030-canonical-runtime-container-definitions.md) — owner: core/foundation — scope: container,definitions,di,foundation,runtime
- [ADR-0031: Atomic Artifact Generations](./ADR-0031-atomic-artifact-generations.md) — owner: core/kernel — scope: artifacts,atomic,generations,kernel,publication,storage
- [ADR-0032: Process-Exec Descriptor Safety](./ADR-0032-process-exec-descriptor-safety.md) — owner: repo — scope: descriptors,exec,fork,process,runtime,safety
- [ADR-0033: Application Dependency Synchronization from Configuration-Owned Installation Intent](./ADR-0033-application-dependency-sync-installation-intent.md) — owner: core/kernel — scope: composer,dependency-sync,installation-intent,kernel,modules,verification
- [ADR-0034: CLI Tag-First Command Catalog and Kernel Operations Consumption](./ADR-0034-cli-tag-first-command-catalog.md) — owner: platform/cli — scope: catalog,cli,commands,discovery,kernel-ops,output,redaction,tags
- [ADR-0035: CLI Composite Workflows and Deterministic Suggestions](./ADR-0035-cli-composite-workflows.md) — owner: platform/cli — scope: catalog,cli,composite,output,suggestions,uow,workflows
- [ADR-0036: Platform errors ErrorHandler and ExceptionMapper registry](./ADR-0036-platform-errors-errorhandler-exception-mapper.md) — owner: platform/errors — scope: error-handler,errors,exception-mapper,normalization,redaction,registry,runtime
- [ADR-0037: Platform logging PSR-3 backend and sink safety](./ADR-0037-platform-logging-psr3.md) — owner: platform/logging — scope: admission,logging,redaction,runtime,serialization
- [ADR-0038: Platform tracing W3C traceparent propagation](./ADR-0038-platform-tracing-w3c-propagation.md) — owner: platform/tracing — scope: context,foundation,propagation,security,traceparent,tracing,w3c
- [ADR-0039: Platform metrics noop baseline](./ADR-0039-platform-metrics-noop-baseline.md) — owner: platform/metrics — scope: admission,container,di,labels,metrics,noop,runtime
- [ADR-0040: Platform Problem Details HTTP adaptation](./ADR-0040-platform-problem-details-http-adaptation.md) — owner: platform/problem-details — scope: errors,http,problem-details,rfc7807,rfc9457,security
- [ADR-0041: Platform HTTP runtime pipeline and wiring](./ADR-0041-platform-http-runtime-pipeline-wiring.md) — owner: platform/http — scope: container,di,http,middleware,pipeline,psr-17,runtime
- [ADR-0042: System route table and reserved-path matching](./ADR-0042-system-route-table-and-reserved-path-matching.md) — owner: core/foundation — scope: http,matching,ownership,registry,reserved-paths,routing,versioning
- [ADR-0043: Platform HTTP App router middleware and action invoker](./ADR-0043-platform-http-app-router-middleware-action-invoker.md) — owner: platform/http-app — scope: actions,dispatch,http,http-app,middleware,routing
- [ADR-0044: CORS middleware](./ADR-0044-cors-middleware.md) — owner: platform/http — scope: cors,http,middleware,observability,preflight,response-finalization
- [ADR-0045: Method override middleware](./ADR-0045-method-override-middleware.md) — owner: platform/http — scope: http,method-override,middleware,observability,routing,security
- [ADR-0046: Content negotiation middleware](./ADR-0046-content-negotiation-middleware.md) — owner: platform/http — scope: content-negotiation,context,http,middleware,observability,response-format

## Cross-references

- [SSoT Index](../ssot/INDEX.md) — owner: repo — scope: navigation
