<!--
  Coretsia Skeleton

  Project: Coretsia Skeleton
  Authors: Vladyslav Mudrichenko and contributors
  Copyright (c) 2026 Vladyslav Mudrichenko

  SPDX-FileCopyrightText: 2026 Vladyslav Mudrichenko
  SPDX-License-Identifier: Apache-2.0

  For contributors list, see git history.
  See LICENSE and NOTICE in the project root for full license information.
-->

# Coretsia Application

Coretsia Skeleton is an independent Composer project distribution that provides a working consumer application with application-owned composition, configured Web and API entrypoints, and a shared classic PHP SAPI runtime.

The application root owns its Composer dependencies, bootstrap configuration, application providers, target-local configuration, executable entrypoints, and mutable runtime state.

## Requirements

- PHP `^8.4`.
- Composer.
- `coretsia/framework` at the release-line constraint declared in the shipped `composer.json`.
- `nyholm/psr7: ^1.8` (default PSR-7/17 implementation).

The classic PHP SAPI transport requires `enable_post_data_reading=0`. See [Web server and deployment](#web-server-and-deployment) for the transport requirements.

## Quick start

Create a new application and enter its root:

```bash
composer create-project coretsia/skeleton my-site
cd my-site
```

The initial Composer installation provides the Kernel-only Coretsia bootstrap dependency baseline through `coretsia/framework`, together with the Skeleton's application-owned Composer requirements, including `nyholm/psr7`.

It does not install the complete runtime module closure selected by application configuration.

The shipped application selects the Micro preset with `api`, `console`, and `web` in `activeTargets`. To use a different application composition, configure the intended membership, presets, and target-local module overrides in `config/app.php` before dependency synchronization. See [Bootstrap configuration](#bootstrap-configuration).

Install the configured runtime packages:

```bash
php coretsia plan
php coretsia review
php coretsia apply
```

These explicit DependencySync operations reconcile the configuration-owned runtime package requirements for effective project membership, including the mandatory Console source host. They are separate from the initial Composer installation.

Successful configured apply installs the CLI dependency closure independently of explicit Console membership. Normal CLI availability requires successful Console source-host composition and does not require generated runtime artifacts.

Each application target retains its independent runtime module plan.

### Web and API applications

Prepare, start, and optionally verify the selected target:

| Target | Prepare                                 | Start                            | Optional smoke check                  |
|--------|-----------------------------------------|----------------------------------|---------------------------------------|
| Web    | `php coretsia workflow:run prepare-web` | `composer serve -- --target=web` | `composer smoke:http -- --target=web` |
| API    | `php coretsia workflow:run prepare-api` | `composer serve -- --target=api` | `composer smoke:http -- --target=api` |

Both targets use `http://127.0.0.1:8080/`. Run one server at a time; the smoke check can be executed from another terminal while the server is running.

The Web home route displays **Hello Coretsia**.

The API `GET /` returns HTTP 200 with:

```json
{
    "message": "Hello Coretsia"
}
```

## Project structure

The shipped application has the following structure:

```text
./
├── apps/
│   ├── api/
│   │   ├── config/
│   │   │   └── http.php
│   │   └── public/
│   │       ├── .htaccess
│   │       └── index.php
│   ├── console/
│   │   └── config/
│   │       └── cli.php
│   ├── web/
│   │   ├── config/
│   │   │   └── http.php
│   │   └── public/
│   │       ├── .htaccess
│   │       └── index.php
│   └── providers.php
├── bin/
│   ├── dependency-sync.php
│   ├── serve.php
│   └── smoke-http.php
├── bootstrap/
│   ├── HttpFrontController.php
│   ├── SapiTransport.php
│   ├── SapiTransportException.php
│   └── StartupFailureResponder.php
├── config/
│   └── app.php
├── src/
│   └── Home/
│       ├── Http/
│       │   └── Action/
│       │       └── HomeAction.php
│       ├── Provider/
│       │   └── HomeServiceProvider.php
│       └── Routing/
│           └── HomeRouteProvider.php
├── var/
│   ├── cache/
│   ├── cache-data/
│   ├── etl/
│   ├── locks/
│   ├── logs/
│   ├── maintenance/
│   ├── quarantine/
│   ├── sessions/
│   └── tmp/
├── .env.example
├── composer.json
├── composer.lock
├── coretsia
└── README.md
```

`src/` contains Composer-autoloaded application code; `apps/` contains target-local configuration, public entrypoints, and provider declarations; `bootstrap/` contains shared non-public HTTP startup; `bin/` contains consumer operational scripts; `var/` contains mutable runtime state.

## Application composition

### Application provider declarations

Application-owned container definition providers are declared in:

```text
apps/providers.php
```

The file returns an associative array keyed by canonical application target values:

```php
use App\Home\Provider\HomeServiceProvider;
use Coretsia\Kernel\Boot\AppTarget;

return [
    AppTarget::Web->value => [
        HomeServiceProvider::class,
    ],
    AppTarget::Api->value => [
        HomeServiceProvider::class,
    ],
];
```

The supported application target keys are:

- `web`
- `api`
- `console`
- `worker`

A target declaration is optional. An omitted target or an empty provider list contributes no application providers; it does not disable the application target.

The same provider class can be declared independently for multiple targets.

Kernel consumes providers belonging to the selected target after its enabled runtime module providers and, exclusively for Console composition, admitted package-owned Console contribution providers.

Application providers execute in their exact declaration-list order. Canonical provider admission, duplicate rejection, later-binding-wins, and tag ordering and deduplication policies remain authoritative.

Application providers implement the existing `ContainerDefinitionProviderInterface`. They contribute definitions through the canonical `ContainerDefinitionBuilder` and `ContainerDefinitionContext`.

A provider may delegate related definition contributions to ordinary application-owned PHP classes using these existing APIs. Such delegation does not introduce a separate provider registry or execution lifecycle.

### Application providers and runtime modules

Application providers and runtime modules have different responsibilities.

Application providers contribute application-owned service definitions, aliases, parameters, tags, and required service references.

Runtime modules are selected through Bootstrap Phase A preset and `moduleOverrides` configuration. Their dependencies are resolved through canonical module metadata.

Application provider declarations:

- Do not install or enable runtime modules.
- Do not declare module dependencies.
- Do not participate in Composer dependency synchronization.
- Do not belong in Composer metadata or configuration roots.
- Are not runtime modules.

Composer PSR-4 autoloading makes application classes available to PHP. It does not independently admit application providers into the Kernel container provider plan.

### Application-owned Console commands

Application-owned business commands belong to the consumer application and may be contributed through its Console definition providers.

After implementing an application-owned Console provider, add it to the Console declaration in `apps/providers.php`, preserving other target declarations:

```php
AppTarget::Console->value => [
    \App\Console\Provider\ConsoleServiceProvider::class,
],
```

`ConsoleServiceProvider` is an application-owned example class, not a bundled Skeleton provider. The Skeleton ships no placeholder business commands.

The provider implements `ContainerDefinitionProviderInterface`, registers each actual command service under its exact class FQCN, and contributes the canonical `cli.command` tag with priority `0` and the seven metadata keys `name`, `summary`, `group`, `hidden`, `arguments`, `options`, and `scope`, derived from the corresponding command-class constants.

For a Console-local business command, the class declares:

```php
public const array SCOPE = [
    'kind' => 'console',
    'targets' => [['app' => 'console']],
    'selector' => null,
];
```

Application commands may instead declare project-wide or target-specific operations through the same canonical scope contract.

The Console provider declaration is admitted independently of explicit Console membership in `activeTargets`. It does not select additional runtime modules or install Composer packages.

Inspect the available commands through `php coretsia list` or the applicable target-filtered catalog.

The normative command metadata and scope contract is defined in [Tags SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/tags.md).

### Shipped home composition

The shipped Web and API home composition consists of:

```text
src/Home/Http/Action/HomeAction.php
src/Home/Provider/HomeServiceProvider.php
src/Home/Routing/HomeRouteProvider.php
```

It registers:

- `HomeAction` under its stable logical service identifier.
- The canonical `http_app.action` tag for explicit HttpApp admission.
- `HomeRouteProvider` under the canonical Routing route-provider tag.

The application-owned route provider declares `GET /` and uses the same logical service identifier as the registered action.

The action is an invokable application service. Its construction and lifecycle belong to the canonical Foundation container.

Modify `HomeAction` or `HomeRouteProvider` through `HomeServiceProvider` to change the home response or route. The Web action returns HTML; the API action returns structured data through the existing HttpApp response mapping.

Ordinary application services, actions, repositories, middleware, and route providers do not individually require Kernel provider-plan registration.

Actual service dependencies are declared through the existing declarative service-reference and required-service contracts. Kernel graph completeness validation remains authoritative for missing dependencies.

## Runtime modules and dependency synchronization

Dependency synchronization is a project-owned consumer operation. It is never triggered implicitly by `composer create-project`, preset selection, ordinary CLI execution, or runtime boot.

All `DependencySync` operations execute from the Skeleton application root and use the installed Kernel bootstrap.

`DependencySync` resolves one project-wide bootstrap snapshot, derives effective project membership and each selected target's effective preset and module policy, and reconciles the resulting project-wide package union.

Configured application membership is defined by the resolved `activeTargets` bootstrap input. `BootstrapSourceSnapshot::effectiveActiveTargets()` supplies the canonical Web fallback when that input is absent.

`BootstrapSourceSnapshot::effectiveProjectTargets()` derives effective project membership by including the mandatory Console source host independently of explicit configured Console membership.

Configured installation resolves each member's independent target-local runtime module closure. It does not activate multiple runtime applications or infer application membership from directories, preset-map keys, module overrides, or installed packages.

The three operations are:

- `plan`: resolve the effective configured installation plan without Composer effects;
- `review`: perform read-only managed-root reconciliation without intentional Composer changes;
- `apply`: reconcile the configuration-owned project-wide package union under the existing authorization, lock, verification, and recovery policies.

The project-root launcher delegates these operations to the canonical `bin/dependency-sync.php` adapter before normal `platform.cli` host boot. They preserve the existing machine JSON success/error envelopes, `schemaVersion=1`, stable error codes, bounded context, and exit codes.

DependencySync does not accept a `--target` option. Targets are selected through persistent bootstrap configuration, not per-command arguments.

For read-only analysis, `plan` and `review` support a temporary target-qualified preset override:

```bash
php coretsia plan --preset=web=enterprise
php coretsia review --preset=web=enterprise
```

The syntax is `--preset=<target>=<preset>`. The target must already belong to effective project membership, which includes Console independently of explicit configured Console membership. The override affects only the specified target's read-only plan and is never persisted.

`apply` rejects every `--preset` argument, including values equal to persistent configuration. To change the applied preset, update the supported bootstrap configuration source before applying.

The four existing apply-only effect authorization flags are:

```text
--allow-composer-scripts
--allow-composer-plugins
--allow-broad-update
--allow-repair
```

Composer scripts and plugins remain disabled unless separately authorized. Broad updates and installed-vendor repair retain their existing explicit policy gates. The flags are rejected for plan/review.

DependencySync records the Coretsia root requirements it owns under `extra.coretsia.dependencySync` using `managedRequire` and `lastAppliedRequire`. An untracked root remains project-owned and is never silently claimed.

Every explicit non-Coretsia root in `require` or `require-dev` remains protected. Its root constraint, locked identity, and installed identity MUST remain unchanged during synchronization.

The shipped `nyholm/psr7` requirement is an explicit application-owned Composer dependency and remains protected during DependencySync independently of configured application membership.

A Console-only or Worker-only composition without HTTP runtime modules does not implicitly remove this requirement. The application owner may explicitly remove or replace it through ordinary Composer operations when the selected workloads and other application dependencies do not require it.

Effectful apply acquires the existing project lock:

```text
var/locks/dependency-sync.lock
```

Under the lock, it re-resolves current effective project membership and installation-relevant bootstrap values before Composer effects. A changed approved installation plan fails before mutation.

Composer effects are not transactionally atomic across `composer.json`, `composer.lock`, and `vendor/`. After effects begin, subsequent Composer or verification failures may return `RECOVERY_REQUIRED` with a recovery receipt stored under:

```text
var/dependency-sync/recovery/<recoveryReceiptId>/
```

Fresh verification resolves a new source snapshot, derives effective project membership including the mandatory Console source host, and independently verifies the installed `ModulePlan` of every selected target. It does not trust only the approved verification envelope or reuse temporary preset overrides.

A repeated apply is a stable no-op when effective configuration, managed Composer requirements, lock/vendor state, and target-local installed plans already match.

Target-local exclusions do not imply project-wide package removal. Physical installation for another target does not automatically enable that module in the current target's `ModulePlan`.

DependencySync is Kernel-owned and is not registered in the normal `platform.cli` command catalog or UnitOfWork lifecycle.

See [Application Dependency Sync SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/application-dependency-sync.md) in the Coretsia monorepo for the normative planning, ownership, execution, verification, and recovery contract.

Ordinary Composer `require`, `remove`, and `update` operations remain available for third-party dependencies. Standard lock-based Composer installation remains supported for deployment.

### Shipped runtime module selection

The shipped application uses the canonical `micro` preset with configured Web, API, and Console membership.

The Micro preset defines the following common and target-local runtime roots:

| Selection scope                 | Runtime module roots                                                                 |
|---------------------------------|--------------------------------------------------------------------------------------|
| Common required roots           | `core.foundation`, `core.kernel`                                                     |
| Common selectable roots         | `platform.logging`                                                                   |
| Web and API target-local roots  | `platform.http`, `platform.http-app`, `platform.problem-details`, `platform.routing` |
| Console target-local roots      | `[]`                                                                                 |
| Worker target-local roots       | `[]`                                                                                 |

Kernel application-role policy additionally requires `platform.cli` exclusively for Console, independently of preset selection. The CLI module cannot be excluded from Console or enabled in another application target.

Each target resolves its runtime dependency closure independently. The default Web and API plans include the transitive Errors and Redaction modules.

The default Console runtime module plan contains:

```text
core.foundation
core.kernel
platform.cli
platform.errors
platform.logging
platform.redaction
```

The default Micro Worker runtime module plan contains:

```text
core.foundation
core.kernel
platform.logging
platform.redaction
```

Worker membership alone does not enable `platform.worker`. Select Hybrid or Enterprise for Worker, or explicitly include `platform.worker` in the Worker-local module selection under another compatible preset.

The canonical Micro Console and Worker compositions have no default HTTP or Routing runtime modules. HTTP-specific exclusions are not required for these compositions.

Routing commands are contributed through the admitted Routing Console provider when applicable Web or API targets enable Routing. Maintenance commands are project-wide installed-project contributions available while their owning HTTP package remains installed. Neither contribution activates its owning runtime module in Console.

The `micro` preset is a runtime selection policy, not a Composer installation list. Physical package installation, target-local runtime enablement, and Console command contribution availability remain separate concerns.

The absence of HTTP runtime modules does not remove application-owned Composer dependencies. In particular, the shipped `nyholm/psr7` requirement remains protected by the canonical DependencySync policy.

The canonical preset definitions and their effective module dependency policies are maintained by Kernel. See [Modes SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/modes.md) and [Modules and Manifests SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/modules-and-manifests.md).

## Configuration

Installed Coretsia packages provide configuration defaults. Application-owned overrides are resolved through the appropriate bootstrap or application configuration phase. Define only the values the application needs.

### Bootstrap configuration

The application provides:

```text
config/app.php
```

This file controls early application bootstrap and accepts only `appEnv`, `activeTargets`, `preset`, `presets`, `moduleOverrides`, `debug`, and `artifactsCacheDir`.

The initial file returns a non-empty array:

```php
return [
    'appEnv' => 'local',
    'activeTargets' => [
        'api',
        'console',
        'web',
    ],
    'preset' => 'micro',
    'debug' => false,
    'artifactsCacheDir' => 'var/cache',
];
```

An empty initial config uses the canonical bootstrap defaults.

Optional target-specific preset selection can be declared through `presets`:

```php
'presets' => [
    'worker' => 'enterprise',
],
```

Optional target-local module inclusions and exclusions are configured through `moduleOverrides`. The shipped configuration does not require any module overrides.

The `appEnv` value is a validated non-empty environment name, not a fixed enumeration. The documented presets are the four canonical built-in presets; preset overrides may select other valid, explicitly provided presets.

`activeTargets` defines configured application membership. It is a non-empty list of unique canonical targets: `api`, `console`, `web`, or `worker`. An explicit empty list is invalid.

When `activeTargets` is absent from the effective bootstrap sources, `BootstrapSourceSnapshot::effectiveActiveTargets()` supplies `['web']`.

`BootstrapSourceSnapshot::effectiveProjectTargets()` derives complete effective project membership by including Console. Configured installation and CLI project-target admission use this effective membership without changing configured `activeTargets` or replacing explicit runtime target selection.

A target-specific `presets` entry takes precedence over the global `preset` fallback. Explicit target-local `BootstrapInput::preset()` may take precedence over both. Preset-map entries and module-override entries do not add application membership.

`BootstrapSourceResolver` resolves one project-wide immutable source snapshot. `BootstrapConfigResolver` then constructs independent target-local configurations for explicit AppTargets. Neither reading bootstrap configuration nor resolving a preset installs or activates additional packages.

The `include` and `exclude` lists under each target's `moduleOverrides` entry contain canonical ModuleId values. Required modules and active transitive dependencies cannot be excluded. Kernel application-role policy requires `platform.cli` exclusively for Console and rejects its exclusion or non-Console runtime selection. A physically missing selected module causes bootstrap failure.

The file MUST NOT contain package-owned configuration roots such as `foundation`, `kernel`, `cli`, `errors`, `logging`, or `worker`. Those are loaded separately during application configuration composition.

#### Console-only application

For a dedicated Console application, replace the `activeTargets` entry in `config/app.php` with:

```php
'activeTargets' => [
    'console',
],
```

Retain the Micro preset and the other applicable bootstrap settings.

The canonical Console composition requires no HTTP runtime modules, Routing runtime modules, HTTP factory configuration, or HTTP-specific module exclusions.

After selecting the composition, explicitly reconcile the installed dependencies:

```bash
php coretsia plan
php coretsia review
php coretsia apply
```

Inspect available commands:

```bash
php coretsia list
php coretsia list --target=console
php coretsia workflow:list
```

The shipped Web and API preparation workflows remain declared but are unavailable when their destinations or required commands are unavailable.

Application-owned Console business commands may be registered through the Console declaration in `apps/providers.php`.

#### Web-only application

For a dedicated Web application, replace the `activeTargets` entry in `config/app.php` with:

```php
'activeTargets' => [
    'web',
],
```

Effective project membership is `['console', 'web']`. The mandatory Console CLI dependency closure participates in configured installation without enabling `platform.cli` in the Web runtime.

Explicit Console membership is not required.

Run the configured DependencySync operations and prepare the Web target:

```bash
php coretsia plan
php coretsia review
php coretsia apply
php coretsia list --target=web
php coretsia workflow:run prepare-web
composer serve -- --target=web
```

The Web preparation and startup path is identical when configured `activeTargets` is entirely absent and the canonical Web fallback applies.

#### Worker-only application

For a dedicated Worker application, configure the following entries in `config/app.php`, retaining the other applicable bootstrap settings:

```php
'activeTargets' => [
    'worker',
],
'preset' => 'hybrid',
```

Effective project membership is `['console', 'worker']`. Both targets use the Hybrid preset and resolve independent target-local module plans. Worker runtime participation is selected exclusively for Worker, while CLI participation is required exclusively for Console.

Hybrid and Enterprise select `platform.worker` by default for the Worker target. Under Micro or Express, Worker runtime participation requires an explicit `platform.worker` entry in `moduleOverrides.worker.include`.

The default queue Worker composition requires no HTTP runtime modules, Routing runtime modules, HTTP factory configuration, or HTTP-specific module exclusions.

Create `apps/worker/config/worker.php` where Worker-local configuration overrides are required.

Provide a compatible real task source through a selected runtime module or an application-owned definition provider. The Skeleton does not bundle a production task-source implementation.

For an application-owned task source, add its actual provider to the Worker declaration in `apps/providers.php`, preserving other applicable declarations:

```php
AppTarget::Worker->value => [
    \App\Worker\Provider\QueueTaskSourceServiceProvider::class,
],
```

`QueueTaskSourceServiceProvider` is an application-owned example class, not a bundled Skeleton provider. It must register the actual `WorkerTaskSourceInterface` implementation through the canonical `worker.task_source` tag with metadata matching the selected `worker.task_type`. Exactly one matching task source is required.

Additional runtime modules and Composer dependencies must be selected explicitly when required by the workload or task-source implementation.

After configuring the Worker application, reconcile the installed dependencies and prepare the Worker generation:

```bash
php coretsia plan
php coretsia review
php coretsia apply
php coretsia list --target=worker
php coretsia config:compile --target=worker
php coretsia cache:verify --target=worker
```

Start the foreground Worker supervisor:

```bash
php coretsia worker:start
```

Worker startup uses the actual Worker target configuration, module plan, and generated artifacts. Successful command discovery and artifact verification do not establish task-source readiness or process-driver compatibility.

From another terminal, inspect or stop the active supervisor:

```bash
php coretsia worker:status
php coretsia worker:health
php coretsia worker:stop
```

These lifecycle commands are project-scoped operations. They remain available independently of current Worker target membership or runtime-module enablement while the Worker package remains physically installed with valid module metadata and Console composition succeeds.

They appear in the unfiltered command catalog, not in target-filtered listings.

Stop the active pool before physically removing the Worker package through Composer or configured DependencySync apply.

#### Effective project membership

The effective project membership for the supported configurations is:

| Configured `activeTargets`  | Effective project membership |
|-----------------------------|------------------------------|
| `['api', 'console', 'web']` | `['api', 'console', 'web']`  |
| `['console']`               | `['console']`                |
| `['web']`                   | `['console', 'web']`         |
| `['api']`                   | `['api', 'console']`         |
| `['worker']`                | `['console', 'worker']`      |
| absent                      | `['console', 'web']`         |

### HTTP factory configuration

The Skeleton ships target-local HTTP factory selections:

```text
apps/web/config/http.php
apps/api/config/http.php
```

Both files explicitly select `http.factory = nyholm`. The Web target additionally enables `http.request.form.enabled`, while the API target retains the package-default disabled form parser.

These are application-owned target-local configuration overrides. The HTTP package default factory remains `external`. See [Target-local form-parser configuration](#target-local-form-parser-configuration) for the complete Web configuration.

Framework and HTTP runtime packages depend on PSR interfaces rather than a concrete implementation. The Skeleton selects Nyholm by default; the alternatives below are consumer-selectable.

The supported built-in selections are:

| Selection    | Composer package            |
|--------------|-----------------------------|
| `nyholm`     | `nyholm/psr7`               |
| `guzzlehttp` | `guzzlehttp/psr7`           |
| `laminas`    | `laminas/laminas-diactoros` |
| `slim`       | `slim/psr7`                 |

For example, to replace Nyholm with Guzzle:

```bash
composer remove nyholm/psr7
composer require guzzlehttp/psr7
```

Change the `factory` entry in every affected target-local `config/http.php` without removing its other configuration overrides.

For the shipped Web target (`apps/web/config/http.php`):

```php
return [
    'factory' => 'guzzlehttp',
    'request' => [
        'form' => [
            'enabled' => true,
        ],
    ],
];
```

For the shipped API target (`apps/api/config/http.php`):

```php
return [
    'factory' => 'guzzlehttp',
];
```

The factory selection remains independent of request-body parsing. Preserve all other application-owned overrides and run the applicable target preparation workflow after changing the effective configuration.

The previous implementation may be removed only when no other application dependency requires it.

Built-in factory selection provides the canonical implementation bindings. An `external` selection requires application-owned declarative bindings for the effective factory interfaces.

The classic SAPI transport requires compatible effective implementations of:

- `Psr\Http\Message\ResponseFactoryInterface`
- `Psr\Http\Message\StreamFactoryInterface`
- `Psr\Http\Message\ServerRequestFactoryInterface`
- `Psr\Http\Message\UriFactoryInterface`

The first two participate in HTTP response construction and the canonical HTTP runtime. The latter two are consumed by the Skeleton SAPI request transport.

The Skeleton does not introduce independent factory discovery, concrete factory construction, or automatic fallback between implementations.

### Package configuration

Package-owned configuration is loaded during Bootstrap Phase B through the declared configuration roots.

The application may provide overrides through:

```text
config/roots.php
config/<root>.php
```

The aggregate `config/roots.php` returns a map of configuration roots. A root-specific file returns only its own subtree.

For example:

```php
return [
    'foundation' => [
        'ids' => [
            'default' => 'uuid',
        ],
    ],
    'logging' => [
        'level' => 'debug',
    ],
];
```

The same values may be declared in separate files:

```text
config/foundation.php
config/logging.php
```

Only configuration roots declared by the installed packages are loaded. Kernel does not discover arbitrary configuration roots by scanning directories.

The supported package-owned roots and their schemas remain defined by their owning packages. See Configuration Roots SSoT.

### HTTP error rendering configuration

The shipped Web and API targets use the canonical Errors and Problem Details integration for downstream HTTP error normalization and public presentation.

Both ordinary Problem Details renderers are enabled by default, independently of the selected HTTP target. Error-render metrics are disabled by default.

The canonical `problem_details` configuration defaults are:

```php
return [
    'renderers' => [
        'enabled' => [
            'json' => true,
            'html' => true,
        ],
    ],
    'metrics' => [
        'enabled' => false,
    ],
];
```

Application-owned target-local overrides may be declared independently through:

```text
apps/web/config/problem_details.php
apps/api/config/problem_details.php
```

Each root-specific file returns only the `problem_details` subtree.

For example, to select JSON-only ordinary error rendering for the API target:

```php
return [
    'renderers' => [
        'enabled' => [
            'json' => true,
            'html' => false,
        ],
    ],
    'metrics' => [
        'enabled' => false,
    ],
];
```

The ordinary renderer combinations are:

- JSON and HTML enabled: select the ordinary representation through the canonical context preference or bounded Accept fallback.
- Only JSON enabled: return ordinary errors as `application/problem+json`, independently of context or Accept preferences.
- Only HTML enabled: return ordinary errors as `text/html; charset=utf-8`, independently of context or Accept preferences.
- Both disabled: retain the adapted HTTP error status and applicable validated Allow header, with an empty body, no Content-Type or Content-Encoding, and `Content-Length: 0`.

When both renderers are enabled, an exact canonical `http_response_format` context preference takes precedence over Accept. An unexpected non-null context value selects JSON without Accept evaluation.

When the context preference is absent, Problem Details uses bounded Accept evaluation against its actual JSON and HTML representations, except for an adapted HTTP `406`, which selects JSON without Accept evaluation. Missing, malformed, unsupported, oversized, or entirely excluded Accept input falls back to JSON.

Context-access and Accept-access or evaluation failures also select JSON without changing the adapted HTTP status.

HTTP content negotiation is disabled by default. When enabled through the target-local `http.negotiation` configuration, it may publish a preferred format through the canonical context key using an admitted query selection, Accept evaluation, or the configured default.

For example, with HTTP negotiation and its default query-parameter participation enabled, `?_format=html` selects the preferred HTML format when `html` is supported. Problem Details consumes that preference when both ordinary renderers are enabled.

The preferred format is not itself an actual response Content-Type and does not override explicit application response mapping, fixed terminal responses, or ordinary renderer availability.

The built-in HTML error-page template and public JSON schema are fixed. Neither representation exposes public diagnostics in any environment, including `local` and `dev`.

Renderer flags do not disable canonical error normalization, mandatory redaction, reporting eligibility, status adaptation, Allow-header validation, or middleware participation. The fixed emergency JSON `500` response remains available independently of ordinary renderer enablement.

The optional `problem_details.metrics.enabled` flag controls completed ordinary JSON and HTML error-render observations only. Ordinary status-only responses and fixed emergency responses do not emit the error-render counter.

Prepare and restart the affected target after changing effective configuration. These settings do not control runtime module selection or the consumer-owned startup failure response mechanism.

Exact error presentation requirements are governed by the [Problem Details SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/problem-details.md), while preferred-format negotiation and final-response completion are governed by the [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md).

### Configuration precedence

Configuration may be organized into the following application-owned layers:

```text
config/<root>.php
config/environments/<appEnv>/<root>.php
apps/<appTarget>/config/<root>.php
apps/<appTarget>/config/environments/<appEnv>/<root>.php
```

Each layer also supports its aggregate `roots.php`.

Configuration layers are applied in this order:

1. Application-wide.
2. Application environment.
3. Application target.
4. Application target environment.

Within the same layer, a root-specific file takes precedence over its matching entry in `roots.php`.

Ordinary configuration values follow the existing merge and list replacement semantics. Lists are not implicitly appended across configuration layers.

Bootstrap Phase A values remain exclusively owned by `config/app.php` and their permitted bootstrap environment sources. Phase B configuration cannot modify already resolved or frozen Bootstrap Phase A inputs.

Application provider registration belongs exclusively to `apps/providers.php`. It is not a configuration root and does not select or install runtime modules.

### Environment configuration

The application includes:

```text
.env.example
```

The initial `.env.example` contains commented, non-sensitive examples of the canonical Bootstrap Phase A `CORETSIA_BOOT_*` inputs and the supported ConfigKernel Phase B package environment overlays. No environment variable is required by every Coretsia application.

Create a local `.env` file when overrides are needed. Copy `.env.example` and uncomment only the required entries:

```dotenv
FOUNDATION_IDS_DEFAULT=uuid
LOGGING_LEVEL=debug
CLI_OUTPUT_TABLE_MAX_WIDTH=140
```

Environment variable names use uppercase configuration paths with dots and hyphens replaced by underscores. For example, `FOUNDATION_IDS_DEFAULT` overrides `foundation.ids.default`. The Kernel applies environment overlays to the merged package configuration after bootstrap, with higher precedence than PHP configuration files.

Automatic overlays support only scalar ruleset types: `string`, `non-empty-string`, `non-empty-string-no-ws`, `bool`, and `int`. Boolean values accept exactly `true`, `false`, `1`, or `0`. Integers use canonical decimal syntax. Values must satisfy the owning package's validation rules. Unknown environment variable names do not create configuration keys, and unsupported configuration types are not automatically projected.

Lists, maps, relative-safe paths, and bounded `reset-group-id` fields must be configured through PHP configuration files unless an explicit supported environment mapping is provided. For example, `FOUNDATION_RESET_GROUP_DEFAULT` is not an automatic overlay even though `foundation.reset.group.default` is a valid PHP configuration key.

Bootstrap Phase A consumes only the canonical `CORETSIA_BOOT_*` allowlist for bootstrap environment overrides. It supports `CORETSIA_BOOT_APP_ENV`, `CORETSIA_BOOT_ACTIVE_TARGETS`, `CORETSIA_BOOT_PRESET`, `CORETSIA_BOOT_PRESETS`, `CORETSIA_BOOT_MODULE_OVERRIDES_INCLUDE`, `CORETSIA_BOOT_MODULE_OVERRIDES_EXCLUDE`, `CORETSIA_BOOT_DEBUG`, and `CORETSIA_BOOT_ARTIFACTS_CACHE_DIR`.

`activeTargets` is a non-empty JSON list. `presets` and each module override field use JSON object maps keyed by canonical AppTarget; `{}` is a no-op, and `{"web":[]}` explicitly clears only the corresponding include or exclude list.

Bootstrap source resolution validates and merges these values independently of ConfigKernel Phase B. Target-specific presets override the merged global preset; module override lists are replaced independently per target and field.

Phase B environment overlays do not reselect Phase A appEnv, presets, activeTargets, module overrides, debug, or the artifact cache directory. For example, `KERNEL_BOOT_DEFAULT_ENV` changes the merged Phase B configuration value only; it does not restart Phase A or reload dotenv files.

By default, Kernel reads these dotenv files in order, skipping missing files:

```text
.env
.env.local
.env.<appEnv>
.env.<appEnv>.local
```

Phase A initially selects appEnv using explicit `BootstrapInput::appEnv()`, process `CORETSIA_BOOT_APP_ENV` only under explicitly requested `AllowSystem`, `.env.local`, `.env`, `config/app.php`, and `kernel.boot.default_env`, in descending precedence.

The selected appEnv is frozen before environment-specific dotenv layers are loaded. `CORETSIA_BOOT_APP_ENV` in an environment-specific layer MUST match the frozen value and MUST NOT initiate another selection.

Other bootstrap values use permitted process environment, `.env.<appEnv>.local`, `.env.<appEnv>`, `.env.local`, `.env`, `config/app.php`, and Kernel defaults in descending precedence. Structured bootstrap maps merge by target and field before ordinary dotenv values are flattened.

Local and other non-production environments use the default `strict_dotenv` policy, which ignores process environment values. `prod` and `production` default to `allow_system`, where permitted process values take precedence over dotenv. The production-like default does not retroactively reselect appEnv from process environment.

Kernel captures an immutable environment repository during bootstrap. Only recognized environment mappings contribute to the validated runtime configuration.

## Command-line interface

The Skeleton project-root `coretsia` launcher provides two independent execution paths.

### DependencySync operations

The project-owned `plan`, `review`, and `apply` operations are routed directly to:

```text
bin/dependency-sync.php
```

They execute before normal CLI host boot and do not require the `platform.cli` runtime module.

DependencySync operations are not packaged CLI commands.

### Packaged CLI

Normal CLI commands require the mandatory CLI dependency closure to be installed and canonical Console source-host composition to succeed.

Console is a mandatory effective project member independently of explicitly configured Console membership.

The actual command catalog contains admitted native Console commands, package-owned Console command contributions, and application-owned Console commands.

Enabled contributions require applicable owner-module participation in successfully resolved project target plans. Installed-project contributions require valid installed declarations independently of owner runtime-module enablement.

Command contribution availability does not require enabling foreign runtime modules in the Console module plan.

The project-root launcher delegates normal commands to the Composer-installed:

```text
vendor/bin/coretsia
```

The packaged CLI may also be invoked directly. Direct execution bypasses Skeleton-specific DependencySync routing.

Examples of packaged commands:

```bash
php coretsia list
php coretsia list --target=console
php coretsia list --target=web
php coretsia help
php coretsia help config:compile
php coretsia doctor
php coretsia debug:modules --target=web
php coretsia config:validate --target=web
php coretsia config:debug --target=web
php coretsia config:compile --target=web
php coretsia routes:validate --app=web
php coretsia routes:compile --app=web
php coretsia cache:verify --target=web
```

Unfiltered `list` displays all visible available commands, including project-scoped commands.

The optional `list --target=web|api|console|worker` argument filters command presentation by effective target applicability. The requested target must belong to effective project membership. This filter does not select an execution destination or boot the requested runtime target.

Project-scoped commands expose empty effective target lists and appear only in unfiltered listings.

Command-specific help exposes the command's arguments, options, scope, effective targets, selector, and owner.

Kernel operations use explicit `--target=web|api|console|worker` arguments. Routing operations require an explicit `--app=web|api` argument and applicable Routing participation in the selected destination. The examples targeting Web require effective Web membership and the corresponding command availability.

Project-scoped operations do not select a runtime destination. Fixed-target operations such as `worker:start` do not introduce a synthetic target selector.

The operation target does not change the CLI host target, which remains Console.

Successful command discovery does not establish destination configuration validity, generated artifact freshness, or runtime readiness. An isolated target-local module resolution failure does not remove Kernel Ops diagnostics for the affected effective project target.

The `doctor` command is an ultra-early diagnostic path and does not require Kernel host boot or generated artifacts.

If the packaged CLI binary is unavailable, the Skeleton launcher writes exactly:

```text
CORETSIA_CLI_BOOTSTRAP_FAILED: autoload-unavailable
```

to STDERR followed by one LF and exits with status `1`.

### Application workflows

The consumer-owned workflow catalog is declared under `cli.workflows.definitions` in `apps/console/config/cli.php`.

The shipped definitions are:

- `prepare-web`
- `prepare-api`

Both definitions belong to Console configuration, even when their steps operate on Web or API targets.

List available workflows:

```bash
php coretsia workflow:list
```

`php coretsia workflow:run <workflow-id>` executes a selected application-owned definition.

Workflow execution uses the existing workflow validation, command-reference validation, UnitOfWork, and output contracts. Structured output is available through `--format=json`.

Execution is fail-fast and is not transactional across steps. Artifact publication completed by an earlier step is not rolled back when a later step fails.

Workflow execution does not run DependencySync. Workflow command references do not install or enable runtime modules.

The workflow catalog admits each complete normalized definition against the actual available command catalog and canonical step-input and target applicability validation.

An unavailable command or destination, a prohibited composite-command reference, or structurally invalid step input rejects the affected normalized workflow independently of unrelated valid workflows. Rejected workflows are omitted from `workflow:list`. Explicit execution of a rejected workflow preserves its corresponding canonical error code and reason before any step executes.

Structural validation of the complete workflow definition map remains mandatory.

The shipped preparation workflows may remain declared when their required targets or commands are unavailable. Console-only applications do not need to remove the Web or API preparation definitions.

The underlying Kernel and Routing commands remain independently executable for selective preparation and diagnostics subject to their canonical command availability and destination admission requirements.

### HTTP development scripts

The Skeleton provides two consumer-project Composer scripts:

- `serve`
- `smoke:http`

They are defined in the Skeleton root `composer.json`, not in the monorepo's developer Composer configuration.

Both scripts resolve the application root from their own script location.

#### Development server

The `serve` script starts the PHP built-in development server for the selected Web or API target.

Supported options:

| Option     | Default     | Accepted values            |
|------------|-------------|----------------------------|
| `--target` | `web`       | `web`, `api`               |
| `--host`   | `127.0.0.1` | `localhost`, `127.0.0.1`   |
| `--port`   | `8080`      | Decimal integer `1..65535` |

Options use exact `--name=value` syntax. Unknown, duplicate, empty, or malformed options fail.

The accepted host values are normalized to `127.0.0.1`. The server is bound to the local loopback interface.

The script uses the selected target's public directory and corresponding `index.php` router script.

The script explicitly starts PHP with `enable_post_data_reading=0` to preserve the complete unread request body for canonical HTTP middleware processing. This setting is applied before the development-server process starts, not during application execution.

Composer's process timeout is disabled for the long-running server process.

The command owns one directly started PHP development-server child process. It is not a production process supervisor or deployment server.

A successful orderly termination returns `0`. Invalid invocation, startup, execution, or cleanup failure returns `1` with the fixed diagnostic `http-serve-failed`.

#### HTTP smoke verification

The `smoke:http` script verifies an already running development server.

Supported options:

| Option      | Default     | Accepted values                 |
|-------------|-------------|---------------------------------|
| `--target`  | `web`       | `web`, `api`                    |
| `--host`    | `127.0.0.1` | `localhost`, `127.0.0.1`        |
| `--port`    | `8080`      | Decimal integer `1..65535`      |
| `--timeout` | `5`         | Decimal integer `1..60` seconds |

The script sends a GET request to `/_alive`.

It verifies HTTP 200, `text/plain; charset=utf-8`, the `no-store` cache policy, and the exact `ALIVE` response body.

The smoke check does not follow redirects, start or supervise a server, or terminate an existing server.

It verifies the readiness endpoint only. It does not prove successful dispatch of the application home route.

Success returns `0`. Invalid invocation, unavailable server, timeout, or invalid response returns `1` with the fixed diagnostic `http-smoke-failed`.

## Runtime artifacts

The application-owned `prepare-web` and `prepare-api` workflows prepare Kernel and Routing artifacts in this order:

1. Kernel configuration compilation and generation publication.
2. Routing source declaration validation.
3. Routing artifact compilation and publication.
4. Kernel generation verification.

The admitted workflows are the canonical complete-preparation path for their applicable Web and API destinations. Individual Kernel and Routing commands remain available for selective execution and diagnostics subject to canonical command availability and destination admission.

Runtime startup and development serving never compile, publish, repair, or synchronize artifacts automatically.

### Artifact location and startup

`artifactsCacheDir` in `config/app.php` defines the base artifact cache directory. The shipped value is `var/cache`. Kernel derives target-specific artifact roots through its canonical artifact path policy.

Preparation and configured HTTP startup must resolve consistent effective Bootstrap Phase A inputs and the same artifact cache location.

The shipped front controllers resolve the effective artifact runtime input through Kernel's public configured runtime input resolver before artifact-only runtime hydration.

The deployed PHP process must use the same canonical bootstrap source inputs, effective `appEnv`, and bootstrap overrides as the preparation process.

Front controllers do not declare artifact paths or synchronize artifact roots. Artifact-only runtime boot validates the selected immutable generation and never falls back to another generation or cache location.

Changing `artifactsCacheDir` requires preparing the affected targets again; no front-controller source modification is needed.

Kernel cache verification and Routing artifact readiness are independent checks. A clean Kernel generation does not prove that the Routing artifact is available and valid.

A clean canonical artifact fingerprint also does not prove that every installed package version or package reference is unchanged.

Re-run the applicable preparation workflow after changes to:

- Installed runtime dependencies.
- Effective bootstrap or application configuration.
- Application container definitions and provider declarations.
- Application route declarations.
- Effective artifact cache location.

## Web server and deployment

The Skeleton provides separate Web and API HTTP entrypoints.

### Production document roots

Configure the production HTTP server with these exact document roots:

| Application target | Document root     |
|--------------------|-------------------|
| Web                | `apps/web/public` |
| API                | `apps/api/public` |

`apps/web/public/index.php` and `apps/api/public/index.php` each delegate to the shared `bootstrap/HttpFrontController.php`.

Both entrypoints delegate to the shared application-owned bootstrap:

```text
bootstrap/HttpFrontController.php
```

The shared bootstrap, Composer dependencies, application source, application configuration, and other internal files must remain outside the HTTP document roots.

Do not expose the application root, `vendor/`, `bootstrap/`, `src/`, `config/`, or `var/` as publicly accessible directories.

### Apache

The Skeleton ships separate Apache rewrite configurations:

```text
apps/web/public/.htaccess
apps/api/public/.htaccess
```

Each file uses its corresponding target-local `index.php` as the front controller.

The configuration:

- Uses `index.php` as the directory index.
- Serves existing public files directly.
- Serves existing public directories through their directory index.
- Forwards other requests to the corresponding `index.php`.

Apache deployment requires:

- `mod_rewrite` enabled.
- `.htaccess` processing enabled for the applicable document root.
- `AllowOverride FileInfo Indexes Options` when the PHP 8 Apache module is loaded, or an equivalent applicable `AllowOverrideList` configuration permitting the shipped directives.
- `AllowOverride FileInfo Indexes`, or an equivalent applicable `AllowOverrideList` configuration, when the PHP Apache module is not loaded and the conditional `php_flag` block is not processed.

Both shipped `.htaccess` files contain the conditional PHP 8 mod_php readiness configuration:

```apache
<IfModule php_module>
    php_flag enable_post_data_reading Off
</IfModule>
```

This conditional block checks whether the PHP Apache module is loaded. It does not determine which PHP handler is selected for an individual virtual host or directory.

When mod_php is loaded, insufficient override permissions for the conditional `php_flag` directive can cause Apache to return HTTP 500 before PHP or the Skeleton front controller executes. This is an Apache configuration failure, not the canonical Skeleton transport-readiness response.

When the deployment administrator controls Apache configuration, prefer appropriately scoped virtual-host or `<Directory>` configuration over per-directory overrides. The same public-document-root, directory-index, rewrite, and PHP transport-readiness requirements remain applicable.

For boolean PHP directives, use `php_flag` rather than `php_value` when configuring mod_php.

Do not add unconditional `php_flag` directives to `.htaccess` files for CGI, FastCGI, or PHP-FPM deployments. Those handlers require their applicable PHP configuration mechanisms, as described in [Classic SAPI request transport](#classic-sapi-request-transport).

Directory listing should remain disabled in the applicable Apache virtual host configuration.

The `.htaccess` files are Apache-specific. They are not universal HTTP server configuration files.

### Nginx

Nginx requires its own server-level configuration for each application target.

Configure the appropriate document root and forward requests that do not resolve to existing public files or directories to that target's `index.php`.

Do not attempt to use Apache `.htaccess` files as Nginx configuration.

For PHP-FPM deployments, configure `enable_post_data_reading` through the selected PHP-FPM pool whenever possible. Pool-level configuration is the preferred server-controlled mechanism; see [Classic SAPI request transport](#classic-sapi-request-transport).

Where location-scoped FastCGI configuration is appropriate, the HTTP server may instead supply the following fixed parameter in the applicable PHP execution location:

```nginx
fastcgi_param PHP_VALUE "enable_post_data_reading=0";
```

This parameter must originate exclusively from trusted server configuration. Never derive `PHP_VALUE`, `PHP_ADMIN_VALUE`, or other PHP configuration parameters from incoming request headers, query parameters, or client-controlled values.

Preserve the existing required FastCGI parameters, target-specific script filename resolution, and effective PHP-FPM pool-level administrative restrictions. A location-scoped `PHP_VALUE` setting must not be treated as a mechanism for overriding administrative PHP-FPM settings.

The Nginx configuration must preserve the same public-directory boundary: shared bootstrap, application source, Composer dependencies, configuration, and runtime state must not be directly accessible over HTTP.

### Production Composer installation

Deployment should use the committed Composer lock file:

```bash
composer install --no-dev --prefer-dist --no-interaction
```

Use the appropriate deployment-specific Composer options and environment configuration.

Lock-based installation reproduces the dependency graph recorded in `composer.lock`. It does not perform dependency resolution or configuration-driven DependencySync.

Do not use `composer update` as an ordinary production deployment operation.

### Custom local hostnames

A local hostname such as:

```text
my-site.loc
```

can be configured through the local hosts file and the selected HTTP server's virtual-host configuration.

The virtual host must point to the corresponding target's public document root and forward application requests to its front controller.

### Classic SAPI request transport

The classic SAPI transport requires native PHP POST data reading to be disabled before PHP request execution:

```ini
enable_post_data_reading = Off
```

`enable_post_data_reading` is a PHP `INI_PERDIR` directive, not a Coretsia configuration key. Application code cannot change this directive during request execution through `ini_set()`.

The setting must already be effective when PHP begins processing the request. Otherwise PHP may consume or parse the native request body before the application-owned transport can acquire it.

The Skeleton transport opens the complete unread `php://input` stream and transfers the resource through the selected PSR-17 `StreamFactoryInterface::createStreamFromResource()` implementation.

The transport does not buffer, decode, or reconstruct the complete request body. Request-body size admission and body-format parsing belong exclusively to the canonical HTTP middleware pipeline.

#### PHP configuration

Configure the directive in the applicable PHP configuration for the selected HTTP SAPI:

```ini
enable_post_data_reading = Off
```

Changing a CLI-specific `php.ini` does not necessarily change the effective configuration used by Apache, CGI, FastCGI, or PHP-FPM.

Reload or restart the applicable PHP host or worker processes when required by the deployment's configuration mechanism.

#### Per-directory PHP configuration

For supported CGI/FastCGI deployments, including PHP-FPM, the directive may be configured through `.user.ini`:

```ini
enable_post_data_reading = Off
```

Place the configuration in the applicable target document root or another permitted directory within the PHP per-directory configuration search boundary.

For the shipped document-root layout, the target-local locations are:

```text
apps/web/public/.user.ini
apps/api/public/.user.ini
```

PHP must have per-directory user configuration enabled. The effective `user_ini.filename` setting determines the recognized filename; an empty value disables this mechanism.

Changes may remain subject to the configured `user_ini.cache_ttl` cache interval. Allow the cache to expire or reload the applicable PHP processes before verifying the effective readiness setting.

Any deployed `.user.ini` file must be explicitly protected against direct HTTP access by the web server. The same restriction applies when the deployment uses a different configured user-INI filename.

#### Apache mod_php

The shipped Apache configuration includes:

```apache
<IfModule php_module>
    php_flag enable_post_data_reading Off
</IfModule>
```

The applicable Apache configuration must permit this directive when the PHP module is loaded.

Prefer appropriately scoped administrator-controlled virtual-host or directory configuration when available.

See [Apache](#apache) for override permissions and handler-specific restrictions.

#### PHP-FPM

The preferred server-controlled PHP-FPM configuration is an administrative setting in the applicable pool:

```ini
php_admin_flag[enable_post_data_reading] = off
```

Apply the setting to every PHP-FPM pool serving the affected Web or API target.

Reload or restart PHP-FPM after changing its pool configuration.

For an alternative trusted location-scoped FastCGI configuration, see [Nginx](#nginx).

#### PHP development server

Use the canonical Skeleton development-server command for the selected prepared target:

```bash
composer serve -- --target=web
```

Or:

```bash
composer serve -- --target=api
```

The development-server script explicitly applies `enable_post_data_reading=0` before starting the PHP process and supplies the selected public directory and front-controller router script.

For direct PHP development-server invocation with the Web document root:

```bash
php -d enable_post_data_reading=0 -S 127.0.0.1:8080 -t apps/web/public
```

The equivalent API document-root selection is:

```bash
php -d enable_post_data_reading=0 -S 127.0.0.1:8080 -t apps/api/public
```

These direct commands demonstrate the required PHP directive and document-root selection. Prefer the canonical `composer serve` command for consistent front-controller routing and the shipped development-server process configuration.

#### Transport readiness and failure classification

Before native input-stream acquisition or PSR-7 request construction, `SapiTransport` validates the effective value returned by `ini_get('enable_post_data_reading')`.

Only recognized disabled string values are accepted: the empty string, `0`, `off`, `false`, and `no`, compared case-insensitively without trimming.

An unavailable directive, enabled value, or unrecognized value fails closed.

A failed readiness check produces the fixed consumer startup response with HTTP `503` and reason `http-transport-not-ready`, before canonical `HttpKernel` execution and HTTP UnitOfWork begin.

Correct the applicable PHP configuration, reload the affected host or worker processes when required, and verify the effective setting under the actual HTTP SAPI before retrying the request.

Unexpected PSR factory, stream-construction, or incompatible request-mutation failures are infrastructure failures and produce the fixed consumer HTTP `500` response. They do not establish native transport readiness failure or invalid client input.

See [HTTP transport readiness failures](#http-transport-readiness-failures) for troubleshooting.

Forwarded proxy headers are not trusted automatically for scheme, authority, or client identity. Trusted-proxy interpretation remains owned by the existing HTTP runtime and its configured transport policy.

The HTTP server and PHP SAPI own transport framing and server-level request handling.

### Request body parsing

Native PHP POST data reading is intentionally disabled so that the canonical HTTP middleware pipeline owns request-body admission and decoding.

Application actions consume accepted parsed data through PSR-7 `ServerRequestInterface::getParsedBody()`, not through `$_POST` or native PHP request-body parsing functions.

`RequestBodySizeLimitMiddleware` performs unconditional request-body size admission using the effective `http.request.max_body_bytes` setting.

`JsonBodyParserMiddleware` independently handles eligible JSON media types. JSON parsing is enabled by default through the HTTP package configuration.

`FormBodyParserMiddleware` independently handles `application/x-www-form-urlencoded` requests after JSON parsing. It accepts the media type case-insensitively, with no parameters or exactly one supported UTF-8 charset parameter.

The HTTP package disables URL-encoded form parsing by default. The shipped Web target explicitly enables it, while the shipped API target retains the package-default disabled policy.

#### Target-local form-parser configuration

The shipped Web target configuration is:

```text
apps/web/config/http.php
```

Its effective target-local override is:

```php
return [
    'factory' => 'nyholm',
    'request' => [
        'form' => [
            'enabled' => true,
        ],
    ],
];
```

This file returns the `http` subtree only.

The Web target retains the existing explicit PSR-17 factory selection and enables only the form-parser feature. The shared request-body byte budget and form-parser field-count and depth defaults remain owned by the HTTP package.

Form parsing may be enabled independently for another target through its own target-local HTTP configuration. Enabling form parsing does not require disabling JSON parsing or enabling CORS.

After changing target-local configuration, run the applicable preparation workflow before executing the target.

#### HTML form submission

A standard HTML POST form can submit URL-encoded fields without native PHP POST parsing:

```html
<form method="post" action="/profile" enctype="application/x-www-form-urlencoded" accept-charset="UTF-8">
    <label>
        Display name
        <input type="text" name="user[name]">
    </label>

    <label>
        <input type="checkbox" name="tags[]" value="php">
        PHP
    </label>

    <label>
        <input type="checkbox" name="tags[]" value="http">
        HTTP
    </label>

    <button type="submit">Submit</button>
</form>
```

The example requires an application-owned route accepting `POST /profile` and an explicitly admitted action. It does not represent an additional route shipped by the Skeleton.

#### Accessing parsed form data

An application-owned action can receive the current PSR-7 request through the canonical HttpApp argument resolver when request argument injection is enabled:

```php
use Psr\Http\Message\ServerRequestInterface;

final class ProfileAction
{
    public function __invoke(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return [
            'received' => \is_array($body),
        ];
    }
}
```

Request injection uses the exact `ServerRequestInterface` parameter type and the effective `http_app.arguments.allow_request` setting.

The action must be registered through the canonical application action-service admission mechanism.

For an accepted request body such as:

```text
user[name]=Coretsia&tags[]=php&tags[]=http
```

The parsed representation is:

```php
[
    'user' => [
        'name' => 'Coretsia',
    ],
    'tags' => ['php', 'http'],
]
```

Named nested fields, explicit numeric indexes, and terminal anonymous append notation are supported. Anonymous append notation is not supported in non-terminal bracket positions.

Decoded field values remain strings. Percent escapes are validated and decoded exactly once; names and values must contain valid UTF-8 without NUL bytes.

Duplicate scalar fields, duplicate explicit assignments, malformed encodings, unsupported nesting, and ambiguous or conflicting field paths are rejected rather than silently overwritten or truncated.

#### Request-body limits and errors

The applicable HTTP package defaults are:

| Configuration key              | Default   | Allowed range |
|--------------------------------|-----------|---------------|
| `http.request.max_body_bytes`  | `1048576` | `1..16777216` |
| `http.request.form.max_fields` | `1024`    | `1..4096`     |
| `http.request.form.max_depth`  | `16`      | `1..32`       |

The shared byte budget applies to request-body admission and both body parsers.

The form field-count limit counts submitted field pairs before insertion. The form depth limit counts bracket segments after the top-level field name.

Decoded field names are limited to 256 bytes. Explicit numeric indexes and terminal automatic indexes are limited to `0..4095`.

Invalid URL-encoded form data uses the canonical HTTP `400` error mapping through `BadFormException`. Oversized request bodies use the existing HTTP `413` mapping through `BodyTooLargeException`.

The shipped Errors and Problem Details integration owns canonical normalization and HTTP error rendering. The parsers do not construct local error responses.

Accepted raw PSR-7 body data remains available after successful JSON or URL-encoded form parsing through `ServerRequestInterface::getBody()`.

#### Multipart and application security

`multipart/form-data` is not automatically parsed.

Uploaded files require a separate bounded multipart implementation and explicit uploaded-file normalization policy.

Do not enable native PHP POST data reading as a workaround for missing multipart support. Doing so violates classic SAPI transport readiness and prevents canonical request execution.

Body parsing establishes only an accepted decoded representation. It does not replace application-level validation, authentication, authorization, or CSRF protection.

The canonical body-admission and parsing contracts are defined in the [HTTP Middleware Wiring SSoT](https://github.com/coretsia/monorepo/blob/main/docs/ssot/http-middleware-wiring.md).

## Troubleshooting

### Dependency installation and module selection

A Composer package being installed does not automatically enable its runtime module.

When a selected module is unavailable, verify:

1. The corresponding package is installed.
2. The effective target preset and `moduleOverrides` select the required module.
3. The required transitive module dependencies are installed and available.
4. The application has been explicitly synchronized through the project-owned DependencySync operations where installation changes are required.

Module exclusion failures are distinct from application provider registration failures.

Do not attempt to fix a missing application provider by introducing duplicate module requirements or changing Composer metadata.

### HTTP factory failures

A missing selected PSR-7/17 implementation indicates that the configured implementation is unavailable in the installed Composer dependency graph.

For the shipped configuration, verify the Skeleton Composer requirements and the effective target-local factory selection.

For an alternative built-in implementation, verify the corresponding Composer dependency and consistent factory selection across all affected HTTP targets.

An external selection requires compatible application-owned declarative bindings for all required factory interfaces.

A factory selection mismatch indicates that the effective bindings do not satisfy the selected implementation contract.

Correct the effective configuration or bindings before explicitly preparing the affected targets again.

Unexpected factory construction or infrastructure failures must not be treated as proof that a concrete implementation package is missing.

See [HTTP factory configuration](#http-factory-configuration) for supported implementations and replacement requirements.

### Kernel artifacts and startup configuration

Missing, invalid, or mismatched Kernel generations are runtime artifact readiness failures.

Bootstrap Phase A configuration resolution failures are a separate startup failure category. They must not be diagnosed as missing artifact generations.

When startup reports invalid bootstrap configuration:

1. Inspect the effective `config/app.php` and permitted bootstrap environment inputs.
2. Correct the invalid source value or precedence conflict.
3. Re-run the applicable preparation workflow.

An unexpected infrastructure failure while loading package seed configuration or resolving package installation paths is not a reason to edit artifact locations manually.

The application must not fall back to a previously prepared artifact root when the currently configured location is unavailable.

### Application provider and container graph failures

Application provider admission and runtime module selection are separate concerns.

For an application composition failure, check:

- `apps/providers.php` exists and returns a valid canonical target-keyed declaration.
- Provider classes belonging to the selected target are available through Composer autoloading.
- Provider identities are not duplicated within the selected declaration.
- Required service bindings are contributed through the canonical declarative container definitions.
- Actual service references and required-service contracts are satisfied.

Invalid declarations, unavailable selected-target providers, duplicate provider identities, and incomplete service graphs have distinct canonical validation boundaries.

Composer PSR-4 registration alone does not admit a class into the Kernel provider plan.

Do not resolve missing application service dependencies by adding duplicated runtime module declarations or changing DependencySync-owned Composer metadata.

### Routing and HttpApp readiness

Routing source validation and Routing artifact readiness are independent of HTTP factory implementation availability.

An empty source route table is valid for a general application. Successful route validation does not independently prove that an HTTP application action is registered or dispatchable.

The shipped Skeleton has a separate home-route acceptance contract: both Web and API declare `GET /` through the application-owned route provider.

If the shipped home route is missing, check the selected target's application provider declaration, `HomeServiceProvider`, route-provider registration, and the effective source configuration.

An unavailable or invalid Routing artifact is a runtime preparation failure. Re-run the applicable preparation workflow after correcting the source or configuration problem.

### HTTP startup status

The classic HTTP bootstrap uses bounded, safe failure responses.

The main startup status categories are:

- HTTP 400 for explicitly classified invalid client transport input.
- HTTP 503 for unavailable runtime dependencies, invalid effective factory readiness, unavailable or invalid artifacts, invalid bootstrap configuration, and selected runtime readiness failures.
- HTTP 500 for unexpected infrastructure failures outside explicitly classified readiness boundaries.

These startup responses are distinct from canonical application execution errors.

Application errors are handled by the existing Errors and Problem Details runtime modules through the canonical HTTP pipeline. Successfully adapted ordinary errors use the selected enabled JSON or HTML representation, or a status-only response when both ordinary renderers are disabled. The fixed emergency JSON response remains part of the canonical runtime error-boundary failure policy.

When Composer autoloading, runtime artifacts, or PSR-17 factories are unavailable, the shared bootstrap cannot rely on the normal HTTP runtime error pipeline. The application therefore retains its separate fixed native SAPI emergency response mechanism.

`StartupFailureResponder` owns this consumer-level presentation boundary. It selects its fixed HTML response with `Content-Type: text/html; charset=utf-8` for the Web target and its fixed JSON response with `Content-Type: application/json` for the API target.

Startup failure presentation is independent of `problem_details` renderer and metric configuration, HTTP content negotiation, and the canonical response-format context preference. It does not invoke Problem Details renderers or initiate another canonical error normalization and reporting pass.

A correctly prepared shipped application must execute its application-owned home route and return HTTP 200.

### HTTP transport readiness failures

A fixed Skeleton startup response with reason `http-transport-not-ready` and HTTP status `503` indicates that classic SAPI request-body readiness has not been established.

Verify the effective `enable_post_data_reading` setting under the actual HTTP SAPI serving the affected target. A successful CLI configuration check alone does not establish Apache, CGI, FastCGI, or PHP-FPM readiness.

Check the applicable deployment configuration:

- Apache mod_php module availability, selected PHP handler, and effective virtual-host or directory configuration.
- The PHP-FPM pool actually serving the affected Web or API target and its administrative PHP settings.
- Effective FastCGI parameters and applicable per-directory PHP configuration.
- Required configuration cache expiration, PHP-FPM reload, or HTTP host restart.

An Apache-generated HTTP `500` caused by insufficient override permissions or an unsupported PHP configuration directive occurs before the Skeleton front controller executes. It is distinct from the canonical Skeleton HTTP `503` transport-readiness response.

Unexpected PSR factory and request-construction infrastructure failures retain the separate consumer HTTP `500` classification.

Use administrator-controlled diagnostics and protected server-side configuration inspection. Do not expose public `phpinfo()` pages, arbitrary runtime-configuration inspection endpoints, or unredacted startup diagnostics.

Apply the configuration mechanism appropriate to the deployed PHP handler, as described in [Classic SAPI request transport](#classic-sapi-request-transport).

### DependencySync recovery

DependencySync retains its existing recovery receipt and recovery-required contracts.

A Composer effect or fresh-process verification failure may require operator-owned recovery while preserving the corresponding recovery evidence.

Do not delete recovery receipts, rewrite managed Composer state, or remove the synchronization lock as a routine recovery procedure.

There is no automated DependencySync recovery command.

Read-only plan and review operations do not perform recovery-directory cleanup. Recovery evidence must remain available whenever the canonical operation contract requires it.

Use the canonical installation and artifact preparation procedures rather than manually editing generated state or attempting to reconstruct recovery evidence.

See Application Dependency Sync SSoT for the normative ownership, verification, and recovery contracts.

### Extending application composition

Extend the existing target-scoped application providers. Application-specific actions and routes belong to the Skeleton project; they do not require a separate Composer package or Framework package metadata changes.

#### Registering HTTP actions and routes

Create an invokable application-owned action with a stable logical service identifier. Register it through an existing application composition root:

```php
$definitions
    ->classService(
        id: MyAction::ID,
        class: MyAction::class,
        shared: true,
    )
    ->tag(
        tag: ReservedTags::HTTP_APP_ACTION,
        serviceId: MyAction::ID,
        priority: 0,
        meta: [],
    );
```

Implement `RouteProviderInterface` and expose route definitions through `routes()`:

```php
new RouteDefinition(
    name: 'example',
    methods: ['GET'],
    pathTemplate: '/example',
    handler: MyAction::ID,
);
```

Register the route provider as a declarative service and admit it through the canonical Routing route-provider tag.

The route's `handler` must use the same logical identifier as the registered action.

The canonical `ReservedTags::HTTP_APP_ACTION` tag explicitly admits the action. Multiple routes may reference the same admitted service.

The Foundation container owns service construction, dependency injection, and invokable action resolution.

Routing owns route validation, compilation, publication, and matching. HttpApp owns action admission and invocation.

Explicitly tagged action services are the sole action admission mechanism.

## Runtime diagnostics

The Skeleton does not implement a separate logger, error handler, or exception mapper. These concerns belong to their enabled Coretsia runtime modules. With the default Logging `stream` driver, eligible PSR-3 records are written to STDERR independently of CLI command output on STDOUT and command exit codes.

## Security / Redaction

Never commit credentials, tokens, or private deployment values to `.env.example` or configuration files under `config/` and `apps/*/config/`.

`platform.redaction` supplies the shared sensitive-data redaction and sensitive-key classification ports; `platform/logging` owns its strict sink-field admission and mandatory whole-record redaction. The Skeleton does not define a separate redaction policy, classifier, or logging redaction-disable switch.

For documentation and guides, see [coretsia.dev](https://coretsia.dev/).

## Version control

The project `.gitignore` excludes local environment files, generated dependencies under `vendor/`, and mutable runtime contents under `var/`.

Keep `.env.example`, tracked `.gitkeep` files, and `composer.lock` under version control.
