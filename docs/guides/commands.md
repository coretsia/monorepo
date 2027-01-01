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

# Commands (SSoT)

> Scope: Canonical command catalog. \
> Normative: MUST / MUST NOT / SHOULD / MAY

This document fixes the canonical commands/entrypoints that actually exist in the repository, and the rules for documenting them.

---

## Global rules (applies to all commands)

- Repository commands in this document MUST be executed from the repo root unless their entry explicitly states another execution root.
- Consumer-project commands MUST be executed from the installed consumer application root identified by their entry; they MUST NOT be treated as repository-root commands.
- Adding/changing/removing a command MUST be accompanied by an update to this file.
- Canonical entrypoints policy: in this SSoT, canonical entrypoints are:
  - repo-root `composer <script>` (scripts from the root `composer.json`) — preferred canonical entrypoints for repository-owned tooling;
  - `php <repo-relative-path>` — DIRECT canonical entrypoints for repository-owned tooling only when no repo-root Composer wrapper exists;
  - project-owned consumer launchers and Composer scripts declared by the shipped Skeleton `composer.json` — canonical only from an installed consumer application root, not repository-root Composer scripts or CI rails.
- If a repository-owned command is documented as DIRECT (`php ...`), it SHOULD receive a repo-root `composer <script>` wrapper by the next cutline/milestone. This expectation MUST NOT be applied to project-owned consumer commands such as `php coretsia plan`, `php coretsia review`, `php coretsia apply`, `composer serve`, or `composer smoke:http`.
- For every command, the following MUST be stated clearly:
  - canonical path/entrypoint,
  - outputs (what exactly is created/updated),
  - determinism policy (deterministic vs nondeterministic modes),
  - usage examples.
- If a command has a mode/flag that makes output nondeterministic, that mode MUST be marked as NONDETERMINISTIC and MUST NOT be used in CI rails / rerun-no-diff workflows.
- Documentation/examples MUST avoid “non-existent” entrypoints for the current context (for example, do not reference non-existent `./dev/**` entrypoints).
- If a command has an alias (for example, `composer ...` as a proxy to `coretsia ...`), the document MUST explicitly state:
  - which entrypoint is canonical, and which one is alias/compat, and MUST guarantee behavior equivalence (semantics/outputs) in deterministic mode.
- When an entrypoint is migrated (the canonical one changes), the previous canonical entrypoint SHOULD remain as a compat alias for at least one development phase (or until the next cutline), and MUST be marked as `DEPRECATED` with a “remove-after” milestone.

### Consumer CLI composition and command availability

Normal CLI execution uses the canonical Console source-operations host. Console is a first-class application target and a mandatory member of effective project composition independently of explicitly configured `activeTargets`.

After successful configured DependencySync apply, the normal CLI is available without requiring explicit Console membership in `activeTargets`. A fresh Console-only Micro composition requires no HTTP, Routing, or Worker runtime modules.

The project-owned `plan`, `review`, and `apply` launcher operations remain independent of normal CLI installation and do not participate in the tag-backed command catalog. Ultra-early `doctor` remains the minimal diagnostic exception when its executable is available.

The canonical available command catalog is composed from:

- native providers of the enabled Console runtime modules;
- admitted package-owned Console contribution providers;
- application-owned providers declared for Console in `apps/providers.php`.

Package-owned `enabled` contributions require successfully resolved owner-module participation in an effective project target and applicable Console exclusion admission.

Package-owned `installed-project` contributions remain available independently of runtime-module participation and Console runtime-module exclusions while the owning package remains physically installed with valid module metadata.

Neither contribution variant activates the owning runtime module in Console or imports another target's runtime configuration.

Command registration uses the canonical `cli.command` tag and its exact seven-key metadata contract, governed by `docs/ssot/tags.md`. Trusted provider origin and effective applicability are supplied through the canonical Console composition context, not application configuration or command-supplied origin metadata.

Commands declare one of the following execution scopes:

| Scope     | Effective target applicability     | Execution semantics                                                                             |
|-----------|------------------------------------|-------------------------------------------------------------------------------------------------|
| `project` | `[]`                               | General project operation without an execution-target selector.                                 |
| `console` | `['console']`                      | Console-local operation without an execution-target selector.                                   |
| `target`  | Non-empty list of eligible targets | Operation against a fixed target or a target explicitly supplied through its declared selector. |

Project scope defines execution semantics; it does not independently grant installed-project contribution availability.

A fixed-target command has exactly one statically declared execution target and a null selector. An explicitly selected target command retains its required selector even when only one effective target is available.

The available command families follow these rules:

| Command family                                                                                      | Scope          | Applicability / selector                                                                               |
|-----------------------------------------------------------------------------------------------------|----------------|--------------------------------------------------------------------------------------------------------|
| `doctor`, `help`, `list`, `workflow:list`, `workflow:run`                                           | `project`      | Empty targets; no execution-target selector.                                                           |
| `config:validate`, `config:debug`, `config:compile`, `config:hash`, `cache:verify`, `debug:modules` | `target`       | Effective project membership; explicit `--target`.                                                     |
| `routes:validate`, `routes:compile`                                                                 | `target`       | Eligible Web/API targets enabling `platform.routing`; explicit `--app`.                                |
| `maintenance:enable`, `maintenance:disable`, `maintenance:status`                                   | `project`      | Empty targets; installed-project HTTP contribution.                                                    |
| `worker:start`                                                                                      | `target`       | Fixed Worker target enabling `platform.worker`; no target selector.                                    |
| `worker:stop`, `worker:status`, `worker:health`                                                     | `project`      | Empty targets; installed-project Worker lifecycle contribution.                                        |
| Application-owned business commands                                                                 | Declared scope | Effective applicability derived from their canonical static scope and trusted application composition. |

Application-owned commands use the same declarative provider and command-tag contract. To register Console-local business commands, an application can add its own provider to the array returned by `apps/providers.php`, for example:

```php
AppTarget::Console->value => [
    ConsoleServiceProvider::class,
],
```

Here `ConsoleServiceProvider` represents an actual consumer-owned provider imported by the application, not a bundled Skeleton class. Its Console-local command metadata uses:

```php
'scope' => [
    'kind' => 'console',
    'targets' => [
        ['app' => 'console'],
    ],
    'selector' => null,
],
```

The provider must define the command service and register its canonical `cli.command` tag. The command becomes available through normal `list`, `help`, and command dispatch without a separate registry or generated command artifact.

Application provider declarations do not select runtime modules or Composer dependencies.

`list` and `help` describe actual catalog availability, not successful destination configuration validation, artifact freshness, or runtime readiness.

The protected Kernel Ops commands remain applicable to targets in effective project membership even when a non-Console target's module resolution fails. This preserves the ability to execute the relevant Kernel-owned diagnostic operation and obtain its actual failure result.

CLI input validation checks effective target applicability before ordinary command service resolution and execution. Target-host admission independently validates authoritative destination membership and required owner-module participation through the canonical Kernel boundary where applicable.

Module enablement in multiple application targets does not imply multiple executable destinations. A command's static scope and selector determine which of those targets can actually be selected.

#### Worker command availability under canonical presets

- Worker-only Micro and Express compositions require explicit `platform.worker` inclusion for Worker startup.
- Worker-only Hybrid and Enterprise compositions select `platform.worker` through their Worker-local default roots without default HTTP or Routing runtime modules.
- Selecting Hybrid or Enterprise solely for Web or API does not install or enable `platform.worker` by default. A fresh installation without an independently installed Worker package therefore has no Worker command contributions.
- Explicitly enabling `platform.worker` only in Web, API, or Console does not authorize `worker:start`. Worker startup requires an eligible Worker target whose actual ModulePlan enables `platform.worker`.
- Independent physical installation of the Worker package permits its project-scoped lifecycle command contributions even without Worker runtime-module enablement.
- An existing installation retaining the Worker package can expose lifecycle commands independently of the selected preset and current Worker membership. This does not imply that a fresh installation with the same preset would select the Worker package.
- Worker lifecycle commands address the existing single application-root-local supervisor rather than a target selected from current configuration.

Stop an active Worker pool before physically removing its owning package through Composer or configured DependencySync apply. Installed-project command contributions do not retain otherwise removable packages.

See `docs/ssot/modes.md`, `docs/ssot/modules-and-manifests.md`, `docs/ssot/tags.md`, and `docs/adr/ADR-0034-cli-tag-first-command-catalog.md` for the canonical composition and command-dispatch contracts.

### Tooling output policy

- This policy applies to tool-owned output, not to Composer's own script prelude lines such as `> @php ...`.
- Gates MUST emit no output on success.
- Gates MUST emit a stable error code on line 1 on failure.
- Check commands SHOULD emit no output on success, especially when used in aggregate CI rails.
- Check commands MUST emit deterministic failure output when drift or policy violations are detected.
- Generate/sync commands MAY emit a short deterministic success summary, such as `OK` and repo-relative changed paths.
- External tools MAY keep their native output.
- Default test runners SHOULD avoid discovery banners unless explicitly requested by a verbose/list flag.

---

## Entry format (how to extend this file)

Each new command is added as a separate section under `## Commands` (the format currently used is `### <title>`), in the following form:

- Id: stable id (snake / kebab, without spaces)
- Entrypoint: canonical entrypoint and execution root (`repo root` or explicitly named `consumer project root`)
- Category: classification (informational)
- Outputs: list of files/directories that are created/updated
- Determinism: mode table (deterministic / nondeterministic)
- Notes: semantics / invariants / CI policy / “under the hood” (MUST NOT duplicate lists of canonical entrypoints)
- Usage: usage examples (list). If a command has several canonical variants, all of them are listed here.

---

## Commands

### Monorepo workspace setup

Id: `project.setup` \
Entrypoint: `composer setup` \
Category: workspace bootstrap \
Outputs:
- (local) Git config: enables hooks via `core.hooksPath=.githooks`
- Potential update to root `composer.json` managed repositories block
- Potential update to root `composer.json` internal `coretsia/*` `require-dev` constraints
- Potential updates to publishable package `composer.json` internal `coretsia/*` constraints under `packages/**`
- `vendor/**` *(untracked)*
- (optional, only if repositories drift is detected) `var/backups/workspace/**` *(gitignored)*
- (optional, only if release-line Composer metadata drift is detected) `var/backups/release-line/**` *(gitignored)*

Determinism:

| Mode / flags | Determinism   | Notes                                                                                                                         |
|--------------|---------------|-------------------------------------------------------------------------------------------------------------------------------|
| default      | deterministic | Deterministic w.r.t. tracked files after successful apply; installs from `composer.lock`. Network I/O is expected (Composer). |

Notes:
- `composer setup` is an aggregate entrypoint and executes (in order):
  1) `composer hooks:install`
  2) `composer sync:repos`
  3) `composer release-line:workspace:sync`
  4) `composer release-line:public-constraints:sync`
  5) `composer --no-interaction install --prefer-dist`
  6) `composer --no-interaction validate --strict`
- `composer sync:repos` MAY create backups under `var/backups/workspace/**` only if repository drift is detected and files are changed.
- `composer release-line:workspace:sync` updates root `composer.json` internal `coretsia/*` `require-dev` constraints to release-line `devVersion`.
- `composer release-line:public-constraints:sync` updates existing package `composer.json` internal `coretsia/*` dependencies to release-line `publicConstraint`.
- Release-line apply steps run before installs so local workspace dependency resolution sees the canonical release-line constraints before Composer install/update work starts.

Usage (repo root):
- `composer setup`

---

### CI rails (project-wide)

Id: `project.ci` \
Entrypoint: `composer ci` \
Category: CI / verification \
Outputs:
- No tracked outputs on success (MUST be rerun-no-diff w.r.t. tracked files)
- Installs root workspace dependencies into `vendor/**` (untracked) and runs validation + gates + DTO rail + arch + quality + default tests + slow tests
- Fails if `composer.lock` changes after install

Determinism:

| Mode / flags | Determinism   | Notes                                                                                                             |
|--------------|---------------|-------------------------------------------------------------------------------------------------------------------|
| default      | deterministic | Deterministic w.r.t. tracked files; includes managed repository drift, release-line drift, and lock drift guards. |

Notes:
- `composer ci` is an aggregate rails command and executes (in order):
  1) `composer sync:check`
  2) `composer release-line:workspace:check`
  3) `composer release-line:public-constraints:check`
  4) `composer --no-interaction install --prefer-dist`
  5) `composer --no-interaction validate --strict`
  6) `composer gates`
  7) `composer dto:gate`
  8) `composer arch`
  9) `composer quality`
  10) `composer test`
  11) `composer test:slow`
  12) `composer lock:check`
- Release-line drift checks run before installs:
  - `composer release-line:workspace:check`
  - `composer release-line:public-constraints:check`
- `composer gates` is the canonical baseline/tooling gates aggregate rail and includes `composer package-publish-safety:gate`.
- `composer dto:gate` is the canonical aggregate DTO policy rail and MUST run after baseline gates and before arch/quality/tests.
- `composer arch` is the canonical aggregate architecture rail and MUST remain rerun-no-diff.
- `composer quality` is a third-party quality aggregate rail and MAY emit native ECS/PHPStan diagnostics.
- `composer test` runs the default package test suite and excludes tests in the PHPUnit `slow` group.
- `composer test:slow` runs only tests in the PHPUnit `slow` group.
- `composer ci` runs both test rails, so the local aggregate still verifies the complete default + slow test set.
- `composer test` MUST support args-forwarding via `--` (see `project.test`).
- Dedicated GitHub workflows may run CI rails independently or in parallel; in particular, default and slow test suites may execute as separate jobs while remaining part of the local `composer ci` aggregate.

Usage (repo root):
- `composer ci`

---

### Package index (arch) check

Id: `tool.arch_package_index_check` \
Entrypoint: `composer arch:package-index:check` \
Category: architecture / guard \
Outputs:
- none on success
- exits non-zero if package index drift is detected
- exits non-zero on unexpected failure

Determinism:

| Mode / flags | Determinism   | Notes                                                   |
|--------------|---------------|---------------------------------------------------------|
| default      | deterministic | Pure check; MUST be rerun-no-diff w.r.t. tracked files. |

Notes:
- Checks drift vs the generated artifact: `tools/testing/package-index.php`.
- Scope: the generated index contains layered packages only; special distributions `packages/framework` and `packages/applications/skeleton` are intentionally excluded.
- Implementation detail: `@php tools/build/package_index.php --check`.
- Success output policy:
  - emits no output when `tools/testing/package-index.php` is already up to date.
- Failure output policy:
  - drift: line 1 is stable code `CORETSIA_PACKAGE_INDEX_OUT_OF_DATE`
  - unexpected failure: line 1 starts with stable code `CORETSIA_PACKAGE_INDEX_FAILED`

Usage (repo root):
- `composer arch:package-index:check`

---

### Package index (arch) generate

Id: `tool.arch_package_index_generate` \
Entrypoint: `composer arch:package-index:generate` \
Category: architecture / generator \
Outputs:
- Updates generated package index artifact: `tools/testing/package-index.php`

Determinism:

| Mode / flags | Determinism   | Notes                                                               |
|--------------|---------------|---------------------------------------------------------------------|
| default      | deterministic | Deterministic generator; MUST be rerun-no-diff for same repo state. |

Notes:
- Scope: the generated index contains layered packages only; special distributions `packages/framework` and `packages/applications/skeleton` are intentionally excluded.
- Tool supports overriding output path via `--out`, but canonical workflow uses the default artifact path above.
- Implementation detail: `@php tools/build/package_index.php --apply`.
- Failure output policy:
  - unexpected failure: line 1 starts with stable code `CORETSIA_PACKAGE_INDEX_FAILED`

Usage (repo root):
- `composer arch:package-index:generate`

---

### Installation catalog (arch) check

Id: `tool.arch_installation_catalog_check` \
Entrypoint: `composer arch:installation-catalog:check` \
Category: architecture / guard \
Outputs:
- none on success
- exits non-zero if installation catalog drift is detected
- exits non-zero on invalid catalog source metadata or unexpected failure

Determinism:

| Mode / flags | Determinism   | Notes                                                   |
|--------------|---------------|---------------------------------------------------------|
| default      | deterministic | Pure check; MUST be rerun-no-diff w.r.t. tracked files. |

Notes:
- Checks drift vs the generated consumer installation catalog: `packages/core/kernel/resources/packaging/installation-catalog.php`.
- Scope: the catalog is generated from layered packages whose `composer.json > extra.coretsia.kind` is `runtime` and that declare a canonical `extra.coretsia.moduleId`.
- The generated catalog contains the release line, public Composer constraint, canonical module-to-Composer-package mapping, and module-level `requires` / `conflicts` edges used by consumer dependency planning.
- Special distributions are not catalog module candidates because generation uses the layered-package catalog.
- Implementation detail: `@php tools/build/installation_catalog.php --check`.
- Success output policy:
  - emits no output when `packages/core/kernel/resources/packaging/installation-catalog.php` is already up to date.
- Failure output policy:
  - drift: line 1 is stable code `installation-catalog-out-of-date`
  - invalid source metadata or unexpected failure: line 1 is stable code `installation-catalog-invalid`

Usage (repo root):
- `composer arch:installation-catalog:check`

---

### Installation catalog (arch) generate

Id: `tool.arch_installation_catalog_generate` \
Entrypoint: `composer arch:installation-catalog:generate` \
Category: architecture / generator \
Outputs:
- Updates generated consumer installation catalog: `packages/core/kernel/resources/packaging/installation-catalog.php`

Determinism:

| Mode / flags | Determinism   | Notes                                                               |
|--------------|---------------|---------------------------------------------------------------------|
| default      | deterministic | Deterministic generator; MUST be rerun-no-diff for same repo state. |

Notes:
- Generates the consumer installation catalog from canonical layered-package Composer metadata and the repository release-line policy.
- Runtime module candidates require `extra.coretsia.kind = runtime` and a canonical `extra.coretsia.moduleId`.
- Composer package identity is taken from the package manifest; module dependency/conflict edges are taken from `extra.coretsia.requires` / `extra.coretsia.conflicts`.
- The generated artifact is package-owned consumer input under `packages/core/kernel/resources/packaging/`; it is distinct from the tooling-only `tools/testing/package-index.php`.
- Implementation detail: `@php tools/build/installation_catalog.php --apply`.
- Success output policy:
  - emits `OK` after successful generation, including when the generated artifact is already current.
- Failure output policy:
  - invalid source metadata or unexpected failure: line 1 is stable code `installation-catalog-invalid`

Usage (repo root):
- `composer arch:installation-catalog:generate`

---

### Architecture aggregate rail

Id: `tool.arch` \
Entrypoint: `composer arch` \
Category: architecture / CI rail \
Outputs:
- none on success
- MUST NOT update tracked generated files
- MUST NOT materialize graph artifacts; graph generation is owned by `composer arch:deptrac:generate`

Determinism:

| Mode / flags    | Determinism   | Notes                                                                     |
|-----------------|---------------|---------------------------------------------------------------------------|
| `composer arch` | deterministic | Aggregate check/analyze rail; MUST be rerun-no-diff w.r.t. tracked files. |

Notes:
- Purpose: executes the canonical architecture verification rail.
- Execution order is cemented:
  1) `composer arch:package-index:check`
  2) `composer arch:installation-catalog:check`
  3) `composer arch:deptrac:check`
  4) `composer arch:deptrac:analyze`
- Through `composer arch:deptrac:check`, this aggregate also validates that internal production Composer `require` edges between layered packages are allowed by the direct `depends_on` cells of `docs/architecture/DEPENDENCIES.md`.
- This command is a check/analyze aggregate. It does not run `composer arch:package-index:generate`, `composer arch:installation-catalog:generate`, or `composer arch:deptrac:generate`.
- CI may run `composer arch:deptrac:generate` separately to materialize Deptrac graph artifacts for upload, but that is not part of the `composer arch` aggregate.
- Implementation detail: aggregate `arch` script in `composer.json`.

Usage (repo root):
- `composer arch`

---

### Test suite (project-wide)

Id: `project.test` \
Entrypoint: `composer test` \
Category: testing \
Outputs:
- No tracked outputs on success
- `var/phpunit/phpunit.discovered.xml` *(gitignored; generated runtime artifact)*

Determinism:

| Mode / flags           | Determinism   | Notes                                                                        |
|------------------------|---------------|------------------------------------------------------------------------------|
| default                | deterministic | Runs the canonical tools suite plus all discovered package test suites once. |
| `--list-packages`      | deterministic | Prints discovered package test directories before PHPUnit.                   |
| `--file=<path>`        | deterministic | Runs one validated repo-relative test file.                                  |
| `--package=<selector>` | deterministic | Runs one package, package family, or unique package basename.                |
| `--repeat=<N>`         | deterministic | Repeats the resolved PHPUnit target `N` times in fresh processes.            |

Notes:
- `composer test` is the canonical repo-root entrypoint for `tools/tests/**` and discovered package tests under `packages/**`.
- Execution order is cemented:
  1) `composer package:phpunit:gate`
  2) package-discovery PHPUnit runner
- Runner semantics:
  - default mode runs `tools/tests/**` plus all discovered package test suites once and emits no package discovery banners
  - `--list-packages` prints discovered package test directories as `package: <repo-relative-tests-dir>`
  - `--file=<path>` accepts one test file under `tools/tests/**` or the `tests/**` tree of any discovered package product; paths are repo-relative and validated fail-closed
  - `--package=<selector>` accepts an exact package path selector (`core/kernel`), exact Composer package name (`coretsia/core-kernel`), unique package basename (`kernel`), or package family (`core`); missing or ambiguous selectors fail closed
  - `--file` and `--package` are mutually exclusive
  - `--repeat=<N>` accepts `1..1000`, may be combined with `--file` or `--package`, and runs every iteration in a fresh PHPUnit process
  - repeat mode runs all requested iterations, returns non-zero if any iteration fails, and emits a deterministic final summary
  - PHPUnit-native arguments such as `--filter`, `--group`, and `--testsuite` continue to be forwarded to PHPUnit
  - generates `var/phpunit/phpunit.discovered.xml` once per runner invocation
- Policy:
  - package-local `phpunit.xml` / `phpunit.dist.xml` are forbidden for every discovered product under `packages/**`, including special distributions
  - canonical source of truth for `tools/tests/**` and discovered package PHPUnit configuration is `tools/testing/phpunit.xml`
  - generated artifact `var/phpunit/phpunit.discovered.xml` is runtime-only and MUST NOT be hand-edited
  - package/file targeting does not introduce package-local or target-specific PHPUnit config files
- `--strict` is consumed by the package-discovery PHPUnit runner, but MUST NOT be interpreted as a requirement for package-local PHPUnit config files.

Usage (repo root):
- `composer test`
- `composer test -- --list-packages`
- `composer test -- --file=packages/platform/worker/tests/Integration/WorkerSupervisorGuardianFenceRaceTest.php`
- `composer test -- --package=worker`
- `composer test -- --package=core/kernel`
- `composer test -- --package=coretsia/core-kernel`
- `composer test -- --package=core`
- `composer test -- --repeat=20`
- `composer test -- --repeat=20 --package=kernel`
- `composer test -- --repeat=50 --file=packages/platform/worker/tests/Integration/WorkerSupervisorGuardianFenceRaceTest.php`
- `composer test -- --filter <pattern>`
- `composer test -- --group contract`
- `composer test -- --testsuite all`

---

### Managed composer repositories (apply)

Id: `tool.sync_repos_apply` \
Entrypoint: `composer sync:repos` \
Category: build tooling / workspace policy \
Outputs:
- Potential update to root `composer.json` *(managed repositories block only; canonicalized)*
- (optional) `var/backups/workspace/**` *(gitignored; duplicate backup names use numeric suffixes)*

Determinism:

| Mode / flags | Determinism   | Notes                                                       |
|--------------|---------------|-------------------------------------------------------------|
| default      | deterministic | Deterministic w.r.t. tracked files; backups are gitignored. |

Notes:
- Canonical manager implementation: `php tools/build/sync_composer_repositories.php`.
- Root workspace owns one managed `type = "path"` repository entry per product discovered by `WorkspacePackageCatalog`.
- The managed set includes the special distributions `packages/framework` and `packages/applications/skeleton` plus every discovered layered package.
- Each managed entry uses the product's exact repo-relative package path as `url`.
- Each managed entry uses `options.symlink = true`, `options.reference = "config"`, and `coretsia_managed = true`.
- Each managed entry contains exactly one `options.versions` mapping from the product's `composer.json.name` to release-line `devVersion`.
- Managed entries form one canonical contiguous block before unmanaged/user repository entries and are ordered by catalog product path.
- Package identity is read from each package `composer.json.name`; it is not derived from filesystem depth or layer name.
- Release-line data source: `tools/release/release-line.json`.
- Implementation detail: `@php tools/build/sync_composer_repositories.php`.
- Failure output policy:
  - unexpected failure: line 1 starts with stable code `CORETSIA_WORKSPACE_SYNC_FAILED`

Usage (repo root):
- `composer sync:repos`

---

### Managed composer repositories (check)

Id: `tool.sync_repos_check` \
Entrypoint: `composer sync:check` \
Category: build tooling / guard \
Outputs:
- none on success
- exits non-zero on invalid managed block, repository drift, or unexpected failure

Determinism:

| Mode / flags | Determinism   | Notes                                   |
|--------------|---------------|-----------------------------------------|
| default      | deterministic | MUST be used in CI and pre-commit hook. |

Notes:
- Canonical manager implementation: `php tools/build/sync_composer_repositories.php`.
- Recomputes the complete canonical managed repository block from `WorkspacePackageCatalog` and release-line `devVersion`, then compares it with root `composer.json`.
- Each managed entry must have the canonical product path, `type = "path"`, `options.symlink = true`, `options.reference = "config"`, one canonical `options.versions` mapping, and `coretsia_managed = true`.
- The managed entries must form one canonical contiguous block; missing, extra, reordered, or otherwise drifted managed entries fail the check.
- Release-line data source: `tools/release/release-line.json`.
- Implementation detail: `@php tools/build/sync_composer_repositories.php --check`.
- Success output policy:
  - emits no output when repositories are already in canonical state.
- Failure output policy:
  - invalid managed block: line 1 is stable code `CORETSIA_WORKSPACE_MANAGED_BLOCK_INVALID`
  - managed repository drift: line 1 is stable code `CORETSIA_WORKSPACE_MANAGED_REPOS_OUT_OF_SYNC`
  - unexpected failure: line 1 starts with stable code `CORETSIA_WORKSPACE_SYNC_FAILED`

Usage (repo root):
- `composer sync:check`

---

### Release-line workspace constraints sync

Id: `tool.release_line_workspace_sync` \
Entrypoint: `composer release-line:workspace:sync` \
Category: build tooling / release-line workspace policy \
Outputs:
- Potential update to root `composer.json` `require-dev`
- (optional, only if drift is applied) `var/backups/release-line/**` *(gitignored)*

Determinism:

| Mode / flags | Determinism   | Notes                                                                           |
|--------------|---------------|---------------------------------------------------------------------------------|
| default      | deterministic | Mutating apply mode; MUST be rerun-no-diff for the same repo state after apply. |

Notes:
- Purpose: synchronizes root workspace internal `coretsia/*` dev constraints from `tools/release/release-line.json`.
- `tools/release/release-line.json` is the tooling SSoT for:
  - `currentMinor`
  - `devVersion`
  - `publicConstraint`
- `schemaVersion` in `release-line.json` is the file schema version, not the package release version.
- The command validates release-line consistency:
  - `devVersion` MUST equal `<currentMinor>.x-dev`
  - `publicConstraint` MUST equal `^<currentMinor>.0`
- The command discovers publishable Composer manifests under `packages/**`.
- Package identity is read from `composer.json.name`; filesystem location is not the package-name source of truth.
- The command rewrites managed internal `coretsia/*` requirements in root `composer.json` `require-dev` to release-line `devVersion`.
- Requirement ordering policy:
  - `ext-*` requirements remain before internal package requirements
  - internal `coretsia/*` requirements are sorted by `strcmp`
  - external dev tooling requirements remain after internal package requirements
- Implementation detail: `@php tools/release/sync_workspace_release_line.php`.
- Failure output policy:
  - unexpected failure: line 1 starts with stable code `CORETSIA_RELEASE_LINE_WORKSPACE_SYNC_FAILED`.

Usage (repo root):
- `composer release-line:workspace:sync`

---

### Release-line workspace constraints check

Id: `tool.release_line_workspace_check` \
Entrypoint: `composer release-line:workspace:check` \
Category: build tooling / guard \
Outputs:
- none on success; read-only check
- exits non-zero if root `composer.json` internal `coretsia/*` `require-dev` constraints drift from release-line `devVersion`
- exits non-zero on unexpected failure

Determinism:

| Mode / flags | Determinism   | Notes                                                      |
|--------------|---------------|------------------------------------------------------------|
| default      | deterministic | Read-only drift check; MUST be used in CI before installs. |

Notes:
- Read-only counterpart of `composer release-line:workspace:sync`.
- The command validates the same release-line and package discovery invariants as apply mode.
- The command MUST NOT create backups and MUST NOT rewrite composer files.
- CI policy:
  - `composer ci` runs this command after `composer sync:check` and before `composer install`.
- Success output policy:
  - emits no output when workspace constraints are already aligned with release-line `devVersion`.
- Failure output policy:
  - drift: line 1 is stable code `CORETSIA_RELEASE_LINE_WORKSPACE_OUT_OF_SYNC`
  - unexpected failure: line 1 starts with stable code `CORETSIA_RELEASE_LINE_WORKSPACE_SYNC_FAILED`
  - diagnostics use repo-relative paths and are sorted deterministically.

Usage (repo root):
- `composer release-line:workspace:check`

---

### Release-line package public constraints sync

Id: `tool.release_line_public_constraints_sync` \
Entrypoint: `composer release-line:public-constraints:sync` \
Category: build tooling / release-line package policy \
Outputs:
- Potential updates to publishable package `composer.json` files under `packages/**`
- (optional, only if drift is applied) `var/backups/release-line/**` *(gitignored)*

Determinism:

| Mode / flags | Determinism   | Notes                                                                           |
|--------------|---------------|---------------------------------------------------------------------------------|
| default      | deterministic | Mutating apply mode; MUST be rerun-no-diff for the same repo state after apply. |

Notes:
- Purpose: synchronizes existing package `composer.json` internal `coretsia/*` dependency constraints from `tools/release/release-line.json`.
- The command scans all discovered publishable package manifests under `packages/**`, not only split-publish allowlisted packages.
- The command scans only these dependency sections:
  - `require`
  - `require-dev`
- The command rewrites only existing internal `coretsia/*` dependency constraints to release-line `publicConstraint`.
- The command MUST NOT add missing dependencies.
- The command MUST NOT rewrite:
  - external package constraints
  - `php`
  - `ext-*`
  - `suggest`
  - `provide`
  - `replace`
  - `conflict`
- The command MUST NOT add a package-local `version` field.
- Implementation detail: `@php tools/release/sync_package_public_constraints.php`.
- Failure output policy:
  - unexpected failure: line 1 starts with stable code `CORETSIA_RELEASE_LINE_PUBLIC_CONSTRAINTS_SYNC_FAILED`.

Usage (repo root):
- `composer release-line:public-constraints:sync`

---

### Release-line package public constraints check

Id: `tool.release_line_public_constraints_check` \
Entrypoint: `composer release-line:public-constraints:check` \
Category: build tooling / guard \
Outputs:
- none on success; read-only check
- exits non-zero if any package `composer.json` internal `coretsia/*` dependency constraint drifts from release-line `publicConstraint`
- exits non-zero on unexpected failure

Determinism:

| Mode / flags | Determinism   | Notes                                                      |
|--------------|---------------|------------------------------------------------------------|
| default      | deterministic | Read-only drift check; MUST be used in CI before installs. |

Notes:
- Read-only counterpart of `composer release-line:public-constraints:sync`.
- The command validates the same release-line, package discovery, and package-name invariants as apply mode.
- The command MUST NOT create backups and MUST NOT rewrite composer files.
- CI policy:
  - `composer ci` runs this command after `composer release-line:workspace:check` and before `composer install`.
- Success output policy:
  - emits no output when package public constraints are already aligned with release-line `publicConstraint`.
- Failure output policy:
  - drift: line 1 is stable code `CORETSIA_RELEASE_LINE_PUBLIC_CONSTRAINTS_OUT_OF_SYNC`
  - unexpected failure: line 1 starts with stable code `CORETSIA_RELEASE_LINE_PUBLIC_CONSTRAINTS_SYNC_FAILED`
  - diagnostics use repo-relative paths and are sorted deterministically.

Usage (repo root):
- `composer release-line:public-constraints:check`

---

### Lock drift guard

Id: `tool.lock_check` \
Entrypoint: `composer lock:check` \
Category: CI guard \
Outputs:
- none (exits non-zero if `composer.lock` changed)

Determinism:

| Mode / flags | Determinism   | Notes                                                              |
|--------------|---------------|--------------------------------------------------------------------|
| default      | deterministic | Validates that tracked `composer.lock` is unchanged after install. |

Notes:
- Tracked workspace lockfile:
  - `composer.lock`

Usage (repo root):
- `composer lock:check`

---

### New package generator

Id: `tool.new_package` \
Entrypoint: `composer package:new` \
Category: build tooling / scaffolding \
Outputs:
- `packages/<layer>/<slug>/**` (scaffolded package tree; exact contents defined by the generator and packaging law)
- (local, gitignored) `var/tmp/` may be created as the staging parent; per-package `var/tmp/new-package-*` staging trees are cleaned before exit

Determinism:

| Mode / flags | Determinism   | Notes                                                                           |
|--------------|---------------|---------------------------------------------------------------------------------|
| default      | deterministic | Deterministic w.r.t. tracked files for the same inputs (`layer`,`slug`,`kind`). |

Notes:
- Required args: `--layer=<core|platform|integrations|enterprise|devtools|presets>`, `--slug=<kebab-case>`, `--kind=<library|runtime>`.
- This command is an orchestration entrypoint only.
- Package scaffold completion policy is owned by `composer package-scaffold:sync`.
- After creating the baseline package shell, the generator invokes package scaffold sync for the newly created package path.
- It MUST NOT duplicate canonical scaffold completion policy internally.
- The command does not synchronize root workspace repositories, root `require-dev`, package index, or Deptrac artifacts; those remain owned by their dedicated sync/generate commands.
- Success output is deterministic: `OK` followed by the created repo-relative package path.
- Implementation detail: `@php tools/build/new-package.php`.
- Failure output policy:
  - unexpected failure: line 1 starts with stable code `CORETSIA_NEW_PACKAGE_FAILED`
- Optional: supports `--repo-root` (implementation detail for tooling / fixtures).

Usage (repo root):
- `composer package:new -- --layer=core --slug=example --kind=library`
- `composer package:new -- --layer=platform --slug=cli --kind=runtime`

---

### Package scaffold sync

Id: `tool.package_scaffold_sync` \
Entrypoint: `composer package-scaffold:sync` \
Category: build tooling / scaffolding \
Outputs:
- Creates or updates package scaffold artifacts under discovered layered-package and special-distribution paths, or under the package path passed as an argument.
- Exact-canonical sync is allowed only for:
  - `LICENSE`
  - `NOTICE`
  - `SECURITY.md`
- Create-if-missing only, without overwriting existing user-owned content:
  - `README.md`
  - `tests/Contract/CrossCuttingNoopDoesNotThrowTest.php`
  - runtime-only scaffold files/directories

Determinism:

| Mode / flags                               | Determinism   | Notes                                                                                                  |
|--------------------------------------------|---------------|--------------------------------------------------------------------------------------------------------|
| `composer package-scaffold:sync`           | deterministic | Mutating; scans layered packages and special distributions, creating/fixing applicable scaffold files. |
| `composer package-scaffold:sync -- <path>` | deterministic | Mutating; narrows the discovered package scope to `<path>` or one discovered package.                  |

Notes:
- This is the single source of truth for package scaffold completion.
- Default scope includes layered packages and special distributions discovered by `WorkspacePackageCatalog::all()`.
- Special distributions `packages/framework` and `packages/applications/skeleton` synchronize only canonical `LICENSE`, `NOTICE`, and `SECURITY.md`; layered-package baseline scaffolding does not apply to them.
- The command is deterministic but mutating.
- Apply mode MUST be rerun-no-diff for the same repo state after the first successful run.
- It MUST NOT rewrite existing user-owned README/config/code/test content once present.
- Canonical package file policy:
  - `LICENSE` is synchronized exactly from repo-root `LICENSE`.
  - `NOTICE` is synchronized exactly from repo-root `NOTICE`.
  - `SECURITY.md` is synchronized exactly from repo-root `SECURITY.md`.
- Runtime-only scaffold is created only for layered packages with `composer.json > extra.coretsia.kind = runtime`; special distributions do not receive runtime-only scaffolding.
- Implementation detail: `@php tools/build/sync_package_scaffold.php`.
- Failure output policy:
  - unexpected failure: line 1 starts with stable code `CORETSIA_PACKAGE_SCAFFOLD_SYNC_FAILED`.

Usage (repo root):
- `composer package-scaffold:sync`
- `composer package-scaffold:sync -- packages/core/example`
- `composer package-scaffold:sync -- packages/framework`
- `composer package-scaffold:sync -- packages/applications/skeleton`

---

### Package scaffold check

Id: `tool.package_scaffold_check` \
Entrypoint: `composer package-scaffold:check` \
Category: build tooling / guard \
Outputs:
- none; read-only check
- exits non-zero if scaffold drift is detected

Determinism:

| Mode / flags                                | Determinism   | Notes                                                                                      |
|---------------------------------------------|---------------|--------------------------------------------------------------------------------------------|
| `composer package-scaffold:check`           | deterministic | Read-only; checks applicable scaffold files in layered packages and special distributions. |
| `composer package-scaffold:check -- <path>` | deterministic | Read-only; narrows the discovered package scope to `<path>` or one discovered package.     |

Notes:
- This is the read-only verification mode for package scaffold sync.
- It MUST NOT create, modify, or delete files.
- It fails on missing or drifted canonical `LICENSE`, `NOTICE`, and `SECURITY.md` files in layered packages and special distributions.
- It fails on missing create-if-missing scaffold artifacts in layered packages; these additional scaffold requirements do not apply to special distributions.
- Output policy:
  - scaffold drift: line 1 is stable code `CORETSIA_PACKAGE_SCAFFOLD_OUT_OF_SYNC`
  - unexpected failure: line 1 starts with stable code `CORETSIA_PACKAGE_SCAFFOLD_SYNC_FAILED`
  - diagnostics use relative paths only and are sorted by `strcmp`
- Implementation detail: `@php tools/build/sync_package_scaffold.php --check`.

Usage (repo root):
- `composer package-scaffold:check`
- `composer package-scaffold:check -- packages/platform/example`
- `composer package-scaffold:check -- packages/framework`
- `composer package-scaffold:check -- packages/applications/skeleton`

---

### Package compliance gate

Id: `tool.package_compliance_gate` \
Entrypoint: `composer package-compliance:gate` \
Category: repo policy / guard \
Outputs:
- none; read-only gate
- exits non-zero on package compliance violations

Determinism:

| Mode / flags                                   | Determinism   | Notes                                       |
|------------------------------------------------|---------------|---------------------------------------------|
| `composer package-compliance:gate`             | deterministic | Read-only; scans `packages/<layer>/<slug>`. |
| `composer package-compliance:gate -- --path=…` | deterministic | Read-only scan override for tests/tools.    |

Notes:
- Purpose: enforces canonical package shape and metadata policy.
- The gate is read-only and MUST NOT create, modify, or delete files.
- Scanned scope by default: `packages/<layer>/<slug>`.
- Scope is limited to layered products from `WorkspacePackageCatalog::layeredPackages()`; `packages/framework` and `packages/applications/skeleton` are outside this gate.
- `--path` only narrows that already-discovered layered-product set; it does not turn an arbitrary directory into a package-compliance fixture root.
- The gate validates:
  - canonical package path shape
  - canonical composer package name mapping
  - required package scaffold artifacts
  - canonical `LICENSE`, `NOTICE`, and `SECURITY.md` package files
  - PSR-4 namespace mapping
  - package kind: `library|runtime`
  - runtime metadata and runtime scaffold
  - README minimum sections
  - runtime config shape
- Allowlist policy:
  - `tools/config/package_compliance_allowlist.php` is the only grandfathering mechanism.
  - allowlist entries are deterministic package ids: `<layer>/<slug>`.
  - allowlist content MUST be sorted by `strcmp`.
- Output policy:
  - compliance violation: line 1 is stable code `CORETSIA_PACKAGE_COMPLIANCE_VIOLATION`
  - unexpected failure: line 1 starts with stable code `CORETSIA_PACKAGE_COMPLIANCE_GATE_FAILED`
  - diagnostics use relative paths only and are sorted by `strcmp`
  - diagnostics MUST NOT include secrets, absolute paths, raw config payloads, headers, tokens, or environment values
- CI/rails policy:
  - `composer gates` MUST execute this gate as part of the baseline/tooling gates aggregate after `composer no-runtime-tooling-artifacts:gate`.
- Implementation detail: `@php tools/gates/package_compliance_gate.php`.

Usage (repo root):
- `composer package-compliance:gate`
- `composer package-compliance:gate -- --path=packages/core`
- `composer package-compliance:gate -- --path=packages/core/kernel`

---

### Package publish safety gate

Id: `tool.package_publish_safety_gate` \
Entrypoint: `composer package-publish-safety:gate` \
Category: repo policy / Packagist publish guard \
Outputs:
- none; read-only gate
- exits non-zero on Packagist publish-safety violations

Determinism:

| Mode / flags                           | Determinism   | Notes                                                        |
|----------------------------------------|---------------|--------------------------------------------------------------|
| `composer package-publish-safety:gate` | deterministic | Read-only; scans split-publish allowlisted package metadata. |

Notes:
- Purpose: validates Packagist-safe Composer metadata for packages allowlisted for split publishing.
- The split-publish allowlist is `.github/split-publish-packages.json`.
- Only allowlisted packages are checked as published/split-publish candidates by this gate.
- Every allowlisted package MUST resolve to an explicit publishable `composer.json` under `packages/**`.
- Supported source shapes include:
  - `packages/framework/composer.json`
  - `packages/applications/skeleton/composer.json`
  - `packages/<layer>/<slug>/composer.json`
- Package identity MUST be read from `composer.json.name`; it MUST NOT be derived from filesystem location.
- Package metadata policy:
  - `coretsia/framework` MUST use Composer type `metapackage`.
  - `coretsia/skeleton` MUST use Composer type `project`.
  - layered allowlisted packages MUST use Composer type `library`.
  - package `composer.json` MUST NOT contain a manual `version` field.
- Internal `coretsia/*` dependency policy in allowlisted package `require` and `require-dev` sections:
  - `dev-main` is forbidden
  - `*` is forbidden
  - `@dev` stability flags are forbidden
  - exact SemVer pins are forbidden
  - constraint MUST equal release-line `publicConstraint`
  - dependency package id MUST also be present in `.github/split-publish-packages.json`
- Future exact-pin exceptions require a dedicated policy change and are not part of this command.
- The gate reads `tools/release/release-line.json` to validate against release-line `publicConstraint`.
- The gate is read-only and MUST NOT create, modify, or delete files.
- Output policy:
  - publish-safety violation: line 1 is stable code `CORETSIA_PACKAGE_PUBLISH_SAFETY_VIOLATION`
  - unexpected failure: line 1 is stable code `CORETSIA_PACKAGE_PUBLISH_SAFETY_GATE_FAILED`
  - diagnostics use repo-relative paths and fixed reason tokens
  - diagnostics are sorted by `strcmp`
- Aggregate rail integration:
  - `composer gates` includes this gate after `composer package-compliance:gate`.
- Implementation detail: `@php tools/gates/package_publish_safety_gate.php`.

Usage (repo root):
- `composer package-publish-safety:gate`

---

### Atomic write gate

Id: `tool.atomic_write_gate` \
Entrypoint: `composer atomic-write:gate` \
Category: tooling / safety / CI rail \
Outputs:
- none on success
- deterministic error code and diagnostics on failure

Determinism:

| Mode / flags                                                                       | Determinism   | Notes                                                                         |
|------------------------------------------------------------------------------------|---------------|-------------------------------------------------------------------------------|
| `composer atomic-write:gate`                                                       | deterministic | Pure scanner; MUST be rerun-no-diff w.r.t. tracked files.                     |
| `composer atomic-write:gate -- --path=<tools-subtree> --allowlist=<allowlist.php>` | deterministic | Targeted tools-subtree scan; scan root MUST remain inside canonical `tools/`. |

Notes:
- Purpose: scans production tooling PHP files under `tools/**/*.php` for unsafe raw write sinks.
- Persistent tools-side writes MUST go through `Coretsia\Tools\Support\DeterministicFile`.
- Excludes test paths and the canonical `tools/support/DeterministicFile.php` helper; exact additional exceptions come only from the allowlist.
- Uses exact allowlist entries from:
  - `tools/config/atomic_write_allowlist.php`
- Forbidden raw write sinks outside allowlisted files:
  - `file_put_contents`
  - `fwrite`
  - `rename`
  - `copy`
  - writable `fopen` modes
  - writable `SplFileObject` modes
- Implementation detail: `@php tools/gates/atomic_write_gate.php`.
- Failure output policy:
  - violation: line 1 is stable code `CORETSIA_ATOMIC_WRITE_VIOLATION`
  - scanner/tooling failure: line 1 is stable code `CORETSIA_ATOMIC_WRITE_GATE_FAILED`
- Diagnostics contain only repo-relative file paths and line numbers in both default and targeted scan modes.

Usage (repo root):
- `composer atomic-write:gate`
- `composer atomic-write:gate -- --path=tools/build --allowlist=tools/config/atomic_write_allowlist.php`

---

### Documentation metadata and index gate

Id: `tool.doc_metadata_gate` \
Entrypoint: `composer doc-metadata:gate` \
Category: documentation governance / SSoT-ADR metadata guard \
Outputs:
- none on success (exit 0)
- deterministic error code and safe diagnostics on failure (exit 1)

Determinism:

| Mode / flags                                          | Determinism   | Notes                                                               |
|-------------------------------------------------------|---------------|---------------------------------------------------------------------|
| `composer doc-metadata:gate`                          | deterministic | Read-only; validates documentation metadata and index registration. |
| `composer doc-metadata:gate -- --path=<fixture-root>` | deterministic | Test/fixture override; scans the contained fixture repo root.       |

Notes:
- Purpose: validates SSoT and ADR document metadata and canonical index registration.
- The normative metadata and registration rules are defined in:
  - `docs/ssot/INDEX.md`
  - `docs/adr/INDEX.md`
- The gate reads only the fenced `yaml` metadata block immediately following the document H1, with only blank lines permitted between the heading and the block.
- SSoT metadata contains exactly `owner`.
- ADR metadata contains exactly `status` followed by `owner`.
- ADR status MUST be one of `proposed`, `accepted`, `superseded`, `rejected`, or `deprecated`.
- A superseded ADR MUST provide the canonical replacement reference; self-references, missing targets, and supersession cycles are invalid.
- Both index files are exempt from document metadata requirements.
- The gate validates canonical registration paths, file membership, owner agreement, entry grammar, duplicates, and deterministic ordering within index sections.
- Cross-index navigation entries are not document registrations.
- The gate does not compare document versions.
- The gate is read-only and MUST NOT create, modify, or delete files.
- Default scan root is the repo root.
- Optional `--path=<fixture-root>` accepts an existing repo-relative or absolute directory whose resolved path MUST remain inside the repo root. The selected root MUST contain both documentation index trees.
- Failure output policy:
  - metadata or index violation: line 1 is stable code `CORETSIA_DOC_METADATA_INVALID`
  - unexpected gate/scanner failure: line 1 is stable code `CORETSIA_DOC_METADATA_GATE_FAILED`
- Diagnostics include only repo-relative paths and deterministic reason tokens.
- Diagnostics are deduplicated and sorted by byte-order `strcmp`.
- Diagnostics MUST NOT include absolute paths, raw metadata values, raw document content, source snippets, stack traces, exception messages, secrets, tokens, credentials, or environment values.
- Aggregate rail integration:
  - `composer gates` includes this gate after `composer atomic-write:gate`.
- Implementation detail: `@php tools/gates/doc_metadata_gate.php`.

Usage (repo root):
- `composer doc-metadata:gate`
- `composer doc-metadata:gate -- --path=tools/tests/Fixtures/DocMetadata/Pass`

---

### License header compliance gate

Id: `tool.license_header_gate` \
Entrypoint: `composer license-header:gate` \
Category: repo policy / licensing guard \
Outputs:
- none on success
- deterministic error code and diagnostics on failure

Determinism:

| Mode / flags                                         | Determinism   | Notes                                                            |
|------------------------------------------------------|---------------|------------------------------------------------------------------|
| `composer license-header:gate`                       | deterministic | Read-only; scans the repository for canonical license headers.   |
| `composer license-header:gate -- --path=<scan-root>` | deterministic | Read-only scan override for tests/tools; path must stay in repo. |

Notes:
- Purpose: enforces the canonical Coretsia source-license header on repository-owned textual files whose supported format permits an in-file comment header.
- The gate is read-only and MUST NOT create, modify, or delete files.
- Default scan root is the repo root.
- Optional `--path=<scan-root>`:
  - accepts a repo-relative or absolute existing directory;
  - resolved path MUST remain inside the repo root;
  - is intended for targeted verification, fixtures, and tooling tests.
- The gate skips non-source/runtime/dependency directories including:
  - `.git`
  - `.idea`
  - `.vscode`
  - `.fleet`
  - `.osp`
  - `vendor`
  - `node_modules`
  - `var`
  - `tmp`
  - `coverage`
  - known tool cache directories
- Intrinsic in-file license header exemptions:
  - `LICENSE` and `NOTICE` files;
  - the exact repository-relative path `.github/pull_request_template.md`, whose contents are used to populate GitHub pull request descriptions.
- The pull request template exemption MUST NOT apply to other files with the same basename or to the entire `.github/` directory.
- Supported canonical comment profiles include:
  - C-style block headers for PHP, JavaScript, TypeScript, TSX, CSS, and SCSS;
  - HTML comment headers for Markdown, HTML/HTM, XML, and SVG;
  - `#` comment headers for YAML, TOML, NEON, INI, shell-family scripts, PowerShell, `.env*`, `.editorconfig`, `.gitattributes`, `.gitignore`, and `.gitleaks.toml`;
  - `//` line-comment headers for Graphviz DOT files;
  - shebang scripts are classified according to their executable content.
- Formats without a supported in-file comment profile are not treated as license-header violations by this gate.
- Canonical header project policy:
  - files under `packages/applications/skeleton/**` MUST use project marker `Coretsia Skeleton`;
  - all other validated repository files MUST use project marker `Coretsia Framework (Monorepo)`;
  - the `Project:` line MUST match the applicable project marker.
  - `Authors:` MUST contain a non-empty value;
  - `Copyright (c)` MUST contain a non-empty copyright payload;
  - `SPDX-FileCopyrightText:` MUST contain the same copyright payload as `Copyright (c)`;
  - `SPDX-License-Identifier:` MUST be exactly `Apache-2.0`;
  - contributor/history and root `LICENSE`/`NOTICE` reference lines MUST match the canonical header shape.
- The gate MUST NOT require a specific author or copyright holder:
  - package/source ownership MAY belong to another contributor or organization;
  - the actual owner payload is validated structurally rather than hard-coded to `Vladyslav Mudrichenko`.
- Failure output policy:
  - policy violation: line 1 is stable code `CORETSIA_LICENSE_HEADER_VIOLATION`
  - unexpected gate/scanner failure: line 1 is stable code `CORETSIA_LICENSE_HEADER_GATE_FAILED`
- Stable violation reason tokens are:
  - `license-header-missing`
  - `license-header-invalid`
  - `license-header-copyright-mismatch`
- Diagnostics contain only a safe repo-relative path and one stable reason token.
- Non-ASCII path bytes are percent-encoded in diagnostics so output remains safe and deterministic.
- Diagnostics are deduplicated and sorted by byte-order `strcmp`.
- Diagnostics MUST NOT expose absolute paths, source contents, exception messages, stack traces, secrets, tokens, credentials, or environment values.
- Aggregate rail integration:
  - `composer gates` includes this gate after `composer doc-metadata:gate`.
  - `composer ci` therefore enforces the license-header policy through the canonical gates rail.
- Implementation detail: `@php tools/gates/license_header_gate.php`.

Usage (repo root):
- `composer license-header:gate`
- `composer license-header:gate -- --path=packages`
- `composer license-header:gate -- --path=tools`

---

### Git hooks install (workspace)

Id: `tool.hooks_install` \
Entrypoint: `composer hooks:install` \
Category: workspace bootstrap \
Outputs:
- (local) Git config: enables hooks via `core.hooksPath=.githooks`

Determinism:

| Mode / flags | Determinism   | Notes                                              |
|--------------|---------------|----------------------------------------------------|
| default      | deterministic | Deterministic local git config change (no outputs) |

Usage (repo root):
- `composer hooks:install`

---

### Repo text normalization gate

Id: `tool.repo_text_normalization_gate` \
Entrypoint: `composer repo:text:gate` \
Category: repo policy / guard \
Outputs:
- none (exits non-zero on violations; emits deterministic diagnostics)

Determinism:

| Mode / flags                            | Determinism   | Notes                                                                  |
|-----------------------------------------|---------------|------------------------------------------------------------------------|
| `composer repo:text:gate`               | deterministic | Deterministic scan; on failure emits minimal stable diagnostics lines. |
| `composer repo:text:gate -- --path=...` | deterministic | Scans an override root; MUST resolve inside repo root.                 |

Notes:
- Default scan root: repo root.
- Optional override: `--path=<path>` where `<path>` is repo-relative or absolute; it MUST resolve inside repo root.
- Output policy: must be safe (no absolute paths / secret leaks); diagnostics are expected to be stable and minimal.
- Failure output policy:
  - policy violation: line 1 is stable code `CORETSIA_REPO_TEXT_POLICY_VIOLATION`
  - unexpected scanner failure: line 1 is stable code `CORETSIA_REPO_TEXT_POLICY_SCAN_FAILED`
- Implementation detail: `@php tools/gates/repo_text_normalization_gate.php`.

Usage (repo root):
- `composer repo:text:gate`
- `composer repo:text:gate -- --path=packages`

---

### Package-local PHPUnit config gate

Id: `tool.package_phpunit_gate` \
Entrypoint: `composer package:phpunit:gate` \
Category: repo policy / guard \
Outputs:
- none (exits non-zero on violations)

Determinism:

| Mode / flags | Determinism   | Notes                                                                               |
|--------------|---------------|-------------------------------------------------------------------------------------|
| default      | deterministic | Deterministic scan of every product discovered by `WorkspacePackageCatalog::all()`. |

Notes:
- Purpose: forbids package-local PHPUnit config files for every discovered product, including special distributions.
- Forbidden files:
  - `<product-path>/phpunit.xml`
  - `<product-path>/phpunit.dist.xml`
- Canonical policy:
  - package-local PHPUnit config files are forbidden
  - canonical repository PHPUnit source of truth is `tools/testing/phpunit.xml`
  - runtime artifact is `var/phpunit/phpunit.discovered.xml`
- Output policy:
  - violation: line 1 is stable code `CORETSIA_PACKAGE_PHPUNIT_CONFIG_FORBIDDEN`
  - unexpected scan failure: line 1 is stable code `CORETSIA_PACKAGE_PHPUNIT_CONFIG_GATE_FAILED`
  - diagnostics are `<repo-relative-path>: forbidden-package-phpunit-config`, sorted deterministically
- Implementation detail: `@php tools/gates/package_phpunit_config_gate.php`
- `composer test` MUST execute this gate before the package-discovery PHPUnit runner.

Usage (repo root):
- `composer package:phpunit:gate`

---

### Internal toolkit anti-duplication gate

Id: `tool.toolkit_gate` \
Entrypoint: `composer toolkit:gate` \
Category: repo policy / guard \
Outputs:
- none (exits non-zero on violations; emits deterministic code + minimal diagnostics)

Determinism:

| Mode / flags                           | Determinism   | Notes                                                                 |
|----------------------------------------|---------------|-----------------------------------------------------------------------|
| `composer toolkit:gate`                | deterministic | Deterministic scan of the default tools subtree.                      |
| `composer toolkit:gate -- --path=...`  | deterministic | Scan override (scan-only). Intended for contract tests / diagnostics. |

Notes:
- Purpose: enforces symbol-ownership for determinism helpers and forbids direct `json_encode(...)` under the scanned tools subtree.
  - Forbidden duplicated function/method names: `toStudly`, `toSnake`, `normalizeRelative`, `encodeStable`
  - Forbidden function calls: `json_encode(...)` (including qualified `\json_encode(...)`)
- Default scan root is the canonical `tools/` root from `RepositoryContext`.
- Optional `--path=<path>` MUST resolve inside the canonical `tools/` root.
- Excluded directory segments are `tests` and `fixtures`.
- Failure output policy:
  - if any forbidden `json_encode(...)` call is detected, line 1 is `CORETSIA_TOOLKIT_JSON_ENCODE_FORBIDDEN`
  - otherwise duplicated helper symbols use `CORETSIA_TOOLKIT_DUPLICATION_DETECTED`
  - unexpected scanner failure uses `CORETSIA_TOOLKIT_DUP_GATE_SCAN_FAILED`
  - diagnostics are tools-root-relative `<path>: <symbol>` lines
- Implementation detail: `@php tools/gates/internal_toolkit_no_dup_gate.php`

Usage (repo root):
- `composer toolkit:gate`
- `composer toolkit:gate -- --path=tools/support`

---

### Tools InvalidArgumentException policy gate

Id: `tool.tools_invalid_argument_exception_gate` \
Entrypoint: `composer tools:ia` \
Category: repo policy / guard \
Outputs:
- none (exits non-zero on violations; emits deterministic diagnostics)

Determinism:

| Mode / flags                    | Determinism   | Notes                                                                  |
|---------------------------------|---------------|------------------------------------------------------------------------|
| `composer tools:ia`             | deterministic | Deterministic scan; on failure emits minimal stable diagnostics lines. |
| `composer tools:ia -- --path=…` | deterministic | Scan override (scan-only). Intended for contract tests / diagnostics.  |

Notes:
- Purpose: forbids direct `throw new InvalidArgumentException(...)` under `tools/**`,
  except explicit allowlist (contracted exceptions for developer errors):
  - `build/sync_composer_repositories.php`
  - `support/DeterministicException.php`
- Scanned scope (conceptual): `tools/**` excluding `**/tests/**` and `**/fixtures/**`.
- Optional `--path=<path>` narrows the scan but MUST remain inside the canonical `tools/` root.
- Failure output policy:
  - violation: line 1 is `CORETSIA_TOOLS_INVALID_ARGUMENT_EXCEPTION_FORBIDDEN`
  - unexpected scanner failure: line 1 is `CORETSIA_TOOLS_INVALID_ARGUMENT_EXCEPTION_GATE_SCAN_FAILED`
  - diagnostics are `<tools-root-relative-path>: throw-new-InvalidArgumentException`, sorted deterministically
- Implementation detail: `@php tools/gates/tools_invalid_argument_exception_gate.php`.

Usage (repo root):
- `composer tools:ia`
- `composer tools:ia -- --path=tools`

---

### Site icons builder

Id: `tool.build_icons` \
Entrypoint: `composer build:icons` \
Category: documentation / branding / asset generator \
Outputs:
- `docs/assets/branding/favicon/favicon-16x16.png`
- `docs/assets/branding/favicon/favicon-32x32.png`
- `docs/assets/branding/favicon/favicon-48x48.png`
- `docs/assets/branding/favicon/favicon-64x64.png`
- `docs/assets/branding/favicon/apple-touch-icon.png`
- `docs/assets/branding/favicon/android-chrome-192x192.png`
- `docs/assets/branding/favicon/android-chrome-512x512.png`
- `docs/assets/branding/favicon/favicon.ico`

Determinism:

| Mode / flags                      | Determinism   | Notes                                                      |
|-----------------------------------|---------------|------------------------------------------------------------|
| `composer build:icons`            | deterministic | Materializes canonical icon artifacts in branding output   |
| `composer build:icons -- --apply` | deterministic | Explicit apply mode; behavior-equivalent to default mode   |
| `composer build:icons -- --check` | deterministic | Pure check; exits non-zero if generated artifacts drift    |

Notes:
- Purpose: renders canonical favicon / app-icon artifacts for documentation / branding outputs.
- All `docs/assets/branding/favicon/**` paths are monorepo-local tooling inputs and outputs; they are not published in the derived documentation repository.
- Canonical source assets:
  - required: `docs/assets/branding/favicon/favicon.svg`
  - optional: `docs/assets/branding/favicon/coretsia-favicon-micro.svg`
  - optional: `docs/assets/branding/favicon/apple-touch-icon.svg`
- Source semantics:
  - `coretsia-favicon-micro.svg`, if present, is the source for the 16×16, 32×32, 48×48, and 64×64 favicon PNGs
  - if `coretsia-favicon-micro.svg` is absent, those favicon PNGs fall back to `favicon.svg`
  - `favicon.svg` is the canonical source for the Android outputs
  - `apple-touch-icon.svg`, if present, is the canonical source for `apple-touch-icon.png`
  - if `apple-touch-icon.svg` is absent, `apple-touch-icon.png` falls back to `favicon.svg`
- ICO semantics:
  - `favicon.ico` is built from the generated 16×16, 32×32, 48×48, and 64×64 PNG layers
  - deterministic output is required for the same input assets / toolchain state
- Implementation detail: `@php tools/build/build_icons.php`.
- Success output policy:
  - apply mode emits `OK`, followed by changed repo-relative artifact paths when changes were written
  - clean `--check` mode emits `OK`
- Failure output policy:
  - drift in `--check` mode: line 1 is stable code `CORETSIA_BUILD_ICONS_OUT_OF_DATE`
  - unexpected failure: line 1 starts with stable code `CORETSIA_BUILD_ICONS_FAILED`
- Root workspace suggests `ext-imagick` for optional icon/image asset generation; alternative renderer support, if present in the tool implementation, does not change this optional dependency policy.

Usage (repo root):
- `composer build:icons`
- `composer build:icons -- --check`

---

### Security aggregate

Id: `project.security` \
Entrypoint: `composer security` \
Category: security / CI rail \
Outputs:
- none on success
- deterministic error code and diagnostics on failure from owned security gates

Determinism:

| Mode / flags        | Determinism   | Notes                                                                      |
|---------------------|---------------|----------------------------------------------------------------------------|
| `composer security` | deterministic | Delegates to dedicated security rails; external security data/tools apply. |

Notes:
- `composer security` is the canonical aggregate for security-specific rails.
- Execution order is cemented:
  1) `composer composer-audit:gate`
  2) `composer secret-leakage:gate`
- This aggregate is intentionally separate from `composer gates`.
- CI should run this aggregate in a dedicated security lane/job, not inside architecture/deptrac jobs.
- Implementation detail: aggregate `security` script in root `composer.json`.

Usage (repo root):
- `composer security`

---

### Composer audit gate

Id: `tool.composer_audit_gate` \
Entrypoint: `composer composer-audit:gate` \
Category: security / guard \
Outputs:
- none on success
- deterministic error code and diagnostics on vulnerability finding
- deterministic error code on network failure
- deterministic error code on scan/tooling failure

Determinism:

| Mode / flags                   | Determinism   | Notes                                                                                  |
|--------------------------------|---------------|----------------------------------------------------------------------------------------|
| `composer composer-audit:gate` | deterministic | Deterministic diagnostics for captured Composer audit JSON; advisory data is external. |

Notes:
- Purpose: runs Composer audit for the root workspace dependency graph.
- Root audit prerequisites:
  - repo-root `composer.json` exists
  - repo-root `composer.lock` exists
  - repo-root `vendor/` exists
- Once those prerequisites exist, the gate invokes Composer audit for the root workspace; it does not pre-classify `composer.lock` by package count.
- Package manifests under `packages/**` are not audited directly by this gate.
- The gate runs Composer as:
  - `composer audit --format=json --abandoned=ignore`
- `--abandoned=ignore` is intentional:
  - this gate classifies Composer security advisories only
  - abandoned-package policy is not part of this gate
- The gate captures stdout/stderr and MUST NOT stream raw Composer output.
- The gate parses JSON output from stdout/stderr when available, even if Composer exits non-zero.
- Valid audit JSON containing advisories is classified as `CORETSIA_COMPOSER_AUDIT_FAILED`, not scan failure.
- Valid audit JSON without advisories is treated as clean only when Composer exits successfully.
- Composer non-zero exit without usable advisory findings is classified as scan/tooling failure.
- Diagnostics include only:
  - audit root label: `root`
  - Composer package name
  - advisory id
- Diagnostics MUST NOT include URLs, advisory titles, raw Composer payloads, absolute paths, stack traces, secrets, tokens, or credentials.
- Failure output policy:
  - vulnerability finding: line 1 is stable code `CORETSIA_COMPOSER_AUDIT_FAILED`
  - vulnerability diagnostics, when present, are sorted and sanitized
  - recognized network failure: line 1 is stable code `CORETSIA_TOOLS_NETWORK_FAILED`
  - other scan/tooling failure: line 1 is stable code `CORETSIA_COMPOSER_AUDIT_SCAN_FAILED`
- This command is intentionally not part of `composer gates`.
- CI should run this command in a dedicated security lane/job.
- Implementation detail: `@php tools/gates/composer_audit_gate.php`.

Usage (repo root):
- `composer composer-audit:gate`

---

### Secret leakage gate

Id: `tool.secret_leakage_gate` \
Entrypoint: `composer secret-leakage:gate` \
Category: security / guard \
Outputs:
- none on success
- deterministic error code and sanitized diagnostics on secret-like finding
- deterministic error code on scan/tooling failure

Determinism:

| Mode / flags                                 | Determinism   | Notes                                                                       |
|----------------------------------------------|---------------|-----------------------------------------------------------------------------|
| `composer secret-leakage:gate`               | deterministic | Uses a temporary Gitleaks JSON report and emits only sanitized diagnostics. |
| `composer secret-leakage:gate -- --path=...` | deterministic | Test/fixture scan-root override; config defaults to that scan root.         |

Notes:
- Purpose: prevents accidental commits of secret-like material by scanning the repository working tree with Gitleaks.
- Default scan root: repo root.
- Default config path: repo-root `.gitleaks.toml`.
- With `--path=<scan-root>`, the default config becomes `<scan-root>/.gitleaks.toml`.
- An explicit `--config=<path>` is resolved relative to the selected scan root and MUST remain inside that scan root.
- The gate runs Gitleaks in directory scanning mode:
  - `gitleaks dir <repo-root> --config=<repo-root>/.gitleaks.toml --report-format=json --report-path=<temp-report> --redact --no-banner --no-color --max-archive-depth=0 --max-decode-depth=0`
- The gate MUST NOT use deprecated/hidden `gitleaks detect` / `gitleaks protect` command names.
- The gate captures stdout/stderr and MUST NOT stream raw Gitleaks output.
- The gate writes JSON to an explicit temporary `--report-path` file and parses only that JSON report file.
- The gate deletes the temporary report file before exit.
- The gate MUST NOT parse human-readable Gitleaks output.
- The gate MUST NOT print raw matches, source snippets, secrets, tokens, credentials, absolute paths, stack traces, or exception messages.
- Finding diagnostics include only:
  - normalized scan-root-relative path;
  - optional start line;
  - sanitized Gitleaks rule id.
- Failure output policy:
  - secret finding: line 1 is stable code `CORETSIA_SECRET_LEAK_DETECTED`
  - finding diagnostics, when present, are deduplicated and sorted by `strcmp`
  - scan/tooling failure: line 1 is stable code `CORETSIA_SECRET_GATE_SCAN_FAILED`
- This command is intentionally not part of `composer gates`.
- CI should run this command through the dedicated `composer security` aggregate.
- Implementation detail: `@php tools/gates/secret_leakage_gate.php`.

Usage (repo root):
- `composer secret-leakage:gate`
- `composer secret-leakage:gate -- --path=.`

---

### Tooling gates rail

Id: `tool.gates` \
Entrypoint: `composer gates` \
Category: CI / repo policy / guard rail \
Outputs:
- none (exits non-zero if any configured gate fails)

Determinism:

| Mode / flags | Determinism   | Notes                                                                |
|--------------|---------------|----------------------------------------------------------------------|
| default      | deterministic | Executes the canonical aggregate tooling gates rail in stable order. |

Notes:
- Purpose: executes the canonical aggregate gates rail for baseline/tooling/public-API/package metadata enforcement.
- This command is the preferred CI entrypoint for gates owned by tooling.
- Individual `*:gate` scripts remain separately invokable and are the canonical unit entrypoints.
- `composer gates` is the canonical aggregate rail entrypoint.
- Execution order is cemented:
  1) `composer no-skeleton-http-default:gate`
  2) `composer no-skeleton-bundles-default:gate`
  3) `composer no-skeleton-mode-presets-default:gate`
  4) `composer no-skeleton-modules-default:gate`
  5) `composer contracts-only-ports:gate`
  6) `composer reserved-tags:gate`
  7) `composer system-route-table:gate`
  8) `composer observability-naming:gate`
  9) `composer observability-span-naming:gate`
  10) `composer observability-metric-catalog:gate`
  11) `composer artifact-header-schema:gate`
  12) `composer cross-cutting-contract:gate`
  13) `composer kernel-public-api:gate`
  14) `composer toolkit:gate`
  15) `composer tools:ia`
  16) `composer repo:text:gate`
  17) `composer no-runtime-tooling-artifacts:gate`
  18) `composer package-compliance:gate`
  19) `composer package-publish-safety:gate`
  20) `composer atomic-write:gate`
  21) `composer doc-metadata:gate`
  22) `composer license-header:gate`
- Implementation detail: aggregate `gates` script in root `composer.json`.
- Policy:
  - order of invoked gates inside the aggregate rail MUST be deterministic
  - aggregate rail MUST invoke named composer `*:gate` scripts, not raw `php tools/gates/*.php` paths
  - runtime tooling artifact purity MUST run before package compliance in this aggregate rail
  - package compliance MUST run after baseline public-API/runtime-purity/policy gates in this aggregate rail
  - package publish safety MUST run after package compliance in this aggregate rail
  - package publish safety MUST remain read-only and MUST NOT rewrite package composer metadata
  - this rail SHOULD run before `composer quality` and `composer test` in CI

Usage (repo root):
- `composer gates`

---

### DTO aggregate gate rail

Id: `tool.dto_gate` \
Entrypoint: `composer dto:gate` \
Category: CI / repo policy / DTO guard rail \
Outputs:
- none on success
- exits non-zero if a materialized specialized DTO gate fails
- forwards the first failing specialized DTO gate output unchanged
- emits deterministic aggregate diagnostics only if the aggregate runner itself fails before a sub-gate can produce canonical diagnostics

Determinism:

| Mode / flags                        | Determinism   | Notes                                                                                              |
|-------------------------------------|---------------|----------------------------------------------------------------------------------------------------|
| `composer dto:gate`                 | deterministic | Executes materialized DTO specialized gates in fixed deterministic order.                          |
| `composer dto:gate -- --path=<dir>` | deterministic | Resolves one repo-contained scan selector and forwards it unchanged to every specialized DTO gate. |

Notes:
- Purpose: executes the canonical aggregate DTO policy rail.
- DTO policy is explicit opt-in only:
  - only classes marked with `#[Coretsia\Dto\Attribute\Dto]` are in DTO gate scope
  - unmarked classes are outside DTO gate scope
- This command is the aggregate DTO rail entrypoint.
- Specialized DTO gates are materialized incrementally and are also available as standalone canonical unit entrypoints.
- All listed specialized DTO gates are required. A missing or unreadable listed sub-gate is treated as an aggregate orchestration failure with `CORETSIA_DTO_GATE_FAILED`.
- Execution order is cemented:
  1) DTO shape gate: `composer dto-shape:gate`
  2) DTO marker consistency gate: `composer dto-marker-consistency:gate`
  3) DTO no-logic gate: `composer dto-no-logic:gate`
- Materialized specialized gate entrypoints:
  - `composer dto-shape:gate`
  - `composer dto-marker-consistency:gate`
  - `composer dto-no-logic:gate`
- Future specialized DTO gates, once materialized, MUST also have their own repo-root `composer <name>:gate` script.
- Failure behavior:
  - the aggregate runner stops on the first failing materialized sub-gate
  - the first failing sub-gate output is passed through unchanged
  - the aggregate runner MUST NOT merge, rewrite, or reformat specialized gate diagnostics
  - if all materialized sub-gates pass, the command exits 0 and prints nothing
- Aggregate/orchestration failure policy:
  - if the aggregate runner itself cannot start a materialized sub-gate, line 1 is stable code `CORETSIA_DTO_GATE_FAILED`
  - diagnostics use normalized repo-relative paths and fixed reason tokens
- Fixed aggregate reason tokens:
  - `dto_sub_gate_missing`
  - `dto_sub_gate_unreadable`
  - `dto_sub_gate_process_start_failed`
- Implementation detail: `@php tools/gates/dto_gate.php`
- Aggregate implementation detail:
  - `tools/gates/dto_shape_gate.php`
  - `tools/gates/dto_marker_consistency_gate.php`
  - `tools/gates/dto_no_logic_gate.php`
- CI/rails policy:
  - this command SHOULD run in the dedicated `gates` CI job after `composer gates`
  - this command SHOULD run before architecture checks, quality checks, and tests
  - this command SHOULD be included in root `composer ci`

Usage (repo root):
- `composer dto:gate`
- `composer dto:gate -- --path=packages/core`

---

### DTO marker consistency gate

Id: `tool.dto_marker_consistency_gate` \
Entrypoint: `composer dto-marker-consistency:gate` \
Category: repo policy / DTO guard \
Outputs:
- none on success
- exits non-zero on DTO marker policy violations
- emits deterministic diagnostics only through the canonical tooling output policy

Determinism:

| Mode / flags                                      | Determinism   | Notes                                                                 |
|---------------------------------------------------|---------------|-----------------------------------------------------------------------|
| `composer dto-marker-consistency:gate`            | deterministic | Scans the Coretsia package source tree using the default scan root.   |
| `composer dto-marker-consistency:gate -- --path=` | deterministic | Overrides scan root only; bootstrap/runtime root remains tools-owned. |

Notes:
- Purpose: enforces the canonical DTO marker strategy for Phase 1.
- Canonical marker:
  - `Coretsia\Dto\Attribute\Dto`
  - package: `coretsia/core-dto-attribute`
  - declaration path: `packages/core/dto-attribute/src/Attribute/Dto.php`
- Policy:
  - only `Coretsia\Dto\Attribute\Dto` is the canonical DTO marker
  - alias imports are allowed only when they resolve to `Coretsia\Dto\Attribute\Dto`
  - interface markers such as `DtoInterface` are forbidden
  - local/custom DTO marker attributes are forbidden
  - simultaneous marker strategies are forbidden
  - classes without the canonical marker are outside DTO gate scope
  - the canonical marker declaration itself MUST NOT be reported as a custom marker
- Default scan scope:
  - PHP source files under the `src/` roots of all products discovered by `WorkspacePackageCatalog::all()`
- Excluded paths:
  - `**/tests/**`
  - `**/fixtures/**`
  - `**/vendor/**`
- `--path=<dir>` policy:
  - path MUST resolve inside the repository root
  - the selector is restricted to canonical product `src/` roots through `GateRuntime::selectScanRoots()`
  - an ancestor selector includes the canonical product `src/` roots below it
  - a selector inside one canonical product `src/` root narrows the scan to that subtree
  - unrelated repository directories select no DTO source roots
  - scan selection does not affect bootstrap discovery
  - bootstrap is always loaded from the runtime tools root:
    - `tools/support/bootstrap.php`
  - intended for integration tests and local focused checks
- Output policy:
  - marker violations: line 1 is stable code `CORETSIA_DTO_MARKER_VIOLATION`
  - scan/bootstrap/internal failure: line 1 is stable code `CORETSIA_DTO_GATE_SCAN_FAILED`
  - line 2+ diagnostics use repo-relative normalized paths and fixed reason tokens
  - diagnostics are sorted by `strcmp`
  - if no violations exist, command exits 0 and prints nothing
- Fixed reason tokens:
  - `non-canonical-dto-marker`
  - `legacy-dto-interface-marker`
  - `custom-dto-marker-class`
  - `multiple-dto-marker-strategies`
- Implementation detail: `@php tools/gates/dto_marker_consistency_gate.php`
- Aggregate rail integration:
  - `composer dto:gate` invokes this gate after `dto-shape:gate` and before `dto-no-logic:gate`
  - failing output MUST pass through the aggregate runner unchanged

Usage (repo root):
- `composer dto-marker-consistency:gate`
- `composer dto-marker-consistency:gate -- --path=packages`

---

### DTO no-logic gate

Id: `tool.dto_no_logic_gate` \
Entrypoint: `composer dto-no-logic:gate` \
Category: repo policy / DTO guard \
Outputs:
- none on success
- exits non-zero on DTO no-logic policy violations
- emits deterministic diagnostics only through the canonical tooling output policy

Determinism:

| Mode / flags                            | Determinism   | Notes                                                                 |
|-----------------------------------------|---------------|-----------------------------------------------------------------------|
| `composer dto-no-logic:gate`            | deterministic | Scans the Coretsia package source tree using the default scan root.   |
| `composer dto-no-logic:gate -- --path=` | deterministic | Overrides scan root only; bootstrap/runtime root remains tools-owned. |

Notes:
- Purpose: enforces that explicitly marked DTOs remain transport-only and do not contain executable behavior beyond trivial construction.
- DTO policy is explicit opt-in only:
  - only classes marked with `#[Coretsia\Dto\Attribute\Dto]` are analyzed
  - unmarked classes are outside DTO gate scope
- Allowed DTO methods:
  - no methods except optional `__construct`
- Allowed constructor forms:
  - property promotion only
  - empty constructor body
  - trivial assignments of the form `$this->property = $parameter;`
- Constructor policy:
  - right-hand side MUST be a direct constructor parameter variable
  - left-hand side MUST be a direct instance property
  - computed expressions, normalization, validation, calls, object allocation, branching, loops, try/catch, and throw are forbidden
- Default scan scope:
  - PHP source files under the `src/` roots of all products discovered by `WorkspacePackageCatalog::all()`
- Excluded paths:
  - `**/tests/**`
  - `**/fixtures/**`
  - `**/vendor/**`
- `--path=<dir>` policy:
  - path MUST resolve inside the repository root
  - the selector is restricted to canonical product `src/` roots through `GateRuntime::selectScanRoots()`
  - an ancestor selector includes the canonical product `src/` roots below it
  - a selector inside one canonical product `src/` root narrows the scan to that subtree
  - unrelated repository directories select no DTO source roots
  - scan selection does not affect bootstrap discovery
  - bootstrap is always loaded from the runtime tools root:
    - `tools/support/bootstrap.php`
  - intended for integration tests and local focused checks
- Output policy:
  - no-logic violations: line 1 is stable code `CORETSIA_DTO_NO_LOGIC_VIOLATION`
  - scan/bootstrap/internal failure: line 1 is stable code `CORETSIA_DTO_GATE_SCAN_FAILED`
  - line 2+ diagnostics use repo-relative normalized paths and fixed reason tokens
  - diagnostics are sorted by `strcmp`
  - if no violations exist, command exits 0 and prints nothing
  - diagnostics MUST NOT leak class contents, property values, constructor body text, or method bodies
- Fixed reason tokens:
  - `disallowed-method`
  - `disallowed-property-hook`
  - `constructor-calls-function`
  - `constructor-calls-method`
  - `constructor-static-call`
  - `constructor-control-flow`
  - `constructor-loop`
  - `constructor-try-catch`
  - `constructor-throw`
  - `constructor-new-object`
  - `constructor-nontrivial-body`
- Implementation detail: `@php tools/gates/dto_no_logic_gate.php`
- Aggregate rail integration:
  - `composer dto:gate` invokes this gate after `dto-shape:gate` and `dto-marker-consistency:gate` as the final specialized DTO gate
  - failing output MUST pass through the aggregate runner unchanged

Usage (repo root):
- `composer dto-no-logic:gate`
- `composer dto-no-logic:gate -- --path=packages`

---

### DTO shape gate

Id: `tool.dto_shape_gate` \
Entrypoint: `composer dto-shape:gate` \
Category: repo policy / DTO guard \
Outputs:
- none on success
- exits non-zero on DTO shape policy violations
- emits deterministic diagnostics only through the canonical tooling output policy

Determinism:

| Mode / flags                         | Determinism   | Notes                                                                 |
|--------------------------------------|---------------|-----------------------------------------------------------------------|
| `composer dto-shape:gate`            | deterministic | Scans the Coretsia package source tree using the default scan root.   |
| `composer dto-shape:gate -- --path=` | deterministic | Overrides scan root only; bootstrap/runtime root remains tools-owned. |

Notes:
- Purpose: enforces the canonical structural shape for explicitly marked DTOs.
- DTO policy is explicit opt-in only:
  - only classes marked with `#[Coretsia\Dto\Attribute\Dto]` are analyzed
  - unmarked classes are outside DTO gate scope
- Required DTO shape:
  - DTO MUST be a class
  - DTO MUST be `final`
  - DTO MUST NOT be `abstract`
  - DTO MUST NOT extend another class
  - DTO MUST NOT implement interfaces
  - DTO MUST NOT use traits
  - DTO MUST NOT declare static properties
  - every declared property MUST be public
  - every declared property MUST be typed
  - promoted properties MUST be public and typed
- Default scan scope:
  - PHP source files under the `src/` roots of all products discovered by `WorkspacePackageCatalog::all()`
- Excluded paths:
  - `**/tests/**`
  - `**/fixtures/**`
  - `**/vendor/**`
- `--path=<dir>` policy:
  - path MUST resolve inside the repository root
  - the selector is restricted to canonical product `src/` roots through `GateRuntime::selectScanRoots()`
  - an ancestor selector includes the canonical product `src/` roots below it
  - a selector inside one canonical product `src/` root narrows the scan to that subtree
  - unrelated repository directories select no DTO source roots
  - scan selection does not affect bootstrap discovery
  - bootstrap is always loaded from the runtime tools root:
    - `tools/support/bootstrap.php`
  - intended for integration tests and local focused checks
- Output policy:
  - shape violations: line 1 is stable code `CORETSIA_DTO_SHAPE_VIOLATION`
  - scan/bootstrap/internal failure: line 1 is stable code `CORETSIA_DTO_GATE_SCAN_FAILED`
  - line 2+ diagnostics use repo-relative normalized paths and fixed reason tokens
  - diagnostics are sorted by `strcmp`
  - if no violations exist, command exits 0 and prints nothing
  - diagnostics MUST NOT leak class contents, property values, constructor body text, or method bodies
- Fixed reason tokens:
  - `not-final`
  - `abstract-class`
  - `extends-class`
  - `implements-interface`
  - `uses-trait`
  - `static-property`
  - `untyped-property`
  - `non-public-property`
- Implementation detail: `@php tools/gates/dto_shape_gate.php`
- Aggregate rail integration:
  - `composer dto:gate` invokes this gate as the first specialized DTO gate
  - failing output MUST pass through the aggregate runner unchanged

Usage (repo root):
- `composer dto-shape:gate`
- `composer dto-shape:gate -- --path=packages`

---

### No skeleton HTTP default gate

Id: `tool.no_skeleton_http_default_gate` \
Entrypoint: `composer no-skeleton-http-default:gate` \
Category: repo policy / guard \
Outputs:
- none (exits non-zero on violations; emits deterministic diagnostics)

Determinism:

| Mode / flags | Determinism   | Notes                                                                     |
|--------------|---------------|---------------------------------------------------------------------------|
| default      | deterministic | Deterministic check for forbidden default skeleton HTTP config file only. |

Notes:
- Purpose: forbids shipping the default skeleton HTTP config file:
  - `packages/applications/skeleton/config/http.php`
- Canonical policy:
  - HTTP defaults are framework/package-owned
  - skeleton `config/http.php` is app-override only and MUST NOT be present by default
- Output policy:
  - violation: line 1 is stable code `CORETSIA_NO_SKELETON_HTTP_DEFAULT_FORBIDDEN`
  - diagnostics are `<repo-relative-path>: forbidden-default-http-config`, sorted deterministically
  - unexpected gate failure: line 1 is stable code `CORETSIA_NO_SKELETON_HTTP_DEFAULT_GATE_FAILED`
- Implementation detail: `@php tools/gates/no_skeleton_http_default_gate.php`
- CI/rails policy:
  - this gate SHOULD run in the dedicated `gates` rail before tests
  - it MUST remain deterministic and rerun-no-diff

Usage (repo root):
- `composer no-skeleton-http-default:gate`

---

### No skeleton bundles default gate

Id: `tool.no_skeleton_bundles_default_gate` \
Entrypoint: `composer no-skeleton-bundles-default:gate` \
Category: repo policy / guard \
Outputs:
- none (exits non-zero on violations; emits deterministic diagnostics)

Determinism:

| Mode / flags | Determinism   | Notes                                                                        |
|--------------|---------------|------------------------------------------------------------------------------|
| default      | deterministic | Deterministic check for forbidden default skeleton bundle config files only. |

Notes:
- Purpose: forbids shipping default skeleton bundle config files:
  - `packages/applications/skeleton/config/bundles/*.php`
- Canonical policy:
  - bundle defaults are framework-owned
  - skeleton `config/bundles/*.php` files are app-override only and MUST NOT be present by default
- Output policy:
  - violation: line 1 is stable code `CORETSIA_NO_SKELETON_BUNDLES_DEFAULT_FORBIDDEN`
  - diagnostics are `<repo-relative-path>: forbidden-default-bundle-config`, sorted deterministically
  - unexpected gate failure: line 1 is stable code `CORETSIA_NO_SKELETON_BUNDLES_DEFAULT_GATE_FAILED`
- Implementation detail: `@php tools/gates/no_skeleton_bundles_default_gate.php`
- CI/rails policy:
  - this gate SHOULD run in the dedicated `gates` rail before tests
  - it MUST remain deterministic and rerun-no-diff

Usage (repo root):
- `composer no-skeleton-bundles-default:gate`

---

### No skeleton mode presets default gate

Id: `tool.no_skeleton_mode_presets_default_gate` \
Entrypoint: `composer no-skeleton-mode-presets-default:gate` \
Category: repo policy / guard \
Outputs:
- none (exits non-zero on violations; emits deterministic diagnostics)

Determinism:

| Mode / flags | Determinism   | Notes                                                                             |
|--------------|---------------|-----------------------------------------------------------------------------------|
| default      | deterministic | Deterministic check for forbidden default skeleton mode preset config files only. |

Notes:
- Purpose: forbids shipping default skeleton mode preset config files:
  - `packages/applications/skeleton/config/modes/*.php`
- Canonical policy:
  - mode presets are framework-owned
  - skeleton `config/modes/*.php` files are app-override only and MUST NOT be present by default
- Output policy:
  - violation: line 1 is stable code `CORETSIA_NO_SKELETON_MODE_PRESETS_DEFAULT_FORBIDDEN`
  - diagnostics are `<repo-relative-path>: forbidden-default-mode-preset-config`, sorted deterministically
  - unexpected gate failure: line 1 is stable code `CORETSIA_NO_SKELETON_MODE_PRESETS_DEFAULT_GATE_FAILED`
- Implementation detail: `@php tools/gates/no_skeleton_mode_presets_default_gate.php`
- CI/rails policy:
  - this gate SHOULD run in the dedicated `gates` rail before tests
  - it MUST remain deterministic and rerun-no-diff

Usage (repo root):
- `composer no-skeleton-mode-presets-default:gate`

---

### No skeleton modules default gate

Id: `tool.no_skeleton_modules_default_gate` \
Entrypoint: `composer no-skeleton-modules-default:gate` \
Category: repo policy / guard \
Outputs:
- none (exits non-zero on violations; emits deterministic diagnostics)

Determinism:

| Mode / flags | Determinism   | Notes                                                                           |
|--------------|---------------|---------------------------------------------------------------------------------|
| default      | deterministic | Deterministic check for forbidden default skeleton module-selection files only. |

Notes:
- Purpose: forbids shipping parallel default module-selection files in the skeleton:
  - `packages/applications/skeleton/config/modules.php`
  - `packages/applications/skeleton/apps/*/config/modules.php`
- Canonical policy:
  - module selection is kernel-owned
  - it is resolved only via preset files + composer metadata
  - skeleton module-selection files are app-level overrides only and MUST NOT be present by default
- Output policy:
  - violation: line 1 is stable code `CORETSIA_NO_SKELETON_MODULES_DEFAULT_FORBIDDEN`
  - diagnostics are `<repo-relative-path>: forbidden-default-modules-config`, sorted deterministically
  - unexpected gate failure: line 1 is stable code `CORETSIA_NO_SKELETON_MODULES_DEFAULT_GATE_FAILED`
- Implementation detail: `@php tools/gates/no_skeleton_modules_default_gate.php`
- CI/rails policy:
  - this gate SHOULD run in the dedicated `gates` rail before tests
  - it MUST remain deterministic and rerun-no-diff

Usage (repo root):
- `composer no-skeleton-modules-default:gate`

---

### Contracts-only ports gate

Id: `tool.contracts_only_ports_gate` \
Entrypoint: `composer contracts-only-ports:gate` \
Category: repo policy / guard \
Outputs:
- none (exits non-zero on violations; emits deterministic diagnostics)

Determinism:

| Mode / flags | Determinism   | Notes                                                                                                  |
|--------------|---------------|--------------------------------------------------------------------------------------------------------|
| default      | deterministic | Deterministic scan of the `src/` roots of all products discovered by `WorkspacePackageCatalog::all()`. |

Notes:
- Purpose: forbids declaring canonical public ports outside the owner package:
  - allowed owner scope: `packages/core/contracts/src/**`
  - forbidden outside owner scope:
    - files named `*PortInterface.php`
    - paths under `src/**/Port/**`
- Deterministic scan scope:
  - PHP source files under the `src/` roots of all products discovered by `WorkspacePackageCatalog::all()`
  - the `core/contracts` product is the canonical public-port owner and its `src/` tree is exempt from forbidden-port reporting
- Exclusions:
  - `**/tests/**`
  - `**/fixtures/**`
  - `**/vendor/**`
- Output policy:
  - first line is stable code: `CORETSIA_CONTRACTS_ONLY_PORTS_FORBIDDEN`
  - next lines are repo-relative diagnostics in the form:
    - `<path>: <reason>`
  - diagnostics are sorted by `strcmp`
- Fixed reason tokens:
  - `forbidden-public-port-interface`
  - `forbidden-public-port-namespace`
- Unexpected gate/scanner failure: line 1 is stable code `CORETSIA_CONTRACTS_ONLY_PORTS_GATE_FAILED`.
- Implementation detail: `@php tools/gates/contracts_only_ports_gate.php`

Usage (repo root):
- `composer contracts-only-ports:gate`

---

### Reserved tags gate

Id: `tool.reserved_tags_registry_gate` \
Entrypoint: `composer reserved-tags:gate` \
Category: repo policy / guard \
Outputs:
- none on success
- deterministic diagnostics on reserved DI tag registry drift

Determinism:

| Mode / flags                                                | Determinism   | Notes                                                                                                  |
|-------------------------------------------------------------|---------------|--------------------------------------------------------------------------------------------------------|
| `composer reserved-tags:gate`                               | deterministic | Deterministic scan; on failure emits minimal stable diagnostics lines.                                 |
| `composer reserved-tags:gate -- --root=<fixture-repo-root>` | deterministic | Test/fixture repository-root override; the replacement root must satisfy canonical repository markers. |

Notes:
- Purpose: validates the centralized Coretsia-reserved DI tag identifier model.
- The canonical code-level registry is:
  - `Coretsia\Foundation\Tag\ReservedTags`
  - file: `packages/core/foundation/src/Tag/ReservedTags.php`
- `ReservedTags` owns reserved DI tag identifier strings only.
- Product source scanning uses the `src/` roots of all products discovered by `WorkspacePackageCatalog::all()`.
- `--root=<repo-root>` replaces the repository context for integration/fixture testing; it is not a scan-subtree selector.
- Runtime semantics, metadata schema, discovery, ordering, dispatch, validation, and consumer behavior remain owned by the semantic owner packages declared in `docs/ssot/tags.md`.
- Enforces the reserved tag registry policy:
  - `docs/ssot/tags.md` must contain a parseable reserved tag registry;
  - every reserved tag from `docs/ssot/tags.md` must have a matching public constant in `ReservedTags`;
  - each `ReservedTags` constant value must exactly equal the canonical tag string;
  - `ReservedTags` must not expose extra public tag-like constants outside the SSoT registry;
  - discovered product source must not define `src/Provider/Tags.php`;
  - discovered product source must not define package-local mirror constants for Coretsia-reserved DI tags;
  - discovered product source must not define local constants that alias `ReservedTags::*`.
- Output policy:
  - first line is stable code: `CORETSIA_RESERVED_TAGS_REGISTRY_DRIFT`
  - next lines are repo-root-relative violating paths + short reason tokens sorted by `strcmp`
- Scan-failure policy:
  - first line is stable code: `CORETSIA_RESERVED_TAGS_REGISTRY_GATE_FAILED`
  - no exception messages, stack traces, absolute paths, raw source snippets, secrets, or environment-specific diagnostics are emitted
- Implementation detail: `@php tools/gates/reserved_tags_registry_gate.php`
- CI/rails policy: `composer gates` MUST execute this gate through the named composer script, not by raw PHP path.

Usage (repo root):
- `composer reserved-tags:gate`
- `composer reserved-tags:gate -- --root=<fixture-repo-root>`

---

### System route table gate

Id: `tool.system_route_table_gate` \
Entrypoint: `composer system-route-table:gate` \
Category: repo policy / guard \
Outputs:
- none on success
- deterministic diagnostics on system-route registry drift or gate failure

Determinism:

| Mode / flags                                                     | Determinism   | Notes                                                                                                  |
|------------------------------------------------------------------|---------------|--------------------------------------------------------------------------------------------------------|
| `composer system-route-table:gate`                               | deterministic | Validates the canonical system-route declarations, normative SSoT registry, and version baseline.      |
| `composer system-route-table:gate -- --root=<fixture-repo-root>` | deterministic | Test/fixture repository-root override; the replacement root must satisfy canonical repository markers. |

Notes:
- Purpose: enforces local consistency of the canonical system-route declaration registry and version baseline according to `docs/ssot/system-route-table.md`.
- The canonical code-level registry is:
  - `Coretsia\Foundation\Routing\SystemRouteTable`
  - file: `packages/core/foundation/src/Routing/SystemRouteTable.php`
- The committed version baseline is `tools/config/system-route-table.json`.
- Registry versioning and released snapshot immutability are governed by `docs/ssot/system-route-table.md`.
- `--root=<fixture-repo-root>` replaces the repository context for integration/fixture testing; it is not a scan-subtree selector.
  - the replacement root must contain `composer.json`, `packages/`, and `tools/`;
  - the registry source, normative SSoT, and version baseline are resolved within the selected repository;
  - only one non-empty `--root=` argument is permitted;
  - malformed, repeated, empty, or unsupported arguments are rejected.
- Enforces the system-route registry policy:
  - canonical PHP registry declaration shape, field types, ownership identifiers, path grammar, uniqueness, non-overlap, and ordering;
  - mandatory liveness and development-only reservation invariants;
  - exactly one normative `System Route Registry (MUST)` section with the declared schema version and canonical registry table;
  - semantic equality between the PHP declarations, normative SSoT registry, and latest baseline snapshot;
  - canonical baseline serialization, contiguous registry versions, and semantic changes between adjacent snapshots.
- Repository review enforces released historical snapshot immutability. Historical verification requires comparison with an independently trusted repository revision and rejects replacement, removal, or reordering of released snapshots.
- The gate validates local registry and baseline consistency only. It does not independently establish released historical immutability or depend on Composer package versions, Git tags, runtime state, or package discovery.
- Exit codes and output policy:
  - exit code `0`: successful validation with empty stdout and stderr;
  - exit code `1`: registry drift or gate failure;
  - on policy drift, the first stderr line is `CORETSIA_SYSTEM_ROUTE_TABLE_DRIFT`, followed by repository-root-relative violating paths and short reason tokens sorted by `strcmp`;
  - repository selection, file inspection, syntax parsing, and argument failures emit `CORETSIA_SYSTEM_ROUTE_TABLE_GATE_FAILED`;
  - shared tooling bootstrap diagnostics remain authoritative for bootstrap failures;
  - no exception messages, stack traces, absolute paths, raw source snippets, rejected field values, or environment-specific diagnostics are emitted.
- The gate is read-only: it inspects registry source without executing it and does not rewrite the PHP registry, SSoT document, version baseline, or fixture files.
- Implementation detail: `@php tools/gates/system_route_table_gate.php`
- CI/rails policy: `composer gates` MUST execute this gate immediately after `composer reserved-tags:gate` through the named composer script, not by raw PHP path.

Usage (repo root):
- `composer system-route-table:gate`
- `composer system-route-table:gate -- --root=<fixture-repo-root>`

---

### Observability naming gate

Id: `tool.observability_naming_gate` \
Entrypoint: `composer observability-naming:gate` \
Category: repo policy / guard \
Outputs:
- none (exits non-zero on observability naming / label policy violations)

Determinism:

| Mode / flags                                         | Determinism   | Notes                                                                                          |
|------------------------------------------------------|---------------|------------------------------------------------------------------------------------------------|
| default                                              | deterministic | Deterministic scan; on failure emits minimal stable diagnostics lines.                         |
| `composer observability-naming:gate -- --path=<dir>` | deterministic | Narrows source scanning to canonical product `src/` roots selected by the repo-contained path. |

Notes:
- Purpose: enforces the canonical observability metric/span naming and global label allowlist policy from `docs/ssot/observability.md`.
- Default scan scope:
  - PHP source files under the `src/` roots of all products discovered by `WorkspacePackageCatalog::all()`
- Excluded paths:
  - `**/tests/**`
  - `**/fixtures/**`
  - `**/vendor/**`
- `--path=<dir>` policy:
  - path MUST resolve inside the repository root
  - the selector only narrows the canonical product `src/` roots through `GateRuntime::selectScanRoots()`
  - an unrelated repository directory selects no product source files
- Enforces at minimum:
  - metric names follow the canonical SSoT shape, for example `http.request_total` and `http.request_duration_ms`
  - span-name literals recognized in span-name positions follow the canonical dot-separated span-name shape
  - metric / label / attribute keys are limited to the SSoT allowlist:
    - `method`
    - `status`
    - `driver`
    - `operation`
    - `table`
    - `outcome`
  - forbidden label keys fail deterministically:
    - `field`
    - `path`
    - `property`
    - `request_id`
    - `correlation_id`
    - `tenant_id`
    - `user_id`
- Output policy:
  - first line is stable code: `CORETSIA_OBSERVABILITY_NAMING_DRIFT`
  - next lines are repo-relative paths with fixed reason tokens, sorted by `strcmp`
  - unexpected gate/scanner failure: line 1 is stable code `CORETSIA_OBSERVABILITY_NAMING_GATE_FAILED`
- Implementation detail: `@php tools/gates/observability_naming_gate.php`
- CI/rails policy: `composer gates` SHOULD execute this gate with the other Phase 1 tooling gates.

Usage (repo root):
- `composer observability-naming:gate`
- `composer observability-naming:gate -- --path=packages/core`

---

### Observability span naming gate

Id: `tool.observability_span_naming_gate` \
Entrypoint: `composer observability-span-naming:gate` \
Category: repo policy / guard \
Outputs:
- none on success
- exits non-zero on span naming policy violations
- emits deterministic diagnostics only through the canonical tooling output policy

Determinism:

| Mode / flags                                              | Determinism   | Notes                                                                                                  |
|-----------------------------------------------------------|---------------|--------------------------------------------------------------------------------------------------------|
| default                                                   | deterministic | Deterministic scan; on failure emits minimal stable diagnostics lines.                                 |
| `composer observability-span-naming:gate -- --path=<dir>` | deterministic | Narrows runtime source scanning to canonical product `src/` roots selected by the repo-contained path. |

Notes:
- Purpose: validates runtime span emissions against the canonical span naming policy from `docs/ssot/observability.md`.
- The gate is read-only and MUST NOT create, modify, or delete files.
- This gate is span-only.
- This gate complements `composer observability-naming:gate` and `composer observability-metric-catalog:gate`:
  - `observability-naming:gate` enforces generic observability naming and global observability label allowlist policy.
  - `observability-span-naming:gate` enforces `TracerPortInterface::startSpan(...)` and `TracerPortInterface::inSpan(...)` span name policy.
  - `observability-metric-catalog:gate` enforces `MeterPortInterface` metric catalog registration, meter method/type compatibility, and metric-specific label keys.
- Default scan scope:
  - PHP source files under the `src/` roots of all products discovered by `WorkspacePackageCatalog::all()`
- Excluded paths:
  - `**/docs/**`
  - `**/tests/**`
  - `**/tools/**`
  - `**/var/**`
  - `**/fixtures/**`
  - `**/vendor/**`
- `--path=<dir>` policy:
  - path MUST resolve inside the repository root
  - the selector only narrows canonical product `src/` roots through `GateRuntime::selectScanRoots()`
  - documentation policy validation still runs against `docs/ssot/observability.md`
- Enforces at minimum:
  - `docs/ssot/observability.md` contains a parseable canonical span naming policy
  - span names use shape `<domain>.<singular_operation>`
  - span operation segment is singular
  - runtime `TracerPortInterface::startSpan(...)` and `TracerPortInterface::inSpan(...)` span names follow canonical span naming policy
  - `TracerPortInterface::currentSpan()` is not validated because it does not accept or emit a span name
  - runtime span names are direct string literals or same-class private `const string` values accessed through `self::CONST`
  - malformed span names fail deterministically, for example:
    - `foundation..reset`
    - `foundation.reset.total`
  - plural span operation drift fails deterministically, for example:
    - `foundation.resets`
  - dynamic, computed, external, inherited, global, concatenated, or named-argument span emissions fail deterministically
- Span names are validated by span naming policy, not by the canonical metrics catalog.
- Span names MUST NOT be registered in the canonical metrics catalog.
- Metric catalog policy remains owned by `composer observability-metric-catalog:gate`.
- Output policy:
  - span naming drift / runtime span policy violation: line 1 is stable code `CORETSIA_OBSERVABILITY_SPAN_NAMING_DRIFT`
  - unexpected failure: line 1 is stable code `CORETSIA_OBSERVABILITY_SPAN_NAMING_GATE_FAILED`
  - diagnostics use repo-relative paths or `docs/ssot/observability.md` with fixed reason tokens
  - diagnostics are sorted by `strcmp`
  - if no violations exist, command exits 0 and prints nothing
- Implementation detail: `@php tools/gates/observability_span_naming_gate.php`
- CI/rails policy: `composer gates` SHOULD execute this gate immediately after `composer observability-naming:gate` and before `composer observability-metric-catalog:gate`.

Usage (repo root):
- `composer observability-span-naming:gate`
- `composer observability-span-naming:gate -- --path=packages/core`

---

### Observability metric catalog gate

Id: `tool.observability_metric_catalog_gate` \
Entrypoint: `composer observability-metric-catalog:gate` \
Category: repo policy / guard \
Outputs:
- none on success
- exits non-zero on canonical metrics catalog drift or runtime metric emission policy violations
- emits deterministic diagnostics only through the canonical tooling output policy

Determinism:

| Mode / flags                                                 | Determinism   | Notes                                                                                                  |
|--------------------------------------------------------------|---------------|--------------------------------------------------------------------------------------------------------|
| default                                                      | deterministic | Deterministic scan; on failure emits minimal stable diagnostics lines.                                 |
| `composer observability-metric-catalog:gate -- --path=<dir>` | deterministic | Narrows runtime source scanning to canonical product `src/` roots selected by the repo-contained path. |

Notes:
- Purpose: validates runtime metric emissions against the canonical metrics catalog and metric-specific label policy from `docs/ssot/observability.md`.
- The gate is read-only and MUST NOT create, modify, or delete files.
- This gate is metrics-only.
- This gate complements `composer observability-naming:gate` and `composer observability-span-naming:gate`:
  - `observability-naming:gate` enforces generic observability naming and global observability label allowlist policy.
  - `observability-span-naming:gate` enforces `TracerPortInterface::startSpan(...)` and `TracerPortInterface::inSpan(...)` span name policy.
  - `observability-metric-catalog:gate` enforces `MeterPortInterface` metric catalog registration, meter method/type compatibility, and metric-specific label keys.
- `MeterPortInterface` metric catalog membership, method/type compatibility, and metric-specific labels are validated by `composer observability-metric-catalog:gate`.
- Span names are validated by `composer observability-span-naming:gate`.
- Span names MUST NOT be registered in the canonical metrics catalog.
- Default scan scope:
  - PHP source files under the `src/` roots of all products discovered by `WorkspacePackageCatalog::all()`
- Excluded paths:
  - `**/docs/**`
  - `**/tests/**`
  - `**/tools/**`
  - `**/var/**`
  - `**/fixtures/**`
  - `**/vendor/**`
- `--path=<dir>` policy:
  - path MUST resolve inside the repository root
  - the selector only narrows canonical product `src/` roots through `GateRuntime::selectScanRoots()`
  - catalog and global-label policy validation still runs against `docs/ssot/observability.md`
- Enforces at minimum:
  - `docs/ssot/observability.md` contains a parseable `Canonical metrics catalog` section
  - catalog metric rows are unique
  - catalog metric type is exactly one of:
    - `counter`
    - `observe`
  - catalog labels are within the global label allowlist
  - runtime `MeterPortInterface::increment(...)` and `MeterPortInterface::observe(...)` metric names exist in the canonical catalog
  - runtime metric names are direct string literals or same-class private `const string` values accessed through `self::CONST`
  - `increment(...)` is used only with catalog `counter` metrics
  - `observe(...)` is used only with catalog `observe` metrics
  - emitted label keys match the metric-specific catalog row
  - label maps are omitted, direct array literals with string keys, or same-method local variables assigned before the meter call to resolvable array literals
  - dynamic, computed, external, inherited, global, concatenated, or named-argument meter emissions fail deterministically
- Output policy:
  - catalog drift / runtime metric policy violation: line 1 is stable code `CORETSIA_OBSERVABILITY_METRIC_CATALOG_DRIFT`
  - unexpected failure: line 1 is stable code `CORETSIA_OBSERVABILITY_METRIC_CATALOG_GATE_FAILED`
  - diagnostics use repo-relative paths or `docs/ssot/observability.md` with fixed reason tokens
  - diagnostics are sorted by `strcmp`
  - if no violations exist, command exits 0 and prints nothing
- Implementation detail: `@php tools/gates/observability_metric_catalog_gate.php`
- CI/rails policy: `composer gates` SHOULD execute this gate immediately after `composer observability-span-naming:gate`.

Usage (repo root):
- `composer observability-metric-catalog:gate`
- `composer observability-metric-catalog:gate -- --path=packages/core`

---

### Artifact header/schema gate

Id: `tool.artifact_header_schema_gate` \
Entrypoint: `composer artifact-header-schema:gate` \
Category: repo policy / guard \
Outputs:
- none (exits non-zero on artifact envelope/header/schema violations; emits deterministic diagnostics)

Determinism:

| Mode / flags | Determinism   | Notes                                                                  |
|--------------|---------------|------------------------------------------------------------------------|
| default      | deterministic | Deterministic scan; on failure emits minimal stable diagnostics lines. |

Notes:
- Purpose: validates generated artifacts against the canonical artifact envelope and header schema from `docs/ssot/artifacts.md`.
- Enforced baseline:
  - top-level envelope MUST be exactly `{ "_meta", "payload" }`
  - required `_meta` fields are `name`, `schemaVersion`, `fingerprint`, `generator`
  - artifact `name` and `schemaVersion` MUST match the canonical artifact registry
  - generated artifacts MUST NOT contain timestamps, absolute paths, or environment-specific bytes
  - JSON artifacts and PHP artifacts returning arrays are both supported
- Candidate generated-artifact roots:
  - repo-level: `var/`, `generated/`, `artifacts/`, `.generated/`, `.artifacts/`
  - per discovered product: `var/`, `generated/`, `artifacts/`, `.generated/`, `.artifacts/`, `build/generated/`, `build/artifacts/`
- Product roots are derived from `WorkspacePackageCatalog::all()`; package locations are not reconstructed from a fixed layer/slug path shape.
- Temporal artifact-materialization policy:
  - registry rows alone do not require an artifact file to exist yet
  - if no matching generated artifact file exists, the gate behaves as a deterministic no-op
  - if a matching generated artifact file exists, malformed envelope/header/schema fails deterministically
- Output policy:
  - first line is stable code: `CORETSIA_ARTIFACT_HEADER_SCHEMA_DRIFT`
  - next lines are normalized repo-relative paths plus fixed reason tokens sorted by `strcmp`
  - unexpected gate/scanner failure: line 1 is stable code `CORETSIA_ARTIFACT_HEADER_SCHEMA_GATE_FAILED`
- Implementation detail: `@php tools/gates/artifact_header_schema_gate.php`
- `composer gates` MUST execute this gate as part of the tooling rails chain.

Usage (repo root):
- `composer artifact-header-schema:gate`

---

### Cross-cutting contract gate

Id: `tool.cross_cutting_contract_gate` \
Entrypoint: `composer cross-cutting-contract:gate` \
Category: repo policy / guard \
Outputs:
- none on success
- deterministic diagnostics on cross-cutting contract policy violations

Determinism:

| Mode / flags | Determinism   | Notes                                                                  |
|--------------|---------------|------------------------------------------------------------------------|
| default      | deterministic | Deterministic scan; on failure emits minimal stable diagnostics lines. |

Notes:
- Purpose: enforces cross-cutting Kernel/Foundation/Contracts boundary invariants once the required owner-package evidence exists.
- Scan scope:
  - type/resettable analysis scans `src/` roots of all products discovered by `WorkspacePackageCatalog::all()`
  - service-tag and context-boundary analysis scans both `src/` and `config/` roots of all discovered products
- Enforced baseline:
  - services tagged as `kernel.stateful` MUST implement `Coretsia\Contracts\Runtime\ResetInterface`
  - services tagged as `kernel.stateful` MUST also be discoverable through the effective Foundation reset discovery tag
  - default effective Foundation reset discovery tag is `kernel.reset`
  - if `foundation.reset.tag` config evidence exists, that configured value is the effective Foundation reset discovery tag
  - the gate MUST NOT hardcode only `kernel.reset` when custom `foundation.reset.tag` evidence is present
  - if either `core/contracts` or `core/foundation` is not discovered, the gate behaves as a deterministic no-op
  - if `core/contracts/src/Runtime/ResetInterface.php` or `core/foundation/src/Tag/ReservedTags.php` is not present, the gate behaves as a deterministic no-op
  - public `Coretsia\Contracts\Context\ContextKeys` evidence does not activate forbidden-usage reporting by itself
- Foundation reset tag evidence:
  - canonical default: `kernel.reset`
  - optional config evidence path: `packages/core/foundation/config/foundation.php`
  - optional config key namespace: `foundation.reset.tag`
  - the config file MUST return the `foundation` subtree, so the file-level shape is:
    - `['reset' => ['tag' => '<tag-name>']]`
  - custom tag values MUST follow canonical reserved tag naming syntax:
    - `^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)*$`
- Additional enforcement:
  - direct `Coretsia\Foundation\Context\ContextStore` usage is forbidden outside explicit owner boundaries
  - public `Coretsia\Contracts\Context\ContextKeys` usage is allowed across runtime/platform packages as stable key vocabulary
  - `Coretsia\Foundation\Context\ContextKeys` references are forbidden and reported deterministically
- Context boundary enforcement:
  - `Coretsia\Contracts\Context\ContextKeys` defines public context key identifiers only
  - importing `Coretsia\Contracts\Context\ContextKeys` or receiving `Coretsia\Contracts\Context\ContextWriterInterface` does not grant write ownership over context values
  - mutable context storage ownership remains guarded through `Coretsia\Foundation\Context\ContextStore`
  - outside the concrete symbol's declaring file, direct `ContextStore` usage is allowed only in `packages/core/foundation/src/Provider/FoundationServiceProvider.php` as the subject of `new ContextStore(...)` or a `ContextStore::class` reference
  - Kernel, HTTP, Routing, and other runtime consumers outside Foundation MUST use `ContextWriterInterface` for authorized mutations and `ContextAccessorInterface` for permitted reads, without concrete store dependencies or downcasting
  - both ports alias one shared Foundation-owned `ContextStore`; semantic key ownership, structural validation, and reset ownership remain governed by `docs/ssot/context-store.md` and `docs/ssot/context-keys.md`
  - `RequestIdPolicy` reads back only `REQUEST_ID` through `ContextAccessorInterface` solely for final-response identity verification
  - `CompiledRouter` sets and removes only `PATH_TEMPLATE` through `ContextWriterInterface`
  - the gate guards direct concrete symbol usage; semantic key ownership is a separate runtime contract, not an authorization mechanism provided by this gate
- Output policy:
  - first line is stable code: `CORETSIA_CROSS_CUTTING_CONTRACT_DRIFT`
  - next lines are repo-relative paths plus fixed reason tokens sorted by byte-order `strcmp`
  - diagnostics MUST NOT include absolute paths, raw config payloads, secrets, source snippets, or environment-specific values
  - unexpected gate/scanner failure: line 1 is stable code `CORETSIA_CROSS_CUTTING_CONTRACT_GATE_FAILED`
- Fixed reason tokens:
  - `kernel-tags-drift`
  - `foundation-reset-tag-invalid`
  - `kernel-stateful-service-missing-reset-tag`
  - `kernel-stateful-service-class-unresolved`
  - `kernel-stateful-service-not-resettable`
  - `forbidden-context-store-usage`
  - `forbidden-context-keys-usage`
- Reason token notes:
  - `forbidden-context-store-usage` applies to unauthorized direct `Coretsia\Foundation\Context\ContextStore` usage
  - `forbidden-context-keys-usage` applies to forbidden `Coretsia\Foundation\Context\ContextKeys` references
  - `forbidden-context-keys-usage` MUST NOT be emitted for valid `Coretsia\Contracts\Context\ContextKeys` usage
- Implementation detail: `@php tools/gates/cross_cutting_contract_gate.php`
- `composer gates` MUST execute this gate as part of the tooling rails chain.

Usage (repo root):
- `composer cross-cutting-contract:gate`

---

### Kernel public API gate

Id: `tool.kernel_public_api_gate` \
Entrypoint: `composer kernel-public-api:gate` \
Category: repo policy / guard \
Outputs:
- none (exits non-zero on kernel public API surface violations; emits deterministic diagnostics)

Determinism:

| Mode / flags | Determinism   | Notes                                                                  |
|--------------|---------------|------------------------------------------------------------------------|
| default      | deterministic | Deterministic scan; on failure emits minimal stable diagnostics lines. |

Notes:
- Purpose: enforces the canonical `core/kernel` public API surface once the owner public-surface evidence exists.
- Activation and public API evidence policy:
  - if the `core/kernel` product is not discovered by `WorkspacePackageCatalog`, the gate behaves as a deterministic no-op
  - once `core/kernel` is discovered, a missing `src/` directory is a policy violation
  - once `core/kernel` is discovered, missing public-surface evidence is a policy violation
  - an existing `src/` tree with no declared class/interface/trait/enum symbols is a policy violation
  - once source and evidence exist, the gate validates the complete non-internal `core/kernel` type surface
- Evidence sources include explicit kernel public API docs/config and public API contract-test evidence, for example:
  - `packages/core/kernel/PUBLIC_API.md`
  - `packages/core/kernel/public-api.md`
  - `packages/core/kernel/public_api.md`
  - `packages/core/kernel/public-api.json`
  - `packages/core/kernel/public_api.json`
  - `packages/core/kernel/public-api.php`
  - `packages/core/kernel/public_api.php`
  - `packages/core/kernel/docs/PUBLIC_API.md`
  - `packages/core/kernel/docs/public-api.md`
  - `packages/core/kernel/docs/public_api.md`
  - `docs/ssot/kernel-public-api.md`
  - `docs/ssot/kernel_public_api.md`
  - `docs/architecture/kernel-public-api.md`
  - `docs/architecture/kernel_public_api.md`
  - `packages/core/kernel/tests/**/*PublicApi*.php`
  - `packages/core/kernel/tests/**/*PublicAPI*.php`
  - `packages/core/kernel/tests/**/*PublicSurface*.php`
  - `packages/core/kernel/tests/**/*ApiSurface*.php`
  - `packages/core/kernel/tests/**/*KernelPublic*.php`
- Enforced baseline once evidence exists:
  - public `core/kernel/src` symbols MUST be listed in the public API evidence
  - symbols listed in public API evidence MUST resolve to declared types under `core/kernel/src`
  - symbols listed as public API MUST NOT be internal
  - internal symbols are detected through `@internal` docblocks or `Internal` / `internal` path segments
- Output policy:
  - first line is stable code: `CORETSIA_KERNEL_PUBLIC_API_DRIFT`
  - next lines are normalized repo-relative paths plus fixed reason tokens sorted by `strcmp`
  - unexpected gate/scanner failure: line 1 is stable code `CORETSIA_KERNEL_PUBLIC_API_GATE_FAILED`
- Fixed reason tokens:
  - `kernel-public-api-source-missing`
  - `kernel-public-api-evidence-missing`
  - `kernel-public-api-source-empty`
  - `kernel-public-api-evidence-empty`
  - `kernel-public-api-symbol-internal-listed`
  - `kernel-public-api-symbol-unlisted`
- Missing evidence symbols are reported as `kernel-public-api-symbol-missing:<fqcn>`.
- Implementation detail: `@php tools/gates/kernel_public_api_gate.php`
- This gate is a standalone rail; optional phpstan/static-analysis rules MAY exist later only as supplemental enforcement, not as a replacement for this command.
- `composer gates` MUST execute this gate as part of the tooling rails chain.

Usage (repo root):
- `composer kernel-public-api:gate`

---

### No runtime tooling artifacts gate

Id: `tool.no_runtime_tooling_artifacts_gate` \
Entrypoint: `composer no-runtime-tooling-artifacts:gate` \
Category: repo policy / runtime purity guard \
Outputs:
- none on success
- exits non-zero on runtime tooling artifact violations
- emits deterministic diagnostics only through the canonical tooling output policy

Determinism:

| Mode / flags                                 | Determinism   | Notes                                                                               |
|----------------------------------------------|---------------|-------------------------------------------------------------------------------------|
| `composer no-runtime-tooling-artifacts:gate` | deterministic | Read-only; scans `src/` and `config/` roots of all non-`devtools` layered products. |

Notes:
- Purpose: prevents runtime packages from importing, requiring, executing, or reading repository tooling code or tooling-generated architecture artifacts.
- This is a runtime-purity gate, not a second architecture dependency brain.
- It complements deptrac because deptrac catches namespace/class dependencies, while this gate catches string-path reads, require/include paths, shell invocations, and accidental runtime consumption of tooling artifacts.
- Default scan scope:
  - `src/` and `config/` roots of all products returned by `WorkspacePackageCatalog::layeredPackages()`
  - products in the `devtools` layer are excluded
  - special distributions `packages/framework` and `packages/applications/skeleton` are outside this gate
- Excluded paths:
  - `packages/devtools/**`
  - `**/tests/**`
  - `**/fixtures/**`
  - `**/vendor/**`
  - `tools/**` as scan input
- Forbidden evidence:
  - namespace imports or references to `Coretsia\Tools\`
  - namespace imports or references to `Coretsia\Devtools\`
  - composer/package references to devtools packages
  - runtime path reads/includes/execs involving `tools/`
  - runtime reads of `var/arch`
  - shell command strings that execute tooling paths from runtime code
- Allowed evidence:
  - docs-only mentions outside scan scope
  - tests/fixtures mentions outside runtime scan scope
  - CI/tooling code under `tools/**`
  - generated architecture artifacts consumed by CI/tooling jobs only
  - PHP comments and PHPDoc are removed before tooling-path detection and therefore do not count as runtime dependency evidence
- Output policy:
  - violation: line 1 is stable code `CORETSIA_RUNTIME_TOOLING_ARTIFACTS_VIOLATION`
  - scanner/internal failure: line 1 is stable code `CORETSIA_RUNTIME_TOOLING_ARTIFACTS_GATE_FAILED`
  - diagnostics are repo-relative
  - diagnostics are sorted by byte-order `strcmp`
  - diagnostics MUST NOT include source snippets, raw file contents, absolute paths, secrets, environment values, headers, or tokens
- Fixed reason tokens:
  - `runtime-imports-tools`
  - `runtime-imports-devtools`
  - `runtime-references-devtools-package`
  - `runtime-reads-repository-tools`
  - `runtime-executes-tooling-path`
  - `runtime-reads-architecture-artifact`
- Deterministic no-op policy:
  - if no runtime package scan roots exist, the gate exits 0 and prints nothing
- Non-goals:
  - MUST NOT duplicate deptrac layer rules
  - MUST NOT parse `docs/architecture/DEPENDENCIES.md`
- Implementation detail: `@php tools/gates/no_runtime_tooling_artifacts_gate.php`
- Aggregate rail integration:
  - `composer gates` invokes this gate after `composer repo:text:gate`
  - `composer gates` invokes this gate before `composer package-compliance:gate`
  - this gate SHOULD run before package tests in CI

Usage (repo root):
- `composer no-runtime-tooling-artifacts:gate`

---

### Deptrac config and Composer-edge consistency check

Id: `tool.arch_deptrac_check` \
Entrypoint: `composer arch:deptrac:check` \
Category: architecture / guard / CI rail \
Outputs:
- none on success
- deterministic error code and diagnostics on failure
- MUST NOT update tracked generated files
- MUST NOT materialize graph artifacts; graph generation is owned by `composer arch:deptrac:generate`

Determinism:

| Mode / flags                  | Determinism   | Notes                                                   |
|-------------------------------|---------------|---------------------------------------------------------|
| `composer arch:deptrac:check` | deterministic | Pure check; MUST be rerun-no-diff w.r.t. tracked files. |

Notes:
- Purpose: checks that canonical Deptrac generated files are up to date and validates internal Composer require edges against the canonical SSoT dependency table.
- Checked tracked outputs:
  - `tools/testing/deptrac.yaml`
  - `tools/testing/deptrac.allowlist.yaml`
- Reads dependency policy from:
  - `docs/architecture/DEPENDENCIES.md`
- Package discovery:
  - uses `WorkspacePackageCatalog::layeredPackages()`
  - special distributions `packages/framework` and `packages/applications/skeleton` are excluded
  - Composer identity comes from each package `composer.json.name`
  - architecture policy identity uses the catalog package id `<layer>/<slug>`
- Internal Composer dependency policy:
  - only runtime `require` entries whose package names start with `coretsia/` are considered
  - external vendor packages are out of scope
  - every mapped internal production Composer dependency MUST be allowed by the source package’s direct `depends_on` cell in `docs/architecture/DEPENDENCIES.md`
  - internal package self-requires are forbidden
  - unknown internal `coretsia/*` package names fail deterministically
  - diagnostics use package ids, deterministic reason tokens, and deterministic error codes
  - diagnostics MUST NOT include absolute paths, raw Composer JSON, source code, filesystem layout, exception messages, or stack traces
- Generated config analyzes package `src/` roots only.
- Allowlist policy:
  - may exclude tests, fixtures, vendor, or tooling-only paths
  - MUST NOT exclude `packages/**/src/**`
- This command is part of the `composer arch` aggregate rail.
- Implementation detail: `@php tools/build/deptrac_generate.php --check`
- Failure output policy:
  - drift: line 1 is stable code `CORETSIA_DEPTRAC_OUT_OF_DATE`
  - missing dependency policy: line 1 starts with stable code `CORETSIA_DEPTRAC_SSOT_RULESET_MISSING`
  - cycle detected: line 1 starts with stable code `CORETSIA_DEPTRAC_CYCLE_DETECTED`
  - invalid allowlist: line 1 starts with stable code `CORETSIA_DEPTRAC_ALLOWLIST_INVALID`
  - Composer edge missing from SSoT: line 1 starts with stable code `CORETSIA_DEPTRAC_COMPOSER_EDGE_NOT_IN_SSOT`
  - unexpected failure: line 1 starts with stable code `CORETSIA_DEPTRAC_GENERATE_FAILED`

Usage (repo root):
- `composer arch:deptrac:check`

---

### Deptrac config and graph generator

Id: `tool.arch_deptrac_generate` \
Entrypoint: `composer arch:deptrac:generate` \
Category: architecture / generator / CI artifact materialization \
Outputs:
- `tools/testing/deptrac.yaml`
- `tools/testing/deptrac.allowlist.yaml` *(created if missing)*
- `var/arch/deptrac_graph.dot` *(gitignored / CI artifact)*
- `var/arch/deptrac_graph.svg` *(gitignored / CI artifact)*
- `var/arch/deptrac_graph.html` *(gitignored / CI artifact)*

Determinism:

| Mode / flags                       | Determinism   | Notes                                                                |
|------------------------------------|---------------|----------------------------------------------------------------------|
| `composer arch:deptrac:generate`   | deterministic | Generates Deptrac config, allowlist if missing, and graph artifacts. |

Notes:
- Purpose: materializes canonical Deptrac architecture outputs from repository SSoT data.
- Reads dependency policy from:
  - `docs/architecture/DEPENDENCIES.md`
- Package discovery:
  - uses `WorkspacePackageCatalog::layeredPackages()`
  - special distributions `packages/framework` and `packages/applications/skeleton` are excluded
  - Composer identity comes from each package `composer.json.name`
  - architecture policy identity uses the catalog package id `<layer>/<slug>`
- Generated config analyzes package `src/` roots only.
- Exclusions are controlled by:
  - `tools/testing/deptrac.allowlist.yaml`
- Allowlist policy:
  - may exclude tests, fixtures, vendor, or tooling-only paths
  - MUST NOT exclude `packages/**/src/**`
- Graph artifacts are generated for CI upload / architecture inspection only.
- This command is not part of the `composer arch` aggregate rail because it is mutating/materializing.
- CI MAY run this command separately in the `arch` job to upload Deptrac graph artifacts.
- It MUST remain deterministic and rerun-no-diff for the same repo state.
- Success output policy:
  - emits `OK`
  - when files change, additional lines contain the changed repo-relative output path or artifact directory
- Implementation detail: `@php tools/build/deptrac_generate.php --apply`
- Failure output policy:
  - missing dependency policy: line 1 starts with stable code `CORETSIA_DEPTRAC_SSOT_RULESET_MISSING`
  - cycle detected: line 1 starts with stable code `CORETSIA_DEPTRAC_CYCLE_DETECTED`
  - invalid allowlist: line 1 starts with stable code `CORETSIA_DEPTRAC_ALLOWLIST_INVALID`
  - unexpected failure: line 1 starts with stable code `CORETSIA_DEPTRAC_GENERATE_FAILED`

Usage (repo root):
- `composer arch:deptrac:generate`

---

### Deptrac architecture analysis

Id: `tool.arch_deptrac_analyze` \
Entrypoint: `composer arch:deptrac:analyze` \
Category: architecture / dependency analysis / CI rail \
Outputs:
- none on success
- native Deptrac diagnostics on violations/failure

Determinism:

| Mode / flags                      | Determinism   | Notes                                                      |
|-----------------------------------|---------------|------------------------------------------------------------|
| `composer arch:deptrac:analyze`   | deterministic | Runs Deptrac against the canonical generated config.       |

Notes:
- Purpose: runs Deptrac architecture analysis using the canonical generated config:
  - `tools/testing/deptrac.yaml`
- This command is part of the `composer arch` aggregate rail.
- This command depends on generated Deptrac config being up to date; CI SHOULD run `composer arch:deptrac:check` before this command.
- Composer-edge SSoT consistency is validated before this step by `composer arch:deptrac:check`; this command only runs native Deptrac analysis against the generated config.
- This is a third-party architecture analysis command, not a Coretsia policy gate.
  - It does NOT guarantee line 1 is a `CORETSIA_*` code.
  - Native Deptrac diagnostics are expected.
- Implementation detail: `@php vendor/bin/deptrac analyse --config-file=tools/testing/deptrac.yaml --no-cache`

Usage (repo root):
- `composer arch:deptrac:analyze`

---

### Quality aggregate rail

Id: `tool.quality` \
Entrypoint: `composer quality` \
Category: quality / aggregate rail \
Outputs:
- none directly
- delegates to quality tools, which may produce native diagnostics
- may create/update internal tool cache files, including:
  - `var/phpstan/**`

Determinism:

| Mode / flags       | Determinism   | Notes                                                                      |
|--------------------|---------------|----------------------------------------------------------------------------|
| `composer quality` | deterministic | Runs the canonical quality checks in stable order; writes no source files. |

Notes:
- Purpose: aggregate quality rail for code style and static analysis.
- Execution order is cemented:
  1) `composer cs:check`
  2) `composer phpstan`
- This command is an aggregate quality rail, not a Coretsia policy gate.
  - It does NOT guarantee line 1 is a `CORETSIA_*` code.
  - It preserves native diagnostics from the underlying tools.
- Implementation detail: aggregate `quality` script in `composer.json`
- CI/rails policy:
  - this command SHOULD run in CI after `composer gates`
  - this command SHOULD run before `composer test`
  - this command MUST use `cs:check`, not `cs:fix`
  - this command MUST NOT modify source files

Usage (repo root):
- `composer quality`

---

### Code style check

Id: `tool.cs_check` \
Entrypoint: `composer cs:check` \
Category: quality / code style \
Outputs:
- none on success
- tool diagnostics on failure
- may create/update internal tool cache files only if the underlying tool does so

Determinism:

| Mode / flags        | Determinism   | Notes                                                     |
|---------------------|---------------|-----------------------------------------------------------|
| `composer cs:check` | deterministic | Checks code style baseline; MUST NOT rewrite source code. |

Notes:
- Purpose: runs the canonical Coretsia code style baseline.
- Configuration SSoT:
  - `tools/cs/ecs.php`
- Scan scope is defined by the ECS config and currently includes:
  - `packages`
  - `tools`
- Exclusions are defined by `tools/cs/ecs.php`.
- This is a third-party quality command, not a Coretsia policy gate.
  - It does NOT guarantee line 1 is a `CORETSIA_*` code.
  - Native ECS diagnostics are expected.
- Implementation detail: `@php vendor/bin/ecs check --config=tools/cs/ecs.php`
- CI/rails policy:
  - this command SHOULD run in the `quality` rail
  - this command MAY run after gates and before tests
  - this command MUST NOT modify source files

Usage (repo root):
- `composer cs:check`

---

### Code style fixer

Id: `tool.cs_fix` \
Entrypoint: `composer cs:fix` \
Category: quality / code style / mutating fixer \
Outputs:
- may rewrite PHP source files in the configured ECS scan scope

Determinism:

| Mode / flags      | Determinism                | Notes                                         |
|-------------------|----------------------------|-----------------------------------------------|
| `composer cs:fix` | deterministic but mutating | Rewrites files according to the ECS baseline. |

Notes:
- Purpose: applies the canonical Coretsia code style baseline.
- Configuration SSoT:
  - `tools/cs/ecs.php`
- This command is intentionally mutating:
  - it MAY rewrite files under the configured ECS paths
  - it MUST NOT be used as a CI check command
- CI/rails policy:
  - CI MUST use `composer cs:check`, not `composer cs:fix`
  - `composer cs:fix` is a local developer command only
- This is a third-party quality command, not a Coretsia policy gate.
  - It does NOT guarantee line 1 is a `CORETSIA_*` code.
  - Native ECS diagnostics are expected.
- Implementation detail: `@php vendor/bin/ecs check --config=tools/cs/ecs.php --fix`

Usage (repo root):
- `composer cs:fix`

---

### Static analysis baseline

Id: `tool.phpstan` \
Entrypoint: `composer phpstan` \
Category: quality / static analysis \
Outputs:
- none on success
- native PHPStan diagnostics on failure
- internal PHPStan cache:
  - `var/phpstan/**`

Determinism:

| Mode / flags       | Determinism   | Notes                                              |
|--------------------|---------------|----------------------------------------------------|
| `composer phpstan` | deterministic | Runs the canonical Coretsia static analysis setup. |

Notes:
- Purpose: runs the canonical Coretsia static analysis baseline.
- Configuration SSoT:
  - `tools/phpstan/phpstan.neon`
- Analysis scope is defined by PHPStan config and currently starts from:
  - `packages`
  - `tools`
- Explicit analysis exclusions include:
  - package-local `vendor/**`
  - package-local `var/**`
  - package test trees under `packages/**/tests/**`
  - the repository tooling test tree `tools/tests/**`
  - configured tooling fixture paths
- PHPStan cache policy:
  - `var/phpstan/**` is internal tool cache
  - it is NOT a Coretsia generated artifact
  - artifact/schema gates MUST NOT treat PHPStan cache as generated artifact output
- This is a third-party quality command, not a Coretsia policy gate.
  - It does NOT guarantee line 1 is a `CORETSIA_*` code.
  - Native PHPStan diagnostics are expected.
- Implementation detail: `@php vendor/bin/phpstan analyse --configuration=tools/phpstan/phpstan.neon --memory-limit=1G`
- CI/rails policy:
  - this command SHOULD run in the `quality` rail
  - this command MAY run after gates and before tests
  - lock drift checks MUST still fail if dependency installation or tooling changes lock files

Usage (repo root):
- `composer phpstan`

---

### Coretsia application dependency sync plan

Id: `application.dependency_sync_plan` \
Entrypoint: `php coretsia plan` \
Category: application / dependency synchronization / planning \
Outputs:
- No project files are modified
- Emits one JSON document containing the resolved application installation plan
- Does not invoke Composer, modify package requirements, create runtime artifacts, or create recovery receipts/directories

Determinism:

| Mode / flags                 | Determinism   | Notes                                                                                   |
|------------------------------|---------------|-----------------------------------------------------------------------------------------|
| default                      | deterministic | Uses effective project membership, including Console, and persistent bootstrap policy   |
| `--preset=<target>=<preset>` | deterministic | Temporarily overrides the preset of one effective project target for read-only planning |

Notes:
- Purpose: calculate the physical Composer installation intent for the complete effective configuration-owned application set.
- This command belongs to the installed Coretsia Skeleton project, not the monorepo-root CLI.
- Execute from the Skeleton application root after the Kernel-only Composer installation; the normal `platform.cli` runtime is not required.
- The project-root `coretsia` launcher delegates directly to the canonical project-owned adapter `bin/dependency-sync.php` before normal CLI host boot.
- Equivalent direct invocation: `php bin/dependency-sync.php plan`.
- The operation is not registered in the normal `cli.command` catalog and does not create a Kernel UnitOfWork.
- Configured application membership comes from `activeTargets` in `config/app.php` or permitted `CORETSIA_BOOT_ACTIVE_TARGETS` environment sources.
- `BootstrapSourceSnapshot::effectiveActiveTargets()` uses `['web']` when configured membership is absent; an explicitly empty list is invalid.
- `BootstrapSourceSnapshot::effectiveProjectTargets()` additionally includes the mandatory Console source host. Configured installation planning resolves this complete effective project membership without modifying configured `activeTargets`.
- The `--target` option is not supported and fails with `INSTALLATION_INTENT_INVALID`.
- An optional `--preset=<target>=<preset>` must reference a target in the effective application set and affects only its read-only planning result.
- One BootstrapSourceSnapshot is reused for all targets. Each target independently resolves its effective preset, module selection, and required module closure through existing Kernel owners.
- The project-wide module union determines physical Composer installation intent, not global runtime module enablement.
- Successful `result` includes:
  - `applications`;
  - `effectivePresetsByTarget`;
  - `fixedPresetByTarget`;
  - `enabledModuleIdsByTarget`;
  - `excludedModuleIdsByTarget`;
  - `unionModuleIds`;
  - `desiredRootRequirements`.
- The result is deterministic for equivalent application configuration, installation catalog, and explicit input.
- Composer execution authorization flags are not accepted.
- Machine output uses `schemaVersion=1`, `status=ok`, `operation=plan`, and `result`.
- Failures use `schemaVersion=1`, `status=error`, a stable `code`, and bounded `context`.
- Exit-code policy:
  - `0`: installation plan resolved successfully;
  - `1`: invalid input, unavailable baseline, planning failure, or unexpected execution failure.

Usage (Skeleton application root):
- `php coretsia plan`
- `php coretsia plan --preset=web=enterprise`
- `php bin/dependency-sync.php plan`
- `php bin/dependency-sync.php plan --preset=web=enterprise`

---

### Coretsia application dependency sync review

Id: `application.dependency_sync_review` \
Entrypoint: `php coretsia review` \
Category: application / dependency synchronization / reconciliation review \
Outputs:
- No intentional modifications to `composer.json`, `composer.lock`, or `vendor/`
- Emits one JSON document describing the proposed managed Composer root reconciliation
- Does not execute Composer effects, create project synchronization locks, or create recovery receipts/directories

Determinism:

| Mode / flags                 | Determinism   | Notes                                                                           |
|------------------------------|---------------|---------------------------------------------------------------------------------|
| default                      | deterministic | Reviews reconciliation for the effective configuration-owned application set    |
| `--preset=<target>=<preset>` | deterministic | Reviews reconciliation with a temporary preset for one effective project target |

Notes:
- Purpose: inspect the proposed reconciliation between the effective configuration-owned installation plan and existing project Composer root requirements before authorizing changes.
- This command belongs to the installed Coretsia Skeleton project, not the monorepo-root CLI.
- Execute from the Skeleton application root after the Kernel-only Composer installation; the normal `platform.cli` runtime is not required.
- The project-root `coretsia` launcher delegates directly to the canonical project-owned adapter before normal CLI host boot.
- Equivalent direct invocation: `php bin/dependency-sync.php review`.
- The operation does not participate in the normal `cli.command` catalog or Kernel UnitOfWork lifecycle.
- Review uses the same canonical effective project membership as `plan`, including the mandatory Console source host.
- The `--target` option is not supported and fails with `INSTALLATION_INTENT_INVALID`.
- An optional `--preset=<target>=<preset>` must reference a target in the effective application set and is never persisted.
- Resolves the same independent target-local installation selections as `plan`, then evaluates managed Composer root reconciliation.
- DependencySync ownership is recorded under `extra.coretsia.dependencySync` using `managedRequire` and `lastAppliedRequire`.
- Only previously tracked DependencySync-managed Coretsia root requirements may be rewritten or removed by a subsequent apply.
- Untracked project-owned requirements are not silently claimed or replaced.
- Explicit non-Coretsia root requirements remain protected project state.
- Successful `result` includes:
  - `changed`, always `false` for review-only execution;
  - `managedRequireWrites`;
  - `managedRequireRemovals`;
  - `preservedSatisfiers`;
  - `composerUpdateScope`;
  - `plan`, containing the resolved installation plan.
- Review does not execute Composer dependency updates, repair installed vendor state, or perform fresh installed-state verification.
- Apply-only effect authorization flags are rejected.
- Machine output uses `schemaVersion=1`, `status=ok`, `operation=review`, and `result`.
- Failures use `schemaVersion=1`, `status=error`, a stable `code`, and bounded `context`.
- Exit-code policy:
  - `0`: installation plan and reconciliation review completed successfully;
  - `1`: invalid input, ownership conflict, invalid project state, or unexpected execution failure.

Usage (Skeleton application root):
- `php coretsia review`
- `php coretsia review --preset=web=enterprise`
- `php bin/dependency-sync.php review`
- `php bin/dependency-sync.php review --preset=web=enterprise`

---

### Coretsia application dependency sync apply

Id: `application.dependency_sync_apply` \
Entrypoint: `php coretsia apply` \
Category: application / dependency synchronization / Composer effects \
Outputs:
- May update application `composer.json`, including managed Coretsia root requirements and the `extra.coretsia.dependencySync` ownership marker
- May update `composer.lock` and installed dependencies under `vendor/`
- Uses `var/locks/dependency-sync.lock` for exclusive synchronization
- May create recovery material under `var/dependency-sync/recovery/<recoveryReceiptId>/` during effectful execution
- Emits one JSON document containing the synchronization result

Determinism:

| Mode / flags                 | Determinism      | Notes                                                                        |
|------------------------------|------------------|------------------------------------------------------------------------------|
| default                      | NONDETERMINISTIC | Applies the complete effective configuration-owned installation intent       |
| `--allow-composer-scripts`   | NONDETERMINISTIC | Explicitly permits Composer scripts during authorized effects                |
| `--allow-composer-plugins`   | NONDETERMINISTIC | Explicitly permits Composer plugins during authorized effects                |
| `--allow-broad-update`       | NONDETERMINISTIC | Authorizes a full Composer update only when the applicable state requires it |
| `--allow-repair`             | NONDETERMINISTIC | Authorizes Composer install repair for incomplete installed vendor state     |

Notes:
- Purpose: explicitly reconcile DependencySync-managed Coretsia root requirements and synchronize the complete effective configuration-owned Composer installation when necessary.
- This command belongs to the installed Coretsia Skeleton project, not the monorepo-root CLI.
- Execute from the Skeleton application root after the Kernel-only Composer installation; the normal `platform.cli` runtime is not required.
- The project-root `coretsia` launcher delegates directly to the canonical project-owned adapter before normal CLI host boot.
- Equivalent direct invocation: `php bin/dependency-sync.php apply`.
- The operation is not a normal `cli.command` service and does not participate in the Kernel UnitOfWork lifecycle.
- Apply uses the same canonical effective project membership as `plan` and `review`, including mandatory Console composition independently of explicitly configured Console membership.
- `--target` and `--preset` are both forbidden for apply and fail with `INSTALLATION_INTENT_INVALID` before Composer effects.
- Apply uses persistent effective bootstrap presets and module overrides. Temporary fixed presets are not accepted even when they match configuration.
- Under the project lock, a configuration-driven replan re-resolves the full application set and canonical installation-relevant bootstrap identity before Composer effects.
- Only `apply` is authorized to execute Composer dependency effects.
- Composer execution supports native Windows and POSIX PHP environments without requiring a particular interactive shell.
- On Windows, Composer executable discovery supports native executables, standard Composer launchers with sibling PHP scripts, and directly discoverable `.phar` or `.php` files.
- Composer execution uses exact argv without shell fallback according to [Application Dependency Sync SSoT](../ssot/application-dependency-sync.md).
- Composer scripts and plugins are disabled by default unless separately authorized through `--allow-composer-scripts` or `--allow-composer-plugins`.
- `--allow-broad-update` does not automatically widen a healthy constrained update.
- `--allow-repair` permits repair only for incomplete installed vendor state, not arbitrary module-plan or metadata divergence.
- The reconciled project-wide module union determines physical Composer dependencies; each application target retains its independent runtime ModulePlan.
- DependencySync may rewrite or remove only Coretsia root requirements tracked by its ownership marker.
- Explicit non-Coretsia root requirements and their protected lock and installed identities must remain unchanged.
- Before Composer effects, synchronization validates project state and acquires an exclusive nonblocking project lock.
- After an effectful Composer operation, the resulting lock and installed vendor state are verified in a fresh PHP process, which independently re-resolves effective project membership and bootstrap installation identity and verifies one installed ModulePlan for every effective project target.
- A repeated synchronization from a fresh PHP process is a stable no-op when effective installation-relevant bootstrap configuration, managed Composer requirements, lock/vendor state, and every effective project target's installed ModulePlan already match.
- Composer effects are not transactionally atomic across `composer.json`, `composer.lock`, and `vendor/`.
- Recovery storage at `var/dependency-sync/recovery/<recoveryReceiptId>/` is created lazily only after locked planning, state admission, protected-root validation, and verification preflight establish that an effectful Composer operation is required.
- `plan`, `review`, preflight-determined no-op `apply`, and failures before recovery material becomes necessary MUST NOT create recovery receipts or recovery directories.
- Before the first candidate manifest mutation or Composer process startup, the receipt stores the exact original `composer.json` bytes and, when present, the exact original `composer.lock` bytes. Required snapshot persistence must complete before either effect begins.
- A failure before Composer startup does not by itself authorize receipt deletion. The current operation may discard its own receipt only after the existing publication contract proves the manifest was not changed or after `restorePreComposerState()` successfully restores and verifies the original state.
- If Composer has started and its effects or any required post-effect verification fail, the operation reports `RECOVERY_REQUIRED` and retains the receipt. The current-operation context contains `recoveryReceiptId` and `causeCode`; DependencySync does not claim transactional rollback of `composer.json`, `composer.lock`, and `vendor/`.
- A later ordinary effectful `apply` is rejected while retained recovery evidence exists; its admission context contains `recoveryReceiptId` only. It does not discard the receipt or reconstruct the original failure cause from receipt metadata.
- Recovery receipt identity collisions MUST fail without modifying or deleting pre-existing recovery material. Unsafe or incomplete recovery storage, and required receipt persistence, inspection, or discard failures, use `RECOVERY_STORAGE_FAILED`.
- Successful effectful synchronization discards its receipt only after Composer effects, resulting manifest/lock validation, and fresh-process installed verification have all succeeded. A required receipt-discard failure remains `RECOVERY_STORAGE_FAILED`, not clean success.
- After successful owned receipt deletion, bounded non-recursive pruning MAY remove only empty non-symlink `var/dependency-sync/recovery` and then `var/dependency-sync` directories under the existing exclusive project lock. It MUST NOT remove `var/`, the persistent lock, other receipts, unrelated entries, symlinked paths, or paths outside the application root. Optional pruning failure does not change a successfully verified apply result.
- Read-only `plan`, `review`, and fresh-process verification MUST NOT perform recovery cleanup. A successful no-op `apply` MAY prune already-existing empty owned recovery parents but MUST NOT create recovery material.
- Successful `result` includes:
  - `changed`, indicating whether synchronization performed a change;
  - `managedRequireWrites`;
  - `managedRequireRemovals`;
  - `preservedSatisfiers`;
  - `composerUpdateScope`;
  - `plan`, containing the approved installation plan.
- Machine output uses `schemaVersion=1`, `status=ok`, `operation=apply`, and `result`.
- Failures use `schemaVersion=1`, `status=error`, a stable `code`, and bounded `context`.
- Exit-code policy:
  - `0`: synchronization completed successfully or the installed state was already valid;
  - `1`: invalid input, policy violation, Composer failure, verification failure, recovery-required state, or unexpected execution failure.
- Composer effects and environment-dependent dependency resolution make effectful execution unsuitable for deterministic rerun-no-diff CI workflows.
- Full ownership, execution, verification, and recovery rules are defined in `docs/ssot/application-dependency-sync.md`.

Usage (Skeleton application root):
- `php coretsia apply`
- `php coretsia apply --allow-repair`
- `php coretsia apply --allow-composer-scripts --allow-composer-plugins`
- `php coretsia apply --allow-broad-update`
- `php bin/dependency-sync.php apply`

---

### Consumer-project HTTP development server

Id: `application.http_serve` \
Entrypoint: `composer serve` (installed consumer application root) \
Category: application / HTTP / development serving \
Outputs:
- The serving launcher does not create or modify project files or runtime artifacts; requests handled by the application retain their own runtime side effects.
- Runs one directly owned PHP development-server child in the foreground until supported orderly termination or an unexpected child exit.
- Child stdout and stderr are redirected to the platform null device; the command does not forward PHP server diagnostics.

Determinism:

| Mode / flags                 | Determinism      | Notes                                                                                          |
|------------------------------|------------------|------------------------------------------------------------------------------------------------|
| default and accepted options | NONDETERMINISTIC | Listener availability, process lifetime, and served requests depend on the current host state. |

Notes:
- This is a Composer script declared by `packages/applications/skeleton/composer.json`; it is not a script in the monorepo-root `composer.json` and is not a repository CI rail.
- Execute it from the installed consumer application root after the Skeleton project has been installed with Composer.
- Composer first invokes `Composer\Config::disableProcessTimeout`, so the foreground server is not terminated by Composer's inherited process timeout.
- The script resolves the consumer root from its own location and serves the selected target's `apps/<target>/public` directory through that directory's `index.php` front controller.
- Accepted options use exact `--name=value` syntax; positional values, `--name value`, unknown options, duplicate options, empty values, and malformed values fail:
  - `--target`: defaults to `web`; accepts `web` or `api`.
  - `--host`: defaults to `127.0.0.1`; accepts `localhost` or `127.0.0.1`, both of which normalize to `127.0.0.1`.
  - `--port`: defaults to `8080`; accepts an ASCII decimal integer in the range `1..65535`.
- No `--timeout` option is accepted.
- The listener is restricted to loopback. No public bind address or production process-supervisor mode is supported.
- Before starting the child, the script verifies the selected docroot and front controller are readable, required native process/socket functions are available, and the requested port does not already accept a TCP connection. This TCP preflight sends no HTTP request or application payload. The child performs the final bind; a bind race or unexpected child exit remains a failure.
- The child is started directly without an intermediary shell. During supported orderly termination, cleanup is limited to that owned child and uses bounded termination escalation; an unrelated listener is never terminated.
- The command does not install or synchronize dependencies, invoke DependencySync, run a workflow, compile configuration, compile routes, or publish artifact generations. The selected target must already be prepared for successful application requests.
- Success produces no tool-owned stdout or stderr and returns `0` after orderly termination. Composer may still print its normal script prelude.
- Failure returns `1`, writes only the fixed safe token `http-serve-failed` to stderr, and emits no tool-owned stdout. The token does not distinguish the underlying cause. Check the target docroot and entrypoint, option syntax and ranges, loopback port availability, and availability of `proc_open`, `proc_get_status`, `proc_terminate`, `proc_close`, `hrtime`, `usleep`, and `stream_socket_client`.
- This development server is not a production process supervisor.

Usage (Skeleton application root):
- `composer serve`
- `composer serve -- --target=web`
- `composer serve -- --target=api --host=localhost --port=8081`

---

### Consumer-project HTTP smoke check

Id: `application.http_smoke` \
Entrypoint: `composer smoke:http` (installed consumer application root) \
Category: application / HTTP / development verification \
Outputs:
- none (read-only check of an already running consumer development server)
- Does not start, supervise, restart, or terminate a server.
- Does not modify project files or runtime artifacts.

Determinism:

| Mode / flags                 | Determinism      | Notes                                                                                                          |
|------------------------------|------------------|----------------------------------------------------------------------------------------------------------------|
| default and accepted options | NONDETERMINISTIC | The result depends on the server currently reachable at the selected loopback port and its `/_alive` response. |

Notes:
- This is a Composer script declared by `packages/applications/skeleton/composer.json`; it is not a script in the monorepo-root `composer.json` and is not a repository CI rail.
- Execute it from the installed consumer application root. It verifies an already running server and never starts or owns that server's lifecycle.
- Accepted options use exact `--name=value` syntax; positional values, `--name value`, unknown options, duplicate options, empty values, and malformed values fail:
  - `--target`: defaults to `web`; accepts `web` or `api`.
  - `--host`: defaults to `127.0.0.1`; accepts `localhost` or `127.0.0.1`, both of which normalize to `127.0.0.1`.
  - `--port`: defaults to `8080`; accepts an ASCII decimal integer in the range `1..65535`.
  - `--timeout`: defaults to `5` seconds; accepts an ASCII decimal integer in the range `1..60` seconds.
- The command sends one `GET /_alive` request to the normalized loopback host and selected port. It requires a final HTTP `200`, exactly one `Content-Type: text/plain; charset=utf-8` header, exactly one `Cache-Control: no-store` header, and the exact five-byte `ALIVE` body followed by EOF. An optional `Content-Length` header is accepted when its decimal value is `5`; duplicate instances of the checked headers fail. Other syntactically valid response headers are ignored.
- The `--target` value is validated as the intended `web` or `api` context but does not authenticate which application target is serving that endpoint. The check does not request `/`, prove home-route dispatch, verify the shipped `Hello Coretsia` response, or independently inspect/report the server's HTTP factory bindings; it observes only the liveness response.
- PHP `allow_url_fopen` and the `http` stream wrapper must be available to the command.
- The command does not install or synchronize dependencies, invoke DependencySync, run a workflow, compile configuration, compile routes, or publish artifact generations.
- Success emits no tool-owned stdout or stderr and returns `0`. Composer may still print its normal script prelude.
- Failure returns `1`, writes only the fixed safe token `http-smoke-failed` to stderr, and emits no tool-owned stdout. The token does not distinguish invalid options, an unavailable endpoint, a timeout, unavailable PHP stream support, or an unexpected response. Check that the server is running on the same loopback port and that `/_alive` returns the expected response.

Usage (Skeleton application root):
- `composer smoke:http`
- `composer smoke:http -- --target=web`
- `composer smoke:http -- --target=api --host=localhost --port=8081 --timeout=10`

---

### Coretsia CLI help

Id: `cli.help` \
Entrypoint: `php coretsia help` \
Category: CLI / built-in \
Outputs:
- none (emits deterministic descriptor-driven help records through `OutputInterface`; final console rendering is owned by the CLI output pipeline)

Determinism:

| Mode / flags                  | Determinism   | Notes                                                                        |
|-------------------------------|---------------|------------------------------------------------------------------------------|
| `php coretsia`                | deterministic | Missing command fails with `CORETSIA_CLI_INPUT_INVALID: cli-command-missing` |
| `php coretsia help`           | deterministic | Renders visible command descriptors from the tag-backed catalog              |
| `php coretsia help <command>` | deterministic | Renders the selected command descriptor, including arguments and options     |

Notes:
- Purpose: provide deterministic descriptor-driven help through the canonical CLI source operations host.
- Bootstrap policy:
  - `help` follows normal CLI dispatch through `CliHostBootstrap`, `CommandCatalog`, and one Kernel UnitOfWork.
  - `help` MUST NOT bypass the Kernel operations host.
  - `doctor` remains the only ultra-early command allowed to bypass normal catalog dispatch.
- No-command policy:
  - `php coretsia` does not implicitly dispatch to `help`.
  - Missing command input fails deterministically with `CORETSIA_CLI_INPUT_INVALID`, reason `cli-command-missing`, and exit code `1`.
- Unknown-command policy:
  - An unknown top-level command fails with `CORETSIA_CLI_INPUT_INVALID`, reason `cli-command-unknown`, and exit code `1`.
  - `CliApplication` obtains best-effort command-name suggestions exclusively through `SmartSuggestor`.
  - Suggestions are derived only from visible command names in the final `CommandCatalog`.
  - Suggestion calculation is limited to syntactically valid ASCII command names of at most 128 bytes.
  - At most three suggestions are returned in deterministic distance and catalog order.
  - When available, suggestions are appended as one JSON-like record containing `suggestions: list<string>`.
  - Suggestion failures MUST NOT change the canonical error code, reason, exit code, or safe error-rendering behavior.
  - Suggestions pass through the existing final formatter and shared redaction boundary.
  - Unknown subjects passed to `help` use the existing `CommandCatalog::require()` error path; they do not trigger top-level command-name suggestions.
- General help policy:
  - `help` renders visible descriptors in canonical TagRegistry order.
  - Command names, groups, summaries, and static scope originate from validated `cli.command` metadata.
  - General help exposes `group`, `name`, `summary`, `scope`, `targets`, `selector`, and `owner` for each visible available command.
  - `targets` contains the normalized effective target-string list; `owner` contains the canonical module ID or `application`, derived from trusted composition evidence.
  - Hidden commands are excluded from general help.
  - Command services MUST NOT be instantiated solely to render general help.
- Known-subject policy:
  - `help help`, `help list`, `help workflow:list`, and `help workflow:run` render their canonical built-in command descriptors.
  - `help <known-command>` renders the selected available descriptor's name, group, summary, arguments, options, scope, effective targets, selector, and owner.
  - A command omitted from the available catalog cannot be discovered through command-specific help.
  - Explicit help for an available hidden command remains supported.
  - Command-specific help does not infer or select an execution target.
  - Command-specific help MUST NOT resolve or instantiate the described command service.
  - `help <unknown-command>` fails deterministically with `CORETSIA_CLI_INPUT_INVALID`, reason `cli-command-unknown`, and exit code `1`.
  - More than one positional command argument fails descriptor-driven structural validation.
- Output policy:
  - `HelpCommand` emits structured records only through `OutputInterface`.
  - Final JSON, table, or plain rendering follows the effective CLI-global format and color policy.
  - JSON and plain projections preserve effective target lists and selector values, including empty lists and null selectors.
  - Table presentation renders target applicability and selector requirements explicitly without changing the descriptor's execution semantics.
  - The canonical output pipeline applies shared redaction before rendering.
  - No direct stdout/stderr writes are permitted in command code.
- Entrypoint topology:
  - repo-root `coretsia` is the single canonical monorepo user-facing wrapper;
  - the wrapper delegates directly to `packages/platform/cli/bin/coretsia`;
  - the packaged CLI delegates post-autoload orchestration to `src/Bootstrap/Entrypoint/cli.php`;
  - the installed Skeleton launcher delegates normal CLI commands through the Composer-generated `vendor/bin/coretsia` proxy; `plan`, `review`, and `apply` are dispatched separately through `bin/dependency-sync.php`;

Usage (repo root):
- `php coretsia help`
- `php coretsia help help`
- `php coretsia help list`
- `php coretsia help <command>`

Usage (Skeleton application root, when the described commands are available):
- `php coretsia help --format=json`
- `php coretsia help config:compile --format=table`
- `php coretsia help routes:compile --format=plain`
- `php coretsia help maintenance:enable`
- `php coretsia help worker:start`

---

### Coretsia CLI list

Id: `cli.list` \
Entrypoint: `php coretsia list [--target=<target>]` \
Category: CLI / built-in \
Outputs:
- none (emits a deterministic grouped command catalog through `OutputInterface`; final console rendering is owned by the CLI output pipeline)

Determinism:

| Mode / flags                | Determinism   | Notes                                                                                    |
|-----------------------------|---------------|------------------------------------------------------------------------------------------|
| `php coretsia list`         | deterministic | Renders all visible available command descriptors in deterministic groups                |
| `--target=<target>`         | deterministic | Filters visible commands by effective applicability to the requested project target      |
| `--format=json`             | deterministic | Renders the catalog through the canonical `coretsia.cli-output@1` JSON envelope          |
| `--format=table`            | deterministic | Renders grouped command descriptors and applicability through the shared table formatter |
| `--format=plain`            | deterministic | Renders the same structured catalog through the shared plain formatter                   |
| `php coretsia list <extra>` | deterministic | Rejects unsupported positional arguments through descriptor-driven validation            |

Notes:
- Prints a deterministic tag-backed command catalog:
  - built-ins: `doctor`, `help`, `list`, `workflow:list`, `workflow:run`, and the six Kernel operation commands;
  - plus available commands contributed by admitted native, enabled, installed-project, and application-owned providers through the canonical `cli.command` DI tag.
- Discovery policy:
  - `CommandCatalog` is the single source of command descriptors.
  - Commands are discovered through Foundation `TagRegistry`.
  - Catalog applicability is calculated from validated static command scope and the trusted canonical Console availability context.
  - Catalog construction does not require the runtime containers of other project targets to be booted.
  - `ListCommand` MUST NOT read a config-based command registry or synthesize built-in command names locally.
  - Catalog construction and listing MUST NOT instantiate unrelated command services.
- Presentation policy:
  - Hidden commands are excluded.
  - Commands are grouped by descriptor group metadata.
  - Canonical descriptor order is preserved within each group.
  - Grouping MUST NOT mutate, re-sort, or re-dedupe the underlying `CommandCatalog`.
  - Each grouped command entry contains exactly `name`, `summary`, `scope`, `targets`, `selector`, and `owner`.
  - `targets` is the effective target-string list, not the static target-record representation used by command metadata.
  - `selector` is the declared execution-target option name or `null`; `owner` is the canonical module ID or `application`.
  - Unfiltered listing includes all visible available commands.
  - Filtered listing includes only commands whose effective target list contains the requested target.
  - Project-scope commands always expose `targets: []` and appear only in unfiltered listings.
  - Descriptors retain their complete effective target lists even when displayed by a target-filtered listing.
  - The canonical output pipeline handles JSON, table, or plain formatting and shared redaction.
  - Table output renders target lists as comma-separated target names or `[]`, explicit selectors as `--<selector> (required)`, fixed-target selectors as `fixed`, and other null selectors as `none`.
  - JSON preserves the canonical structured values. Plain output renders the same structured payload using stable JSON-like representation without the outer JSON command envelope.
  - Example for a fresh Web-only Micro Skeleton without additional modules, application commands, or command presentation overrides:
    - Unfiltered listing contains all 16 visible available commands.
    - Web-filtered listing contains the six Kernel Ops commands and the two Routing commands.
    - Console-filtered listing contains the six Kernel Ops commands.
    - `config:compile` exposes target scope, effective targets `['console', 'web']`, selector `target`, and owner `platform.cli`.
    - `routes:compile` exposes target scope, effective targets `['web']`, selector `app`, and owner `platform.routing`.
    - `maintenance:enable` exposes project scope, empty effective targets `[]`, selector `null`, and owner `platform.http`.
    - Web-filtered listing retains both target-scoped entries with their complete effective target lists and omits the project-scoped entry.
    - Table output renders the corresponding selectors as `--target (required)`, `--app (required)`, and `none`.
    - JSON and plain projections preserve the same structured descriptor values, including the command name and summary.
    - JSON exposes the Routing command entries under `data.records[0].payload.groups.routes`; plain exposes them under `groups.routes` without the outer command envelope.
    - Neither projection exposes command service IDs, provider classes, or raw registration metadata.
- Input policy:
  - `ARGUMENTS = []`.
  - The only command-specific option is the optional, non-repeatable `--target=<target>` presentation filter. A value is required when the option is supplied.
  - The filter must select `api`, `console`, `web`, or `worker` within effective project membership. Unknown or unavailable filter targets fail with `CORETSIA_CLI_INPUT_INVALID`, reason `cli-target-invalid`.
  - `list --target` does not select an execution destination, change the Console host, filter physical package installation, or boot the selected target.
  - Additional positional arguments and undeclared command options fail through `CommandInputValidator`.
  - CLI-global `--format` and `--color` options remain separate from command-facing input.
- Runtime policy:
  - `list` follows normal CLI dispatch through `CliHostBootstrap` and one Kernel UnitOfWork.
  - The source operations host MUST complete successfully before command dispatch.
  - Generated application runtime artifacts are not required.
  - Successful listing exits with code `0`.
- Output MUST be produced via `OutputInterface` only (no direct stdout/stderr in command code).
- Entrypoint topology:
  - repo-root `php coretsia list` is the canonical monorepo invocation;
  - root `coretsia` delegates directly to `packages/platform/cli/bin/coretsia`;
  - the packaged CLI uses `src/Bootstrap/Entrypoint/cli.php` for post-autoload orchestration;
  - an installed Skeleton delegates through the Composer-generated `vendor/bin/coretsia` proxy;

Usage (repo root):
- `php coretsia list`

Usage (Skeleton application root, with applicable project targets):
- `php coretsia list`
- `php coretsia list --format=json`
- `php coretsia list --target=web`
- `php coretsia list --target=web --format=json`
- `php coretsia list --target=web --format=table`
- `php coretsia list --target=console --format=plain`
- `php coretsia list --target=worker` when Worker belongs to effective project membership.

---

### Coretsia CLI workflow list

Id: `cli.workflow_list` \
Entrypoint: `php coretsia workflow:list` \
Category: CLI / workflows / discovery \
Outputs:
- none (emits a deterministic list of admitted workflow names and summaries through `OutputInterface`)
- Does not execute workflow steps or modify runtime artifacts

Determinism:

| Mode / flags                 | Determinism   | Notes                                                                                 |
|------------------------------|---------------|---------------------------------------------------------------------------------------|
| `php coretsia workflow:list` | deterministic | Lists admitted workflow definitions in canonical byte-order name order                |
| `--format=json`              | deterministic | Renders workflow metadata through the canonical `coretsia.cli-output@1` JSON envelope |
| `--format=table`             | deterministic | Renders workflow metadata through the shared table formatter                          |
| `--format=plain`             | deterministic | Renders workflow metadata through the shared plain formatter                          |

Notes:
- Purpose: discover configured CLI workflows without executing their steps.
- Configuration ownership:
  - Workflow definitions originate exclusively from the validated `cli.workflows.definitions` configuration map.
  - The packaged `platform.cli` default for `cli.workflows.definitions` remains empty; application-owned definitions are supplied through the selected target's effective CLI configuration.
  - The shipped Skeleton supplies `prepare-web` and `prepare-api` in `apps/console/config/cli.php`. These definitions belong to the Console target configuration and are loaded through the authoritative Console Phase B configuration.
  - The normal Console workflow catalog does not scan Web or API target-local configuration for workflow definitions. Definitions placed only in `apps/web/config/cli.php` or `apps/api/config/cli.php` are not discovered by the Console catalog.
  - `prepare-web` and `prepare-api` are workflow definition names, not independent `cli.command` entries; they are invoked through the existing `workflow:run` command.
  - `WorkflowSchema` performs canonical normalization and deep structural validation.
  - `WorkflowCatalog` admits each complete normalized workflow against the final available tag-backed `CommandCatalog` and the shared normalized input-validation boundary.
  - Workflow definitions are not discovered through filesystem scanning, command reflection, or a separate command registry.
- Discovery policy:
  - `WorkflowCatalog` is resolved lazily when `workflow:list` is dispatched.
  - `WorkflowSchema::normalize()` validates the complete configured definition map. Invalid deep definition structure fails closed for workflow catalog construction.
  - Each successfully normalized workflow is independently admitted against the final available command catalog.
  - A workflow containing an unavailable command, an unavailable execution target, a prohibited composite-command reference, or structurally invalid step input is omitted from the available workflow list.
  - Workflow-local rejection does not prevent listing unrelated admitted workflows.
  - Every admitted workflow contains only available normal commands with valid normalized step inputs and effective target applicability.
  - Catalog admission uses `CommandInputValidator::normalizeForWorkflow()` without resolving or instantiating referenced command services.
  - Explicit lookup of a rejected workflow retains its canonical failure code and reason.
  - Unexpected catalog construction failures remain fail-closed.
- Presentation policy:
  - Workflows are listed in canonical byte-order `strcmp` name order.
  - Each entry contains exactly the validated workflow `name` and `summary`.
  - Step definitions, arguments, option values, service IDs, and configuration payloads are not included.
  - An empty definitions map or a normalized map containing no admitted workflows produces an empty workflow list.
  - Output is emitted as one JSON-like record containing the `workflows` list.
  - Final formatting and sensitive-data redaction are owned by the existing `OutputFormatter`.
- Input policy:
  - `ARGUMENTS = []` and `OPTIONS = []`.
  - Additional positional arguments and undeclared command options fail through `CommandInputValidator`.
  - CLI-global `--format` and `--color` options remain separate from command-facing input.
- Runtime policy:
  - `workflow:list` is a normal tagged `CommandInterface` implementation.
  - Execution follows `CliHostBootstrap` and requires successful Console source-operations host bootstrap.
  - The command executes within exactly one Kernel CLI UnitOfWork.
  - No workflow step is dispatched and no nested UnitOfWork is created.
  - Successful listing exits with code `0`.
  - Complete-map normalization failures and unexpected execution failures follow the existing safe CLI exception boundary with exit code `1`.
  - Workflow-local admission failures do not change the successful list exit code or suppress unrelated available workflows.
- Output MUST be produced through `OutputInterface` only, without direct stdout or stderr writes.

Usage (repo root):
- `php coretsia workflow:list`
- `php coretsia workflow:list --format=table`
- `php coretsia workflow:list --format=json`
- `php coretsia workflow:list --format=plain`

Usage (Skeleton application root):
- `php coretsia workflow:list`

---

### Coretsia CLI workflow run

Id: `cli.workflow_run` \
Entrypoint: `php coretsia workflow:run <workflow>` \
Category: CLI / workflows / composite execution \
Outputs:
- Emits one completed workflow result through `OutputInterface`, containing the workflow name, outcome, exit code, and ordered executed-step results
- May create or modify runtime artifacts or application state only through the existing commands executed as workflow steps
- Does not introduce workflow-owned persistence, replay records, output transcripts, or additional generated artifacts

Determinism:

| Mode / flags                                                                          | Determinism            | Notes                                                                                            |
|---------------------------------------------------------------------------------------|------------------------|--------------------------------------------------------------------------------------------------|
| Workflow containing only deterministic steps with equivalent inputs and runtime state | deterministic          | Executes configured steps sequentially in declared order and returns ordered results             |
| Workflow containing state-dependent or nondeterministic steps                         | NONDETERMINISTIC       | Step results and side effects depend on the underlying commands and runtime state                |
| `--format=json`                                                                       | follows workflow steps | Preserves the canonical `coretsia.cli-output@1` envelope and completed workflow result structure |
| `--format=table` or `--format=plain`                                                  | follows workflow steps | Uses the shared formatters without changing step execution semantics                             |

Notes:
- Purpose: execute one configured CLI workflow as an ordered, fail-fast sequence of existing commands.
- Configuration ownership:
  - The required `<workflow>` argument identifies a definition under `cli.workflows.definitions`.
  - Each workflow contains a validated summary and a non-empty ordered step list.
  - Every step declares its command name, positional arguments, and command-owned options.
  - Workflow definitions MUST NOT contain executable callbacks, service IDs, command class names, shell fragments, environment interpolation, templates, loops, parallel branches, or retry policies.
  - Nested workflows and composite commands as workflow steps are forbidden.
- Resolution and validation policy:
  - `WorkflowCatalog` is resolved lazily when `workflow:run` is dispatched.
  - `WorkflowSchema::normalize()` validates and normalizes the complete configured workflow-definition map before catalog admission. A failure at this boundary rejects workflow catalog construction with `CORETSIA_CLI_WORKFLOW_DEFINITION_INVALID`, reason `workflow-definition-invalid`.
  - `WorkflowCatalog` independently admits each normalized workflow against the final available `CommandCatalog`, without resolving referenced command services.
  - Each step must reference an available normal command descriptor.
  - `WorkflowStepInputFactory` constructs structured step input, and `CommandInputValidator::normalizeForWorkflow()` validates normalized arguments, options, and effective target applicability during catalog admission.
  - Structurally valid input with unavailable target applicability returns `null` during workflow admission; structural validation failures retain their canonical CLI input-validation reason.
  - Every declared step is evaluated for admission. Structural failures take precedence over command or target unavailability; within each failure category, the first failure in declared step order is retained.
  - A rejected workflow is not included in `workflow:list`.
  - Explicit `workflow:run` of a rejected workflow fails through `WorkflowCatalog::require()` before executing any step or resolving any referenced command service.
  - An invalid or unknown workflow name fails with `CORETSIA_CLI_WORKFLOW_NOT_FOUND`, reason `workflow-not-found`, without exposing the requested name.
  - An unavailable command descriptor fails with `CORETSIA_CLI_WORKFLOW_DEFINITION_INVALID`, reason `workflow-command-unknown`.
  - A prohibited composite-command reference fails with `CORETSIA_CLI_WORKFLOW_DEFINITION_INVALID`, reason `workflow-command-composite`.
  - Structurally valid input selecting an unavailable target fails with `CORETSIA_CLI_INPUT_INVALID`, reason `cli-target-invalid`.
  - Other structurally invalid step inputs retain `CORETSIA_CLI_INPUT_INVALID` and their corresponding canonical input-validation reason.
  - For an admitted workflow, each executed step is normalized through `CommandInputValidator::normalize()` and validated at the common `CommandRunner` execution boundary before command service resolution and ordinary step execution.
  - Command-owner domain validation and authoritative Kernel destination admission remain the responsibility of their respective execution boundaries.
- Composite execution policy:
  - `workflow:run` is the only platform-owned composite CLI command supported by the CLI runtime.
  - It implements the internal `CompositeCommandInterface`, not the normal `CommandInterface`.
  - The composite command itself MUST NOT create an enclosing Kernel CLI UnitOfWork.
  - Each executed workflow step is dispatched through the existing `CommandRunner`.
  - Each admitted normal step that enters execution receives exactly one independent Kernel CLI UnitOfWork and a fresh invocation-local `CommandOutputBuffer`.
  - Workflow catalog admission and rejected step input do not create child-command UnitOfWork instances or child-command execution observations.
  - Command service resolution remains lazy and occurs through the existing normal `CommandRunner` execution boundary.
  - `WorkflowRunner` MUST NOT invoke Kernel lifecycle orchestration, command services, hooks, or reset handling directly.
- Execution policy:
  - Steps execute sequentially in their configured order.
  - A step returning exit code `0` allows execution to continue.
  - The first non-zero step exit code stops execution immediately.
  - The failed step and its completed output records remain part of the completed workflow result.
  - Subsequent steps are not executed and do not appear in the result.
  - A Throwable from a workflow step propagates through the existing CLI error boundary without producing a completed or partially rendered workflow result.
  - Workflow execution is not transactional across steps; previously completed command side effects are not rolled back.
  - No automatic retries, compensation, parallel execution, or continue-on-error behavior is supported.
- Result policy:
  - A completed workflow produces exactly one top-level JSON-like output record.
  - The result contains:
    - `workflow`: canonical workflow name;
    - `outcome`: `success` or `failure`;
    - `exit_code`: completed workflow exit code;
    - `steps`: ordered list of executed-step results.
  - Each step result contains:
    - `index`: zero-based original step index;
    - `command`: canonical executed command name;
    - `exit_code`: step exit code;
    - `records`: ordered child output records.
  - Child `text` and `error` records retain their canonical fields.
  - Child `json` records expose their normalized content under `data` rather than the internal `payload` key.
  - Workflow infrastructure does not add command arguments, option values, service IDs, timestamps, or execution-context identifiers to the result.
  - Final JSON-like normalization, redaction, and rendering use the existing shared CLI output pipeline.
  - Explicit `--format=json` preserves the canonical `coretsia.cli-output@1` outer envelope.
- Input policy:
  - Requires exactly one positional `<workflow>` argument.
  - `OPTIONS = []`; no command-specific options are supported.
  - `--mode` and `--preset` are not supported.
  - CLI-global `--format` and `--color` options remain available through the existing parser.
  - Kernel operation steps must declare their own required `target` option inside the workflow definition.
  - Workflow execution MUST NOT modify Kernel Bootstrap preset selection.
- Exit-code policy:
  - `0`: every executed step completed successfully.
  - `1..255`: the exact exit code of the first step that returned a non-zero result.
  - `1`: invalid input, workflow definition or lookup failure, propagated execution failure, or final CLI output failure.
  - A final output failure may replace the completed workflow process exit code with `1` but MUST NOT be represented as a rollback or a different workflow step result.
- Runtime policy:
  - Execution requires successful Console source-operations host bootstrap before composite dispatch.
  - Generated application runtime artifacts are not required merely to dispatch the workflow command.
  - Each workflow step retains its owning command's normal runtime, authorization, validation, observability, and side-effect semantics.
  - Workflows involving nondeterministic or mutating operations MUST NOT be assumed suitable for deterministic rerun-no-diff CI rails.
- Shipped Skeleton preparation workflows:
  - `prepare-web` and `prepare-api` are application-owned definitions supplied only by `apps/console/config/cli.php`; they are not package defaults or independent command registrations.
  - The definitions are loaded by the Console workflow catalog. The command execution target remains `console`; the step options explicitly select the Web or API operation target and do not change the workflow's command host.
  - Console receives mandatory `platform.cli` participation through its application-role policy. `config:compile` and `cache:verify` select effective project targets through their explicit `--target` options.
  - `routes:validate` and `routes:compile` are available through the admitted Routing Console contribution. The selected Web or API target must belong to effective project membership and enable `platform.routing` in its successfully resolved ModulePlan, subject to applicable Console owner exclusion admission. Routing runtime-module participation in Console is not required.
  - Each definition contains exactly four steps, with no positional arguments, in this order:
    - `prepare-web` executes `config:compile --target=web`; `prepare-api` executes `config:compile --target=api`.
    - `prepare-web` executes `routes:validate --app=web`; `prepare-api` executes `routes:validate --app=api`.
    - `prepare-web` executes `routes:compile --app=web`; `prepare-api` executes `routes:compile --app=api`.
    - `prepare-web` executes `cache:verify --target=web`; `prepare-api` executes `cache:verify --target=api`.
  - Kernel operations retain their command-owned `--target` option. Routing operations retain their command-owned `--app` option; the workflow definition MUST NOT translate one option into the other.
  - `config:compile` publishes the selected target's Kernel generation, `routes:validate` is read-only, `routes:compile` publishes the selected target's Routing artifact, and `cache:verify` is read-only. The workflow definition and step order are deterministic configuration; execution is state-dependent and mutates artifacts through the existing compile commands.
  - A `cache:verify` result of `dirty` or `invalid` is a completed verification step with exit code `2` or `3`; fail-fast workflow execution stops there and returns that exact first non-zero step code. A handled Kernel operation failure remains exit code `1`.
  - Workflow steps are not transactional. A later failure does not roll back a Kernel generation or Routing artifact already published by an earlier step.
  - These workflows do not run DependencySync or invoke Composer. The project-owned `plan`, `review`, and `apply` operations remain separate explicit consumer-project commands and must be completed as required to install the command-owning packages.
  - Consumers do not need to remove the shipped workflow definitions merely because a destination or command contribution is unavailable. The canonical workflow catalog omits the complete unavailable workflow without affecting unrelated admitted workflows.
  - A Console-only composition exposes neither HTTP preparation workflow. Under the default Micro composition, a Web-only application exposes `prepare-web`, an API-only application exposes `prepare-api`, and the default Skeleton membership exposes both.
  - Explicit Console exclusion of `platform.routing` prevents admission of its enabled command contribution and therefore prevents admission of the dependent preparation workflows.
  - Explicit execution of a rejected preparation workflow fails before its first step executes, using the retained canonical admission error.
  - Web and API target-local workflow definitions are not a substitute for the Console-owned definitions and are not discovered by the normal Console catalog.
- Output MUST be produced through `OutputInterface` only, without direct stdout, stderr, independent formatting, or additional redaction stages.
- Example workflow policy:
  - `verify` in the usage examples is an illustrative workflow name, not a built-in workflow.
  - The packaged default `cli.workflows.definitions` map is empty.
  - The `verify` workflow MUST be explicitly configured with a valid summary and non-empty ordered steps before it can be executed.
  - Attempting to run an unconfigured workflow fails with `CORETSIA_CLI_WORKFLOW_NOT_FOUND`, reason `workflow-not-found`, and exit code `1`.

Usage (repo root):
- `php coretsia workflow:run verify`
- `php coretsia workflow:run verify --format=table`
- `php coretsia workflow:run verify --format=json`
- `php coretsia workflow:run verify --format=plain`

Usage (Skeleton application root):
- `php coretsia workflow:run prepare-web`
- `php coretsia workflow:run prepare-api`
- `php coretsia workflow:run prepare-web --format=json`

---

### Coretsia CLI doctor

Id: `cli.doctor` \
Entrypoint: `php coretsia doctor` \
Category: CLI / built-in / bootstrap diagnostics \
Outputs:
- none (emits fixed, safe runtime capability checks through the ultra-early doctor output pipeline)

Determinism:

| Mode / flags                    | Determinism   | Notes                                                                                      |
|---------------------------------|---------------|--------------------------------------------------------------------------------------------|
| `php coretsia doctor`           | deterministic | Renders fixed human-readable diagnostics derived from the current PHP runtime capabilities |
| Additional arguments or options | deterministic | Rejects non-canonical doctor invocations through the fixed doctor diagnostic pipeline      |

Notes:
- Purpose: check minimal PHP and CLI runtime prerequisites without booting the Kernel operations host.
- `doctor` is the only built-in command allowed to bypass normal tag-backed dispatch.
- The ultra-early path:
  - starts after Composer autoload;
  - does not resolve the application root through the normal entrypoint resolver;
  - does not construct `CommandCatalog`, Kernel UnitOfWork, or the source operations container;
  - requires no generated runtime artifacts.
- Checks:
  - PHP version is at least 8.4;
  - PHP SAPI is `cli`;
  - JSON extension is available;
  - PCRE extension is available.
- `DoctorCommand` produces one internal JSON-like record containing exactly five boolean fields:
  - `cli_sapi`;
  - `json_available`;
  - `pcre_available`;
  - `php_supported`;
  - `ready`.
- `UltraEarlyDoctorRunner` validates the exact record shape and boolean value types before presentation.
- The validated boolean values are projected into fixed human-readable diagnostic lines:
  - `Coretsia CLI — Runtime diagnostics`;
  - `PHP >= 8.4:     OK|FAIL`;
  - `CLI SAPI:       OK|FAIL`;
  - `JSON extension: OK|FAIL`;
  - `PCRE extension: OK|FAIL`;
  - `Status: READY|NOT READY`.
- The displayed readiness status is derived exclusively from the validated `ready` value.
- The user-facing output is plain text, not the internal JSON-like diagnostic record.
- The projection uses fixed allowlisted labels and deterministic field order without introducing a separate output pipeline.
- Exit-code policy:
  - `0`: all capability checks pass;
  - `1`: at least one capability check fails or the invocation is invalid.
- Ultra-early doctor output is fixed `plain` format with color disabled.
- The output MUST NOT reveal absolute paths, raw environment values, loaded-extension inventories, command lines, or stack traces.
- The same `DoctorCommand` identity is also registered in the normal tag-backed catalog for `help` and `list`.

Usage (repo root):
- `php coretsia doctor`

---

### Coretsia CLI cache verify

Id: `cli.cache_verify` \
Entrypoint: `php coretsia cache:verify --target=<target>` \
Category: CLI / Kernel operations / cache verification \
Outputs:
- none (read-only verification; emits a safe Kernel-owned artifact verification result through `OutputInterface`)
- Does not create, compile, repair, or publish artifact generations

Determinism:

| Mode / flags        | Determinism   | Notes                                                                                                 |
|---------------------|---------------|-------------------------------------------------------------------------------------------------------|
| `--target=<target>` | deterministic | Verifies the current generation against expected inputs; result depends on the current artifact state |
| `--format=json`     | deterministic | Renders the structured verification result through the canonical JSON output pipeline                 |

Notes:
- Purpose: verify whether the current runtime artifact generation matches the expected configuration and declarative container graph.
- Requires `--target=web|api|console|worker`; the CLI MUST NOT infer the target.
- The explicitly selected target must belong to effective project membership, including the mandatory Console source host. Command applicability does not require successful non-Console module resolution; the requested operation retains its canonical Kernel-owned configuration, resolution, or artifact diagnostics.
- Delegates exclusively to `KernelOpsInterface::verifyCache()` through `KernelOpsRequestResolver`.
- Kernel recomputes the effective Bootstrap Phase A inputs, expected Phase B configuration, selected `ModulePlan`, declarative container graph, fingerprint input, generation identity, and expected artifact bytes in memory before locating and comparing the currently selected generation.
- Verification reuses the canonical configuration and `RuntimeContainerGraphCompiler` paths. It does not invoke `ArtifactCompiler`, compile or publish a new artifact generation, repair the current generation, or write expected artifact bytes.
- Configuration or container-graph failures raised while the dispatched Kernel verification operation recomputes the selected target's expected inputs are handled Kernel operation failures (exit code `1`), not cache-state classifications. Failure to bootstrap the Console CLI source host occurs before command dispatch and is reported by `CliHostBootstrap` as `CORETSIA_CLI_HOST_BOOT_FAILED`, reason `host-boot-failed`, and exit code `1`.
- Kernel owns expected generation calculation, current-generation resolution, artifact verification, and state classification.
- Returns a structured result containing:
  - `app_target`, `operation`, `outcome`, and the effective `preset` when available;
  - `data.state`: `clean`, `dirty`, or `invalid`;
  - `data.expected_generation_id` and nullable `data.current_generation_id`;
  - `data.artifacts`: four artifact verification summaries with names, basenames, statuses, bounded reasons, and byte counts.
- Exit-code policy:
  - `0`: generation is `clean`;
  - `2`: generation is `dirty`;
  - `3`: generation is `invalid`;
  - `1`: invalid input, handled Kernel failure, or uncaught execution failure.
- `clean`, `dirty`, and `invalid` are completed verification states, not operation outcomes: `clean` exits `0`, `dirty` exits `2`, and `invalid` exits `3`. A Kernel operation failure before a normal verification result exits `1`.
- Per-artifact reasons are bounded: `ok` means exact expected bytes; `missing` means no current generation is selected; `changed` means selected artifact bytes differ; `fingerprint_mismatch` means the selected valid generation id differs from the expected id; `invalid` means the current pointer or selected generation cannot be safely validated.
- `dirty` and `invalid` are not repaired by verification. Run the explicit preparation operation when the expected state should be published; investigate invalid generation storage rather than treating it as ordinary byte drift.
- CLI MUST NOT inspect `current`, generation manifests, or artifact files directly.
- Verification MUST NOT trigger artifact-generation compilation or publication. It does recompute the expected configuration and graph inputs in memory as described above.
- Cache verification does not instantiate HTTP factory services or prove their selected implementation compatibility; the selected HTTP entrypoint performs its own HTTP-owned factory checks at runtime.
- Governing verification policy: `../ssot/cache-verify.md`.
- Normal CLI execution requires successful Console source-host bootstrap before dispatch.

Usage (repo root):
- `php coretsia cache:verify --target=console`
- `php coretsia cache:verify --target=web`
- `php coretsia cache:verify --target=api --format=json`

---

### Coretsia CLI config compile

Id: `cli.config_compile` \
Entrypoint: `php coretsia config:compile --target=<target>` \
Category: CLI / Kernel operations / artifact generation \
Outputs:
- Creates or reuses an immutable runtime artifact generation under the configured target-specific Kernel artifact root
- Atomically publishes the generation through the Kernel-owned generation mechanism
- Generation contains:
  - `module-manifest.php`
  - `config.php`
  - `container.php`
  - `generation-manifest.php`
- Updates the canonical current-generation reference when publication requires it
- Emits a safe generation summary through `OutputInterface`

Determinism:

| Mode / flags        | Determinism                | Notes                                                                                                               |
|---------------------|----------------------------|---------------------------------------------------------------------------------------------------------------------|
| `--target=<target>` | deterministic but mutating | Generation identity and artifact content are derived from canonical inputs; publishing may update runtime artifacts |
| `--format=json`     | deterministic but mutating | Uses the same compilation operation with structured JSON rendering                                                  |

Notes:
- Purpose: compile and atomically publish one runtime artifact generation for the selected application target.
- Requires `--target=web|api|console|worker`.
- The explicitly selected target must belong to effective project membership, including the mandatory Console source host. Command applicability does not require successful non-Console module resolution; the requested operation retains its canonical Kernel-owned configuration, resolution, or artifact diagnostics.
- Delegates exclusively to `KernelOpsInterface::compileConfig()`.
- Kernel owns Bootstrap configuration, ModulePlan resolution, Phase B configuration validation, declarative runtime container graph compilation and completeness validation, fingerprint calculation, artifact generation, and atomic publication.
- After configuration validation succeeds, `RuntimeContainerGraphCompiler` collects the selected target's enabled module and application provider definitions, compiles the final declarative graph, and validates its service, alias, parameter, factory, tag, and required-service references before fingerprinting and publication.
- Handled container-definition and graph failures are returned through the Kernel operation result's safe `reason` field. Existing bounded reasons include:
  - `provider-invalid`: inspect the selected target's resolved module and application provider set, including provider construction/admission and unexpected failures during provider `define()`; for application providers, verify the target entry in `apps/providers.php`.
  - `definition-invalid` and `container-definition-invalid`: check declarative definition shape, allowed descriptor keys, and reserved service/alias bindings.
  - `reference-invalid` and `container-graph-invalid`: check service, alias, parameter, tag-target, and factory-service references and final graph consistency.
  - `required-service-invalid`: check explicit `ContainerDefinitionBuilder::requireService()` declarations.
  - `container-compile-failed`: a bounded generic compiled-container failure without a more specific safe classification.
  - `container-factory-invalid`, `container-argument-invalid`, `container-parameter-invalid`, and `container-tag-invalid`: check the corresponding declarative descriptor shape.
  - `container-closure-definition` and `container-callable-definition`: replace closures and raw callable arrays with supported deterministic declarative factory descriptors.
  - `container-non-deterministic-value`: replace unsupported objects, resources, floats, or other non-deterministic descriptor values with supported deterministic scalar, list, or map data.
- These reasons are safe classification tokens, not detailed diagnostics. Kernel MUST NOT expose raw provider class names, service ids, source snippets, configuration or environment values, absolute paths, or Throwable messages through this boundary.
- A Console source-operations host failure before command dispatch is reported by `CliHostBootstrap` as `CORETSIA_CLI_HOST_BOOT_FAILED` with reason `host-boot-failed` and exit code `1`; the underlying Kernel host failure reason is not exposed at this CLI boundary.
- An unexpected failure inside a dispatched Kernel operation is collapsed to `CORETSIA_KERNEL_OPS_FAILED` with `operation-failed`; raw exception details are not exposed.
- Successful graph compilation does not prove that the selected HTTP factory implementation can be loaded or that its runtime bindings satisfy the PSR contracts. HTTP factory readiness is checked at HTTP runtime startup by `HttpRuntimeEntrypointGuard`; request-constructing classic SAPI hosts additionally check the effective server-request and URI factories. This is separate from `config:validate`, `config:compile`, and artifact publication. See `../ssot/runtime-drivers.md` for the runtime readiness contract.
- The declarative graph and its bounded definition/compile failure reasons are governed by `../ssot/compiled-container.md`.
- The returned result includes:
  - `app_target`, `operation`, `outcome`, and effective `preset` when available;
  - `data.generation_id`;
  - `data.artifacts`: four entries containing canonical artifact identities and basenames.
- The generated artifact identities are `module-manifest@1`, `config@1`, `container@1`, and `artifact-generation@1`.
- The CLI MUST NOT compile artifacts itself, construct generation paths, or write generated PHP files.
- A failed compilation MUST NOT be represented as successful publication.
- Exit-code policy:
  - `0`: successful compilation and publication;
  - `1`: invalid input, handled Kernel failure, or uncaught execution failure.
- This is a mutating operation and MUST NOT be treated as a read-only CI gate.
- CLI source-host bootstrap remains separate from the generated application runtime.

Usage (repo root):
- `php coretsia config:compile --target=console`
- `php coretsia config:compile --target=web`
- `php coretsia config:compile --target=api --format=json`

---

### Coretsia CLI config debug

Id: `cli.config_debug` \
Entrypoint: `php coretsia config:debug --target=<target>` \
Category: CLI / Kernel operations / configuration diagnostics \
Outputs:
- none (emits safe configuration-resolution diagnostics through `OutputInterface`)
- Does not publish runtime artifacts or expose raw configuration values

Determinism:

| Mode / flags        | Determinism   | Notes                                                                              |
|---------------------|---------------|------------------------------------------------------------------------------------|
| `--target=<target>` | deterministic | Produces Kernel-owned configuration explanation data for the same effective inputs |
| `--format=json`     | deterministic | Renders the safe explanation as structured JSON                                    |

Notes:
- Purpose: inspect configuration resolution for the selected application's effective preset.
- Requires `--target=web|api|console|worker`.
- The explicitly selected target must belong to effective project membership, including the mandatory Console source host. Command applicability does not require successful non-Console module resolution; the requested operation retains its canonical Kernel-owned configuration, resolution, or artifact diagnostics.
- Delegates exclusively to `KernelOpsInterface::debugConfig()`.
- Kernel performs canonical Bootstrap, module resolution, configuration compilation, validation, and explanation.
- Successful output contains `data.explain` together with the safe operation result envelope.
- The effective preset is selected by Kernel Bootstrap configuration, not by a CLI-owned `--mode` or `--preset` option.
- The command MUST NOT reveal raw configuration dumps, environment values, secrets, source contents, or internal filesystem paths.
- CLI MUST NOT create a separate config-discovery, merge, validation, or explain pipeline.
- Exit-code policy:
  - `0`: configuration explanation completed successfully;
  - `1`: invalid input, invalid configuration, handled Kernel failure, or uncaught execution failure.
- Invalid Console source-host configuration fails before the requested target operation is dispatched.

Usage (repo root):
- `php coretsia config:debug --target=console`
- `php coretsia config:debug --target=web`
- `php coretsia config:debug --target=api --format=json`

---

### Coretsia CLI config hash

Id: `cli.config_hash` \
Entrypoint: `php coretsia config:hash --target=<target>` \
Category: CLI / Kernel operations / generation fingerprint \
Outputs:
- none (emits the expected artifact generation ID through `OutputInterface`)
- Does not create, publish, or activate runtime artifact generations

Determinism:

| Mode / flags        | Determinism   | Notes                                                             |
|---------------------|---------------|-------------------------------------------------------------------|
| `--target=<target>` | deterministic | Calculates the same generation ID for equivalent canonical inputs |
| `--format=json`     | deterministic | Renders the calculated generation ID in the canonical JSON result |

Notes:
- Purpose: calculate the expected graph-bound runtime artifact generation ID without publishing artifacts.
- Requires `--target=web|api|console|worker`.
- The explicitly selected target must belong to effective project membership, including the mandatory Console source host. Command applicability does not require successful non-Console module resolution; the requested operation retains its canonical Kernel-owned configuration, resolution, or artifact diagnostics.
- Delegates exclusively to `KernelOpsInterface::hashConfig()`.
- Kernel performs source configuration compilation and validation, runtime container graph construction, canonical fingerprint-input construction, and fingerprint calculation.
- Successful output contains:
  - `app_target`, `operation`, `outcome`, and effective `preset` when available;
  - `data.generation_id`.
- The generation ID identifies expected inputs; it is not proof that the generation has been published or that the current cache is clean.
- The command MUST NOT inspect `current` or directly read generated artifact payloads.
- The command MUST NOT write configuration or container artifacts.
- Exit-code policy:
  - `0`: generation ID calculated successfully;
  - `1`: invalid input, invalid configuration, handled Kernel failure, or uncaught execution failure.
- For cache-state validation, use `cache:verify` rather than inferring state from the hash alone.

Usage (repo root):
- `php coretsia config:hash --target=console`
- `php coretsia config:hash --target=web`
- `php coretsia config:hash --target=worker --format=json`

---

### Coretsia CLI config validate

Id: `cli.config_validate` \
Entrypoint: `php coretsia config:validate --target=<target>` \
Category: CLI / Kernel operations / configuration validation \
Outputs:
- none (emits a safe configuration-validation summary through `OutputInterface`)
- Does not publish runtime artifact generations

Determinism:

| Mode / flags        | Determinism   | Notes                                                                      |
|---------------------|---------------|----------------------------------------------------------------------------|
| `--target=<target>` | deterministic | Validates canonical source configuration against the same effective inputs |
| `--format=json`     | deterministic | Renders validation status and safe counts in structured JSON               |

Notes:
- Purpose: validate configuration for the selected application target and effective Kernel preset.
- Requires `--target=web|api|console|worker`.
- The explicitly selected target must belong to effective project membership, including the mandatory Console source host. Command applicability does not require successful non-Console module resolution; the requested operation retains its canonical Kernel-owned configuration, resolution, or artifact diagnostics.
- Delegates exclusively to `KernelOpsInterface::validateConfig()`.
- Kernel owns configuration loading, merging, module selection, schema validation, and validation-result construction.
- This command validates the effective Phase B configuration. It does not compile the declarative runtime container graph, resolve or instantiate PSR-7/17 factory services, or prove HTTP runtime readiness.
- The validation summary contains:
  - `data.valid`: boolean validation status;
  - `data.counts.validated_root_count`;
  - `data.counts.unvalidated_root_count`;
  - `data.counts.violation_count`.
- The output includes the safe operation envelope and effective preset when available.
- Exit-code policy:
  - `0`: Kernel returned a successful result with `data.valid = true`;
  - `1`: invalid configuration, `data.valid = false`, handled Kernel failure, invalid input, or uncaught execution failure.
- Normal CLI execution first boots and validates the Console source operations host.
- If Console source-host boot fails, the command exits with `CORETSIA_CLI_HOST_BOOT_FAILED`, reason `host-boot-failed`, and code `1` before `KernelOpsInterface::validateConfig()` is invoked.
- Therefore, validation of another target MUST NOT bypass the Console-host validation gate.
- The command MUST NOT reveal raw config values or introduce a separate validation pipeline.

Usage (repo root):
- `php coretsia config:validate --target=console`
- `php coretsia config:validate --target=web`
- `php coretsia config:validate --target=api --format=json`

---

### Coretsia CLI debug modules

Id: `cli.debug_modules` \
Entrypoint: `php coretsia debug:modules --target=<target>` \
Category: CLI / Kernel operations / module diagnostics \
Outputs:
- none (emits the resolved Kernel ModulePlan summary through `OutputInterface`)
- Does not install, remove, enable, or disable modules

Determinism:

| Mode / flags        | Determinism   | Notes                                                                                     |
|---------------------|---------------|-------------------------------------------------------------------------------------------|
| `--target=<target>` | deterministic | Reports the canonical resolved ModulePlan for equivalent package and configuration inputs |
| `--format=json`     | deterministic | Renders the ModulePlan summary through the JSON output pipeline                           |

Notes:
- Purpose: inspect module selection and dependency ordering for the selected application target.
- Requires `--target=web|api|console|worker`.
- The explicitly selected target must belong to effective project membership, including the mandatory Console source host. Command applicability does not require successful non-Console module resolution; the requested operation retains its canonical Kernel-owned configuration, resolution, or artifact diagnostics.
- Delegates exclusively to `KernelOpsInterface::debugModules()`.
- Kernel resolves Bootstrap configuration and the canonical ModulePlan using installed package metadata and configured module selection.
- Successful output contains:
  - `data.enabled`: enabled module IDs;
  - `data.excluded`: excluded module IDs;
  - `data.topological_order`: canonical module dependency ordering;
  - the safe operation result envelope and effective preset when available.
- `--target` selects the target being inspected; it does not change the Console target used to bootstrap the CLI host.
- Composer package installation MUST NOT automatically imply module enablement.
- The command MUST NOT construct a second ModulePlan, discover providers itself, or modify module selection.
- Exit-code policy:
  - `0`: ModulePlan resolved successfully;
  - `1`: invalid input, module resolution failure, or uncaught execution failure.
- This command is read-only and suitable for deterministic architecture diagnostics with fixed inputs.

Usage (repo root):
- `php coretsia debug:modules --target=console`
- `php coretsia debug:modules --target=worker`
- `php coretsia debug:modules --target=web --format=json`

---

### Coretsia CLI routes compile

Id: `cli.routes_compile` \
Entrypoint: `php coretsia routes:compile --app=<app>` \
Category: CLI / Routing / artifact publication \
Outputs:
- `<RuntimePathContext::artifactRoot()>/routes.php` (creates or atomically replaces the validated `routes@1` artifact; preserves identical existing bytes)
- `<RuntimePathContext::artifactRoot()>/routes.lock` (persistent publication coordination file)
- Creates the selected target's artifact directory when required for publication
- Emits a safe publication summary through `OutputInterface`
- Does not publish Kernel immutable runtime artifact generations or update their current-generation reference

Determinism:

| Mode / flags    | Determinism                | Notes                                                                              |
|-----------------|----------------------------|------------------------------------------------------------------------------------|
| `--app=web`     | deterministic but mutating | Publishes canonical Web routes artifact bytes for equivalent target-local inputs    |
| `--app=api`     | deterministic but mutating | Publishes canonical API routes artifact bytes for equivalent target-local inputs    |
| `--format=json` | deterministic but mutating | Uses the same publication operation with structured JSON rendering                 |

Notes:
- Purpose: compile and publish the complete validated route table for an explicitly selected application target.
- An empty route table is valid for a general application; successful validation and compilation may report `route_count: 0`. Routing does not require an application to declare a route.
- The shipped Skeleton contributes one application-owned home route for each Web/API target. That is a Skeleton application acceptance expectation, not a general Routing validation or compilation requirement.
- Both Routing commands are contributed by `RoutingConsoleServiceProvider` through the canonical `enabled` Console contribution declaration and `cli.command` DI tag, with group `routes` and `hidden = false`.
- Both commands declare target scope with static Web/API applicability and the explicit `app` selector.
- Effective applicability requires an effective Web or API project target whose successfully resolved ModulePlan enables `platform.routing`, subject to applicable Console owner exclusion admission.
- The Routing runtime module does not need to be enabled in Console. Physical package installation alone does not establish an eligible Routing destination.
- Both commands accept no positional arguments and require one non-repeatable `--app` option with value `web` or `api`. The selector remains mandatory even when only one Routing target is available. No implicit target, `--target` option, or application-root override is supported.
- Both commands execute through the canonical Console source operations host. `RoutesCommandTargetResolver` uses `KernelOpsHostBooter::bootForCommandTarget()` with the authoritative application root, explicitly selected target, and owner module ID `platform.routing`.
- The Kernel destination admission boundary validates authoritative project membership, applicable Console owner exclusion, and destination-module participation. Target configuration, enabled route providers, artifact root, and environment come from the admitted destination source host, not the Console plan.
- Neither command requires an existing routes artifact, a loaded Kernel generation, or HTTP module selection. Artifact-runtime invocation is rejected. The normal CLI UnitOfWork remains the only command lifecycle boundary; target-local source-host boot does not create an additional UnitOfWork.
- Delegates complete source compilation and validation to `RoutesCompiler` before resolving `RoutesArtifactWriter` for publication. Provider discovery preserves canonical `routing.route_provider` TagRegistry order and provider-emitted route order. Validation includes reserved-route admission, duplicate detection, safe metadata, complete envelope validation, and serialized-byte limits.
- Routing owns the target-local `routes@1` artifact and its fingerprint. Equivalent canonical inputs produce identical artifact bytes; timestamps and environment-specific paths are not embedded. Publication uses an exclusive owner-local lock and atomic replacement, preserves identical existing bytes without replacement, and preserves the previous valid artifact on pre-commit failure. No partial result is published.
- Successful atomic replacement is the publication commit point. A post-commit lock cleanup failure MUST NOT cause rollback of committed bytes.
- `routes.php` and `routes.lock` remain directly under the authoritative target-local artifact root, outside Kernel immutable generation directories. `config:compile` does not publish `routes.php`; Routing publication does not change the Kernel generation fingerprint or current-generation reference.
- Successful execution emits exactly the structured payload `{"app":"web","artifact":"routes.php","route_count":3}` through `OutputInterface` (example). `app` is the selected `web` or `api` target, `artifact` is the fixed basename `routes.php`, and `route_count` is the number of compiled routes as a non-negative integer.
- Both commands use the existing CLI-global `--format=json` option, not a command-local format option. With JSON output, success is a `json` record containing `payload` inside `data.records` of the canonical `coretsia.cli-output@1` envelope. `meta.command` identifies the command, `meta.outcome` is `success` or `failure`, and `meta.exit_code` is the numeric exit code. Handled command failures emit an `error` record with `code` and `message` (the fixed safe reason token).
- Exit-code policy:
  - `0`: complete validated artifact published successfully or identical bytes already present;
  - `1`: invalid input, invalid command host or target, Routing not enabled, handled target-host boot, validation or publication failure, or uncaught execution failure.
- This is a mutating operation and MUST NOT be treated as a read-only CI gate. Machine consumers MUST select `--format=json` and check the process exit code. Runtime readiness is a separate operation; running routers do not reload the replacement artifact.
- Governing artifact and matching policy: `docs/ssot/routing-artifact.md`, `docs/ssot/artifacts-and-fingerprint.md`, and `docs/adr/ADR-0018-platform-routing-compiled-routes.md`.

Usage (application root; repo root for the monorepo wrapper):
- `php coretsia help routes:compile`
- `php coretsia routes:compile --app=web`
- `php coretsia routes:compile --app=api`
- `php coretsia routes:compile --app=web --format=json`
- `php coretsia routes:compile --app=api --format=json`

---

### Coretsia CLI routes validate

Id: `cli.routes_validate` \
Entrypoint: `php coretsia routes:validate --app=<app>` \
Category: CLI / Routing / source validation \
Outputs:
- none (emits a safe validation summary through `OutputInterface`)
- Does not read, create, modify, or delete route artifacts, artifact directories, or publication locks
- Does not publish Kernel immutable runtime artifact generations

Determinism:

| Mode / flags    | Determinism   | Notes                                                                         |
|-----------------|---------------|-------------------------------------------------------------------------------|
| `--app=web`     | deterministic | Validates the complete Web source route table without publication              |
| `--app=api`     | deterministic | Validates the complete API source route table without publication              |
| `--format=json` | deterministic | Uses the same read-only validation operation with structured JSON rendering    |

Notes:
- Purpose: validate the complete target-local source route table without publishing artifacts.
- An empty route table is valid for a general application; successful validation may report `route_count: 0`. Routing does not require an application to declare a route.
- The shipped Skeleton contributes one application-owned home route for each Web/API target. That is a Skeleton application acceptance expectation, not a general Routing validation requirement.
- Requires the same Console source host, explicit `--app=web|api` selection, command metadata, and effective module selection prerequisites as `routes:compile`.
- Delegates to the same `RoutesCompiler::compile()` operation used by `routes:compile`, including complete envelope validation and serialized-byte limits. It MUST NOT resolve `RoutesArtifactWriter` or acquire the publication lock.
- Successful execution emits exactly the structured payload `{"app":"web","valid":true,"route_count":3}` through `OutputInterface` (example). `app` is the selected `web` or `api` target, `valid` is the boolean `true`, and `route_count` is the number of validated routes as a non-negative integer.
- Uses the same CLI-global `--format=json` option, canonical JSON envelope, and safe error-record policy as `routes:compile`. Validation failure does not emit a successful validation payload with `valid = false`.
- Exit-code policy:
  - `0`: complete source route validation succeeded;
  - `1`: invalid input, invalid command host or target, Routing not enabled, handled target-host boot or validation failure, or uncaught execution failure.
- This is a read-only source validation operation suitable for deterministic CI checks with fixed source and effective target inputs. It does not verify an existing deployed artifact, prove runtime readiness, or substitute for `routes:compile`.
- Governing source validation policy: `docs/ssot/routing-artifact.md`.

Usage (application root; repo root for the monorepo wrapper):
- `php coretsia help routes:validate`
- `php coretsia routes:validate --app=web`
- `php coretsia routes:validate --app=api`
- `php coretsia routes:validate --app=web --format=json`
- `php coretsia routes:validate --app=api --format=json`

---

### Coretsia CLI maintenance enable

Id: `cli.maintenance_enable` \
Entrypoint: `php coretsia maintenance:enable` \
Category: CLI / HTTP / maintenance operations \
Outputs:
- `var/maintenance/enabled`
- `var/maintenance/message.json` (created, updated, or removed according to the supplied options)
- `var/maintenance/maintenance.lock`
- No generated configuration or container artifacts

Determinism:

| Mode / flags          | Determinism      | Notes                                                                  |
|-----------------------|------------------|------------------------------------------------------------------------|
| default               | NONDETERMINISTIC | Mutates application-local runtime maintenance state                    |
| `--message=<message>` | NONDETERMINISTIC | Publishes or updates the public maintenance message                    |
| `--retry-after=<int>` | NONDETERMINISTIC | Supplies an explicit retry delay for the public maintenance message    |
| `--format=json`       | NONDETERMINISTIC | Stable output schema; operation depends on live filesystem state       |

Notes:
- Purpose: activate application-local HTTP maintenance mode and optionally publish a public maintenance message.
- All three maintenance commands are contributed by `HttpConsoleServiceProvider` through its canonical `installed-project` declaration and `cli.command` DI tag with group `maintenance` and `hidden = false`.
- Maintenance commands declare general project scope with empty effective target applicability and no execution-target selector.
- They remain available within a successfully composed Console host while `platform.http` is physically installed with valid module metadata, independently of configured Web/API membership, HTTP runtime-module enablement, target-local resolution failures, explicit Console HTTP runtime exclusions, or HTTP runtime readiness.
- `maintenance:enable` performs one project-wide state mutation. It does not select or iterate over HTTP execution targets.
- Maintenance commands appear in unfiltered command discovery and are excluded from every target-filtered listing.
- Command discovery uses the existing CLI command catalog and tagged metadata. List and help discovery MUST NOT resolve executable maintenance or HTTP runtime services or create maintenance state.
- Accepts no positional arguments.
- Supported command-specific options:
  - `--message=<message>`: optional, value required when supplied, non-repeatable. MUST contain non-empty valid UTF-8 text of at most 1024 bytes, without control characters, Unicode line separators, or leading/trailing whitespace;
  - `--retry-after=<int>`: optional, value required when supplied, non-repeatable. MUST be supplied together with `--message` and contain a canonical positive decimal integer within `1..86400` seconds, without a sign, leading zeros, decimal fractions, or surrounding whitespace.
- None of the maintenance commands accepts target-specific options such as `--target` or `--app`, per-target maintenance flags, or application-root overrides.
- The public maintenance message is intentionally exposed as HTTP response content and MUST NOT contain sensitive information.
- Sensitive values MUST NOT be supplied through command-line message arguments because shell history, process listings, or external command logging may retain them.
- Delegates state mutation to the dedicated command-side `MaintenanceStateStore` service supplied by `HttpConsoleServiceProvider`. The command-side and native HTTP runtime bindings preserve the same physical state and Foundation `ScopedFileLock` boundary without requiring HTTP runtime service construction in Console.
- The state directory is resolved through the existing Kernel-owned `RuntimePathContext::applicationRoot()`, independently of the current working directory.
- The runtime flag is shared by all participating HTTP targets using the same application root and filesystem.
- Static middleware participation remains target-local and is controlled by `http.maintenance.enabled`. The runtime flag does not override disabled middleware participation.
- Maintenance command availability and execution are independent of the static HTTP maintenance middleware setting.
- Maintenance activation does not suspend CLI commands or Worker execution.
- Repeated enablement with identical message content and retry delay is idempotent and preserves the existing flag and canonical message bytes.
- Enablement with changed message content or retry delay updates the message without replacing an existing enabled flag.
- Enablement without `--message` removes a retained regular message file and selects the generic maintenance response.
- Successful execution emits exactly the structured payload `{"enabled":true}` through `OutputInterface`.
- All maintenance commands use the canonical CLI input validation, output rendering, and Kernel UnitOfWork lifecycle.
- Global CLI output options `--format` and `--color` retain their existing semantics.
- With `--format=json`, structured command output is represented by a `json` record with a `payload` field inside `data.records` of the canonical `coretsia.cli-output@1` envelope.
- Exit-code policy:
  - `0`: maintenance state was enabled successfully or already matches the requested state;
  - `1`: invalid input, invalid public message, unavailable maintenance state, or uncaught execution failure.
- Fixed maintenance diagnostics:
  - `CORETSIA_MAINTENANCE_COMMAND_INVALID`, reason `http-maintenance-command-invalid`: invalid command input at the maintenance command boundary;
  - `CORETSIA_MAINTENANCE_MESSAGE_INVALID`, reason `http-maintenance-message-invalid`: invalid public message or retry delay;
  - `CORETSIA_MAINTENANCE_STATE_UNAVAILABLE`, reason `http-maintenance-state-unavailable`: unavailable maintenance state or unsuccessful required filesystem operation.
- Invalid CLI input rejected before command execution uses the existing `CORETSIA_CLI_INPUT_INVALID` diagnostic:
  - `cli-option-unknown`: unsupported option, including `--target`;
  - `cli-option-invalid`: invalid option value or shape;
  - `cli-option-repeated`: repeated non-repeatable option;
  - `cli-argument-count-invalid`: unsupported positional argument.
- With `--format=json`, error diagnostics use the existing `error` record containing `code` and `message`, with the fixed reason token as the message.
- Diagnostics MUST NOT expose supplied message contents, rejected input values, filesystem paths, or raw filesystem and decoder errors.
- Validation failures MUST NOT mutate maintenance state.
- An unsuccessful state-changing operation does not guarantee rollback of completed filesystem mutations. Maintenance status MUST be checked after an unsuccessful enable or disable operation.
- Maintenance state changes MUST NOT require `config:compile`, generated artifact regeneration, or an application restart.
- Kernel artifact ownership and Kernel operation target-selection semantics remain unchanged.
- The `var/maintenance` application fingerprint exclusion MUST be preserved according to `docs/ssot/artifacts-and-fingerprint.md`.
- Runtime state ownership and HTTP middleware participation follow `docs/ssot/http-middleware-wiring.md`.
- Runtime-dependent results MUST NOT be used as deterministic rerun-no-diff CI assertions.

Usage (Skeleton application root):
- `php coretsia maintenance:enable`
- `php coretsia maintenance:enable --message="Scheduled maintenance."`
- `php coretsia maintenance:enable --message="Scheduled maintenance." --retry-after=300`
- `php coretsia maintenance:enable --message="Scheduled maintenance." --retry-after=300 --format=json`

---

### Coretsia CLI maintenance disable

Id: `cli.maintenance_disable` \
Entrypoint: `php coretsia maintenance:disable` \
Category: CLI / HTTP / maintenance operations \
Outputs:
- Removes `var/maintenance/enabled` if present
- Retains `var/maintenance/message.json` if present
- `var/maintenance/maintenance.lock` (created if absent)
- No generated configuration or container artifacts

Determinism:

| Mode / flags    | Determinism      | Notes                                                             |
|-----------------|------------------|-------------------------------------------------------------------|
| default         | NONDETERMINISTIC | Mutates application-local runtime maintenance state               |
| `--format=json` | NONDETERMINISTIC | Stable output schema; operation depends on live filesystem state  |

Notes:
- Purpose: deactivate application-local HTTP maintenance mode.
- The command is contributed by `HttpConsoleServiceProvider` through the canonical `installed-project` declaration and `cli.command` DI tag.
- The command declares general project scope with empty effective target applicability and no execution-target selector.
- The physical installation and availability requirements documented for `maintenance:enable` also apply. HTTP runtime-module enablement in Console or another application target is not required.
- Accepts no positional arguments or command-specific options.
- Delegates state mutation to `MaintenanceStateStore`.
- Removes the shared application-root-local enabled flag without inspecting or removing the retained optional message.
- Repeated disablement is idempotent and preserves the inactive logical state.
- The persistent maintenance lock anchor is retained.
- Successful execution emits exactly the structured payload `{"enabled":false}` through `OutputInterface`.
- Exit-code policy:
  - `0`: maintenance state was disabled successfully or was already inactive;
  - `1`: invalid input, unavailable maintenance state, or uncaught execution failure.
- Maintenance command input failures use `CORETSIA_MAINTENANCE_COMMAND_INVALID`, reason `http-maintenance-command-invalid`.
- Unavailable maintenance state uses `CORETSIA_MAINTENANCE_STATE_UNAVAILABLE`, reason `http-maintenance-state-unavailable`.
- The shared CLI input validation, output rendering, safe diagnostic, and Kernel lifecycle rules documented for `maintenance:enable` also apply.
- An unsuccessful disable operation does not guarantee rollback of completed filesystem mutations. Maintenance status MUST be checked after a failure.
- The command does not modify static HTTP feature configuration or generated Kernel artifacts.
- Runtime-dependent results MUST NOT be used as deterministic rerun-no-diff CI assertions.

Usage (Skeleton application root):
- `php coretsia maintenance:disable`
- `php coretsia maintenance:disable --format=json`

---

### Coretsia CLI maintenance status

Id: `cli.maintenance_status` \
Entrypoint: `php coretsia maintenance:status` \
Category: CLI / HTTP / maintenance diagnostics \
Outputs:
- none (emits a safe live maintenance state summary through `OutputInterface`)
- May create `var/maintenance/maintenance.lock` when reading active maintenance state
- Does not modify the enabled flag, optional message, or generated Kernel artifacts

Determinism:

| Mode / flags    | Determinism      | Notes                                                        |
|-----------------|------------------|--------------------------------------------------------------|
| default         | NONDETERMINISTIC | Reports live application-local runtime maintenance state     |
| `--format=json` | NONDETERMINISTIC | Stable output schema; values reflect current runtime state    |

Notes:
- Purpose: inspect the current application-local maintenance flag and optional message state.
- The command is contributed by `HttpConsoleServiceProvider` through the canonical `installed-project` declaration and `cli.command` DI tag.
- The command declares general project scope with empty effective target applicability and no execution-target selector.
- The physical installation and availability requirements documented for `maintenance:enable` also apply. HTTP runtime-module enablement in Console or another application target is not required.
- Accepts no positional arguments or command-specific options.
- Delegates state inspection to `MaintenanceStateStore`.
- Reports the shared application-root-local runtime flag, not effective middleware participation for an individual HTTP target.
- Structured output contains:
  - `enabled`: boolean indicating whether the runtime maintenance flag is active;
  - `message_state`: one of:
    - `ignored`: maintenance is inactive; retained optional message entries are not inspected;
    - `absent`: maintenance is active and no optional message is present;
    - `valid`: maintenance is active and the optional message is valid;
    - `invalid`: maintenance is active and the optional message is invalid or cannot be safely read;
  - `retry_after_seconds`: integer within `1..86400`, present only when an active, valid optional message supplies an explicit retry delay.
- The configured default retry delay MUST NOT be reported as an explicit message retry delay.
- Exit-code policy:
  - `0`: maintenance is inactive or is active with an absent or valid optional message;
  - `1`: maintenance is active with an invalid optional message, maintenance state is unavailable, input is invalid, or execution fails.
- An invalid optional message does not deactivate maintenance. The command emits the structured payload `{"enabled":true,"message_state":"invalid"}` and returns exit code `1`.
- Unavailable maintenance state emits only `CORETSIA_MAINTENANCE_STATE_UNAVAILABLE`, reason `http-maintenance-state-unavailable`, without a fabricated status payload.
- Maintenance command input failures use `CORETSIA_MAINTENANCE_COMMAND_INVALID`, reason `http-maintenance-command-invalid`.
- The shared CLI input validation, output rendering, safe diagnostic, and Kernel lifecycle rules documented for `maintenance:enable` also apply.
- The command MUST NOT expose public message contents, filesystem paths, raw runtime state bytes, or raw filesystem diagnostics.
- The command does not modify logical maintenance activation or static HTTP feature configuration.
- Runtime-dependent results MUST NOT be used as deterministic rerun-no-diff CI assertions.

Usage (Skeleton application root):
- `php coretsia maintenance:status`
- `php coretsia maintenance:status --format=json`

---

### Coretsia CLI worker health

Id: `cli.worker_health` \
Entrypoint: `php coretsia worker:health` \
Category: CLI / Worker / health check \
Outputs:
- none (emits a safe live worker-pool health summary through `OutputInterface`)
- Does not start, stop, or reconfigure the worker pool

Determinism:

| Mode / flags                 | Determinism      | Notes                                                                         |
|------------------------------|------------------|-------------------------------------------------------------------------------|
| `php coretsia worker:health` | NONDETERMINISTIC | Depends on live supervisor state, readiness, and control-channel availability |
| `--format=json`              | NONDETERMINISTIC | Stable output schema; values reflect current runtime state                    |

Notes:
- Purpose: determine whether the active worker pool is running and every configured worker slot is ready.
- The command is contributed by `WorkerLifecycleConsoleServiceProvider` through the canonical `installed-project` declaration and `cli.command` DI tag.
- The command declares general project scope with empty effective target applicability and no execution-target selector.
- It remains available within a successfully composed Console host while `platform.worker` is physically installed with valid module metadata, independently of current Worker membership, runtime-module enablement, startup configuration, artifact generation, or Console Worker runtime exclusions.
- The command addresses the existing single application-root-local supervisor and does not boot a Worker destination host.
- Accepts no positional arguments or command-specific options.
- Delegates health checks through `WorkerControlClientInterface::health()`.
- The client uses the active supervisor's canonical control channel; diagnostic state snapshots are not liveness authority.
- Successful communication emits:
  - `status`: `healthy` or `unhealthy`;
  - `pool_status`, `pid`, `worker_count`, `ready_worker_count`;
  - `healthy` and a bounded `reason`;
  - `driver`, `control_transport`, and `endpoint_hash`.
- Exit-code policy:
  - `0`: the active worker pool is healthy;
  - `1`: the pool is unhealthy, unavailable, or health retrieval fails.
- The command MUST NOT expose raw control endpoints, credentials, socket paths, runtime configuration, or environment values.
- Results are runtime-dependent and MUST NOT be used as deterministic rerun-no-diff CI assertions.

Usage (repo root):
- `php coretsia worker:health`
- `php coretsia worker:health --format=json`

---

### Coretsia CLI worker start

Id: `cli.worker_start` \
Entrypoint: `php coretsia worker:start` \
Category: CLI / Worker / runtime lifecycle \
Outputs:
- Starts and supervises the configured worker pool
- May create and update Worker-owned runtime state, control-channel, lock, and lifecycle artifacts
- Emits safe worker-pool state summaries through `OutputInterface` when returned by the foreground supervisor

Determinism:

| Mode / flags                | Determinism      | Notes                                                                                                          |
|-----------------------------|------------------|----------------------------------------------------------------------------------------------------------------|
| `php coretsia worker:start` | NONDETERMINISTIC | Starts a foreground supervisor; process lifecycle depends on readiness, signals, tasks, and runtime conditions |
| `--format=json`             | NONDETERMINISTIC | Uses the same runtime lifecycle with structured output formatting                                              |

Notes:
- Purpose: start the configured worker pool through the canonical Worker supervisor.
- The command is contributed by `WorkerConsoleServiceProvider` through the canonical `enabled` Console contribution declaration and `cli.command` DI tag.
- It declares fixed target scope with static Worker applicability and a null selector.
- The command is available only for an eligible Worker project target whose successfully resolved ModulePlan enables `platform.worker`, subject to applicable Console owner exclusion admission.
- Worker module participation in Web, API, or Console does not authorize Worker startup for those targets.
- Accepts no positional arguments or command-specific options, including `--target` and `--app`.
- `WorkerCommandTargetResolverInterface` resolves the admitted Worker source host through the canonical Kernel command-target admission boundary.
- Validates actual Worker target identity and module participation before constructing `WorkerPoolSpec` from the effective Worker runtime configuration.
- Validates runtime-driver compatibility after specification materialization and before resolving the foreground supervisor.
- Uses the actual Worker ModulePlan and Worker runtime path context, including the Worker child artifact root, rather than the Console configuration or artifact paths.
- The supervisor is resolved lazily through `WorkerSupervisorResolverInterface` from the admitted Worker runtime container after all required entrypoint checks succeed.
- Command availability does not establish successful Worker startup configuration validation, task-source readiness, runtime-driver compatibility, or child artifact readiness.
- Supervisor owns process creation, readiness, signal handling, runtime artifacts, control channels, child lifecycle, and cleanup.
- The command itself MUST NOT fork, open sockets, launch subprocesses, or write Worker runtime files.
- A startup state summary contains:
  - `status`, `pid`, `worker_count`, `ready_worker_count`;
  - `driver`, `control_transport`, and `endpoint_hash`.
- The supervisor runs in the foreground; this is not a detached background-start command.
- CLI command output is buffered for the invocation and finalized through the normal output pipeline after the supervisor returns.
- Exit-code policy:
  - `0`: supervisor returns successful lifecycle completion;
  - non-zero: supervisor lifecycle failure or another execution failure.
- Worker target admission failures use `CORETSIA_WORKER_START_FAILED`, with reason `worker-target-invalid` for an ineligible Worker target or `worker-module-not-enabled` for unavailable owner-module participation.
- Remaining Kernel source-host and runtime-driver failures preserve their original Kernel-owned error codes and reasons. Concrete Worker entrypoint, configuration, and lifecycle failures preserve their Worker-owned diagnostics.
- The command MUST NOT expose raw endpoints, credentials, environment values, process command lines, or Throwable messages.
- This is a mutating runtime command and MUST NOT run in deterministic CI rails or rerun-no-diff workflows.

Usage (repo root):
- `php coretsia worker:start`
- `php coretsia worker:start --format=json`

Usage (Skeleton application root with an eligible Worker runtime and compatible task source):
- `php coretsia config:compile --target=worker`
- `php coretsia cache:verify --target=worker`
- `php coretsia worker:start`

---

### Coretsia CLI worker status

Id: `cli.worker_status` \
Entrypoint: `php coretsia worker:status` \
Category: CLI / Worker / runtime diagnostics \
Outputs:
- none (emits a safe active supervisor status summary through `OutputInterface`)
- Does not modify the active worker pool

Determinism:

| Mode / flags                 | Determinism      | Notes                                                               |
|------------------------------|------------------|---------------------------------------------------------------------|
| `php coretsia worker:status` | NONDETERMINISTIC | Reports live supervisor state, which may change between invocations |
| `--format=json`              | NONDETERMINISTIC | Uses deterministic JSON structure with runtime-dependent values     |

Notes:
- Purpose: inspect the current state of the active worker pool.
- The command is contributed by `WorkerLifecycleConsoleServiceProvider` through the canonical `installed-project` declaration and `cli.command` DI tag.
- The command declares general project scope with empty effective target applicability and no execution-target selector.
- The physical installation and availability requirements documented for `worker:health` also apply.
- The command addresses the authoritative existing application-root-local supervisor independently of current Worker target membership, module selection, startup configuration, or artifact generation.
- Accepts no positional arguments or command-specific options.
- Delegates status retrieval exclusively to `WorkerControlClientInterface::status()`.
- Uses canonical lock and private locator discovery followed by communication with the live supervisor.
- Diagnostic state snapshots MUST NOT replace supervisor liveness verification.
- Successful output includes:
  - `status`, `pid`;
  - `worker_count`, `ready_worker_count`;
  - `driver`, `control_transport`, `endpoint_hash`.
- Exit-code policy:
  - `0`: live supervisor status retrieved successfully;
  - `1`: invalid invocation, unavailable supervisor, control failure, or unexpected execution failure.
- The command MUST NOT read raw Worker state files or expose private locator details.
- Results depend on live process state and MUST NOT be treated as deterministic CI output.

Usage (repo root):
- `php coretsia worker:status`
- `php coretsia worker:status --format=json`

---

### Coretsia CLI worker stop

Id: `cli.worker_stop` \
Entrypoint: `php coretsia worker:stop` \
Category: CLI / Worker / runtime lifecycle \
Outputs:
- Requests controlled shutdown of the active worker pool
- May cause Worker-owned process termination and cleanup of runtime lifecycle artifacts
- Emits a safe terminal stopped-state summary through `OutputInterface` after successful shutdown

Determinism:

| Mode / flags               | Determinism      | Notes                                                                                     |
|----------------------------|------------------|-------------------------------------------------------------------------------------------|
| `php coretsia worker:stop` | NONDETERMINISTIC | Mutates active runtime state; completion depends on supervisor communication and shutdown |
| `--format=json`            | NONDETERMINISTIC | Returns the same lifecycle result through structured JSON rendering                       |

Notes:
- Purpose: stop the currently active worker pool through its live supervisor control channel.
- The command is contributed by `WorkerLifecycleConsoleServiceProvider` through the canonical `installed-project` declaration and `cli.command` DI tag.
- The command declares general project scope with empty effective target applicability and no execution-target selector.
- The physical installation and availability requirements documented for `worker:health` also apply.
- It addresses the existing single application-root-local supervisor independently of current Worker target membership or runtime-module enablement.
- Accepts no positional arguments or command-specific options.
- Delegates to `WorkerControlClientInterface::stop()`.
- The control client verifies the canonical supervisor lock, discovers the private control locator, sends a stop request, and waits for the terminal `stopped` response.
- The command does not resolve a new `WorkerPoolSpec` or use current Worker configuration to locate the active supervisor.
- The command does not perform Worker destination admission, validate current Worker startup configuration, or require a current Worker artifact generation.
- Operators MUST stop the active pool before physically removing the owning Worker package through Composer or configured DependencySync apply.
- On successful completion, returns:
  - `status = stopped`;
  - `pid`, `worker_count`, `ready_worker_count = 0`;
  - `driver`, `control_transport`, and `endpoint_hash`.
- Exit-code policy:
  - `0`: the supervisor acknowledged completed shutdown;
  - `1`: invalid invocation, unavailable supervisor, shutdown failure, or unexpected execution failure.
- The command MUST NOT write stop-flag files, manipulate control sockets directly, or expose raw runtime paths and endpoints.
- Shutdown behavior is runtime-dependent and MUST NOT be part of deterministic rerun-no-diff CI workflows.

Usage (repo root):
- `php coretsia worker:stop`
- `php coretsia worker:stop --format=json`
