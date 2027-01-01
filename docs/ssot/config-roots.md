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

# Config Roots Registry (SSoT)

```yaml
owner: repo
```

This document is the canonical registry for reserved configuration roots.

## Goal

A single SSoT defines reserved config roots, ownership, defaults-file authority, rules-file authority, and declarative config ruleset invariants so configuration stays predictable across packages.

## Invariants (MUST)

- `config/<name>.php` MUST return the subtree for that root and MUST NOT repeat the root wrapper.
- Defaults for a config root MUST live in the owning package only.
- `config/rules.php` for a config root MUST be owned by the owning package only.
- Package `config/rules.php` files MUST return plain declarative ruleset arrays.
- Package `config/rules.php` files MUST NOT return callables, closures, objects, service instances, executable validators, or runtime wiring objects.
- Package-owned rules files define validation rules as data only.
- Runtime validation logic is kernel-owned and MUST be implemented by `ConfigKernel` / `ConfigValidator` using contracts such as `ConfigValidatorInterface`.
- Configuration ownership is defined exclusively by this config roots registry.
- Config roots and DTO policy are orthogonal mechanisms.
- PHP attributes MUST NOT replace package-owned config defaults or package-owned config rules.
- Each reserved config root MUST have exactly one owner `package_id`.
- Shared ownership of config defaults or rules is forbidden.
- This registry MAY be extended only with authorization from the owning package through direct modification of this file.
- Reserved configuration roots MUST be defined by canonical registry rows, not parallel placeholder declarations.

## Cemented Example (MUST)

### File: `config/foundation.php`

The defaults file MUST return the subtree without repeating the root key.

Valid shape:

```php
return [
    'container' => [
        // ...
    ],
    // ...
];
```

Invalid shape:

```php
return [
    'foundation' => [
        'container' => [
            // ...
        ],
    ],
];
```

Runtime code reads from the global config under the root key. Example:

```text
foundation.container.*
```

## Declarative Ruleset Files (MUST)

Package `config/rules.php` files define validation rules as declarative data.

A valid rules file returns a plain array:

```php
return [
    'container' => [
        'type' => 'map',
        'required' => false,
    ],
];
```

An invalid rules file returns executable behavior:

```php
return static function (array $config): void {
    // invalid
};
```

Invalid rule values include:

- callables
- closures
- objects
- service instances
- container references
- executable validators
- resources
- filesystem handles
- runtime wiring objects

Ruleset files are input data for `ConfigKernel` / `ConfigValidator`; they are consumed through contracts and are not validators themselves.

## Ownership Model (MUST)

For every reserved config root, the owning package exclusively owns:

- the canonical registry row in this document
- the defaults file for that root
- the rules file for that root
- the semantics and invariants for values stored under that root

Non-owner packages:

- MAY read existing config roots according to published owner semantics
- MUST NOT define competing defaults for an existing reserved root
- MUST NOT define competing `config/rules.php` authority for an existing reserved root
- MUST NOT redefine ownership of an existing reserved root

## Runtime Package Root Declaration (MUST)

A runtime package that owns a reserved config root MUST declare its package default file in Composer metadata:

```json
{
  "extra": {
    "coretsia": {
      "defaultsConfigPath": "config/<root>.php"
    }
  }
}
```

The declaration is logical package-relative metadata. It does not contain a package installation path.

Canonical config ownership identity is derived from module identity:

```text
package_id
= <module-layer>/<module-slug>
```

The Composer package name is not the config `package_id`; it is used only to resolve the exact physical package installation root during compile-host source construction.

Example:

```text
moduleId: platform.problem-details
package_id: platform/problem-details
root: problem_details
defaults: config/problem_details.php
rules: config/rules.php
```

This example intentionally demonstrates that the module slug and config root need not use the same spelling convention:

```text
module slug: problem-details
config root: problem_details
```

## Application Provider Composition (MUST)

Application-owned container provider composition is separate from ordinary application configuration roots.

The canonical declaration is `<applicationRoot>/apps/providers.php`. It is an application-owned PHP declaration consumed by the existing Kernel container provider plan. It is not a `config/<name>.php` defaults file, does not return a configuration subtree, and does not create a reserved `apps`, `application`, or `kernel` configuration root.

Bootstrap Phase A and application provider composition have separate responsibilities:

- Bootstrap Phase A resolves bootstrap-only application inputs from `config/app.php` and permitted environment sources, including configuration-owned application membership, preset selection, and target-local `moduleOverrides` inputs. Kernel module planning uses those inputs to resolve the selected runtime modules and dependency closure.
- `config/app.php` is a Bootstrap Phase A source only. It MUST NOT participate in ConfigKernel Phase B merging or establish an `app` configuration root.
- The application provider declaration contributes only selected-target container definition providers to the canonical provider plan, after enabled target-local runtime module providers and, for Console composition, admitted Console contribution providers.
- Application providers MUST NOT select, install, enable, or declare runtime module dependencies and MUST NOT participate in Composer installation planning.

The canonical declaration shape, selected-target admission, ordering, and failure policy are owned by [Runtime Container Definitions SSoT](./runtime-container-definitions.md). This registry does not duplicate or extend that contract.

Application provider registration MUST NOT add a configuration root, a key or namespace under the existing `kernel` root, a Bootstrap Phase A input, or a new configuration source.

It MUST NOT introduce another configuration loader, schema, merge policy, or discovery mechanism.

The existing `kernel` root remains owned by `core/kernel`, with its canonical defaults file and strict `schemaVersion: 1` ruleset unchanged. Its declared configuration shape and validation rules remain authoritative; application provider composition is not part of that namespace.

The `http_app` root remains runtime configuration owned by `platform/http-app`. It continues to hold route-middleware and argument admission policy, response mapping options, and observability flags.

Action services are not declared or mapped through this configuration root; they are admitted through the canonical `http_app.action` DI tag owned by `platform/http-app`.

## Console Contribution Configuration Boundary (MUST)

Package defaults, package rulesets, and the initial package-owned split-root set for ConfigKernel Phase B MUST be resolved from the enabled modules of the selected target-local `ModulePlan`.

`ConfigSourceLocationBuilder` derives package configuration sources from the selected ModulePlan and the corresponding installed module metadata, including `extra.coretsia.defaultsConfigPath`.

Console contribution declarations in `extra.coretsia.consoleProviders` belong to container provider composition, not configuration source selection.

Admission of an `enabled` or `installed-project` Console contribution MUST NOT:

- enable the owning runtime module in the Console ModulePlan;
- add a foreign runtime configuration root;
- load package defaults or rulesets solely because the contribution provider is admitted;
- import configuration sources or resolved configuration from another application target;
- introduce an independent configuration source or merge policy.

Physical package installation and effective project membership alone do not select package configuration sources.

When an owning module is enabled in the selected target-local ModulePlan, its package defaults and rulesets participate through the ordinary module-owned configuration source contract.

Application-owned configuration sources remain subject to the canonical aggregate-root, split-root, source precedence, and validation contracts.

Console provider admission and runtime-module enablement are defined by [Modules and Manifests SSoT](./modules-and-manifests.md). Container composition is defined by [Runtime Container Definitions SSoT](./runtime-container-definitions.md).

## CLI Configuration Ownership (MUST)

The `cli` configuration root is owned exclusively by `platform/cli`.

Command discovery uses actual admitted `cli.command` DI registrations, not a configuration-defined command registry.

The `cli.commands.overrides` configuration map contains presentation overrides indexed by canonical command name.

Each override MAY contain only:

- `summary`: a valid command summary;
- `hidden`: a boolean presentation flag;
- `group`: a valid command group.

ConfigKernel Phase B validates the structural configuration shape. `CommandOverrides` owns canonical command-name validation, permitted field admission, and deep override value validation.

Every override MUST be validated independently of command registration and applicability. A valid override for an unregistered command remains unapplied. A valid override for an unavailable command MUST NOT make that command available or invalidate catalog construction solely because the command is unavailable.

An invalid override MUST fail validation even when its command is unregistered or unavailable.

Presentation overrides MUST NOT modify command identity, service identity, arguments, options, static execution scope, trusted provider origin, effective targets, command availability, or original tag metadata.

The `hidden` flag affects presentation only. An available hidden command remains accessible through explicit help and normal command dispatch.

Command scope, owner identity, target applicability, and availability MUST be derived through the canonical command metadata and trusted container composition contracts.

They MUST NOT introduce a configuration-defined scope or availability registry, a new configuration root, or an alternative command discovery mechanism.

The canonical CLI command metadata, scope, and presentation contracts are defined by [Tags SSoT](./tags.md).

## Reserved Config Roots (MUST)

| root              | owner package_id           | defaults file                                                  | rules file                                           | notes                                                                                      |
|-------------------|----------------------------|----------------------------------------------------------------|------------------------------------------------------|--------------------------------------------------------------------------------------------|
| `cli`             | `platform/cli`             | `packages/platform/cli/config/cli.php`                         | `packages/platform/cli/config/rules.php`             | Canonical CLI root.                                                                        |
| `errors`          | `platform/errors`          | `packages/platform/errors/config/errors.php`                   | `packages/platform/errors/config/rules.php`          | Platform errors root.                                                                      |
| `foundation`      | `core/foundation`          | `packages/core/foundation/config/foundation.php`               | `packages/core/foundation/config/rules.php`          | Runtime core root.                                                                         |
| `kernel`          | `core/kernel`              | `packages/core/kernel/config/kernel.php`                       | `packages/core/kernel/config/rules.php`              | Runtime kernel root.                                                                       |
| `http`            | `platform/http`            | `packages/platform/http/config/http.php`                       | `packages/platform/http/config/rules.php`            | Platform HTTP root.                                                                        |
| `http_app`        | `platform/http-app`        | `packages/platform/http-app/config/http_app.php`               | `packages/platform/http-app/config/rules.php`        | HttpApp runtime policy; action services are admitted separately through `http_app.action`. |
| `logging`         | `platform/logging`         | `packages/platform/logging/config/logging.php`                 | `packages/platform/logging/config/rules.php`         | Platform logging root.                                                                     |
| `metrics`         | `platform/metrics`         | `packages/platform/metrics/config/metrics.php`                 | `packages/platform/metrics/config/rules.php`         | Platform metrics root.                                                                     |
| `routing`         | `platform/routing`         | `packages/platform/routing/config/routing.php`                 | `packages/platform/routing/config/rules.php`         | compiled routing artifact + runtime router settings                                        |
| `tracing`         | `platform/tracing`         | `packages/platform/tracing/config/tracing.php`                 | `packages/platform/tracing/config/rules.php`         | Platform tracing root.                                                                     |
| `worker`          | `platform/worker`          | `packages/platform/worker/config/worker.php`                   | `packages/platform/worker/config/rules.php`          | Long-running worker runtime root.                                                          |
| `problem_details` | `platform/problem-details` | `packages/platform/problem-details/config/problem_details.php` | `packages/platform/problem-details/config/rules.php` | Platform problem-details root.                                                             |

## Registry Extension Requirements (MUST)

A reserved config root MUST be registered in this file before scaffolding a new runtime package that owns it.

For each reserved config root, the owning package MUST:

1. add or update the canonical registry row in `docs/ssot/config-roots.md`
2. define the owner package defaults file for that root
3. define the owner package rules file for that root
4. declare `extra.coretsia.defaultsConfigPath` as the package-relative `config/<root>.php` path in the owning runtime package

Parallel placeholder notes are not a substitute for updating the canonical registry.

## Non-goals / Clarifications (MUST)

- This registry governs reserved config roots, ownership, defaults-file authority, rules-file authority, and declarative rules-file authority.
- This registry does not define config merge implementation.
- This registry does not define config validation implementation.
- This registry does not define config artifact schema.
- This registry does not turn DTO attributes into configuration ownership.
- PHP attributes and configuration roots are orthogonal and MUST NOT be conflated.

## Cross-references

- [SSoT Index](./INDEX.md)
- [Config and env SSoT](./config-and-env.md)
- [Runtime Container Definitions SSoT](./runtime-container-definitions.md)
- [Tags SSoT](./tags.md)
- [ADR-0023: Kernel Bootstrap Phase A](../adr/ADR-0023-kernel-bootstrap-phase-a.md)
