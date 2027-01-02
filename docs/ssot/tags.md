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

# Tag Registry (SSoT)

```yaml
owner: repo
```

This document is the canonical registry for reserved DI tags.

## Goal

A single SSoT defines reserved DI tags, ownership, and naming rules so discovery and wiring stay deterministic and conflict-free.

## Invariants (MUST)

- This registry MUST be the canonical source for reserved DI tag names.
- Every reserved tag MUST have exactly one owner `package_id`.
- Shared ownership is forbidden.
- Only the declared semantic owner package may authorize introducing or modifying a reserved tag entry.
- Registry rows MAY exist independently of whether the semantic owner package currently registers runtime services for that tag.
- Every Coretsia-reserved DI tag identifier MUST be declared in `Coretsia\Foundation\Tag\ReservedTags`.
- Runtime packages MUST NOT define additional code-level registries for Coretsia-reserved DI tag identifiers.
- `ReservedTags` owns tag identifier strings only.
- Tag-specific semantics, metadata schema, mapper or command dispatch, validation, and consumer behavior remain owned by the semantic owner package declared in this SSoT. Deterministic tag enumeration order and duplicate-registration handling remain owned by Foundation `TagRegistry`.
- Non-owner packages MAY use existing reserved tags, but MUST NOT redefine competing semantics or competing meta-schema for the same tag.
- Raw literal tag strings are allowed in docs, tests, and fixtures for readability, but MUST NOT be the preferred runtime-code pattern.

## Naming Rules (MUST)

- Tag names MUST use dot-separated tokens.
- Tag names MUST be lowercase.
- Digits and `_` are allowed inside a token.
- Whitespace is forbidden.
- Canonical regex:

```text
^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)*$
```

## Ownership Model (MUST)

For every reserved tag, this SSoT declares a semantic owner package.

`Coretsia\Foundation\Tag\ReservedTags` owns the tag identifier string.

The semantic owner package owns:

- metadata schema, if any
- runtime consumer behavior
- discovery semantics
- dispatch/execution semantics, if any
- validation semantics

Non-owner packages:

- MAY use existing reserved tags
- MUST NOT define competing public tag APIs for the same tag
- MUST NOT define competing meta keys or competing semantics for the same tag

## Reserved Prefixes (MUST)

Resolution is single-choice. The first matching rule wins. Exact-match rules and more-specific rules take precedence over broader prefix rules.

| pattern             | owner package_id    | notes                                                              |
|---------------------|---------------------|--------------------------------------------------------------------|
| `kernel.reset`      | `core/foundation`   | Reserved canonical default reset-discovery tag name.               |
| `kernel.stateful`   | `core/foundation`   | Fixed enforcement marker.                                          |
| `kernel.hook.*`     | `core/kernel`       | Kernel lifecycle hook namespace.                                   |
| `kernel.*`          | `core/kernel`       | Applies to all other `kernel.*` tags not captured by earlier rows. |
| `http.middleware.*` | `platform/http`     | Canonical HTTP middleware slot namespace.                          |
| `http_app.action`   | `platform/http-app` | Explicit application action service admission.                     |
| `cli.*`             | `platform/cli`      | Canonical CLI discovery namespace.                                 |
| `error.*`           | `platform/errors`   | Canonical error discovery namespace.                               |
| `health.*`          | `platform/health`   | Reserved now; owner package may be introduced later.               |
| `routing.*`         | `platform/routing`  | Canonical route provider discovery namespace.                      |
| `worker.*`          | `platform/worker`   | Worker task-source extension namespace.                            |

## Reserved Tag Registry (MUST)

Stability enum is single-choice:

- `stable`
- `experimental`
- `deprecated`

| tag                           | owner package_id    | purpose                                        | stability      | notes                                                       |
|-------------------------------|---------------------|------------------------------------------------|----------------|-------------------------------------------------------------|
| `cli.command`                 | `platform/cli`      | CLI command discovery.                         | `stable`       | Canonical CLI discovery tag.                                |
| `error.mapper`                | `platform/errors`   | Error mapper discovery.                        | `stable`       | Canonical discovery point for error mapping components.     |
| `health.check`                | `platform/health`   | Health check discovery.                        | `experimental` | Reserved baseline row; owner package is future-facing.      |
| `http.middleware.app`         | `platform/http`     | Main application middleware slot.              | `stable`       | Canonical HTTP middleware taxonomy.                         |
| `http.middleware.app_post`    | `platform/http`     | Post-application middleware slot.              | `stable`       | Canonical HTTP middleware taxonomy.                         |
| `http.middleware.app_pre`     | `platform/http`     | Pre-application middleware slot.               | `stable`       | Canonical HTTP middleware taxonomy.                         |
| `http.middleware.route`       | `platform/http`     | Main route-scoped middleware slot.             | `stable`       | Canonical HTTP middleware taxonomy.                         |
| `http.middleware.route_post`  | `platform/http`     | Post-route middleware slot.                    | `stable`       | Canonical HTTP middleware taxonomy.                         |
| `http.middleware.route_pre`   | `platform/http`     | Pre-route middleware slot.                     | `stable`       | Canonical HTTP middleware taxonomy.                         |
| `http.middleware.system`      | `platform/http`     | Main system middleware slot.                   | `stable`       | Canonical HTTP middleware taxonomy.                         |
| `http.middleware.system_post` | `platform/http`     | Post-system middleware slot.                   | `stable`       | Canonical HTTP middleware taxonomy.                         |
| `http.middleware.system_pre`  | `platform/http`     | Pre-system middleware slot.                    | `stable`       | Canonical HTTP middleware taxonomy.                         |
| `http_app.action`             | `platform/http-app` | Explicit application action service admission. | `stable`       | Canonical HttpApp action service admission.                 |
| `kernel.hook.after_uow`       | `core/kernel`       | Post-unit-of-work lifecycle hook discovery.    | `stable`       | Canonical kernel lifecycle hook.                            |
| `kernel.hook.before_uow`      | `core/kernel`       | Pre-unit-of-work lifecycle hook discovery.     | `stable`       | Canonical kernel lifecycle hook.                            |
| `kernel.reset`                | `core/foundation`   | Reset-capable service discovery.               | `stable`       | Reserved canonical default reset-discovery tag name.        |
| `kernel.stateful`             | `core/foundation`   | Stateful-service enforcement marker.           | `stable`       | Fixed enforcement marker.                                   |
| `routing.route_provider`      | `platform/routing`  | Route provider discovery.                      | `stable`       | Canonical discovery point for explicit route compilation.   |
| `worker.task_source`          | `platform/worker`   | Worker task-source discovery.                  | `experimental` | Exact-one selection; metadata per `worker-task-sources.md`. |

## `cli.command` Contract (MUST)

`cli.command` is owned by `platform/cli`; `Coretsia\Foundation\Tag\ReservedTags::CLI_COMMAND` supplies only its canonical identifier.

Command services MAY be registered by native runtime-module providers, admitted Console contribution providers, and selected application-owned Console providers without a platform/cli dependency on the contributing package.

### Command identity and metadata

- Every `cli.command` service id MUST be the exact, case-sensitive command-class FQCN. The class MUST exist, be concrete, and be registered under that same class FQCN as its service id. All normal and external command services MUST implement `Coretsia\Contracts\Cli\Command\CommandInterface`. The sole exception is the exact built-in `Coretsia\Platform\Cli\Command\WorkflowRunCommand` service id, which MUST implement the internal `Coretsia\Platform\Cli\Runner\CompositeCommandInterface` and MUST NOT implement `CommandInterface`. This platform-owned exception is not available to external command-owner packages. Aliases and unrelated service ids are invalid.
- Each command class MUST expose typed public constants `string NAME`, `string SUMMARY`, `string GROUP`, `bool HIDDEN`, `array ARGUMENTS`, `array OPTIONS`, and `array SCOPE`. The owning provider MUST derive tag metadata from those constants; command identity and scope MUST NOT be separately invented in the provider.
- The tag metadata map MUST contain exactly the following seven keys:

```text
name
summary
group
hidden
arguments
options
scope
```

- Composite execution capability MUST NOT be encoded as an additional tag metadata field. The exact seven-key metadata contract and corresponding seven typed public command constants apply equally to normal commands and the single allowlisted built-in composite command. The internal `normal|composite` execution kind is derived only from the validated service-id class.
- `name`, `summary`, and `group` are strings; `hidden` is a boolean; `arguments` and `options` are ordered lists of descriptor maps. Argument descriptors use exactly `name|summary|required|variadic`; option descriptors use exactly `name|summary|value|repeatable`. All entries MUST satisfy the owner-defined schema in `CommandTagSchema`.
- The `scope` map MUST satisfy the canonical static execution scope contract below.
- Top-level metadata keys `priority`, `mode`, `origin`, `owner`, `enabledTargets`, `effectiveTargets`, and every other unknown metadata key are forbidden. An owner-defined command option inside `options` is distinct from a top-level tag metadata field and MUST NOT affect Kernel preset selection implicitly.
- Before any command service is resolved or instantiated, the catalog MUST validate the class FQCN, the required execution interface, the exact metadata schema, public typed command constants, and canonical equality of tag metadata with class constants. The built-in composite service MUST NOT implement both execution interfaces. Class reflection/autoloading for validation does not authorize service resolution.
- The lazily resolved command service's `name()` MUST match its descriptor's `name`, for both normal and composite commands.

### Static execution scope

The `scope` metadata record MUST contain exactly:

```text
kind
targets
selector
```

Its canonical descriptor-safe shape is:

```text
array{
    kind: 'project'|'target'|'console',
    targets: list<array{app: string}>,
    selector: string|null
}
```

Each static target record MUST contain exactly the `app` key with a canonical AppTarget token: `api`, `console`, `web`, or `worker`.

Static targets MUST be unique and normalized by byte-order `strcmp` of their `app` values.

The permitted execution scope forms are:

| Scope kind | Static `targets`                       | `selector`           | Execution semantics                                                        |
|------------|----------------------------------------|----------------------|----------------------------------------------------------------------------|
| `project`  | `[]`                                   | `null`               | Project-wide operation without an application execution-target selection.  |
| `console`  | `[['app' => 'console']]`               | `null`               | Operation local to the Console application.                                |
| `target`   | Exactly one canonical target record    | `null`               | Operation with one statically fixed execution target.                      |
| `target`   | Non-empty canonical target-record list | Declared option name | Operation requiring explicit selection of one applicable execution target. |

A non-null selector MUST identify an option declared by the same command with `value = 'required'` and `repeatable = false`.

The selector option MUST be explicitly supplied during execution. A singleton effective target set MUST NOT remove an explicitly declared selector requirement.

A null selector MUST NOT mean an unspecified or automatically inferred execution target. For `target` scope it identifies the single statically declared target. For `project` and `console` scope no execution-target selector is permitted.

Examples of canonical `SCOPE` declarations:

```php
public const array SCOPE = [
    'kind' => 'project',
    'targets' => [],
    'selector' => null,
];
```

```php
public const array SCOPE = [
    'kind' => 'console',
    'targets' => [
        ['app' => 'console'],
    ],
    'selector' => null,
];
```

```php
public const array SCOPE = [
    'kind' => 'target',
    'targets' => [
        ['app' => 'worker'],
    ],
    'selector' => null,
];
```

```php
public const array SCOPE = [
    'kind' => 'target',
    'targets' => [
        ['app' => 'api'],
        ['app' => 'web'],
    ],
    'selector' => 'app',
];
```

Static scope declares the command's execution-target semantics. It does not establish effective project membership, owner-module enablement, or destination runtime readiness.

`CommandScope::toArray()` exports the canonical descriptor-safe scope record. `CommandScope::targets()` exposes the normalized static target tokens as a list of strings.

Effective command targets and public command output use canonical target-string lists rather than descriptor-safe static target records.

Static scope metadata remains subject to canonical Foundation descriptor safety and compiled-container validation. Raw PHP callable-shaped arrays remain forbidden; command scope does not authorize a CLI-specific compiler exception.

### Trusted command origin and effective applicability

Kernel-owned Console composition supplies the canonical `Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface`.

The context exposes effective project membership through `projectTargets()` and trusted origin for each actual command service id through `originForService(string $serviceId)`.

Each trusted origin record contains exactly:

```text
array{
    kind: 'native'|'contribution'|'project-contribution'|'application',
    moduleId: string|null,
    providerClass: string,
    enabledTargets: list<string>
}
```

Origin semantics are:

- `native`: registration by an enabled local runtime-module provider.
- `contribution`: registration by an admitted `enabled` Console provider declaration.
- `project-contribution`: registration by an admitted `installed-project` Console provider declaration.
- `application`: registration by a selected application-owned Console provider.

The origin MUST be derived from actual canonical provider composition and registration evidence, not from command tag metadata, presentation configuration, service class naming conventions, or independent Composer discovery by the CLI catalog.

For module-owned origins, `moduleId` MUST identify the canonical owner module. `enabledTargets` MUST contain actual successful owner-enabled project target membership, unique and sorted in byte order.

An installed-project origin retains its actual owner-enabled target membership, which MAY be empty. Its admission does not establish runtime-module enablement.

For application-owned origins, `moduleId` MUST be `null` and `enabledTargets` MUST be exactly `['console']`, identifying the actual provider composition target.

Missing or malformed trusted origin records MUST fail catalog validation.

Effective applicability is derived as follows:

- Native and ordinary enabled module-owned registrations use effective project membership intersected with actual owner-enabled target membership.
- Application-owned registrations use effective project membership for destination-target applicability without fabricating module enablement.
- Protected native Kernel Ops commands use effective project membership, including members whose target-local module resolution failed.
- An ordinary project-scope command requires a non-empty eligible owner or application target set and exposes an empty effective target list.
- Console-local and target-scoped commands require a non-empty intersection of their static target set and eligible target membership.
- An admitted installed-project contribution is available independently of owner-module enablement and MUST declare project scope with `targets = []` and `selector = null`.

Project scope defines execution semantics, not provider admission policy. An ordinary enabled provider MUST NOT acquire installed-project applicability merely by declaring project scope.

An unavailable command does not participate in the final available command catalog.

The canonical provider contribution admission and exclusion policy is defined by `docs/ssot/modules-and-manifests.md`.

### Catalog admission and deterministic registration

- `TagRegistry::all(ReservedTags::CLI_COMMAND)` defines the canonical deterministic order: actual tag priority descending, then service id ascending under byte-order `strcmp`. The CLI consumer MUST preserve this output without introducing independent tag ordering or duplicate collapse.
- All `cli.command` registrations MUST use actual `TaggedService::priority() === 0`. A non-zero actual priority MUST fail before descriptor construction and MUST NOT be normalized, ignored, or overwritten. The actual priority field is separate from the forbidden `priority` metadata key.
- Foundation `TagRegistry` uses first-wins semantics for repeated registrations of the same `(tag, serviceId)`. Kernel provider-origin admission MUST reject cross-origin command service claims and conflicting command service binding replacements before generic tag deduplication can conceal them.
- The CLI consumer MUST NOT reconstruct or revalidate entries discarded by ordinary registry duplicate handling.
- Two distinct service ids declaring the same command `name` MUST fail deterministically, not silently override one another.
- The protected built-in command names are `doctor`, `help`, `list`, `workflow:list`, `workflow:run`, `debug:modules`, `config:validate`, `config:debug`, `config:compile`, `config:hash`, and `cache:verify`.
- Only the exact protected built-in service identities with their trusted native `platform.cli` origins MAY claim these names. The first five commands declare project scope; the Kernel Ops commands declare target scope.
- The normal catalog includes the same `doctor` service identity used by the ultra-early doctor path.

### Presentation and execution

Catalog-view overrides MAY change only `summary`, `group`, or `hidden`. They MUST NOT change command identity, arguments, options, execution kind, static scope, trusted origin, effective availability, or original tag metadata.

Every configured presentation override MUST satisfy canonical field and value validation. A valid override for a command that is not currently available has no effect on the final available catalog.

The available catalog is shared by `list`, `help`, direct command dispatch, and workflow admission.

`list` and unqualified `help` omit hidden commands. A hidden but available command retains direct invocation and command-specific help by its canonical name.

Structured command presentation exposes:

- `scope`: the canonical static scope kind;
- `targets`: the effective target-string list;
- `selector`: the declared execution-target option name or `null`;
- `owner`: the canonical owner module id or `application` for an application-owned command.

Public command output MUST NOT expose provider class identities, internal origin records, raw tag metadata, or provider instances.

The optional `list --target=<target>` option is a presentation filter validated against effective project membership. It does not select a runtime execution target. The filter includes only descriptors whose effective target-string list contains the requested target.

Available project-scope commands appear in unfiltered discovery subject to ordinary hidden presentation policy and are excluded from every target-filtered list because their effective target list is empty.

Catalog construction, command discovery, effective availability calculation, and presentation MUST NOT eagerly resolve or instantiate the described command services.

Direct and workflow execution MUST use the same canonical input validation and effective applicability policy before selected command service resolution or entry into the ordinary CLI unit of work. Owner-specific destination admission and runtime validation remain authoritative where applicable.

Command applicability does not replace application authorization.

Command-owner packages MUST consume CLI command, input, and output functionality only through `Coretsia\Contracts\Cli\Command\CommandInterface`, `Coretsia\Contracts\Cli\Input\InputInterface`, and `Coretsia\Contracts\Cli\Output\OutputInterface`. They MUST NOT depend on concrete `platform/cli` implementations for command contribution or execution.

## `error.mapper` Contract (MUST)

`error.mapper` is owned by `platform/errors`; `Coretsia\Foundation\Tag\ReservedTags::ERROR_MAPPER` supplies only its canonical identifier.

Enabled runtime packages MAY contribute owner-specific `Coretsia\Contracts\Observability\Errors\ExceptionMapperInterface` services through this existing tag without taking ownership of canonical mapper discovery, ordering, or fallback selection.

- Every tagged service id MUST identify a container-registered service implementing `ExceptionMapperInterface`. Mapper services MUST be resolved lazily through `ContainerInterface::get($serviceId)` during mapper dispatch, not during registry construction.
- Tag metadata MUST be exactly `[]`. Unknown or non-empty metadata MUST invalidate only the affected mapper candidate.
- Mapper priority MUST be supplied through the canonical tag registration priority argument, not through metadata.
- `TagRegistry::all(ReservedTags::ERROR_MAPPER)` defines the canonical deterministic order: actual tag priority descending, then service id ascending under byte-order `strcmp`.
- `TagRegistry` uses first-wins semantics for duplicate `(tag, serviceId)` registrations. The Errors consumer MUST preserve the registry output without re-sorting, re-deduplicating, or constructing another mapper catalog.
- The registry MUST invoke valid mapper candidates in canonical order. A `null` result means continue to the next candidate. The first non-null `ErrorDescriptor` wins.
- Invalid metadata, service resolution failures, invalid service types, and mapper execution failures MUST be isolated to the affected candidate without preventing subsequent candidates from being considered.
- If every mapper returns `null`, all candidates fail, or no mapper is registered, the registry MUST return `null` to the canonical handler.
- `DefaultExceptionMapper` MUST NOT be registered under `error.mapper`. The fixed safe fallback is selected by `platform/errors` outside tagged discovery.
- Contributing packages MUST NOT introduce another reserved tag identifier, registry, ordering policy, fallback pipeline, or global error-handler binding.

## `routing.route_provider` Contract (MUST)

`routing.route_provider` is owned by `platform/routing`; `Coretsia\Foundation\Tag\ReservedTags::ROUTING_ROUTE_PROVIDER` supplies only its canonical identifier.

Enabled runtime packages MAY contribute owner-specific `Coretsia\Contracts\Routing\RouteProviderInterface` services through this tag.

- Every tagged service id MUST identify a container-registered service implementing `RouteProviderInterface`. Provider services MUST be resolved lazily through `ContainerInterface::get($serviceId)` during explicit route compilation, not during provider definition construction, runtime artifact hydration, or runtime route matching.
- Tag metadata MUST be exactly `[]`. Non-empty metadata is invalid.
- Provider priority MUST be supplied through the canonical tag registration priority argument, not through metadata.
- Provider registrations MUST be enumerated exclusively through `TagRegistry::all(ReservedTags::ROUTING_ROUTE_PROVIDER)`, which defines the canonical deterministic order: actual tag priority descending, then service id ascending under byte-order `strcmp`. The Routing consumer MUST preserve this output without re-sorting or re-deduplicating it.
- `TagRegistry` uses first-wins semantics for repeated registrations of the same `(tag, serviceId)`; later registrations are discarded and MUST NOT be reconstructed or revalidated by the Routing consumer.
- Each provider's `id()` MUST return a stable, non-empty, safe, single-line identity. Distinct service ids declaring the same provider identity MUST fail deterministically.
- Each provider's `routes()` MUST return a list containing only canonical `RouteDefinition` instances without duplicate route names, as defined by [Routing and HttpApp Contracts SSoT](./routing-and-http-app-contracts.md).
- The Routing consumer MUST preserve provider-emitted route order exactly, including the order of flattened grouped and standalone route declarations. This order defines the declared matching precedence within the provider. Routes MUST NOT be reordered by name or specificity.
- Route groups MUST be flattened before crossing the `RouteProviderInterface` boundary. The Routing consumer MUST NOT accept or resolve route group instances as provider output.
- Invalid metadata, service resolution failures, invalid service types, invalid or duplicate provider identities, and invalid provider output MUST fail explicit route compilation deterministically.
- Provider discovery MUST NOT use filesystem scanning, Composer or module-manifest discovery, or PHP attribute scanning.

## `http_app.action` Contract (MUST)

`http_app.action` is owned by `platform/http-app`; `Coretsia\Foundation\Tag\ReservedTags::HTTP_APP_ACTION` supplies only its canonical identifier.

The tag is an explicit admission marker for a logical HttpApp action service. It does not carry a separate action id, service mapping, callable, method, or dispatch policy.

- Every effective entry returned by `TagRegistry::all(ReservedTags::HTTP_APP_ACTION)` MUST have a service id of at most 256 bytes matching `\A[A-Za-z_][A-Za-z0-9_.:-]*\z`. The id MUST also pass canonical Foundation service-id admission through `ContainerValueReference::service($serviceId)`.
- Every effective entry MUST use the actual tag contribution values `priority = 0` and `meta = []`. Non-zero actual priority or non-empty metadata is invalid; consumers MUST NOT normalize or ignore those values.
- `HandlerResolver::resolve()` MUST inspect every effective action-tag entry before resolving the requested action service. Any malformed effective contribution MUST fail with `HttpAppDispatchException::REASON_HANDLER_INVALID`, even when another entry matches the requested action.
- An action is admitted only when the requested logical handler identifier is byte-for-byte equal to an effective tagged service id. The tagged service id is the action identifier consumed from `RouteDefinition::handler()` and `RouteMatch::handler()`. No separate `action_id` or `service_id` metadata is permitted.
- An alias is admitted only when its own service id is tagged. Tagging an alias target does not implicitly admit the alias id, and tagging an alias does not infer or rewrite its target identity.
- Action admission is exact service-id membership. It MUST NOT select an action by tag priority or discovery position. `HandlerResolver` MUST resolve only the selected explicitly registered service through the canonical Foundation container after membership admission; autowire availability alone does not admit an action.
- Foundation `TagRegistry` remains the sole owner of deterministic enumeration and duplicate registration behavior. `TagRegistry::all()` returns the canonical order (priority descending, service id ascending by `strcmp`); repeated registrations of the same `(tag, serviceId)` use first-wins semantics. The HttpApp consumer MUST preserve the returned effective entries without re-sorting, re-deduplicating, or reconstructing discarded registrations.
- No separate action registry, action discovery mechanism, provider registry, or runtime action mapping is permitted.

The canonical handler admission and invocation contracts are defined by `docs/ssot/http-app-dispatch.md` and `docs/ssot/routing-and-http-app-contracts.md`.

## Forbidden Non-canonical Tags (MUST)

The following non-canonical tags are forbidden and MUST NOT be introduced anywhere:

- `http.middleware.user_before_routing`
- `http.middleware.user`
- `http.middleware.user_after_routing`

Rationale:

- Canonical HTTP middleware taxonomy is single-choice: `system/app/route`.
- Any specification or implementation mentioning `http.middleware.user*` MUST treat it only as forbidden non-canonical terminology.
- `http.middleware.user*` names MUST NOT appear as current tag names anywhere in contracts, SSoT, defaults, or gates.

## Runtime Usage Rule (MUST)

Runtime package source MUST use `Coretsia\Foundation\Tag\ReservedTags::*` for Coretsia-reserved DI tags.

Raw literal tag strings are allowed in docs, tests, fixtures, and config defaults where readability or user-owned configuration is the subject.

Runtime package source MUST use `Coretsia\Foundation\Tag\ReservedTags::*` as the only code-level identifier registry for Coretsia-reserved DI tags.

Runtime package source MUST NOT define additional code-level registries for Coretsia-reserved DI tag identifiers.

Custom/user DI tags are outside this reserved registry unless explicitly promoted to Coretsia-reserved status through this SSoT.

## Contributor Rule (MUST)

- Non-owner packages MAY use existing reserved tags only under the declared semantic owner's contract.
- Non-owner packages MUST NOT introduce or freeze competing tag semantics or metadata schemas.
- If the owner metadata schema has not been established, contributors MUST defer to the semantic owner rather than invent alternative keys.

## Introducing a New Tag (MUST)

Introducing a new reserved tag requires all of the following changes, authorized by its semantic owner:

1. add registry row in `docs/ssot/tags.md`
2. add public constant in `Coretsia\Foundation\Tag\ReservedTags`
3. document semantic owner behavior in the owner package or SSoT

A new tag is not complete until all three requirements are satisfied.

## Non-tag Metadata Rule (MUST)

- PHP attributes, including DTO marker attributes, are NOT DI tags.
- PHP attributes MUST NOT be registered in this tag registry.
- DI tags and PHP attributes are orthogonal mechanisms and MUST NOT be conflated.

## Cross-references

- [SSoT Index](./INDEX.md)
