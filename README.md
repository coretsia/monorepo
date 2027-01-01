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

<div align="center">

# Coretsia Framework

Coretsia [kɔˈrɛtsjɑ] / [ko-RET-si-ya] — from the Ukrainian word “серцевина” (*core, foundation*)

**A deterministic PHP 8.4+ application framework for systems that need to remain understandable, reproducible, and under explicit control as they evolve.**

*Start minimal. Add capabilities as the application grows. Keep the same foundation.*

</div>

> [!WARNING]
> **Coretsia is in the testing phase and is not yet production-ready.**
>
> The Micro runtime profile is implemented. Release `v0.17.0` marks the beginning of public testing, focused on real-world evaluation, stability, and reliability.
>
> Express is under active development. The full Hybrid and Enterprise capability profiles remain planned.
>
> Long-term backward-compatibility and stable-upgrade guarantees are not yet provided.

## What is Coretsia?

Coretsia is a modular PHP framework designed for applications that may begin as small APIs, command-line tools, or conventional web applications and later grow into systems with background workers, queues, scheduled workloads, broader integrations, and stricter operational requirements.

The framework is built around a single architectural premise:

> Application capabilities should be composed explicitly and deterministically, rather than emerging from incidental registration order, filesystem discovery, or undocumented bootstrap behavior.

Coretsia therefore treats module composition, generated artifacts, package boundaries, runtime lifecycles, and architecture verification as parts of the framework itself.

The goal is to make framework behavior explainable as an application evolves. Teams should be able to determine which modules are active, where configuration values originate, how runtime services are assembled, and whether generated artifacts represent the intended state.

Coretsia does not eliminate application complexity. It makes framework-owned decisions explicit and inspectable so teams can understand and control that complexity over time.

## Core model

Coretsia's framework composition model is based on explicit inputs:

```text
configuration-owned activeTargets (absent -> ['web'])
        ↓
effective project membership (+ mandatory Console)
+ target-local mode preset / module overrides
+ application-role policy
        ↓
independent target-local ModuleSelection
        ↓
release installation catalog
        ↓
ProjectPackagePlan + managed Coretsia root requirements
        ↓
Composer lock/vendor graph
        ↓
fresh installed metadata verification
        ↓
per-target deterministic ModulePlan
        ↓
ordered provider planning and runtime artifacts
        ↓
runtime
```

Runtime module discovery uses Composer installed metadata only. It does not scan package directories or source trees to infer application composition.

The initial `coretsia/framework` Composer installation provides only the Kernel-only Coretsia bootstrap dependency baseline. Application-owned Composer requirements remain independent of runtime module selection.

Kernel-owned DependencySync derives effective project membership from configured application membership and the mandatory Console source host. It resolves independent target-local module selections through the release installation catalog and reconciles their physical package union.

The resulting installation includes the mandatory Console CLI dependency closure independently of explicit Console membership. It does not enable CLI in non-Console runtime module plans or activate multiple runtime applications.

Console command composition admits eligible package-owned contributions independently of foreign runtime-module activation. Command applicability remains distinct from physical package installation and target-local runtime enablement.

DependencySync-managed mode-dependent Composer requirements are reconciled only through explicitly authorized apply; independently owned root or transitive Composer requirements may also install runtime packages. The initial bootstrap baseline is not equivalent to an installed Micro runtime.

## Progressive capability modes

Coretsia defines four canonical framework modes. All four mode presets are represented in Kernel selection policy, but their presence does not imply that every corresponding application capability or release is implemented. The profiles below describe the intended progression of capabilities; currently available runtime packages are documented separately under Implemented today.

### `micro`

A minimal runtime profile for:

- focused APIs;
- small services;
- lightweight CLI workloads;
- applications that need a small active framework surface.

### `express`

A conventional application profile for:

- HTTP and web application workflows;
- routing and validation;
- persistence;
- filesystem and other common application IO concerns.

### `hybrid`

A mixed synchronous and asynchronous profile for:

- background processing;
- queues;
- events;
- scheduled workloads;
- more complex business workflows.

### `enterprise`

An extended platform profile for:

- stronger operational requirements;
- governance and observability;
- broader infrastructure integrations;
- larger and longer-lived systems.

Modes define capability profiles, not application architecture. MVC, DDD, Clean Architecture, Vertical Slice Architecture, or another organizational style remains an application-owned decision, independent of the selected mode.

### Modes, targets, and runtime drivers

Coretsia keeps three concerns separate:

- a **mode preset** selects the active framework capability profile;
- an **application target** identifies an application entrypoint or execution surface, such as `web`, `api`, `console`, or `worker`;
- a **runtime driver** identifies the execution mechanism; the compatibility matrix may define driver identities for integrations that are not yet implemented.

These concepts are related but are not interchangeable. The selected application target determines the applicable preset-local selectable roots, validated `moduleOverrides`, and mandatory application-role requirements.

Effective module selection combines common required roots, common selectable roots, target-local preset roots, role-required roots, and explicit target-local overrides.

The resulting selection is represented by `ModuleSelection`; the application target does not change dependency-graph traversal or introduce filesystem-based module discovery.

## How Coretsia differs

Coretsia differentiates through how framework capabilities are composed, inspected, and governed rather than through the size of its feature catalog.

The following mechanisms make framework decisions explicit, reproducible, and verifiable.

### Deterministic module composition

A namespace-owned `ModePreset`, an explicit application target, its validated `ResolvedModuleOverrides`, and Kernel application-role policy produce an immutable target-local `ModuleSelection`.

For dependency synchronization, Kernel resolves every effective project target, including Console, against the release installation catalog, retains per-target closures, and forms one immutable `ProjectPackagePlan` for the shared Composer graph. After Composer, a fresh process resolves each target independently against the installed `ModuleManifest` to produce its deterministic `ModulePlan`.

Console composition additionally admits eligible command contribution providers from validated installed metadata and successfully resolved project target plans. This contribution projection does not extend the Console runtime module plan or import foreign runtime configuration.

The plan records:

- the selected application target;
- enabled runtime modules;
- explicitly excluded runtime modules;
- deterministic dependency-first topological order;
- resolved entries for exactly the enabled runtime modules.

The immutable `ModulePlan` is the payload of the existing `module-manifest@1` artifact. Runtime boot hydrates it from the validated artifact without reloading preset policy or rediscovering installed modules.

### Reproducible generated artifacts

Generated framework artifacts use a common versioned envelope and deterministic serialization rules.

Artifacts:

- have explicit schema identities;
- contain deterministic fingerprints;
- do not contain timestamps or absolute paths;
- must be rerun-no-diff;
- are validated by schema and header semantics.

The production determinism contract — including canonical ordering, fingerprint and generation identity, artifact byte reproducibility, runtime verification, Worker semantic determinism, and cross-platform guarantees — is defined in [Coretsia Determinism Contract](docs/architecture/DETERMINISM.md).

### Shared runtime lifecycle

Coretsia uses a format-neutral Unit-of-Work model for runtime operations such as:

- HTTP requests;
- CLI invocations;
- worker jobs;
- queue messages;
- scheduler ticks.

Framework-managed Unit-of-Work-local state is reset after each operation so that participating services do not retain state from previous operations.

### Explicit runtime compatibility

Runtime drivers are selected explicitly and checked against a canonical compatibility matrix.

The Kernel must not infer active runtimes from:

- loaded extensions;
- process names;
- open ports;
- filesystem contents;
- container services;
- reflection.

Runtime conflicts fail deterministically before the runtime entrypoint executes.

### Machine-enforced architecture

Coretsia architecture rules are backed by repository tooling and CI rather than documentation alone.

Enforcement covers package and dependency boundaries, DTO and public API policy, runtime/tooling separation, deterministic generated outputs, security checks, and publishing safety.

## Current status

Coretsia has reached its first implemented application profile: **Micro**.

Release `v0.17.0` marks the beginning of public Micro testing. The current focus is real-world application evaluation, reliability, and stabilization, alongside the development of Express capabilities.

Current capability tracks:

- **Bootstrap & architecture governance — implemented.** Managed Composer workspace, deterministic generators, package compliance, dependency-boundary enforcement, CI, and publishing-safety gates.
- **Core runtime — implemented.** Contracts, Foundation, Kernel, deterministic module planning and artifacts, configuration composition, dependency synchronization, and shared Unit-of-Work lifecycle.
- **HTTP application baseline — implemented.** Web/API entrypoints, PSR-15 middleware, deterministic routing and action dispatch, configurable maintenance mode and CORS, bounded JSON parsing, target-configurable URL-encoded form parsing, canonical error responses, and classic PHP SAPI readiness.
- **Logging & observability baseline — implemented.** Structured PSR-3 logging, sensitive-data redaction, canonical metrics label validation, and W3C trace context propagation.
- **Worker runtime — implemented.** Supervised long-running processes, transport-neutral task-source orchestration, readiness and shutdown handling, recycling, generation fencing, and child-process bootstrap.
- **Micro — implemented; public testing.** Composer-based application installation, explicit runtime composition, Web/API execution, and Console applications are available for practical evaluation.
- **Express — active development.**
- **Hybrid — planned.**
- **Enterprise extensions — planned.**

## Implemented today

### Core runtime and composition baseline

- contracts, foundation, and Kernel package baseline;
- deterministic mode-preset and module-plan contracts;
- Composer-metadata module discovery;
- configuration-owned multi-target application dependency planning, managed Composer root synchronization, and fresh installed-state verification;
- package-distributed installation catalog and fresh installed per-target verification;
- module dependency and conflict resolution;
- deterministic topological ordering;
- immutable module-resolution snapshots;
- configuration Kernel and merge policy;
- deterministic artifact generation and fingerprinting;
- cache verification;
- compiled container artifact baseline;
- format-neutral Unit-of-Work shapes and lifecycle;
- runtime context and reset orchestration;
- runtime-driver selection and compatibility guard.

### Command-line interface and dependency synchronization

- tag-first command discovery through native Console runtime providers, admitted package-owned Console contributions, and selected application-owned providers;
- mandatory Console source-host composition independently of configured Console membership;
- project, target, and Console command scopes, effective target applicability, and target-filtered command discovery;
- target-local contribution failure isolation and authoritative Kernel command-destination admission;
- lazy command resolution and Kernel UnitOfWork execution;
- built-in `list`, `help`, and ultra-early `doctor` commands;
- Kernel operations for module inspection, configuration validation, debugging, compilation, hashing, and cache verification;
- deterministic, configuration-defined sequential CLI workflows;
- structured command input validation and safe output rendering;
- Kernel-owned dependency synchronization with managed Composer root requirements, protected project dependencies, fresh installed verification, and recovery reporting.

The Skeleton project-root `coretsia` launcher exposes `plan`, `review`, and `apply` after Kernel-only Composer bootstrap, before installation of the normal CLI runtime. These operations derive effective project membership from configuration-owned application membership and the mandatory Console source host rather than CLI `--target`.

They are routed to the project-owned DependencySync adapter and are not registered `cli.command` services or exposed through the packaged CLI command catalog.

Successful configured apply installs the mandatory Console CLI dependency closure independently of explicit Console membership. Normal command availability additionally depends on successful Console source-host composition and actual command contribution admission.

The exact `doctor` invocation retains its ultra-early diagnostic path when the packaged CLI executable is available.

### HTTP runtime and application dispatch

- target-local Web and API runtime composition;
- PSR-7 HTTP messages and deterministic PSR-15 middleware execution;
- explicit PSR-17 factory selection and runtime readiness validation;
- deterministic route declaration, compilation, validation, and artifact-backed matching;
- explicit application action registration, argument resolution, and response mapping;
- global and route-specific middleware composition;
- project-wide maintenance mode and target-local HTTP feature configuration;
- configurable request identity, correlation, security headers, HTTPS redirects, and CORS policies;
- bounded request-body admission and independent JSON and URL-encoded form parsing;
- canonical HTTP error normalization and configurable Problem Details and HTML error responses;
- classic PHP SAPI request transport and response emission through the Skeleton application;
- target-local artifact preparation and HTTP runtime startup.

### Logging, errors, and observability

- PSR-3 logging through `coretsia/platform-logging`, with configurable severity filtering and deterministic JSONL or logfmt records;
- fixed STDERR logging, optional daily UTC file destinations, and a configurable null backend;
- centralized error normalization and CLI exception mapping through `coretsia/platform-errors`;
- shared sensitive-data redaction through `coretsia/platform-redaction`;
- transport-neutral metrics contracts and deterministic global metric label validation through `coretsia/platform-metrics`;
- bounded W3C trace context extraction and injection through `coretsia/platform-tracing`.

The metrics and tracing packages provide observability infrastructure without metric collection, aggregation, span recording, or telemetry exporters.

### Persistent Worker runtime

- explicit Worker application-target and runtime-module admission;
- supervised long-running processes with readiness handling, controlled shutdown, and worker recycling;
- transport-neutral task-source discovery and execution;
- independent Unit-of-Work lifecycle and runtime-state reset for each task;
- Worker generation fencing, process lifecycle coordination, and artifact-based child bootstrap;
- project-scoped supervisor lifecycle control through the Console command catalog.

Worker execution requires a compatible task-source implementation. The Worker runtime does not itself provide a queue backend or imply availability of the complete Hybrid capability profile.

### Tooling and architecture governance

- deterministic tooling and CI verification;
- package identity and structure checks;
- DTO policy and consistency checks;
- architecture and dependency-boundary checks;
- managed Composer workspace synchronization;
- lock-drift checks;
- Composer audit;
- secret leakage checks;
- split-package publishing checks;
- release and publishing safety checks;
- architecture generator idempotence verification.

## Explore the current CLI

Create an independent consumer application outside the Coretsia monorepo:

```bash
composer create-project coretsia/skeleton my-site
cd my-site
```

The initial Composer installation provides the Kernel-only Coretsia bootstrap baseline and the Skeleton's application-owned Composer dependencies.

The shipped application selects the Micro preset with configured API, Console, and Web membership. Configure the intended application membership and target-local module selection in `config/app.php` before synchronizing dependencies.

The Skeleton project-root launcher provides two distinct capabilities.

After the initial Composer installation, it supports project-owned dependency synchronization:

```bash
php coretsia plan
php coretsia review
php coretsia apply
```

These operations use effective project membership derived from configuration-owned `activeTargets`, with the canonical `['web']` fallback when absent and the mandatory Console source host included independently.

They do not accept `--target`; temporary `--preset=<target>=<preset>` is supported only for plan/review.

Successful configured apply installs the required runtime package closures, including the mandatory Console CLI closure. Normal CLI availability does not require explicit Console membership in `activeTargets`, but canonical Console source-host composition must succeed.

Inspect the available commands through:

```bash
php coretsia list
php coretsia list --target=console
php coretsia help
php coretsia workflow:list
```

For a project with effective Web membership, inspect commands applicable to Web:

```bash
php coretsia list --target=web
```

Unfiltered listings include visible available project-scoped commands. Target-filtered listings include only commands applicable to the requested effective project target.

Normal target-scoped Kernel Ops commands retain their explicit `--target` syntax. Listing and help do not establish destination runtime readiness.

For the shipped Web application, prepare and start the selected target:

```bash
php coretsia workflow:run prepare-web
composer serve -- --target=web
```

The same consumer workflow applies to configured Web-only membership and the canonical Web fallback without explicitly adding Console to `activeTargets`.

Together, these entrypoints support the following framework inspection, verification, and maintenance tasks:

| Developer question                                                            | Available operation |
|-------------------------------------------------------------------------------|---------------------|
| Which runtime modules are enabled for this application target?                | `debug:modules`     |
| Where did a configuration value come from?                                    | `config:debug`      |
| Is the application configuration valid?                                       | `config:validate`   |
| Can the framework configuration and service graph be compiled into artifacts? | `config:compile`    |
| Do the generated artifacts still match the intended framework state?          | `cache:verify`      |
| Which managed Coretsia dependencies would change?                             | Skeleton `plan`     |

For executable CLI examples and the full consumer workflow, see the [Skeleton README](packages/applications/skeleton/README.md). The normative dependency synchronization contract is defined in the [Application Dependency Sync SSoT](docs/ssot/application-dependency-sync.md).

## Current stability limitations

Coretsia does not yet provide:

- long-term backward compatibility guarantees;
- stable upgrade paths;
- a complete full-stack web application experience with persistence, authentication, and other Express-level capabilities;
- production-ready FrankenPHP, Swoole, or RoadRunner adapters;
- a mature third-party package ecosystem.

Micro provides an implemented application baseline for practical evaluation. Public testing focuses on real-world validation, reliability, and stabilization. Broader application capabilities remain part of the progressive framework development roadmap.

## Who should evaluate Coretsia?

Coretsia may be worth evaluating if your team:

- maintains PHP applications expected to evolve over many years;
- needs to understand active modules, configuration provenance, and framework service composition;
- wants dependency changes and generated framework artifacts to be explicit, reviewable, and verifiable;
- is building modular systems where package ownership and predictable composition matter;
- is evaluating lifecycle and state-reset boundaries for long-running PHP workloads;
- wants to explore machine-enforced framework architecture and reproducible builds.

Coretsia is particularly relevant to platform engineers, maintainers of long-lived systems, and teams investigating stronger control over application composition and operational behavior.

## Repository layout

```text
packages/
  framework/
  applications/
    skeleton/
  core/
  platform/
  integrations/
  devtools/

tools/
var/
docs/
```

- `packages/framework/` — public `coretsia/framework` distribution;
- `packages/applications/skeleton/` — public `coretsia/skeleton` application template, including its project-root CLI launcher and canonical `bin/dependency-sync.php` adapter;
- `packages/{core,platform,integrations,devtools}/**` — publishable split Composer packages;
- `tools/**` — repository tooling, generators, and CI support, including installation-catalog generation/checking;
- `var/**` — mutable/generated repository workspace state;
- `docs/ssot/**` — canonical invariants, schemas, ownership, and policies;
- `docs/architecture/**` — architecture guidance that refers to SSoT for normative truth;
- `docs/ops/**` — operational and repository-maintenance documentation.

## Package and release model

Coretsia packages are developed in this monorepo and published as split Composer packages.

Canonical package identity is defined by package metadata.

Layered package source:

```text
path: packages/<layer>/<slug>/
package id: <layer>/<slug>
Composer name: composer.json `name`
```

Special distributions:

```text
packages/framework/              → coretsia/framework
packages/applications/skeleton/ → coretsia/skeleton
```

The `coretsia/framework` distribution directly requires only PHP and the Kernel package:

```text
coretsia/framework
└── coretsia/core-kernel
    ├── coretsia/core-contracts
    └── coretsia/core-foundation
        └── coretsia/core-contracts
```

The Contracts and Foundation packages belong to the transitive Kernel-only Composer bootstrap closure. The framework metapackage does not directly require CLI, Logging, Errors, or Redaction.

The default `micro` preset defines common required roots `core.foundation` and `core.kernel`, the common selectable root `platform.logging`, and independent target-local selectable roots.

Web and API additionally select `platform.http`, `platform.http-app`, `platform.problem-details`, and `platform.routing` by default. Console and Worker have empty target-local selectable root lists under Micro.

Kernel application-role policy additionally requires `platform.cli` exclusively for Console. This root is non-excludable for Console and cannot participate in non-Console runtime module plans.

Hybrid and Enterprise select `platform.worker` by default for Worker. Micro and Express require explicit Worker-local module selection to enable the Worker runtime. None of the four canonical presets selects HTTP runtime modules for Worker by default.

Kernel DependencySync derives the required physical Composer package union from independent target-local dependency closures for effective project membership, including the mandatory Console source host.

These selected packages are reconciled only through explicit apply authorization. A Composer-installed package is not automatically an enabled runtime module; effective runtime selection remains target-local and governed by Kernel policy.

All Coretsia packages use one monorepo-wide release train:

```text
vMAJOR.MINOR.PATCH
```

Independent per-package version streams are intentionally not supported.

This keeps Coretsia packages, runtime contracts, generated artifact schemas, documentation, and tooling aligned under one compatibility line.

## Evaluate the monorepo

Requirements:

- PHP 8.4 or later;
- Composer 2.x.

Run commands from the repository root:

```bash
composer setup
composer ci
```

- `composer setup` configures the repository development environment and managed Composer repositories;
- `composer ci` runs the full verification pipeline, including default tests, the dedicated slow test rail, and architecture checks.

This workflow is intended for framework development rather than consumer application management. For the separate consumer workflow, see [Explore the current CLI](#explore-the-current-cli) and the [Skeleton README](packages/applications/skeleton/README.md).

## Canonical documentation

The [Coretsia documentation repository](https://github.com/coretsia/docs) is the read-only publication mirror of the canonical monorepo `docs/` authoring tree.

- Use its `main` branch for current development documentation.
- For an installed release, select the exact matching monorepo release tag (`vMAJOR.MINOR.PATCH`).
- Documentation changes are authored in the monorepo and synchronized automatically. Documentation does not have independent releases or Composer package identity.

The documentation publication contract is defined in the [Canonical packaging strategy](docs/architecture/PACKAGING.md#127-documentation-split-publishing-must).

### Start here

- [Application Dependency Sync SSoT](docs/ssot/application-dependency-sync.md)
- [SSoT index](docs/ssot/INDEX.md)
- [Quickstart for framework contributors and application developers](docs/guides/quickstart.md)
- [Developer onboarding checklist](docs/guides/onboarding.md)
- [Dependency graph guide](docs/guides/dependency-graph.md)

### Architecture and operations

- [ADR-0033: Application dependency synchronization](docs/adr/ADR-0033-application-dependency-sync-installation-intent.md)
- [ADR-0034: Tag-first CLI command catalog](docs/adr/ADR-0034-cli-tag-first-command-catalog.md)
- [ADR-0035: CLI composite workflows](docs/adr/ADR-0035-cli-composite-workflows.md)
- [ADR-0036: Errors and exception mapping](docs/adr/ADR-0036-platform-errors-errorhandler-exception-mapper.md)
- [ADR-0037: PSR-3 logging](docs/adr/ADR-0037-platform-logging-psr3.md)
- [Canonical packaging strategy](docs/architecture/PACKAGING.md)
- [Coretsia determinism contract](docs/architecture/DETERMINISM.md)
- [Repository structure](docs/architecture/STRUCTURE.md)
- [Releasing guide](docs/guides/releasing.md)
- [Packagist split publishing guide](docs/guides/packagist-split-publishing-guide.md)
- [Command catalog](docs/guides/commands.md)
- [Git hooks and managed repositories](docs/guides/git-hooks.md)
- [Architecture generator idempotence evidence](docs/ops/architecture-generator-evidence.md)
- [Security policy](SECURITY.md)

### Implemented platform packages

- [Command-line interface](packages/platform/cli/README.md)
- [Errors](packages/platform/errors/README.md)
- [HTTP runtime](packages/platform/http/README.md)
- [HTTP application dispatch](packages/platform/http-app/README.md)
- [Logging](packages/platform/logging/README.md)
- [Metrics](packages/platform/metrics/README.md)
- [Problem Details](packages/platform/problem-details/README.md)
- [Sensitive-data redaction](packages/platform/redaction/README.md)
- [Routing](packages/platform/routing/README.md)
- [Tracing](packages/platform/tracing/README.md)
- [Persistent Worker runtime](packages/platform/worker/README.md)

### Application distributions

- [Framework bootstrap distribution](packages/framework/README.md)
- [Application Skeleton](packages/applications/skeleton/README.md)

## Contributing and discussions

Coretsia welcomes practical feedback from Micro public testing and technical review of:

- application installation, configuration, and runtime startup;
- real-world behavior, reliability, and reproducible failure reports;
- architecture boundaries;
- consistency between SSoT, implementation, tests, and tooling;
- deterministic behavior;
- package ownership;
- runtime lifecycle;
- unclear documentation;
- unnecessary complexity.

The project is not currently seeking production adoption claims or comparisons positioning Coretsia as a replacement for established frameworks.

Architecture and design discussions are tracked through:

- [Coretsia GitHub Discussions](https://github.com/coretsia/monorepo/discussions)
- [Coretsia organization](https://github.com/coretsia)
- [Coretsia website repository](https://github.com/coretsia/website)

## License

Licensed under the Apache License, Version 2.0.

See:

- [LICENSE](LICENSE)
- [NOTICE](NOTICE)
