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

# Worker Architecture

## Guardian-owned worker generation

The mandatory `WorkerProcessGuardian` is the process-generation failure boundary below the foreground supervisor. It owns `worker.lock`, PCNTL child fork/wait/signal/reap operations, proc-host lifetime, and supervisor-death cleanup. The foreground `WorkerSupervisor` remains the owner of control, state, locator, readiness, recycle policy, and graceful shutdown orchestration.

If only the supervisor dies, the guardian retains the fence until the old worker generation is gone. A racing replacement therefore cannot overlap the old generation. External deployment remains responsible for restart policy and for containing guardian or whole-unit failure.

This document describes the current pre-stable Worker process topology and ownership boundaries.

## Executable composition boundary

Guardian and ProcHost use two-stage package-owned executable composition:

```text
bin/coretsia-worker-guardian
-> validate executable invocation
-> require Composer autoload
-> require src/Process/Entrypoint/worker-guardian.php
-> compose package-internal Guardian runtime

bin/coretsia-worker-proc-host
-> validate executable invocation
-> require Composer autoload
-> require src/Process/Entrypoint/worker-proc-host.php
-> compose package-internal ProcHost runtime
```

The `bin/*` files are OS executable shells, not consumers of a public Worker API.

Package-internal Bootstrap, Guardian, and ProcHost implementation remains `@internal` under the Worker `src/` source root. Executable placement MUST NOT require removing `@internal`, introducing a public entrypoint facade, or treating process infrastructure as supported application API.

The source-layout split is not an additional runtime boundary. It MUST NOT change:

```text
Composer autoload
-> private Worker process bootstrap
-> bootstrap stdin closure
-> nested process creation when applicable
-> authenticated runtime ownership channel
```

Named implementation classes used by the source-owned entrypoint modules MUST follow the package PSR-4 layout and remain package-internal.

## Trusted initial process bootstrap

Guardian and ProcHost initial process authentication use one common package-internal bootstrap abstraction:

```text
Foundation-owned Stable JSON static primitives
    ↓ direct code dependency
Worker-specific process-bootstrap protocol
    ↓
WorkerProcessBootstrapLauncher
    ↓
exact child proc_open
    ↓
private child stdin capability
    ↓
retained parent listener created after child launch
    ↓
authenticated Guardian or ProcHost
```

The bootstrap owner components are:

```text
WorkerProcessBootstrapProtocol
    bounded canonical wire schema

WorkerProcessBootstrapEndpoint
    retained non-blocking parent listener
    one-shot credential and candidate authentication

WorkerProcessBootstrapClient
    child-side bootstrap input receive and closure
    authenticated back-connect

WorkerProcessBootstrapLauncher
    exact child launch
    private stdin publication
    pre-auth direct-child cleanup
```

`WorkerProcessBootstrapFailure` is a package-internal redacted failure boundary, not a runtime-container component or public Worker exception.

For both Supervisor-to-Guardian and Guardian-to-ProcHost bootstrap, the parent launches the exact child before creating the retained listener. The fresh bootstrap credential is delivered only through that child's private stdin. The parent never sends the credential to an unauthenticated network peer, and successful authentication closes the retained listener and invalidates the one-shot bootstrap state. On Windows, retained-listener ownership additionally requires the sockets extension and `SO_EXCLUSIVEADDRUSE`; absence of that capability makes secure Worker process bootstrap unavailable rather than falling back to a non-exclusive listener.

Bootstrap authentication does not establish worker-generation ownership. `WorkerLifecycleLock::acquire()` during a valid Guardian `CLAIM` is the generation commit point; Supervisor observes that ownership only after it receives and validates `CLAIM ACK`.

The descriptor barrier is:

```text
Guardian bootstrap stdin closes before ProcHost launch or PCNTL worker fork
ProcHost bootstrap stdin closes before worker proc_open()
```

For PROC, Guardian closes bootstrap stdin, starts and authenticates ProcHost, and only then establishes the authenticated Supervisor connection. Nested startup consumes one propagated remaining startup budget rather than receiving a fresh timeout.

The complete normative bootstrap trust, authority, candidate-admission, deadline, claim-ambiguity, and failure-containment model is defined by `docs/ssot/worker-process-bootstrap.md`.

The canonical generation fence has these semantics:

```text
worker.lock held
-> one Coretsia worker generation is active or recovering

worker.lock free
-> no Coretsia-owned active or recovering worker generation exists
```

The guardian MUST NOT release the generation fence until every worker it owns has exited and been reaped or closed. For the proc backend, the nested `WorkerProcProcessHost` must also have no owned worker resources before fence release.

The guardian does not own supervisor state, lifecycle locator, control socket or listener, or cooperative stop-signal artifacts. Those artifacts may remain stale after abrupt supervisor death. A free generation fence remains authoritative for `NOT_RUNNING`, and the next successful start replaces stale supervisor-owned artifacts.

No public `RECOVERING` state is introduced. While the generation fence is held and the supervisor endpoint is unavailable:

```text
status / health / stop
-> CORETSIA_WORKER_COMMUNICATION_FAILED

new worker:start
-> CORETSIA_WORKER_ALREADY_RUNNING
```

Restart policy remains external. Coretsia does not automatically respawn the foreground supervisor.

If the guardian itself dies, or the complete externally managed service unit is terminated, process-group, cgroup, container, or job-object containment remains the responsibility of deployment infrastructure. For the proc backend, `WorkerProcProcessHost` additionally performs fallback cleanup when its authenticated guardian connection disappears.

Process containment does not imply application transaction recovery. The Worker runtime does not guarantee rollback, idempotency, delivery acknowledgement, or correctness of arbitrary application side effects after abrupt process termination.

## Purpose

This document is the architecture overview for the `platform/worker` long-running runtime package.

It explains:

- package ownership;
- process model;
- driver selection;
- supervisor, process-driver, and application-worker boundaries;
- declarative runtime container wiring;
- Console startup and project lifecycle contributions;
- Worker destination admission and target-local startup configuration;
- lazy target-host, supervisor, and task-source resolution;
- runtime path seed ownership;
- UnitOfWork and reset discipline;
- worker state ownership;
- control transport behavior;
- safety limits;
- observability and redaction rules;
- required update path for behavioral changes.

This document is intentionally not the worker config schema.

The canonical worker config root registration is:

```text
docs/ssot/config-roots.md
```

The canonical worker observability names and metric-label allowlist are:

```text
docs/ssot/observability.md
```

The runtime-driver compatibility matrix remains governed by:

```text
docs/ssot/runtime-drivers.md
```

## Source-of-truth boundary

Worker runtime architecture is decided by:

```text
docs/adr/ADR-0017-persistent-worker-supervisor-application-worker.md
```

ADR-0017 records that `platform/worker` owns long-running worker runtime orchestration while Kernel and Foundation retain UnitOfWork, hook, and reset semantics.

If this document conflicts with any of the following, the SSoT or ADR wins:

```text
docs/adr/ADR-0017-persistent-worker-supervisor-application-worker.md
docs/adr/ADR-0030-canonical-runtime-container-definitions.md
docs/adr/ADR-0029-kernel-container-compile-artifact.md
docs/ssot/compiled-container.md
docs/adr/ADR-0027-runtime-driver-resolution.md
docs/ssot/config-roots.md
docs/ssot/observability.md
docs/ssot/process-exec-descriptor-safety.md
docs/ssot/runtime-drivers.md
docs/ssot/runtime-container-definitions.md
docs/ssot/uow-and-reset-contracts.md
docs/ssot/worker-process-bootstrap.md
```

This document owns only the package-level architecture explanation.

## Package identity

The worker runtime package is:

```text
package id: platform/worker
composer: coretsia/platform-worker
module id: platform.worker
kind: runtime
config root: worker
```

The owner path is:

```text
packages/platform/worker/
```

The worker config root is owned by `platform/worker`.

The owning config files are:

```text
packages/platform/worker/config/worker.php
packages/platform/worker/config/rules.php
```

The worker defaults file returns the `worker` subtree only.

It must not wrap values in a repeated root key such as:

```php
['worker' => [...]]
```

## Compile-time dependency boundary

Among Coretsia packages, `platform/worker` may depend only on:

```text
core/contracts
core/foundation
core/kernel
```

The package may additionally depend on PSR interfaces used strictly as ports.

`platform/worker` must not depend on:

```text
platform/cli
platform/http
integrations/*
```

The worker package may contribute CLI command services, but CLI discovery, catalog construction, binary dispatch, and command UX remain owned by `platform/cli`.

The worker package consumes the transport-neutral Worker task-source contracts from `core/contracts`. Real queue and HTTP acquisition is implemented by integration/runtime adapter packages.

## Architecture components

The main worker architecture components are:

```text
WorkerModule
WorkerServiceProvider
WorkerConsoleServiceProvider
WorkerLifecycleConsoleServiceProvider
WorkerServiceFactory

WorkerCommandTargetResolverInterface
WorkerCommandTargetResolver

WorkerStartCommand
WorkerStopCommand
WorkerStatusCommand
WorkerHealthCommand

WorkerSupervisorInterface
WorkerSupervisorResolverInterface
ContainerWorkerSupervisorResolver
WorkerSupervisor
WorkerChildTable
WorkerSignalController

WorkerProcessCapabilities
WorkerProcessDriverInterface
WorkerProcessDriverResolverInterface
ContainerWorkerProcessDriverResolver
WorkerChildCommandBuilder
PcntlWorkerProcessDriver
ProcWorkerProcessDriver

WorkerProcessBootstrapProtocol
WorkerProcessBootstrapEndpoint
WorkerProcessBootstrapClient
WorkerProcessBootstrapLauncher

WorkerProcessGuardianInterface
WorkerProcessGuardianProtocol
WorkerProcessGuardianClient
WorkerProcessGuardianRuntime

WorkerProcProcessHostProtocol
WorkerProcProcessHostClient
WorkerProcProcessHostHandoffEndpoint
WorkerProcProcessHostTransport
WorkerProcProcessHostEntrypointRuntime
WorkerProcProcessHostEntrypointFailure

WorkerControlClientInterface
WorkerControlTransport
WorkerControlProtocol
WorkerControlServer
WorkerControlClient
WorkerChildReadinessChannel

WorkerLifecyclePaths
WorkerLifecycleLock
WorkerLifecycleLocator
WorkerLifecycleLocatorStore
WorkerShutdownBudget
WorkerStopSignal
WorkerPoolSpec
WorkerPoolState
WorkerHealthState
WorkerStateStore
WorkerRuntimeEntrypointGuard

ApplicationWorker
WorkerTaskSourceContext
WorkerTaskSourceResolver
WorkerRuntimeDriverContributions
```

`WorkerProcessBootstrapFailure`, `WorkerProcessGuardianFailure`, and `WorkerProcProcessHostEntrypointFailure` are package-internal failure boundaries associated with their owning process layers. They are not runtime-container components and do not widen the package-level Worker exception API.

The canonical package-internal interfaces are:

```text
Coretsia\Platform\Worker\Internal\WorkerCommandTargetResolverInterface
Coretsia\Platform\Worker\Internal\WorkerSupervisorInterface
Coretsia\Platform\Worker\Internal\WorkerSupervisorResolverInterface
Coretsia\Platform\Worker\Internal\WorkerProcessDriverInterface
Coretsia\Platform\Worker\Internal\WorkerProcessDriverResolverInterface
Coretsia\Platform\Worker\Internal\WorkerControlClientInterface
```

These interfaces are package-local architectural seams.

They are not public framework extension points and must not be moved to `core/contracts`. The Worker task-source SPI is intentionally different: it is a public cross-package contract owned by `core/contracts`.

`RuntimePathContext` is Kernel-owned runtime infrastructure:

```text
Coretsia\Kernel\Runtime\RuntimePathContext
```

It supplies runtime-only application and artifact roots to path-owning Worker services.

It is not a Worker extension point, canonical definition value, artifact payload, or fingerprint input.

The following helper is also package-internal:

```text
Coretsia\Platform\Worker\Internal\WorkerRuntimeDriverContributions
```

It maps normalized Worker task type to Kernel-owned runtime-driver contributions.

It does not select the internal OS process driver.

## Declarative container wiring

`WorkerServiceProvider` implements:

```text
ServiceProviderInterface
ContainerDefinitionProviderInterface
```

Its `define()` method is the canonical source of native target-local Worker runtime wiring.

Console command definitions and tags belong to the separately admitted `WorkerConsoleServiceProvider` and `WorkerLifecycleConsoleServiceProvider`. Their admission does not activate the native Worker runtime graph or import Worker runtime defaults into Console.

Its `register()` method delegates through:

```php
$builder->registerDefinitionProvider($this);
```

It must not maintain a parallel imperative runtime graph.

The canonical native Worker runtime contribution defines:

```text
WorkerServiceFactory

WorkerPoolSpec
WorkerRuntimeEntrypointGuard
WorkerStateStore
WorkerLifecycleLock
WorkerLifecycleLocatorStore
WorkerStopSignal

WorkerControlTransport
WorkerControlProtocol
WorkerControlServer
WorkerChildReadinessChannel

WorkerChildTable
WorkerSignalController
WorkerProcessGuardianProtocol
WorkerProcessGuardianClient
WorkerProcessGuardianInterface alias
WorkerChildCommandBuilder

WorkerTaskSourceResolver
WorkerTaskSourceInterface
ApplicationWorker

PcntlWorkerProcessDriver
ProcWorkerProcessDriver
ContainerWorkerProcessDriverResolver
WorkerProcessDriverResolverInterface alias

WorkerSupervisor
WorkerSupervisorInterface alias
ContainerWorkerSupervisorResolver
WorkerSupervisorResolverInterface alias
```

The canonical aliases are:

```text
WorkerProcessDriverResolverInterface
    -> ContainerWorkerProcessDriverResolver

WorkerSupervisorInterface
    -> WorkerSupervisor

WorkerSupervisorResolverInterface
    -> ContainerWorkerSupervisorResolver
```

`WorkerProcessDriverResolverInterface` maps the resolved process-driver id to exactly one concrete driver service.

The resolver does not enumerate tags, does not fall back across drivers, and does not construct the unselected driver.

The contribution declares these required runtime service ids:

```text
ConfigRepositoryInterface
ModulePlan
RuntimePathContext
WorkerPoolSpec
WorkerRuntimeEntrypointGuard
WorkerProcessDriverResolverInterface
ApplicationWorker
WorkerSupervisorInterface
TagRegistry
WorkerTaskSourceResolver
WorkerTaskSourceInterface
```

The canonical Kernel entrypoint-owned external runtime seeds are:

```text
ConfigRepositoryInterface
ModulePlan
RuntimePathContext
RuntimeDiagnosticsInput
```

The Worker contribution requires the first three of these seeds; `RuntimeDiagnosticsInput` is supplied by Kernel boot as part of the complete shared runtime seed set, not as an additional Worker-specific required service. The remaining Worker required ids must be supplied by the complete runtime graph.

`WorkerProcessDriverResolverInterface` is required because `WorkerSupervisor` performs a deferred lookup of only the selected concrete process driver.

`WorkerSupervisorInterface` is required because `ContainerWorkerSupervisorResolver` performs a deferred runtime-container lookup of that interface.

The native Worker runtime graph owns `WorkerControlServer`, `WorkerControlTransport`, `WorkerControlProtocol`, `WorkerLifecycleLock`, and `WorkerLifecycleLocatorStore`.

`WorkerLifecycleConsoleServiceProvider` exclusively owns the canonical `WorkerControlClient` service definition, `WorkerControlClientInterface` alias, and corresponding required-service declaration used by the status, health, and stop commands.

The command-side control-client binding is not a prerequisite of the native Worker runtime graph.

`WorkerTaskSourceInterface` is required because `WorkerServiceFactory::workerTaskSource(...)` resolves exactly one selected source through `WorkerTaskSourceResolver` and `TagRegistry`. External task-source implementations remain lazy runtime dependencies.

Resolving `WorkerStartCommand` must not boot the Worker destination host or resolve `WorkerPoolSpec`, the supervisor resolver, supervisor, process driver, or selected task source.

The required order is:

```text
resolve admitted Worker source host
-> validate Worker target identity and module participation
-> construct WorkerPoolSpec from effective Worker configuration
-> validate runtime-driver compatibility
-> resolve WorkerSupervisorResolverInterface from the Worker host
-> resolve WorkerSupervisorInterface lazily
-> run WorkerSupervisor
```

The Worker contribution contains no closures.

The package-internal task-work callback may be created only after definition production and must not enter definitions, descriptor streams, generated artifacts, or fingerprint input.

The PCNTL driver receives no child-bootstrap callback and captures no runtime container.

### Console command contributions

The installed `platform.worker` module declares two independent Console providers through its canonical `extra.coretsia.consoleProviders` metadata:

```json
{
  "consoleProviders": [
    {
      "providerClass": "Coretsia\\Platform\\Worker\\Provider\\WorkerConsoleServiceProvider",
      "availability": "enabled"
    },
    {
      "providerClass": "Coretsia\\Platform\\Worker\\Provider\\WorkerLifecycleConsoleServiceProvider",
      "availability": "installed-project"
    }
  ]
}
```

`WorkerConsoleServiceProvider` contributes the fixed-target `worker:start` command.

Its static scope is:

```php
[
    'kind' => 'target',
    'targets' => [['app' => 'worker']],
    'selector' => null,
]
```

The command requires an eligible Worker project target whose successfully resolved target-local `ModulePlan` enables `platform.worker`, subject to the applicable Console owner exclusion policy.

Its declarative definitions contain:

```text
WorkerCommandTargetResolver
WorkerCommandTargetResolverInterface alias
WorkerStartCommand
```

The provider requires `RuntimePathContext` and constructs the target resolver through `WorkerServiceFactory::workerCommandTargetResolver(...)`.

`WorkerLifecycleConsoleServiceProvider` contributes:

```text
worker:stop
worker:status
worker:health
```

Each lifecycle command declares general project scope:

```php
[
    'kind' => 'project',
    'targets' => [],
    'selector' => null,
]
```

The lifecycle commands remain available within a successfully composed Console host while the owning package is physically installed with valid module metadata. Their availability does not require Worker target membership, Worker runtime-module enablement, or successful Worker target-local module resolution.

They operate against the existing application-root-local supervisor independently of current Worker startup configuration or artifact generation.

The lifecycle provider defines dedicated command-side service identities:

```text
platform.worker.console.service-factory
platform.worker.console.control-transport
platform.worker.console.control-protocol
platform.worker.console.lifecycle-lock
platform.worker.console.lifecycle-locator-store

WorkerControlClient
WorkerControlClientInterface alias

WorkerStopCommand
WorkerStatusCommand
WorkerHealthCommand
```

Its required-service declarations are:

```text
RuntimePathContext
TracerPortInterface
MeterPortInterface
LoggerInterface
Stopwatch
WorkerControlClientInterface
```

The canonical client alias is:

```text
WorkerControlClientInterface
    -> WorkerControlClient
```

The command-side definitions reuse the existing `WorkerServiceFactory` construction operations without depending on the native Worker runtime provider.

These service identities must not replace the native runtime factory, control-server, transport, protocol, lifecycle-lock, or locator-store bindings.

Both compositions use the same authoritative application root, canonical physical lifecycle paths, generation fence, private locator schema, and control protocol.

Both Console providers register their actual commands through canonical `cli.command` tags with priority `0`. Discovery does not require eager construction of command services or booting a Worker destination host.

Contribution admission and command availability are governed by `docs/ssot/modules-and-manifests.md`, `docs/ssot/runtime-container-definitions.md`, and `docs/ssot/tags.md`.

## Process model

The worker runtime uses one persistent foreground supervisor process per authoritative application root.

`AppTarget::Worker` is the sole canonical Worker startup application target. Enabling `platform.worker` in a Web, API, or Console module plan does not authorize startup of a Worker pool for that target.

The `worker:start` command requires authoritative Worker destination admission, effective Worker configuration, the actual Worker `ModulePlan`, and the Worker runtime artifact root.

Project lifecycle commands address the existing active supervisor through the canonical application-root-local generation fence, private lifecycle locator, and live control boundary.

Multiple simultaneously active target-specific Worker pools within one application root are outside the canonical Worker runtime model.

The externally managed process tree is:

```text
service manager / container runtime
└─ worker:start
   └─ WorkerSupervisor
      ├─ owns private lifecycle locator
      ├─ owns control listener
      ├─ owns child table
      ├─ owns readiness aggregation
      ├─ owns state publication
      ├─ owns signal intent
      ├─ owns cooperative stop-signal writes
      ├─ owns recycle policy
      ├─ owns graceful and forced shutdown orchestration
      ├─ owns supervisor-artifact cleanup
      └─ WorkerProcessGuardian
         ├─ owns canonical worker.lock generation fence
         ├─ owns supervisor-death worker-generation containment
         ├─ PCNTL
         │  └─ owns worker fork / exec / signal / wait / reap
         └─ PROC
            └─ WorkerProcProcessHost
               └─ owns raw proc_open worker resources
```

The complete startup lifecycle is:

```text
WorkerStartCommand
  -> validate command input
  -> WorkerCommandTargetResolverInterface::resolve()
       -> WorkerCommandTargetResolver
       -> KernelOpsHostBooter::bootForCommandTarget(...)
       -> admitted Worker source container
  -> obtain Worker ModulePlan and WorkerRuntimeEntrypointGuard
  -> WorkerRuntimeEntrypointGuard::assertWorkerTargetAllowed(...)
       -> validate Worker target identity
       -> validate platform.worker participation
  -> obtain effective Worker config and WorkerServiceFactory
  -> WorkerServiceFactory::workerPoolSpec(...)
  -> WorkerPoolSpec
  -> WorkerRuntimeEntrypointGuard::assertEntrypointAllowed(...)
       -> revalidate Worker target and module participation
       -> WorkerRuntimeDriverContributions::fromSpec(...) [internal]
       -> RuntimeDriverResolver
  -> obtain WorkerSupervisorResolverInterface from Worker container
  -> WorkerSupervisorResolverInterface::resolve()
       -> ContainerWorkerSupervisorResolver
       -> Worker runtime container get(WorkerSupervisorInterface)
  -> WorkerSupervisorInterface::run(...)
       -> WorkerProcessDriverResolverInterface::resolve(WorkerPoolSpec)
       -> launch exact WorkerProcessGuardian through WorkerProcessBootstrapLauncher
       -> authenticate Guardian through retained Supervisor-owned bootstrap endpoint
       -> send CLAIM
       -> Guardian acquires canonical WorkerLifecycleLock
       -> receive and validate CLAIM ACK
       -> delete stale private lifecycle locator
       -> delete stale state
       -> clear stale cooperative stop signal
       -> generate supervisor-instance control credential
       -> open authenticated WorkerControlServer
       -> install WorkerSignalController
       -> publish state=starting
       -> publish private WorkerLifecycleLocator
       -> spawn configured child slots
       -> wait for readiness from every child
       -> publish state=running
       -> emit one startup summary callback
       -> enter persistent event loop
```

The persistent event loop is:

```text
accept status / health / stop requests
-> poll child readiness
-> poll child exits
-> recycle expected ready-child exits
-> fail the complete pool on unexpected exits
-> process signal-driven shutdown intent
-> continue until shutdown is requested
```

The shutdown lifecycle is:

```text
transition state to stopping
-> publish stopping state
-> write cooperative stop signal
-> wait up to stop_timeout_ms
-> terminate remaining children
-> wait up to force_kill_timeout_ms
-> kill remaining children
-> wait up to force_kill_timeout_ms
-> reap and close every child
-> delete state
-> clear stop signal
-> close control listener
-> remove Unix socket when applicable
-> delete private lifecycle locator
-> guardian release
   -> shut down ProcHost when applicable
   -> verify no owned workers remain
   -> release generation fence last
-> send terminal stopped response
-> exit with deterministic process code
```

The cooperative, terminate, and kill phases each create one monotonic deadline before their first process-driver operation. Every potentially blocking `pollExit`, `terminate`, `kill`, and `close` call receives only the remaining phase budget. Iterating over multiple children never restarts or extends a phase deadline.

Terminal guardian release receives the remaining cleanup budget defined by `WorkerShutdownBudget::CLEANUP_TIMEOUT_MS`.

The supervisor launches the mandatory Guardian through `WorkerProcessBootstrapLauncher`, authenticates it through the retained Supervisor-owned endpoint, and only then sends `CLAIM`. For proc, the Guardian has already consumed and closed its private bootstrap stdin and completed the dedicated ProcHost bootstrap before establishing the authenticated Supervisor connection. The generation fence is acquired only inside Guardian while processing `CLAIM`, preventing ProcHost inheritance of Guardian bootstrap stdin, the later Guardian-Supervisor connection, and the generation-fence descriptor.

`WorkerPoolSpec` is the normalized Worker-owned source of truth for:

```text
task type
OS process driver
control transport
configurable socket, state, and stop-signal paths
worker count
max requests
lifecycle deadlines
```

The internal OS process driver is not a Kernel HTTP/background runtime driver.

Each child runs one `ApplicationWorker`.

`ApplicationWorker` processes tasks sequentially until:

- `worker.max_requests` is reached;
- the cooperative stop signal is observed outside in-flight tasks, including interruptible task acquisition;
- task execution produces a terminal process failure.

The control channel is lifecycle-only and must not transport task payloads.

## Runtime artifact ownership

Worker startup consumes target-local runtime paths supplied by the admitted Worker source host. Process children load the immutable Kernel generation selected through that host's effective `RuntimePathContext::artifactRoot()`.

The generation fence and private lifecycle locator have a different ownership scope: their canonical paths are application-root-local and independent of the current Worker artifact generation, configured target membership, or target-local artifact root.

| Artifact                  | Path source                                    | Filesystem owner                                                              | Semantics                                                                           |
|---------------------------|------------------------------------------------|-------------------------------------------------------------------------------|-------------------------------------------------------------------------------------|
| generation fence          | canonical `WorkerLifecyclePaths::LOCK`         | `WorkerProcessGuardian` via `WorkerLifecycleLock`                             | active/recovering-generation authority; persistent anchor file is not unlinked      |
| private lifecycle locator | canonical `WorkerLifecyclePaths::LOCATOR`      | supervisor writes/deletes through `WorkerLifecycleLocatorStore`; client reads | active endpoint, control credential, and active stop deadlines; never public output |
| locator temporary file    | canonical `WorkerLifecyclePaths::LOCATOR_TEMP` | `WorkerLifecycleLocatorStore`                                                 | fixed atomic-publication temporary file; deleted after publication or cleanup       |
| Unix control socket       | `worker.socket_path` for a new start           | `WorkerControlTransport`                                                      | active control endpoint when transport is `unix`; configurable only for a new pool  |
| diagnostic state          | `worker.state_path`                            | `WorkerStateStore`                                                            | redacted snapshot only; never liveness authority                                    |
| state temporary file      | `worker.state_path + ".tmp"`                   | `WorkerStateStore`                                                            | atomic state-publication temporary file                                             |
| cooperative stop signal   | `worker.stop_flag_path`                        | `WorkerStopSignal`                                                            | supervisor-written cooperative shutdown hint; observed outside in-flight tasks      |

## Driver selection

Worker process driver selection is represented by `WorkerPoolSpec`.

The requested worker driver may be:

```text
auto
pcntl
proc
```

The resolved worker driver is one of:

```text
pcntl
proc
```

When `worker.driver=auto`, resolution is deterministic:

```text
pcntl when the required PCNTL fork/exec and POSIX capabilities are available and the platform is not Windows
proc when the guardian and secure proc process-host capability are available
deterministic lifecycle-validation failure when neither adapter is available
```

The `pcntl` value selects the Unix-like Guardian-owned fork/exec worker-child backend. `PcntlWorkerProcessDriver` remains a strict command/readiness adapter and does not fork, signal, wait, or reap worker processes directly.

The `proc` value selects the cross-platform Guardian-backed ProcHost worker-child backend. `ProcWorkerProcessDriver` remains a strict command/readiness adapter; the Guardian owns ProcHost lifetime and the ProcHost runtime owns raw `proc_open()` worker resources.

`WorkerSupervisor` receives an already-built `WorkerPoolSpec` and delegates exact lazy driver resolution to `WorkerProcessDriverResolverInterface`.

If no matching supported driver exists, lifecycle execution fails with a safe deterministic worker start failure.

## Control transport selection

Worker control transport is represented by `WorkerPoolSpec`.

The requested control transport may be:

```text
auto
unix
tcp
```

The resolved control transport is one of:

```text
unix
tcp
```

When `worker.control.transport=auto`, resolution is deterministic:

```text
unix when the platform is not Windows and unix domain sockets are supported
tcp otherwise
```

Control-transport selection is independent from the selected Worker OS process driver.

The `unix` transport uses an application-root-relative socket path.

The `tcp` transport uses the canonical IPv4 loopback host `127.0.0.1` and the explicitly configured deterministic TCP port.

`worker.tcp.host` MUST be exactly `127.0.0.1`.

TCP port `0` is forbidden because it would make endpoint identity and persisted worker state non-deterministic across runs.

Raw socket paths, raw TCP hosts, and raw TCP ports must not appear in public diagnostics, logs, metrics, or public command output.

Endpoint identity may be represented publicly only through a deterministic hash.

## Control-channel authentication

Every `status`, `health`, and `stop` request authenticates with one 256-bit supervisor-instance control credential.

The credential is generated after stale lifecycle cleanup and before listener publication. It remains stable during child spawn and recycle, and rotates only when a new supervisor instance starts.

The exact version-`1` request shape is:

```json
{
  "credential": "<64 lowercase hexadecimal characters>",
  "operation": "status",
  "request_id": "request-123-1",
  "version": 1
}
```

The server decodes the exact request schema and validates the credential through `hash_equals()` before creating a `WorkerControlSession`. Missing, malformed, or non-matching credentials close the connection silently and execute no operation. Responses never contain the credential.

Credential ownership is limited to supervisor memory, the active control server, the private lifecycle locator, and one private request frame. It must not enter state, endpoint hashes, logs, spans, metrics, CLI output, exceptions, child argv, or child environment.

TCP remains restricted to `127.0.0.1`; no non-loopback opt-in exists. A Unix listener is created under `umask(0177)`, verified as mode `0600`, and published only after that verification. On Windows, deployment owns restrictive ACLs for the application root and runtime directory.

The credential does not claim isolation from arbitrary processes running under the same compromised operating-system account.

The normative Worker control-protocol, credential, locator-confidentiality, and local threat-boundary decisions are recorded in ADR-0017.

## Runtime-driver resolution boundary

Kernel and Worker ownership are deliberately separate.

The public Kernel matrix boundary is:

```text
Coretsia\Kernel\Runtime\Driver\RuntimeDriverResolver
```

The public Worker-owned runtime entrypoint boundary is:

```text
Coretsia\Platform\Worker\Runtime\WorkerRuntimeEntrypointGuard
```

Worker runtime callers use the Worker-owned boundary:

```text
WorkerStartCommand
bin/coretsia-worker
```

Both runtime entrypoints first supply the authoritative `ModulePlan` to:

```text
WorkerRuntimeEntrypointGuard::assertWorkerTargetAllowed(...)
```

After successful target and module admission, the entrypoint constructs or resolves `WorkerPoolSpec`.

The compatibility operation then receives:

```text
ConfigRepositoryInterface
ModulePlan
WorkerPoolSpec
```

The flow is:

```text
WorkerRuntimeEntrypointGuard::assertWorkerTargetAllowed(...)
    |-- validate AppTarget::Worker identity
    |-- validate platform.worker participation
    v
WorkerPoolSpec construction or resolution
    v
WorkerRuntimeEntrypointGuard::assertEntrypointAllowed(...)
    |-- revalidate Worker target and module participation
    |-- WorkerPoolSpec -> WorkerRuntimeDriverContributions
    |       queue -> bg.worker_queue
    |       http  -> http.worker
    v
RuntimeDriverResolver
    `-- Kernel selector + contributions + conflict matrix only
```

The Worker package owns:

```text
Worker application-target identity
platform.worker participation precondition
worker.task_type
```

The concrete HTTP task-source owner owns:

```text
package/module prerequisites
transport prerequisites
readiness
```

Kernel owns:

```text
kernel.runtime.http_driver
canonical runtime-driver vocabulary
contribution composition
HTTP conflict matrix
Kernel selector invalid-config semantics
```

`http.worker` does not imply `platform.http` inside Kernel.

A concrete HTTP task-source owner owns any package/module/transport prerequisite required for its implementation.

The Worker package must not gain a direct `platform/http` dependency merely to satisfy Kernel matrix resolution.

Worker target-identity failure is:

```text
CORETSIA_WORKER_START_FAILED: worker-target-invalid
```

Worker module participation failure within a valid Worker target is:

```text
CORETSIA_WORKER_START_FAILED: worker-module-not-enabled
```

Target-identity validation precedes module participation validation. When both prerequisites are invalid, `worker-target-invalid` takes precedence.

Both prerequisites must succeed before `WorkerPoolSpec` construction or resolution.

Kernel matrix/config failures remain:

```text
CORETSIA_RUNTIME_DRIVER_MATRIX_CONFLICT
CORETSIA_RUNTIME_DRIVER_MATRIX_INVALID_CONFIG
```

`RuntimeDriverResolver` does not select `pcntl` or `proc` and does not evaluate OS child-process capability.

## Lazy WorkerSupervisor resolution boundary

`WorkerStartCommand` receives exactly one constructor dependency:

```text
WorkerCommandTargetResolverInterface
```

The canonical package-internal target resolver is:

```text
Coretsia\Platform\Worker\Console\WorkerCommandTargetResolver
```

It implements:

```text
Coretsia\Platform\Worker\Internal\WorkerCommandTargetResolverInterface
```

with the operation:

```php
public function resolve(): ContainerInterface;
```

The target resolver uses the authoritative application root and calls `KernelOpsHostBooter::bootForCommandTarget()` with `AppTarget::Worker` and owner module id `platform.worker`.

Kernel owns destination membership admission, applicable Console owner exclusion admission, actual Worker module participation admission, effective target-local configuration, and source-host composition.

The target resolver returns the admitted Worker source container without constructing the specification, supervisor, process driver, or task source.

The command obtains the effective configuration and `ModulePlan` from that destination container. It invokes `assertWorkerTargetAllowed()` before constructing the specification through `WorkerServiceFactory::workerPoolSpec(...)`.

The `WorkerSupervisorResolverInterface` service is obtained lazily from the admitted Worker runtime graph only after target admission, specification construction, and runtime-driver compatibility validation.

Target-host resolution and supervisor resolution are distinct package-internal boundaries. `WorkerCommandTargetResolverInterface` is not a public application extension API.

The canonical package-internal supervisor-resolution interface remains:

```text
WorkerSupervisorResolverInterface
```

with its existing operation:

```php
public function resolve(): WorkerSupervisorInterface;
```

The canonical implementation is:

```text
ContainerWorkerSupervisorResolver
```

It stores only `ContainerInterface`.

`resolve()`:

1. requests `WorkerSupervisorInterface::class` from the active runtime container;
2. validates the resolved type;
3. returns the valid supervisor;
4. maps container failures and invalid bindings to a safe deterministic Worker start failure.

Startup supervisor resolution occurs only after:

```text
admitted Worker source-host resolution
-> Worker target and module admission
-> WorkerPoolSpec construction
-> runtime-driver compatibility validation
```

The resolver interface and implementation are package-internal.

They are not public Worker plugin APIs.

## Worker supervisor boundary

`WorkerSupervisor` is the foreground worker-pool orchestration owner.

It owns:

```text
private lifecycle locator publication and deletion
control server
child table
readiness aggregation
diagnostic state publication
signal intent
cooperative stop-signal writes
recycle policy
graceful shutdown orchestration
forced shutdown orchestration
supervisor-owned runtime-artifact cleanup
```

It does not own:

- the canonical worker-generation fence;
- raw PCNTL worker-process lifetime;
- raw proc worker-process lifetime;
- `WorkerProcProcessHost` lifetime;
- deployment restart policy;
- external process-group, cgroup, container, or job-object containment.

It must not:

- read or resolve the service container;
- construct `WorkerPoolSpec`;
- apply Kernel runtime-driver matrix policy;
- execute task bodies;
- call `KernelRuntimeInterface`;
- daemonize;
- invoke shell background commands;
- write stdout or stderr directly;
- expose raw paths or endpoints.

`WorkerProcessGuardian` owns worker-generation process containment and the canonical generation fence.

The supervisor uses process drivers only as strict one-child command/readiness adapters over the guardian boundary.

## Process-driver boundary

The canonical package-internal interface is:

```text
WorkerProcessDriverInterface
```

Its operations are:

```text
name
supports
spawn
pollExit
terminate
kill
close
```

Process drivers do not own pool preparation, generation ownership, generation fencing, or terminal generation release.

A process driver must not own:

- lifecycle state;
- `WorkerStateStore`;
- the control listener;
- control operation semantics;
- the cooperative stop signal;
- a pool-wide child registry;
- recycle policy;
- pool-wide observability.

`PcntlWorkerProcessDriver` owns tokenized readiness-listener creation, child command construction, and translation between guardian child identity and `WorkerChildProcess`.

It delegates fork, exec, signal, wait, reap, and raw PCNTL worker-process ownership to `WorkerProcessGuardianInterface`.

It receives no `ContainerInterface` and no `ApplicationWorker`.

`WorkerChildCommandBuilder` owns the exact shell-free argv shape shared by PCNTL and proc children.

`ProcWorkerProcessDriver` owns tokenized readiness-listener creation, child command construction, and translation between guardian child identity and `WorkerChildProcess`.

It delegates process ownership to `WorkerProcessGuardianInterface`.

For the proc backend, the guardian owns `WorkerProcProcessHost` lifetime and delegates raw `proc_open()` resource ownership to that dedicated process host.

Process command construction is argv-vector based and must not construct an untrusted shell string.

## Process-child artifact-only boot boundary

Worker children created through both process-driver paths enter a fresh PHP runtime image before Worker runtime boot.

Both drivers delegate process ownership to the guardian. The guardian forks PCNTL workers and immediately execs the child image after dropping guardian-owned descriptors; for proc it uses the nested process host.

Neither child resolves `ApplicationWorker` from the supervisor container.

`WorkerServiceFactory` constructs `WorkerChildCommandBuilder` using the effective `RuntimePathContext` of the admitted Worker source host.

`WorkerChildCommandBuilder` passes each newly spawned child exactly one validated application-root-relative Worker artifact root.

The Console source host's artifact root must not determine the Worker child artifact destination.

The canonical child argv field is:

```text
--coretsia-worker-artifact-root=<relative-safe-path>
```

Each child receives a dedicated internal readiness endpoint and one independently generated 64-character lowercase hexadecimal readiness token.

On Windows, the retained readiness listener uses the same exclusive-address-ownership primitive backed by `ext-sockets` and `SO_EXCLUSIVEADDRUSE`.

The readiness arguments are internal process-bootstrap arguments and must not appear in public diagnostics.

The child argument parser uses an exact key allowlist.

It MUST reject individual artifact-path arguments:

```text
--coretsia-worker-module-manifest
--coretsia-worker-config
--coretsia-worker-container
```

The artifact-root argument MUST:

- be non-empty;
- be application-root-relative;
- use `/` separators;
- contain no whitespace;
- contain no control bytes;
- contain no empty segments;
- contain no `.` or `..` segments;
- contain no stream-wrapper syntax;
- contain no absolute-path prefix;
- contain no `@`-prefixed segment.

The child process uses its working directory as the explicit normalized application root.

It resolves the validated relative artifact root against that application root and creates:

```php
new ArtifactRuntimeInput(
    applicationRoot: $applicationRoot,
    artifactRoot: $artifactRoot,
);
```

The child invokes:

```text
ArtifactRuntimeBooter
```

with that input only.

`ArtifactRuntimeBooter` then:

1. locates `current`;
2. validates one selected generation;
3. reads exact snapshots for all four generation files;
4. validates generation metadata and fingerprints;
5. hydrates `ConfigRepositoryInterface` with merged config and canonical source records, and hydrates `ModulePlan`;
6. creates `RuntimePathContext` and `RuntimeDiagnosticsInput`;
7. supplies the exact runtime seed set and builds the compiled runtime container.

These four objects form the exact Kernel entrypoint-owned runtime seed set. Kernel hydrates `RuntimeDiagnosticsInput` from the authoritative `appEnv` in the validated `config@1` payload and the successfully loaded generation state. The input is immutable; it does not resolve the environment or rediscover artifacts. Worker does not construct a separate diagnostics input or hydrate its own seed set.

The process-child artifact-only boot path MUST NOT:

- accept individual artifact paths;
- run Bootstrap Phase A;
- run ConfigKernel Phase B;
- read source config files;
- read Composer module metadata;
- discover modules;
- resolve presets;
- execute source providers;
- compile a replacement graph;
- calculate fingerprints;
- write or repair artifacts;
- scan `generations/` for a newest generation;
- fall back to another generation.

After the compiled container is built, the child executes the canonical Worker-owned entrypoint sequence:

```text
resolve ModulePlan and WorkerRuntimeEntrypointGuard
-> assertWorkerTargetAllowed(...)
-> validate Worker target identity
-> validate platform.worker participation
-> resolve WorkerPoolSpec
-> validate received child arguments against WorkerPoolSpec
-> resolve ConfigRepositoryInterface
-> assertEntrypointAllowed(...)
-> resolve ApplicationWorker
-> ApplicationWorker::assertReady(...)
-> emit the exact readiness frame
-> enter the application-worker loop
```

A loaded generation whose authoritative `ModulePlan` does not identify `AppTarget::Worker` must be rejected, including when that generation enables `platform.worker`.

Worker target and module admission must succeed before specification resolution. Runtime-driver compatibility validation must complete before resolving `ApplicationWorker` or the selected task source.

All child boot failures MUST remain deterministic and redacted.

The launcher emits no stdout or stderr diagnostics.

A boot failure terminates the child with a non-zero process code.

The supervisor observes the child exit and maps startup failure to package-owned deterministic Worker exceptions.

Raw artifact roots, generation paths, config payloads, module-manifest payloads, container payloads, and nested throwable messages must not appear in public diagnostics.

The launcher MUST NOT forward the nested `ArtifactRuntimeBootException` reason or message.

Raw artifact roots, generation paths, config payloads, module-manifest payloads, container payloads, and nested throwable messages MUST NOT appear in public child diagnostics.

Every PCNTL and proc spawn performs a fresh artifact-only boot.

This includes replacement children created during max-request recycle.

A recycled process child:

```text
receives the effective Worker artifact root
-> resolves current
-> validates the selected generation
-> hydrates the runtime from that generation
-> validates Worker target identity and module participation
-> resolves WorkerPoolSpec
-> validates child arguments against WorkerPoolSpec
-> validates runtime-driver compatibility
-> resolves ApplicationWorker
-> executes ApplicationWorker::assertReady(...)
-> emits the exact readiness frame
-> enters the task loop
```

A replacement process child must not inherit the previous child’s selected generation, loaded artifact snapshots, runtime container, or readiness state.

## Process-exec descriptor boundary

The PCNTL worker child is forked by `WorkerProcessGuardian`, not by `WorkerSupervisor`. Before process-image replacement, the forked Guardian child performs:

```text
forked Guardian worker child
  -> close inherited authenticated Guardian-Supervisor connection
  -> detach inherited WorkerLifecycleLock descriptor
  -> reset Guardian-installed signal handlers
  -> exec package-owned child launcher
```

Supervisor-owned worker-readiness listeners, `WorkerChildTable`, `WorkerControlServer`, and `WorkerSignalController` remain in the foreground Supervisor process and therefore are not part of the Guardian PCNTL fork boundary.

```text
known Worker-owned descriptor isolation != arbitrary application or integration descriptor isolation
```

Coretsia-owned local files that can coexist with process execution request close-on-exec on POSIX. Integration-owned descriptors must follow `docs/ssot/process-exec-descriptor-safety.md`.

The proc process host is launched and authenticated only after Guardian bootstrap stdin has been consumed and closed, and before Guardian establishes the authenticated Supervisor runtime connection or acquires the generation fence. This prevents inheritance of Guardian bootstrap stdin, the later Guardian-Supervisor runtime connection, and the generation-fence descriptor, but does not prove isolation from descriptors opened before process-host startup.

For every proc spawn, the guardian-owned process-host client creates a one-shot tokenized handoff endpoint. The process host closes its current authenticated connection before `proc_open()` and establishes the replacement connection only after child launch. No proc-host protocol connection is open during `proc_open()`, so the descriptor-isolation sequence is identical on Windows and POSIX and does not rely on `ext-sockets` or `SOCK_CLOEXEC` for descriptor isolation. On Windows, the retained handoff listener separately uses `ext-sockets` and `SO_EXCLUSIVEADDRUSE` for exclusive address ownership.

## Application worker boundary

`ApplicationWorker` owns the child-process task loop.

It processes real acquired tasks sequentially without restarting PHP between tasks.

`WorkerServiceFactory::applicationWorker(...)` receives `WorkerStopSignal`, `KernelRuntimeInterface`, `WorkerTaskSourceInterface`, `Stopwatch`, `TracerPortInterface`, and `MeterPortInterface`.

`ApplicationWorker` does not depend on `RuntimePathContext`, `BootstrapConfig`, a raw application root, or transport-specific queue/HTTP APIs.

Before the child readiness frame is published, `ApplicationWorker::assertReady(...)` validates that the resolved source type matches `WorkerPoolSpec` and delegates source preflight to `WorkerTaskSourceInterface::assertReady(...)` using the safe `WorkerTaskSourceContextInterface` boundary.

The loop shape is:

```text
while processed < worker.max_requests:
    if cooperative cancellation is requested:
        break

    task = source.receive(context)

    if task is null and cancellation is requested:
        break

    if task is null without cancellation:
        fail lifecycle

    processed++
    execute task through KernelRuntimeInterface
    settle success or failure through WorkerTaskInterface
```

`worker.max_requests` counts real acquired task attempts. It does not count cooperative cancellation or transport wake-ups that do not produce a task.

The worker must not interrupt an in-flight task. In-flight application cancellation remains outside the generic Worker task-source contract.

Each task is executed by:

```text
Coretsia\Contracts\Runtime\KernelRuntimeInterface::runUnitOfWork(...)
```

The resolved `WorkerTaskType` is passed as the UnitOfWork type and is also the bounded low-cardinality observability operation id.

`ApplicationWorker` must not:

- create UnitOfWork ids;
- create correlation ids;
- write context values;
- invoke Kernel hooks directly;
- enumerate reset tags;
- call `ResetOrchestrator::resetAll()` directly;
- implement queue adapters;
- implement HTTP adapters;
- write stdout or stderr directly.

## UnitOfWork and reset discipline

Reset discipline between worker tasks is achieved only transitively through:

```text
Coretsia\Contracts\Runtime\KernelRuntimeInterface
```

The canonical flow is:

```text
begin
  -> before hooks
  -> task.execute()
  -> after hooks
  -> ResetOrchestrator::resetAll()
  -> task.complete(result)
```

When application/Kernel execution fails, `task.fail(original failure)` is invoked after the Kernel UoW has failed. If success settlement fails, `task.fail()` must not be invoked automatically.

`platform/worker` must not call hooks directly, call `ResetOrchestrator::resetAll()` directly, enumerate reset tags, or redefine Foundation reset infrastructure.

Kernel owns UnitOfWork lifecycle semantics. Foundation owns reset orchestration infrastructure. The worker runtime owns only acquisition orchestration, the long-running loop, max-request counting, and settlement sequencing.

## Task source boundary

The cross-package task-source SPI is owned by `core/contracts`:

```text
Coretsia\Contracts\Worker\WorkerTaskType
Coretsia\Contracts\Worker\WorkerTaskSourceInterface
Coretsia\Contracts\Worker\WorkerTaskSourceContextInterface
Coretsia\Contracts\Worker\WorkerTaskInterface
```

Task sources are registered through the canonical reserved tag:

```text
worker.task_source
```

Runtime code uses `ReservedTags::WORKER_TASK_SOURCE`.

`WorkerTaskSourceResolver` selects exactly one source whose tag metadata contains exactly:

```php
[
    'task_type' => 'queue', // or 'http'
]
```

Selection semantics are:

```text
0 matching sources  -> startup failure
1 matching source   -> selected source
2+ matching sources -> startup conflict
```

Priority is not a source override mechanism.

`receive()` returns one real `WorkerTaskInterface`, returns `null` only for cooperative cancellation, or throws on source/transport failure. It must not use a synthetic no-op task or `null` as an idle/no-work signal.

Task acquisition must use transport-native blocking/event-loop waiting and remain cooperatively interruptible. Every source must bound each continuous transport wait by `WorkerTaskSourceContextInterface::maxBlockingWaitMs()` and regain control to re-check cancellation. Transport-native cancellation MAY wake the wait earlier but does not relax this bound. The Worker-owned bounded wait is `min(1000 ms, worker.stop_timeout_ms)`.

`WorkerTaskInterface` settlement is single-path:

```text
UoW success  -> complete(result)
UoW failure  -> fail(original failure)
complete failure -> lifecycle settlement failure; do not call fail()
```

`platform/worker` ships no production queue or HTTP task source. Queue transports and HTTP runtime adapters are external integration/runtime packages and own their transport dependencies and settlement details.

The normative contract is `docs/ssot/worker-task-sources.md`.

## Safety limits

The worker runtime has the following safety controls.

### Module participation and process startup

`platform.worker` module participation is controlled by target-local preset and module override resolution and the resolved `ModulePlan`.

Worker startup and process-child execution additionally require the authoritative plan to identify `AppTarget::Worker`. Participation of `platform.worker` in another application target does not establish Worker startup eligibility.

`WorkerStartCommand` and the child launcher invoke `WorkerRuntimeEntrypointGuard::assertWorkerTargetAllowed()` before constructing or resolving `WorkerPoolSpec`.

After specification materialization, both entrypoints invoke `WorkerRuntimeEntrypointGuard::assertEntrypointAllowed()` to validate runtime-driver compatibility.

Supervisor resolution, process startup, and task-source resolution/readiness must not precede successful completion of the applicable entrypoint checks.

These owner preconditions do not cause Kernel to discover or infer Worker runtime-driver contributions.

Contributions are produced explicitly from `WorkerPoolSpec` inside the Worker-owned boundary.

Installing `platform/worker` must not start worker processes by itself.

Starting the worker pool is an explicit runtime command action:

```text
worker:start
```

### `worker.workers`

Controls the number of worker child processes started by the selected process driver.

The value must be a positive integer.

### `worker.max_requests`

Controls the maximum number of tasks handled by one child process before `ApplicationWorker` exits normally and the supervisor recycles that worker slot.

The value must be a positive integer.

### `worker.stop_flag_path`

Controls cooperative shutdown observation outside in-flight tasks, including interruptible task acquisition.

The supervisor writes the cooperative stop signal.

`ApplicationWorker` checks it before task acquisition. The selected task source may re-check it during interruptible `receive()` through `WorkerTaskSourceContextInterface`.

It must not interrupt an in-flight task.

### `worker.start_timeout_ms`

Controls the complete startup deadline, including guardian launch/claim, generation-fence acquisition, child spawn, runtime boot, and readiness aggregation.

The value must be a positive integer no greater than `86400000`.

### `worker.stop_timeout_ms`

Controls the cooperative shutdown phase owned by the supervisor as a strict wall-clock budget for process-driver operations in that phase.

The value must be a positive integer no greater than `86400000`.

### `worker.force_kill_timeout_ms`

Controls each post-cooperative shutdown phase as an independent strict wall-clock budget for process-driver operations:

```text
graceful terminate wait
hard-kill wait
```

The value must be a positive integer no greater than `86400000`.

### Path safety

Configured Worker-owned path values remain application-root-relative configuration values.

These include:

```text
worker.socket_path
worker.state_path
worker.stop_flag_path
```

Lifecycle discovery artifacts are package-owned and non-configurable:

```text
var/tmp/worker.lock
var/tmp/worker.lifecycle.json
var/tmp/worker.lifecycle.json.tmp
```

The configurable socket, state, state temporary, and stop-signal paths must not overlap each other or any canonical lifecycle artifact.

The derived state temporary path is:

```text
worker.state_path + ".tmp"
```

Configured relative Worker paths must:

- be non-empty;
- use normalized `/` separators;
- reject NUL and control characters;
- reject URI schemes;
- reject parent traversal;
- reject absolute Unix paths;
- reject absolute Windows drive paths;
- reject every path segment beginning with `@`.

Phase-B config validation declares the Worker-specific `@` segment restriction through `forbiddenSegmentPrefixes` on the generic `relative-safe-path` type. `WorkerPoolSpec` repeats the same check as a runtime defense-in-depth boundary.

These relative config values are distinct from both:

- the process-child artifact-root argument;
- runtime roots carried by `RuntimePathContext`.

The process-child artifact root is one launcher-owned, application-root-relative runtime input:

```text
--coretsia-worker-artifact-root=<relative-safe-path>
```

It is not a Worker config value and is not a generated artifact payload field.

The runtime roots are carried by:

```text
RuntimePathContext
```

`RuntimePathContext::applicationRoot()` and `RuntimePathContext::artifactRoot()` may be normalized absolute runtime paths.

The runtime context object and its path values must never be:

- exposed in public diagnostics;
- copied into canonical definition values;
- emitted as descriptor field values;
- serialized as generated artifact payload values;
- included in fingerprint input;
- inferred from Worker config by Worker runtime services.

The service id:

```text
Coretsia\Kernel\Runtime\RuntimePathContext
```

may still appear in required-service declarations and typed service references.

`RuntimePathContext` validation does not read the filesystem or resolve symlinks.

All Worker path diagnostics remain redacted.

## State model and state file

`WorkerStateStore` owns deterministic diagnostic state snapshots.

The default state path is:

```text
var/tmp/worker.state.json
```

The canonical state schema version is:

```text
1
```

The exact persisted fields are:

```text
version
pid
status
worker_count
ready_worker_count
driver_requested
driver
control_transport_requested
control_transport
endpoint_hash
```

The persistent status vocabulary is:

```text
starting
running
stopping
```

`stopped` is a terminal control response only and is not persisted.

`pid` is the persistent supervisor PID.

The state file is diagnostic only.

It is not liveness authority.

The liveness rules are:

```text
lifecycle lock free
  -> no Coretsia-owned active or recovering worker generation exists
  -> not running

lifecycle lock held + valid private locator + reachable authenticated control endpoint
  -> live supervisor determines starting, running, or stopping state

lifecycle lock held + missing, unreadable, malformed, oversized, symlinked, or schema-invalid private locator
  -> communication failure

lifecycle lock held + unavailable or unauthenticated control endpoint
  -> communication failure
```

A stale state file with a free lifecycle lock does not mean the pool is running.

State writes use deterministic JSON and atomic temp-file plus rename publication.

After complete shutdown, the state file is deleted.

The state file must not contain:

- timestamps;
- raw socket paths;
- raw TCP hosts or ports;
- absolute paths;
- task payloads;
- headers;
- tokens;
- environment values;
- config dumps;
- throwable messages.

Only `endpoint_hash` may identify the control endpoint in safe state and output.

## Private lifecycle locator

Lifecycle discovery deliberately separates three concepts:

```text
WorkerPoolSpec = desired configuration for creating a new pool
WorkerPoolState = redacted diagnostic snapshot of an active pool
WorkerLifecycleLocator = private endpoint, control credential, and stop deadlines of the active supervisor
```

`WorkerLifecyclePaths` is the single source of truth for canonical lifecycle artifacts:

```text
LOCK         = var/tmp/worker.lock
LOCATOR      = var/tmp/worker.lifecycle.json
LOCATOR_TEMP = var/tmp/worker.lifecycle.json.tmp
```

The locator exact schema version is `1`.

Unix locator fields are:

```text
version = 1
control_credential = 64 lowercase hexadecimal characters
control_transport = unix
socket_path = non-empty relative-safe path
tcp_host = null
tcp_port = null
stop_timeout_ms = positive bounded integer
force_kill_timeout_ms = positive bounded integer
```

TCP locator fields are:

```text
version = 1
control_credential = 64 lowercase hexadecimal characters
control_transport = tcp
socket_path = null
tcp_host = 127.0.0.1
tcp_port = 1..65535
stop_timeout_ms = positive bounded integer
force_kill_timeout_ms = positive bounded integer
```

Unknown keys, missing keys, numeric strings, unsupported versions, absolute or unsafe Unix paths, and non-null inactive transport fields are rejected.

`WorkerLifecycleLocatorStore` is the exclusive filesystem owner. It:

- encodes through `StableJsonEncoder`;
- limits the complete locator to `4096` bytes;
- creates the fixed temporary path under `umask(0177)` on POSIX;
- verifies mode `0600` before writing credential bytes;
- publishes by atomic rename;
- rejects POSIX locator files whose effective permission bits are not exactly `0600`;
- rejects symlinks and non-regular files on read;
- maps client-side read failures to deterministic communication failure;
- deletes both final and temporary locator paths idempotently.

The locator is published only after the control listener, signal handling, and `starting` state are ready, but before child spawn. It is deleted before terminal guardian release; the guardian releases the canonical generation fence last.

The locator is not liveness authority without the lock. It is not a protocol frame, must not enter `worker.state.json`, and its raw endpoint fields or control credential must not be logged or rendered by CLI commands. Endpoint identity and endpoint hash deliberately exclude the credential.

The lifecycle-command sequence is:

```text
probe canonical lifecycle lock
-> if free, return not running
-> read private lifecycle locator
-> connect to the active endpoint from the locator
-> send an authenticated status, health, or stop request
-> validate the response endpoint hash against the locator
```

`worker:status`, `worker:health`, and `worker:stop` are project-scoped installed-project operations. They remain available while the owning package is physically installed and its Console contribution can be canonically composed.

Worker target deactivation, runtime-module exclusion, Console owner exclusion, invalid Worker module resolution, invalid current Worker startup configuration, and missing current Worker artifact generation do not redefine the active lifecycle boundary.

These commands do not boot a Worker destination host, perform Worker target admission, validate Worker Phase B startup configuration, or construct or resolve `WorkerPoolSpec`, the supervisor, or a task source.

They probe the canonical application-root-local lock, read the active private locator, and connect to the endpoint recorded by the active supervisor.

`worker:stop` derives its complete request timeout from the active locator:

```text
stop_timeout_ms + (2 * force_kill_timeout_ms) + WorkerShutdownBudget::CLEANUP_TIMEOUT_MS
```

Current worker configuration therefore cannot redirect lifecycle commands away from an already-running pool or shorten the active pool's shutdown deadline.

### Crash recovery and stale locator semantics

A crashed supervisor may leave diagnostic state, a private locator, or a Unix socket. If its guardian survives, the generation fence remains held until old workers are contained and is then released by the guardian.

The canonical classifications remain:

```text
free lifecycle lock
  -> not running
  -> stale state and locator are ignored for liveness

held lifecycle lock + missing or invalid locator
  -> communication failure
```

A new start resolves the admitted Worker source host, validates Worker target identity and module participation, constructs its own `WorkerPoolSpec` from the effective Worker configuration, and validates runtime-driver compatibility before resolving the supervisor.

After its guardian acquires the canonical generation fence, the supervisor deletes the stale canonical locator before binding and publishing the new active endpoint.

Configurable state, stop-signal, and Unix-socket cleanup uses the paths from the new start spec. The canonical lock and locator paths never drift with current config.

## Control channel

The native supervisor-side control layer is split into:

```text
WorkerControlTransport
WorkerControlProtocol
WorkerControlServer
```

The project lifecycle command-side control boundary is:

```text
WorkerControlClient
WorkerControlClientInterface
```

Its canonical service definition and alias belong to `WorkerLifecycleConsoleServiceProvider`.

The command-side transport, protocol, lock, and locator-store services use dedicated service identities while preserving the existing canonical implementations and physical lifecycle resources.

`WorkerControlTransport` owns:

- address derivation;
- `listen`;
- `connect`;
- timeout-aware `accept`;
- bounded frame reads and writes;
- close;
- Unix socket cleanup.

`WorkerControlProtocol` owns exact versioned request and response schemas.

`WorkerControlServer` owns the live supervisor listener and typed sessions.

`WorkerControlClient` owns canonical lifecycle-lock probing, private locator resolution, endpoint-consistency validation, and live command request-response behavior.

The control protocol supports exactly:

```text
status
health
stop
```

It must not contain:

```text
start
```

Pool startup belongs only to the foreground `worker:start` command.

The protocol is:

- versioned;
- newline framed;
- deterministic JSON;
- bounded to one frame;
- exact-key;
- payload-free;
- strict about unknown operations and versions.

A stop request remains pending until:

- all children have exited;
- all child resources have been reaped or closed;
- state is deleted;
- the stop signal is cleared;
- the listener is closed;
- the Unix socket is removed when applicable;
- the private lifecycle locator is deleted;
- terminal guardian release has completed;
- the canonical generation fence is released.

Only then may the server return terminal:

```text
stopped
```

A disconnected status or health client must not terminate the supervisor.

Control failures map to deterministic `WorkerCommunicationFailedException`.

Public diagnostics must not expose raw endpoints, paths, payloads, headers, tokens, or throwable messages.

## Command output

Worker command output must use only contracts-level output ports.

The worker command classes write through:

```text
Coretsia\Contracts\Cli\Output\OutputInterface
```

They must not write stdout or stderr directly.

Successful public summaries may include only safe fields:

```text
status
pool_status
pid
worker_count
ready_worker_count
healthy
reason
driver
control_transport
endpoint_hash
```

`pool_status`, `healthy`, and `reason` are health-summary fields.

`reason` must be a bounded package-owned token.

Failure output must use deterministic error codes and reason tokens.

Worker-owned configuration and normalization failures preserve their concrete `WorkerException` error codes and reason tokens.

`WorkerCommandTargetResolver` translates only these Kernel destination admission reasons:

| Kernel admission reason     | Worker error code              | Worker reason               |
|-----------------------------|--------------------------------|-----------------------------|
| `command-target-ineligible` | `CORETSIA_WORKER_START_FAILED` | `worker-target-invalid`     |
| `command-owner-not-enabled` | `CORETSIA_WORKER_START_FAILED` | `worker-module-not-enabled` |

The resolver rethrows all remaining `KernelOpsFailedException` instances unchanged.

`worker:start` preserves the original error code and reason of those Kernel source-host failures and Kernel runtime-driver matrix failures.

Other unknown throwables use the safe command-specific fallback `CORETSIA_WORKER_START_FAILED: worker-start-failed`.

The command must not reclassify unrelated Kernel failures or concrete Worker-domain failures into another failure category.

Failure output must not include raw config values, raw endpoints, absolute paths, environment values, payloads, headers, tokens, stack traces, or throwable messages.

## Observability

Worker observability must comply with:

```text
docs/ssot/observability.md
```

The worker runtime uses the span names:

```text
worker.process
worker.task
```

The worker runtime uses the metric names:

```text
worker.process_total
worker.task_total
worker.task_duration_ms
```

The allowed worker process metric label is:

```text
status
```

The allowed worker task metric labels are:

```text
operation
outcome
```

Worker metric labels must not include:

```text
worker_id
pid
path
socket
endpoint
payload
exception_class
error_reason
worker_index
child_generation
exit_code
signal
```

Worker logs are summary-only.

Worker spans are summary-only.

Logger, tracer, meter, stopwatch, and context dependencies are injected.

Worker runtime classes must not instantiate observability adapters directly.

Observability adapter failures must be caught and must not change worker control flow, task control flow, reset semantics, or selected public failure.

## Redaction rules

The worker runtime must not expose:

- raw socket paths;
- raw TCP hosts;
- raw TCP ports;
- raw endpoint identifiers;
- absolute paths;
- task payloads;
- HTTP request paths;
- HTTP headers;
- cookies;
- Authorization values;
- bearer tokens;
- secrets;
- environment values;
- config dumps;
- raw command lines;
- raw JSON payloads;
- stack traces;
- previous throwable messages.

Safe runtime summaries may include:

```text
status
pool_status
pid
worker_count
ready_worker_count
healthy
reason
driver
control_transport
endpoint_hash
operation
outcome
duration_ms
```

`reason` is allowed only as a bounded package-owned health or error token.

Child PIDs and child generations are not public summary fields.

Endpoint identity may be represented publicly only as a deterministic hash.

## Operational notes

### Package removal

Operators must stop the active Worker pool and complete the canonical lifecycle shutdown before physically removing `platform/worker` through Composer or configured DependencySync apply.

Worker target deactivation or module exclusion does not itself stop an active supervisor.

The installed-project lifecycle contribution remains available while its owning package is physically installed. It does not retain otherwise removable Composer packages.

Composer operations and configured DependencySync apply must not inspect active supervisor resources, infer package retention from lifecycle state, or implicitly stop the pool.

Deployment owns coordination of Worker lifecycle shutdown and subsequent physical package removal.

### State files

The worker state file is runtime state, not a generated architecture artifact.

It is stored under the application runtime tree by default.

Operators may inspect it locally for debugging, but runtime public output must remain redacted.

### Pid handling

The worker runtime does not introduce a separate pid file.

The safe persistent supervisor PID is part of `worker.state.json`.

The pid may appear in allowed safe summaries and span/log attributes only where the observability policy allows it.

The pid must not be used as a metric label.

### Control transport

Unix control transport is local and path-based.

TCP control transport is host/port based.

Both transports are lifecycle-only.

Neither transport may carry task payloads.

Raw transport endpoint values are considered sensitive.

### Graceful and forced shutdown

Shutdown may be requested through:

```text
live stop request
SIGTERM
SIGINT
platform-native console control event
```

Signal handlers record shutdown intent only.

The synchronous supervisor event loop performs shutdown.

The cooperative stop signal is written only by the supervisor.

The worker child observes it only outside an in-flight UnitOfWork, so acquired application work is allowed to finish. `ApplicationWorker` checks before acquisition, and the selected source may re-check during interruptible `receive()`.

The shutdown deadlines are:

```text
stop_timeout_ms
force_kill_timeout_ms
force_kill_timeout_ms
```

They apply to:

```text
cooperative exit
-> graceful terminate
-> hard kill
```

Successful shutdown requires all children to be reaped and all process resources to be closed.

The stop signal is not primary control and is not terminal acknowledgement.

The private lifecycle locator is deleted before terminal guardian release.

The generation fence is released by the guardian only after every owned worker is reaped/closed and proc-host shutdown is complete when applicable.

### Cross-platform behavior

`pcntl` is not assumed to exist on every platform.

Every platform resolves `worker.driver=auto` to `proc` only when the common authenticated process-bootstrap capability, the per-worker ProcHost handoff transport, and the required platform-specific supervisor signal capability are available. On Windows, retained Worker loopback listeners used by bootstrap, ProcHost handoff, and child readiness require the sockets extension and `SO_EXCLUSIVEADDRUSE` for exclusive address ownership. Otherwise start validation fails deterministically.

Unix-domain sockets are not assumed to exist on every PHP runtime.

When Unix-domain sockets are unavailable, `worker.control.transport=auto` resolves to `tcp`.

## Non-goals

This architecture document does not define:

- queue backend behavior;
- acknowledgement semantics;
- retry semantics;
- dead-letter behavior;
- scheduler behavior;
- HTTP request production;
- PSR-7 request construction;
- routing;
- middleware;
- CLI binary dispatch;
- command catalog construction;
- external service-manager configuration;
- deployment restart policy;
- process-group, job-object, or cgroup policy;
- RoadRunner integration;
- Swoole integration;
- FrankenPHP integration;
- public worker plugin APIs;
- production artifact-compilation consumption of declarative provider definitions;
- container artifact schema;
- config merge implementation;
- config validation implementation;
- production observability exporter configuration.

## Required update path

Changing Worker declarative runtime or Console contribution wiring, required-service declarations, startup target-host resolution, lazy supervisor resolution, task-source selection, or runtime path seed policy requires updating:

```text
docs/adr/ADR-0017-persistent-worker-supervisor-application-worker.md
docs/architecture/worker.md
docs/adr/ADR-0030-canonical-runtime-container-definitions.md
docs/ssot/runtime-container-definitions.md
docs/ssot/modules-and-manifests.md
docs/ssot/tags.md
packages/platform/worker/tests/Contract/WorkerConsoleServiceProviderContractTest.php
packages/platform/worker/tests/Integration/WorkerCommandUsesWorkerTargetHostTest.php
```

Changing the process-child artifact-root input, artifact-generation selection, artifact-runtime hydration, runtime seed ownership, or child compiled-container boot requires updating:

```text
docs/architecture/worker.md
docs/adr/ADR-0029-kernel-container-compile-artifact.md
docs/ssot/compiled-container.md
docs/ssot/artifact-generations.md
docs/adr/ADR-0031-atomic-artifact-generations.md
packages/platform/worker/tests/Contract/CoretsiaWorkerChildLauncherContractTest.php
packages/platform/worker/tests/Integration/CompiledWorkerGraphContainsRequiredRuntimeServicesTest.php
```

Changing worker process ownership, supervisor/process-driver/application-worker boundaries, state schema, task-source SPI/selection semantics, or process-driver extension policy requires updating:

```text
docs/adr/ADR-0017-persistent-worker-supervisor-application-worker.md
docs/architecture/worker.md
```

Changing runtime-driver ids, Kernel selector rules, contribution composition, compatibility rules, or runtime-driver matrix failure semantics requires updating:

```text
docs/adr/ADR-0027-runtime-driver-resolution.md
docs/ssot/runtime-drivers.md
docs/architecture/runtime-driver-resolution.md
docs/architecture/worker.md
```

Changing Worker startup target admission, task-type-to-contribution mapping, or Worker entrypoint ordering also requires updating:

```text
packages/platform/worker/src/Internal/WorkerCommandTargetResolverInterface.php
packages/platform/worker/src/Console/WorkerCommandTargetResolver.php
packages/platform/worker/src/Runtime/WorkerRuntimeEntrypointGuard.php
packages/platform/worker/src/Internal/WorkerRuntimeDriverContributions.php
packages/platform/worker/tests/Unit/WorkerRuntimeDriverContributionsTest.php
packages/platform/worker/tests/Contract/WorkerStartCommandContractTest.php
packages/platform/worker/tests/Integration/WorkerCommandUsesWorkerTargetHostTest.php
packages/platform/worker/tests/Contract/CoretsiaWorkerChildLauncherContractTest.php
```

Changing the `worker` config root ownership or defaults/rules authority requires updating:

```text
docs/ssot/config-roots.md
```

Changing canonical lifecycle paths, locator schema, locator publication, lifecycle-command discovery, or active timeout ownership requires updating:

```text
docs/adr/ADR-0017-persistent-worker-supervisor-application-worker.md
docs/architecture/worker.md
docs/ssot/observability.md
packages/platform/worker/README.md
packages/platform/worker/tests/Unit/WorkerLifecycleLocatorTest.php
packages/platform/worker/tests/Integration/WorkerLifecycleLocatorStoreFilesystemTest.php
packages/platform/worker/tests/Integration/WorkerLifecycleConfigDriftTest.php
packages/platform/worker/tests/Contract/WorkerLifecycleLocatorOwnershipContractTest.php
```

Changing worker spans, metrics, or allowed metric labels requires updating:

```text
docs/ssot/observability.md
```

## Verification boundaries

Worker integration and contract tests must verify:

- canonical separation of native runtime, enabled startup, and installed-project lifecycle provider definitions;
- exclusive lifecycle-provider ownership of the canonical `WorkerControlClient` binding, interface alias, and required-service declaration;
- preservation of native control-server, transport, protocol, lifecycle-lock, and locator-store ownership when both contribution families are composed together;
- Worker startup using the actual admitted Worker configuration, `ModulePlan`, runtime path context, and child artifact root;
- Worker target identity validation before module participation validation and `WorkerPoolSpec` construction or resolution;
- deterministic distinction between `worker-target-invalid` and `worker-module-not-enabled`;
- runtime-driver compatibility validation after specification materialization and before applicable supervisor or application-worker resolution;
- preservation of concrete Worker-domain failures and unrelated Kernel source-host and runtime-driver errors;
- rejection of non-Worker artifact generations even when they enable `platform.worker`;
- lifecycle operations against the canonical active supervisor independently of current Worker membership, runtime-module participation, startup configuration, or selected artifact generation;
- disappearance of installed-project command contributions after physical removal of the owning package.

The process ownership, generation fencing, authenticated control, child readiness, task execution, and cleanup requirements remain governed by `docs/adr/ADR-0017-persistent-worker-supervisor-application-worker.md` and `docs/ssot/worker-process-bootstrap.md`.

## Cross-references

- [Runtime Driver Resolution Architecture](./runtime-driver-resolution.md)
- [Config Roots Registry](../ssot/config-roots.md)
- [Modules and Manifests SSoT](../ssot/modules-and-manifests.md)
- [Tags SSoT](../ssot/tags.md)
- [Application Dependency Sync SSoT](../ssot/application-dependency-sync.md)
- [Observability SSoT](../ssot/observability.md)
- [Process-Exec Descriptor Safety SSoT](../ssot/process-exec-descriptor-safety.md)
- [Worker Process Bootstrap SSoT](../ssot/worker-process-bootstrap.md)
- [Runtime Drivers SSoT](../ssot/runtime-drivers.md)
- [UnitOfWork and Reset Contracts SSoT](../ssot/uow-and-reset-contracts.md)
- [ADR-0017: Persistent worker supervisor and application worker](../adr/ADR-0017-persistent-worker-supervisor-application-worker.md)
- [ADR-0019: Enhanced reset for long-running services](../adr/ADR-0019-enhanced-reset-long-running.md)
- [ADR-0020: Kernel runtime UnitOfWork SPI](../adr/ADR-0020-kernel-runtime-uow-spi.md)
- [ADR-0027: Runtime driver resolution and compatibility matrix](../adr/ADR-0027-runtime-driver-resolution.md)
- [Artifact Generations SSoT](../ssot/artifact-generations.md)
- [Compiled Container SSoT](../ssot/compiled-container.md)
- [ADR-0029: Kernel compiled container artifact](../adr/ADR-0029-kernel-container-compile-artifact.md)
- [Canonical Runtime Container Definitions SSoT](../ssot/runtime-container-definitions.md)
- [ADR-0030: Canonical Runtime Container Definitions](../adr/ADR-0030-canonical-runtime-container-definitions.md)
- [ADR-0032: Process-Exec Descriptor Safety](../adr/ADR-0032-process-exec-descriptor-safety.md)
- [ADR-0034: CLI tag-first command catalog](../adr/ADR-0034-cli-tag-first-command-catalog.md)
