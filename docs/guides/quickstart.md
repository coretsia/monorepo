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

# Quickstart

Goal: establish a working Coretsia development environment or create and run an independent application using the Coretsia Framework.

This guide provides two independent workflows:

- **Coretsia contributors** — clone the framework monorepo, initialize the development workspace, and run repository quality checks.
- **Coretsia users** — create an independent Skeleton application, select its runtime composition, install its dependencies, and run the application.

Choose the section corresponding to your intended workflow.

**Common requirements:**

- PHP 8.4+
- Composer 2.x

Verify that both tools are available:

```bash
php -v
composer --version
```

The framework development workspace and installed consumer applications have separate Composer dependencies, configuration, entrypoints, and execution roots.

---

## 1) Coretsia contributors — framework development

This section is intended for developers contributing to the Coretsia Framework, its packages, repository tooling, tests, or documentation.

Unless explicitly stated otherwise, all commands in this section MUST run from the Coretsia monorepo root.

### 1.1 Additional prerequisites

- Git
- Access to the Coretsia monorepo

Recommended:

- A POSIX-like shell on Windows (Git Bash) for local Git hooks.

### 1.2 Clone the monorepo

```bash
git clone https://github.com/coretsia/monorepo.git
cd monorepo
```

The monorepo root owns the development workspace, managed Composer repositories, repository tooling, package sources, and canonical quality-check entrypoints.

### 1.3 Initialize the development workspace

Run the canonical setup entrypoint:

```bash
composer setup
```

The setup operation MUST:

- configure Git hooks;
- synchronize managed Composer path repositories;
- synchronize workspace release-line constraints;
- synchronize package public dependency constraints;
- install root workspace dependencies from the committed `composer.lock`;
- validate the root Composer manifest.

Verify the configured Git hooks path:

```bash
git config --get core.hooksPath
```

Expected:

```text
.githooks
```

### 1.4 Run the baseline checks

Run the complete repository CI entrypoint:

```bash
composer ci
```

The CI entrypoint owns the canonical sequence of repository policy checks, architecture validation, code quality checks, test suites, and lock validation.

A successful baseline requires all applicable checks to pass.

### 1.5 Follow the development workflow

For day-to-day framework development, package creation, dependency management, and repository validation, follow:

- `docs/guides/development-workflow.md`

The complete canonical repository command inventory is documented in:

- `docs/guides/commands.md`

### 1.6 Common development failures

#### Managed Composer repositories drift

If the pre-commit hook rejects changes because of managed Composer repositories drift, run:

```bash
composer sync:repos
composer sync:check
```

Review and stage the resulting changes:

```bash
git add composer.json
git commit
```

Do not manually edit the managed `repositories` block in the root `composer.json`.

#### Composer lock drift

The root workspace `composer.lock` MUST be committed.

CI MUST use `composer install`, not `composer update`, and MUST NOT modify `composer.lock`.

If installation or CI fails because of lock drift:

- verify that the correct branch or commit is checked out;
- rerun `composer setup` when appropriate;
- do not run `composer update` as the first recovery action;
- if dependency changes are intentional, update and commit the corresponding root lock file.

#### Incorrect PHP binary

Verify that the active PHP binary satisfies the project requirements:

```bash
php -v
composer --version
```

Correct the shell `PATH` if PHP is missing or the selected version is unsupported.

When necessary, invoke a Composer PHAR explicitly through the intended PHP binary:

```bash
/path/to/php /path/to/composer.phar setup
```

### 1.7 Development workspace rules

- Run repository development commands from the monorepo root.
- Use the canonical Composer entrypoints for setup, testing, generation, and validation.
- Do not manually modify generated or managed workspace metadata when a canonical synchronization operation exists.
- Preserve the committed dependency lock and deterministic rerun-no-diff discipline.
- Keep repository development commands separate from consumer application commands.

---

## 2) Coretsia users — application development

This section is intended for developers building their own applications using the Coretsia Framework.

An installed Coretsia Skeleton is an independent Composer project. It does not require a Coretsia monorepo checkout or repository development tooling.

### 2.1 Additional prerequisites

The common PHP and Composer requirements apply.

The selected application composition may introduce additional runtime requirements through its installed packages and application-owned configuration.

For the default Skeleton HTTP composition, the shipped Composer dependencies include the configured PSR-7/17 implementation.

The classic PHP SAPI HTTP transport requires `enable_post_data_reading=0`. The shipped Skeleton development-server command supplies this setting automatically.

### 2.2 Create the application

Run the following commands outside the Coretsia monorepo, from the directory where the new application should be created:

```bash
composer create-project coretsia/skeleton my-site
cd my-site
```

The new `my-site` directory is the authoritative application root.

Unless explicitly stated otherwise, all subsequent commands in this section MUST run from that application root.

The Skeleton owns its:

- Composer dependencies;
- bootstrap configuration;
- application service providers;
- target-local runtime configuration;
- application entrypoints;
- runtime artifacts and mutable application state.

The framework metapackage provides the Kernel-only Coretsia bootstrap dependency baseline. Application-owned Composer requirements remain independent of runtime-module selection.

The initial Composer installation does not implicitly execute DependencySync or install the complete runtime dependency closure selected by the configured application presets.

The project-root `coretsia` launcher provides the explicit `plan`, `review`, and `apply` operations before the normal CLI runtime is installed.

### 2.3 Select the application composition

Coretsia supports four application targets:

| Target    | Purpose                                             |
|-----------|-----------------------------------------------------|
| `api`     | HTTP API applications.                              |
| `console` | CLI commands and Console-local business operations. |
| `web`     | HTTP web applications.                              |
| `worker`  | Persistent Worker task execution.                   |

Application membership, preset selection, and target-local module overrides are configured through the canonical bootstrap configuration.

#### Default Skeleton composition

The shipped `config/app.php` selects the Micro preset and declares:

```php
'activeTargets' => [
    'api',
    'console',
    'web',
],
'preset' => 'micro',
```

This configuration supports independently composed Web, API, and Console applications.

Console is a mandatory member of effective project composition. Kernel requires `platform.cli` for Console independently of explicitly configured Console membership.

#### Console-only application

To create a Console-only application, replace the `activeTargets` entry in `config/app.php` with:

```php
'activeTargets' => [
    'console',
],
```

For a fresh Console-only Micro application without additional module selections, the resolved runtime module set is:

```text
core.foundation
core.kernel
platform.cli
platform.errors
platform.logging
platform.redaction
```

No HTTP, Routing, or Worker runtime modules are required.

Application-owned Console business commands can be contributed through providers declared for Console in `apps/providers.php`, using the canonical `cli.command` metadata contract.

#### Web-only application

To create a Web-only application, use:

```php
'activeTargets' => [
    'web',
],
```

The configured application membership is Web only.

Effective project membership is:

```text
console
web
```

The mandatory Console source host and its CLI dependency closure participate in configured physical installation independently of Web runtime composition.

It is not necessary to add `console` explicitly to `activeTargets`.

#### Default membership when `activeTargets` is absent

When `activeTargets` is entirely absent and no other applicable configuration source supplies it, the effective configured application membership is:

```php
['web']
```

Effective project membership consequently becomes:

```php
['console', 'web']
```

An explicitly empty `activeTargets` list is invalid.

#### Effective membership summary

| Configured `activeTargets`  | Effective project membership |
|-----------------------------|------------------------------|
| `['api', 'console', 'web']` | `['api', 'console', 'web']`  |
| `['console']`               | `['console']`                |
| `['web']`                   | `['console', 'web']`         |
| `['api']`                   | `['api', 'console']`         |
| `['worker']`                | `['console', 'worker']`      |
| absent                      | `['console', 'web']`         |

Effective project membership determines configured installation and applicable CLI destination admission. It does not activate multiple runtime applications or replace explicit runtime target selection.

Preserve the other applicable values in `config/app.php` when changing application membership.

Application targets can independently select canonical or Custom presets and use target-local module inclusions and exclusions, subject to canonical dependency, conflict, and application-role policy.

### 2.4 Plan, review, and apply dependencies

After selecting the intended application composition, run:

```bash
php coretsia plan
php coretsia review
php coretsia apply
```

These are explicit project-owned DependencySync operations:

| Operation | Purpose                                                                               |
|-----------|---------------------------------------------------------------------------------------|
| `plan`    | Resolves the intended physical package installation for effective project membership. |
| `review`  | Inspects the proposed Composer requirement reconciliation without applying changes.   |
| `apply`   | Reconciles managed Composer requirements and verifies the resulting installed state.  |

Inspect the plan and review results before authorizing apply.

Each application target retains an independent runtime `ModulePlan`. Physical Composer dependencies are reconciled from the union of the independently resolved target-local dependency closures.

For example, configured Web-only installation includes the mandatory Console CLI dependency closure without enabling `platform.cli` in the Web runtime.

Successful configured apply makes the normal CLI available independently of explicit Console membership in `activeTargets`.

The `plan`, `review`, and `apply` operations belong to the Skeleton launcher and are not ordinary commands in the normal CLI command catalog.

### 2.5 Verify the command catalog

After successful dependency synchronization, run:

```bash
php coretsia doctor
php coretsia list
php coretsia help
php coretsia workflow:list
```

These commands allow the application owner to inspect CLI capabilities, available commands, and admitted application workflows.

Normal command discovery uses the Console source host and does not require prepared runtime artifact generations.

A fresh minimal Console-only Micro application exposes the eleven native CLI commands and any admitted application-owned commands.

Additional package-owned commands become available according to their declared scope, physical installation, owner-module participation, and canonical Console contribution admission policy.

Console always belongs to effective project membership. Inspect commands applicable to Console:

```bash
php coretsia list --target=console
```

When Web belongs to effective project membership, inspect its applicable commands separately:

```bash
php coretsia list --target=web
```

The requested target must belong to effective project membership.

`list --target` is a presentation filter, not an execution-target selector. Project-scoped commands have empty effective target lists and appear only in unfiltered listings.

Command-specific help provides the applicable arguments, options, scope, effective targets, selector, and owner:

```bash
php coretsia help config:compile
```

Command and workflow availability do not establish destination runtime readiness.

### 2.6 Prepare and run a Web application

This procedure applies to the default Skeleton, explicit Web-only membership, and absent configured `activeTargets` with the effective Web fallback.

The shipped Skeleton provides the application-owned `prepare-web` workflow.

Prepare the Web runtime:

```bash
php coretsia workflow:run prepare-web
```

The workflow executes these commands in their declared order:

```bash
php coretsia config:compile --target=web
php coretsia routes:validate --app=web
php coretsia routes:compile --app=web
php coretsia cache:verify --target=web
```

Each command operates on its actual Web destination configuration, module plan, and artifact paths.

Console does not need HTTP or Routing runtime-module participation merely to dispatch these commands.

Start the prepared Web application:

```bash
composer serve -- --target=web
```

Open the application:

```text
http://127.0.0.1:8080/
```

The shipped Skeleton Web home route displays **Hello Coretsia**.

From another terminal, inside the same application root, run the optional liveness smoke check:

```bash
composer smoke:http -- --target=web
```

The smoke check observes the liveness response from the selected endpoint. The `--target` option selects the intended context, but does not authenticate the application target serving that endpoint or verify application route dispatch.

For explicit Web-only membership and absent configured membership, none of these operations requires manually adding `console` to `activeTargets`.

### 2.7 Prepare and run an API application

API must belong to effective project membership and have an applicable runtime composition.

Prepare API using its application-owned workflow:

```bash
php coretsia workflow:run prepare-api
```

Start the prepared API application:

```bash
composer serve -- --target=api
```

Open:

```text
http://127.0.0.1:8080/
```

The shipped Skeleton API `GET /` returns HTTP 200 with:

```json
{
    "message": "Hello Coretsia"
}
```

From another terminal, inside the same application root, run the optional liveness smoke check:

```bash
composer smoke:http -- --target=api
```

Web and API use the same default development-server address and port. Run one server at a time or specify different supported ports.

The Skeleton development server is intended for local development, not production process supervision.

### 2.8 Change the application composition

After changing configured application membership, presets, or module overrides, explicitly reconcile the physical package installation again:

```bash
php coretsia plan
php coretsia review
php coretsia apply
```

Prepare the affected runtime artifacts as required after successful reconciliation.

Normal CLI execution, preset selection, and application runtime boot do not implicitly execute Composer dependency synchronization.

Before physically removing an installed Worker package, stop any active Worker pool through the existing project-scoped lifecycle command:

```bash
php coretsia worker:stop
```

Installed-project lifecycle contributions do not retain otherwise removable Composer packages.

### 2.9 Common application failures

#### Normal CLI commands are unavailable

Verify that:

- the command is executed from the installed Skeleton application root;
- configured dependency synchronization completed successfully;
- the normal CLI runtime and its required physical dependencies are installed;
- the Console source host can be composed successfully.

Use the canonical DependencySync operations to inspect and reconcile the intended installation.

Explicit Console membership in `activeTargets` is not required to obtain the normal CLI.

#### A command is missing from the catalog

Inspect the unfiltered command catalog:

```bash
php coretsia list
```

For example, when diagnosing a Web-targeted command and Web belongs to effective project membership, inspect its destination module plan:

```bash
php coretsia debug:modules --target=web
```

Command availability depends on actual canonical Console composition and effective command applicability.

Physical package installation does not imply that every command provided by the package is available for every application target.

Do not enable foreign runtime modules in Console solely to obtain their command contributions.

#### A preparation workflow is unavailable

Inspect the available workflows:

```bash
php coretsia workflow:list
```

A preparation workflow is available only when all its declared commands and destination selectors are admitted.

For example:

- a Console-only application does not expose either HTTP preparation workflow;
- a Web-only Micro application exposes `prepare-web` without requiring API membership;
- an API-only Micro application exposes `prepare-api` without requiring Web membership.

Unavailable or rejected workflows are omitted independently of unrelated valid workflows.

Explicit execution of a rejected workflow fails before its first step executes.

#### Runtime artifacts are missing or stale

Run the applicable target preparation workflow:

```bash
php coretsia workflow:run prepare-web
```

Or:

```bash
php coretsia workflow:run prepare-api
```

Verify that the preparation commands and subsequent runtime startup use the same effective target-local bootstrap configuration and artifact paths.

#### Dependency synchronization fails

Inspect the canonical error code and bounded diagnostic context returned by the failed operation.

Do not continue with runtime preparation until the required dependency reconciliation succeeds.

If the operation reports recovery-required state, follow the canonical recovery policy defined by `docs/ssot/application-dependency-sync.md`.

Do not treat an unrestricted Composer update as a substitute for DependencySync reconciliation or recovery.

### 2.10 Application development rules

- Run consumer commands from the installed application root.
- Keep application configuration, Composer requirements, and application service providers application-owned.
- Select runtime modules through canonical presets and target-local module overrides.
- Keep physical Composer installation, target-local runtime composition, and command applicability separate.
- Use explicit dependency synchronization when changing the application composition.
- Prepare and verify the applicable runtime artifacts before starting the selected runtime application.
- Do not use monorepo development entrypoints as consumer application commands.

### 2.11 Related documentation

- `docs/ssot/config-and-env.md` — application configuration and bootstrap source policy.
- `docs/ssot/modes.md` — canonical and Custom presets, application roles, and target-local module selection.
- `docs/ssot/application-dependency-sync.md` — physical installation, reconciliation, verification, and recovery.
- `docs/ssot/modules-and-manifests.md` — installed module metadata and runtime composition.
- `docs/ssot/tags.md` — canonical service-tag and command metadata contracts.
- `docs/ssot/artifacts-and-fingerprint.md` — runtime artifact preparation and fingerprint policy.
- `docs/adr/ADR-0034-cli-tag-first-command-catalog.md` — Console composition and command availability.
- `docs/architecture/worker.md` — Worker runtime and project-local lifecycle boundaries.
