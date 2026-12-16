<?php

declare(strict_types=1);

/*
 * Coretsia Framework (Monorepo)
 *
 * Project: Coretsia Framework (Monorepo)
 * Authors: Vladyslav Mudrichenko and contributors
 * Copyright (c) 2026 Vladyslav Mudrichenko
 *
 * SPDX-FileCopyrightText: 2026 Vladyslav Mudrichenko
 * SPDX-License-Identifier: Apache-2.0
 *
 * For contributors list, see git history.
 * See LICENSE and NOTICE in the project root for full license information.
 */

namespace Coretsia\Tools\Tests\Contract;

use App\Bootstrap\SapiTransport;
use App\Home\Http\Action\HomeAction;
use App\Home\Provider\HomeServiceProvider;
use App\Home\Routing\HomeRouteProvider;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Platform\Cli\Workflow\WorkflowSchema;
use Coretsia\Tools\Tests\Contract\Support\ToolContractTestCase;
use JsonException;
use RuntimeException;

final class SkeletonHttpEntrypointsContractTest extends ToolContractTestCase
{
    private const string SKELETON = 'packages/applications/skeleton';

    private const array UNCHANGED_BASELINE_HASHES = [
        'tools/gates/no_skeleton_http_default_gate.php' => 'f3e9047c3cd37c41526efa7713a917326562cb64de790468ee950e34b211bcfe',
        'packages/platform/cli/config/cli.php' => '853f8ab3972288c2d7341dbb77831d6cacc5bb3791b1ceee1981b2b22e30e6e2',
        'packages/platform/cli/config/rules.php' => '9d2715ed799380fd1b06845bc4252218c2174bb896bd0fee8bf592f99c42c7b3',
        'packages/platform/cli/src/Workflow/WorkflowSchema.php' => '842eafd626d66602ed9580493f1b903c11bbf7bff515eed366a34c2dde35cc5d',
        'packages/platform/cli/src/Workflow/WorkflowCatalog.php' => 'd68437656c9b15c90e1a246cbe83ba066961698699aaa00bdf94944fe3810065',
        'packages/platform/cli/src/Workflow/WorkflowRunner.php' => '16c495747278f31b1bd82e7160a0fc90d8884e1abe7ca510b43c7f1e8d938ed1',
        'packages/platform/cli/src/Workflow/WorkflowStepInputFactory.php' => 'c6dbc3dbb88bcaa39b5bbce42a4a604e624f44d027ee0dc63d449e4f3419362b',
        'packages/platform/cli/src/Command/WorkflowListCommand.php' => 'd18c79b48115ee70e9a726e1f45a4e5f6569862cf662113000e2f7817c60ad19',
        'packages/platform/cli/src/Command/WorkflowRunCommand.php' => '1af4e36f112c49cf2488158d42ebe00fabf1dc70a7d5d75e30719c5362ac2af7',
    ];

    public function testWebAndApiFrontControllersDeclareOnlyTheirCanonicalTargetAndApplicationRoot(): void
    {
        $webPath = $this->skeletonPath('apps/web/public/index.php');
        $apiPath = $this->skeletonPath('apps/api/public/index.php');
        $bootstrapPath = $this->skeletonPath('bootstrap/HttpFrontController.php');
        $web = $this->read($webPath);
        $api = $this->read($apiPath);
        $bootstrap = $this->read($bootstrapPath);

        self::assertSame(1, preg_match_all('/HttpFrontController::run\s*\(/', $web));
        self::assertSame(1, preg_match_all('/HttpFrontController::run\s*\(/', $api));
        self::assertStringContainsString('$applicationRoot = \dirname(__DIR__, 3);', $web);
        self::assertStringContainsString('$applicationRoot = \dirname(__DIR__, 3);', $api);
        self::assertStringContainsString(
            "require_once \$applicationRoot . '/bootstrap/HttpFrontController.php';",
            $web,
        );
        self::assertStringContainsString(
            "require_once \$applicationRoot . '/bootstrap/HttpFrontController.php';",
            $api,
        );
        self::assertStringContainsString("target: 'web'", $web);
        self::assertStringContainsString("target: 'api'", $api);
        self::assertStringNotContainsString("target: 'api'", $web);
        self::assertStringNotContainsString("target: 'web'", $api);
        self::assertStringContainsString('applicationRoot: $applicationRoot', $web);
        self::assertStringContainsString('applicationRoot: $applicationRoot', $api);

        foreach (['web' => $web, 'api' => $api] as $target => $frontController) {
            self::assertMatchesRegularExpression(
                '/HttpFrontController::run\s*\(\s*applicationRoot:\s*\$applicationRoot,\s*target:\s*\'' . $target . '\',\s*\);/',
                $frontController,
            );
            self::assertDoesNotMatchRegularExpression(
                '/artifactRoot|artifactsCacheDir|var[\\\\\/]cache/',
                $frontController,
            );
            self::assertDoesNotMatchRegularExpression(
                '/ArtifactRuntimeBooter|ArtifactRuntimeInputResolver|SapiTransport|http_response_code|header\s*\(/',
                $frontController,
            );
            self::assertSame(2, preg_match_all('/\b(?:applicationRoot|target):\s*[^,\n]+/', $frontController));
            self::assertSame(1, preg_match_all('/HttpFrontController::run\s*\(/', $frontController));
        }

        self::assertFileExists($bootstrapPath);
        self::assertStringNotContainsString('/public/', str_replace('\\', '/', $bootstrapPath));
        self::assertSame(
            1,
            preg_match_all(
                '/public static function run\(string \$applicationRoot, string \$target\): void/',
                $bootstrap,
            ),
        );
        self::assertStringContainsString('final class HttpFrontController', $bootstrap);
        self::assertStringNotContainsString('function run(string $applicationRoot, string $target,', $bootstrap);
    }

    public function testSharedBootstrapUsesOnlyThePublicConfiguredRuntimeInputFacadeAndCanonicalBooter(): void
    {
        $bootstrap = $this->read($this->skeletonPath('bootstrap/HttpFrontController.php'));

        self::assertStringContainsString('use Coretsia\\Kernel\\Boot\\ArtifactRuntimeInputResolver;', $bootstrap);
        self::assertStringContainsString('new ArtifactRuntimeInputResolver()->resolve(', $bootstrap);
        self::assertStringContainsString('new ArtifactRuntimeBooter()->boot($runtimeInput)', $bootstrap);
        self::assertSame(1, substr_count($bootstrap, 'new ArtifactRuntimeInputResolver()->resolve('));
        self::assertSame(1, substr_count($bootstrap, 'new ArtifactRuntimeBooter()->boot('));
        self::assertMatchesRegularExpression(
            '/\$runtimeInput\s*=\s*new ArtifactRuntimeInputResolver\(\)->resolve\(/',
            $bootstrap,
        );
        self::assertStringContainsString('applicationRoot: $applicationRoot', $bootstrap);
        self::assertStringContainsString('appTarget: AppTarget::from($target)', $bootstrap);

        foreach (
            [
                'BootstrapConfigResolver',
                'BootstrapSourceResolver',
                'BootstrapOverridesLoader',
                'BootstrapArtifactsCacheDir',
                'DotenvLoader',
                'EnvRepositoryBuilder',
                'ArtifactPathResolver',
                'KernelOpsHostSeedConfigLoader',
                'ComposerPackageInstallPathResolver',
                'ConfigKernel',
                'ApplicationConfigLoader',
                'ArtifactCompiler',
                'CacheVerifier',
                'KernelOpsHostBooter',
                'KernelOpsFacade',
                'DependencySync',
                'UnitOfWork',
                'proc_open',
                'shell_exec',
                'exec(',
                'composer',
            ] as $forbidden
        ) {
            self::assertStringNotContainsString($forbidden, $bootstrap, $forbidden);
        }

        self::assertStringNotContainsString('artifactsCacheDir', $bootstrap);
        self::assertStringNotContainsString('artifactRoot', $bootstrap);
        self::assertStringNotContainsString("'var/cache'", $bootstrap);
        self::assertStringNotContainsString('ConfigKernel::', $bootstrap);
        self::assertStringNotContainsString('file_get_contents(', $bootstrap);
        self::assertStringNotContainsString('parse_ini_file(', $bootstrap);
        self::assertStringNotContainsString('getenv(', $bootstrap);
        self::assertStringNotContainsString('$_ENV', $bootstrap);
    }

    public function testConsumerComposerScriptsAndRuntimeDependencyBoundariesRemainCanonical(): void
    {
        $skeletonManifest = $this->readJson($this->skeletonPath('composer.json'));
        $scripts = $skeletonManifest['scripts'] ?? null;

        self::assertIsArray($scripts);
        self::assertSame(['serve', 'smoke:http'], array_keys($scripts));
        self::assertSame(
            [
                'Composer\\Config::disableProcessTimeout',
                '@php bin/serve.php',
            ],
            $scripts['serve'] ?? null,
        );
        self::assertSame('@php bin/smoke-http.php', $scripts['smoke:http'] ?? null);
        self::assertSame(['App\\' => 'src/'], $skeletonManifest['autoload']['psr-4'] ?? null);
        self::assertSame('^1.8', $skeletonManifest['require']['nyholm/psr7'] ?? null);
        self::assertArrayNotHasKey('require-dev', $skeletonManifest);
        self::assertArrayNotHasKey('repositories', $skeletonManifest);
        self::assertArrayNotHasKey('extra', $skeletonManifest);
        self::assertArrayNotHasKey('process-timeout', $skeletonManifest['config'] ?? []);
        self::assertStringNotContainsString(
            'COMPOSER_PROCESS_TIMEOUT',
            $this->read($this->skeletonPath('bin/serve.php')),
        );
        self::assertStringNotContainsString('process-timeout', json_encode($scripts, JSON_THROW_ON_ERROR));

        $framework = $this->readJson($this->repoRoot() . '/packages/framework/composer.json');
        $http = $this->readJson($this->repoRoot() . '/packages/platform/http/composer.json');
        $concreteImplementations = [
            'nyholm/psr7',
            'guzzlehttp/psr7',
            'laminas/laminas-diactoros',
            'slim/psr7',
        ];

        foreach ($concreteImplementations as $package) {
            self::assertArrayNotHasKey($package, $framework['require'] ?? []);
            self::assertArrayNotHasKey($package, $http['require'] ?? []);
        }

        self::assertFileDoesNotExist($this->skeletonPath('config/http.php'));
        $httpDefaults = require $this->repoRoot() . '/packages/platform/http/config/http.php';
        self::assertSame('external', $httpDefaults['factory']);
        self::assertSame([
            'factory' => 'nyholm',
            'request' => [
                'form' => [
                    'enabled' => true,
                ],
            ],
        ], require $this->skeletonPath('apps/web/config/http.php'));
        self::assertSame(['factory' => 'nyholm'], require $this->skeletonPath('apps/api/config/http.php'));
        self::assertSame(
            'f3e9047c3cd37c41526efa7713a917326562cb64de790468ee950e34b211bcfe',
            hash('sha256', $this->read($this->repoRoot() . '/tools/gates/no_skeleton_http_default_gate.php')),
        );

        foreach (['require', 'require-dev'] as $section) {
            foreach (($skeletonManifest[$section] ?? []) as $package => $_constraint) {
                self::assertStringNotContainsString('devtools-internal-toolkit', (string) $package);
                self::assertStringNotContainsString('phpunit', (string) $package);
                self::assertStringNotContainsString('deptrac', (string) $package);
                self::assertStringNotContainsString('easy-coding-standard', (string) $package);
            }
        }
    }

    public function testApplicationProviderCompositionAndHomeActionUseCanonicalDeclarativeContracts(): void
    {
        $providersPath = $this->skeletonPath('apps/providers.php');
        $providersSource = $this->read($providersPath);
        $providers = require $providersPath;
        $homeProvider = $this->read($this->skeletonPath('src/Home/Provider/HomeServiceProvider.php'));
        $homeAction = $this->read($this->skeletonPath('src/Home/Http/Action/HomeAction.php'));
        $routeProvider = $this->read($this->skeletonPath('src/Home/Routing/HomeRouteProvider.php'));
        $composer = $this->readJson($this->skeletonPath('composer.json'));
        $bootstrapConfig = require $this->skeletonPath('config/app.php');

        self::assertSame(
            [
                AppTarget::Web->value => ['App\\Home\\Provider\\HomeServiceProvider'],
                AppTarget::Api->value => ['App\\Home\\Provider\\HomeServiceProvider'],
            ],
            $providers,
        );
        self::assertArrayNotHasKey(AppTarget::Console->value, $providers);
        self::assertArrayNotHasKey(AppTarget::Worker->value, $providers);
        self::assertStringContainsString('AppTarget::Web->value', $providersSource);
        self::assertStringContainsString('AppTarget::Api->value', $providersSource);
        self::assertStringNotContainsString('application.requires', $providersSource);
        self::assertStringNotContainsString('requiredModules', $providersSource);
        self::assertStringNotContainsString('moduleOverrides', $providersSource);
        self::assertStringNotContainsString('ProviderRegistry', $providersSource);
        self::assertStringNotContainsString('Registrar', $providersSource);

        self::assertStringContainsString('implements ContainerDefinitionProviderInterface', $homeProvider);
        self::assertStringContainsString('->classService(', $homeProvider);
        self::assertStringContainsString('id: HomeAction::ID', $homeProvider);
        self::assertStringContainsString('tag: ReservedTags::HTTP_APP_ACTION', $homeProvider);
        self::assertStringContainsString('serviceId: HomeAction::ID', $homeProvider);
        self::assertStringContainsString('shared: true', $homeProvider);
        self::assertStringContainsString('->classService(', $homeProvider);
        self::assertStringContainsString('->tag(', $homeProvider);
        self::assertStringContainsString('ReservedTags::ROUTING_ROUTE_PROVIDER', $homeProvider);
        self::assertStringNotContainsString('http_app.handlers', $homeProvider);
        self::assertStringNotContainsString('action_id', $homeProvider);
        self::assertStringNotContainsString('service_id', $homeProvider);
        self::assertStringNotContainsString('ModuleId', $homeProvider);
        self::assertStringNotContainsString('requiredModules', $homeProvider);

        self::assertSame(1, preg_match_all('/public const string ID\s*=\s*[\'\"]home[\'\"]\s*;/', $homeAction));
        self::assertStringContainsString('handler: HomeAction::ID', $routeProvider);
        self::assertStringNotContainsString('http_app.handlers', $routeProvider);
        self::assertStringNotContainsString('http_app.handlers', $providersSource);
        self::assertArrayNotHasKey('extra', $composer);
        self::assertIsArray($bootstrapConfig);
        self::assertArrayNotHasKey('application', $bootstrapConfig);
        self::assertArrayNotHasKey('providers', $bootstrapConfig);
        self::assertFileDoesNotExist($this->skeletonPath('apps/web/config/http_app.php'));
        self::assertFileDoesNotExist($this->skeletonPath('apps/api/config/http_app.php'));
        self::assertFileDoesNotExist($this->skeletonPath('apps/web/config/kernel.php'));
        self::assertFileDoesNotExist($this->skeletonPath('apps/api/config/kernel.php'));
        self::assertStringNotContainsString(
            'application.providers',
            $this->read($this->skeletonPath('config/app.php')),
        );
        foreach (
            [
                'src/Home/Http/Action/HomeAction.php',
                'src/Home/Routing/HomeRouteProvider.php',
                'src/Home/Provider/HomeServiceProvider.php',
            ] as $path
        ) {
            require_once $this->skeletonPath($path);
        }
        $provider = new HomeServiceProvider();
        self::assertInstanceOf(ContainerDefinitionProviderInterface::class, $provider);
        $builder = new ContainerDefinitionBuilder();
        $provider->define($builder, new ContainerDefinitionContext([]));
        $descriptors = $builder->build()->toDescriptorStream();
        $actionId = HomeAction::ID;
        $routeId = HomeRouteProvider::class;
        self::assertSame('home', $actionId);
        $services = [];
        $tags = [];
        foreach ($descriptors as $descriptor) {
            if ($descriptor['kind'] === 'service.class') {
                $services[$descriptor['id']] = $descriptor;
            } elseif ($descriptor['kind'] === 'tag') {
                $tags[$descriptor['tag']][] = $descriptor;
            }
        }
        self::assertSame([$actionId, $routeId], array_keys($services));
        self::assertSame(HomeAction::class, $services[$actionId]['class']);
        self::assertTrue($services[$actionId]['shared']);
        self::assertSame($routeId, $services[$routeId]['class']);
        foreach (
            [
                ReservedTags::HTTP_APP_ACTION => $actionId,
                ReservedTags::ROUTING_ROUTE_PROVIDER => $routeId,
            ] as $tag => $id
        ) {
            self::assertCount(1, $tags[$tag]);
            self::assertSame($id, $tags[$tag][0]['serviceId']);
            self::assertSame(0, $tags[$tag][0]['priority']);
            self::assertSame([], $tags[$tag][0]['meta']);
        }
        $routes = new HomeRouteProvider()->routes();
        self::assertCount(1, $routes);
        self::assertSame($actionId, $routes[0]->handler());
        self::assertSame(['GET'], $routes[0]->methods());
        self::assertSame('/', $routes[0]->pathTemplate());

        foreach (['console', 'worker'] as $target) {
            self::assertFileDoesNotExist($this->skeletonPath('apps/' . $target . '/config/kernel.php'));
        }
        foreach (
            [
                'config',
                'apps/web/config',
                'apps/api/config',
                'apps/console/config',
                'apps/worker/config',
            ] as $directory
        ) {
            foreach (glob($this->skeletonPath($directory) . '/*.php') ?: [] as $file) {
                $configuration = require $file;
                self::assertIsArray($configuration);
                self::assertArrayNotHasKey('providers', $configuration);
                self::assertArrayNotHasKey('requiredModules', $configuration);
                self::assertArrayNotHasKey('application', $configuration);
                self::assertArrayNotHasKey('handlers', $configuration);
                self::assertStringNotContainsString('HomeServiceProvider', $this->read($file));
            }
        }
    }

    public function testConsolePreparationWorkflowsAreTheExactTargetLocalCliSubtree(): void
    {
        $path = $this->skeletonPath('apps/console/config/cli.php');
        $source = $this->read($path);
        $configuration = require $path;
        $definitions = $configuration['workflows']['definitions'] ?? null;

        self::assertIsArray($configuration);
        self::assertArrayNotHasKey('cli', $configuration);
        self::assertSame(['workflows'], array_keys($configuration));
        self::assertIsArray($definitions);
        self::assertSame(['prepare-web', 'prepare-api'], array_keys($definitions));

        $expected = [];

        foreach (['web', 'api'] as $target) {
            $expected['prepare-' . $target] = [
                'summary' => 'Prepare the ' . $target . ' target.',
                'steps' => [
                    [
                        'command' => 'config:compile',
                        'arguments' => [],
                        'options' => ['target' => $target],
                    ],
                    [
                        'command' => 'routes:validate',
                        'arguments' => [],
                        'options' => ['app' => $target],
                    ],
                    [
                        'command' => 'routes:compile',
                        'arguments' => [],
                        'options' => ['app' => $target],
                    ],
                    [
                        'command' => 'cache:verify',
                        'arguments' => [],
                        'options' => ['target' => $target],
                    ],
                ],
            ];
        }

        self::assertSame($expected, $definitions);

        $normalized = new WorkflowSchema()->normalize($definitions);
        self::assertSame(['prepare-api', 'prepare-web'], array_keys($normalized));

        foreach (['web', 'api'] as $target) {
            $workflow = $normalized['prepare-' . $target];
            self::assertCount(4, $workflow->steps());
            self::assertSame(
                ['config:compile', 'routes:validate', 'routes:compile', 'cache:verify'],
                array_map(static fn ($step): string => $step->command(), $workflow->steps()),
            );
            self::assertSame(
                [[], [], [], []],
                array_map(static fn ($step): array => $step->arguments(), $workflow->steps()),
            );
            self::assertSame(
                [
                    ['target' => $target],
                    ['app' => $target],
                    ['app' => $target],
                    ['target' => $target],
                ],
                array_map(static fn ($step): array => $step->options(), $workflow->steps()),
            );
        }

        self::assertStringNotContainsString('dependency-sync', $source);
        self::assertStringNotContainsString('composer ', $source);
        self::assertStringNotContainsString('workflow:run', $source);
        self::assertStringNotContainsString('nested', $source);
        foreach (
            [
                'config/cli.php',
                'apps/web/config/cli.php',
                'apps/api/config/cli.php',
                'apps/worker/config/cli.php',
            ] as $relativePath
        ) {
            self::assertFileDoesNotExist($this->skeletonPath($relativePath));
        }

        $containsPreparationWorkflow = static function (array $configuration) use (
            &$containsPreparationWorkflow,
        ): bool {
            foreach ($configuration as $key => $value) {
                if (
                    is_string($key)
                    && in_array($key, ['prepare-web', 'prepare-api'], true)
                ) {
                    return true;
                }

                if (is_array($value) && $containsPreparationWorkflow($value)) {
                    return true;
                }
            }

            return false;
        };

        foreach (
            [
                'config',
                'apps/web/config',
                'apps/api/config',
                'apps/console/config',
                'apps/worker/config',
            ] as $directory
        ) {
            foreach (glob($this->skeletonPath($directory) . '/*.php') ?: [] as $file) {
                if (realpath($file) === realpath($path)) {
                    continue;
                }

                $otherConfiguration = require $file;
                self::assertIsArray($otherConfiguration, $file);
                self::assertFalse($containsPreparationWorkflow($otherConfiguration), $file);
            }
        }
        $defaults = require $this->repoRoot() . '/packages/platform/cli/config/cli.php';
        self::assertSame([], $defaults['workflows']['definitions']);

        foreach (
            [
                'tools/gates/no_skeleton_http_default_gate.php',
                'packages/platform/cli/config/cli.php',
                'packages/platform/cli/config/rules.php',
                'packages/platform/cli/src/Workflow/WorkflowSchema.php',
                'packages/platform/cli/src/Workflow/WorkflowCatalog.php',
                'packages/platform/cli/src/Workflow/WorkflowRunner.php',
                'packages/platform/cli/src/Workflow/WorkflowStepInputFactory.php',
                'packages/platform/cli/src/Command/WorkflowListCommand.php',
                'packages/platform/cli/src/Command/WorkflowRunCommand.php',
            ] as $relativePath
        ) {
            self::assertSame(
                self::UNCHANGED_BASELINE_HASHES[$relativePath],
                hash('sha256', $this->read($this->repoRoot() . '/' . $relativePath)),
                $relativePath,
            );
        }

        $binDirectory = $this->skeletonPath('bin');
        $binFiles = array_values(
            array_filter(
                scandir($binDirectory) ?: [],
                static fn (string $name): bool => $name !== '.' && $name !== '..' && is_file(
                    $binDirectory . '/' . $name,
                ),
            ),
        );
        sort($binFiles, SORT_STRING);
        self::assertSame(['dependency-sync.php', 'serve.php', 'smoke-http.php'], $binFiles);
    }

    public function testHttpPackageOwnsFormParserDefaultsAndLimits(): void
    {
        $defaults = require $this->repoRoot() . '/packages/platform/http/config/http.php';
        $rules = require $this->repoRoot() . '/packages/platform/http/config/rules.php';

        self::assertSame('http', $rules['configRoot']);
        self::assertSame(1048576, $defaults['request']['max_body_bytes']);
        self::assertSame([
            'enabled' => false,
            'max_fields' => 1024,
            'max_depth' => 16,
        ], $defaults['request']['form']);

        $requestRules = $rules['keys']['request']['keys'];
        self::assertSame([
            'required' => true,
            'type' => 'int',
            'min' => 1,
            'max' => 16777216,
        ], $requestRules['max_body_bytes']);
        self::assertSame([
            'required' => true,
            'type' => 'map',
            'additionalKeys' => false,
            'keys' => [
                'enabled' => [
                    'required' => true,
                    'type' => 'bool',
                ],
                'max_fields' => [
                    'required' => true,
                    'type' => 'int',
                    'min' => 1,
                    'max' => 4096,
                ],
                'max_depth' => [
                    'required' => true,
                    'type' => 'int',
                    'min' => 1,
                    'max' => 32,
                ],
            ],
        ], $requestRules['form']);

        self::assertFileDoesNotExist($this->skeletonPath('config/http.php'));
    }

    public function testPublicHtaccessFilesPreserveCanonicalRewriteAndConditionalPhpReadiness(): void
    {
        $expected = <<<'HTACCESS'
        DirectoryIndex index.php

        AddDefaultCharset utf-8

        <IfModule php_module>
            php_flag enable_post_data_reading Off
        </IfModule>

        RewriteEngine On

        RewriteCond %{REQUEST_FILENAME} !-f
        RewriteCond %{REQUEST_FILENAME} !-d
        RewriteRule ^ index.php [L]
        HTACCESS;

        foreach (['web', 'api'] as $target) {
            $source = $this->read($this->skeletonPath('apps/' . $target . '/public/.htaccess'));

            self::assertSame($expected, rtrim($source, "\n"), $target);
            self::assertSame(1, substr_count($source, '<IfModule php_module>'), $target);
            self::assertSame(1, substr_count($source, 'php_flag enable_post_data_reading Off'), $target);
            self::assertSame(1, substr_count($source, '</IfModule>'), $target);
            self::assertDoesNotMatchRegularExpression('/<IfModule[^\n]*>.*<\/IfModule>/', $source);
            self::assertDoesNotMatchRegularExpression('/^[ \t]*php_value\b/m', $source);
        }
    }

    public function testReadmeDocumentsApacheAndFastCgiTransportReadinessConfiguration(): void
    {
        $readme = $this->read($this->skeletonPath('README.md'));

        self::assertStringContainsString('AllowOverride FileInfo Indexes Options', $readme);
        self::assertMatchesRegularExpression(
            '/\bAllowOverride FileInfo Indexes(?![ \t]+Options)\b/',
            $readme,
        );
        self::assertStringContainsString('AllowOverrideList', $readme);
        self::assertStringContainsString('<IfModule php_module>', $readme);
        self::assertStringContainsString('php_flag enable_post_data_reading Off', $readme);
        self::assertStringContainsString('FastCGI', $readme);
        self::assertStringContainsString('PHP-FPM', $readme);
        self::assertStringContainsString('.user.ini', $readme);
        self::assertStringContainsString('enable_post_data_reading = Off', $readme);
        self::assertStringContainsString('php_admin_flag[enable_post_data_reading] = off', $readme);
        self::assertStringContainsString(
            'fastcgi_param PHP_VALUE "enable_post_data_reading=0";',
            $readme,
        );
    }

    public function testSapiTransportPostDataReadingReadinessNormalizationFailsClosed(): void
    {
        require_once $this->skeletonPath('bootstrap/SapiTransport.php');

        foreach (['', '0', 'off', 'false', 'no', 'OFF', 'Off', 'FALSE', 'FaLsE', 'NO', 'No'] as $value) {
            self::assertTrue(SapiTransport::isPostDataReadingDisabled($value), var_export($value, true));
        }

        foreach (
            [
                false,
                '1',
                'on',
                'true',
                'yes',
                'ON',
                'TRUE',
                'YES',
                '2',
                '-1',
                '42',
                'unknown',
                'disabled',
                ' off ',
            ] as $value
        ) {
            self::assertFalse(SapiTransport::isPostDataReadingDisabled($value), var_export($value, true));
        }
    }

    public function testSapiTransportDoesNotModifyReadinessOrPerformApplicationBodyParsing(): void
    {
        $source = $this->read($this->skeletonPath('bootstrap/SapiTransport.php'));

        self::assertStringContainsString(
            "self::isPostDataReadingDisabled(\\ini_get('enable_post_data_reading'))",
            $source,
        );
        self::assertStringContainsString('SapiTransportException::notReady()', $source);

        $readiness = strpos($source, "ini_get('enable_post_data_reading')");
        $input = strpos($source, "fopen('php://input', 'rb')");

        self::assertIsInt($readiness);
        self::assertIsInt($input);
        self::assertTrue($readiness < $input);

        self::assertDoesNotMatchRegularExpression(
            '/\b(?:ini_set|ini_alter|ini_restore)\s*\(\s*[\'"]enable_post_data_reading[\'"]/i',
            $source,
        );

        foreach (
            [
                '$_POST',
                '$_FILES',
                '$_REQUEST',
                'withParsedBody(',
                'withUploadedFiles(',
                'parse_str(',
                'request_parse_body(',
                'urldecode(',
                'rawurldecode(',
            ] as $forbidden
        ) {
            self::assertStringNotContainsString($forbidden, $source, $forbidden);
        }

        self::assertStringContainsString('createStreamFromResource($resource)', $source);
        self::assertStringContainsString('withBody($stream)', $source);
    }

    public function testCanonicalApplicationAndHttpPackageBaselinesRemainUnchanged(): void
    {
        $this->assertFileExists($this->skeletonPath('apps/providers.php'));
        $this->assertFileExists($this->skeletonPath('bootstrap/HttpFrontController.php'));
        $this->assertFileExists($this->skeletonPath('bin/serve.php'));
        $this->assertFileExists($this->skeletonPath('bin/smoke-http.php'));

        foreach (
            [
                'packages/framework/composer.json',
                'packages/platform/http/composer.json',
            ] as $relativePath
        ) {
            $manifest = $this->readJson($this->repoRoot() . '/' . $relativePath);

            foreach (['nyholm/psr7', 'guzzlehttp/psr7', 'laminas/laminas-diactoros', 'slim/psr7'] as $package) {
                self::assertArrayNotHasKey($package, $manifest['require'] ?? []);
            }
        }

        self::assertFileDoesNotExist($this->skeletonPath('config/http.php'));
        self::assertFileDoesNotExist($this->skeletonPath('apps/web/config/http_app.php'));
        self::assertFileDoesNotExist($this->skeletonPath('apps/api/config/http_app.php'));

        $source = $this->read($this->skeletonPath('bootstrap/HttpFrontController.php'));
        self::assertStringNotContainsString('Routing\\Exception\\', $source);
        self::assertStringNotContainsString('ProblemDetailsJsonRenderer', $source);
        self::assertStringNotContainsString('ErrorHandlerInterface', $source);
        self::assertStringNotContainsString('HttpErrorHandlingMiddleware', $source);
        self::assertStringNotContainsString('UnitOfWork', $source);
        self::assertStringContainsString(
            'catch (RuntimeDriverConflictException|RuntimeDriverInvalidConfigException)',
            $source,
        );
        self::assertStringContainsString('reason: StartupFailureResponder::REASON_RUNTIME_DRIVER_INVALID', $source);
        self::assertStringNotContainsString('getMessage()', $source);
    }

    private function skeletonPath(string $relativePath): string
    {
        return $this->repoRoot() . '/' . self::SKELETON . '/' . ltrim($relativePath, '/');
    }

    private function read(string $path): string
    {
        $content = file_get_contents($path);

        if (!is_string($content)) {
            throw new RuntimeException('skeleton-http-contract-file-read-failed');
        }

        return str_replace("\r\n", "\n", $content);
    }

    /** @return array<string, mixed> */
    private function readJson(string $path): array
    {
        try {
            $decoded = json_decode($this->read($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('skeleton-http-contract-json-invalid', previous: $exception);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('skeleton-http-contract-json-invalid');
        }

        return $decoded;
    }
}
