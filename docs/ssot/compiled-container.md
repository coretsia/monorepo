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

# Compiled Container Payload and Artifact-Only Boot Semantics (SSoT)

```yaml
owner: core/kernel
```

This document is the canonical SSoT for the Kernel-owned REAL `container@1` compiled-container payload schema, compiled-container graph rules, service definition lifecycle semantics, compiled alias lifecycle semantics, and artifact-only runtime boot policy.

It intentionally does not redefine the global artifact envelope, canonical artifact header fields, deterministic serialization law, or artifact registry rows. Those are owned by `docs/ssot/artifacts.md`.

It intentionally does not define Kernel artifact production orchestration, fingerprint input construction, fingerprint exclusions, artifact output path policy, or cache verification classification. Those are owned by `docs/ssot/artifacts-and-fingerprint.md` and `docs/ssot/cache-verify.md`.

## Goal

`container@1` is the Kernel-owned compiled-container artifact identity.

For the same deterministic compiled-container inputs, Coretsia must be able to produce the same REAL `container.php` bytes and build the same runtime Foundation container behavior without reading source config files, discovering modules, running providers as a fallback, or compiling a new container during production runtime boot.

This document defines:

- the canonical `container@1` payload schema;
- the deterministic compiled graph shape used by that payload;
- service definition lifecycle semantics;
- compiled alias lifecycle semantics;
- parameter bag semantics;
- tag payload semantics;
- closure/callable rejection semantics;
- artifact-only runtime boot inputs;
- runtime seed ownership and hydration semantics;
- exact runtime seed-set semantics;
- artifact-runtime boot failure semantics after generation selection.

## Authority Boundary (MUST)

This document owns only compiled-container-specific rules for:

- REAL `container@1` payload fields;
- compiled service definition schema;
- compiled parameter bag schema;
- compiled alias schema;
- compiled tag schema;
- canonical definition-set-to-definition-graph compile semantics;
- linkage between the canonical compiled `DefinitionGraph`, Kernel artifact fingerprint identity, and REAL `container@1` payload construction;
- production graph-completeness semantics;
- compiled-container closure/callable rejection semantics;
- compiled-container runtime boot semantics;
- compiled-container validation and runtime-hydration failure semantics.

This document MUST NOT redefine:

- the canonical artifact envelope shape;
- canonical artifact header fields;
- canonical artifact registry rows;
- global deterministic serialization law;
- Kernel artifact path policy;
- Kernel fingerprint input construction;
- Kernel fingerprint exclusions;
- Kernel cache clean/dirty/invalid classification;
- global observability metric catalog or label allowlist;
- Foundation container provider ordering policy;
- Foundation `TagRegistry` discovery, ordering, and dedupe semantics;
- Coretsia-reserved DI tag identifier ownership through `Coretsia\Foundation\Tag\ReservedTags`;
- reset orchestration semantics;
- platform routing artifacts such as `routes@1`.

Those rules remain owned by their canonical SSoT documents.

## Relationship to Global Artifact Law (MUST)

`container@1` MUST remain compatible with the global artifact envelope and deterministic serialization law defined by `docs/ssot/artifacts.md`.

The REAL compiled-container artifact MUST use the canonical Kernel artifact envelope:

```php
[
    '_meta' => <canonical artifact header>,
    'payload' => <compiled-container payload>,
]
```

This document describes only the `payload` value for the `container@1` artifact.

This document MUST NOT add, remove, rename, or redefine artifact header fields.

This document MUST NOT add, remove, rename, or redefine artifact registry rows.

## REAL `container@1` Payload Shape (MUST)

The REAL `container@1` payload MUST be a deterministic map with exactly these top-level fields:

```text
aliases
compiled
kind
parameters
services
tags
```

The canonical payload shape is:

```php
[
    'aliases' => <alias map>,
    'compiled' => true,
    'kind' => 'compiled',
    'parameters' => <parameter map>,
    'services' => <service-definition map>,
    'tags' => <tag discovery map>,
]
```

The payload MUST satisfy:

```text
kind = compiled
compiled = true
```

The payload MUST NOT use any other `kind` or `compiled` value.

The payload MUST NOT contain unknown top-level fields.

The payload top-level map fields MUST be deterministic maps:

```text
aliases
parameters
services
tags
```

Empty maps are valid:

```php
[
    'aliases' => [],
    'compiled' => true,
    'kind' => 'compiled',
    'parameters' => [],
    'services' => [],
    'tags' => [],
]
```

An empty compiled graph is a valid REAL `container@1` payload.

## Deterministic Value Law (MUST)

Compiled-container payload values MUST be deterministic schema values only.

Allowed value forms are:

```text
null
bool
int
string
list<value>
map<string, value>
```

Compiled-container payload values MUST NOT contain:

- floats;
- objects;
- resources;
- closures;
- anonymous functions;
- callable objects;
- raw PHP callable arrays as runtime data;
- reflection objects;
- source snippets;
- absolute paths;
- raw env values;
- raw config payload dumps;
- secrets;
- process ids;
- hostnames;
- usernames;
- timestamps;
- filesystem metadata.

Map keys owned by compiled-container payloads MUST be deterministic strings.

Map keys owned by compiled-container payloads MUST be sorted by byte-order string comparison where the producing component owns map ordering.

Lists preserve caller-supplied order when list order is semantic.

## Compile Input Semantics (MUST)

Production compiled-container input MUST be canonical, provider-produced, and closure-free.

`ArtifactCompiler` and `CacheVerifier` MUST receive one `ModuleResolution` and MUST NOT receive a raw container descriptor iterable.

Both production operations MUST obtain their graph through:

```text
RuntimeContainerGraphCompiler
```

The authoritative application root MUST be propagated from the same resolved `BootstrapConfig` used by the owning compile or verification operation.

The canonical production graph compilation entrypoint is:

```php
public function compile(
    ModuleResolution $moduleResolution,
    array $compiledConfig,
    string $applicationRoot,
): DefinitionGraph
```

The application-root argument is mandatory and MUST NOT have a compatibility default.

For one graph compilation, `RuntimeContainerGraphCompiler` MUST:

1. consume the supplied `ModuleResolution`;
2. consume the already-validated target-local compiled Phase-B configuration;
3. consume the authoritative application root;
4. create one `ContainerDefinitionContext` from the compiled Phase-B config;
5. resolve one canonical `ContainerProviderPlan` through `ContainerProviderPlanResolver`;
6. admit native runtime providers, eligible Console contribution providers exclusively for Console composition, and selected-target application providers through the canonical provider-planning policy;
7. process native runtime providers in target-local module topological and provider declaration order, admitted Console contribution providers in canonical owner-module and declaration order, and selected-target application providers in exact terminal declaration order;
8. instantiate each provider only at its ordered definition-collection step;
9. invoke the provider's canonical `define()` method;
10. build one immutable `ContainerDefinitionSet` per provider;
11. validate application-owned contribution ownership before merging its definition set;
12. associate actual provider-local definition operations and required-service declarations with their corresponding provider-plan entries;
13. validate complete provider registration evidence, contribution ownership, and, for Console composition, trusted command service origins before merging or descriptor normalization;
14. for Console composition, append the canonical availability-context definition set containing normalized project membership, trusted service origins, and ordered admitted provider identity;
15. merge all admitted sets in exact order;
16. delegate the merged set to `ContainerCompiler`;
17. validate final graph completeness;
18. return one `DefinitionGraph`.

Provider planning MUST NOT instantiate providers.

Non-Console composition MUST remain target-local. It MUST NOT admit Console contribution providers, import foreign target runtime definitions, or append the Console availability-context definition contribution.

Console composition MUST consume the effective project membership and successful project target plan projection belonging to the supplied `ModuleResolution`.

These cross-target inputs authorize command-provider admission only. They MUST NOT replace or extend the selected target's runtime `ModulePlan` or Phase-B configuration.

The canonical provider-plan entry, ordering, registration provenance, and contribution admission contracts are defined by `docs/ssot/runtime-container-definitions.md`.

The returned `DefinitionGraph` is immutable operation output.

Within one artifact compilation, configuration-hashing operation, or cache verification operation, that exact graph MUST be reused for:

```text
container-graph fingerprint bucket construction
REAL container@1 payload construction
```

The caller MUST NOT compile a replacement graph between those two uses.

`ContainerCompiler` owns low-level deterministic `ContainerDefinitionSet`-to-`DefinitionGraph` normalization.

Its public input MUST be:

```php
public function compile(
    ContainerDefinitionSet $definitions,
): DefinitionGraph;
```

`ContainerDefinitionSet::toDescriptorStream()` is an internal canonical descriptor representation consumed by Kernel provider registration admission and low-level `ContainerCompiler` normalization.

It is not a production caller API and MUST NOT become an independently supplied production graph input.

Provider-plan order, definition-set order, and definition-operation order are semantically significant.

`RuntimeContainerGraphCompiler` and `ContainerCompiler` MUST NOT globally re-sort providers, modules, definition sets, or definition operations before applying binding collision semantics.

Compiled-container compile semantics MUST preserve the Foundation binding collision policy for admitted provider operations:

- later service binding overrides earlier service binding for the same service id;
- later alias binding overrides earlier alias binding for the same alias;
- later parameter binding overrides earlier parameter binding for the same parameter name;
- duplicate tag registration for the same `(tag, serviceId)` is ignored after the first registration.

Kernel-owned provider registration admission MUST reject conflicting Console command ownership claims and inadmissible contribution binding replacements before descriptor normalization can conceal them.

Admission MUST NOT implement an alternative tag ordering, tag registry, or duplicate-collapse algorithm.

`ContainerCompiler` MUST NOT:

- read source config files;
- read generated artifacts;
- write artifacts;
- calculate fingerprints;
- resolve `BootstrapConfig`;
- resolve `ModuleResolution`;
- resolve `ModulePlan`;
- discover or instantiate providers;
- validate final graph completeness;
- run provider-based runtime boot;
- instantiate runtime services while compiling the graph;
- emit stdout or stderr;
- instantiate Noop observability implementations directly.

## Console availability definition contribution (MUST)

Compiled Console composition MUST include the admitted declarative command services, their canonical tags, and the protected command availability context through the existing `ContainerDefinitionSet` and `DefinitionGraph` schemas.

The canonical Kernel implementation is:

```text
Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext
```

It is exposed through the Contracts port:

```text
Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface
```

`RuntimeContainerGraphCompiler` MUST contribute the following deterministic parameters through the canonical definition model:

```text
kernel.console.project_targets
kernel.console.service_origins
kernel.console.provider_plan
```

`kernel.console.project_targets` contains the canonical effective project membership.

`kernel.console.service_origins` contains the trusted origin records of actual admitted declarative command registrations.

Every service origin record contains exactly:

```text
array{
    serviceId: string,
    kind: 'native'|'contribution'|'project-contribution'|'application',
    moduleId: string|null,
    providerClass: string,
    enabledTargets: list<array{app: string}>
}
```

`kernel.console.provider_plan` contains the normalized ordered identity projection of admitted provider-plan entries:

```text
array{
    moduleId: string|null,
    providerClass: string,
    moduleOrder: int,
    providerOrder: int,
    kind: 'native'|'contribution'|'project-contribution'|'application',
    enabledTargets: list<array{app: string}>
}
```

The provider projection MUST preserve exact canonical provider-plan order.

Project membership and enabled-target membership use descriptor-safe ordered target records:

```text
list<array{app: string}>
```

Every target record contains exactly the `app` key and one canonical AppTarget token.

The same descriptor-safe representation is used by static CLI command scope metadata.

The canonical record representation does not extend the supported descriptor value vocabulary and MUST NOT weaken raw callable-array rejection.

The availability context MUST be contributed as a canonical class service consuming parameter references to `kernel.console.project_targets` and `kernel.console.service_origins`.

The canonical interface binding MUST be a graph-owned alias targeting that context service.

`RuntimeContainerGraphCompiler` MUST validate the actual availability context constructor representation before publishing or comparing expected artifacts.

Compiled-container hydration MUST construct the immutable context from the canonical graph definitions and parameter values.

The context decodes target records into canonical normalized target-string lists exposed through the Contracts port.

The context service is not an external runtime seed.

Provider contributions MUST NOT define or replace either protected availability-context service identity or the reserved Console identity parameters. Provider tags, alias targets, and service-method factory targets MUST NOT reference the protected availability-context identities.

The canonical compiled graph MUST NOT contain:

- a `ContainerProviderPlan` object;
- provider instances;
- complete cross-target `ModulePlan` objects or exports;
- foreign target runtime configuration;
- application provider declaration paths;
- raw registration evidence;
- an independently persisted command catalog or registry.

Console provider and trusted origin identity participate only through the canonical deterministic service, alias, parameter, and tag definitions.

No additional command artifact, provider-plan artifact, container payload field, runtime seed, or fingerprint input is permitted.

Non-Console compiled graphs MUST remain target-local and MUST NOT receive the canonical Console availability definition contribution or imported Console command providers.

### Source-only Kernel Ops boundary

The direct source-only Kernel Ops command registrations owned by `CliServiceProvider::register()` are not part of its canonical declarative runtime contribution.

Their source-host service bindings, actual tag claims, `KernelOpsRequestResolver`, and protected Kernel Ops host dependencies MUST NOT enter the compiled runtime graph.

Compiled Console composition MUST preserve the same canonical declarative command definitions, effective project membership, and trusted origin records for declaratively registered commands as source composition.

Source-only Kernel Ops commands MUST retain their actual native provider origin in the source availability context. The compiled availability context MUST NOT contain origins for those commands; `originForService()` MUST return `null` for their service identities.

The absence of a source-only command from the declarative graph does not authorize adding a synthetic service, tag, origin record, or independent fingerprint field for that command.

The canonical source-host exception and actual registration admission rules are defined by `docs/ssot/runtime-container-definitions.md`.

CLI command scope and metadata semantics are defined by `docs/ssot/tags.md`.

## `DefinitionGraph` Semantics (MUST)

`DefinitionGraph` is the Kernel-owned deterministic compiled-container graph model.

It is an internal compilation model, not a public DTO marker class.

It MUST contain only exported deterministic array data for:

```text
aliases
parameters
services
tags
```

It MUST NOT store `ServiceDefinition`, `ParameterBag`, `TagRegistry`, `TaggedService`, or runtime object instances as payload state.

It MUST NOT use PHP object identity as compiled payload state.

The exported graph shape MUST be:

```php
[
    'aliases' => <alias map>,
    'parameters' => <parameter map>,
    'services' => <service-definition map>,
    'tags' => <tag discovery map>,
]
```

`DefinitionGraph::toArray()` is also the canonical graph representation used for graph fingerprint identity.

The graph fingerprint path MUST hash the complete canonical exported shape.

It MUST therefore cover semantic values contained by the graph, including:

- service type;
- service class;
- factory class;
- factory service id;
- factory method;
- constructor/factory arguments;
- service references;
- parameter references;
- class references;
- shared lifecycle flag;
- parameter values;
- alias targets;
- tag membership;
- effective tag priority;
- deterministic owner-defined tag metadata.

The graph representation MUST NOT contain filesystem paths, runtime instances, provider instances, runtime seeds, or process-specific object identity.

## Service Definition Schema (MUST)

The `services` payload field MUST be a deterministic map:

```php
[
    '<service-id>' => <service definition>,
]
```

Each service definition MUST be a deterministic map with exactly these fields:

```text
arguments
construction
id
shared
type
```

The canonical service definition shape is:

```php
[
    'arguments' => <argument list>,
    'construction' => <construction map>,
    'id' => '<service-id>',
    'shared' => <bool>,
    'type' => '<service type>',
]
```

The `id` field MUST equal the surrounding service map key.

The `shared` field MUST be a boolean.

The `arguments` field MUST be a list.

The `construction` field MUST be a deterministic map.

Unknown service definition fields MUST be rejected.

## Service Definition Lifecycle Subsection (MUST)

Compiled service definitions carry lifecycle through the `shared` field.

The lifecycle values are:

```text
shared = true
shared = false
```

`shared = true` means the runtime Foundation container resolves the service once per container instance and stores the resolved value in the resolved-instance cache.

`shared = false` means the runtime Foundation container resolves the service on every `Container::get($id)` call and MUST NOT store the resolved value in the resolved-instance cache.

The default compile-side lifecycle for service definitions is `shared = true` unless the canonical service definition explicitly selects otherwise.

The compiled `shared` field applies only to compiled service definitions.

It does not apply to:

- compiled aliases;
- tag registrations;
- parameter values;
- runtime support instances injected by the compiled-container runtime boot boundary.

`ContainerBuilder::instance(...)` semantics remain Foundation-owned and represent already-created shared runtime instances.

## Service Type: `class` (MUST)

A class service definition MUST use:

```text
type = class
```

Its construction map MUST use exactly this shape:

```php
[
    'class' => '<class-reference>',
]
```

The `class` value MUST be a deterministic class reference string.

The runtime container MAY instantiate the class through reflection using the resolved `arguments` list.

The construction map MUST NOT contain closures, callable arrays, object instances, reflection objects, absolute paths, source snippets, or runtime callable payloads.

## Service Type: `factory` (MUST)

A factory service definition MUST use:

```text
type = factory
```

Its construction map MUST use exactly one nested `factory` map:

```php
[
    'factory' => <factory map>,
]
```

The factory map MUST use one of the canonical factory shapes defined below.

The factory map MUST NOT use non-canonical flat construction keys such as:

```text
factoryClass
factoryServiceId
serviceId
type
```

Those flat keys are not the canonical REAL `container@1` factory construction shape.

### Factory Class-Method Shape (MUST)

A factory class-method construction MUST use:

```php
[
    'factory' => [
        'class' => '<factory-class-reference>',
        'kind' => 'class-method',
        'method' => '<method-name>',
    ],
]
```

The nested factory map MUST contain exactly these fields:

```text
class
kind
method
```

The `kind` field MUST be:

```text
class-method
```

The `class` field MUST be a deterministic class reference string.

The `method` field MUST be a safe method name.

Runtime invocation MUST call a public static method on the factory class.

### Factory Service-Method Shape (MUST)

A factory service-method construction MUST use:

```php
[
    'factory' => [
        'kind' => 'service-method',
        'method' => '<method-name>',
        'service' => '<factory-service-id>',
    ],
]
```

The nested factory map MUST contain exactly these fields:

```text
kind
method
service
```

The `kind` field MUST be:

```text
service-method
```

The `service` field MUST reference a known compiled service id or known compiled alias id.

The `service` field MUST NOT reference a reserved runtime support service id.

The `method` field MUST be a safe method name.

Runtime invocation MUST resolve the factory service from the compiled runtime container and then call the named method.

## Argument and Reference Schema (MUST)

Compiled service arguments MUST be represented as a list.

Argument values MUST use deterministic value forms only.

Compiled-container references MUST be represented as deterministic maps.

### Service Reference (MUST)

A service reference argument MUST use exactly this shape:

```php
[
    'id' => '<service-id>',
    'type' => 'service',
]
```

The referenced id MUST be a known compiled service id, known compiled alias id, or canonical external runtime-seed service id.

The canonical external runtime-seed service ids are:

```text
Coretsia\Foundation\Container\Container
Psr\Container\ContainerInterface
Coretsia\Foundation\Tag\TagRegistry
Coretsia\Contracts\Config\ConfigRepositoryInterface
Coretsia\Kernel\Module\ModulePlan
Coretsia\Kernel\Runtime\RuntimePathContext
Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput
```

Compiled service and alias definitions MUST NOT define or shadow canonical external runtime-seed service ids.

Producer acceptance of a runtime-seed reference establishes only graph completeness against the canonical allowlist.

Container-owned runtime support instances are materialized by the Foundation container.

Entrypoint-owned runtime seed instances are materialized by the artifact-only runtime hydration boundary and supplied through `RuntimeContainerSeedSet`.

No runtime object instance is serialized into the service reference or compiled graph.

### Parameter Reference (MUST)

A parameter reference argument MUST use exactly this shape:

```php
[
    'name' => '<parameter-name>',
    'type' => 'parameter',
]
```

The referenced parameter name MUST exist in the compiled `parameters` payload map.

### Class Reference (MUST)

A class reference argument MUST use exactly this shape:

```php
[
    'class' => '<class-reference>',
    'type' => 'class',
]
```

The class reference MUST be deterministic schema data.

It MUST NOT imply runtime object identity.

## Parameter Bag Schema (MUST)

The `parameters` payload field MUST be a deterministic map:

```php
[
    '<parameter-name>' => <deterministic value>,
]
```

Empty parameter maps are valid.

Parameter names MUST be deterministic safe strings.

Parameter values MUST use deterministic schema values only.

Parameter values MUST NOT contain:

- floats;
- objects;
- resources;
- closures;
- anonymous functions;
- callable objects;
- raw PHP callable arrays;
- reflection objects;
- source snippets;
- absolute paths;
- raw env values;
- secrets.

The parameter bag MUST NOT duplicate the full `config@1` compiled config payload.

The following parameter names are reserved and MUST NOT be accepted as compiled parameter names:

```text
config
compiledConfig
compiled_config
```

The parameter bag may contain intentionally selected deterministic parameter values, but it is not the canonical runtime config snapshot.

Runtime config snapshot ownership remains with the seeded `ConfigRepositoryInterface`, which is hydrated from the already-read and schema-validated `config@1` payload before `CompiledContainerFactory` is called.

## Alias Schema (MUST)

The `aliases` payload field MUST be a deterministic map:

```php
[
    '<alias-id>' => '<target-service-id>',
]
```

Empty alias maps are valid.

Alias ids MUST be deterministic safe service-id strings.

Alias targets MUST be deterministic safe service-id strings.

Alias ids MUST NOT equal their target ids.

Alias ids MUST NOT conflict with compiled service ids.

Alias ids MUST NOT define or shadow canonical external runtime-seed service ids.

Alias targets MUST point to known compiled service ids or known compiled alias ids.

Alias targets MUST NOT point to canonical external runtime-seed service ids.

## Alias Lifecycle Rule for Compiled Aliases (MUST)

Compiled aliases MUST be runtime delegation wrappers.

Compiled aliases MUST be registered as non-shared runtime definitions.

Compiled aliases MUST NOT own independent lifecycle state.

Compiled aliases MUST NOT convert a non-shared target into a shared target.

Compiled aliases MUST NOT cache the resolved target.

Each alias resolution MUST delegate to the target service id through the runtime container.

The target service definition owns lifecycle through its own `shared` field.

## Tag Schema (MUST)

The `tags` payload field MUST be a deterministic map:

```php
[
    '<tag-name>' => [
        [
            'id' => '<service-id>',
            'meta' => <string-keyed-deterministic-map>,
            'priority' => <int>,
        ],
    ],
]
```

Empty tag maps are valid.

Tag names MUST be deterministic safe tag strings.

Coretsia-reserved DI tag names, when present in the compiled `tags` payload, MUST use the canonical identifier strings declared by `Coretsia\Foundation\Tag\ReservedTags`.

This document does not introduce new reserved tag identifiers and does not authorize additional code-level registries for Coretsia-reserved DI tag identifiers.

Custom or user-defined non-reserved tag strings MAY appear in compiled payloads only when they come from compile-time container metadata and satisfy the tag string safety rules.

Each tag entry MUST contain exactly these fields:

```text
id
meta
priority
```

The `id` field MUST be a deterministic service id string.

The `id` field MUST resolve to a compiled graph service or to a compiled alias chain that terminates in a compiled graph service.

A tagged service id MUST NOT resolve to a canonical external runtime seed.

A tagged service id MUST NOT reference a compile-host service.

A tagged alias chain MUST NOT be cyclic.

The `meta` field MUST be an empty array or a string-keyed deterministic map.

Tag metadata is owner-defined runtime discovery data. It MUST preserve the canonical metadata already normalized by Foundation declarative container definitions so artifact-only runtime consumers observe the same metadata without provider fallback.

Tag metadata values MAY contain only deterministic schema values:

```text
null
bool
int
string
list<value>
map<string, value>
```

Tag metadata MUST NOT contain service/parameter/class references, closures, callable objects, raw callable arrays, object instances, resources, reflection objects, source snippets, absolute paths, raw env values, or secrets.

Tag metadata map keys MUST be deterministic safe map keys. Map keys are normalized recursively by byte-order `strcmp`; list order remains semantic and MUST be preserved.

Descriptor-safe CLI command scope target membership uses ordered records rather than a flat target-string list:

```php
[
    ['app' => 'api'],
    ['app' => 'web'],
]
```

This representation remains ordinary deterministic list/map metadata subject to the generic compiled descriptor safety rules.

The corresponding runtime target-string lists are exposed only through the normalized command scope and availability contracts.

The canonical `cli.command` metadata schema is owned by `docs/ssot/tags.md`. No CLI-specific exception to metadata normalization or callable rejection is permitted.

The `priority` field MUST be an integer.

Tag entry lists MUST preserve canonical Foundation discovery order:

```text
priority DESC
id ASC
```

The `id ASC` comparison MUST use byte-order string comparison.

Duplicate service ids inside the same tag list MUST be rejected in existing artifact validation.

Compile-time tag duplicate handling MUST preserve canonical Foundation first-wins semantics per `(tag, serviceId)`.

For compiled Console composition, actual command service ownership claims MUST pass Kernel provider-origin admission before the generic compiled tag normalization step.

Only admitted registration operations participate in Foundation first-wins duplicate handling.

Deterministic owner-defined tag metadata MUST be emitted into the compiled-container tag payload and restored into the runtime Foundation `TagRegistry`.

This is a generic Kernel transport guarantee. Kernel MUST NOT interpret owner-specific metadata keys such as Worker task-source `task_type` or CLI command metadata.

Kernel-owned Console provider registration admission validates the reserved command tag identity, associated service binding, and actual provider origin. It does not interpret CLI metadata fields or calculate command applicability.

Metadata semantics and semantic validation remain with the consuming package.

Because compiled tag metadata is part of canonical `DefinitionGraph::toArray()`, any semantic tag-metadata change MUST change the `containerGraph` fingerprint bucket and therefore the complete artifact generation id.

## Foundation Tag and Reset Linkage (MUST)

Compiled-container tag payload semantics MUST preserve Foundation tag discovery semantics.

Compiled-container code MUST NOT invent a second tag ordering rule.

Compiled-container code MUST NOT invent a second tag dedupe rule.

Reset discovery semantics remain Foundation/reset-owned.

The reset discovery tag identifier is the Coretsia-reserved DI tag string `kernel.reset`, declared by `Coretsia\Foundation\Tag\ReservedTags::KERNEL_RESET` and registered in `docs/ssot/tags.md`.

The compiled-container payload may carry the service ids, priorities, and deterministic owner-defined metadata required for runtime discovery, but it MUST NOT redefine reset tag ownership, reset ordering semantics, reset failure taxonomy, or reset-specific observability.

Those rules are owned by:

```text
docs/ssot/tags.md
docs/ssot/di-tags-and-middleware-ordering.md
docs/ssot/reset-tags.md
```

## Closure and Callable Rejection Semantics (MUST)

Compiled-container compile and artifact production MUST reject any closure, anonymous function, callable object, raw PHP callable array, object instance, resource, reflection object, source snippet, absolute path, runtime callable payload, raw env value, or secret before such data can become serialized `container@1` payload state.

Closure rejection is a compiled-container semantic invariant.

It is not a generic PHP-source static gate.

Runtime provider closures may exist in non-artifact builder mode, compile-time wiring, tests, or provider-based scaffolding, but any definition that reaches the compiled-container graph MUST be represented as deterministic schema data.

Factory behavior MUST be represented by deterministic class references, service ids, method names, service references, parameter references, and scalar/list/map arguments.

Factory behavior MUST NOT be represented by serialized PHP callables or closures.

Compile failures for invalid compiled-container input MUST use:

```text
CORETSIA_CONTAINER_COMPILE_FAILED
container-compile-failed
```

Diagnostics for compile failures MUST NOT expose:

- closure dumps;
- source snippets;
- absolute paths;
- raw config values;
- raw env values;
- raw payload dumps;
- OS error messages;
- stack traces;
- throwable messages;
- previous throwable messages.

## Production Graph Completeness Semantics (MUST)

`RuntimeContainerGraphCompiler` MUST validate the final compiled graph through:

```text
ContainerGraphCompletenessValidator
```

Completeness validation MUST run:

- after all ordered provider definition sets have been merged;
- after `ContainerCompiler` has produced one `DefinitionGraph`;
- before `ArtifactCompiler` writes any artifact;
- before `CacheVerifier` compares expected artifacts with existing bytes.

Provider registration admission and contribution ownership validation MUST precede definition merging.

Final graph completeness validation remains authoritative for the complete compiled topology, including the canonical Console availability-context service, its port alias, and referenced parameters.

The Console availability context MUST satisfy the existing graph-owned service and parameter reference rules without introducing an external runtime-seed exception.

Source-only imperative bindings MUST NOT satisfy required dependencies of the compiled declarative graph.

External-reference contexts are:

```text
service argument references
required service ids
```

An external-reference context MAY resolve to:

- a compiled service;
- a compiled alias chain terminating in a compiled service;
- a canonical external runtime-seed service id.

Graph-owned binding contexts are:

```text
alias targets
service-method factory service ids
tagged service ids
```

A graph-owned binding context MUST resolve to:

- a compiled service; or
- a compiled alias chain terminating in a compiled service.

A graph-owned binding context MUST NOT resolve to a runtime seed.

Completeness validation MUST reject:

- missing service references;
- missing parameter references;
- missing service-method factory services;
- missing alias targets;
- alias cycles;
- missing tagged services;
- tagged runtime seeds;
- tagged compile-host services;
- unsatisfied required service ids;
- service and alias bindings using the same id;
- service or alias bindings that define runtime-seed ids;
- compile-host service bindings or references;
- service constructions whose class is a compile-host service.

Definition and completeness failures MUST use:

```text
CORETSIA_CONTAINER_DEFINITION_INVALID
container-definition-invalid
```

The bounded reasons are:

```text
definition-invalid
reference-invalid
provider-invalid
required-service-invalid
```

Binding collisions with reserved runtime seeds or compile-host ids use:

```text
definition-invalid
```

Missing or invalid references use:

```text
reference-invalid
```

Unsatisfied required-service declarations use:

```text
required-service-invalid
```

## Artifact Production Linkage (MUST)

`RuntimeContainerGraphCompiler` owns production provider-definition collection, ordered set merging, low-level graph compilation, and graph-completeness validation.

`ContainerCompiler` owns only deterministic normalization of one ordered `ContainerDefinitionSet` into one `DefinitionGraph`.

`ArtifactCompiler` and `CacheVerifier` MUST use the same `RuntimeContainerGraphCompiler` path.

Both operations MUST use this ordering:

```text
compiled Phase-B config
  -> RuntimeContainerGraphCompiler
  -> DefinitionGraph
  -> ConfigFingerprintInputBuilder
  -> FingerprintCalculator
  -> artifact envelope construction
```

`ConfigFingerprintInputBuilder` MUST receive the graph before fingerprint calculation.

`CompiledContainerBuilder` MUST receive the same graph after fingerprint calculation and owns wrapping its payload in the canonical Kernel artifact envelope through `ArtifactEnvelopeFactory`.

Neither operation may compile or substitute a second graph between fingerprint input construction and REAL `container@1` envelope construction.

`CompiledContainerBuilder` MUST build the REAL `container@1` payload shape defined by this document.

`CompiledContainerBuilder` MUST set:

```text
kind = compiled
compiled = true
```

`CompiledContainerBuilder` MUST NOT:

- compile the container graph;
- calculate fingerprints;
- assemble artifact envelopes manually;
- read files;
- write files;
- validate existing artifacts;
- instantiate runtime services;
- emit stdout or stderr.

Fingerprint calculation, artifact writing, artifact path policy, and cache verification linkage are owned by `docs/ssot/artifacts-and-fingerprint.md`.

## Container Graph Fingerprint Linkage (MUST)

The canonical compiled `DefinitionGraph` MUST participate in Kernel artifact fingerprint identity.

The detailed graph-bucket schema and fingerprint-input ownership are defined by:

```text
docs/ssot/artifacts-and-fingerprint.md
```

This document defines only the compiled-container linkage requirements.

The graph fingerprint bucket MUST be derived from:

```text
DefinitionGraph::toArray()
  -> stable JSON encoding
  -> SHA-256
```

The fingerprint input MUST contain safe graph identity and bounded summary counts, not the raw graph payload.

Provider-plan objects, independent module and application provider class inventories, complete project module plans, and application provider declaration paths MUST NOT be added as separate graph fingerprint fields.

For Console composition, normalized effective project membership, actual trusted command service origins, owner-enabled target membership, and ordered admitted provider identity participate in the existing graph hash through the canonical availability definition parameters.

Static command scope participates through canonical command tag metadata.

Class and factory identities contained by canonical graph service definitions remain covered by the same graph hash.

Source-only registrations that are absent from the compiled declarative graph MUST NOT be artificially represented solely to influence fingerprint identity.

The graph bucket MUST NOT contain:

- filesystem paths;
- source paths;
- artifact paths;
- provider instances;
- runtime service instances;
- runtime container instances;
- runtime seeds;
- process-specific object identity.

Any semantic change to the canonical graph MUST change Kernel artifact fingerprint identity.

At minimum, fingerprint coverage MUST detect changes to:

- service class;
- factory class;
- factory method;
- service reference;
- parameter value;
- alias target;
- effective tag priority;
- deterministic owner-defined tag metadata, including canonical command scope;
- effective Console project membership represented in graph definitions;
- trusted command origin and actual owner-enabled target membership represented in graph definitions;
- ordered admitted Console provider identity represented in graph definitions;
- shared lifecycle flag.

Repeated graph compilation that produces the same canonical exported graph MUST produce the same graph fingerprint identity.

An isolated non-Console target resolution failure MUST affect Console graph identity only when it changes canonical graph inputs, including actual admitted contributions or owner-enabled target membership.

A destination resolution failure that leaves canonical Console graph inputs unchanged MUST NOT independently invalidate the compiled Console generation.

The exact graph used for graph fingerprint construction MUST be the graph wrapped by `CompiledContainerBuilder` into the expected or produced REAL `container@1` envelope.

## Existing Artifact Validation Semantics (MUST)

Existing `container@1` artifacts MUST be validated by artifact header semantics and compiled-container payload schema semantics.

Validation MUST NOT rely on PHP object identity.

Validation MUST NOT rely on runtime class type checks as the source of truth for artifact validity.

A valid REAL `container@1` artifact payload MUST satisfy:

```text
kind = compiled
compiled = true
```

Existing artifact validation MUST reject:

- invalid envelope shape;
- invalid header semantics;
- wrong artifact name;
- wrong schema version;
- missing payload fields;
- unknown payload fields;
- non-REAL payload kind;
- `compiled !== true`;
- invalid service definition shapes;
- invalid parameter maps;
- invalid alias maps;
- invalid tag maps;
- duplicate ids inside a tag entry list;
- tag entries not ordered by `priority DESC, id ASC`;
- floats, objects, resources, closures, callable payloads, raw source snippets, raw env values, and other non-deterministic payload values.

### ModulePlan-derived module-manifest payload

The existing `module-manifest@1` artifact has envelope `_meta.schemaVersion = 1` and an exact `ModulePlan`-derived `payload.schemaVersion = 1`. Its only payload keys are:

```text
app
enabled
excluded
modules
schemaVersion
topologicalOrder
```

`enabled` and `excluded` are disjoint unique sorted module-id lists; `topologicalOrder` preserves dependency-first order, not alphabetical order. `modules` contains exactly enabled module entries. `ModulePlanArtifactHydrator` validates and restores this payload as the immutable runtime `ModulePlan`; the contracts `ModuleManifest` remains a distinct compile-host installed-discovery snapshot. No compile-host selection or namespace-source object enters the payload or runtime seeds. `config@1`, `container@1`, and `artifact-generation@1` retain their identities and schema versions.

Compile-host-only values and services include `ModuleResolutionOrchestrator`, `ModulePlanResolver`, `ModuleGraphResolver`, `ModuleSelectionFactory`, `PresetNamespaceResolver`, both preset-source implementations, `ResolvedModuleOverrides`, and `ModuleSelection`. They MUST NOT be emitted as compiled service definitions, aliases, parameters, or runtime seeds. The existing immutable `ModulePlan` remains the approved runtime seed hydrated exclusively from the validated `module-manifest@1` payload. `WorkerServiceProvider` and `WorkerRuntimeEntrypointGuard` consume the hydrated plan without performing Composer discovery, namespace resolution, preset loading, or selection/graph resolution.

## Runtime Seed Ownership and Hydration (MUST)

The canonical runtime-seed service-id allowlist contains two ownership categories.

Container-owned runtime support ids are:

```text
Coretsia\Foundation\Container\Container
Psr\Container\ContainerInterface
Coretsia\Foundation\Tag\TagRegistry
```

These objects are materialized by Foundation container construction.

They MUST NOT be included in `RuntimeContainerSeedSet`.

Entrypoint-owned runtime seed ids are:

```text
Coretsia\Contracts\Config\ConfigRepositoryInterface
Coretsia\Kernel\Module\ModulePlan
Coretsia\Kernel\Runtime\RuntimePathContext
Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput
```

These objects MUST be materialized before compiled graph service factories are registered.

The explicit law is:

```text
Runtime seeds are entrypoint-owned runtime objects.
They are not provider definitions, artifact payloads, or fingerprint inputs.
```

The entrypoint-owned runtime seed set MUST be represented by:

```text
Coretsia\Kernel\Container\RuntimeContainerSeedSet
```

The seed set MUST contain exactly:

```text
ConfigRepositoryInterface
ModulePlan
RuntimePathContext
RuntimeDiagnosticsInput
```

The seed set MUST reject:

- missing ids;
- additional ids;
- arbitrary ids;
- list-shaped input;
- non-object values;
- objects that do not satisfy the corresponding service id.

The canonical hydration is:

```text
config@1 payload.sources
  -> ConfigValueSourceArtifactHydrator
  -> canonical source records

config@1 payload.config + canonical source records
  -> ArrayConfigRepository
  -> ConfigRepositoryInterface

module-manifest@1 payload
  -> ModulePlanArtifactHydrator
  -> ModulePlan

ArtifactRuntimeInput
  -> RuntimePathContext

config@1 payload.appEnv + successfully validated and loaded generation state
  -> RuntimeDiagnosticsInput
```

`ArrayConfigRepository` MUST receive the merged config and canonical hydrated source records explicitly. The repository MUST NOT synthesize provenance or repeat config formation. Its runtime source-selection and explain semantics are owned by `docs/ssot/config-and-env.md`.

`RuntimeDiagnosticsInput` is an immutable Kernel entrypoint-owned runtime object. `ArtifactRuntimeSeedFactory` constructs it using the authoritative frozen `appEnv` from the validated config artifact and the loaded-generation state explicitly supplied by `ArtifactRuntimeBooter` after successful generation validation. The resulting artifact-only runtime reports `artifactGenerationLoaded() = true`. Source-host construction uses the already-resolved `BootstrapConfig::appEnv()` and supplies `false`.

The diagnostics input MUST NOT resolve the environment, inspect artifact files, consult process environment variables, or rediscover generations. It MUST NOT contain generation identifiers, paths, or artifact payloads. Subsequent changes to process environment or `current` MUST NOT alter an existing runtime's input. Generation-summary semantics are owned by `docs/ssot/artifact-generations.md`.

`ModulePlanArtifactHydrator` MUST validate:

- exact top-level keys;
- exact module-entry keys;
- exact `app`, `enabled`, `excluded`, `modules`, `schemaVersion`, and `topologicalOrder` payload keys;
- exact `moduleId`, `composerName`, `requires`, and `conflicts` entry keys;
- schema version `1` and a valid application target;
- canonical, unique, `strcmp`-sorted and disjoint `enabled`/`excluded` module-id sets;
- one module entry per enabled id and no entries for excluded ids;
- required dependency closure and absence of enabled module conflicts;
- cycle-free graph and canonical deterministic dependency-first topological order;
- canonical `ModulePlan` round-trip representation.

`ModulePlanArtifactHydrator` MUST NOT:

- read Composer metadata;
- discover installed modules;
- resolve mode presets;
- read source files;
- execute providers;
- emit stdout or stderr.

`ArtifactRuntimeInput` is entrypoint input.

It is not an artifact payload.

It carries:

```text
applicationRoot
artifactRoot
```

Those values may be normalized absolute runtime paths.

The same immutable input shape is used by both canonical configured resolution and explicit caller-owned location inputs.

Configured consumer startup obtains the input through `ArtifactRuntimeInputResolver`. Hosts that already own both resolved locations MAY construct the input explicitly.

Neither construction path introduces additional artifact paths, configuration fields, or runtime seed identities.

They MUST NOT be copied into:

- canonical provider definitions;
- compiled descriptor values;
- `DefinitionGraph`;
- `container@1`;
- `module-manifest@1`;
- `config@1`;
- graph fingerprint buckets;
- complete fingerprint input.

## Configured Artifact Runtime Input Resolution (MUST)

Configured consumer startup MAY resolve the canonical artifact runtime input through the public Kernel facade:

```text
Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver
```

The canonical entrypoint is:

```php
public function resolve(
    BootstrapInput $input,
): ArtifactRuntimeInput
```

`ArtifactRuntimeInputResolver` is a final stateless facade with no constructor dependencies.

Configured consumer startup MUST construct this facade explicitly outside runtime container registration.

The resolver reuses:

- the existing Kernel package seed configuration loader;
- the canonical Bootstrap Phase A resolver;
- the existing `BootstrapConfig` resolution;
- the canonical `ArtifactPathResolver`.

It returns the existing `ArtifactRuntimeInput` using the resolved application root and canonical artifact root.

The configured artifact location policy remains owned by:

```text
docs/ssot/artifacts-and-fingerprint.md
docs/adr/ADR-0023-kernel-bootstrap-phase-a.md
```

This resolution is a separate pre-runtime operation preceding artifact-only runtime boot.

`ArtifactRuntimeInputResolver` MUST NOT:

- execute ConfigKernel Phase B;
- discover or resolve runtime modules;
- resolve `ContainerProviderPlan`;
- load or evaluate `apps/providers.php`;
- instantiate or execute source definition providers;
- construct a runtime container;
- inspect artifact files or generation pointers;
- select or validate an artifact generation;
- invoke `ArtifactRuntimeBooter`;
- register runtime services or introduce runtime seeds.

The resolver MUST NOT introduce an additional artifact location configuration contract, artifact path fallback, or artifact-root construction mechanism.

Hosts that already own resolved application and artifact roots MAY construct `ArtifactRuntimeInput` directly.

Configured resolution and explicit caller-owned input MUST converge on the same immutable `ArtifactRuntimeInput` contract and the same artifact-only runtime boot boundary.

`ArtifactRuntimeBooter` remains the exclusive owner of immutable generation selection, generation validation, runtime seed hydration, and compiled-container construction.

`ArtifactRuntimeBooter` MUST NOT invoke configured input resolution or repeat Bootstrap Phase A.

## Artifact-Only Runtime Boot Inputs (MUST)

Production runtime boot paths covered by compiled-container semantics MUST use artifact-only boot.

The complete public input is:

```text
ArtifactRuntimeInput
  applicationRoot
  artifactRoot
```

`artifactRoot` identifies the final Kernel artifact root containing:

```text
generations/
current
generation.lock
```

The public boot facade is:

```php
public function boot(
    ArtifactRuntimeInput $input,
): ContainerInterface;
```

`ArtifactRuntimeBooter` MUST:

1. locate `current` through `ArtifactGenerationLocator`;
2. require one valid selected `ArtifactGeneration`;
3. read exact bytes and decode envelopes through the canonical non-executing Kernel artifact reader/parser for `module-manifest.php`, `config.php`, `container.php`, and `generation-manifest.php`;
4. validate `module-manifest@1`, `config@1`, `container@1`, and `artifact-generation@1`;
5. require every artifact envelope fingerprint to equal the selected generation id;
6. require generation-manifest byte-length and SHA-256 metadata to match the exact runtime artifact bytes;
7. hydrate `ArrayConfigRepository` from merged config and canonical source records and expose it as `ConfigRepositoryInterface`;
8. hydrate one canonical `ModulePlan`;
9. create `RuntimeDiagnosticsInput` from the validated `config@1` payload's `appEnv` and the loaded-generation state;
10. create `RuntimePathContext`;
11. create the exact `RuntimeContainerSeedSet`;
12. build the runtime Foundation container from the already-read `container@1` envelope.

`ArtifactRuntimeBooter` and its artifact readers MUST NOT execute, evaluate, include, or require generated artifact bytes during generation validation, runtime seed hydration, or compiled-container construction. `container.php` is a compiled declarative data structure; only its validated decoded model may drive runtime container construction.

`ArtifactRuntimeBooter` MUST NOT:

- accept caller-selected individual artifact paths;
- run Bootstrap Phase A;
- resolve configured artifact runtime input;
- read or evaluate application provider declarations;
- execute source definition providers.

Configured artifact runtime input resolution MUST NOT introduce provider-based runtime fallback. Failure to resolve the configured input or boot the selected generation MUST remain a failure of the corresponding canonical boundary.

When booting a compiled Console graph, artifact-only runtime construction MUST hydrate the canonical availability context from validated graph definitions.

It MUST NOT rerun Console contribution admission, reconstruct cross-target module plans, inspect installed provider metadata, execute command providers, or recreate source-only Kernel Ops host registrations.

A compiled non-Console runtime MUST receive only its target-local graph and canonical runtime seeds.

`CompiledContainerFactory` MUST expose:

```php
public function buildFromEnvelope(
    array $containerEnvelope,
    RuntimeContainerSeedSet $seeds,
): Container;
```

`CompiledContainerFactory` MUST:

- receive an already-read `container@1` envelope;
- validate the REAL compiled-container payload;
- receive the exact entrypoint-owned runtime seed set;
- obtain the Foundation container config snapshot from the seeded `ConfigRepositoryInterface`;
- build the runtime container without filesystem reads.

`CompiledContainerFactory` MUST NOT:

- receive a container artifact path;
- receive a separate config payload;
- read `module-manifest@1`, `config@1`, or `container@1` from the filesystem;
- run source providers;
- compile a replacement graph.

Artifact-only runtime boot MUST NOT:

- read source config files;
- run ConfigKernel Phase B;
- run module discovery;
- read Composer metadata;
- run source providers as fallback;
- compile a replacement graph;
- calculate fingerprints;
- write or repair artifacts.

Provider-based container construction MAY remain available only for:

- compile-time artifact production;
- test scaffolding;
- explicitly documented non-production paths outside this SSoT.

Any future developer-mode fallback requires a separate ADR and MUST NOT be implied by this document.

## Runtime Container Construction Semantics (MUST)

Runtime container construction MUST combine deterministic compiled graph definitions with already-created runtime support objects.

The canonical construction order is:

1. validate the REAL `container@1` payload;
2. validate compiled service, alias, parameter, tag, and reference semantics;
3. validate that compiled services and aliases do not define runtime seed ids;
4. validate the exact `RuntimeContainerSeedSet`;
5. obtain the compiled config snapshot from the seeded `ConfigRepositoryInterface`;
6. create `TagRegistry` from the compiled tag payload;
7. create `ContainerBuilder` with that config snapshot;
8. register entrypoint-owned runtime seed instances;
9. register compiled service factories;
10. register compiled aliases as non-shared delegation factories;
11. register the runtime `TagRegistry` instance;
12. build the Foundation container.

Entrypoint-owned runtime seed instances MUST be registered before compiled service factories so compiled services may resolve:

```text
ConfigRepositoryInterface
ModulePlan
RuntimePathContext
RuntimeDiagnosticsInput
```

Compiled service definitions MUST be registered using their compiled `shared` lifecycle value.

Compiled aliases MUST be registered as non-shared delegation factories.

The runtime `TagRegistry` MUST be derived from the compiled `tags` payload.

All canonical runtime seed ids MUST be available for service argument reference resolution where explicitly allowed:

```text
Coretsia\Foundation\Container\Container
Psr\Container\ContainerInterface
Coretsia\Foundation\Tag\TagRegistry
Coretsia\Contracts\Config\ConfigRepositoryInterface
Coretsia\Kernel\Module\ModulePlan
Coretsia\Kernel\Runtime\RuntimePathContext
Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput
```

Compiled services and aliases MUST NOT define or shadow any canonical runtime seed id.

Compiled alias targets MUST NOT point to runtime seed ids.

Service-method factory services MUST NOT resolve to runtime seed ids.

Tagged service ids MUST NOT resolve to runtime seed ids.

The exact seed map and the object type associated with every entrypoint-owned seed id MUST be validated at the compiled-container hydration boundary.

## Artifact-Runtime Failure Semantics (MUST)

The public artifact-runtime boot exception is:

```text
CORETSIA_ARTIFACT_RUNTIME_BOOT_FAILED: reason-token
```

The stable public reasons are:

```text
artifact-runtime-boot-generation-invalid
artifact-runtime-boot-module-manifest-artifact-invalid
artifact-runtime-boot-container-artifact-invalid
artifact-runtime-boot-runtime-container-invalid
```

`artifact-runtime-boot-generation-invalid` MUST cover selected-generation failures and config-repository hydration failures, including:

- absent, malformed, unreadable, or symlinked `current`;
- invalid generation directory or generation file path state;
- missing, unreadable, or symlinked generation files;
- invalid artifact envelope or schema in the selected generation;
- invalid `artifact-generation@1`;
- generation-manifest byte-length or SHA-256 mismatch;
- artifact envelope fingerprint mismatch;
- a schema-valid `config@1` payload that cannot hydrate `ArrayConfigRepository`.

`artifact-runtime-boot-module-manifest-artifact-invalid` MUST cover a schema-valid `module-manifest@1` payload that cannot hydrate one canonical `ModulePlan`.

`artifact-runtime-boot-container-artifact-invalid` MUST cover an already-read, generation-valid REAL `container@1` envelope that cannot build the runtime Foundation container.

`artifact-runtime-boot-runtime-container-invalid` MUST cover unexpected failure while creating the exact runtime seed set.

`ContainerArtifactInvalidException` is an internal compiled-container validation exception.

Its stable internal reasons MAY distinguish:

```text
container-artifact-invalid
container-artifact-envelope-invalid
container-artifact-header-invalid
container-artifact-payload-invalid
container-artifact-schema-invalid
container-artifact-schema-version-invalid
container-artifact-non-compiled
```

`ArtifactRuntimeBooter` MUST map compiled-container construction failure to the public `artifact-runtime-boot-container-artifact-invalid` reason.

Artifact-runtime diagnostics MUST NOT expose:

- artifact roots;
- generation or artifact paths;
- raw artifact bytes or payloads;
- raw config values;
- raw env values;
- PHP warning text;
- OS error messages;
- closure dumps;
- source snippets;
- stack traces;
- throwable messages;
- previous throwable messages.

## Observability Semantics (MUST)

Compiled-container compile observability is owned by `ContainerCompiler`.

`ContainerCompiler` MUST emit only safe bounded observability data.

The compile span name is:

```text
kernel.container_compile
```

The compile metrics are:

```text
kernel.container_compile_total
kernel.container_compile_duration_ms
```

The only compile metric label is:

```text
outcome
```

Allowed `outcome` values are:

```text
success
failure
```

Compiled-container compile observability MUST comply with the global observability SSoT.

This document does not own the global metrics catalog.

Observability failures MUST NOT alter compile behavior, compile results, exception precedence, artifact payload semantics, or runtime boot behavior.

Provider registration and factory wiring MUST NOT start spans, emit metrics, or write logs merely by registering compiled-container services.

## Provider Registration Non-Semantics (MUST)

Registering compiled-container services in a provider MUST NOT compile a container.

Provider registration MUST NOT:

- read source config files;
- read generated artifacts;
- write artifacts;
- calculate fingerprints;
- verify cache;
- run `ConfigKernel::compile(...)`;
- resolve `BootstrapConfig`;
- resolve `ModulePlan`;
- resolve `ModuleResolution`;
- resolve `ContainerProviderPlan`;
- instantiate definition providers;
- invoke provider `define()` methods;
- compile or validate a runtime graph;
- build `EnvRepositoryInterface`;
- run module discovery;
- run runtime providers as a fallback;
- invoke reset orchestration;
- start a UnitOfWork;
- emit stdout or stderr;
- start compiled-container spans;
- emit compiled-container metrics;
- write compiled-container logs.

Provider registration only wires services.

## Security and Redaction (MUST)

Compiled-container code MUST prefer safe tokens, omission, hashes, lengths, counts, and safe ids over raw values.

Compiled-container compile, payload construction, artifact validation, and artifact-only runtime boot MUST NOT expose:

- raw config values;
- raw env values;
- dotenv values;
- credentials;
- tokens;
- private keys;
- cookies;
- authorization headers;
- request or response bodies;
- raw queue payloads;
- raw SQL;
- raw artifact payloads;
- raw fingerprint input;
- absolute paths;
- local usernames;
- hostnames;
- process ids;
- stack traces;
- throwable messages;
- previous throwable messages;
- PHP warning text;
- private customer data;
- PII.

Safe diagnostics may include:

```text
safe artifact names
safe basenames
safe status tokens
safe reason tokens
safe counts
safe hashes
safe lengths
safe source ids
safe service ids when explicitly safe
safe key paths
```

## Non-goals / Clarifications (MUST)

- This document does not define the global artifact envelope.
- This document does not define artifact header fields.
- This document does not define artifact registry rows.
- This document does not define Kernel artifact production orchestration.
- This document does not define Kernel fingerprint input construction.
- This document does not own the `containerGraph` bucket schema; that schema is owned by `docs/ssot/artifacts-and-fingerprint.md`.
- This authority boundary does not make graph-to-fingerprint linkage optional.
- This document does not define Kernel fingerprint exclusions.
- This document does not define Kernel cache verification classification.
- This document does not define the global observability metrics catalog.
- This document does not define config root ownership.
- This document does not define the `config@1` payload schema.
- This document does not define `routes@1` production.
- This document does not define platform routing artifact behavior.
- This document does not define reset orchestration semantics.
- This document does not define middleware discovery semantics.
- This document does not make artifact generation part of runtime request lifecycle.
- This document does not require cache verification during normal provider registration.
- This document does not allow automatic runtime fallback when `container.php` is missing or invalid.
- Producer acceptance of canonical runtime-seed references does not serialize runtime objects; compiled-runtime seed instances are materialized only by the artifact-only runtime hydration boundary.

## Implementation Linkage

Canonical implementation points include:

```text
packages/core/kernel/src/Container/ContainerCompiler.php
packages/core/kernel/src/Container/RuntimeContainerGraphCompiler.php
packages/core/kernel/src/Container/ContainerGraphCompletenessValidator.php
packages/core/kernel/src/Container/RuntimeContainerSeedIds.php
packages/core/kernel/src/Container/RuntimeContainerSeedSet.php
packages/core/kernel/src/Boot/ArtifactRuntimeInput.php
packages/core/kernel/src/Boot/ArtifactRuntimeInputResolver.php
packages/core/kernel/src/Boot/ArtifactRuntimeBooter.php
packages/core/kernel/src/Boot/Exception/ArtifactRuntimeBootException.php
packages/core/kernel/src/Boot/ArtifactRuntimeSeedFactory.php
packages/core/kernel/src/Runtime/RuntimeDiagnosticsInput.php
packages/core/kernel/src/Config/Source/ConfigValueSourceArtifactHydrator.php
packages/core/kernel/src/Module/ModulePlanArtifactHydrator.php
packages/core/kernel/src/Container/Provider/ContainerProviderPlanResolver.php
packages/core/kernel/src/Container/Provider/ContainerProviderPlan.php
packages/core/kernel/src/Container/Provider/ConsoleCommandAvailabilityContext.php
packages/core/contracts/src/Cli/Discovery/CommandAvailabilityContextInterface.php
packages/core/kernel/src/Module/ModuleResolution.php
packages/core/kernel/src/Container/CompiledContainerFactory.php
packages/core/kernel/src/Container/Exception/ContainerArtifactInvalidException.php
packages/core/kernel/src/Container/Definition/ServiceDefinition.php
packages/core/kernel/src/Container/Definition/ParameterBag.php
packages/core/kernel/src/Container/Definition/DefinitionGraph.php
packages/core/kernel/src/Artifacts/Fingerprint/ContainerGraphFingerprintBucketBuilder.php
packages/core/kernel/src/Artifacts/Fingerprint/ConfigFingerprintInputBuilder.php
packages/core/kernel/src/Artifacts/Fingerprint/FingerprintCalculator.php
packages/core/kernel/src/Artifacts/Compiler/ArtifactCompiler.php
packages/core/kernel/src/Artifacts/Verifier/CacheVerifier.php
packages/core/kernel/src/Artifacts/Builders/CompiledContainerBuilder.php
packages/core/kernel/src/Artifacts/Verifier/ArtifactSchemaValidator.php
packages/core/kernel/src/Artifacts/Php/PhpArtifactReader.php
packages/core/kernel/src/Artifacts/ArtifactEnvelopeFactory.php
packages/core/foundation/src/Tag/ReservedTags.php
packages/core/foundation/src/Tag/TagRegistry.php
packages/core/foundation/src/Discovery/DeterministicOrder.php
```

These implementation points do not change this document's authority boundary.

## Cross-references

- [SSoT Index](./INDEX.md)
- [Artifact Header and Schema Registry](./artifacts.md)
- [Kernel Artifacts and Fingerprint Behavior](./artifacts-and-fingerprint.md)
- [Cache Verification Behavior](./cache-verify.md)
- [Observability Naming, Metrics Catalog, and Labels Allowlist](./observability.md)
- [DI Container, Tags, and Middleware Ordering](./di-tags-and-middleware-ordering.md)
- [Canonical Runtime Container Definitions](./runtime-container-definitions.md)
- [Tag Registry](./tags.md)
- [Modules and Manifests](./modules-and-manifests.md)
- [ADR-0030: Canonical Runtime Container Definitions](../adr/ADR-0030-canonical-runtime-container-definitions.md)
- [Reset Tags and Long-Running Runtime Reset Semantics](./reset-tags.md)
- [DTO Policy](./dto-policy.md)
