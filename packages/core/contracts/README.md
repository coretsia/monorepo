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

# coretsia/core-contracts

`core/contracts` is the boundary-only contracts package for the Coretsia Framework monorepo.

Scope: public interfaces, ports, enums, small value objects, public context key identifiers, and contract-level shapes that define stable cross-package boundaries.

Out of scope: runtime implementations, DI wiring, filesystem scanning, platform adapters, integrations, generated artifacts, concrete transport behavior, and tooling-only behavior.

## Package identity

- Path: `packages/core/contracts`
- Package id: `core/contracts`
- Composer name: `coretsia/core-contracts`
- Namespace: `Coretsia\Contracts\*` (PSR-4: `src/`)
- Kind: library

Monorepo versioning is repo-wide only via git tags `vMAJOR.MINOR.PATCH`.

The corresponding split repository is `coretsia/core-contracts` and receives the same tag for the package subtree.

Per-package independent versions MUST NOT be used.

## Dependency policy

This package is boundary-only and MUST stay lightweight.

- Depends on:
  - PHP only
- Forbidden:
  - `core/*` runtime implementations
  - `platform/*`
  - `integrations/*`
  - `devtools/*`

Package source MUST NOT import or consume repository machinery under `tools/**`.

Contracts MUST NOT introduce concrete runtime dependencies or vendor-specific implementation types that would leak implementation details across package boundaries.

Contracts MUST remain:

- stable;
- minimal;
- format-neutral where the boundary is transport-independent;
- deterministic where they expose exported shapes;
- safe to depend on from runtime packages;
- free of implementation-owned lifecycle, discovery, wiring, and transport policy.

## Contract responsibilities

This package provides the canonical public boundaries shared across Coretsia packages.

Contract areas include:

- CLI command, authoritative command availability input, input-token, and output boundaries;
- transport-neutral Kernel operations boundary;
- module identity, descriptors, manifests, and mode preset access;
- config, environment, source-tracking, and validation result shapes;
- runtime reset and UnitOfWork lifecycle ports;
- runtime hook boundaries;
- read-only runtime context access;
- runtime context mutation ports;
- public context key identifiers;
- observability ports and shapes;
- health and profiling boundaries;
- error descriptor boundaries;
- routing and HTTP application ports;
- validation ports;
- filesystem ports;
- database and migration ports;
- rate-limit ports;
- mail ports;
- secrets ports;
- security redaction and structural-key classification ports and immutable redacted summary shapes;
- transport-neutral Worker task-source and task-settlement ports.

`core/contracts` owns boundary vocabulary and public cross-package shapes only.

Concrete behavior belongs to implementation owner packages.

## Ownership boundaries

Importing a contract does not transfer ownership of the corresponding runtime behavior.

Implementation packages MAY depend on `core/contracts`.

`core/contracts` MUST NOT depend back on implementation packages.

Typical implementation owners include:

- `core/foundation`;
- `core/kernel`;
- `platform/cli`;
- `platform/http`;
- `platform/worker`;
- integration packages that implement a contracts-owned port.

Contract-level vocabulary MUST NOT become an alternate implementation layer.

In particular, `core/contracts` does not own:

- dependency injection wiring;
- service discovery;
- runtime service tags;
- config defaults;
- config validation execution;
- lifecycle execution;
- reset discovery;
- hook discovery;
- filesystem or Composer scanning;
- transport adapters;
- HTTP response construction;
- queue acknowledgement, retry, requeue, or dead-letter policy;
- observability exporters or backends;
- generated artifact production;
- tooling policy enforcement.

Implementation owners MUST enforce their own lifecycle, write, propagation, transport, safety, and redaction rules at their respective boundaries.

## CLI ports

CLI contracts prevent package-local cross-package interface drift while keeping CLI parsing, rendering, and terminal behavior implementation-owned.

### `Cli\Input\InputInterface`

`Cli\Input\InputInterface` exposes raw input tokens only.

It MUST NOT freeze:

- flag parsing semantics;
- option parsing semantics;
- argv policy;
- command-line validation policy;
- terminal behavior.

Those responsibilities belong to CLI implementation packages.

### `Cli\Output\OutputInterface`

Output implementations MUST enforce their own:

- deterministic output behavior;
- redaction safety;
- secret and PII protection.

The contracts-owned output boundary intentionally does not define:

- styling;
- verbosity;
- formatting policy;
- terminal capability detection;
- concrete output backends.

### `Cli\Command\CommandInterface`

A command contract:

- exposes a stable command identifier through `name(): string`;
- executes through `run(InputInterface $input, OutputInterface $output): int`;
- returns a standard process exit code.

Command discovery, command catalog construction, argument parsing, output rendering, and binary dispatch remain implementation-owned.

### `Cli\Discovery\CommandAvailabilityContextInterface`

The read-only command availability context exposes authoritative composition data through:

```text
projectTargets(): array
originForService(string $serviceId): ?array
```

`projectTargets()` returns a non-empty list of unique canonical application target tokens in byte order, including the mandatory Console source host.

Effective project membership does not imply successful target-local module resolution, runtime configuration validity, runtime readiness, or owner-module enablement.

`originForService()` returns the trusted service registration origin or `null` when no origin exists.

A trusted origin contains exactly:

| Field            | Contract                                                             |
|------------------|----------------------------------------------------------------------|
| `kind`           | `native`, `contribution`, `project-contribution`, or `application`   |
| `moduleId`       | Canonical owner module ID; `null` only for application-owned origins |
| `providerClass`  | Actual canonical provider class name                                 |
| `enabledTargets` | Unique canonical owner-enabled target tokens sorted in byte order    |

Origin kinds distinguish:

- `native` — a local runtime module provider;
- `contribution` — an admitted enabled Console provider declaration;
- `project-contribution` — an admitted installed-project Console provider declaration;
- `application` — an application-owned provider.

For module origins, `enabledTargets` represents actual owner-module enablement in successfully resolved target-local module plans. It does not represent static command scope or calculated command applicability.

A `project-contribution` origin retains its owner module ID even when `enabledTargets` is empty.

An application origin has exactly `['console']` as its `enabledTargets`, identifying its composition target rather than destination applicability.

Command registration without a trusted origin MUST fail validation. An absent origin MUST NOT imply unrestricted command availability.

Provider class names are internal provenance data and MUST NOT appear in public command output.

This port does not discover commands, resolve modules, calculate command availability, or determine runtime readiness. It MUST NOT expose provider instances, containers, configuration repositories, source snapshots, complete module plans, or implementation-specific types.

Implementations MUST NOT perform output, environment reads, filesystem scanning, mutable registration, or implicit fallback resolution.

## Kernel operations contracts

The transport-neutral Kernel operations boundary is owned by:

```text
Coretsia\Contracts\Kernel\Ops
```

The canonical public contracts are:

```text
Coretsia\Contracts\Kernel\Ops\KernelOpsInterface
Coretsia\Contracts\Kernel\Ops\KernelOpsRequest
Coretsia\Contracts\Kernel\Ops\OpsResult
Coretsia\Contracts\Kernel\Ops\Exception\KernelOpsFailedException
```

`KernelOpsInterface` is the narrow transport-neutral port for invoking Kernel-owned operations.

`KernelOpsRequest` carries only the explicit application target required by one Kernel operation.

`OpsResult` is the deterministic transport-neutral result boundary for safely classified Kernel operation results.

`KernelOpsFailedException` is the deterministic public failure boundary for unexpected Kernel operation failures, source-host construction failures, and command-target admission failures.

Its stable error code is `CORETSIA_KERNEL_OPS_FAILED`.

The admitted reasons distinguish:

- unexpected unclassified Kernel operation execution failures:
  - `operation-failed`;
- ordinary source-host construction failures:
  - `host-boot-failed`;
  - `provider-invalid`;
  - `definition-invalid`;
  - `reference-invalid`;
  - `required-service-invalid`;
- command-target admission failures:
  - `command-target-ineligible` — the requested destination is outside effective project membership or the required enabled owner is explicitly excluded from Console contribution admission;
  - `command-owner-not-enabled` — the destination module plan does not enable the required owner module.

Command-target admission failures are distinct from source-host construction failures and unexpected operation execution failures.

The public exception message contains only the stable error code and one allowlisted reason token. The exception MUST NOT retain a previous throwable or expose raw implementation diagnostics.

`core/contracts` owns only these cross-package operation contracts and result/failure vocabulary.

Operation orchestration, dependency-injection wiring, Bootstrap/config/module discovery, artifact and cache I/O, observability execution, and Kernel source-operations-host boot remain `core/kernel` implementation responsibilities.

## Runtime contracts

Runtime contracts are format-neutral and transport-neutral.

Core runtime boundaries include:

```text
Coretsia\Contracts\Runtime\KernelRuntimeInterface
Coretsia\Contracts\Runtime\UnitOfWorkHandle
Coretsia\Contracts\Runtime\ResetInterface
Coretsia\Contracts\Runtime\Hook\BeforeUowHookInterface
Coretsia\Contracts\Runtime\Hook\AfterUowHookInterface
```

### UnitOfWork handle

`UnitOfWorkHandle` is a contracts-owned opaque low-level lifecycle handle.

It is not a Kernel context or result schema object.

It may expose only the normalized safe context array through:

```php
UnitOfWorkHandle::context()
```

A runtime implementation MAY associate private lifecycle state with the exact handle object identity.

That private state is not part of the contracts-owned handle shape and MUST NOT be exposed through `UnitOfWorkHandle::context()`.

The handle MUST NOT expose:

- Stopwatch tokens;
- wall-clock timestamps;
- transport objects;
- service instances;
- mutable runtime state;
- Kernel-owned runtime internals.

The contracts package does not own:

- UnitOfWork execution;
- lifecycle timing;
- hook discovery;
- reset discovery;
- service tags;
- provider wiring;
- runtime driver implementation.

Runtime discovery and execution remain implementation-owned.

## Worker task-source contracts

The public Worker task-source SPI is transport-neutral and lives under:

```text
Coretsia\Contracts\Worker
```

The canonical contracts include:

```text
WorkerTaskType
WorkerTaskSourceInterface
WorkerTaskSourceContextInterface
WorkerTaskInterface
```

`WorkerTaskSourceInterface` represents blocking or cancellable acquisition of real work.

`WorkerTaskInterface` represents one acquired unit of work together with transport-owned success or failure settlement.

The contracts package does not own:

- task-source discovery;
- DI tags;
- Worker child orchestration;
- Worker process supervision;
- queue clients;
- HTTP runtime APIs;
- broker semantics;
- response emission;
- acknowledgement policy;
- retry policy;
- requeue policy;
- dead-letter policy.

Transport and runtime implementations remain outside `core/contracts`.

Canonical task-source runtime semantics are defined by:

[docs/ssot/worker-task-sources.md](https://github.com/coretsia/monorepo/blob/main/docs/ssot/worker-task-sources.md)

## Context contracts

Context contracts define the public vocabulary and separate access and mutation boundaries for runtime context data.

The canonical public context key registry is:

```text
Coretsia\Contracts\Context\ContextKeys
```

`ContextKeys` defines stable key identifiers only.

Importing `ContextKeys` does not grant write ownership over the corresponding values.

The read-only context access port is:

```text
Coretsia\Contracts\Context\ContextAccessorInterface
```

Runtime readers SHOULD depend on `ContextAccessorInterface` when they need access to current context values.

Runtime readers MAY import `ContextKeys` to avoid raw-string key drift. The access port exposes only `has(string $key): bool` and `get(string $key): mixed`; it does not expose mutation, snapshots, or lifecycle operations.

The canonical context mutation port is:

```text
Coretsia\Contracts\Context\ContextWriterInterface
```

It exposes only `set(string $key, mixed $value): void` and `remove(string $key): void`. It does not extend `ContextAccessorInterface` or a reset port and does not expose reads, bulk replacement, snapshots, clearing, storage details, or lifecycle operations. Callers MUST mutate only keys assigned to their semantic owner boundary and supply owner-approved safe values.

The contracts package does not own:

- context storage;
- execution of context mutations;
- context write validation;
- context reset behavior;
- lifecycle writes;
- context propagation;
- logging;
- tracing;
- context export policy.

Context vocabulary ownership and runtime write ownership are separate concerns. Contracts defines both ports without constructing context stores, binding services, or performing UnitOfWork-specific mutations. Foundation owns storage and structural validation; Kernel owns UnitOfWork lifecycle and reset orchestration.

## Config and environment contracts

Config and environment contracts define stable ports and safe shapes for:

- merged configuration access;
- environment-derived values;
- config source tracking;
- config validation results;
- config validation violations;
- declarative ruleset boundaries.

The contracts package does not implement:

- config loading;
- config merging;
- environment loading;
- ruleset discovery;
- validation execution;
- package config defaults;
- generated config artifacts.

Package `config/rules.php` files are implementation-owned by their package owners and MUST remain declarative data.

Contract interfaces MUST NOT acquire implementation-specific config loading or filesystem discovery behavior.

## Module and manifest contracts

Module-related contracts provide cross-package vocabulary for:

- module identity;
- module descriptors;
- module manifests;
- mode preset access.

The contracts package defines public shapes only.

### `Module\ModePresetInterface`

The mode preset contract is format-neutral and exposes common and target-local module root collections through:

```text
required(): array
modules(): array
targetModules(): array
```

- `required()` returns common mandatory roots as `list<ModuleId>`.
- `modules()` returns common selectable roots as `list<ModuleId>`.
- `targetModules()` returns target-local selectable roots as `array<string, list<ModuleId>>`.

The target-local map contains exactly the canonical target keys `api`, `console`, `web`, and `worker`. Every key is mandatory; each target list MAY be empty.

The exact version-1 scalar export returned by `toArray()` contains:

```text
schemaVersion
name
description
required
modules
targetModules
featureBundles
metadata
```

Exported module identities are canonical module ID strings.

Application-role requirements, effective root selection, preset validation, dependency closure, and target-local module resolution remain implementation-owned.

Module discovery, manifest loading, dependency resolution, mode resolution, graph policy, provider discovery, and generated module artifacts remain implementation-owned.

Canonical module and manifest semantics are defined by the corresponding monorepo SSoT documents.

## Routing and HTTP application contracts

Routing and HTTP application contracts define cross-package ports without owning concrete transport integration.

The format-neutral routing boundary under `Coretsia\Contracts\Routing` contains `RouteDefinition`, `RouteMatch`, `RouteProviderInterface`, and `RouterInterface`. The provider returns a deterministic flat list of ordinary route descriptors.

The exact `RouterInterface` surface is:

```text
match(string $method, string $path, ?string $host = null): ?RouteMatch
allowedMethods(string $path, ?string $host = null): array
```

`match()` returns a successful match descriptor or `null`.

`allowedMethods()` returns a `list<non-empty-string>` containing the unique declared methods of all admitted route domains accepting the supplied concrete encoded path, sorted ascending by byte-order `strcmp`. Invalid, non-canonical, reserved, and unmatched paths return `[]`. Enumeration does not add implicit HEAD or OPTIONS methods, mutate routing context, or emit additional routing observations.

Both operations remain format-neutral and expose no HTTP request, response, middleware, or concrete runtime objects.

The independent transport-neutral artifact readiness port is:

```text
Coretsia\Contracts\Routing\RoutingArtifactReadinessInterface
```

Its only operation is `assertReady(): void`. Normal completion indicates readiness; failures use implementation-owned exceptions. It does not expose paths, payloads, filesystem APIs, or concrete router operations and does not extend `RouterInterface`.

`platform/routing` owns route compilation, artifact validation and publication, concrete matching, and allowed-method enumeration. `Coretsia\Contracts\HttpApp\ArgumentResolverInterface` and `Coretsia\Contracts\HttpApp\ActionInvokerInterface` define the separate format-neutral action invocation boundary.

Their canonical signatures are:

```text
ArgumentResolverInterface::resolve(string $actionId, RouteMatch $match, array $context = []): array
ActionInvokerInterface::invoke(string $actionId, array $arguments = []): mixed
```

Resolved arguments form a named `array<string, mixed>` map. Neither port requires a PSR-7 request or response.

`platform/http-app` owns concrete application dispatch, including HTTP-specific argument resolution and response adaptation outside these format-neutral ports.

The existing `RouteDefinition` and `RouteMatch` metadata maps carry safe consumer-owned declarations, including ordered route-specific middleware selections. Contracts does not interpret middleware admission or execution semantics, and neither descriptor acquires transport objects or middleware instances.

The contracts package MUST NOT become the implementation owner for:

- PSR-7 request or response construction;
- PSR-15 middleware execution;
- HTTP status-code selection;
- concrete router implementations;
- server adapters;
- runtime driver adapters.

Concrete HTTP behavior remains owned by platform and integration packages.

## Validation and infrastructure ports

The package also provides contract boundaries for reusable capabilities including:

- validation;
- filesystem access;
- database access;
- migrations;
- rate limiting;
- mail;
- secrets.

These contracts define public ports and cross-package shapes only.

Concrete clients, adapters, drivers, persistence behavior, external service integrations, and operational policy remain implementation-owned.

## Observability

This package does not emit telemetry directly.

It defines observability-related public boundaries and safe contract shapes only.

Contracts MAY define ports for capabilities such as:

- tracing;
- metrics;
- error reporting;
- profiling;
- health reporting;
- correlation access.

Contracts MUST NOT require concrete:

- logger implementations;
- tracer implementations;
- metrics backends;
- exporters;
- HTTP clients;
- database clients;
- queue clients;
- vendor-specific observability SDKs.

Observability contracts MUST remain usable without selecting a concrete backend.

Telemetry production, lifecycle instrumentation, exporter selection, backend integration, sampling, buffering, and transport remain implementation-owned.

## Errors

This package does not own runtime error mapping or transport-specific error rendering.

It may define contract-level error descriptor boundaries and safe diagnostic shapes required for cross-package interoperability.

Higher-level implementation packages own:

- exception normalization;
- runtime failure mapping;
- error reporting;
- HTTP error responses;
- CLI error rendering;
- transport-specific error representation.

Contract-owned diagnostic shapes MUST be deterministic and safe by construction.

They MUST NOT require exposing implementation-specific exception internals or raw runtime payloads.

## Security / Redaction

`core/contracts` does not process sensitive runtime payloads directly.

Public contracts MUST nevertheless be designed so that safe implementations do not require leaking sensitive data across package boundaries.

Contracts that expose diagnostic, context, observability, validation, or exported shapes MUST NOT require storing or exposing:

- raw secrets;
- raw environment values;
- credentials;
- passwords;
- private keys;
- bearer tokens;
- session ids;
- cookies;
- Authorization headers;
- raw request payloads;
- raw response payloads;
- raw queue payloads;
- raw SQL;
- private customer data;
- direct PII;
- absolute local paths;
- host-specific bytes;
- transport objects;
- runtime service objects;
- mutable runtime storage.

Context contracts expose key identifiers, read-only access, and a separate owner-scoped mutation port.

They MUST NOT require exposing mutable context storage or implementation-owned context lifecycle state.

Diagnostic contracts SHOULD prefer bounded safe values such as:

```text
stable enums
stable reason tokens
safe ids
counts
lengths
hashes
bounded status/category values
```

Unsafe runtime values SHOULD be omitted, normalized, redacted, or represented through owner-defined safe diagnostics before crossing a contracts-owned boundary.

Concrete redaction policy remains an implementation-owner responsibility.

### Sensitive data redaction and key classification contracts

`core/contracts` defines the public, implementation-neutral sensitive-data redaction boundary under:

```text
Coretsia\Contracts\Security\SensitiveDataRedactorInterface
Coretsia\Contracts\Security\SensitiveKeyClassifierInterface
Coretsia\Contracts\Security\RedactionContext
Coretsia\Contracts\Security\RedactionKind
Coretsia\Contracts\Security\RedactionMode
Coretsia\Contracts\Security\RedactedValue
Coretsia\Contracts\Security\Exception\RedactionException
```

`SensitiveDataRedactorInterface` exposes exactly two entrypoints:

```php
public function redactValue(
    string $value,
    RedactionKind $kind,
    RedactionContext $context,
): RedactedValue;

public function redactJsonLike(mixed $value, RedactionContext $context): mixed;
```

`redactValue()` accepts a string already known by its producer to be sensitive. The caller MUST explicitly select its `RedactionKind` rather than rely on generic value classification.

`redactJsonLike()` operates on recursively json-like values: `null`, `bool`, `int`, `string`, lists, and string-keyed maps. Its return value is restricted to the same json-like value model. Key and value classification, traversal, and replacement behavior are implementation-owned.

Both entrypoints require an explicitly supplied immutable `RedactionContext`. Its scope is a stable, low-cardinality operation or output-boundary identifier matching `\A[a-z][a-z0-9]*(?:[._:-][a-z0-9]+)*\z` and is limited to 128 bytes. Scopes MUST NOT be derived from paths, endpoints, user or tenant identifiers, request identifiers, tokens, field values, or other high-cardinality runtime data.

`SensitiveKeyClassifierInterface` exposes a separate read-only structural-key classification operation:

```php
public function classify(string $key): ?RedactionKind;
```

The method examines only the supplied structural key and performs no redaction. A `null` classification means unclassified, not safe for emission. The interface defines no alias vocabulary, key canonicalization algorithm, or sink-admission policy; it returns the existing `RedactionKind` enum. Consumers inspecting composite key paths MUST validate their path grammar and classify the complete key and relevant segments. Destination-owned schema, semantic-key, path, omission, cardinality, and resource-limit policies remain mandatory regardless of classification.

`RedactionMode` defines exactly `Placeholder`, `Length`, `Hash`, and `HashAndLength`. `Placeholder` is the default. Non-placeholder modes require explicit owner approval for the metadata they disclose. One context mode applies uniformly to every selected sensitive branch during a recursive redaction operation.

`RedactedValue` is a final readonly summary value. Its `toArray()` representation contains exactly these deterministic `strcmp`-ordered fields:

```text
hash
kind
length
mode
redacted
schemaVersion
```

`redacted` is always `true`, and `schemaVersion` is `1`. Placeholder summaries expose neither length nor hash. The summary does not retain the original value, raw bytes, context, source metadata, or previous Throwable.

Redaction failures use the contracts-owned `RedactionException` with error code `CORETSIA_REDACTION_FAILED` and one of these stable reasons:

```text
input-invalid
input-limit-exceeded
sensitive-map-key
output-invalid
internal-failure
```

The exception message and custom state MUST NOT disclose rejected values, map keys, scopes, hashes, paths, payload fragments, or previous Throwable messages. Native PHP stack traces remain subject to the existing diagnostic boundary policy.

`core/contracts` owns only the two public security ports, immutable value objects, enums, and failure vocabulary. It does not own redaction execution, concrete key or value classifiers, classification algorithms, hashing algorithms, traversal policy, container wiring, configurable classifiers, or mutable policy registries.

Cross-package consumers MUST use `SensitiveDataRedactorInterface` for redaction and `SensitiveKeyClassifierInterface` for read-only structural-key classification; they MUST NOT import concrete implementation classes or maintain a second classifier or alias registry.

Redaction remains defense in depth. Producer-owned safe-by-construction output, omission, and destination-specific schema, semantic-key, path, cardinality, and resource-limit policies remain authoritative. A valid redacted summary or classifier non-match does not authorize exporting otherwise unsafe diagnostic data.

## References

- [Coretsia monorepo](https://github.com/coretsia/monorepo)
- [Contracts package source](https://github.com/coretsia/monorepo/tree/main/packages/core/contracts)
- [Packaging strategy](https://github.com/coretsia/monorepo/blob/main/docs/architecture/PACKAGING.md)
- [Modules and manifests SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/modules-and-manifests.md)
- [Config and env SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/config-and-env.md)
- [UoW and Reset Contracts SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/uow-and-reset-contracts.md)
- [Context Keys SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/context-keys.md)
- [Observability and Errors SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability-and-errors.md)
- [Routing and HttpApp Contracts SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/routing-and-http-app-contracts.md)
- [HTTP Application Dispatch SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-app-dispatch.md)
- [Validation Contracts SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/validation-contracts.md)
- [Filesystem Contracts SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/filesystem-contracts.md)
- [Database Contracts SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/database-contracts.md)
- [Rate Limit Contracts SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/rate-limit-contracts.md)
- [Mail Contracts SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/mail-contracts.md)
- [Secrets Contracts SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/secrets-contracts.md)
- [Sensitive Data Redaction SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/sensitive-data-redaction.md)
- [Worker Task Sources SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/worker-task-sources.md)
