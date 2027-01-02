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

# ADR-0034: CLI Tag-First Command Catalog and Kernel Operations Consumption

```yaml
status: accepted
owner: platform/cli
```

## Context

Coretsia CLI is a source-host command runtime operating within the first-class Console application. Console is a mandatory effective project composition target independently of explicit configured Console membership. It discovers commands from actual native runtime providers, admitted Console contribution providers, and selected application-owned Console providers without importing or knowing external command-owning implementations. The CLI has one public executable name, `coretsia`, while command discovery, domain execution, Kernel operations, and output rendering have separate owners.

Normal command dispatch requires a deterministic catalog that can render `list` and `help` without constructing command services. Built-in commands that request Kernel-owned configuration, module, or cache operations must not take ownership of Kernel bootstrap, module planning, artifacts, or generation state.

Command output is another trust boundary. Every command producer owns the safety of the values it emits; a shared redactor provides defense in depth, not permission to disclose arbitrary source data. The CLI must render bounded, normalized output deterministically across supported formats and must never expose raw bootstrap or execution diagnostics.

The canonical source-host dispatch flow is:

```text
coretsia
    -> Console source operations host
       -> canonical native runtime providers
       -> admitted Console contribution providers
       -> selected application-owned providers
       -> Foundation TagRegistry (`cli.command`)
       -> trusted CommandAvailabilityContextInterface
    -> final available CommandCatalog
    -> CliApplication and invocation-local parent CommandOutputBuffer
    -> parse argv, select CommandDescriptor, and normalize input
    -> CommandRunner
       -> validate normalized input and effective target applicability
       -> command lifecycle observations
       -> normal command: one Kernel CLI UnitOfWork
          -> lazy normal command service resolution and execution
       -> workflow:run: no outer Kernel CLI UnitOfWork
          -> lazy composite command service resolution
          -> require an admitted workflow from the validated WorkflowCatalog
          -> for each executed normal step:
             -> shared step-input normalization
             -> fresh child CommandOutputBuffer
             -> CommandRunner
                -> shared execution validation
                -> command lifecycle observations
                -> one Kernel CLI UnitOfWork
                -> lazy normal command service resolution and execution
          -> one aggregated parent workflow result record
    -> one shared redaction and deterministic formatting pass
    -> ConsoleOutputWriter
```

The exact `doctor` invocation has a separate dependency-free ultra-early path. The same `DoctorCommand` is also present in the normal catalog.

## Decision

### Decision 1: Discover commands only through the canonical `cli.command` tag

`platform/cli` owns the command catalog and the Coretsia-reserved discovery tag:

```text
Coretsia\Foundation\Tag\ReservedTags::CLI_COMMAND
cli.command
```

Kernel owns the canonical Console provider composition. Providers participate in deterministic tier order:

1. Native runtime providers from the target-local Console `ModulePlan`.
2. Admitted Console contribution providers from validated installed module declarations.
3. Selected application-owned Console providers.

The same canonical contribution tier admits both supported `consoleProviders` declaration variants:

- `enabled`: the owner module participates in at least one successfully resolved effective project target plan and is not explicitly excluded from Console contribution admission.
- `installed-project`: the declaration is admitted independently of owner-module runtime enablement and Console runtime-module exclusions while its owning package remains physically installed.

Neither contribution variant activates the owning runtime module in Console, imports foreign runtime providers or configuration defaults, introduces dependency-graph edges, or retains Composer packages independently of the installation plan.

Console composition uses the canonical effective project membership and successfully resolved target-local ModulePlans derived from the same Bootstrap source snapshot and installed ModuleManifest.

Expected non-Console target-local resolution failures are isolated by the canonical Kernel composition operation. Failed targets remain members of the effective project target set but do not supply successful owner-module enablement evidence. Valid contributions and unrelated native commands remain discoverable. Console resolution failures and unrelated source or manifest failures remain fail-closed.

The canonical provider admission and ordering requirements are defined by `docs/ssot/modules-and-manifests.md` and `docs/ssot/runtime-container-definitions.md`.

Selected providers register actual command services and contribute their own `cli.command` tags. Kernel captures trusted registration origins before canonical duplicate handling can conceal conflicting ownership claims.

`CommandCatalog` consumes `TagRegistry::all(ReservedTags::CLI_COMMAND)` in its existing deterministic order. Foundation owns first-wins behavior for repeated `(tag, serviceId)` registrations; the CLI neither sorts nor de-duplicates the returned entries.

Command discovery MUST NOT reconstruct registrations from installed package declarations, provider class names, configured command lists, or an alternative registry.

Each tagged service id is the exact command class FQCN. Every normal and external command class must exist, be concrete, implement `Coretsia\Contracts\Cli\Command\CommandInterface`, and provide the static metadata contract. The sole platform-owned exception is the exact built-in `Coretsia\Platform\Cli\Command\WorkflowRunCommand` service id, which implements the internal `Coretsia\Platform\Cli\Runner\CompositeCommandInterface` instead of `CommandInterface`. No external command-owner package may implement or use this composite-command exception. Catalog construction reads class metadata without resolving or instantiating command services. `list` and `help` use descriptors alone.

Each tag has actual priority `0`. A tag with non-zero priority, an invalid service id, duplicate command name, or invalid metadata fails catalog construction deterministically. Command routing does not use priority, filesystem scans, or owner-specific discovery paths.

### Decision 2: Use the exact seven-key static command metadata contract and trusted effective availability

The tag metadata has exactly these keys:

```text
name
summary
group
hidden
arguments
options
scope
```

Each tagged command exposes matching typed public constants:

```text
NAME: string
SUMMARY: string
GROUP: string
HIDDEN: bool
ARGUMENTS: array
OPTIONS: array
SCOPE: array
```

The `name` must match `\A[a-z][a-z0-9-]*(?::[a-z][a-z0-9-]*)*\z`. The service id, class constants, and tag metadata must agree. The command's `name()` must return the same name when the service is dispatched. Providers derive metadata from the owning command constants, not independently maintained names.

`arguments`, `options`, and `scope` contain static descriptor data. Structural validation of positional arguments, declared options, option value forms, repeatability, and effective target applicability occurs through the canonical CLI validation boundary before command service resolution. Domain validation belongs to the command owner.

Unknown metadata fields, including `priority`, `origin`, `owner`, `enabledTargets`, and `effectiveTargets`, are invalid. Tag metadata must contain no closures, objects, resources, runtime payloads, secret values, or runtime-derived paths.

#### Static execution scope

The canonical static `scope` record contains exactly:

```text
array{
    kind: 'project'|'target'|'console',
    targets: list<array{app: string}>,
    selector: string|null
}
```

Each static target record contains exactly one canonical AppTarget token under the `app` key. Static targets are unique and normalized in byte order.

The supported execution semantics are:

| Scope kind | Static targets                         | Selector             | Execution semantics                     |
|------------|----------------------------------------|----------------------|-----------------------------------------|
| `project`  | `[]`                                   | `null`               | Project-wide operation.                 |
| `console`  | `[['app' => 'console']]`               | `null`               | Console-local operation.                |
| `target`   | Exactly one canonical target record    | `null`               | Statically fixed execution target.      |
| `target`   | Non-empty canonical target-record list | Declared option name | Explicit execution-target selection.    |

Project scope does not select an application execution target and always exposes an empty effective target list.

A non-null selector MUST identify an option declared by the same command with `value = 'required'` and `repeatable = false`. The selector MUST be supplied explicitly during execution, even when only one effective target is available.

A null selector MUST NOT authorize automatic execution-target inference.

The exact static metadata and scope validation contract is defined by `docs/ssot/tags.md`. Static target records remain subject to canonical declarative definition and compiled-container descriptor safety requirements.

#### Trusted composition data and effective availability

Kernel-owned Console composition supplies the read-only port:

```text
Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface
```

The port exposes complete effective project membership through `projectTargets()` and the trusted registration origin through `originForService(string $serviceId)`.

Each origin contains exactly:

```text
array{
    kind: 'native'|'contribution'|'project-contribution'|'application',
    moduleId: string|null,
    providerClass: string,
    enabledTargets: list<string>
}
```

Module-owned origins retain the canonical owner module ID and actual successfully resolved owner-enabled target membership. An installed-project origin may have no enabled targets.

Application-owned origins have `moduleId = null` and `enabledTargets = ['console']`, identifying the actual provider composition target rather than module enablement.

The context MUST expose already-resolved composition data only. It MUST NOT discover commands, resolve modules, calculate command availability, perform filesystem scans, or expose provider instances, containers, configuration repositories, source snapshots, or complete ModulePlans.

Kernel owns trusted origin production and protection of the availability-context binding. CLI owns static command metadata validation and effective applicability calculation. Kernel and Foundation MUST NOT depend on CLI implementation classes.

Missing or malformed trusted origin records fail catalog validation.

`CommandAvailabilityResolver` calculates availability from validated static scope and trusted context data:

- Native and ordinary enabled module-owned commands use effective project membership intersected with actual owner-enabled target membership.
- Application-owned commands use effective project membership for destination-target applicability without fabricating module enablement.
- Protected native Kernel Ops commands use complete effective project membership, including targets whose local ModulePlan resolution failed.
- Ordinary project-scope commands require non-empty eligible membership but expose an empty effective target list.
- Console-local and target-scoped commands require a non-empty intersection of their static target set and eligible membership.
- Admitted installed-project commands MUST declare project scope and remain available independently of owner-module enablement, with an empty effective target list.

Project scope defines execution semantics rather than provider admission policy. An ordinary enabled contribution MUST NOT acquire installed-project applicability by declaring project scope.

Effective target membership does not establish runtime readiness, successful destination configuration validation, or application authorization.

#### Catalog presentation and overrides

`cli.commands.overrides` may change only the catalog-view `summary`, `hidden`, and `group`.

Overrides cannot change command identity, service id, arguments, options, execution kind, static scope, trusted origin, effective availability, or the original tag metadata.

ConfigKernel Phase B owns structural configuration validation. `CommandOverrides` validates every configured command name, override field, and override value independently of actual command registration.

A valid override for a command that is not currently registered remains unapplied. A valid override for an unavailable registered command has no effect on the final available catalog. Invalid override declarations retain the canonical configuration boundary `CORETSIA_CLI_CONFIG_INVALID: cli-command-overrides-invalid` for CLI-owned deep validation failures.

`CommandCatalog` validates actual registrations and trusted origins, applies presentation overrides, and excludes unavailable descriptors.

The same final available catalog supplies `list`, `help`, direct dispatch, workflow admission, and unknown-command suggestions. Catalog construction and these descriptor-based projections MUST NOT eagerly resolve described command services.

`list` and unqualified `help` omit hidden commands. Available hidden commands remain directly invocable and accessible through command-specific help.

Structured command presentation exposes the static scope kind, effective target-string list, declared selector or `null`, and the canonical owner module ID or `application`.

Provider class identities, internal origin records, raw tag metadata, and provider instances MUST NOT enter public command output.

The optional `list --target=<target>` option is a presentation filter validated against effective project membership. It includes only descriptors whose effective target list contains the selected target. It does not select a runtime execution target.

Available visible project-scope commands appear in unfiltered discovery and are excluded from every target-filtered list because their effective target list is empty.

### Decision 3: Protect canonical built-in command identities

The following command names are reserved:

```text
doctor
help
list
workflow:list
workflow:run
debug:modules
config:validate
config:debug
config:compile
config:hash
cache:verify
```

Only the exact protected built-in command service ids with trusted native `platform.cli` origins may use these names.

The first five commands declare project scope. The six Kernel Ops commands declare target scope with the explicit `target` selector.

Conflicting built-in identities or origins fail catalog construction deterministically. Distinct tagged services cannot claim the same command name.

The exact `coretsia doctor` invocation uses `UltraEarlyDoctorRunner` and the same dependency-free `DoctorCommand` registered in the normal catalog. This path does not boot Kernel, discover modules, build a catalog, or require generated artifacts. Other invocations, including `list` and `help`, use the normal source-host/catalog path.

### Decision 4: Keep Kernel operations behind the contracts port

Built-in Kernel operations consume only:

```text
Coretsia\Contracts\Kernel\Ops\KernelOpsInterface
Coretsia\Contracts\Kernel\Ops\KernelOpsRequest
Coretsia\Contracts\Kernel\Ops\OpsResult
```

The built-in operations are:

```text
debug:modules
config:validate
config:debug
config:compile
config:hash
cache:verify
```

Each operation requires explicit `--target=web|api|console|worker` selection within effective project membership. The CLI does not infer the target and does not accept `--mode` or `--preset` for these built-in operations.

Protected native Kernel Ops command applicability includes effective project members whose target-local ModulePlan resolution failed. Discovery therefore does not suppress the canonical diagnostics for a failed destination.

`KernelOpsRequest` carries the explicit `appTarget` only. `KernelOpsRequestResolver` projects validated command input into the transport-neutral request without independently calculating command applicability.

Kernel revalidates authoritative destination membership against the source snapshot used by the requested operation. It owns effective preset selection, configuration/module orchestration, compiled artifacts, generation lookup, fingerprinting, and cache verification.

Actual target resolution and operation failures retain their canonical Kernel-owned codes and reasons. CLI renders only the safe `OpsResult`, including its effective preset and generation-aware results where applicable; it never reads Kernel artifacts to derive them.

The authoritative Kernel destination boundary MUST NOT depend on the CLI catalog or recalculate CLI command applicability.

The normal CLI entrypoint boots the canonical Console source operations host through `CliHostBootstrap`, `KernelOpsHostInput`, and `KernelOpsHostBooter`.

The resolved Console `ModulePlan` must have `platform.cli` enabled by canonical Console role policy independently of explicit configured Console membership. A missing or excluded required CLI module fails closed.

Source-host bootstrap uses Kernel's canonical Phase A and Phase B configuration mechanisms and `ModuleResolutionOrchestrator::resolveForContainerComposition()` for Console composition.

Normal command discovery does not require an existing compiled Console generation or generated artifacts from other targets.

`CliServiceProvider::register()` additionally supplies the six source-only Kernel Ops command registrations and their `KernelOpsRequestResolver` dependency. Their actual registrations participate in canonical source-host origin admission and consume the protected `KernelOpsInterface` binding.

These source-only registrations and origins do not enter the canonical compiled runtime graph. Their absence does not authorize synthetic command descriptors, registrations, or origin records.

External commands are not routed through `KernelOpsInterface` by default. Their packages own execution semantics and may invoke a Kernel public port explicitly when their domain requires a Kernel-owned operation.

Command-owner operations requiring a destination source host use the canonical `KernelOpsHostBooter::bootForCommandTarget()` admission boundary. Kernel checks authoritative project membership, applicable Console owner exclusion, and actual owner-module participation in the selected destination ModulePlan before destination runtime-container composition.

The command owner remains responsible for its domain-specific target and runtime prerequisite validation. Programmatic explicit target composition remains independent of normal CLI project-target admission as defined by ADR-0023.

`platform/cli` has no production compile-time dependency on an external command-owner package.

### Decision 5: Resolve normal commands lazily within one Kernel UnitOfWork

Normal invocation flow is:

```text
parse argv and separate global format|color
    -> select available CommandDescriptor
    -> normalize input through CommandInputValidator
    -> CommandRunner
       -> validate normalized input structure and effective target applicability
       -> command lifecycle observations
       -> KernelRuntimeInterface::runUnitOfWork(UnitOfWorkType::CLI, ...)
          -> resolve selected CommandInterface service inside the callback
          -> verify command class and name identity
          -> CommandInterface::run(InputInterface, OutputInterface): int
```

`CommandRunner` owns the single canonical CLI execution-validation boundary through `CommandInputValidator::validate()`.

Direct dispatch and executed workflow steps normalize their inputs through the same `CommandInputValidator::normalize()` operation before entering `CommandRunner`.

Execution validation checks declared argument and option structure, explicit selector values, fixed-target applicability, and the protected list presentation filter where applicable.

Rejected command input MUST fail before command span creation, Stopwatch start, command execution metrics, completion logging, selected command service resolution, or entry into the normal CLI UnitOfWork.

Workflow catalog admission reuses the same structural and target-applicability rules without entering the execution boundary, resolving command services, or emitting command execution observations.

Authoritative Kernel destination admission and command-owner domain validation remain separate from this CLI execution-validation boundary.

The command may return an owner-selected portable exit code from `0` through `255`. The CLI preserves valid external-command exit codes. Observability uses the canonical context, tracing, metrics, and logging ports with bounded, safe fields; observability failures do not change the command outcome.

The sole platform-owned exception to the normal one-UoW-per-command execution rule is the built-in `workflow:run` command, as specified in ADR-0035. It is resolved lazily through `CommandRunner` as a `CompositeCommandInterface` service and executes without an outer Kernel CLI UnitOfWork. Its admitted workflow steps are dispatched sequentially through the same `CommandRunner`; every executed normal step passes the single canonical CLI execution-validation boundary and receives exactly one independent Kernel CLI UnitOfWork. Nested workflows and composite steps are forbidden. `workflow:list`, `list`, `help`, built-in Kernel operations, and all external normal commands follow the one-UoW execution contract.

The descriptor's internal `normal|composite` execution kind is derived exclusively from the validated built-in service identity. Composite capability is not tag metadata and is not a cross-package extension point. `WorkflowRunner` coordinates ordered, fail-fast step execution without duplicating command dispatch, Kernel lifecycle orchestration, or command lifecycle observability. Kernel remains the sole owner of UnitOfWork hooks, context, reset, and Kernel operations.

### Decision 6: Buffer once, redact once, and render deterministically

`CommandOutputBuffer` is created per invocation and implements `Coretsia\Contracts\Cli\Output\OutputInterface`. Commands produce only `text`, `json`, and `error` records through this interface; they do not write directly to stdout or stderr. The buffer immediately normalizes records, enforces Foundation JSON-like validation and stable encoding, rejects unsafe control characters, and applies fixed record and byte limits.

One finalized `CommandOutputBatch` is passed to `OutputFormatter`. Redaction uses the injected `Coretsia\Contracts\Security\SensitiveDataRedactorInterface` with the canonical placeholder policy before the selected JSON, table, or plain renderer. Redaction and rendering failures fail closed through a fixed, non-recursive, path-safe diagnostic; a partial command batch is not emitted after an execution exception.

The deterministic presentation contract is:

- `json`: stable `coretsia.cli-output@1` envelope, canonical Foundation JSON encoding, and no ANSI;
- `table`: deterministic row rendering and configured width, with ANSI only when effective color permits it;
- `plain`: deterministic record/stream ordering, with ANSI only when effective color permits it;
- adaptive format and automatic color: selected from validated `CliOutputPolicy` and invocation-local `TerminalCapabilities`;
- `ConsoleOutputWriter`: the sole final stdout/stderr sink and owner of one trailing LF for each non-empty stream payload.

CLI-global `--format` and `--color` options are separated from command-facing input. Effective output state is invocation-local; command services and formatters do not probe terminal streams.

The default adaptive non-interactive presentation is `table`. The existing generic `TableFormatter` renders nested JSON-like maps and lists as readable structured sections instead of embedding serialized collections inside table cells. Completed workflow results use the same parent output buffer, mandatory shared redaction pass, formatter selection, and final writer as normal commands. No workflow-specific renderer, redactor, or output pipeline is introduced.

Explicit `--format=json` preserves the canonical `coretsia.cli-output@1` envelope and stable Foundation JSON encoding without changing the existing machine-readable schema. Terminal capability detection determines adaptive format selection and ANSI safety; it does not introduce another presentation pipeline. The exact ultra-early `doctor` invocation continues to use its existing dependency-free path with fixed human-readable diagnostics.

### Decision 7: Make output safe by construction before shared redaction

Command owners must omit, safely derive, or explicitly classify known-sensitive values before producing CLI records. A classifier non-match does not authorize disclosure of raw values. Successful redaction does not expand the permitted output schema or admit arbitrary diagnostic metadata.

CLI output and diagnostics must not disclose raw environment or dotenv values, configuration values, tokens, authorization headers, cookies, session identifiers, SQL statements, request/response payloads, or exception stack traces. Filesystem paths may be emitted only as safe relative values under an explicit owner-approved output contract. Kernel Ops produces safe result data at its own boundary; the CLI does not redact raw Kernel config, env, Composer metadata, or artifact content as a substitute for that boundary.

The normal error boundary discards buffered command output after an exception and renders an allowlisted error record. Bootstrap, uncaught-exception, and render-failure boundaries emit fixed safe code/reason pairs; no throwable messages, source paths, or traces are included by default.

### Decision 8: Keep installation, module selection, and CLI ownership separate

The Composer-installable bootstrap baseline is owned by `coretsia/framework` and contains only the supported PHP requirement and `coretsia/core-kernel` as direct Composer requirements.

Configured DependencySync installation derives effective project membership from the canonical Bootstrap source snapshot. Effective configured application membership uses the configured `activeTargets` or the absent-membership fallback `['web']`. Effective project membership independently includes the mandatory Console source host.

The configured physical installation plan is the union of independently resolved target-local dependency closures, including the mandatory Console CLI closure.

Console requires `platform.cli` through canonical application role policy under every standard preset. Native non-Console runtime ModulePlans MUST NOT enable `platform.cli`. This policy is independent of preset-default module roots.

Physical package installation, target-local runtime module enablement, and Console command contribution availability are separate boundaries.

Command-provider declarations do not select packages, extend the approved dependency graph, retain otherwise removable packages, or introduce another CLI installation mechanism.

The canonical configured installation contract is defined by `docs/ssot/application-dependency-sync.md` and ADR-0033.

The `coretsia` monorepo wrapper delegates to the packaged CLI through a fixed repository-relative path, independent of the current working directory. The Skeleton project-root launcher routes only the explicit `plan`, `review`, and `apply` dependency synchronization operations to its project-owned Kernel-only adapter before normal CLI host boot, independently of installed CLI availability; all other invocations delegate through the project-local Composer binary proxy. These routes are not `cli.command` services, do not participate in the command catalog or CLI UnitOfWork lifecycle, and do not introduce a second CLI runtime. Neither entrypoint performs command discovery.

## Consequences

### Positive consequences

- native, admitted Console contribution, and application-owned commands participate in one deterministic, package-agnostic available catalog;
- expected non-Console target-local resolution failures do not suppress unrelated available commands or canonical Kernel Ops diagnostics;
- static execution scope and trusted effective applicability remain separate from runtime-module activation and physical package installation;
- `list` and `help` do not instantiate every command service;
- built-in names and command identities are protected against collisions;
- all built-in configuration, module, and cache operations retain Kernel ownership;
- external commands retain their own domain validation and portable exit codes;
- invocation-local output and shared redaction yield stable, bounded output contracts;
- the executable, module-selection, and Composer-installation boundaries remain independent.

### Trade-offs

- command-owning providers must maintain exact class/tag metadata parity;
- invalid tags and duplicate command identities fail catalog construction rather than being silently accepted;
- producers must guarantee safe output independently of the redactor's classifier coverage;
- normal commands require the canonical Console source operations host and Kernel UnitOfWork.

## Rejected alternatives

### Scan command-owner packages or instantiate commands during discovery

Such discovery would couple catalog creation to installed package layout and constructor side effects, preventing lazy `list` and `help` behavior.

### Allow external commands to override built-in identities

Unrestricted use of protected built-in command names or service identities would make command routing ambiguous, compromise the dependency-free doctor boundary, and bypass canonical Kernel Ops and composite-command ownership.

### Read Kernel artifacts directly from CLI commands

Direct artifact or generation inspection would duplicate Kernel authority and undermine source-host and generation invariants.

### Rely on redaction as the sole output safety boundary

Classifier coverage cannot prove that arbitrary raw values are safe for disclosure. Producer-owned schemas and safe diagnostics remain mandatory.

### Render or write output incrementally during command execution

Direct writes would expose partial records on failure and prevent one deterministic redaction/formatting pass.

## Non-goals

This decision does not define command-owner domain behavior, introduce additional executable names, create a second module planner, make package installation imply module enablement, provide raw diagnostic modes, or transfer Kernel artifact ownership to the CLI.

## Related SSoT

- `docs/ssot/tags.md`
- `docs/ssot/di-tags-and-middleware-ordering.md`
- `docs/ssot/modes.md`
- `docs/ssot/modules-and-manifests.md`
- `docs/ssot/application-dependency-sync.md`
- `docs/ssot/config-roots.md`
- `docs/ssot/runtime-container-definitions.md`
- `docs/ssot/observability.md`
- `docs/ssot/sensitive-data-redaction.md`
- `docs/ssot/json-like-runtime-values.md`
- `docs/ssot/cache-verify.md`
- `docs/ssot/artifact-generations.md`
- `docs/ssot/compiled-container.md`

## Related ADRs

- `docs/adr/ADR-0010-sensitive-data-redaction-boundary.md`
- `docs/adr/ADR-0014-di-container-tags-deterministic-order-reset-orchestration.md`
- `docs/adr/ADR-0020-kernel-runtime-uow-spi.md`
- `docs/adr/ADR-0023-kernel-bootstrap-phase-a.md`
- `docs/adr/ADR-0024-kernel-module-plan-resolution.md`
- `docs/adr/ADR-0028-kernel-artifacts-fingerprint-cache-verify.md`
- `docs/adr/ADR-0030-canonical-runtime-container-definitions.md`
- `docs/adr/ADR-0033-application-dependency-sync-installation-intent.md`
- `docs/adr/ADR-0035-cli-composite-workflows.md`
