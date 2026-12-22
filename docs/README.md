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

# Coretsia Documentation

Coretsia is a modular PHP framework with explicit package boundaries, deterministic runtime composition, and shared lifecycle contracts.

The `docs/` directory of the [Coretsia monorepo](https://github.com/coretsia/monorepo) is the single authoring source of truth. The separate `coretsia/docs` repository is its read-only publication mirror.

## Choose the documentation version

- `main` — current development documentation, synchronized from monorepo `main`.
- `vMAJOR.MINOR.PATCH` — documentation corresponding to the exact monorepo release source commit.

When using an installed Coretsia release, select its matching Git tag in the documentation repository. For example, a release installed as Composer version `0.17.0` corresponds to documentation tag `v0.17.0`; version `0.17.1` corresponds to `v0.17.1`. These are version-selection examples, not statements that the releases or documentation tags have been published.

If the matching documentation tag is unavailable, inspect `docs/` at the corresponding monorepo release tag, if available. Do not treat development documentation on `main` as the documentation for an installed release.

Source-path references in the documentation, such as `packages/core/kernel/PUBLIC_API.md`, identify paths relative to the monorepo root. Inspect those sources at the corresponding monorepo release tag, or at monorepo `main` when reading development documentation.

Documentation follows the shared monorepo publication model. Main synchronization does not create production release tags. Released documentation inherits the same immutable monorepo release tag as the published packages. Documentation has no independent release process and is not a Composer package or a Packagist distribution.

The canonical publication contract is defined in the [Packaging strategy](./architecture/PACKAGING.md#127-documentation-split-publishing-must).

## Documentation map

### Contracts and architectural decisions

- [SSoT index](./ssot/INDEX.md) — canonical contracts, invariants, schemas, and ownership rules.
- [ADR index](./adr/INDEX.md) — architectural decisions, rationale, and decision lifecycle.

### Architecture

- [Repository structure](./architecture/STRUCTURE.md) — package catalog, repository layout, and composition model.
- [Packaging strategy](./architecture/PACKAGING.md) — package identity, versioning, and publication law.
- [Compile-time package dependencies](./architecture/DEPENDENCIES.md) — canonical dependency boundaries.
- [Determinism contract](./architecture/DETERMINISM.md) — reproducibility and runtime guarantees.
- [Runtime driver resolution](./architecture/runtime-driver-resolution.md) — driver selection and compatibility.
- [Worker architecture](./architecture/worker.md) — persistent process topology and ownership.
- [Branding specification](./architecture/BRANDING.md) — project visual identity rules.

### Guides

Repository development:

- [Quickstart](./guides/quickstart.md)
- [Developer onboarding](./guides/onboarding.md)
- [Development workflow](./guides/development-workflow.md)
- [Command catalog](./guides/commands.md)
- [Git hooks](./guides/git-hooks.md)
- [Dependency graph](./guides/dependency-graph.md)

Application runtime:

- [Custom mode presets](./guides/custom-mode-presets.md)
- [Routing](./guides/routing.md)
- [HTTP application dispatch](./guides/http-app.md)
- [CORS middleware](./guides/cors.md)
- [HTTP error pages](./guides/error-pages.md)
- [HTTP debug endpoints](./guides/http-debug-endpoints.md)

Release and distribution:

- [Releasing](./guides/releasing.md)
- [Packagist split publishing](./guides/packagist-split-publishing-guide.md)

### Operations

- [Maintenance mode](./ops/maintenance-mode.md)
- [Architecture generator idempotence evidence](./ops/architecture-generator-evidence.md)

## Contributing

All documentation changes MUST be authored in the [Coretsia monorepo](https://github.com/coretsia/monorepo). Do not edit the published documentation mirror directly.

Follow the monorepo's [current contribution guidelines](https://github.com/coretsia/monorepo/blob/main/CONTRIBUTING.md) and submit changes through the monorepo pull request process. Update code, affected public contracts, and corresponding documentation in the same change set where applicable.

## License

Coretsia documentation is licensed under the Apache License, Version 2.0. The documentation repository publishes the canonical monorepo `LICENSE`, `NOTICE`, and `SECURITY.md` files at its root.
