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

# SSoT Index

This document is the single navigation entrypoint for all SSoT (Single Source of Truth) documents.

## Invariants (MUST)

- This index MUST be the only canonical navigation entrypoint for SSoT docs.
- Every SSoT document MUST be registered here exactly once.
- This index MUST contain at least one document registration.
- This index MUST NOT contain forward references:
  - links MUST point only to existing files.
- This index MUST NOT contain unstable fields:
  - no dates, no “last updated”, no timestamps.

### Document metadata (MUST)

Every SSoT document MUST contain a fenced `yaml` metadata block immediately following its document H1, with only blank lines permitted between the heading and the metadata block.

The metadata block MUST contain exactly one key:

```yaml
owner: core/kernel
```

- `owner` MUST identify the responsible package by its canonical `package_id`, or use `repo` for repository-owned documentation.
- The owner value MUST be a single non-empty unquoted scalar.
- Missing, duplicate, unknown, or malformed metadata keys and values MUST be rejected.
- `ssotVersion` and `status` MUST NOT be defined as SSoT document metadata.

These metadata rules apply only to the document metadata block, not to runtime fields, schema versions, or examples in the document body.

This index itself is exempt from the document metadata block requirement.

### Document registration (MUST)

- Entry format is single-choice (one line per document):
  - `- [<title>](./<filename>.md) — owner: <package_id|repo> — scope: <tokens>`
- The registered owner MUST equal the document metadata owner.
- Scope MUST consist of comma-separated lower-case alphanumeric tokens, optionally composed of hyphen-separated segments, without whitespace.
- Each registration MUST point to an existing regular Markdown document directly within `docs/ssot/`.
- Registration paths MUST use canonical filenames with exact case. Traversal, path aliases, symlinks, and nested Markdown documents are forbidden.
- Every local SSoT document, except this index, MUST have exactly one registration.
- Duplicate and malformed registrations MUST be rejected.
- Ordering MUST be deterministic:
  - section order is fixed;
  - entries inside a section are sorted by `relative-path` using byte-order `strcmp` (locale-independent).
- Cross-index navigation references are navigation entries, not SSoT document registrations.

### Documentation version policy (MUST)

SSoT documents MUST describe the current contracts, shapes, policies, and invariants of the selected monorepo source commit or release tag.

When an implementation or contract changes, its SSoT documentation MUST describe the resulting current implementation. Parallel historical contract definitions MUST NOT be retained in current SSoT documents.

Historical contract definitions remain available through Git history and the corresponding release tags.

Documentation inherits the monorepo release version and stability. Independent SSoT document versions or release stability metadata MUST NOT be introduced.

Documentation publication is governed by the [Packaging strategy](../architecture/PACKAGING.md#127-documentation-split-publishing-must). Release version selection and procedures are defined in the [Releasing guide](../guides/releasing.md).

## Registries

- [Artifact Header and Schema Registry](./artifacts.md) — owner: repo — scope: artifacts,determinism,envelope,registry,schema
- [Config Roots Registry](./config-roots.md) — owner: repo — scope: config,ownership,registry,roots
- [Observability Naming, Metrics Catalog, and Labels Allowlist](./observability.md) — owner: repo — scope: labels,metrics-catalog,observability,redaction,registry,spans
- [System Route Table SSoT](./system-route-table.md) — owner: core/foundation — scope: http,ownership,registry,reserved-paths,routing,versioning
- [Tag Registry](./tags.md) — owner: repo — scope: di,ownership,registry,tags

## Policies

- [DTO Policy](./dto-policy.md) — owner: repo — scope: dto,marker,policy,transport

## Shapes and Contracts

- [Application Dependency Sync SSoT](./application-dependency-sync.md) — owner: core/kernel — scope: composer,dependency-sync,installation-intent,kernel,modules,verification
- [Config and env SSoT](./config-and-env.md) — owner: core/contracts — scope: config,contracts,directives,env,ruleset,source-tracking
- [Config Directives Examples](./config-directives.md) — owner: core/kernel — scope: config,directives,examples,merge,runtime
- [Config Merge Order](./config-merge-order.md) — owner: core/kernel — scope: config,kernel,merge,phase-b,precedence
- [Config Precedence Matrix](./config-precedence-matrix.md) — owner: core/kernel — scope: config,kernel,matrix,precedence,source-tracking
- [Database Contracts SSoT](./database-contracts.md) — owner: core/contracts — scope: contracts,database,ports,redaction
- [ErrorDescriptor SSoT](./error-descriptor.md) — owner: core/contracts — scope: contracts,error-descriptor,errors,redaction,shape
- [Errors Boundary SSoT](./errors-boundary.md) — owner: core/contracts — scope: boundary,contracts,errors,normalization,runtime
- [Filesystem Contracts SSoT](./filesystem-contracts.md) — owner: core/contracts — scope: contracts,filesystem,ports,redaction
- [HTTP Middleware Catalog SSoT](./http-middleware-catalog.md) — owner: platform/http — scope: http,middleware,redaction,runtime,taxonomy
- [Mail Contracts SSoT](./mail-contracts.md) — owner: core/contracts — scope: contracts,mail,ports,redaction
- [Migrations Contracts SSoT](./migrations-contracts.md) — owner: core/contracts — scope: contracts,database,migrations,ports
- [Modes SSoT](./modes.md) — owner: core/contracts — scope: contracts,mode-preset,modes,presets
- [Modules and manifests SSoT](./modules-and-manifests.md) — owner: core/contracts — scope: contracts,manifest,module,module-descriptor,module-id
- [Observability and Errors SSoT](./observability-and-errors.md) — owner: core/contracts — scope: contracts,error-descriptor,errors,observability,redaction
- [Problem Details SSoT](./problem-details.md) — owner: platform/problem-details — scope: errors,http,problem-details,rfc7807,rfc9457,security
- [Profiling Ports SSoT](./profiling-ports.md) — owner: core/contracts — scope: contracts,observability,profiling,redaction,uow
- [Rate Limit Contracts SSoT](./rate-limit-contracts.md) — owner: core/contracts — scope: contracts,ports,rate-limit,redaction
- [Routing and HttpApp Contracts SSoT](./routing-and-http-app-contracts.md) — owner: core/contracts — scope: contracts,http-app,routing,ports,redaction
- [Secrets Contracts SSoT](./secrets-contracts.md) — owner: core/contracts — scope: contracts,redaction,secrets
- [Sensitive Data Redaction SSoT](./sensitive-data-redaction.md) — owner: platform/redaction — scope: classification,contracts,redaction,security
- [UoW and Reset Contracts SSoT](./uow-and-reset-contracts.md) — owner: core/contracts — scope: contracts,reset,uow,hooks,runtime
- [UnitOfWork Outcome Policy SSoT](./uow-outcome-policy.md) — owner: core/kernel — scope: lifecycle,mapping,outcome,policy,uow
- [UnitOfWork Shapes SSoT](./uow-shapes.md) — owner: core/kernel — scope: context,json-like,result,shape,uow
- [Validation Contracts SSoT](./validation-contracts.md) — owner: core/contracts — scope: contracts,errors,redaction,validation

## Runtime Invariants

- [Artifact Generations](./artifact-generations.md) — owner: core/kernel — scope: artifacts,atomic,determinism,generations,publication,storage
- [Artifacts and Fingerprint Behavior](./artifacts-and-fingerprint.md) — owner: core/kernel — scope: artifacts,determinism,fingerprint,kernel,production
- [Cache Verification Semantics](./cache-verify.md) — owner: core/kernel — scope: artifacts,cache,kernel,verification
- [Compiled Container Payload and Artifact-Only Boot Semantics](./compiled-container.md) — owner: core/kernel — scope: artifacts,boot,compile,container,kernel,payload,runtime
- [Context Keys SSoT](./context-keys.md) — owner: core/foundation — scope: context,keys,registry,redaction,runtime
- [ContextStore lifecycle SSoT](./context-lifecycle.md) — owner: core/foundation — scope: context,context-store,lifecycle,reset,runtime,uow
- [Context Store SSoT](./context-store.md) — owner: core/foundation — scope: context,context-bag,context-store,correlation-id,reset,runtime
- [DI Tags and Middleware Ordering SSoT](./di-tags-and-middleware-ordering.md) — owner: core/foundation — scope: di,discovery,middleware,ordering,runtime,tags
- [HTTP Application Dispatch SSoT](./http-app-dispatch.md) — owner: platform/http-app — scope: actions,dispatch,http,http-app,middleware,routing
- [HTTP Middleware Wiring SSoT](./http-middleware-wiring.md) — owner: platform/http — scope: composition,http,middleware,ordering,pipeline,runtime
- [HTTP System Endpoints SSoT](./http-system-endpoints.md) — owner: platform/http — scope: endpoints,http,ownership,routing,runtime
- [Json-like Runtime Values SSoT](./json-like-runtime-values.md) — owner: core/foundation — scope: json-like,normalization,runtime,serialization,uow
- [Logging Policy SSoT](./logging-policy.md) — owner: platform/logging — scope: admission,logging,redaction,runtime,serialization
- [Metrics Policy SSoT](./metrics-policy.md) — owner: platform/metrics — scope: admission,labels,metrics,noop,observability,runtime
- [Middleware → ContextKeys map](./middleware-context-keys-map.md) — owner: platform/http — scope: context,http,middleware,redaction,reference,runtime
- [Process-Exec Descriptor Safety](./process-exec-descriptor-safety.md) — owner: repo — scope: descriptors,exec,fork,process,runtime,safety
- [Reserved Path Matching SSoT](./reserved-path-matching.md) — owner: core/foundation — scope: http,matching,normalization,reserved-paths,routing
- [Reset Tags SSoT](./reset-tags.md) — owner: core/foundation — scope: reset,runtime,stateful,tags,uow
- [Routing Artifact (SSoT)](./routing-artifact.md) — owner: platform/routing — scope: artifacts,compilation,determinism,grouping,matching,readiness,routing
- [Runtime Container Definitions (SSoT)](./runtime-container-definitions.md) — owner: core/foundation — scope: container,definitions,di,foundation,runtime
- [Runtime Drivers SSoT](./runtime-drivers.md) — owner: repo — scope: background,drivers,http,long-running,matrix,runtime
- [Stateful Services SSoT](./stateful-services.md) — owner: core/foundation — scope: reset,runtime,stateful,uow,redaction
- [Time, IDs, and Duration SSoT](./time-ids-and-duration.md) — owner: core/foundation — scope: clock,duration,ids,runtime,time
- [Trace Context Propagation SSoT](./tracecontext.md) — owner: platform/tracing — scope: context,propagation,security,traceparent,tracing,w3c
- [Worker Process Bootstrap SSoT](./worker-process-bootstrap.md) — owner: platform/worker — scope: authority,bootstrap,guardian,process,proc-host,worker
- [Worker Task Sources SSoT](./worker-task-sources.md) — owner: platform/worker — scope: acquisition,contracts,runtime,settlement,task-source,worker

## Tooling and CI Contracts

_Empty for now._

## Cross-references (non-SSoT)

- [ADR Index](../adr/INDEX.md) — owner: repo — scope: navigation
