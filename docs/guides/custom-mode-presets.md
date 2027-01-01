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

# Custom mode presets

Goal: define an application-owned runtime module composition, select it for an application target, and reconcile its physical Composer dependencies through the canonical DependencySync workflow.

Scope: Consumer applications based on `coretsia/skeleton`. Commands in this guide run from the **Skeleton application root**, not the Coretsia monorepo root.

This is an operational guide. Normative preset schema and module-selection rules belong to `docs/ssot/modes.md`; physical installation and recovery rules belong to `docs/ssot/application-dependency-sync.md`.

---

## 1) What a Custom preset is

Coretsia reserves four canonical preset names:

```text
micro
express
hybrid
enterprise
```

A **Custom preset** is an application-owned preset with another safe name. `Custom` describes the source namespace, not an additional reserved mode or a separate Composer installation mechanism.

A selected Custom preset:

- declares common required runtime `ModuleId` roots in `required`, common selectable roots in `modules`, and independent target-local selectable roots in `targetModules`;
- is loaded from `<applicationRoot>/<kernel.modes.overrides_path>/<name>.php`;
- passes the same schema and module-graph validation as a canonical preset;
- participates in the same target-local `ModuleSelection` and `ModulePlan` pipeline;
- does NOT implicitly install packages when its PHP file is created or edited.

With the current Kernel defaults, `kernel.modes.overrides_path` is `config/modes`, relative to the application root. It is NOT relative to the monorepo root or the Kernel package directory.

The requested preset name determines its namespace before filesystem lookup. A missing Custom preset does not fall back to a canonical preset.

Console uses the same canonical preset namespace and target-local selection rules as other application targets. Kernel applies the mandatory Console CLI role requirement independently of preset selection; no implicit `console.php` preset lookup or fallback is performed.

---

## 2) Create an application-owned preset

Choose a name such as `my-web` and create:

```text
<applicationRoot>/
  config/
    app.php
    modes/
      my-web.php
```

File: `config/modes/my-web.php`

```php
<?php

declare(strict_types=1);

return [
    'schemaVersion' => 1,
    'name' => 'my-web',
    'description' => 'Custom web application module composition.',
    'required' => [
        'core.foundation',
        'core.kernel',
    ],
    'modules' => [
        'platform.logging',
    ],
    'targetModules' => [
        'api' => [],
        'console' => [],
        'web' => [
            'platform.http',
            'platform.http-app',
            'platform.problem-details',
            'platform.routing',
        ],
        'worker' => [],
    ],
    'featureBundles' => [],
    'metadata' => [],
];
```

This example uses implemented module IDs and the canonical eight-key schema. Foundation and Kernel are common required roots, Logging is a common selectable root, and HTTP runtime modules are Web-local selectable roots.

`platform.cli` is not declared in the preset. Kernel adds it as a mandatory role-required root when composing Console.

### 2.1 Preset name policy

Custom names MUST:

- match `^[a-z][a-z0-9-]{0,63}$` (maximum 64 bytes);
- match the PHP filename exactly, excluding `.php`;
- differ from `micro`, `express`, `hybrid`, and `enterprise`.

For example, `my-web` and `worker-lite` are valid names. `MyWeb`, `my_web`, and a file attempting to redefine `micro` are invalid.

An application MUST NOT place `micro.php`, `express.php`, `hybrid.php`, or `enterprise.php` in its Custom preset directory. Existing reserved regular files or symbolic links are rejected **even when another preset is selected**.

### 2.2 Schema version 1

The returned PHP array MUST contain exactly these top-level keys:

| Key              | Contract                                                                                                                                   |
|------------------|--------------------------------------------------------------------------------------------------------------------------------------------|
| `schemaVersion`  | Integer `1`.                                                                                                                               |
| `name`           | Safe preset name equal to the requested filename.                                                                                          |
| `description`    | `null` or a non-empty safe description (maximum 512 bytes).                                                                                |
| `required`       | List of common non-excludable canonical runtime module IDs.                                                                                |
| `modules`        | List of common selectable canonical runtime module IDs.                                                                                    |
| `targetModules`  | Exact map containing `api`, `console`, `web`, and `worker`, each mapped to a list of target-local selectable canonical runtime module IDs. |
| `featureBundles` | Deterministic JSON-like policy map.                                                                                                        |
| `metadata`       | Deterministic JSON-like metadata map.                                                                                                      |

All eight top-level keys are required, including `featureBundles` and `metadata` when empty. The `targetModules` map MUST declare all four canonical application target keys, including targets whose selectable root lists are empty.

Module root declarations MUST satisfy these rules:

- `required`, `modules`, and each individual `targetModules` list MUST contain unique canonical `ModuleId` strings.
- `required` and `modules` MUST NOT overlap.
- Each individual target-local root list MUST be disjoint from both `required` and `modules`.
- The same module MAY appear independently in different target-local root lists.
- An empty target-local root list is valid. It does not imply an empty runtime `ModulePlan`: common roots, role-required roots, explicit local inclusions, and their dependencies remain applicable.

Unexpected top-level keys, missing or unexpected `targetModules` keys, non-list module collections, and wrapper structures such as `['kernel' => ...]` are rejected.

`featureBundles` and `metadata` are descriptive/policy data; adding values to them does not create Composer package requirements or substitute for installed module descriptors. Consult `docs/ssot/modes.md` for their allowed nested-value, size, and safety limits.

---

## 3) Select the Custom preset for an active target

File: `config/app.php`

```php
<?php

declare(strict_types=1);

return [
    'activeTargets' => [
        'web',
    ],
    'presets' => [
        'web' => 'my-web',
    ],
];
```

`activeTargets` declares configuration-owned application membership. `presets` selects the effective preset **per target**; it does not add targets by itself.

Supported application target names are `api`, `console`, `web`, and `worker`. `BootstrapSourceSnapshot::effectiveActiveTargets()` uses `['web']` when configured `activeTargets` is absent. An explicitly empty list is invalid.

`BootstrapSourceSnapshot::effectiveProjectTargets()` derives effective project membership by including the mandatory Console source host independently of explicitly configured membership.

For example:

| Configured `activeTargets` | Effective configured membership | Effective project membership |
|----------------------------|---------------------------------|------------------------------|
| `['web']`                  | `['web']`                       | `['console', 'web']`         |
| `['worker']`               | `['worker']`                    | `['console', 'worker']`      |
| `['console']`              | `['console']`                   | `['console']`                |
| absent                     | `['web']`                       | `['console', 'web']`         |

Configured installation independently resolves each target in effective project membership and reconciles their physical Composer dependency union.

Effective project membership does not modify the configured `activeTargets` value, activate multiple runtime applications, or replace explicit runtime target selection.

A global `preset` may provide a fallback for targets without a target-specific selection. The Kernel's default is `kernel.boot.default_preset = micro` when no higher-priority preset applies.

### 3.1 Equivalent dotenv input

Instead of putting the example selection in `config/app.php`, the following Phase A inputs may be supplied through an applicable dotenv source:

```dotenv
CORETSIA_BOOT_ACTIVE_TARGETS=["web"]
CORETSIA_BOOT_PRESETS={"web":"my-web"}
```

The effective values depend on the canonical Phase A source precedence and frozen `strict_dotenv` / `allow_system` policy. Process environment keys are not always authoritative: under `strict_dotenv`, process bootstrap overrides are not accepted as configuration sources.

Do not create a second, application-specific dotenv parser or a separate preset registry. See `docs/ssot/config-precedence-matrix.md` and `docs/ssot/config-merge-order.md` for the source-merge contracts.

---

## 4) Plan, review, and apply physical dependencies

Prerequisite: the Skeleton's Kernel-only Composer bootstrap is installed and the project-root `coretsia` launcher is available.

Run from the **Skeleton application root**:

```bash
php coretsia plan
php coretsia review
php coretsia apply
```

- `plan` builds a project-wide installation plan without Composer effects.
- `review` performs read-only reconciliation and validation without intentionally changing installed dependencies.
- `apply` is the effectful operation. It re-resolves configuration under the existing project lock, reconciles managed Composer requirements, and performs fresh-process installed verification.

The same adapter can be invoked directly:

```bash
php bin/dependency-sync.php plan
php bin/dependency-sync.php review
php bin/dependency-sync.php apply
```

DependencySync obtains configured application membership from Phase A configuration and uses the canonical effective project membership, including mandatory Console composition. `--target` is not supported by these three operations.

For a temporary, non-persistent preview of this Custom preset, `plan` and `review` allow:

```bash
php coretsia plan --preset=web=my-web
php coretsia review --preset=web=my-web
```

A temporary preset override must reference a target within effective project membership.

`apply` MUST NOT receive `--preset`. To install a Custom composition, select it persistently through the effective Phase A configuration before running `apply`.

Only `apply` accepts the existing effect-authorization flags when needed:

```text
--allow-composer-scripts
--allow-composer-plugins
--allow-broad-update
--allow-repair
```

These flags do not alter preset ownership or module-selection rules. DependencySync preserves its machine JSON result/error protocol and existing Composer failure/recovery policy.

---

## 5) Runtime modules versus Composer packages

A Custom preset defines **runtime selection intent**, not arbitrary package-install instructions.

The Kernel validates two separate boundaries:

1. **Installation planning:** the release installation catalog supplies known module metadata, dependency closure, and the managed Composer requirements union across all targets in effective project membership, including Console.
2. **Runtime composition:** installed Composer module metadata is discovered and validated to build a target-local `ModulePlan`.

For the Web target using the Custom preset in section 2, the selected roots are:

```text
required: core.foundation, core.kernel
modules: platform.logging
targetModules.web: platform.http, platform.http-app, platform.problem-details, platform.routing
role-required roots: none
```

The resolved Web runtime dependency closure is:

```text
core.foundation
core.kernel
platform.errors
platform.http
platform.http-app
platform.logging
platform.problem-details
platform.redaction
platform.routing
```

With the configuration in section 3, Console independently uses the default Micro preset unless another effective Console preset is selected.

Its selected roots are:

```text
required: core.foundation, core.kernel
modules: platform.logging
targetModules.console: none
role-required roots: platform.cli
```

The resolved Console runtime dependency closure is:

```text
core.foundation
core.kernel
platform.cli
platform.errors
platform.logging
platform.redaction
```

`platform.errors` and `platform.redaction` participate through canonical module dependencies where required. They do not need to be declared as additional preset roots.

The physical installation contains the dependency union of both compositions. It does not enable `platform.cli` in Web or import the Web HTTP runtime graph into Console.

A module MUST have an implemented runtime descriptor and must be available through the applicable discovery/catalog boundary. Listing an invented or future module ID in `modules` does not create its implementation or make Composer install it automatically.

Common `required` entries and role-required roots cannot be removed by target-local exclusions. Common and target-local selectable roots can be excluded when doing so does not violate required dependencies or graph conflict rules.

`platform.cli` is mandatory and non-excludable for Console. It MUST NOT participate in any non-Console runtime `ModulePlan`, whether selected through a canonical preset, a Custom preset, an explicit module inclusion, or a transitive runtime dependency.

Admitted Console command contributions do not activate their owning runtime modules, import foreign default configuration, or extend the Console runtime dependency closure. Physical installation, runtime-module selection, and command applicability remain separate boundaries.

### 5.1 Optional target-local module overrides

A Custom preset may use the same target-local overrides as canonical presets. For example, to omit the selectable Logging root for `web`:

```php
'moduleOverrides' => [
    'web' => [
        'exclude' => [
            'platform.logging',
        ],
    ],
],
```

Place this entry inside the array returned by `config/app.php`. The Kernel still validates dependency closure: excluding a module needed by another enabled module fails rather than silently breaking its graph.

Explicit module inclusions can extend an individual target's selectable roots. For example, when using a preset with no Worker-local default roots, the application can explicitly select the Worker runtime:

```php
'moduleOverrides' => [
    'worker' => [
        'include' => [
            'platform.worker',
        ],
    ],
],
```

This inclusion applies only to the Worker runtime composition. The Worker target must also belong to effective project membership to support `worker:start`.

Similarly, a Custom preset without HTTP defaults can select HTTP runtime functionality explicitly for Web:

```php
'moduleOverrides' => [
    'web' => [
        'include' => [
            'platform.http',
            'platform.http-app',
            'platform.problem-details',
            'platform.routing',
        ],
    ],
],
```

These overrides do not change the canonical preset resources or impose the selected modules on another target. Additional HTTP or Worker functionality may be selected for a compatible target subject to canonical dependencies, conflicts, exclusions, and application-role policy.

Excluding a runtime module for one target does not automatically uninstall its Composer package if another target in effective project membership requires it. Console contribution declarations do not independently retain otherwise removable Composer packages.

### 5.2 HTTP-free queue Worker composition

A Custom preset can select the Worker runtime independently of HTTP and Routing.

File: `config/modes/worker-lite.php`

```php
<?php

declare(strict_types=1);

return [
    'schemaVersion' => 1,
    'name' => 'worker-lite',
    'description' => 'Queue Worker application module composition.',
    'required' => [
        'core.foundation',
        'core.kernel',
    ],
    'modules' => [
        'platform.logging',
    ],
    'targetModules' => [
        'api' => [],
        'console' => [],
        'web' => [],
        'worker' => [
            'platform.worker',
        ],
    ],
    'featureBundles' => [],
    'metadata' => [],
];
```

Select this preset for Worker through `config/app.php`:

```php
'activeTargets' => [
    'worker',
],
'presets' => [
    'worker' => 'worker-lite',
],
```

With no additional runtime module selections or dependencies, the resolved Worker runtime dependency closure is:

```text
core.foundation
core.kernel
platform.logging
platform.redaction
platform.worker
```

The mandatory Console source host is composed independently and receives its role-required `platform.cli` root.

This composition does not require `platform.http`, `platform.http-app`, `platform.problem-details`, or `platform.routing` in the Worker runtime plan.

The Worker target uses `worker.task_type = queue` by default. The application or an installed adapter MUST provide exactly one compatible queue task-source contribution through the canonical `worker.task_source` tag. Selecting the Worker module does not itself supply a concrete task source.

After configuring the required task source and completing `plan`, `review`, and `apply`, prepare and verify Worker runtime artifacts explicitly:

```bash
php coretsia config:compile --target=worker
php coretsia cache:verify --target=worker
php coretsia worker:start
```

`worker:start` is a fixed-target Worker command. It does not accept `--target` or `--app`.

The canonical Hybrid and Enterprise presets also select `platform.worker` by default for Worker without default HTTP runtime roots. Micro and Express require explicit Worker module selection.

See `docs/ssot/worker-task-sources.md`, `docs/ssot/worker-process-bootstrap.md`, and `docs/architecture/worker.md` for task-source, runtime-driver, child-process, and lifecycle requirements.

---

## 6) Validation, determinism, and failure behavior

- The selected PHP preset is loaded through the Kernel-owned, namespace-bound `FilesystemModePresetLoader` and validated by `ModePresetSchemaValidator`.
- Custom source directories and existing files must remain within their owning application root; invalid symlinks and path escapes fail closed.
- Preset loading is not a general-purpose extension bootstrap. Files SHOULD return deterministic, data-only arrays without side effects, output, environment mutation, secrets, or runtime service construction.
- A missing Custom file is a missing preset. It does not fall back to Kernel-owned presets.
- Invalid names, malformed schema, overlapping module lists, unknown catalog modules, and dependency conflicts are rejected by their respective existing Kernel owners.
- During effectful synchronization, changes to effective project membership, effective presets, or installation-relevant target-local module overrides between approval and locked replan cause a project-state mismatch **before Composer effects**.
- Unrelated source provenance, debug flags, and artifact cache location do not change the canonical installation identity by themselves.

Ordinary PHP output written while the selected preset executes is contained by the Kernel loader, but applications MUST NOT rely on output, direct stream writes, output-buffer manipulation, or process termination as part of preset behavior.

---

## 7) Common failures and fixes

### 7.1 Custom file not found

Check that `config/modes/my-web.php` exists **under the Skeleton application root**, and that the filename and returned `name` are identical. No canonical fallback is performed for missing Custom presets.

### 7.2 Invalid schema or module IDs

Verify the exact eight-key schema, `schemaVersion => 1`, list-shaped `required` and `modules`, and the exact `targetModules` map containing `api`, `console`, `web`, and `worker`.

Check that every target-local value is a module list, that module IDs are canonical and unique within each list, and that all required/common/target-local overlap constraints are satisfied.

For example, omitting `targetModules`, omitting its `console` key when the Console list is empty, or declaring the same module in both `modules` and `targetModules.web` produces an invalid preset.

Verify that each requested module is implemented and supported by the applicable installation catalog.

### 7.3 Canonical preset override rejected

Remove reserved filenames (`micro.php`, `express.php`, `hybrid.php`, `enterprise.php`) from the application-owned Custom preset directory. Do not attempt to replace Kernel-owned canonical resources.

### 7.4 `--target` or `apply --preset` rejected

Move application membership to `activeTargets` and persistent Custom selection to `presets` in Phase A configuration. Use `--preset=target=name` only for `plan` or `review`. Kernel Ops commands are separate and may still require `--target` for an explicit runtime operation target.

### 7.5 A module is selected but unavailable

Confirm it is present in the canonical release installation catalog, is implemented as a runtime module, and has compatible dependencies. `plan`/`review` expose the intended project-wide installation closure; `apply` is required for physical dependency reconciliation. Do not attempt to repair this by editing Kernel ModePreset resources or generated catalog metadata by hand.

Verify application-role policy separately. `platform.cli` cannot be excluded from Console or selected for another application target, including through transitive dependencies.

A physically installed command-owning package does not necessarily provide every command for every target. Inspect the effective available command catalog using `php coretsia list` and the applicable target-local module plan using `php coretsia debug:modules --target=<target>`.

---

## 8) Related documentation

- `docs/ssot/modes.md` — canonical mode names, preset schema, Custom namespace ownership, and target-local selection.
- `docs/ssot/application-dependency-sync.md` — configuration-owned installation, Composer reconciliation, verification, and recovery.
- `docs/ssot/modules-and-manifests.md` — runtime ModulePlan and discovery contracts.
- `docs/ssot/config-precedence-matrix.md` — bootstrap source precedence and environment policies.
- `docs/ssot/config-merge-order.md` — structured bootstrap merge and absence/empty semantics.
- `docs/guides/commands.md` — canonical command catalog.
