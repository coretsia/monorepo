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

# HTTP application dispatch

Goal: connect explicitly registered application actions to compiled routes, compose global and route-specific middleware, and return application responses through the canonical HTTP runtime.

Scope: Consumer applications based on `coretsia/skeleton`. Configuration paths and commands in this guide are relative to the **Skeleton application root**, not the Coretsia monorepo root. PHP classes in the examples are application-owned and loaded through the root project's Composer autoload configuration. Application-owned container definition provider classes are declared for selected targets through the canonical `apps/providers.php` file.

This is an operational guide. Normative dispatch, argument, middleware, and response policies belong to `docs/ssot/http-app-dispatch.md`; route declaration and artifact behavior belongs to `docs/ssot/routing-artifact.md`. All examples are synthetic and are intended for an isolated development application.

---

## 1) Prerequisites and activation

Install the applicable runtime packages and select framework runtime modules for the intended targets. Composer installation alone does not enable application dispatch.

- The intended `web` or `api` target must belong to effective project membership and enable `platform.http-app` and `platform.routing` in its own effective `ModulePlan`. Declare its application-owned definition providers for that target through `apps/providers.php`.
- Kernel requires `platform.cli` for the mandatory Console source host independently of explicit configured Console membership. `RoutingConsoleServiceProvider` contributes route commands when an applicable Web or API target successfully resolves with `platform.routing`, subject to applicable Console owner exclusion. Console does not need to enable `platform.routing` for these commands.
- For HTTP application dispatch, HTTP runtime services, middleware, configuration, and application-owned providers belong to the selected Web or API composition. `HttpConsoleServiceProvider` contributes project-scoped maintenance commands through its installed-project declaration while `platform.http` is physically installed with valid module metadata. This contribution does not enable the HTTP runtime in Console or import HTTP runtime configuration.
- Application-owned actions, middleware, route providers, and their definition providers are not runtime modules. Their registration does not add `ModuleId` values, alter `ModulePlan`, or participate in runtime module dependency closure.
- HttpApp requires `core.foundation`, `platform.errors`, `platform.http`, `platform.problem-details`, and `platform.routing` through canonical module planning. All required transitive dependencies, including Kernel and Redaction where required by those modules, must be available. The canonical outer Problem Details boundary is mandatory for HttpApp.
- The HTTP target must already have its intended runtime driver, effective compatible PSR-7/17 factory bindings, and an application-owned HTTP entrypoint. HttpApp does not select a transport or supply a concrete factory implementation.

File: `config/app.php`

```php
<?php

declare(strict_types=1);

return [
    'activeTargets' => [
        'web',
    ],
    'moduleOverrides' => [
        'web' => [
            'include' => [
                'platform.errors',
                'platform.http',
                'platform.http-app',
                'platform.problem-details',
                'platform.routing',
            ],
        ],
    ],
];
```

Merge these entries into the existing bootstrap configuration. Retain unrelated active targets, presets, and overrides; do not exclude required modules or edit Kernel-owned preset resources. The example declares Web-only application membership; effective project membership also includes the mandatory Console source host. The canonical Micro preset selects the HTTP runtime modules by default for Web and API. The explicit inclusions show how to select them for a target whose effective preset does not supply them. For `api`, apply the equivalent selection to that target and use its own configuration and artifacts.

Application provider declarations remain separate from `config/app.php`. Declare application-owned definition providers exclusively through `apps/providers.php` for the intended target. Bootstrap Phase A configuration owns runtime module selection, not application provider registration.

After the Skeleton's Kernel-only Composer bootstrap is installed, reconcile catalog-managed runtime module dependencies across effective project membership, including the mandatory Console source host:

```bash
php coretsia plan
php coretsia review
php coretsia apply
```

`apply` is the effectful Composer operation. Run this workflow only when the effective selections of all targets in effective project membership contain catalog-known runtime modules. DependencySync manages the physical package requirements for runtime module dependency closure. Application-owned providers are loaded through the root project's Composer autoload configuration and declared in `apps/providers.php`; they are not runtime modules and do not participate in DependencySync installation planning.

The following sections define the application-owned services and the application definition provider that registers them. `Example\Catalog` is an example namespace, not a built-in Coretsia namespace.

---

## 2) Define invokable actions

An action is an explicitly registered application-owned service with an actual public non-static `__invoke()` method. Route handlers are logical identifiers, not class names, arbitrary method strings, or executable callables.

### 2.1 JSON-like return values and admitted arguments

File: `src/Catalog/CatalogLabel.php` (relative to the application root)

```php
<?php

declare(strict_types=1);

namespace Example\Catalog;

final readonly class CatalogLabel
{
    public function value(): string
    {
        return 'catalog-demo';
    }
}
```

File: `src/Catalog/ShowItemAction.php` (relative to the application root)

```php
<?php

declare(strict_types=1);

namespace Example\Catalog;

use Psr\Http\Message\ServerRequestInterface;

final readonly class ShowItemAction
{
    public const string ID = 'catalog.show.action';

    public function __invoke(
        ServerRequestInterface $request,
        string $item,
        CatalogLabel $label,
    ): array {
        return [
            'argument' => $label->value(),
            'item' => $item,
            'method' => $request->getMethod(),
            'started' => $request->getAttribute('example.catalog.started') === true,
        ];
    }
}
```

The resolver supplies the effective request to the exact `ServerRequestInterface` parameter when request injection is enabled. It supplies the matched `{item}` parameter by its exact name as an encoded string when route parameter injection is enabled. An unconstrained segment such as `blue%20chair` is not decoded to `blue chair`. The `CatalogLabel` parameter requires both an explicit binding under `CatalogLabel::class` and that exact concrete type in `http_app.arguments.allow_container_types`.

The example returns only synthetic public values. Do not use an action response to expose arbitrary request attributes, sensitive path parameters, or diagnostic state.

Argument resolution uses enabled request injection, then enabled matching route parameters, then admitted concrete container types, then declared PHP defaults. A selected but incompatible route parameter or unavailable selected service fails rather than falling through to another source. Nullable declarations alone do not imply null injection. Query parameters, body, cookies, headers, metadata, and arbitrary context values are not automatic argument sources. Union/intersection types, by-reference and variadic action parameters are not supported.

### 2.2 HTML strings

File: `src/Catalog/AboutAction.php` (relative to the application root)

```php
<?php

declare(strict_types=1);

namespace Example\Catalog;

final readonly class AboutAction
{
    public function __invoke(): string
    {
        return '<p>Example catalog</p>';
    }
}
```

A string is explicit application-owned HTML, not a template. Escape untrusted values in the action before producing HTML. This example uses a fixed literal.

### 2.3 Explicit PSR-7 responses

File: `src/Catalog/EmptyAction.php` (relative to the application root)

```php
<?php

declare(strict_types=1);

namespace Example\Catalog;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;

final readonly class EmptyAction
{
    public function __construct(private ResponseFactoryInterface $responses)
    {
    }

    public function __invoke(): ResponseInterface
    {
        return $this->responses->createResponse(204);
    }
}
```

The response factory is an explicit declarative constructor dependency. It is not an automatically injected action argument. Use the effective HTTP-owned PSR-17 binding, not a package-local factory implementation.

When the corresponding representation mapping is enabled, null, bool, int, and valid JSON-like arrays produce status `200` with `Content-Type: application/json` through Foundation's stable JSON encoder. Strings produce status `200` with `Content-Type: text/html; charset=utf-8`. Existing `ResponseInterface` values pass through the action response mapper unchanged; ordinary middleware and HTTP finalization still apply. The empty array encodes as `[]` with a final LF. Floats, resources, arbitrary objects, and invalid nested values are not supported. Disabled mappings fail closed rather than choosing another representation. There is no automatic content negotiation or DTO serialization.

---

## 3) Define application middleware

Ordinary middleware implements `Psr\Http\Server\MiddlewareInterface`. Registration, admission, and execution are separate concerns. A middleware can delegate once and optionally decorate the returned response, or return its own response without delegation.

### 3.1 Before route matching

File: `src/Catalog/BeforeMatchMiddleware.php` (relative to the application root)

```php
<?php

declare(strict_types=1);

namespace Example\Catalog;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class BeforeMatchMiddleware implements MiddlewareInterface
{
    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        return $handler->handle($request->withAttribute('example.catalog.started', true));
    }
}
```

This middleware sets an unrelated application-owned request attribute and delegates exactly once. It does not rewrite the method or URI, perform matching, or manufacture framework-owned routing state.

### 3.2 After route matching and in route-specific composition

File: `src/Catalog/RouteMarkerMiddleware.php` (relative to the application root)

```php
<?php

declare(strict_types=1);

namespace Example\Catalog;

use Coretsia\Platform\HttpApp\Routing\RouteDispatchState;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class RouteMarkerMiddleware implements MiddlewareInterface
{
    public function __construct(private string $step)
    {
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $match = RouteDispatchState::fromRequest($request)->match();
        $response = $handler->handle($request);

        if ($match === null) {
            return $response;
        }

        return $response->withAddedHeader('X-Example-Step', $this->step);
    }
}
```

Use this middleware only after the canonical matching contribution. `match()` returns the immutable `RouteMatch` for a matched application route or null for explicit reserved-path delegation. Middleware may inspect its handler, name, parameters, or safe metadata through the handoff. The example decorates only application-route responses with fixed synthetic markers, never with route parameters or raw request data. Reserved responses pass through unchanged.

The same class can be registered under distinct service ids for ordinary global middleware and route-specific middleware. The marker values come from explicit constructor arguments, not from request data or route metadata. They illustrate response unwind order and are not a production diagnostic header policy.

### 3.3 Synthetic authorization-style denial

File: `src/Catalog/DenyItemMiddleware.php` (relative to the application root)

```php
<?php

declare(strict_types=1);

namespace Example\Catalog;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class DenyItemMiddleware implements MiddlewareInterface
{
    public function __construct(private ResponseFactoryInterface $responses)
    {
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        return $this->responses->createResponse(403)
            ->withHeader('Cache-Control', 'no-store');
    }
}
```

This deliberately denies every request reaching the example middleware. It is a synthetic authorization-style policy, not a real authentication or authorization implementation. It does not trust a client-controlled flag, call the downstream handler, resolve the action, or invoke it. An ordinary response short-circuit does not become a routing exception or enter action observations. A real application must make its authorization decisions using its trusted admission controls.

---

## 4) Declare routes and their middleware policies

File: `src/Catalog/CatalogRouteProvider.php` (relative to the application root)

```php
<?php

declare(strict_types=1);

namespace Example\Catalog;

use Coretsia\Contracts\Routing\RouteDefinition;
use Coretsia\Contracts\Routing\RouteProviderInterface;

final class CatalogRouteProvider implements RouteProviderInterface
{
    public function id(): string
    {
        return 'example.catalog';
    }

    public function routes(): array
    {
        return [
            new RouteDefinition(
                name: 'example.catalog.show',
                methods: ['GET', 'POST'],
                pathTemplate: '/example/catalog/{item}',
                handler: ShowItemAction::ID,
                metadata: [
                    'http_app_middleware' => ['catalog.route.z', 'catalog.route.a'],
                ],
            ),
            new RouteDefinition(
                name: 'example.catalog.protected',
                methods: ['GET'],
                pathTemplate: '/example/protected/{item}',
                handler: ShowItemAction::ID,
                metadata: [
                    'http_app_middleware' => ['catalog.route.deny', 'catalog.route.a'],
                ],
            ),
            new RouteDefinition(
                name: 'example.catalog.about',
                methods: ['GET'],
                pathTemplate: '/example/about',
                handler: 'catalog.about.action',
            ),
            new RouteDefinition(
                name: 'example.catalog.empty',
                methods: ['GET'],
                pathTemplate: '/example/empty',
                handler: 'catalog.empty.action',
            ),
        ];
    }
}
```

The `id()` value `example.catalog` is a stable route-provider identity; it is not a runtime `ModuleId` declaration or module-selection instruction.

The first two routes share one logical action service id, `catalog.show.action`, through `ShowItemAction::ID`, but select different middleware lists. Their `RouteMatch::handler()` values match the exact service id explicitly registered and tagged with `ReservedTags::HTTP_APP_ACTION` in section 5. The route metadata controls middleware selection, not action resolution. In the first route, `catalog.route.z` executes before `catalog.route.a`, even though its service id sorts later. In the protected route, `catalog.route.deny` returns `403` before the next selected middleware or action can execute.

The absent member on the About and Empty routes means no route-specific middleware. An explicit empty list is also valid. An explicitly present null, non-list, malformed or duplicate id, unadmitted id, or forbidden framework role fails closed; it does not mean an empty selection. Route metadata contains static identifiers, not middleware objects, executable values, or request data. Existing `RouteGroup` inheritance and duplicate metadata-key rejection apply. Routing preserves the list order in `routes@1` but does not resolve services or execute middleware.

---

## 5) Register application services through canonical application providers

Register the actions, allowlisted concrete argument service, route provider, and middleware through an application-owned `ContainerDefinitionProviderInterface` declared in the selected target's `apps/providers.php` list. A class is not registered merely because it is autoloadable or implements a particular interface.

File: `src/Catalog/CatalogDefinitions.php` (relative to the application root)

```php
<?php

declare(strict_types=1);

namespace Example\Catalog;

use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Tag\ReservedTags;
use Psr\Http\Message\ResponseFactoryInterface;

final class CatalogDefinitions implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $responses = ContainerValueReference::service(ResponseFactoryInterface::class);

        $definitions
            ->classService(CatalogRouteProvider::class, CatalogRouteProvider::class)
            ->tag(ReservedTags::ROUTING_ROUTE_PROVIDER, CatalogRouteProvider::class, 0, [])
            ->classService(CatalogLabel::class, CatalogLabel::class)
            ->classService(ShowItemAction::ID, ShowItemAction::class)
            ->tag(ReservedTags::HTTP_APP_ACTION, ShowItemAction::ID, 0, [])
            ->classService('catalog.about.action', AboutAction::class)
            ->tag(ReservedTags::HTTP_APP_ACTION, 'catalog.about.action', 0, [])
            ->classService('catalog.empty.action', EmptyAction::class, [$responses])
            ->tag(ReservedTags::HTTP_APP_ACTION, 'catalog.empty.action', 0, [])
            ->classService('catalog.global.before', BeforeMatchMiddleware::class)
            ->tag(ReservedTags::HTTP_MIDDLEWARE_APP, 'catalog.global.before', 200, [])
            ->classService('catalog.global.after', RouteMarkerMiddleware::class, ['app-after'])
            ->tag(ReservedTags::HTTP_MIDDLEWARE_APP, 'catalog.global.after', 0, [])
            ->classService('catalog.global.route-pre', RouteMarkerMiddleware::class, ['route-pre'])
            ->tag(ReservedTags::HTTP_MIDDLEWARE_ROUTE_PRE, 'catalog.global.route-pre', 0, [])
            ->classService('catalog.global.route', RouteMarkerMiddleware::class, ['route'])
            ->tag(ReservedTags::HTTP_MIDDLEWARE_ROUTE, 'catalog.global.route', -2000, [])
            ->classService('catalog.route.z', RouteMarkerMiddleware::class, ['selected-z'])
            ->classService('catalog.route.a', RouteMarkerMiddleware::class, ['selected-a'])
            ->classService('catalog.route.deny', DenyItemMiddleware::class, [$responses]);
    }
}
```

`ContainerValueReference::service()` declares actual constructor service dependencies in the definition. Kernel's canonical `ContainerGraphCompletenessValidator` checks these references against the complete declarative service graph. The `ResponseFactoryInterface` dependency of `EmptyAction` is therefore an explicit service reference; it is not resolved by action argument injection.

The ordinary global `app` contributions use priorities `200` and `0` to execute before and after `RouterMiddleware`, whose canonical priority is `100`. The `route_pre` contribution follows the app slot. The ordinary `route` contribution uses priority `-2000` to illustrate that `ActionDispatchMiddleware`, despite priority `-1000`, is placed after all ordinary effective route middleware, including lower-priority tagged and manually appended entries. The route-specific services are registered without global middleware tags; selection belongs to route metadata.

All contributions use existing Foundation definitions and `ReservedTags`. Do not register the canonical router, dispatcher, outer error boundary, or global Pipeline again. The application provider is a composition root for application-owned definitions; it does not create another provider registry or runtime module.

### 5.1 Declare the application provider for the selected target

The root project's Composer configuration owns application autoloading and direct third-party dependencies used by application code. For this example, the root `composer.json` contains the following relevant entries:

```json
{
    "require": {
        "psr/http-factory": "^1.0",
        "psr/http-message": "^2.0",
        "psr/http-server-handler": "^1.0",
        "psr/http-server-middleware": "^1.0"
    },
    "autoload": {
        "psr-4": {
            "Example\\": "src/"
        }
    }
}
```

Merge these entries into the root project's existing Composer configuration and retain its other requirements and autoload mappings. Coretsia runtime package installation remains governed by the selected target's runtime module dependency closure.

File: `apps/providers.php` (relative to the application root)

```php
<?php

declare(strict_types=1);

use Coretsia\Kernel\Boot\AppTarget;
use Example\Catalog\CatalogDefinitions;

return [
    AppTarget::Web->value => [
        CatalogDefinitions::class,
    ],
];
```

The `apps/providers.php` file declares ordered application definition providers for canonical AppTargets. For the selected Web or API target, Kernel admits and executes only that target's list, after its enabled runtime module providers. Add the `AppTarget::Api->value` entry when the same application composition is required for API. An omitted target contributes no application providers and does not disable that target.

Application provider registration is separate from runtime module selection. It does not add a `ModuleId`, alter the target's `ModulePlan`, declare module prerequisites, or participate in installation planning. Actual service dependencies remain explicit in the existing container definition graph.

The shipped Skeleton uses this same boundary: `apps/providers.php` declares `HomeServiceProvider` for Web and API. `HomeServiceProvider` registers `HomeAction::ID` as an explicitly tagged `http_app.action` service and registers `HomeRouteProvider` through `routing.route_provider`; `HomeRouteProvider` uses `HomeAction::ID` as its route handler. This is the canonical minimal consumer example.

---

## 6) Configure argument and middleware admission

File: `apps/web/config/http_app.php`

```php
<?php

declare(strict_types=1);

use Example\Catalog\CatalogLabel;

return [
    'route_middleware' => [
        'catalog.route.a',
        'catalog.route.deny',
        'catalog.route.z',
    ],
    'arguments' => [
        'allow_request' => true,
        'allow_route_params' => true,
        'allow_container_types' => [CatalogLabel::class],
    ],
    'response' => [
        'json' => [
            'enabled' => true,
        ],
        'html' => [
            'enabled' => true,
        ],
    ],
];
```

The file returns the `http_app` subtree only. Other keys retain their effective values from the canonical config merge, including tracing, metrics, and logging flags. Preserve unrelated valid settings when applying this example; ensure the final merged lists contain unique admitted entries. Use `apps/api/config/http_app.php` for equivalent API-target configuration.

Action service registration and admission belong exclusively to canonical declarative container definitions and the `http_app.action` tag. Application-owned definition providers register the action services and contribute `ReservedTags::HTTP_APP_ACTION` entries for their exact logical service ids. Action registration and admission are not part of the `http_app` configuration subtree.

### 6.1 Explicit action and argument admission

For both item routes, `RouteMatch::handler()` is exactly `ShowItemAction::ID`, whose value is `catalog.show.action`. `CatalogDefinitions` registers the invokable service under that exact id and adds the canonical `ReservedTags::HTTP_APP_ACTION` contribution with `priority = 0` and `meta = []`. The route handler and tagged service id are compared byte-for-byte; there is no separate action mapping or class-name fallback.

An application MAY define an action-owned constant such as `ShowItemAction::ID` and reuse it in `RouteDefinition::handler()`, `ContainerDefinitionBuilder::classService()`, and `ContainerDefinitionBuilder::tag()`. This is an optional application convention, not a framework discovery mechanism. A `Class::method`-shaped identifier remains opaque data and never authorizes PHP method invocation.

`HandlerResolver` owns semantic action admission. It validates the effective canonical action tag contributions, requires exact membership of the requested handler id, verifies explicit service registration, and resolves only the selected action service. The resolved instance must satisfy the existing invokable-object contract.

`CatalogLabel::class` is registered under its exact class name and admitted in `http_app.arguments.allow_container_types`. The effective configuration snapshot is supplied by the existing read-only `ConfigRepositoryInterface`. `HttpAppServiceProvider` declares the configured argument types as required services through the existing `ContainerDefinitionBuilder::requireService()` contract. `ArgumentResolver` then applies the existing request, route-parameter, concrete-type, and PHP-default resolution order.

### 6.2 Explicit middleware admission

`http_app.route_middleware` admits service ids; it does not establish execution order. Every selected id in `http_app_middleware` must occur in the effective admission list. Both lists require unique non-empty canonical ids. The selected list for the first route is deliberately in a different order from the configuration list. Each resolved service must implement `MiddlewareInterface`. Canonical matching, dispatch, and outer Problem Details middleware roles cannot be selected, including through aliases resolving to those classes.

### 6.3 Graph completeness and runtime admission

The definition provider registers services and tag contributions without constructing the services. Canonical `ContainerGraphCompletenessValidator` checks every effective tag target, including each `http_app.action` target, through the existing generic container graph contract. A missing action tag target fails as an invalid graph reference; action tags do not require redundant `requireService()` declarations.

`HttpAppServiceProvider` separately declares configured `http_app.arguments.allow_container_types` entries and `http_app.route_middleware` service ids through `ContainerDefinitionBuilder::requireService()`. Those explicit required-service declarations retain their existing required-service validation contract, including middleware that is not selected by a current route. Do not depend on implicit concrete-class autowiring or create another graph validator.

Runtime action resolution remains lazy and Container-owned. `HandlerResolver` resolves only the selected tagged action service. The dispatcher resolves only selected route middleware, checks the complete chain before execution, and fails closed if any selected service is unavailable or invalid. No required middleware is silently skipped. A missing action admission, failing registered service construction, or unsupported runtime instance is a dispatch failure, not a routing miss. Shared and non-shared service lifecycle remains Foundation-owned; independent canonical reset discovery is not filtered by route selection.

---

## 7) Prepare and start the selected target

Follow the complete consumer installation, target preparation, and HTTP startup workflow in the Coretsia Skeleton README (`packages/applications/skeleton/README.md` in the monorepo). This guide does not duplicate that end-to-end workflow.

For Routing-specific source validation, route artifact publication, and runtime readiness, follow [Routing](./routing.md). The Kernel generation and Routing owner artifact must be prepared for the same target, authoritative environment, effective configuration, and selected runtime modules before the intended HTTP runtime starts.

HTTP entrypoint readiness consumes the boot-selected immutable Routing table and rejects missing or invalid required artifacts. The selected target must also provide the explicitly registered application services and tagged action services described in this guide.

---

## 8) Exercise the dispatch boundary

Assume the configured Web runtime is already listening on a private development endpoint. Send requests using the actual listener and a host, scheme, and environment permitted by the existing HTTP policies. The expected results below assume no earlier middleware short-circuits and the request reaches the indicated application or terminal boundary.

### 8.1 Observe the matched application route

For `GET /example/catalog/blue%20chair`, the relevant request entry order of the example contributions is:

```text
canonical outer Problem Details boundary
  -> existing global HTTP middleware
  -> catalog.global.before
  -> RouterMiddleware
  -> catalog.global.after
  -> catalog.global.route-pre
  -> catalog.global.route
  -> ActionDispatchMiddleware
       -> catalog.route.z
       -> catalog.route.a
       -> action terminal (catalog.show.action)
```

Other effective middleware remains in its canonical position; this is not a replacement for the complete HTTP topology. Matching does not invoke the action. `ActionDispatchMiddleware` validates the original routing handoff, resolves the selected sequence, and runs it using an invocation-local guarded HTTP Pipeline. The terminal verifies the captured state and invokes the admitted action using the effective request from the last delegating middleware. No second match or independent invocation engine is involved.

The response is status `200` with `Content-Type: application/json` and the stable JSON body (with a final LF):

```json
{"argument":"catalog-demo","item":"blue%20chair","method":"GET","started":true}
```

The example `X-Example-Step` header values are appended on response unwind, in this order:

```text
selected-a
selected-z
route
route-pre
app-after
```

The header illustrates execution order independently of the configuration admission-list order. The framework's normal response finalization still applies.

### 8.2 Compare route-specific policies and return values

- `GET /example/protected/blue%20chair` selects `catalog.route.deny` before `catalog.route.a`. The denial returns `403` with `Cache-Control: no-store` and no action invocation. The complete selected chain is admitted before execution, but `catalog.route.a` is not executed. Ordinary outer middleware may decorate the denial response.
- `GET /example/about` has no route-specific selection and produces status `200`, `Content-Type: text/html; charset=utf-8`, and the exact body `<p>Example catalog</p>`.
- `GET /example/empty` has no route-specific selection and returns the action's PSR-7 status `204` response, subject to ordinary middleware and HTTP finalization.

Action tracing, metrics, and completion logging begin only after successful action terminal admission. A match, a route middleware admission failure, or an ordinary middleware denial before terminal entry does not produce action observations. Those observations describe the action resolution, invocation, and response mapping boundary, not the finalized HTTP outcome.

### 8.3 Application misses and system endpoints

- `GET /example/missing` is an ordinary application miss and produces canonical `404` Problem Details when no route admits the path.
- `PUT /example/catalog/blue%20chair` has a valid unmatched method and a path admitted by GET and POST. It produces canonical `405` Problem Details with `Allow: GET, POST`. The allowed methods are unique and byte-order-sorted; Problem Details owns header construction from validated descriptor metadata. The public JSON does not include `allowed_methods`. GET does not imply HEAD and OPTIONS is not generated automatically.
- `GET /_alive` remains an HTTP-owned liveness endpoint. When the request reaches the terminal, its response is `200`, `Content-Type: text/plain; charset=utf-8`, with exact body `ALIVE`. Reserved paths are delegated through the existing downstream middleware to HTTP-owned terminal behavior, not handled by an application action. Endpoint availability and earlier middleware policies remain authoritative.

The canonical outer Problem Details boundary handles thrown application failures through the existing Errors boundary. Do not catch routing exceptions to render a separate error response or turn dispatch/continuation failures into 404/405. Ordinary middleware short-circuit responses, such as the synthetic 403, are not automatically converted into Problem Details.

---

## 9) Security and middleware lifecycle

### 9.1 Preserve the routing handoff and routing inputs

- Read `RouteMatch` after matching through `RouteDispatchState::fromRequest($request)->match()`. The framework-owned `RouteDispatchState::ATTRIBUTE` MUST NOT be overwritten, removed, or replaced, even with an equivalent state instance. Do not manufacture it in application middleware or store it globally or in ContextStore.
- Every guarded continuation after matching MUST preserve the exact effective HTTP method, encoded URI path, and URI host captured at the canonical application routing boundary, as well as the original handoff identity. The effective method includes any accepted pre-match method override and MUST NOT be replaced by the original transport method. Unrelated request attributes and legitimate parsed-body adaptations can be changed without changing routing identity.
- A middleware MUST NOT delegate changed routing inputs to a downstream middleware, even if that middleware intends to restore them before action dispatch. The guarded Pipeline rejects the first invalid delegation before entering the next middleware or terminal. Final dispatch validation is additional protection, not a replacement for the continuation checks.
- Method or URI rewriting must occur before `RouterMiddleware`. Admission controls that consume effective routing inputs must execute after the applicable rewriting. Admission controls that consume original transport inputs must execute before rewriting, and their decisions must remain valid through subsequent request adaptations.
- Canonical HTTP method override belongs to `platform/http` and preserves preceding admission decisions according to `docs/ssot/http-middleware-wiring.md`. Pre-match rewriting does not authorize bypassing maintenance, trusted-host, HTTPS, CORS, request-body admission, security, request-context, or application authorization policies. If no placement preserves those decisions and canonical context semantics, do not perform the rewrite. HttpApp supplies neither an independent method override mechanism nor automatic rematching.

### 9.2 Preserve authorization and short-circuit ordering

Application middleware is trusted code. A protected response cache MUST NOT return a cached response before applicable authorization has admitted the request. Route-specific authorization cannot protect a response returned earlier by global middleware. Arrange protected cache lookup after all applicable admission decisions, or do not serve protected cached responses in that scope. A route-specific allowlist is not an authorization policy and guarded dispatch is not a security sandbox.

### 9.3 Use continuations only within their invocation

When delegating, call the supplied handler exactly once while `process()` is active. Do not retry it after a returned response, failed validation, or downstream `Throwable`. A short-circuit must return without downstream execution. Middleware MUST NOT retain downstream continuation handlers beyond `process()` execution. They expire when the invocation returns or throws and cannot be reused later.

Keep requests, matches, resolved invocation-local chains, and action results out of reusable mutable state. Follow the existing shared service and reset contracts for stateful middleware. The dispatcher does not orchestrate another UnitOfWork or reset pass. Continuation enforcement provides at-most-once action terminal entry within the canonical invocation, not transaction rollback or cross-request idempotency.

---

## 10) Common failures and fixes

### 10.1 Dispatch is not active or HTTP startup fails

Verify the effective target plan, installed dependencies, selected driver, factory bindings, mandatory Problem Details participation, and both the Kernel generation and route artifact. Package installation alone does not enable HttpApp. Do not register substitute canonical middleware roles or bypass readiness.

### 10.2 Configured service binding is missing

Verify that the application definition provider is Composer-autoloadable and listed in `apps/providers.php` for the selected target. Check that each `RouteDefinition::handler()` value equals an explicitly registered service id carrying `ReservedTags::HTTP_APP_ACTION`, and verify the constructor service references in the declarative definitions. Check the concrete argument type allowlist and route middleware admission list against explicit service definitions. Correct the application provider or target configuration and prepare the target again; do not rely on implicit autowiring.

### 10.3 Route matches but action dispatch fails

Check the exact handler id, public invokable signature, configured argument sources, encoded route parameters, concrete type admission, and return-value policy. Check the complete selected middleware list, service registration, and resolved types. Invalid explicit selections are not treated as absent. Canonical internal failures must not be reclassified as application misses.

### 10.4 Continuation or routing identity violation

Check whether middleware retained or reused a handler, replaced the routing handoff, or delegated a modified method, encoded path, or host. Fix the owning middleware and ordering, not the canonical guard. Do not attempt rematching or later restoration to recover the invocation.

---

## 11) Related documentation

- [Routing](./routing.md) — declaration, source validation, artifact publication, and runtime readiness.
- `docs/ssot/http-app-dispatch.md` — canonical dispatch, explicit tagged action service admission, argument resolution, response mapping, guarded continuation, and lifecycle policy.
- `docs/ssot/routing-and-http-app-contracts.md` — format-neutral descriptors and ports.
- `docs/ssot/routing-artifact.md` — compiled route table and metadata semantics.
- `docs/ssot/http-middleware-wiring.md` — canonical middleware placement.
- `docs/ssot/http-middleware-catalog.md` — ordering.
- `docs/ssot/http-system-endpoints.md` — reserved ownership.
- `docs/ssot/reserved-path-matching.md` — terminal behavior.
- `docs/ssot/runtime-container-definitions.md` — canonical declarative service wiring, selected-target application provider composition, and container graph completeness.
- `docs/ssot/di-tags-and-middleware-ordering.md` — canonical tagged contributions and middleware ordering.
- `docs/ssot/config-roots.md` — configuration-root ownership and separation of application provider declarations from runtime module selection.
- `docs/ssot/config-and-env.md` — effective configuration ownership and consumption.
- `docs/ssot/modules-and-manifests.md` — module selection.
- `docs/ssot/application-dependency-sync.md` — physical package reconciliation.
- `docs/ssot/error-descriptor.md` — canonical routing failures.
- `docs/ssot/problem-details.md` — HTTP Allow-header adaptation.
- `docs/ssot/observability.md` — bounded action observations.
- `docs/ssot/logging-policy.md` — bounded action observations.
- `docs/ssot/uow-and-reset-contracts.md` — canonical runtime lifecycle.
- `docs/adr/ADR-0043-platform-http-app-router-middleware-action-invoker.md` — application dispatch architectural decisions.
