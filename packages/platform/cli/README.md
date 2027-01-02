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

# coretsia/platform-cli

`platform/cli` is the Kernel-integrated, tag-first command runtime and canonical command-line interface for the Coretsia Framework.

It discovers actual available commands from admitted native runtime, Console contribution, and application-owned providers through the Foundation `cli.command` tag and trusted Console composition context, dispatches normal commands within the Kernel UnitOfWork lifecycle, supports deterministic configuration-defined workflows through one platform-owned composite-command exception, exposes Kernel-owned operations through the contracts-level Ops port, and renders deterministic, safe output with mandatory shared redaction.

Scope: canonical CLI invocation, source operations-host bootstrap, tag-backed command catalog, descriptor-driven input validation, lazy command dispatch, built-in commands, configuration-defined sequential workflows, deterministic unknown-command suggestions, Kernel Ops transport, invocation-local output buffering, deterministic JSON/table/plain formatting, readable nested tables, terminal color policy, CLI execution observability, and safe failure reporting.

Out of scope: application module selection or dependency synchronization, Kernel configuration loading and compilation, Kernel artifact inspection, owner-package domain validation, owner-package command implementations, Kernel lifecycle hooks or reset orchestration, redaction engine implementation, observability exporters, and repository tooling.

This README is a consumer-oriented package summary.

## Package identity

- Path: `packages/platform/cli`
- Package id: `platform/cli`
- Composer name: `coretsia/platform-cli`
- Module id: `platform.cli`
- Namespace: `Coretsia\Platform\Cli\*` (PSR-4: `src/`)
- Kind: runtime
- Config root: `cli`
- Packaged CLI executable: `bin/coretsia`

Monorepo versioning is repo-wide only via git tags `vMAJOR.MINOR.PATCH`.

Per-package independent versions MUST NOT be used.

## Dependency policy

This package is a Kernel-integrated source-host CLI runtime.

- Direct Composer requirements:
  - PHP `^8.4`
  - `coretsia/core-contracts`
  - `coretsia/core-foundation`
  - `coretsia/core-kernel`
  - `coretsia/platform-errors`
  - `coretsia/platform-redaction`
  - `psr/container` and `psr/log`
- Direct PHP source dependencies:
  - `core/contracts`
  - `core/foundation`
  - `core/kernel`, restricted to approved runtime and host-bootstrap APIs
- Forbidden production implementation dependencies:
  - concrete `platform/errors` and `platform/redaction` implementation classes;
  - `platform/worker` or any other command-owning runtime/integration package solely for command discovery or dispatch;
  - Kernel artifact compilers, generation locators, artifact readers, module-planning internals, or provider-plan resolvers;
  - third-party console frameworks, filesystem command discovery, and repository machinery under `tools/**`.

`platform.errors` and `platform.redaction` are required by the `platform.cli` runtime module dependency closure and direct Composer requirements. CLI consumes canonical Throwable normalization through `Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface` and redaction through `Coretsia\Contracts\Security\SensitiveDataRedactorInterface`; it does not import concrete Errors or Redaction implementations.

`platform.cli` has no direct Composer or PHP source dependency on `platform/logging`. CLI consumes `Psr\Log\LoggerInterface` without selecting a concrete logging backend. The package does not implement Composer dependency synchronization or runtime module-selection policy.

## Runtime responsibilities

`platform/cli` provides:

- one packaged `coretsia` executable and package-owned CLI composition root;
- canonical Console source operations-host bootstrap through `CliHostBootstrap` and `KernelOpsHostBooter`;
- immutable `CommandCatalog` descriptors derived from Foundation `TagRegistry` output;
- command metadata, catalog-view overrides, and structural argument/option validation;
- invocation-local `ArgvInput`, output buffer, and terminal capabilities;
- lazy selected-command resolution through `CommandRunner`, with exactly one Kernel CLI UnitOfWork per normal command;
- deterministic configuration-defined workflows with one Kernel CLI UnitOfWork per executed step and no outer workflow UnitOfWork;
- built-in `doctor`, `list`, `help`, `workflow:list`, and `workflow:run` commands;
- bounded unknown-command suggestions derived from the final visible command catalog;
- `debug:modules`, `config:validate`, `config:debug`, `config:compile`, `config:hash`, and `cache:verify` through `KernelOpsInterface`;
- safe, deterministic JSON, table, and plain output through one final console writer;
- CLI-owned tracing, metrics, safe completion logs, and fixed error diagnostics;
- owner-specific `CliExceptionMapper` classification through the canonical `error.mapper` tag, with normalization delegated to `ErrorHandlerInterface`.

Normal CLI execution reuses the Kernel-owned source operations host and its validated configuration, module/provider plan, context, UnitOfWork, and observability ports. CLI does not create a second configuration or module-resolution pipeline, and normal operations-host boot does not require generated runtime artifacts.

## CLI availability

The `coretsia/framework` metapackage provides the Kernel-only Composer baseline. It does not directly install `platform.cli` or other optional runtime modules.

Configured application dependency synchronization includes the mandatory Console source-host dependency closure independently of explicit configured Console membership.

The packaged CLI is available when `coretsia/platform-cli` and its required Composer dependencies are physically installed. Normal command execution additionally requires successful canonical Console source-host composition.

Console exclusively requires `platform.cli` through the Kernel application-role policy. This module cannot be excluded from Console and MUST NOT participate in non-Console runtime module plans.

Effective project membership includes the effective configured application targets and the mandatory Console source host. For example, a configured Web-only application retains normal CLI availability after successful configured dependency synchronization without enabling CLI in its Web runtime plan.

The Skeleton project launcher owns the explicit `plan`, `review`, and `apply` operations through the Kernel-only DependencySync entrypoint. These operations do not require an installed CLI package and are not part of the normal `CommandCatalog`.

The exact `doctor` invocation retains its ultra-early diagnostic path when the packaged CLI executable is available.

Target-scoped Kernel Ops commands retain the explicit `--target=web|api|console|worker` option. Their destination must belong to effective project membership. The CLI source host remains bound to Console independently of the selected command destination.

## Canonical CLI invocation

`coretsia` is the single canonical public CLI executable name.

From the monorepo root:

```bash
php coretsia list
php coretsia help
php coretsia doctor
php coretsia config:validate --target=web
```

From a Coretsia Skeleton project root after the required `platform.cli` runtime packages have been installed:

```bash
php coretsia list
php coretsia help
php coretsia doctor
php coretsia config:validate --target=web
```

For an application with Web membership, the actual available catalog may be inspected through:

```bash
php coretsia list
php coretsia list --target=web
php coretsia list --format=json
php coretsia help config:compile
php coretsia help routes:compile
```

Routing-specific help requires an admitted Routing command contribution for an applicable Web or API target.

`list --target=<target>` filters presentation by effective command applicability. It does not select an execution destination or boot the requested target.

The filter must identify a member of effective project membership. Project-scoped commands expose an empty effective target list and are included only in unfiltered listings.

Listing and help describe available commands, not successful destination runtime configuration, artifact readiness, or runtime health.

The direct Composer binary invocation from the consumer project is:

```bash
php vendor/bin/coretsia <command>
```

On supported Unix environments, when the Composer binary is directly executable:

```bash
vendor/bin/coretsia <command>
```

These invocations execute the `bin/coretsia` executable distributed by `coretsia/platform-cli`.

The packaged entrypoint loads the selected Composer autoloader and invokes `src/Bootstrap/Entrypoint/cli.php`. Project-owned launchers and Composer binary proxies do not belong to the `platform.cli` command-dispatch implementation.

## Boot paths and Kernel operations

The exact `coretsia doctor` invocation is the only pre-host command path. It uses `UltraEarlyDoctorRunner` and the same `DoctorCommand` class advertised in the normal catalog. It performs bounded, allowlisted diagnostics without constructing the Kernel host, catalog, generated-artifact runtime, UnitOfWork, or shared Redaction service. The existing five boolean diagnostic values (`cli_sapi`, `json_available`, `pcre_available`, `php_supported`, and `ready`) are projected into fixed human-readable capability lines displaying `OK` or `FAIL` and a final `READY` or `NOT READY` status. Output uses the existing `PlainFormatter` and `ConsoleOutputWriter`, with ANSI disabled. Additional arguments and options are rejected through the existing fixed error boundary.

Every packaged CLI invocation other than the exact ultra-early `doctor` path uses the normal Console source host. Normal commands enter one Kernel CLI UnitOfWork; the sole built-in composite `workflow:run` command executes without an outer UnitOfWork and delegates every normal workflow step to its own UnitOfWork. The shared bootstrap and dispatch flow is:

```text
bin/coretsia
    -> Composer autoload
    -> src/Bootstrap/Entrypoint/cli.php
    -> CliHostBootstrap
    -> KernelOpsHostBooter
    -> validated Console source operations container
    -> Console ModulePlan and trusted availability context
    -> CliApplication with invocation-local parent CommandOutputBuffer
    -> parse input and select CommandCatalog descriptor
    -> shared command-input validation
    -> CommandRunner
       -> normal command: one Kernel CLI UnitOfWork
          -> lazy normal command service resolution and execution
       -> workflow:run: no outer Kernel CLI UnitOfWork
          -> lazy composite command service resolution
          -> require fully admitted workflow from WorkflowCatalog
          -> sequential normal steps
          -> for each executed step: shared input validation
             -> fresh child output buffer
             -> CommandRunner and one Kernel CLI UnitOfWork
             -> lazy normal command service resolution and execution
          -> one aggregated parent workflow result record
    -> one shared redaction and deterministic formatting pass
    -> ConsoleOutputWriter
```

The normal CLI source host MUST obtain a Console `ModulePlan` with `platform.cli` enabled and the trusted contracts-owned `CommandAvailabilityContextInterface` supplied by Kernel.

Console composition is independent of explicit configured Console membership. Expected non-Console target-local resolution failures are isolated by Kernel during contribution discovery. They do not remove the affected targets from effective project membership or suppress unrelated available commands.

Kernel Ops diagnostics remain available for effective project targets whose target-local module resolution failed during Console composition.

An unavailable or invalid Console source host fails closed through the fixed CLI bootstrap error boundary. The CLI package MUST NOT independently discover modules, resolve dependency graphs, or construct a second module-planning pipeline.

Built-in Kernel operation commands include:

```text
debug:modules --target=<target>
config:validate --target=<target>
config:debug --target=<target>
config:compile --target=<target>
config:hash --target=<target>
cache:verify --target=<target>
```

`<target>` must be explicitly supplied as `web`, `api`, `console`, or `worker`. The CLI never infers the operation target from the current directory, Console host, or command name. Built-in Kernel operation descriptors accept `--target` only; `--mode` and `--preset` are not accepted as Kernel operation overrides.

`KernelOpsRequestResolver` builds `KernelOpsRequest` with only the selected `appTarget`. CLI renders the effective preset returned by the safe `OpsResult`; it does not resolve, select, or override Kernel preset policy.

The Kernel owns module resolution, compilation, hashes, generation publication, and cache verification. Built-in CLI commands consume only `Coretsia\Contracts\Kernel\Ops\KernelOpsInterface` and its safe result contract; they do not read `current`, generation manifests, compiled config, container artifacts, or other Kernel artifact files directly.

## Command discovery and catalog

`cli.command` is the sole normal container-backed command discovery tag. Foundation `ReservedTags::CLI_COMMAND` supplies the tag identifier; `platform/cli` owns its command metadata and dispatch semantics.

Each tagged service id MUST equal the exact command-class FQCN. The class must be concrete and declare the following typed public constants. Every normal or externally contributed command MUST implement `Coretsia\Contracts\Cli\Command\CommandInterface`. The sole exception is the built-in `Coretsia\Platform\Cli\Command\WorkflowRunCommand`, which implements the internal `Coretsia\Platform\Cli\Runner\CompositeCommandInterface` instead. External command-owner packages cannot use this exception:

```text
string NAME
string SUMMARY
string GROUP
bool   HIDDEN
array  ARGUMENTS
array  OPTIONS
array  SCOPE
```

The internal execution kind (`normal|composite`) is derived from validated service identity and is not an additional metadata field. The built-in composite command uses the same seven-key metadata schema and validation policy as normal tagged commands.

The tag metadata must have exactly these seven keys, with values derived from the corresponding class constants:

```text
name
summary
group
hidden
arguments
options
scope
```

Static command scope contains exactly `kind`, `targets`, and `selector`.

The supported scope kinds are:

- `project` — a project-wide operation with `targets: []` and `selector: null`.
- `console` — a Console-local operation with `targets: [['app' => 'console']]` and `selector: null`.
- `target` — an explicitly selected or statically fixed application destination.

Static `targets` is a list of exact target records containing only `app`. Target identities are canonical and unique.

A target-scoped command with a null selector MUST declare exactly one fixed target. A target-scoped command with an explicit selector MUST declare the corresponding non-repeatable required-value option.

An explicitly selected target remains mandatory even when the effective target set contains only one application.

Static scope does not represent effective command applicability. Public catalog entries expose normalized effective target-string lists.

Argument descriptors use exactly `name`, `summary`, `required`, and `variadic`; option descriptors use exactly `name`, `summary`, `value`, and `repeatable`. Option `value` is `none`, `required`, or `optional`. Invalid or unknown metadata keys, including top-level `priority` or `mode`, are rejected. The actual `TaggedService::priority()` must be `0`; any non-zero priority fails before metadata validation.

`CommandTagSchema` validates exact identity, class constants, schema and constant-to-metadata equality by class reflection without resolving or instantiating command services. `CommandCatalog` retains the deterministic output of `TagRegistry::all(ReservedTags::CLI_COMMAND)`: priority descending, then service id in `strcmp` order; CLI neither re-sorts nor re-deduplicates it. TagRegistry keeps the first registration of each `(tag, serviceId)`. Distinct service ids claiming the same command name fail deterministically.

The names `doctor`, `help`, `list`, `workflow:list`, `workflow:run`, and the six Kernel Ops command names are reserved for their exact canonical native service identities owned by `platform.cli`.

Kernel captures trusted provider origin before canonical tag duplicate collapse. `CommandAvailabilityResolver` consumes `CommandAvailabilityContextInterface` and validates actual registration provenance independently of command-supplied metadata.

Effective command availability follows these rules:

- Protected Kernel Ops commands use complete effective project membership independently of successful destination module resolution.
- Ordinary native module commands and enabled Console contributions use actual owner-enabled target membership.
- Installed-project contributions expose project-scoped commands independently of owner runtime-module enablement.
- Application-owned Console providers contribute commands whose target applicability is derived from effective project membership and static command scope.

Project-scoped descriptors always expose `targets: []`. Target and Console scopes expose their effective applicable targets. Commands with no applicable target for their declared non-project scope are omitted from the final available catalog.

`list`, `help`, workflow admission, unknown-command suggestions, and command dispatch consume the same final `CommandCatalog`. Public descriptor projections expose safe `scope`, `targets`, `selector`, and `owner` values without exposing provider classes, command service ids, or raw registration metadata.

Hidden commands are omitted from general listing and suggestions, but remain available for explicit help or dispatch.

The selected command service is resolved only during dispatch; its runtime type, exact class identity, and `name()` must agree with its descriptor.

`CommandRunner` enforces canonical argument, option, and target applicability validation before resolving a command service or opening its normal CLI UnitOfWork.

This CLI validation boundary does not replace owner-specific domain validation or authoritative Kernel destination admission.

Unknown syntactically valid command names may receive deterministic suggestions generated by `SmartSuggestor` from the final visible `CommandCatalog` after validated presentation overrides. Hidden commands are excluded. Suggestions use bounded lowercase ASCII Levenshtein comparison, are ordered by distance and final catalog order for ties, and contain at most three visible command names. The accepted maximum distance is `2` for unknown tokens of `1..8` bytes and `3` for `9..128` bytes. Invalid or out-of-bounds tokens produce no suggestions. Suggestions do not resolve command services or search workflows, filesystem paths, options, or service ids. The original unknown-command error code and reason remain unchanged, and any suggestion record uses the existing final formatter and redactor.

## Providing commands from another package

Commands are contributed through the canonical Console provider composition.

A command owner may register a command through a native Console runtime provider, an admitted package-owned Console contribution provider declared in installed `extra.coretsia.consoleProviders` metadata, or an application-owned provider selected through the `console` declaration in `apps/providers.php`.

An `enabled` Console contribution requires actual owner-module enablement in a successfully resolved project target and applicable Console exclusion admission.

An `installed-project` Console contribution requires a validated declaration from a physically installed module package independently of runtime-module enablement.

The owner registers both the command service under its exact class FQCN and the canonical `cli.command` tag. The service may receive constructor-injected owner dependencies available in its admitted provider composition.

A Console command contribution does not activate the owner's foreign runtime module or import its runtime configuration and service graph. Destination-specific runtime services are resolved through the appropriate owner and Kernel admission boundaries when execution requires them.

For example, an owner package declaring `InspectCommand` registers its service through the canonical Foundation container definitions and tags the same FQCN with the class-owned metadata:

```php
$definitions
    ->classService(
        InspectCommand::class,
        InspectCommand::class,
        [ContainerValueReference::service(OwnerServiceInterface::class)],
    )
    ->tag(
        ReservedTags::CLI_COMMAND,
        InspectCommand::class,
        meta: [
            'name' => InspectCommand::NAME,
            'summary' => InspectCommand::SUMMARY,
            'group' => InspectCommand::GROUP,
            'hidden' => InspectCommand::HIDDEN,
            'arguments' => InspectCommand::ARGUMENTS,
            'options' => InspectCommand::OPTIONS,
            'scope' => InspectCommand::SCOPE,
        ],
    );
```

The example belongs in the command owner's declarative definition provider, with the relevant Foundation imports and its domain service binding in place. This is a registration illustration, not an additional CLI registry.

For example, a Console-local business command declares:

```php
public const array SCOPE = [
    'kind' => 'console',
    'targets' => [['app' => 'console']],
    'selector' => null,
];
```

An application-owned provider that registers this command must participate in the canonical `console` application-provider declaration.

Owner-package command contracts are:

```text
Coretsia\Contracts\Cli\Command\CommandInterface
Coretsia\Contracts\Cli\Input\InputInterface
Coretsia\Contracts\Cli\Output\OutputInterface
```

`CommandInterface::run(InputInterface $input, OutputInterface $output): int` returns an exit code in `0..255`. The owner package defines positional arguments, options, command dependencies, and domain-specific validation; CLI performs structural validation against the selected descriptor before service resolution. Options support bare flags and valued options (`--name=value`), and repeatable required-value options preserve input order. CLI-global `--format` and `--color` are not owner-command options. Owner-domain options such as `--mode` may be declared by the owner but do not alter Kernel Bootstrap preset selection.

No changes to `platform/cli` or imports of the owner package are necessary for generic command discovery.

A command is available only when its actual provider contribution is admitted into Console composition, its registration and trusted origin are valid, and its static scope satisfies the canonical availability policy.

## Configuration

The config root is `cli`. The canonical defaults file is `config/cli.php`, which returns the `cli` subtree only, without a repeated root key:

```php
return [
    'commands' => [
        'overrides' => [],
    ],
    'workflows' => [
        'definitions' => [],
    ],
    'output' => [
        'format_default' => 'adaptive',
        'adaptive' => [
            'interactive' => 'table',
            'non_interactive' => 'table',
        ],
        'color_default' => 'auto',
        'table' => [
            'max_width' => 120,
        ],
    ],
];
```

Kernel's canonical config pipeline loads, merges, and validates the global `cli.*` subtree. `config/rules.php` defines the strict schema: unknown structural keys are rejected. Dynamic map keys are permitted only under `cli.commands.overrides` and `cli.workflows.definitions`. Command overrides are subsequently validated by `CommandOverrides`; workflow definitions are deeply validated by `WorkflowSchema` when the lazy `WorkflowCatalog` is resolved. CLI does not read application PHP config files or construct a separate config merge pipeline.

The configuration consumers are:

- `CliServiceFactory::commandCatalog()` reads `cli.commands.overrides` and passes it to `CommandOverrides`. Only catalog-view `summary`, `hidden`, or `group` may be overridden. Command identity, arguments, options, static scope, effective availability, service id, and original tag metadata remain unchanged. Every override declaration is validated independently of registration. A structurally valid override remains unapplied while the referenced command is not registered. Presentation overrides cannot create commands or make unavailable commands available. Malformed declarations fail through `CORETSIA_CLI_CONFIG_INVALID: cli-command-overrides-invalid`, including when the referenced command is not registered.
- `CliServiceFactory::workflowCatalog()` reads validated `cli.workflows.definitions`, normalizes the complete definitions map through `WorkflowSchema`, and constructs the lazy `WorkflowCatalog` using the final `CommandCatalog`. It performs no filesystem scanning or command service resolution.
- `CliServiceFactory::cliOutputPolicy()` constructs immutable `CliOutputPolicy` from `cli.output.*`; `FormatResolver` and `ColorResolver` combine it with invocation-local CLI-global options and terminal capabilities.
- `TableFormatter` uses `cli.output.table.max_width` (integer `40..240` display columns); table width is independent of the actual terminal width.

Valid `cli.output.format_default` values are `adaptive|json|table|plain`. The adaptive interactive and non-interactive settings accept `json|table|plain`. Valid `cli.output.color_default` values are `auto|always|never`.

The explicit CLI-global `--format=<adaptive|json|table|plain>` and `--color=<auto|always|never>` options take precedence over their respective configured defaults. They are parsed only before the `--` end-of-options marker and are removed from the command-facing input. Repeated or malformed global options fail deterministically. Tokens after `--` remain positional arguments, even if they look like global options.

`adaptive` chooses `cli.output.adaptive.interactive` when stdout is interactive, otherwise `cli.output.adaptive.non_interactive`. The packaged default is `table` for both interactive and non-interactive output. Machine consumers must explicitly request `--format=json`. `TerminalCapabilitiesDetector` detects terminal capabilities once at the normal entrypoint boundary to support adaptive policy selection and ANSI safety; terminal detection does not select a separate formatter implementation or introduce another output pipeline.

There are no configurable switches for redaction, UnitOfWork, reset, observability, executable aliases, color palettes, or arbitrary ANSI codes. CLI configuration does not select the application target or effective Kernel preset.

## Configured workflows

Workflows are declared exclusively under the validated `cli.workflows.definitions` configuration subtree. The packaged default is an empty definitions map. Workflow definitions are not discovered from the current working directory, filesystem paths, globs, templates, environment variables, or command-owner packages.

A consumer application may provide the following `workflows` subtree within its merged `cli` configuration:

```php
'workflows' => [
    'definitions' => [
        'verify' => [
            'summary' => 'Validate and verify the web target.',
            'steps' => [
                [
                    'command' => 'config:validate',
                    'arguments' => [],
                    'options' => [
                        'target' => 'web',
                    ],
                ],
                [
                    'command' => 'cache:verify',
                    'arguments' => [],
                    'options' => [
                        'target' => 'web',
                    ],
                ],
            ],
        ],
    ],
],
```

Every workflow definition has exactly `summary` and `steps`. Every step has exactly `command`, `arguments`, and `options`. Arguments are ordered string lists; command-owned options use validated strings, bare `true` flags, or ordered lists of repeated string values. Different steps may specify different explicit application targets. The shared `CommandInputValidator` remains responsible for descriptor-dependent argument, option, and repeatability validation.

The built-in workflow commands are:

```bash
php coretsia workflow:list
php coretsia workflow:run verify
php coretsia workflow:run verify --format=json
```

`workflow:list` displays the names and summaries of admitted available workflows. `workflow:run` requires exactly one positional workflow name and declares no command-owned options. In particular, it does not accept `--mode`, `--preset`, or a top-level inherited `--target`. Kernel operation steps carry their own explicit `target` in their validated definitions. Global `--format` and `--color` retain their existing CLI-global semantics.

The lazy workflow catalog is resolved only for workflow commands.

`WorkflowSchema` normalizes and validates the complete workflow definition map. A rejected definition map fails closed through the existing workflow-definition error boundary.

For successfully normalized definitions, `WorkflowCatalog` independently admits each complete workflow against the final available `CommandCatalog` and the shared `CommandInputValidator::normalizeForWorkflow()` operation.

A workflow is rejected before its first step executes when it contains an unavailable command, prohibited composite command, structurally invalid step input, or unavailable execution target.

Rejection of an individual normalized workflow does not suppress unrelated valid workflows or normal command discovery and dispatch. Rejected workflows are omitted from `workflow:list`.

Explicit execution of a rejected workflow preserves its retained deterministic failure:

- unavailable command — `CORETSIA_CLI_WORKFLOW_DEFINITION_INVALID: workflow-command-unknown`;
- prohibited composite command — `CORETSIA_CLI_WORKFLOW_DEFINITION_INVALID: workflow-command-composite`;
- invalid step input — `CORETSIA_CLI_INPUT_INVALID` with the corresponding existing structural input reason;
- structurally valid but unavailable execution target — `CORETSIA_CLI_INPUT_INVALID: cli-target-invalid`.

Structural input failures and prohibited composite references take precedence over command or target unavailability. Within each failure category, the first failure in declared step order is retained.

Admission does not resolve command services or execute any workflow step.

`WorkflowRunner` executes only a fully admitted workflow. Each normal step is normalized through `CommandInputValidator::normalize()` and dispatched sequentially through the existing `CommandRunner`, which enforces the canonical execution-validation boundary.

Each dispatched step receives exactly one independent Kernel CLI UnitOfWork, its own normalized input, and a fresh child output buffer. There is no outer workflow UnitOfWork, and nested workflows or composite steps are forbidden.

Execution is fail-fast. The first non-zero step exit code stops subsequent execution and is returned with the completed failing step and its records. A thrown exception or step-input validation failure produces no completed workflow result and no partial child output. Workflow execution is not transactional: side effects from previously completed steps are not rolled back.

Completed workflow results are aggregated into one top-level JSON-like record, pass through the existing parent output limits, and receive one mandatory shared redaction and formatting pass. Child records are neither separately rendered nor persisted. CLI workflow replay, recording, playback, output transcript storage, and retention capabilities are not provided.

## Output and determinism

Commands report output exclusively through `Coretsia\Contracts\Cli\Output\OutputInterface`. `CommandOutputBuffer` stores ordered `text`, `json`, and `error` records locally for one invocation; it never writes directly to stdout or stderr and is not a shared container service.

The pipeline is:

```text
owner command -> CommandOutputBuffer -> CommandOutputBatch
    -> mandatory shared redaction -> JSON | table | plain formatter
    -> FormattedOutput -> ConsoleOutputWriter
```

The output contract enforces:

- one deterministic render of the finalized batch; record and list order are preserved;
- normalized LF line endings, validated Unicode/control characters, and Foundation-owned bounded JSON-like normalization;
- recursively `strcmp`-sorted JSON-like map keys without reordering lists;
- maximum `1024` buffered records and `1048576` aggregate canonical record bytes per invocation;
- stable JSON envelope `coretsia.cli-output@1`, with `schema`, `meta` (`command`, `outcome`, `exit_code`), and `data.records`;
- a compact stable JSON document (not pretty-printed), with no ANSI and one final LF;
- deterministic table layout bounded by configured display-column width, and fixed plain-text rendering;
- separate stdout/stderr payloads; the final `ConsoleOutputWriter` exclusively appends one trailing LF to each non-empty payload.

Formatters receive normalized, redacted records rather than raw command payloads. The JSON envelope itself is constructed from safe, fixed CLI-owned fields after record redaction. A formatting or redaction failure discards unsafe output and produces a single fixed safe fallback; it never retries rendering through a less restrictive pipeline.

The generic `TableFormatter` presents nested JSON-like maps and lists as readable structured sections, including indexed lists and ordered workflow child records. Nested collections are not embedded as serialized JSON inside table cells. The formatter preserves canonical map ordering, original list ordering, and the existing deterministic width and ANSI rules. No Kernel Ops-specific or workflow-specific table renderer is introduced.

Explicit `--format=json` preserves the existing `coretsia.cli-output@1` envelope and canonical JSON encoding. Improved human-readable presentation does not alter the machine-readable output schema. For completed workflows, child JSON records expose their normalized content under `data` instead of the internal structural `payload` key, allowing the existing shared redactor to inspect sensitive nested values without redacting an entire child record solely because of its envelope key.

## Colors

Color policy accepts exactly `auto`, `always`, or `never`, through `cli.output.color_default` and the CLI-global `--color` override.

- `auto`: use ANSI only when stdout is interactive and both stdout and stderr support ANSI safely.
- `always`: request ANSI formatting for eligible plain/table presentation, independently of automatic terminal detection.
- `never`: disable ANSI.
- `json`: always ANSI-free, including when `--color=always` is provided.

`TerminalCapabilitiesDetector` is the only CLI component probing stdout/stderr interactivity and ANSI support. ANSI decoration uses the fixed internal semantic palette:

```text
heading -> 1
success -> 32
warning -> 33
error   -> 31
muted   -> 2
```

Only formatter-owned semantic roles can generate escape sequences. Command output and configuration cannot inject raw ANSI codes or define custom escape sequences or palettes. Ineligible formats and disabled color emit no ANSI sequences.

## Context and UnitOfWork

`CommandRunner` executes every selected normal command inside exactly one `KernelRuntimeInterface::runUnitOfWork(UnitOfWorkType::CLI, ...)`. The normal command service is resolved and invoked inside that callback, not while constructing the catalog. `list`, `help`, `workflow:list`, and built-in Kernel operation commands follow this normal lifecycle.

The exact `coretsia doctor` invocation is the only pre-host command path and does not enter a Kernel CLI UnitOfWork. The built-in `workflow:run` command is the only source-host composite command allowed to execute without an outer Kernel CLI UnitOfWork. Every successfully dispatched workflow step executes as a normal command through `CommandRunner` and receives exactly one independent Kernel CLI UnitOfWork. Kernel remains responsible for context, hooks, after-UoW processing, reset, and nested-UoW rejection; workflow infrastructure introduces no additional lifecycle coordinator.

CLI supplies only these safe UnitOfWork attributes:

```text
operation     = canonical command name
output_format = effective json | table | plain
```

KernelRuntime owns UnitOfWork context writes (`ContextKeys::CORRELATION_ID`, `ContextKeys::UOW_ID`, `ContextKeys::UOW_TYPE`), hook execution, reset orchestration, and failure precedence. CLI does not write `ContextStore`, invent correlation/UoW ids, enumerate `kernel.reset`, invoke reset services, or store a CLI-specific output format in context.

For optional log correlation, `CommandRunner` reads only `CORRELATION_ID` and `UOW_ID` through `ContextAccessorInterface::has()` / `get()`, inside the UnitOfWork callback before Kernel cleanup. Missing or invalid safe identifiers are omitted without affecting execution. Invocation-local output buffers and immutable catalog/output-policy services introduce no shared mutable state requiring CLI-owned resets; any future shared mutable service must follow the canonical `ResetInterface` discipline.

## Observability

`CommandRunner` owns CLI command-execution telemetry, separate from Kernel-owned `kernel.uow` and `kernel.operation` observability. No CLI formatter, writer, or built-in Kernel operation command duplicates Kernel operation telemetry.

The canonical command span name is:

```text
cli.command
```

Its initial attributes are `operation` and `format`. The final attributes are `operation`, `format`, `outcome`, and `exit_code`.

The canonical CLI command metrics are:

```text
cli.command_total
cli.command_duration_ms
```

Both metrics allow only `operation` and `outcome` labels. Command duration is observed in integer milliseconds.

The safe completion log message is:

```text
cli.command
```

Completion logs include `operation`, `outcome`, and `exit_code`. Normal command logs may also contain previously captured and validated safe `correlation_id` and `uow_id` values obtained inside their own Kernel CLI UnitOfWork. Top-level composite `workflow:run` logs and spans do not inherit or emit context-derived correlation or UnitOfWork identifiers.

`operation` is the canonical descriptor command name, `format` is the effective `json|table|plain` presentation format, and `outcome` is `success` for exit code `0` or `failure` for a non-zero return or thrown command failure. Kernel CLI UnitOfWork attributes use `output_format`, which is distinct from the command span's `format` attribute. Span `exit_code` is not a metric label. Metric labels MUST NOT include output format, exit code, target, preset, correlation/UoW identifiers, or unbounded values.

For normal commands, the command span begins before the Kernel UnitOfWork call and ends after its lifecycle completes. For the built-in `workflow:run` composite, `CommandRunner` emits one top-level `cli.command` observation spanning composite execution without an outer Kernel UnitOfWork. Each executed workflow step emits its own normal `cli.command` observation covering its independent UnitOfWork lifecycle. Unexecuted steps emit no lifecycle observations.

`WorkflowRunner` and `WorkflowRunCommand` do not emit duplicate command lifecycle telemetry. The existing span attributes remain `operation|format` initially and `operation|format|outcome|exit_code` finally, with `format` bounded to `json|table|plain`. The existing `cli.command_total` and `cli.command_duration_ms` metrics retain exactly `operation|outcome` labels. Workflow names, step arguments, and option values are excluded from telemetry labels and attributes.

`Stopwatch` measures elapsed time with a non-negative integer `0` fallback when unavailable. Trace start, attribute update, end, metric increment/observation, logger, stopwatch, and permitted context-read failures are independently best-effort: they never skip or repeat command execution, replace the primary failure, alter exit codes, or interfere with Kernel-owned hooks and reset. The ultra-early `doctor` path emits no normal command telemetry.

Raw argv, option or argument values, command output, paths, endpoints, config/env values, payloads, secrets, and exception traces are forbidden in CLI telemetry.

## Errors

CLI reports stable, path-safe error codes and bounded reason tokens rather than raw Throwable messages, stack traces, command-line contents, configuration values, or filesystem diagnostics. `CliApplication` uses the injected canonical `ErrorHandlerInterface` to normalize normal-path Throwables into safe `ErrorDescriptor` values. The CLI-owned `CliExceptionMapper` contributes allowlisted CLI and Kernel Ops exception classification as a shared service under `ReservedTags::ERROR_MAPPER` (`error.mapper`), with priority `100` and empty metadata `[]`. The canonical registry preserves Foundation `TagRegistry` ordering, lazily resolves mapper services, and selects the first non-null descriptor; the CLI does not re-sort candidates or select the final fallback.

`CliExceptionMapper` returns `null` for unsupported Throwables. CLI-owned `ExceptionRenderer` presents the canonical unhandled descriptor as `CORETSIA_CLI_INTERNAL_ERROR` with message `Internal CLI error.` This is transport rendering, not another Throwable mapping pass. The normal command failure boundary discards partial output before emitting a deterministic error record and preserves the existing exit-code contract.

The main CLI error code families are:

- `CORETSIA_CLI_BOOTSTRAP_FAILED`: packaged entrypoint/bootstrap layout validation.
- `CORETSIA_CLI_HOST_BOOT_FAILED`: Console source host, module plan, or CLI application resolution.
- `CORETSIA_CLI_INPUT_INVALID`: command input, arguments, options, or target validation.
- `CORETSIA_CLI_CONFIG_INVALID`: CLI output policy or catalog-view configuration.
- `CORETSIA_CLI_WORKFLOW_DEFINITION_INVALID`: invalid configured workflow structure or referenced command identity.
- `CORETSIA_CLI_WORKFLOW_NOT_FOUND`: unknown or invalid requested workflow name, reported without disclosing the lookup token.
- `CORETSIA_CLI_INVALID_COMMAND_META`: tag schema, priority, reserved name, or command identity.
- `CORETSIA_CLI_COMMAND_FAILED`: invalid command execution result or exit-code contract.
- `CORETSIA_CLI_INTERNAL_ERROR`: unrecognized normal-path failure.
- `CORETSIA_CLI_RENDER_FAILURE`: unsafe/unavailable diagnostics, formatter, redactor, or output fallback.
- `CORETSIA_CLI_UNCAUGHT_EXCEPTION`: uncaught post-autoload entrypoint failure.

The packaged CLI emits the fixed pre-autoload/bootstrap fallback `CORETSIA_CLI_BOOTSTRAP_FAILED: autoload-unavailable` when its required Composer autoloader is unavailable. Console source-host failure emits `CORETSIA_CLI_HOST_BOOT_FAILED: host-boot-failed`. A final rendering failure emits `CORETSIA_CLI_RENDER_FAILURE: render-failure`. These diagnostics do not disclose Throwable details or paths.

Command exit codes are integers in `0..255`. The built-in Kernel operation mapping is:

```text
0  successful command or positive operation result;
   config:validate valid=true; cache:verify clean
1  invalid input/config, handled Kernel operation failure;
   config:validate valid=false; unexpected execution/bootstrap failure
2  cache:verify dirty
3  cache:verify invalid
```

The `cache:verify` statuses come only from safe Kernel `OpsResult` data, never direct artifact inspection. Non-built-in owner commands select their own valid `0..255` exit codes; CLI preserves those returns without reinterpreting their domain semantics. An out-of-range return fails closed.

## Security / Redaction

Redaction is mandatory for every normal CLI output batch and cannot be disabled through configuration or command options. `OutputFormatter` consumes `Coretsia\Contracts\Security\SensitiveDataRedactorInterface` supplied by the selected `platform.redaction` module provider and applies `RedactionContext('cli.output', RedactionMode::Placeholder)` to text, JSON-like payloads, and safe error messages before rendering.

Redaction is defense in depth, not permission to pass secrets or raw sensitive data through a public result. Kernel `OpsResult` remains safe by construction; Kernel owns the classification and disclosure boundaries for configuration, manifests, artifacts, paths, and environment data. CLI must never attempt to sanitize raw Kernel artifacts or secret-bearing configuration by formatting them.

Command output normalization rejects unsafe control characters, raw ANSI input, malformed JSON-like data, unsafe map keys, and oversized record batches before final publication. CLI diagnostics, telemetry, and built-in operations must not expose credentials, personal data, request/response bodies, raw command argv, absolute paths, environment values, previous exceptions, or stack traces. Redaction or formatting failures fail closed with a fixed safe diagnostic and no unsafe fallback output.

The ultra-early `doctor` uses a fixed allowlist of booleans and fixed diagnostic records, requires no shared redactor, and must not output raw environment values, paths, or runtime internals.

## Non-goals

This package does not provide:

- an independent Composer package resolver, preset distribution, or implicit dependency synchronization;
- a separate module plan, provider planner, configuration loader, or artifact compiler;
- filesystem scanning or unrelated command-owner package dependencies for discovery;
- command-owner domain services, validation, or execution policies;
- direct reads of Kernel generation artifacts or compiled runtime containers;
- a shared mutable command-output singleton or CLI-owned context/reset orchestration;
- an independent sensitive-data classifier, redaction policy engine, or configurable redaction disable switch;
- custom ANSI palettes, raw ANSI command output, or additional framework-owned executable aliases;
- tracing/metrics exporters, Kernel operation telemetry duplication, or direct repository tooling dependencies;
- workflow replay recording, playback, persistent execution history, output transcript storage, retention, or cleanup services.

## References

- [Coretsia](https://coretsia.dev/)
- [Coretsia monorepo](https://github.com/coretsia/monorepo)
- [Platform CLI package source](https://github.com/coretsia/monorepo/tree/main/packages/platform/cli)
- [CLI Tag Registry SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/tags.md)
- [Mode Presets SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/modes.md)
- [Application Dependency Sync SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/application-dependency-sync.md)
- [Observability SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/observability.md)
- [Sensitive Data Redaction SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/sensitive-data-redaction.md)
- [ADR-0034: CLI Tag-first Command Catalog](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0034-cli-tag-first-command-catalog.md)
- [ADR-0035: CLI Composite Workflows and Deterministic Suggestions](https://github.com/coretsia/monorepo/blob/main/docs/adr/ADR-0035-cli-composite-workflows.md)
