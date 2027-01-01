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

# DI Tags and Middleware Ordering SSoT

```yaml
owner: core/foundation
```

## Scope

This document is the Single Source of Truth for Coretsia DI tag discovery consumption rules, canonical discovery ordering, tag registration dedupe behavior, and consumer obligations.

It applies to every runtime consumer that obtains ordered service discovery lists from:

```text
Coretsia\Foundation\Tag\TagRegistry::all(string $tag)
```

Coretsia-reserved DI tag identifier strings are declared separately in:

```text
Coretsia\Foundation\Tag\ReservedTags
```

`ReservedTags` owns identifier strings only. `TagRegistry` owns runtime tagged-service discovery lists, ordering, and dedupe behavior.

This document does not introduce DI tags, config roots, config keys, generated artifacts, middleware classes, middleware stacks, kernel lifecycle behavior, or package-specific tag metadata schemas.

## Normative language

The words MUST, MUST NOT, SHOULD, SHOULD NOT, and MAY are normative.

## Goal

Runtime packages need one deterministic discovery protocol for tagged services.

The protocol MUST prevent consumers from inventing competing discovery ordering, sorting, deduplication, or tagged-service registration mechanisms.

Consumer-owned execution composition MAY apply its explicitly documented execution-role and participation policies without redefining Foundation's canonical discovery output.

This document defines:

- discovery-list consumption rules;
- canonical deterministic ordering;
- canonical dedupe behavior;
- consumer obligations;
- HTTP middleware slot references;
- priority guidance boundaries.

## Required source SSoTs

This document depends on the following canonical SSoTs:

```text
docs/ssot/tags.md
docs/ssot/http-middleware-catalog.md
docs/ssot/runtime-container-definitions.md
docs/ssot/http-middleware-wiring.md
```

The tag registry SSoT remains the canonical owner of reserved DI tag names, semantic owner rows, reserved prefixes, and tag naming rules.

The canonical code-level registry for Coretsia-reserved DI tag identifier strings is:

```text
Coretsia\Foundation\Tag\ReservedTags
```

The HTTP middleware catalog remains the canonical owner of HTTP middleware slot taxonomy, slot contents, baseline middleware placement, and HTTP-specific ownership boundaries.

The HTTP middleware wiring SSoT owns effective HTTP slot composition, conditional participation, canonical outermost error-boundary placement, final application action dispatch placement, and PSR-15 execution.

These execution policies consume Foundation's canonical discovery output without changing its ordering or deduplication algorithm.

The runtime container definitions SSoT is the canonical owner of the Foundation declarative provider SPI, canonical operation shapes, operation-order preservation, typed value references, parameter later-binding behavior, immutable definition-set semantics, and one-complete-set source application.

This document remains the canonical owner of `TagRegistry` discovery ordering, first-wins tag dedupe, tagged-service consumer obligations, and the baseline Foundation definition-lifecycle semantics shared by imperative and declarative registration paths.

## Ownership boundary

This document MUST NOT redefine tag ownership or registry rows from:

```text
docs/ssot/tags.md
```

This document MUST NOT declare or duplicate Coretsia-reserved DI tag identifier constants.

Runtime package source MUST use `Coretsia\Foundation\Tag\ReservedTags::*` as the only code-level identifier registry for Coretsia-reserved DI tag identifiers.

This document MUST NOT redefine HTTP middleware catalog ownership, slot contents, middleware class placement, optional package participation, or HTTP middleware implementation rules from:

```text
docs/ssot/http-middleware-catalog.md
```

This document owns only:

- discovery consumption rules;
- deterministic ordering rule;
- dedupe rule;
- consumer obligations.

Middleware contribution registration and middleware execution are separate ownership boundaries.

Foundation owns canonical declarative service registration, reserved tag identifiers, tagged-service discovery, deterministic discovery ordering, and effective container service resolution.

HTTP-specific slot composition, middleware metadata admission, feature-toggle evaluation, canonical execution-role placement, PSR-15 traversal, and guarded continuation enforcement remain owned by `platform/http`.

Foundation MUST NOT interpret HTTP middleware execution policy or introduce PSR-15 execution dependencies solely to support middleware contribution registration.

Middleware-producing packages MUST consume the existing Foundation registration and discovery APIs without requiring `platform/http` solely for contribution registration.

## Non-goals

This document does not define:

- new DI tags;
- new reserved tag prefixes;
- tag owner package IDs;
- reserved tag identifier constants;
- additional code-level registries for Coretsia-reserved DI tag identifiers;
- tag metadata schemas;
- config roots;
- config keys;
- canonical declarative container operation shapes;
- declarative definition-set merge and source-application mechanics;
- module-plan or orchestration-owned provider-list construction;
- HTTP middleware implementation;
- HTTP middleware class lists;
- HTTP middleware defaults;
- kernel hook execution;
- reset orchestration implementation;
- generated artifacts;
- compiled container format;
- compiled middleware format.

## Canonical discovery authority

`Coretsia\Foundation\Tag\TagRegistry` is the canonical runtime discovery registry for tagged services.

The canonical discovery API is:

```text
Coretsia\Foundation\Tag\TagRegistry::all(string $tag): list<Coretsia\Foundation\Tag\TaggedService>
```

Consumers MUST treat `TagRegistry->all($tag)` output as the complete canonical discovery list for that tag.

Consumers MUST NOT bypass `TagRegistry` by reading provider internals, container internals, generated diagnostics, module metadata, package manifests, config files, or static fixtures as an alternative runtime discovery source.

Consumers MUST NOT reconstruct a competing discovery list from service ids, class names, package metadata, filesystem scans, reflection, container service ids, or module descriptors.

## Tagged service model

A tagged service entry is represented by:

```text
Coretsia\Foundation\Tag\TaggedService
```

The semantic fields are:

```text
id: string
priority: int
meta: array<string, mixed>
```

The `id` is the PSR-11 service id.

The `priority` participates in canonical deterministic ordering.

The `meta` map is owner-defined extension data. Consumers MAY read metadata only when the tag owner has documented a stable metadata schema for that specific tag.

Consumers MUST NOT infer generic metadata semantics for all tags.

## Canonical ordering rule

The canonical discovery ordering rule is single-choice:

```text
priority DESC, id ASC
```

The rule is implemented by:

```text
Coretsia\Foundation\Discovery\DeterministicOrder
```

String comparison MUST be byte-order and locale-independent.

Implementations MUST use `strcmp` semantics for service id comparison.

Ordering MUST NOT depend on:

- `setlocale(...)`;
- `LC_ALL`;
- ICU collation;
- filesystem traversal order;
- provider class-name sorting by consumers;
- insertion order after canonical discovery output is requested;
- PHP array hash iteration side effects outside Foundation-owned normalization.

## DeterministicOrder service boundary

`Coretsia\Foundation\Discovery\DeterministicOrder` is a stateless static canonical ordering primitive.

It is not a runtime service, not a strategy extension point, and not a replaceable DI dependency.

Foundation service providers MUST NOT register `DeterministicOrder::class` as a container service.

The ordering behavior MUST be locked by direct unit/contract tests and by integration tests proving that `TagRegistry->all($tag)` returns the canonical order.

## Dedupe policy

The canonical dedupe policy is single-choice:

```text
first wins
```

For the same `(tag, serviceId)` pair, the first registration MUST be retained.

Later duplicate registrations for the same `(tag, serviceId)` pair MUST be ignored deterministically.

This behavior is implemented by:

```text
Coretsia\Foundation\Tag\TagRegistry
```

Dedupe applies per tag.

The same service id MAY appear under different tags, subject to each tag owner's semantics.

### Console command registration admission

Canonical Console composition MUST associate actual provider registration evidence with the corresponding ordered Kernel provider-plan entry before generic duplicate handling can conceal conflicting command ownership claims.

For declarative registrations, the evidence is obtained from the provider-local canonical definition operations.

For source-host registrations, `ContainerBuilder::registerProviders()` captures provider-local declarative operations, required-service declarations, and immediate registration operations. Immediate tag claims MUST be captured before insertion into `TagRegistry`, including claims that would otherwise be discarded by first-wins deduplication.

Direct mutable registry access MUST NOT bypass registration capture.

Kernel-owned provider-origin admission MUST reject cross-origin `cli.command` claims for the same service id and conflicting command service binding replacements before the command catalog can consume the deduplicated discovery output.

Provider origin MUST be derived from actual registration evidence and the canonical provider plan, not from tag metadata, service-id naming conventions, or reconstructed discovery lists.

These checks are composition admission rules, not a replacement for Foundation tag registration or discovery semantics.

For admitted registrations:

- duplicate `(tag, serviceId)` pairs retain Foundation first-wins semantics;
- actual tag priority remains unchanged;
- discovery order remains priority descending, followed by service id ascending under byte-order `strcmp`;
- unrelated tag registration and middleware ordering remain unaffected.

Foundation MUST NOT interpret CLI command metadata, calculate command availability, or introduce command-specific behavior into `TagRegistry`.

The canonical `cli.command` metadata, scope, priority, trusted origin, and catalog admission contracts are owned by `docs/ssot/tags.md`.

Kernel provider registration evidence and contribution admission are governed by `docs/ssot/runtime-container-definitions.md`.

## Consumer obligations

Consumers of `TagRegistry->all($tag)` MUST:

- treat the returned list as canonical;
- preserve the returned order;
- preserve Foundation-owned dedupe results;
- resolve services by PSR-11 service id only when execution needs an instance;
- keep tag-specific metadata interpretation within owner-documented semantics.

Consumers MUST NOT:

- re-sort the list;
- apply a different dedupe rule;
- re-dedupe by class name;
- re-dedupe by instance identity;
- re-dedupe by interface;
- re-dedupe by metadata values;
- append implicit package defaults after discovery;
- prepend implicit package defaults before discovery;
- use reflection to discover additional services for the same tag;
- treat diagnostics output as a runtime discovery source.

If a consumer needs a distinct discovery order, it MUST use an owner-approved tag or an explicitly documented owner-specific execution planning policy.

An execution planning policy MUST NOT replace, mutate, or reinterpret Foundation's canonical discovery ordering and first-registration-wins deduplication.

The HTTP composition roles defined by `docs/ssot/http-middleware-wiring.md` are execution-placement rules applied after canonical discovery, not alternative discovery algorithms.

## Provider registration rule

Imperative `ServiceProviderInterface` providers MAY register tagged services through `ContainerBuilder`.

Declarative `ContainerDefinitionProviderInterface` providers MAY append tag operations through `ContainerDefinitionBuilder`.

Middleware-producing runtime packages MUST contribute their middleware service definitions and tags through the canonical Foundation declarative DI operations.

Coretsia-reserved middleware tag identifiers MUST be consumed exclusively through `ReservedTags`.

`ContainerDefinitionBuilder`, `ReservedTags`, `TagRegistry`, and `DeterministicOrder` remain the canonical registration and discovery mechanisms for middleware contributions.

The effective canonical Container retains ownership of middleware service resolution, including explicit bindings, aliases, permitted autowiring, and shared/non-shared lifecycle semantics.

Middleware registration does not require or authorize consumption of HTTP-internal stack builders, factories, middleware execution services, or a concrete HTTP runtime.

No independent middleware registry, middleware-specific registration SPI, alternate tag discovery mechanism, or Foundation-owned PSR-15 execution engine is permitted.

Canonical declarative operation shapes, definition-set merge behavior, and the one-complete-set application rule are owned by:

```text
docs/ssot/runtime-container-definitions.md
```

Provider order remains caller-supplied and significant.

`ContainerBuilder` MUST preserve caller-supplied imperative provider order and MUST NOT globally re-sort providers by FQCN.

Declarative orchestration MUST invoke definition providers in caller-supplied order.

`ContainerDefinitionBuilder` MUST preserve the resulting operation call order and MUST NOT globally sort tag or service operations.

For admitted provider contributions, container definition collision policy and tag dedupe policy are separate:

- service, alias, and parameter definition collisions: later operation wins deterministically;
- tag registrations: first `(tag, serviceId)` occurrence wins deterministically.

Consumers MUST NOT attempt to recover provider ordering after reading `TagRegistry->all($tag)`.

## Container definition lifecycle rule

Foundation container definitions have explicit lifecycle semantics.

The same lifecycle semantics apply to imperative definitions and canonical declarative service-definition operations.

Canonical declarative lifecycle representation, operation shapes, alias application, and source-adapter behavior are owned by:

```text
docs/ssot/runtime-container-definitions.md
```

`ContainerBuilder::set(...)`, `ContainerBuilder::bind(...)`, and `ContainerBuilder::factory(...)` accept a `shared` flag.

The default lifecycle is:

```text
shared = true
```

A shared definition MUST be resolved at most once per container instance. After the first successful resolution, the resolved value is cached by service id and subsequent `Container::get($id)` calls MUST return the same resolved value.

A non-shared definition is represented by:

```text
shared = false
```

A non-shared definition MUST be resolved on every `Container::get($id)` call. The resolved value MUST NOT be stored in the container resolved-instance cache.

Unregistered concrete-class autowire is not a container definition.

When `Container::get($id)` resolves an unregistered existing concrete class through the concrete-class autowire fallback, the resulting object MUST NOT be stored in the container resolved-instance cache.

Repeated lookups of the same unregistered concrete class MAY return different object instances.

Unregistered concrete-class autowire MUST NOT grow the known service id list exposed by `Container::serviceIds()`.

Explicit class-string definitions remain definitions. If an explicit class-string definition is shared, it MUST be cached by the definition service id after first successful resolution.

`ContainerBuilder::instance(...)` always registers an already-created shared runtime instance. Instances are not non-shared definitions.

Definition lifecycle does not alter provider ordering or collision rules.

For the same service id:

- later definitions still override earlier definitions deterministically;
- later instances still override earlier definitions or instances deterministically;
- overriding a definition MUST replace the previous lifecycle flag for that service id;
- registering an instance MUST remove any previous definition lifecycle flag for that service id.

Tag registration lifecycle is independent from container definition lifecycle.

The `shared` flag applies only to container definitions. It MUST NOT alter `TagRegistry` dedupe behavior, tag priority ordering, or discovery-list semantics.

Canonical declarative aliases and compiled-container runtime aliases MUST be non-shared delegation wrappers so that aliases do not accidentally turn non-shared target services into shared services.

An alias wrapper MUST NOT maintain an independent resolved-value cache.

Therefore:

- an alias to a shared target returns the target's shared result;
- an alias to a non-shared target preserves repeated target resolution;
- an alias MUST NOT convert a non-shared target into a shared target.

Imperative custom factories that emulate aliases remain caller-owned definitions and are not canonical alias operations.

## Foundation container strict presence policy

Foundation container presence checks are deterministic and config-strict.

`Container::has($id)` MUST return `false` for invalid service ids.

`Container::has($id)` MUST return `true` for already registered definitions and already registered instances.

`Container::has($id)` MUST return `false` for unknown non-class ids.

`Container::has($id)` MUST return `false` for unbound interfaces and abstract classes.

For unregistered existing concrete class ids, `Container::has($id)` MUST evaluate the same strict concrete-class autowire policy as `Container::canAutowire($id)`.

`Container::has($id)` MUST NOT cache or instantiate unregistered concrete classes.

A successful `Container::has(SomeConcrete::class)` result means only that the strict concrete-class autowire policy allows resolution. It does not make `SomeConcrete::class` a known service id and does not create a retained resolved instance.

The strict concrete-class autowire policy requires the merged runtime config to contain:

```text
foundation.container.autowire_concrete
foundation.container.allow_reflection_for_concrete
```

with boolean values.

If `foundation.container` is missing or invalid, `Container::has(SomeConcrete::class)` MAY throw the Foundation container exception instead of returning `false`.

This is intentional Coretsia-specific strict behavior.

Foundation MUST NOT silently guess autowire defaults inside `Container::has()`.

Foundation MUST NOT introduce a second soft-resolution path that makes `has()` and `get()` disagree about whether malformed container config is acceptable.

Integration code that requires exception-free PSR-11 probing SHOULD catch `Psr\Container\ContainerExceptionInterface` around `has()` and apply integration-owned fallback behavior.

## HTTP middleware slot references

The canonical HTTP middleware slot taxonomy is owned by:

```text
docs/ssot/http-middleware-catalog.md
```

This document references the canonical slot tags only to define discovery consumption behavior.

The canonical HTTP middleware slot tags are:

```text
http.middleware.system_pre
http.middleware.system
http.middleware.system_post
http.middleware.app_pre
http.middleware.app
http.middleware.app_post
http.middleware.route_pre
http.middleware.route
http.middleware.route_post
```

HTTP middleware stack composition MUST consume each slot through:

```text
TagRegistry->all(<slotTag>)
```

HTTP middleware stack consumers MUST NOT re-sort or re-dedupe the canonical tagged discovery lists.

The HTTP-owned composition boundary applies its documented metadata admission, feature-toggle evaluation, manual append-list policy, effective within-slot deduplication, and cross-slot participation validation to the discovered contributions.

These operations MUST NOT modify the underlying `TagRegistry` discovery output or introduce another discovery algorithm.

The canonical outermost Problem Details role and final HttpApp action dispatch role follow the execution-placement policy owned by `docs/ssot/http-middleware-wiring.md`.

In particular:

- the selected canonical Problem Details contribution is placed outside all response decorators and ordinary request-phase middleware;
- the canonical `RouterMiddleware` contribution remains in ordinary effective app-slot order;
- the canonical `ActionDispatchMiddleware` contribution is placed after all ordinary effective tagged and manually appended route middleware;
- ordinary tagged contributions retain their canonical relative discovery order.

Canonical role placement MUST NOT change the Foundation ordering rule `priority DESC, id ASC` or the first-registration-wins tag deduplication rule.

The reusable public HTTP Pipeline consumes the admitted ordered middleware sequence. Foundation owns registration and discovery, not PSR-15 execution.

This document does not define which middleware classes belong in each slot.

Middleware class placement, optional owner participation, rate-limit placement, observability middleware placement, and baseline HTTP catalog entries are owned by:

```text
docs/ssot/http-middleware-catalog.md
```

## Priority bands guidance

Priority values are integers.

Higher priority executes earlier in discovery-list order for consumers that execute the list from first to last.

The canonical ordering rule remains:

```text
priority DESC, id ASC
```

Package owners SHOULD leave numeric gaps between baseline priorities so additional package-owned services can be inserted without changing existing priority values.

HTTP middleware priority bands and concrete placement guidance MUST be read from:

```text
docs/ssot/http-middleware-catalog.md
```

This document does not own HTTP middleware class priorities.

Discovery priority MUST NOT be interpreted as an override of HTTP-owned canonical execution-role placement.

The HTTP middleware wiring SSoT owns outermost error-boundary placement and final application action dispatch placement independently of ordinary numerical priority ordering.

For non-HTTP tags, the tag owner MAY define tag-specific priority bands in its authoritative SSoT.

If no tag-specific priority bands are defined, consumers MUST still use the canonical ordering rule.

## Reset discovery relationship

Reset discovery is Foundation-owned through the effective reset discovery tag configured by:

```text
foundation.reset.tag
```

The reserved default value is:

```text
kernel.reset
```

The canonical code-level identifier for this Coretsia-reserved DI tag is:

```text
Coretsia\Foundation\Tag\ReservedTags::KERNEL_RESET
```

Reset execution MUST obtain the reset list through:

```text
TagRegistry->all($effectiveResetTag)
```

In base mode, reset execution MUST use the exact order returned by `TagRegistry->all($effectiveResetTag)` and MUST NOT apply additional sorting.

Enhanced reset planning MUST follow the reset-specific planned ordering policy defined by `docs/ssot/reset-tags.md`.

When enhanced reset planning is disabled, reset execution MUST remain in exact base mode using the canonical discovery order.

Middleware participation and route-specific middleware selection MUST NOT alter canonical reset discovery or reset ordering.

This document does not define reset exception taxonomy or reset plan metadata.

## Diagnostics boundary

Diagnostics MAY report tag names, safe service ids, and priorities when safe.

Diagnostics MUST NOT become a runtime discovery source.

Diagnostics MUST NOT serialize tag metadata unless the caller has explicitly redacted and owner-approved it.

Diagnostics MUST NOT dump service instances, constructor arguments, reflection data, raw config payloads, environment values, tokens, credentials, cookies, authorization headers, private customer data, or absolute local paths.

Container diagnostics MUST sanitize service ids before exporting diagnostic snapshots.

Readable service ids MAY remain visible only when they are normal class-like ids or conservative safe aliases.

Suspicious, sensitive, unsafe, control-character-containing, URL-like, token-like, credential-like, password-like, secret-like, cookie-like, authorization-like, SQL-like, path-like, absolute-path-like, overlong, or otherwise non-readable service ids MUST NOT appear raw in diagnostics.

Unsafe service ids MAY be replaced with deterministic hash diagnostics using the canonical format:

```text
hash:sha256:<hash>;len:<len>
```

The `<hash>` value is the lowercase hexadecimal SHA-256 hash of the original service id bytes.

The `<len>` value is the byte length of the original service id.

Suspicious or sensitive service-id detection MUST take precedence over readable alias allowlisting.

For example, aliases such as the following MUST be hashed even if they match a conservative alias character pattern:

```text
token:abc
secret.value
password:raw
credential.token
```

Container diagnostics MAY include only:

```text
schema version
safe service id diagnostics
tag names
tag priorities
```

Container diagnostics MUST NOT introduce or alter:

- tag ownership;
- tag names;
- reserved tag prefixes;
- tag metadata schemas;
- discovery ordering;
- discovery dedupe behavior;
- reset discovery semantics;
- middleware discovery semantics.

Diagnostics output remains introspection-only and MUST NOT be consumed as the canonical runtime discovery source.

## Correct usage examples

### Discovering HTTP middleware for a slot

Documentation examples may show raw tag strings for readability.

Runtime package source MUST use the corresponding `ReservedTags::*` constant for Coretsia-reserved DI tags.

```php
$taggedMiddleware = $tagRegistry->all(ReservedTags::HTTP_MIDDLEWARE_APP_PRE);

$serviceIds = [];

foreach ($taggedMiddleware as $taggedService) {
    $serviceIds[] = $taggedService->id();
}
```

The consumer preserves the exact `TagRegistry->all(...)` order.

This example demonstrates discovery consumption only. It does not construct an executable middleware chain.

The HTTP-owned composition boundary applies its metadata admission, effective participation, and execution-role policies before resolving middleware through the canonical Container and executing the resulting sequence through the public HTTP Pipeline.

### Discovering resettable services in base mode

```php
foreach ($tagRegistry->all($effectiveResetTag) as $taggedService) {
    $service = $container->get($taggedService->id());

    if (!$service instanceof ResetInterface) {
        throw new RuntimeException('reset-not-resettable');
    }

    $service->reset();
}
```

The reset executor preserves the exact `TagRegistry->all(...)` order in base mode.

## Incorrect usage examples

### Re-sorting a discovery list

```php
$services = $tagRegistry->all('http.middleware.app_pre');

usort($services, static fn($left, $right): int => $left->id() <=> $right->id());
```

This is forbidden.

Consumers MUST NOT re-sort `TagRegistry->all($tag)` output.

### Applying a competing dedupe rule

```php
$services = [];

foreach ($tagRegistry->all('http.middleware.app_pre') as $taggedService) {
    $className = $container->get($taggedService->id())::class;
    $services[$className] = $taggedService;
}
```

This is forbidden.

Consumers MUST NOT apply class-name dedupe, instance dedupe, interface dedupe, or metadata-based dedupe.

### Reconstructing discovery through reflection

```php
foreach ($allKnownClasses as $className) {
    if (is_subclass_of($className, MiddlewareInterface::class)) {
        $middleware[] = $className;
    }
}
```

This is forbidden for tag-based runtime discovery.

Consumers MUST use `TagRegistry->all($tag)`.

## Test evidence

Foundation ordering behavior SHOULD be locked by tests covering:

```text
packages/core/foundation/tests/Unit/DeterministicOrderSortRuleTest.php
packages/core/foundation/tests/Contract/DeterministicOrderSortContractTest.php
packages/core/foundation/tests/Integration/ContainerFactoryDefinitionsCanBeNonSharedTest.php
packages/core/foundation/tests/Integration/TagRegistryReturnsDeterministicOrderTest.php
packages/core/foundation/tests/Integration/TagRegistryDedupeFirstWinsTest.php
```

Declarative parity with Foundation collision, tag-dedupe, and lifecycle semantics SHOULD be locked by tests covering:

```text
packages/core/foundation/tests/Integration/ContainerDefinitionApplierPreservesLaterBindingTest.php
packages/core/foundation/tests/Integration/ContainerDefinitionApplierPreservesTagFirstWinsTest.php
packages/core/foundation/tests/Integration/ContainerDefinitionApplierPreservesSharedLifecycleTest.php
```

Container diagnostics safety SHOULD be locked by tests covering:

```text
packages/core/foundation/tests/Contract/ContainerDiagnosticsDoesNotLeakSensitiveServiceIdsContractTest.php
```

These tests are expected to verify that container diagnostics keep normal FQCN service ids and safe aliases readable, hash unsafe or suspicious service ids deterministically, do not leak raw unsafe service ids in JSON diagnostics, and do not turn diagnostics output into a runtime discovery source.

Reset discovery behavior SHOULD be locked by tests covering:

```text
packages/core/foundation/tests/Integration/ResetOrchestratorInvokesResetExactlyOncePerServiceTest.php
packages/core/foundation/tests/Integration/ResetOrchestratorRejectsTaggedNonResettableServiceTest.php
packages/core/foundation/tests/Integration/ResetOrchestratorUsesConfiguredResetTagTest.php
```

HTTP middleware composition and execution tests are owned by `platform/http`.

Verification MUST demonstrate that canonical outermost error-boundary placement and final application action dispatch placement preserve Foundation's discovery ordering and deduplication semantics.

Owner-package middleware registration tests MUST verify the existing Foundation declarative service and tag contribution contracts without requiring an independent middleware registry or execution implementation.

## Runtime acceptance scenario

When a runtime consumer needs services registered under a DI tag:

1. the consumer requests the list from `TagRegistry->all($tag)`;
2. Foundation returns the list in canonical order:
   - `priority DESC`;
   - `id ASC` by byte-order `strcmp`;
3. duplicate `(tag, serviceId)` registrations have already been deduped by first-wins policy;
4. the consumer preserves the returned list exactly;
5. the consumer resolves services by PSR-11 id only when instances are needed;
6. the consumer does not re-sort, re-dedupe, or reconstruct the list from another source.

For HTTP middleware, canonical discovery remains the input to the separate HTTP-owned composition boundary.

That boundary applies the existing effective participation and execution-role policies without changing Foundation's canonical discovery lists.

The canonical Container resolves the admitted middleware services, and the HTTP-owned Pipeline executes the effective sequence.

Middleware-producing packages remain responsible for their own implementations and declarative contributions.

## Cross-references

- [SSoT Index](./INDEX.md)
- [Tag Registry](./tags.md) — canonical tag names, reserved prefixes, ownership, and registry rows.
- [Runtime Container Definitions SSoT](./runtime-container-definitions.md)
- [HTTP Middleware Catalog SSoT](./http-middleware-catalog.md)
- [HTTP Middleware Wiring SSoT](./http-middleware-wiring.md)
- [Reset Tags SSoT](./reset-tags.md)
- [Compile-time package dependencies](../architecture/DEPENDENCIES.md)
- [Config Roots Registry](./config-roots.md)
- [UoW and Reset Contracts SSoT](./uow-and-reset-contracts.md)
- [ADR-0030: Canonical Runtime Container Definitions](../adr/ADR-0030-canonical-runtime-container-definitions.md)
