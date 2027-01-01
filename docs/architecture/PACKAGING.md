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

# Packaging strategy (monorepo packaging law) (Non-product doc)

> Canonical / single-choice. \
> This is the single source of truth for monorepo packaging rules. Any other documents MUST refer to this file and MUST NOT introduce alternative rules.

---

## 0) Scope

This document fixes one canonical packaging strategy for the monorepo:

- Package identity: `path ↔ package_id ↔ composer ↔ namespace`.
- Publishable units law: which Composer products under `packages/**` are publishable vs repository-only tooling/state/docs.
- Split repository publication: Composer package distributions and the derived documentation repository.
- Versioning: one release line for the entire repository.

---

## 1) Terminology (normative)

- publishable product — a Composer distribution explicitly owned under `packages/**`.
- layered package — a publishable package at `packages/<layer>/<slug>/`.
- layer — the top layered-package category under `packages/` (for example: `core`, `platform`).
- slug — the layered package identifier within a layer in kebab-case (for example: `problem-details`).
- package_id — stable repository tooling identity; for layered packages it is `<layer>/<slug>`. Special-distribution ids are defined by the deterministic package/split plan and MUST NOT be fabricated from fake layer/slug values.
- composer name — the exact package identity declared by `composer.json` `name`.
- namespace root — the root PHP namespace for products that own PHP source.
- special distribution — a publishable product whose source shape is not `packages/<layer>/<slug>/`, currently `packages/framework/` and `packages/applications/skeleton/`.

---

## 2) Canonical package location (MUST)

### 2.1. Publishable product paths (single-choice)

Publishable Composer products MUST live under `packages/**`.

Canonical source shapes are:

- layered packages: `packages/<layer>/<slug>/`
- framework distribution: `packages/framework/`
- skeleton distribution: `packages/applications/skeleton/`

For layered packages:

- package_id MUST be `<layer>/<slug>`;
- Composer naming MUST follow `coretsia/<layer>-<slug>`.

Special public distributions are:

- `packages/framework/` → `coretsia/framework`
- `packages/applications/skeleton/` → `coretsia/skeleton`

For every publishable product, the authoritative Composer identity is its `composer.json` `name` field. Filesystem location MUST NOT be used as a universal Composer-name derivation mechanism.

Examples:

- `packages/core/contracts/` ↔ `core/contracts` ↔ `coretsia/core-contracts`
- `packages/platform/problem-details/` ↔ `platform/problem-details` ↔ `coretsia/platform-problem-details`
- `packages/framework/` ↔ `coretsia/framework`
- `packages/applications/skeleton/` ↔ `coretsia/skeleton`

### 2.2. Allowed layers (single-choice)

For layered packages, `<layer>` MUST be one of:

- `core`
- `platform`
- `integrations`
- `enterprise`
- `devtools`
- `presets`

---

## 3) Slug rules (MUST)

### 3.1. Format (single-choice)

`<slug>` MUST be kebab-case and MUST match:

- `/\A[a-z0-9][a-z0-9-]*\z/`

### 3.2. Uniqueness policy (single-choice)

- `<slug>` MUST be unique within one layer.
- `<slug>` MAY repeat across different layers (global uniqueness is ensured by the composer prefix `coretsia/<layer>-...`).

---

## 4) Composer identity mapping (MUST)

The package `composer.json` `name` field is the Composer identity source of truth.

For layered packages, the canonical naming convention is:

- `coretsia/<layer>-<slug>`

Special distributions use fixed identities:

- `packages/framework/` → `coretsia/framework`
- `packages/applications/skeleton/` → `coretsia/skeleton`

Tooling MAY validate that layered package names match their canonical convention, but package discovery and publishing MUST read identity from `composer.json.name` rather than deriving it blindly from filesystem depth.

MUST NOT:

- non-`coretsia/*` package identities for Coretsia public products,
- fake layer/slug identities for special distributions,
- per-package independent versioning (see §11).

---

## 5) Deterministic namespace mapping (MUST)

### 5.1. StudlyCase algorithm (single-choice)

We define `Studly(x)` as follows:

- `x` is split by `-` into tokens;
- for each token:
  - first character → uppercase,
  - all other characters → lowercase,
  - digits are preserved as-is;
- the tokens are concatenated.

Examples:

- `problem-details` → `ProblemDetails`
- `http-client` → `HttpClient`
- `cli` → `Cli`

### 5.2. Rule (single-choice)

Layered package namespaces MUST be deterministically derived from `{layer, slug}` — with the core exception defined below.

#### A) Core packages (`core/*`) (single-choice)

For `core/*` packages, the namespace root MUST be:

- `Coretsia\<Studly(slug)>\...`

Examples:

- `core/contracts` → `Coretsia\Contracts\...`
- `core/foundation` → `Coretsia\Foundation\...`
- `core/kernel` → `Coretsia\Kernel\...`

#### B) Non-core packages (`platform/*`, `integrations/*`, `enterprise/*`, `devtools/*`, `presets/*`) (single-choice)

For non-core packages, the namespace root MUST be:

- `Coretsia\<Studly(layer)>\<Studly(slug)>\...`

Examples:

- `platform/cli` → `Coretsia\Platform\Cli\...`
- `platform/problem-details` → `Coretsia\Platform\ProblemDetails\...`
- `integrations/cache-redis` → `Coretsia\Integrations\CacheRedis\...`
- `devtools/internal-toolkit` → `Coretsia\Devtools\InternalToolkit\...`

### 5.3. Source + tests mapping (MUST)

For any layered package:

- `packages/<layer>/<slug>/src` MUST map to the namespace root (see §5.2).
- `packages/<layer>/<slug>/tests` MUST map to `...\Tests\...` under the same root.

Examples:

- `packages/core/kernel/src` → `Coretsia\Kernel\...`
- `packages/core/kernel/tests` → `Coretsia\Kernel\Tests\...`
- `packages/platform/problem-details/src` → `Coretsia\Platform\ProblemDetails\...`
- `packages/platform/problem-details/tests` → `Coretsia\Platform\ProblemDetails\Tests\...`

### 5.4. Canonical namespace/source-path exceptions (MUST)

Most package namespace roots and source paths are derived mechanically by §5.2 and §5.3.

The following exceptions are canonical and MUST be treated as part of the packaging law:

| package_id           | namespace root               | source path      | rationale                                                              |
|----------------------|------------------------------|------------------|------------------------------------------------------------------------|
| `core/dto-attribute` | `Coretsia\Dto\Attribute\...` | `src/Attribute/` | DTO marker attribute namespace is locked by DTO policy and public API. |

Rules:

- Exceptions in this table are normative.
- Package compliance tooling MAY encode these exceptions directly.
- New exceptions MUST NOT be added without an explicit ADR or canonical architecture justification.
- Packages not listed here MUST use the derived mapping from §5.2 and §5.3.

---

## 6) Collision safety (MUST)

Because `core/*` uses the short root `Coretsia\<Studly(slug)>`, collisions with non-core layers must be prevented.

### 6.1. Reserved slugs for `core/*` (MUST)

Because for `core/*` the namespace root is defined as `Coretsia\<Studly(slug)>`, collisions with non-core layers must be prevented, where the namespace root contains the layer segment (for example `Coretsia\Platform\...`).

#### Normative rule (single-choice)

For `core/*` packages, the value of `Studly(<slug>)` MUST NOT equal any of:

- `Core`
- `Platform`
- `Integrations`
- `Enterprise`
- `Devtools`
- `Presets`

#### Equivalent slug values (derived)

Because `<slug>` MUST be kebab-case (see §3.1), this rule means that the following `<slug>` values MUST NOT be used under `core/*`:

- `core`
- `platform`
- `integrations`
- `enterprise`
- `devtools`
- `presets`

Rationale:

- `core/*` has short canonical namespaces (`Coretsia\Foundation`, etc.).
- non-core packages include the layer segment (`Coretsia\Platform\...`) for global uniqueness.
- the prohibition guarantees that `Coretsia\<Studly(slug)>` will not intersect with `Coretsia\<Studly(layer)>\...`.

---

## 7) Publishable units law (MUST)

### 7.1. Publishable (single-choice)

Publishable units are explicit Composer products under `packages/**`.

Supported source shapes include:

- `packages/framework/composer.json`
- `packages/applications/skeleton/composer.json`
- `packages/<layer>/<slug>/composer.json`

Package discovery MUST inspect publishable Composer manifests under `packages/**`.

Package identity MUST be read from `composer.json.name`.

A grouping directory without its own `composer.json` is not itself a publishable package.

### 7.2. Non-publishable (single-choice)

The following parts of the repository MUST NOT be considered publishable packages (and MUST NOT be positioned as such):

- `tools/**` — tooling, gates, CI rails, generators, and tooling support
- `var/**` — mutable/generated repository workspace state
- `vendor/**` — root workspace dependencies
- `docs/**` — documentation authoring source, not a Composer product; documentation split publishing is defined in §12.7
- repo root `composer.json` — developer workspace manifest, not a public package
- other repo root files (`README.md`, `LICENSE`, etc.) — navigation/rules/legal SSoT, not packages

> If tooling requires a composer package, it MUST be implemented as a normal package under `packages/devtools/*` (as a publishable unit), or explicitly marked as a tooling-only library with its own rule space (outside this document).

### 7.3. Consumer-owned HTTP entrypoints (MUST)

The Skeleton distribution ships executable Web and API front controllers as consumer application code:

- `packages/applications/skeleton/apps/web/public/index.php`
- `packages/applications/skeleton/apps/api/public/index.php`

These front controllers are owned by the consuming application. They MUST NOT be treated as framework package defaults or framework-owned HTTP entrypoints.

Each front controller derives the consumer application root from its own location and invokes the shared application-owned bootstrap with its explicit target (`web` or `api`).

Front controllers MUST NOT own independent artifact-path resolution, runtime boot, request construction, response emission, or fallback response behavior.

The shared classic SAPI bootstrap is:

```text
packages/applications/skeleton/bootstrap/HttpFrontController.php
```

It and its supporting transport and failure-handling classes remain under the consumer application root and outside both public document roots.

The shared bootstrap coordinates configured Kernel artifact boot and canonical HTTP runtime execution. `SapiTransport` owns PSR-7 request construction and canonical finalized PSR-7 response emission. `StartupFailureResponder` owns fixed emergency SAPI response presentation when the bootstrap cannot produce a usable canonical response; it does not replace the runtime HTTP error-handling pipeline.

Shared bootstrap code MUST NOT be placed under `apps/web/public/` or `apps/api/public/`.

The Skeleton HTTP configuration is target-local:

- `apps/web/config/http.php`
- `apps/api/config/http.php`

These files contain application overrides. The Skeleton MUST NOT provide a root-level `config/http.php` acting as a package-wide HTTP default. HTTP package defaults remain owned by the HTTP runtime package.

---

## 8) Package scaffold baseline (MUST)

Every layered package under `packages/<layer>/<slug>/` MUST contain the canonical layered-package scaffold.

Special distributions `coretsia/framework` and `coretsia/skeleton` are governed by their own distribution contracts and MUST NOT be forced into the layered-package scaffold.

### 8.1. Required artifacts for every layered package (single-choice)

Every layered package MUST contain:

- `composer.json`
- `README.md`
- `LICENSE`
- `NOTICE`
- `src/`
- `tests/Contract/`
- `tests/Contract/CrossCuttingNoopDoesNotThrowTest.php`

### 8.2. Canonical legal files (single-choice)

Legal files in every publishable product MUST be byte-identical to the monorepo root legal files:

- package `LICENSE` MUST equal repo root `LICENSE`
- package `NOTICE` MUST equal repo root `NOTICE`

Package-level legal files MUST NOT drift from the repository canonical legal text.

### 8.3. README baseline (single-choice)

Every layered package `README.md` MUST include at minimum the following sections:

- `## Observability`
- `## Errors`
- `## Security / Redaction`

The sections MAY be short for layered packages where the topic is not applicable, but they MUST exist to keep package policy review uniform.

---

## 9) Composer package metadata (MUST)

Every publishable product MUST define canonical Composer metadata in `composer.json`.

### 9.1. Baseline Composer fields (single-choice)

For every publishable product:

- `"name"` MUST contain the canonical Coretsia Composer identity for that product.
- `"license"` MUST equal `Apache-2.0`.
- `coretsia/skeleton` MUST use Composer `"type": "project"`.
- `coretsia/framework` MUST use Composer `"type": "metapackage"` while it remains a dependency-only distribution with no installable package payload.
- all currently defined layered Coretsia packages MUST use Composer `"type": "library"`.
- `autoload.psr-4`, when the product owns PHP source, MUST map its canonical namespace to the owned source path.
- `autoload-dev.psr-4`, when present, MUST map owned test namespaces to owned test paths.

Layered package naming and namespace rules remain governed by §§4–5.

Canonical layered-package generation MUST use the existing `tools/build/new-package.php` generator, exposed through `composer package:new`. Required arguments remain `--layer`, `--slug`, and `--kind`; `--repo-root`, `--description`, and `--keywords` are optional. Arguments accept both `--key=value` and `--key value` forms. Omitting `--repo-root` retains canonical `RepositoryContext` discovery; metadata arguments MUST NOT alter repository-root resolution.

The repository-root `composer.json` is the development-workspace metadata source, not a publishable package. Newly generated layered packages MUST inherit only `authors`, `homepage`, `support`, and `config.platform.php` from that file. The generator MUST reject missing or structurally invalid required shared metadata, including malformed author email/homepage fields and support email/URL fields, before atomic package commit. Package-local Composer `name`, `type`, PSR-4 mappings, `extra.coretsia` identity, `license = Apache-2.0`, `require.php = ^8.4`, and `config.sort-packages = true` remain generated independently. Root dependencies, scripts, distribution metadata, and package identity MUST NOT be inherited.

An explicit `--description=<text>` MUST be preserved verbatim after validation. Without it, the generator MUST use the deterministic neutral description `Coretsia <layer>/<slug> <kind> package.`; package names MUST NOT be used to infer capabilities. Descriptions MUST be nonempty, valid UTF-8, single-line, free of control characters and surrounding whitespace, and at most 240 bytes.

Composer `keywords` MUST always be generated as a nonempty deterministic JSON list. When the optional `--keywords=<comma-separated-tokens>` argument is omitted, the generator MUST emit exactly the canonical baseline `coretsia`, `php`, `framework`, in that order. An explicitly empty `--keywords` value MUST be rejected, not treated as omission. When nonempty keywords are explicitly supplied, the generator MUST emit only the validated caller-provided values without merging baseline keywords or inferring layer, slug, kind, or package capabilities. Explicit tokens MUST follow lowercase ASCII kebab-case grammar, permitting single hyphen separators and numeric components (for example, `psr-11`, `data-transfer-object`, and `unit-of-work`). Empty tokens, repeated separators, surrounding whitespace, control bytes, and malformed values MUST be rejected. Duplicate values MUST be removed while preserving first-occurrence order, and the resulting list MUST contain at most 24 distinct keywords. Root Composer keywords MUST NOT be inherited. No package-specific keyword registry, classifier, or discovery pipeline is permitted.

Raw `--description` and `--keywords` argument values MUST be validated without whitespace normalization. Omitting either metadata argument MUST activate its deterministic fallback; explicitly supplying an empty value MUST fail validation. No leading, trailing, or token-level whitespace trimming is permitted for metadata arguments. Legacy trimming for `--layer`, `--slug`, `--kind`, and `--repo-root` remains unchanged. Repeated metadata options and invalid metadata MUST fail through `CORETSIA_NEW_PACKAGE_FAILED`, without revealing raw values, committing a partial package, or leaving staging artifacts. Serialization MUST reuse `ComposerJson::encodeCanonical()` and preserve UTF-8, LF-only text, the final newline, two-space indentation, and deterministic field/list ordering.

The generator MUST NOT infer extensions, PSR dependencies, Kernel/platform package dependencies, or `extra.coretsia.requires` from layer, slug, or kind. Package-specific Composer requirements and module dependencies are explicit implementation deliverables. The existing generator, scaffold synchronization, and atomic staging/commit pipeline remain the sole owners of new package generation.

### 9.2. Coretsia package kind (single-choice)

Every layered package MUST declare:

```json
{
  "extra": {
    "coretsia": {
      "kind": "library"
    }
  }
}
```

The value of `extra.coretsia.kind` MUST be exactly one of:

- `library`
- `runtime`

### 9.3. Library packages (MUST)

A layered package with:

```json
{
  "extra": {
    "coretsia": {
      "kind": "library"
    }
  }
}
```

is a library package.

Library packages:

- MUST NOT be required to define runtime module metadata.
- MUST NOT be required to contain runtime-only scaffold paths such as `src/Module/`, `src/Provider/`, or `config/`.
- MAY contain only library code, contracts, marker attributes, value objects, test support, or other non-runtime package surfaces.

### 9.4. Runtime packages (MUST)

A layered package with:

```json
{
  "extra": {
    "coretsia": {
      "kind": "runtime"
    }
  }
}
```

is a runtime package.

Runtime packages MUST declare canonical runtime metadata under `extra.coretsia`:

- `moduleId`
- `moduleClass`
- `providers`

`consoleProviders` is optional. When present, it declares Console command-provider contributions and MAY be an empty list.

`defaultsConfigPath` is conditional on the runtime package owning a reserved config root.

For a runtime package at:

```text
packages/<layer>/<slug>/
```

the metadata MUST follow these rules:

- `moduleId` MUST equal `<layer>.<slug>`.
- `moduleClass` MUST equal the canonical package-local runtime module FQCN.
- `providers` MUST include the canonical native runtime service provider FQCN and preserve the declared runtime provider order.
- `consoleProviders`, when declared, MUST contain the canonical ordered Console contribution declarations independently of native runtime `providers`.
- `requires` and `conflicts`, when declared, MUST contain canonical runtime module ids and remain Composer-metadata-owned.
- A runtime package that owns a reserved config root MUST declare `defaultsConfigPath`.
- When present, `defaultsConfigPath` MUST equal `config/<root>.php`, where `<root>` is the exact reserved config root owned by that package.
- The config root MUST follow the canonical config-root naming and ownership rules and MUST NOT be derived blindly from the package slug.
- Canonical repository tooling MUST resolve runtime config-root ownership directly from `docs/ssot/config-roots.md`; package slug normalization MUST NOT create or imply ownership.
- The `package:new` generator MUST emit `defaultsConfigPath` only for a runtime package that owns a reserved config root.
- Canonical scaffold synchronization MUST generate defaults and declarative rules at the exact registered paths, with `configRoot` matching the reserved root.
- Package compliance checks MUST reject missing, unregistered, or noncanonical default-config declarations and mismatched ruleset root identities.
- A config-free runtime package MUST remain valid without `defaultsConfigPath`, `config/`, or placeholder configuration files.
- Missing, malformed, ambiguous, or conflicting registry ownership metadata MUST fail closed without inferring an alternative config root.
- A config-free runtime package MUST NOT be required to declare `defaultsConfigPath` or create a placeholder defaults file.

The optional `extra.coretsia.consoleProviders` field declares potential package-owned Console command contributions.

When present, it MUST be a declaration-ordered list of records with exactly this shape:

```text
array{
    providerClass: string,
    availability: 'enabled'|'installed-project'
}
```

`providerClass` MUST satisfy the canonical runtime provider FQCN validation contract.

The availability values have distinct admission semantics:

- `enabled` — the owning module must participate in at least one successfully resolved project target plan and must not be explicitly excluded from the Console runtime plan.
- `installed-project` — admission is based on the validated physically installed module declaration independently of runtime-module participation and Console runtime-module exclusion. Such contributions own general project-scoped commands.

Declaration order MUST be preserved. Duplicate provider classes under case-insensitive ASCII identity, declarations duplicated across `providers` and `consoleProviders`, invalid record shapes, explicit `null`, and unsupported availability values MUST be rejected through the canonical installed module metadata validation boundary.

An absent field or an explicitly empty list declares no Console contributions. Packages without Console command contributions MUST NOT be required to declare an empty `consoleProviders` field.

Native runtime providers supply target-local runtime definitions. Console contribution providers supply admitted command-side definitions through canonical Console composition without activating their owning runtime module.

`consoleProviders` MUST NOT:

- declare Composer installation roots or retain otherwise removable Composer packages;
- introduce runtime dependency or conflict edges;
- extend a target-local runtime module plan;
- load the owning module's default-config source into Console solely through contribution admission;
- participate in release installation catalog metadata or approved installation-plan identity;
- introduce another command discovery registry or provider composition mechanism.

The canonical metadata normalization and contribution admission rules are governed by `docs/ssot/modules-and-manifests.md`, `docs/ssot/runtime-container-definitions.md`, and `docs/ssot/tags.md`.

Runtime module identity, dependency/conflict edges, provider-planning declarations, and optional default-config declarations remain authoritative under validated `extra.coretsia` metadata. Package-local module helpers MUST NOT replace these metadata sources or be instantiated by Kernel discovery to derive them.

The canonical runtime module class file MUST be:

```text
src/Module/<StudlySlug>Module.php
```

The canonical runtime service provider class file MUST be:

```text
src/Provider/<StudlySlug>ServiceProvider.php
```

Where `StudlySlug` is derived by the `Studly(slug)` algorithm defined in this document.

---

## 10) Runtime package shape and reserved package identifiers (MUST)

### 10.1. Runtime package scaffold (single-choice)

Every runtime package MUST contain:

- `src/Module/`
- `src/Provider/`
- `src/Module/<StudlySlug>Module.php`
- `src/Provider/<StudlySlug>ServiceProvider.php`

A runtime package that owns a reserved config root MUST additionally contain:

- `config/`
- `config/<root>.php`
- `config/rules.php`

`<root>` MUST equal the exact config root owned by the package in the canonical config-roots registry.

A config-free runtime package MAY omit `config/` entirely. It MUST NOT be required to introduce placeholder config defaults, placeholder validation rules, or placeholder `defaultsConfigPath` metadata solely to satisfy the runtime-package scaffold.

### 10.2. Runtime config shape (single-choice)

For a runtime package that owns a reserved config root, the canonical defaults file is:

```text
config/<root>.php
```

The defaults file MUST return a plain array subtree and MUST NOT repeat the root wrapper.

The owning runtime package MUST also provide:

```text
config/rules.php
```

The rules file MUST return a plain declarative ruleset array and MUST NOT introduce executable validators, closures, service instances, or runtime wiring objects.

A config-owning runtime package MAY additionally provide:

```text
config/deprecations.php
```

A runtime package without a reserved config root has no package-owned default-config source. It MUST NOT be required to synthesize `config/`, defaults, rules, or deprecations files, and MUST NOT be required to declare `extra.coretsia.defaultsConfigPath`.

When `defaultsConfigPath` is declared, it MUST identify the package-owned `config/<root>.php` file using the canonical logical package-relative path. It MUST NOT contain or imply a physical Composer installation path.

Config root ownership and config subtree invariants are governed by:

```text
docs/ssot/config-roots.md
```

This packaging document MUST NOT introduce an alternative config-root ownership model.

### 10.3. Globally forbidden slugs (single-choice)

The following slugs MUST NOT be used for layered packages:

- `app`
- `modules`
- `shared`

Rationale:

- `app` is reserved for consuming applications / skeleton semantics.
- `modules` is reserved for module-selection/config terminology.
- `shared` is ambiguous and does not encode package ownership or layer semantics.

### 10.4. Reserved slugs (single-choice)

The following slugs are reserved and MUST NOT be used by arbitrary new packages:

- `kernel`
- `observability`

Reserved slugs MAY be used only by canonical owner packages or paths explicitly assigned by canonical architecture or SSoT ownership rules.

Current reserved slug ownership:

| slug            | allowed canonical package_id | notes                                                                                                                                            |
|-----------------|------------------------------|--------------------------------------------------------------------------------------------------------------------------------------------------|
| `kernel`        | `core/kernel`                | Canonical kernel runtime owner package.                                                                                                          |
| `observability` | none yet                     | Reserved umbrella term; use concrete packages such as logging, metrics, or tracing unless a future canonical owner assigns this slug explicitly. |

The existing canonical package `packages/core/kernel/` MUST remain valid and MUST NOT fail package compliance because of the reserved-slug rule.

---

## 11) Versioning and release-line package policy (MUST)

Versioning MUST be monorepo-wide:

- the repository has one release line: git tags `vMAJOR.MINOR.PATCH`;
- all packages in the monorepo have the same version derived from the repo tag.

MUST NOT:

- per-package independent versions,
- “internal” tags for individual packages.

### 11.1. Package version source (single-choice)

Package versions published to Packagist MUST be derived from git tags in split repositories.

Package `composer.json` files MUST NOT contain a manual `version` field.

Rationale:

- Packagist derives package versions from VCS tags.
- Package-local `version` fields can drift from the monorepo release tag.
- The monorepo release tag remains the single source of package version truth.

### 11.2. Release-line tooling SSoT (single-choice)

The tooling SSoT for the active package release line is:

```text
tools/release/release-line.json
```

This file owns:

- `currentMinor` — current release minor, for example `0.4`;
- `devVersion` — Composer workspace dev version, for example `0.4.x-dev`;
- `publicConstraint` — public internal dependency constraint, for example `^0.4.0`.

`schemaVersion` is the schema version of `release-line.json`, not the package release version.

`schemaVersion` MUST NOT be changed for ordinary patch or minor releases.

### 11.3. Monorepo workspace package resolution (single-choice)

The monorepo workspace MUST resolve local package changes through Composer path repositories.

Managed local path repository entries (`packages/framework` and `packages/*/*`) MUST contain canonical release-line metadata derived from:

```text
tools/release/release-line.json
```

Each discovered local package version in managed workspace path repositories MUST use `devVersion`.

Example:

```json
{
  "options": {
    "symlink": true,
    "reference": "config",
    "versions": {
      "coretsia/core-contracts": "0.4.x-dev"
    }
  }
}
```

This keeps local development source-linked through symlinks while allowing package constraints to use release-line dev versions instead of `dev-main`.

### 11.4. Internal Coretsia dependency constraints (MUST)

Published or split-publish allowlisted packages MUST NOT require internal `coretsia/*` packages as `dev-main`.

Published or split-publish allowlisted packages MUST NOT require internal `coretsia/*` packages as `*`.

Published or split-publish allowlisted packages MUST NOT require internal `coretsia/*` packages with `@dev` stability flags.

Published or split-publish allowlisted packages MUST NOT require internal `coretsia/*` packages with exact SemVer pins.

Published or split-publish allowlisted packages MUST use the release-line `publicConstraint` for internal `coretsia/*` dependencies.

Example for release line `0.4`:

```json
{
  "require": {
    "coretsia/core-contracts": "^0.4.0"
  }
}
```

The public internal constraint MUST be synchronized from:

```text
tools/release/release-line.json
```

Do not edit public internal `coretsia/*` dependency constraints manually except as part of changing the release-line SSoT and running the canonical synchronization commands.

### 11.5. Consumer installation catalog and managed root constraints (MUST)

`coretsia/framework` is the consumer baseline dependency distribution and the Kernel-only Framework metapackage.

Its direct Composer requirements are limited to:

- `php: ^8.4`
- `coretsia/core-kernel` at the current release-line `publicConstraint` defined by §§11.2 and 11.4.

The Framework baseline MUST NOT introduce mandatory concrete PSR-7/17 implementation dependencies or optional runtime package dependencies.

The Skeleton is a separate Composer project distribution. Its root `composer.json` explicitly requires:

- `php: ^8.4`
- `coretsia/framework` at the same current release-line `publicConstraint`
- `nyholm/psr7: ^1.8`

The exact Coretsia Composer constraints are synchronized from the release-line SSoT into the corresponding manifests.

The Nyholm requirement is owned by the Skeleton application. It is not part of the Framework metapackage or the Kernel-only runtime dependency baseline.

The shipped Web and API target-local `config/http.php` files select `http.factory = nyholm`.

This selection is an application override, not an HTTP package default. The HTTP package retains its canonical `external` factory default.

Consumers retain ownership of concrete PSR-7/17 implementation dependencies and MAY replace Nyholm through ordinary Composer operations together with the corresponding target-local factory configuration.

Framework and HTTP runtime packages MUST NOT introduce mandatory concrete PSR-7/17 implementation dependencies.

Mode-dependent physical Coretsia package requirements are derived only through explicit Kernel DependencySync planning. The versioned consumer installation catalog is distributed inside `coretsia/core-kernel` at:

```text
resources/packaging/installation-catalog.php
```

Repository authoring owns the deterministic generator/check rail:

```bash
php tools/build/installation_catalog.php --apply
php tools/build/installation_catalog.php --check
```

Catalog package constraints MUST come from the canonical release-line policy. Catalog entries MUST map validated runtime module identities to canonical Composer package names and module dependency/conflict edges; repository source paths MUST NOT be part of the distributed catalog.

DependencySync may mutate only Coretsia root requirements recorded in its `extra.coretsia.dependencySync` ownership marker. Untracked roots remain project-owned, including untracked `coretsia/*` roots.

Every explicit non-Coretsia root in `require` or `require-dev` is protected project state. A Coretsia synchronization MUST preserve its root constraint, locked identity, and installed identity. Composer may resolve transitive dependencies only within that protected-root boundary; a solve that requires changing a protected root fails instead of silently widening root ownership.

Runtime module discovery still uses installed Composer metadata. The installation catalog is pre-install planning input, not installed-state discovery.

Configured DependencySync installation derives one physical Composer package union from the complete target-local dependency closures of effective project membership, including the mandatory Console source host.

Console contribution declarations remain installed runtime-composition metadata. They do not alter installation catalog entries, approved installation-plan identity, managed-root ownership, or fresh installed dependency verification.

An installed-project contribution remains available only while its owning package is physically installed. Contribution admission does not establish an independent Composer package retention mechanism.

## 12) Split repository publishing targets (MUST)

Sections §12.1–§12.6 define the publication contract for Composer packages distributed through Packagist.

Documentation is a separate non-Composer publication target governed by §12.7. It MUST NOT alter the package discovery, identity, content, or distribution rules defined for Composer packages.

### 12.1. Canonical publish target (single-choice)

Packagist.org publish target MUST be split repositories (one publishable product → one VCS repository).

For every allowlisted publishable product discovered under `packages/**`:

- the deterministic split plan owns its source `pathPrefix`, package identity, and target split repository;
- the contents of `pathPrefix` become the split repository root;
- `composer.json` therefore lives at the split repository root.

The monorepo root is the developer workspace and source of truth and MUST NOT be submitted to Packagist as a public package.

Rationale (normative): Packagist expects `composer.json` at the root of the VCS repository, and versions are taken automatically from git tags.

### 12.2. Split repository identity and mapping (single-choice)

Composer package split repository identity MUST come from the deterministic split plan.

For each publishable product, the plan MUST provide at minimum:

- stable `package_id`
- source `pathPrefix`
- Composer package name
- GitHub repository owner
- GitHub repository name

Layered packages MAY use their canonical `<layer>-<slug>` repository-name convention.

Special distributions MUST be represented explicitly and MUST NOT require fake layer/slug identities.

Package publishing code MUST NOT derive Composer identity solely from filesystem layout.

### 12.3. Split content law (single-choice)

Composer package split repository content MUST equal exactly the source distribution subtree selected by the deterministic split plan.

- the contents of `pathPrefix` MUST become the split repository root;
- `pathPrefix` itself MUST NOT appear as a nested directory wrapper;
- split content MUST NOT include unrelated monorepo content such as `docs/**`, `tools/**`, root `var/**`, root workspace files, or other package source trees.

### 12.4. Tag/version propagation (single-choice)

Versioning remains monorepo-wide (§11), therefore:

- Monorepo git tags `vMAJOR.MINOR.PATCH` are the single source of version truth.
- Every allowlisted package split repository MUST receive the same tag `vMAJOR.MINOR.PATCH`, which MUST point to the split commit corresponding to that package.
- Tags MUST NOT be rewritten/re-tagged (immutability policy).

Packagist picks up new versions automatically from tags in the VCS repository.

### 12.5. Auto-update policy (single-choice)

Canonical publishing procedure MUST use auto-update (service hook / GitHub integration):

- For every split repo that is submitted to Packagist, GitHub hook / auto-sync MUST be enabled.
- Manual “Update” in the UI MUST NOT be part of the canonical release procedure.
- Hook mode (GitHub) is recommended and gives crawl-on-push behavior.

### 12.6. Private phase status (MUST)

While the package repositories are not public:

- Packagist submission and auto-update MUST NOT be considered completed until successful public publication has been verified.
- Use of a private registry or Private Packagist requires an explicit architectural decision.

Split publication automation and its validation MAY operate independently of Packagist availability. Successful split publication alone MUST NOT be treated as evidence of successful Packagist publication.

### 12.7. Documentation split publishing (MUST)

#### Publication identity and ownership (single-choice)

The monorepo `docs/` directory is the single authoring source of truth for Coretsia documentation.

Published documentation MUST be distributed through the derived Git repository `coretsia/docs`.

- publication target kind: `docs`
- publication target ID: `docs`
- split repository: `coretsia/docs`

The derived repository is a read-only publication mirror. Documentation changes MUST be authored in the monorepo and MUST NOT be committed directly to the split repository.

Documentation is not a Composer package. It MUST NOT participate in Composer package discovery, package identity mapping, dependency graphs, package split-plan generation, release-line constraint synchronization, consumer installation catalogs, or Packagist publication.

#### Publication content law (single-choice)

The documentation projection MUST use the following explicit source allowlist:

- `docs/adr/**`
- `docs/architecture/**`
- `docs/guides/**`
- `docs/ops/**`
- `docs/ssot/**`
- `docs/README.md`
- `LICENSE`
- `NOTICE`
- `SECURITY.md`

Only regular non-executable Markdown files under the allowlisted documentation directories and the explicitly listed files MAY be published.

Path mapping MUST be deterministic:

- the leading `docs/` prefix MUST be removed;
- relative paths within the allowlisted documentation directories MUST be preserved;
- `docs/README.md` MUST become the split repository root `README.md`;
- the canonical monorepo root `LICENSE`, `NOTICE`, and `SECURITY.md` MUST retain their root paths and exact committed file bytes.

The legal and security files remain owned by the monorepo. The documentation split MUST NOT maintain independent copies with different contents.

The selected source commit MUST contain all four required root files after projection: `README.md`, `LICENSE`, `NOTICE`, and `SECURITY.md`.

`docs/assets/**`, `docs/roadmap/**`, other non-allowlisted documentation directories, package source trees, tooling, workspace state, and unrelated repository root files MUST NOT appear in the published documentation history.

Symlinks, gitlinks, executable files, and other unsupported entries MUST NOT be published. Unsupported paths, file types, or modes within the selected source allowlist MUST fail projection.

#### Deterministic Git projection (MUST)

The documentation projection MUST be derived from committed Git objects of the selected monorepo source commit and its first-parent history.

The activation boundary is the first commit in that first-parent history containing the documentation split adapter `.github/scripts/split-docs.sh`.

- Documentation publication history MUST start at the activation boundary.
- Monorepo history preceding the activation boundary MUST NOT be published.
- Historical snapshots MUST exclude unsupported entries.
- Dirty, ignored, or untracked working-tree contents MUST NOT affect the projected documentation.
- Published file contents MUST be preserved without Markdown transformation.
- Derived commits MUST use a fixed publisher identity, the corresponding source commit timestamp, and a deterministic commit message identifying the originating source commit.
- Identical selected source commits and committed history MUST produce identical documentation split trees and commit IDs in independent clones.

A derived commit MUST be created only when the projected tree changes. An unchanged projected tree MUST reuse the preceding documentation split commit.

Previously published split history MUST NOT be retroactively altered by changes to the projection algorithm or publication allowlist.

#### Shared publication mechanism (MUST)

Documentation publishing MUST use the existing `.github/workflows/split-publish.yml` publication workflow.

The existing Composer package targets and exactly one documentation target MUST participate in the same publication matrix.

- Composer package targets use the package subtree split operation.
- The documentation target uses the deterministic documentation projection adapter.
- Both target kinds use the same repository-scoped GitHub App authentication, repository access verification, branch publication, and release-tag publication mechanism.

Documentation publishing MUST follow the same concurrency, non-force push, bounded retry, and failure policies as package publishing.

A failed documentation publication MUST fail the corresponding split publication job. The split publication workflow MUST NOT be considered successful unless all selected targets have been published successfully.

#### Main synchronization and release-tag propagation (MUST)

Main synchronization and release-tag propagation are distinct publication operations.

- Every monorepo `main` publication run after activation MUST synchronize the projected documentation to `coretsia/docs` `main`, including documentation-only changes and unchanged documentation projections.
- Main synchronization MUST NOT create a production release tag.
- Every eligible monorepo release-tag publication run after activation MUST propagate the same release tag `vMAJOR.MINOR.PATCH` to `coretsia/docs`.
- The documentation release tag MUST reference the projected documentation state of the exact monorepo release source commit.
- A release with unchanged documentation MUST still receive its corresponding documentation release tag, even when the tag references a previously published documentation split commit.
- Published release tags MUST remain immutable and MUST NOT be rewritten or deleted.

Documentation inherits the monorepo release version and stability. Independent documentation versions, documentation-only production releases, and an independent documentation release lifecycle MUST NOT be introduced.

Release eligibility, version selection, and operational release procedures are defined in the [Releasing guide](../guides/releasing.md).

SSoT and ADR metadata and registration contracts are defined respectively in the [SSoT Index](../ssot/INDEX.md) and [ADR Index](../adr/INDEX.md).

---

## 13) Required references (MUST)

- `docs/ssot/application-dependency-sync.md` defines consumer installation intent, Composer ownership, execution, verification, and recovery.
- `docs/architecture/STRUCTURE.md` MUST refer to this document as the packaging law.
- `README.md` MUST include a link to this document in the documentation/navigation section.
