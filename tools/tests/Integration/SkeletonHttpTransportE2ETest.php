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

namespace Coretsia\Tools\Tests\Integration;

use Coretsia\Foundation\Serialization\StableJsonEncoder;
use Coretsia\Kernel\DependencySync\Process\DependencySyncProcessRunner;
use Coretsia\Platform\Logging\Record\LogRecordPolicy;
use Coretsia\Tools\Tests\Integration\Support\SkeletonHttpConsumerFixture;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[Group('slow')]
final class SkeletonHttpTransportE2ETest extends TestCase
{
    private const string NYHOLM_PSR7_VERSION = SkeletonHttpConsumerFixture::DEFAULT_NYHOLM_VERSION;
    private const string GUZZLE_PSR7_VERSION = '3.7.0';
    private const string LAMINAS_DIACTOROS_VERSION = '3.10.2';
    private const string SLIM_PSR7_VERSION = '1.9.0';

    private const array IMPLEMENTATIONS = [
        'nyholm' => ['nyholm/psr7', self::NYHOLM_PSR7_VERSION, 'Nyholm\\Psr7\\Request'],
        'guzzlehttp' => ['guzzlehttp/psr7', self::GUZZLE_PSR7_VERSION, 'GuzzleHttp\\Psr7\\Request'],
        'laminas' => ['laminas/laminas-diactoros', self::LAMINAS_DIACTOROS_VERSION, 'Laminas\\Diactoros\\Request'],
        'slim' => ['slim/psr7', self::SLIM_PSR7_VERSION, 'Slim\\Psr7\\Request'],
    ];

    /** @var list<string> */
    private array $fixtures = [];
    private static ?string $initialFixtureLock = null;

    protected function tearDown(): void
    {
        foreach ($this->fixtures as $fixture) {
            SkeletonHttpConsumerFixture::remove($fixture);
        }

        $this->fixtures = [];
        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        SkeletonHttpConsumerFixture::removeTemplate();
        self::$initialFixtureLock = null;
        parent::tearDownAfterClass();
    }

    public function testShippedSkeletonRunsThroughInstalledConsumerWithNyholmDefault(): void
    {
        $root = $this->createConsumer();

        $this->assertInitialDependencySync($root);
        $this->assertShippedComposition($root);
        $this->prepare($root, 'web');
        $this->prepare($root, 'api');
        $this->assertConsumerCommands($root);
        $this->assertApplicationProviderComposition($root);

        $composerManifest = file_get_contents($root . '/composer.json');
        $composerLock = file_get_contents($root . '/composer.lock');
        self::assertIsString($composerManifest);
        self::assertIsString($composerLock);
        $webArtifacts = $this->artifactSnapshot($root, 'web');
        $apiArtifacts = $this->artifactSnapshot($root, 'api');

        $web = $this->request($root, 'web');
        self::assertSame(200, $web['status']);
        self::assertSame('text/html; charset=utf-8', $web['headers']['content-type'] ?? null);
        self::assertMatchesRegularExpression(
            '/\A<!DOCTYPE html>\s*<html lang="en">\s*<head>.*<\/head>\s*<body>.*<\/body>\s*<\/html>\s*\z/s',
            $web['body'],
        );
        self::assertStringContainsString('<h1>Hello <span>Coretsia</span>.</h1>', $web['body']);
        self::assertSame($web['body'], $this->request($root, 'web')['body']);

        $api = $this->request($root, 'api');
        self::assertSame(200, $api['status']);
        self::assertSame('application/json', $api['headers']['content-type'] ?? null);
        self::assertSame("{\"message\":\"Hello Coretsia\"}\n", $api['body']);

        $alive = $this->request($root, 'api', '/_alive');
        self::assertSame(200, $alive['status']);
        self::assertSame('ALIVE', $alive['body']);
        self::assertSame(404, $this->request($root, 'api', '/not-found')['status']);
        $method = $this->request($root, 'api', '/', 'PUT');
        self::assertSame(405, $method['status']);
        self::assertSame('GET', $method['headers']['allow'] ?? null);
        $head = $this->request($root, 'web', '/', 'HEAD');
        self::assertSame(405, $head['status']);
        self::assertSame('GET', $head['headers']['allow'] ?? null);
        self::assertSame('', $head['body']);

        $this->assertNoRuntimeDiagnostics($web);
        $this->assertNoRuntimeDiagnostics($api);
        self::assertSame($composerManifest, file_get_contents($root . '/composer.json'));
        self::assertSame($composerLock, file_get_contents($root . '/composer.lock'));
        self::assertSame($webArtifacts, $this->artifactSnapshot($root, 'web'));
        self::assertSame($apiArtifacts, $this->artifactSnapshot($root, 'api'));
        $this->assertNoRecoveryResidue($root);
    }

    public function testEnabledNativePostDataReadingProducesCanonicalTransportReadiness503(): void
    {
        $root = $this->createConsumer();
        $this->assertInitialDependencySync($root);
        $this->installTransportProbe($root, 'web', true);
        $this->installTransportProbe($root, 'api', true);

        foreach (['web', 'api'] as $target) {
            $path = $root . '/apps/' . $target . '/config/http.php';
            $configuration = SkeletonHttpConsumerFixture::readPhpArray($path);
            $configuration['cors'] = [
                'enabled' => true,
                'allowed_origins' => ['http://example.test'],
            ];
            $configuration['request']['form']['enabled'] = true;
            SkeletonHttpConsumerFixture::writePhpArray($path, $configuration);
        }

        $this->prepare($root, 'web', 3);
        $this->prepare($root, 'api', 3);

        $manifest = file_get_contents($root . '/composer.json');
        $lock = file_get_contents($root . '/composer.lock');
        self::assertIsString($manifest);
        self::assertIsString($lock);
        $webArtifacts = $this->artifactSnapshot($root, 'web');
        $apiArtifacts = $this->artifactSnapshot($root, 'api');
        $webConfiguration = file_get_contents($root . '/apps/web/config/http.php');
        $apiConfiguration = file_get_contents($root . '/apps/api/config/http.php');
        $providerDeclaration = file_get_contents($root . '/apps/providers.php');
        $dispatchMarker = $root . '/var/http-application-action-dispatched.marker';
        $unitOfWorkMarker = $root . '/var/http-unit-of-work-started.marker';
        $privateFormValue = 'private-readiness-form-value';

        foreach (['web', 'api'] as $target) {
            self::assertFileDoesNotExist($unitOfWorkMarker);
            $response = $this->request(
                $root,
                $target,
                '/transport/probe',
                'POST',
                [
                    'Origin' => 'http://example.test',
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'Content-Length' => (string) strlen('value=%GG' . $privateFormValue),
                    'X-Coretsia-Test-Dispatch-Marker' => $dispatchMarker,
                    'X-Private-Readiness-Header' => 'private-readiness-header-value',
                ],
                'value=%GG' . $privateFormValue,
                null,
                '1',
            );

            self::assertSame(503, $response['status']);
            self::assertSame(1, $response['status_line_count']);
            self::assertSame('no-store', $response['headers']['cache-control'] ?? null);
            self::assertArrayNotHasKey('access-control-allow-origin', $response['headers']);
            self::assertArrayNotHasKey('x-correlation-id', $response['headers']);
            self::assertArrayNotHasKey('x-request-id', $response['headers']);

            $responseHeaderValues = json_encode($response['header_values'], JSON_THROW_ON_ERROR);

            foreach (
                [
                    $privateFormValue,
                    'private-readiness-header-value',
                    'http://example.test',
                    $dispatchMarker,
                    'enable_post_data_reading=1',
                ] as $privateValue
            ) {
                self::assertStringNotContainsString($privateValue, $response['body']);
                self::assertStringNotContainsString($privateValue, $responseHeaderValues);
            }

            self::assertNoRuntimeDiagnostics($response);
            self::assertFileDoesNotExist($unitOfWorkMarker);

            if ($target === 'api') {
                self::assertSame('application/json', $response['headers']['content-type'] ?? null);
                $payload = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
                self::assertSame('http-transport-not-ready', $payload['reason'] ?? null);
                self::assertSame('HTTP transport not ready', $payload['heading'] ?? null);
                self::assertContains(
                    'Configure the PHP HTTP entrypoint with enable_post_data_reading=0 before accepting requests.',
                    $payload['guidance'] ?? [],
                );
            } else {
                self::assertSame('text/html; charset=utf-8', $response['headers']['content-type'] ?? null);
                self::assertStringContainsString('<h1>HTTP transport not ready</h1>', $response['body']);
                self::assertStringContainsString(
                    'Configure the PHP HTTP entrypoint with enable_post_data_reading=0 before accepting requests.',
                    $response['body'],
                );
            }

            $head = $this->request(
                $root,
                $target,
                '/transport/probe',
                'HEAD',
                ['Origin' => 'http://example.test'],
                '',
                null,
                '1',
            );
            self::assertSame(503, $head['status']);
            self::assertSame(1, $head['status_line_count']);
            self::assertSame('', $head['body']);
            self::assertSame('no-store', $head['headers']['cache-control'] ?? null);
            self::assertNoRuntimeDiagnostics($head);
            self::assertFileDoesNotExist($unitOfWorkMarker);

            $readyBody = 'value=ready';
            $ready = $this->request(
                $root,
                $target,
                '/transport/probe',
                'POST',
                [
                    'Origin' => 'http://example.test',
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'Content-Length' => (string) strlen($readyBody),
                ],
                $readyBody,
                null,
                '0',
            );
            $this->assertTransportBodyResponse($ready, $readyBody, ['value' => 'ready']);
            self::assertSame(
                'http://example.test',
                $ready['headers']['access-control-allow-origin'] ?? null,
            );
            self::assertFileExists($unitOfWorkMarker);
            self::assertTrue(unlink($unitOfWorkMarker));

            foreach (['off', 'FALSE', 'No'] as $disabledValue) {
                $normalized = $this->request($root, $target, '/', 'GET', [], '', null, $disabledValue);
                self::assertSame(
                    200,
                    $normalized['status'],
                    $target . ':' . $disabledValue . ': ' . $normalized['body'],
                );
                self::assertFileExists($unitOfWorkMarker);
                self::assertTrue(unlink($unitOfWorkMarker));
                self::assertNoRuntimeDiagnostics($normalized);
            }
        }

        self::assertFileDoesNotExist($dispatchMarker);
        self::assertSame($manifest, file_get_contents($root . '/composer.json'));
        self::assertSame($lock, file_get_contents($root . '/composer.lock'));
        self::assertSame($webConfiguration, file_get_contents($root . '/apps/web/config/http.php'));
        self::assertSame($apiConfiguration, file_get_contents($root . '/apps/api/config/http.php'));
        self::assertSame($providerDeclaration, file_get_contents($root . '/apps/providers.php'));
        self::assertSame($webArtifacts, $this->artifactSnapshot($root, 'web'));
        self::assertSame($apiArtifacts, $this->artifactSnapshot($root, 'api'));
        $this->assertNoRecoveryResidue($root);
    }

    public function testEverySupportedConcretePsrImplementationIsInstalledByComposerAndRunsTheShippedApplication(): void
    {
        $this->assertMonorepoProductionRequirementsRemainVendorIndependent();

        foreach (self::IMPLEMENTATIONS as $selection => [$package, $version, $factoryClass]) {
            $root = $this->createConsumer();
            $this->assertInitialDependencySync($root);

            if ($selection !== 'nyholm') {
                $this->replaceImplementation($root, $selection, $package, $version);
            }

            $this->configureResponseFinalization($root);
            $this->installTransportProbe($root);
            $apiHttpPath = $root . '/apps/api/config/http.php';
            $apiHttpConfiguration = SkeletonHttpConsumerFixture::readPhpArray($apiHttpPath);
            $apiHttpConfiguration['request']['form']['enabled'] = true;
            SkeletonHttpConsumerFixture::writePhpArray($apiHttpPath, $apiHttpConfiguration);
            $this->assertLockedPackageVersion($root, $package, $version);
            $this->prepare($root, 'web');
            $this->prepare($root, 'api', 3);

            $probe = $this->runConsumerPhp(
                $root,
                <<<'PHP'
                    $package = $argv[1];
                    $class = $argv[2];
                    $installed = \Composer\InstalledVersions::isInstalled($package);
                    $path = $installed ? \Composer\InstalledVersions::getInstallPath($package) : null;
                    $workingDirectory = getcwd();
                    $vendor = is_string($workingDirectory)
                        ? realpath($workingDirectory . DIRECTORY_SEPARATOR . 'vendor')
                        : false;
                    $realPath = is_string($path) ? realpath($path) : false;
                    $payload = [
                        'installed' => $installed,
                        'version' => $installed ? \Composer\InstalledVersions::getPrettyVersion($package) : null,
                        'factory' => class_exists($class),
                        'physical' => is_string($realPath) && is_dir($realPath),
                        'consumer' => is_string($vendor)
                            && is_string($realPath)
                            && str_starts_with($realPath, $vendor . DIRECTORY_SEPARATOR),
                        'implementations' => [
                            'nyholm' => \Composer\InstalledVersions::isInstalled('nyholm/psr7'),
                            'guzzlehttp' => \Composer\InstalledVersions::isInstalled('guzzlehttp/psr7'),
                            'laminas' => \Composer\InstalledVersions::isInstalled('laminas/laminas-diactoros'),
                            'slim' => \Composer\InstalledVersions::isInstalled('slim/psr7'),
                        ],
                    ];
                    echo json_encode($payload, JSON_THROW_ON_ERROR);
                    PHP,
                [$package, $factoryClass],
            );
            self::assertSame(0, $probe['exitCode'], $probe['stderr']);
            $state = json_decode($probe['stdout'], true, 512, JSON_THROW_ON_ERROR);
            self::assertTrue($state['installed'], $selection);
            self::assertSame($version, $state['version'], $selection);
            self::assertTrue($state['factory'], $selection);
            self::assertTrue($state['physical'], $selection);
            self::assertTrue($state['consumer'], $selection);
            self::assertSame(
                [
                    'nyholm' => $selection === 'nyholm',
                    'guzzlehttp' => $selection === 'guzzlehttp',
                    'laminas' => $selection === 'laminas',
                    'slim' => $selection === 'slim',
                ],
                $state['implementations'] ?? null,
                $selection,
            );

            foreach (['web', 'api'] as $target) {
                $response = $this->request($root, $target);
                self::assertSame(200, $response['status'], $selection . ':' . $target);
                self::assertStringContainsString('Hello Coretsia', $response['body']);
            }

            $formBody = 'name=Coretsia+Framework&nested%5Bversion%5D=1&tags%5B%5D=php&tags%5B%5D=http';
            $formResponse = $this->request(
                $root,
                'api',
                '/transport/probe',
                'POST',
                [
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'Content-Length' => (string) strlen($formBody),
                ],
                $formBody,
            );
            $this->assertTransportBodyResponse(
                $formResponse,
                $formBody,
                [
                    'name' => 'Coretsia Framework',
                    'nested' => ['version' => '1'],
                    'tags' => ['php', 'http'],
                ],
            );

            $this->assertTransportRequestCoverage($root, $selection);
            $this->assertTransportResponseCoverage($root, $selection);
            self::assertNoRecoveryResidue($root);
        }
    }

    public function testExternalFactoryBindingUsesAnExplicitApplicationOwnedProviderInAnIsolatedConsumer(): void
    {
        $root = $this->createConsumer();
        $this->assertInitialDependencySync($root);
        $this->replaceImplementation($root, 'external', 'guzzlehttp/psr7', self::GUZZLE_PSR7_VERSION);
        $this->assertLockedPackageVersion($root, 'guzzlehttp/psr7', self::GUZZLE_PSR7_VERSION);

        foreach (['web', 'api'] as $target) {
            $configuration = SkeletonHttpConsumerFixture::readPhpArray(
                $root . '/apps/' . $target . '/config/http.php',
            );
            self::assertSame('external', $configuration['factory'] ?? null);
        }

        $this->installExternalFactoryProvider($root);

        $manifest = file_get_contents($root . '/composer.json');
        $lock = file_get_contents($root . '/composer.lock');
        self::assertIsString($manifest);
        self::assertIsString($lock);
        $this->assertNoAdditionalTransportLibraries($manifest, $lock);

        $this->prepare($root, 'web');
        $this->prepare($root, 'api');

        $factoryProbe = $this->runConsumerPhp(
            $root,
            <<<'PHP'
                $root = getcwd();

                if (!is_string($root)) {
                    throw new \RuntimeException('skeleton-http-external-factory-root-invalid');
                }

                $factories = [];

                foreach (
                    [
                        'web' => \Coretsia\Kernel\Boot\AppTarget::Web,
                        'api' => \Coretsia\Kernel\Boot\AppTarget::Api,
                    ] as $target => $appTarget
                ) {
                    $input = new \Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver()->resolve(
                        new \Coretsia\Kernel\Boot\BootstrapInput($root, $appTarget),
                    );
                    $container = new \Coretsia\Kernel\Boot\ArtifactRuntimeBooter()->boot($input);

                    foreach (
                        [
                            'response' => \Psr\Http\Message\ResponseFactoryInterface::class,
                            'stream' => \Psr\Http\Message\StreamFactoryInterface::class,
                            'server_request' => \Psr\Http\Message\ServerRequestFactoryInterface::class,
                            'uri' => \Psr\Http\Message\UriFactoryInterface::class,
                        ] as $role => $contract
                    ) {
                        $factory = $container->get($contract);

                        if (!$factory instanceof $contract) {
                            throw new \RuntimeException('skeleton-http-external-factory-contract-invalid');
                        }

                        $factories[$target][$role] = $factory::class;
                    }
                }

                echo json_encode(
                    [
                        'guzzle_installed' => \Composer\InstalledVersions::isInstalled('guzzlehttp/psr7'),
                        'nyholm_installed' => \Composer\InstalledVersions::isInstalled('nyholm/psr7'),
                        'factories' => $factories,
                    ],
                    JSON_THROW_ON_ERROR,
                );
                PHP,
        );

        self::assertSame(0, $factoryProbe['exitCode'], $factoryProbe['stdout'] . $factoryProbe['stderr']);
        self::assertSame('', $factoryProbe['stderr']);

        $state = json_decode($factoryProbe['stdout'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($state);
        self::assertTrue($state['guzzle_installed'] ?? false);
        self::assertFalse($state['nyholm_installed'] ?? true);

        $expectedFactories = [
            'response' => 'GuzzleHttp\\Psr7\\HttpFactory',
            'stream' => 'GuzzleHttp\\Psr7\\HttpFactory',
            'server_request' => 'GuzzleHttp\\Psr7\\HttpFactory',
            'uri' => 'GuzzleHttp\\Psr7\\HttpFactory',
        ];

        self::assertSame(
            [
                'web' => $expectedFactories,
                'api' => $expectedFactories,
            ],
            $state['factories'] ?? null,
        );

        foreach (['web', 'api'] as $target) {
            $response = $this->request($root, $target);
            self::assertSame(200, $response['status'], $target . ': ' . $response['body']);
            self::assertNoRuntimeDiagnostics($response);

            if ($target === 'web') {
                self::assertSame('text/html; charset=utf-8', $response['headers']['content-type'] ?? null);
                self::assertStringContainsString('<h1>Hello <span>Coretsia</span>.</h1>', $response['body']);
                continue;
            }

            self::assertSame('application/json', $response['headers']['content-type'] ?? null);
            self::assertSame("{\"message\":\"Hello Coretsia\"}\n", $response['body']);
        }

        $this->assertNoRecoveryResidue($root);
    }

    public function testExternalFactoryConstructionAndStreamFailuresRemainInfrastructureFailures(): void
    {
        $root = $this->createConsumer();
        $this->assertInitialDependencySync($root);
        $this->replaceImplementation($root, 'external', 'guzzlehttp/psr7', self::GUZZLE_PSR7_VERSION);
        $this->assertLockedPackageVersion($root, 'guzzlehttp/psr7', self::GUZZLE_PSR7_VERSION);
        $this->installFailingExternalFactoryProvider($root);
        $this->prepare($root, 'api');

        $manifest = file_get_contents($root . '/composer.json');
        $lock = file_get_contents($root . '/composer.lock');
        self::assertIsString($manifest);
        self::assertIsString($lock);
        $this->assertNoAdditionalTransportLibraries($manifest, $lock);

        $baseline = $this->request($root, 'api');
        self::assertSame(200, $baseline['status'], $baseline['body']);
        self::assertSame("{\"message\":\"Hello Coretsia\"}\n", $baseline['body']);
        $this->assertNoRuntimeDiagnostics($baseline);

        foreach (
            [
                'construction-invalid-request',
                'construction-not-ready',
                'stream-invalid-request',
            ] as $failure
        ) {
            $response = $this->request(
                $root,
                'api',
                '/',
                'GET',
                ['X-Coretsia-Test-Factory-Failure' => $failure],
            );
            $this->assertTransportInfrastructureFailure($response, 'external', $failure);
        }

        self::assertSame($manifest, file_get_contents($root . '/composer.json'));
        self::assertSame($lock, file_get_contents($root . '/composer.lock'));
        $this->assertNoRecoveryResidue($root);
    }

    public function testApplicationOwnedProviderExtensionUsesCanonicalCompositionAndRejectsUntaggedActions(): void
    {
        $root = $this->createConsumer();
        $this->assertInitialDependencySync($root);
        $this->assertShippedComposition($root);
        $this->prepare($root, 'web');
        $this->prepare($root, 'api');
        $this->assertApplicationProviderComposition($root);

        $composerManifest = file_get_contents($root . '/composer.json');
        $composerLock = file_get_contents($root . '/composer.lock');
        self::assertIsString($composerManifest);
        self::assertIsString($composerLock);

        $apiArtifacts = $this->artifactSnapshot($root, 'api');
        $previousWebGeneration = file_get_contents($root . '/var/cache/web/current');
        self::assertIsString($previousWebGeneration);

        self::writeFixtureClasses(
            $root . '/src/Testing',
            [
                'HttpExtensionProvider',
                'ExtensionAction',
                'UntaggedAction',
                'HttpExtensionRouteProvider',
            ],
            <<<'PHP'
                <?php

                declare(strict_types=1);

                namespace App\Testing;

                use Coretsia\Contracts\Routing\RouteDefinition;
                use Coretsia\Contracts\Routing\RouteProviderInterface;
                use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
                use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
                use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
                use Coretsia\Foundation\Tag\ReservedTags;

                final class HttpExtensionProvider implements ContainerDefinitionProviderInterface
                {
                    public function define(
                        ContainerDefinitionBuilder $definitions,
                        ContainerDefinitionContext $context,
                    ): void {
                        $definitions
                            ->classService('test.extension.action', ExtensionAction::class)
                            ->tag(
                                ReservedTags::HTTP_APP_ACTION,
                                'test.extension.action',
                                priority: 0,
                                meta: [],
                            )
                            ->classService('test.unadmitted.action', UntaggedAction::class)
                            ->classService(HttpExtensionRouteProvider::class, HttpExtensionRouteProvider::class)
                            ->tag(
                                ReservedTags::ROUTING_ROUTE_PROVIDER,
                                HttpExtensionRouteProvider::class,
                                priority: 0,
                                meta: [],
                            );
                    }
                }

                final class ExtensionAction
                {
                    /** @return array{message: string} */
                    public function __invoke(): array
                    {
                        return ['message' => 'extension'];
                    }
                }

                final class UntaggedAction
                {
                    /** @return array{message: string} */
                    public function __invoke(): array
                    {
                        return ['message' => 'untagged-action-must-not-run'];
                    }
                }

                final class HttpExtensionRouteProvider implements RouteProviderInterface
                {
                    public function id(): string
                    {
                        return 'app.testing.http-extension.routes';
                    }

                    /** @return list<RouteDefinition> */
                    public function routes(): array
                    {
                        return [
                            new RouteDefinition(
                                name: 'testing.extension',
                                methods: ['GET'],
                                pathTemplate: '/extension',
                                handler: 'test.extension.action',
                            ),
                            new RouteDefinition(
                                name: 'testing.unadmitted',
                                methods: ['GET'],
                                pathTemplate: '/unadmitted',
                                handler: 'test.unadmitted.action',
                            ),
                        ];
                    }
                }
                PHP,
        );

        $providerDeclaration = SkeletonHttpConsumerFixture::readPhpArray($root . '/apps/providers.php');
        self::assertSame(
            ['App\\Home\\Provider\\HomeServiceProvider'],
            $providerDeclaration['web'] ?? null,
        );
        self::assertSame(
            ['App\\Home\\Provider\\HomeServiceProvider'],
            $providerDeclaration['api'] ?? null,
        );

        $providerDeclaration['web'][] = 'App\\Testing\\HttpExtensionProvider';

        self::assertSame(
            [
                'App\\Home\\Provider\\HomeServiceProvider',
                'App\\Testing\\HttpExtensionProvider',
            ],
            $providerDeclaration['web'],
        );
        self::assertSame(
            ['App\\Home\\Provider\\HomeServiceProvider'],
            $providerDeclaration['api'],
        );

        SkeletonHttpConsumerFixture::writePhpArray(
            $root . '/apps/providers.php',
            $providerDeclaration,
        );

        self::assertSame($composerManifest, file_get_contents($root . '/composer.json'));
        self::assertSame($composerLock, file_get_contents($root . '/composer.lock'));

        $this->prepare($root, 'web', 3);

        self::assertSame($composerManifest, file_get_contents($root . '/composer.json'));
        self::assertSame($composerLock, file_get_contents($root . '/composer.lock'));

        self::assertNotSame(
            $previousWebGeneration,
            file_get_contents($root . '/var/cache/web/current'),
        );
        self::assertSame($apiArtifacts, $this->artifactSnapshot($root, 'api'));

        $generationId = trim((string) file_get_contents($root . '/var/cache/web/current'));
        $generationDirectory = $root . '/var/cache/web/generations/' . $generationId;

        $containerArtifact = SkeletonHttpConsumerFixture::readPhpArray(
            $generationDirectory . '/container.php',
        );
        $containerPayload = $containerArtifact['payload'] ?? null;

        self::assertIsArray($containerPayload);
        self::assertArrayHasKey('test.extension.action', $containerPayload['services'] ?? []);
        self::assertArrayHasKey('test.unadmitted.action', $containerPayload['services'] ?? []);

        $actionTagIds = array_column(
            $containerPayload['tags']['http_app.action'] ?? [],
            'id',
        );

        self::assertContains('test.extension.action', $actionTagIds);
        self::assertNotContains('test.unadmitted.action', $actionTagIds);

        $routesArtifact = SkeletonHttpConsumerFixture::readPhpArray(
            $root . '/var/cache/web/routes.php',
        );
        $routes = $routesArtifact['payload']['routes'] ?? null;

        self::assertIsArray($routes);

        $routesByName = [];

        foreach ($routes as $route) {
            self::assertIsArray($route);
            $routesByName[$route['name'] ?? ''] = $route;
        }

        self::assertSame(
            'test.extension.action',
            $routesByName['testing.extension']['handler'] ?? null,
        );
        self::assertSame(
            'test.unadmitted.action',
            $routesByName['testing.unadmitted']['handler'] ?? null,
        );

        $extension = $this->request($root, 'web', '/extension');

        self::assertSame(200, $extension['status']);
        self::assertSame('application/json', $extension['headers']['content-type'] ?? null);
        self::assertSame("{\"message\":\"extension\"}\n", $extension['body']);

        $unadmitted = $this->request($root, 'web', '/unadmitted');

        self::assertSame(500, $unadmitted['status']);
        self::assertSame('application/problem+json', $unadmitted['headers']['content-type'] ?? null);
        self::assertSame(
            "{\"status\":500,\"title\":\"Internal Server Error\",\"type\":\"about:blank\"}\n",
            $unadmitted['body'],
        );

        $apiExtension = $this->request($root, 'api', '/extension');

        self::assertSame(404, $apiExtension['status']);

        $this->assertNoRuntimeDiagnostics($extension);
        $this->assertNoRuntimeDiagnostics($unadmitted);
        $this->assertNoRuntimeDiagnostics($apiExtension);
        $this->assertNoRecoveryResidue($root);
    }

    public function testCanonicalInstalledConsumerErrorsUseProblemDetailsAndSingleHttpLifecycle(): void
    {
        $root = $this->createConsumer();
        $this->assertInitialDependencySync($root);
        $this->replaceImplementation($root, 'external', 'guzzlehttp/psr7', self::GUZZLE_PSR7_VERSION);
        $this->configureResponseFinalization($root);
        $this->installCanonicalErrorProbeProvider($root);

        $manifest = file_get_contents($root . '/composer.json');
        $lock = file_get_contents($root . '/composer.lock');
        self::assertIsString($manifest);
        self::assertIsString($lock);

        $this->assertLockedPackageVersion($root, 'guzzlehttp/psr7', self::GUZZLE_PSR7_VERSION);
        $this->assertNoAdditionalTransportLibraries($manifest, $lock);
        $this->prepare($root, 'api', 2);

        $runtimeProbe = $this->runConsumerPhp(
            $root,
            <<<'PHP'
                $root = getcwd();
                if (!is_string($root)) {
                    throw new \RuntimeException('canonical-error-probe-root-invalid');
                }

                $input = new \Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver()->resolve(
                    new \Coretsia\Kernel\Boot\BootstrapInput(
                        $root,
                        \Coretsia\Kernel\Boot\AppTarget::Api,
                    ),
                );
                $container = new \Coretsia\Kernel\Boot\ArtifactRuntimeBooter()->boot($input);
                $plan = $container->get(\Coretsia\Kernel\Module\ModulePlan::class);
                $config = $container->get(\Coretsia\Contracts\Config\ConfigRepositoryInterface::class);
                $handler = $container->get(
                    \Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface::class,
                );
                $middleware = $container->get(
                    \Coretsia\Platform\ProblemDetails\Http\Middleware\HttpErrorHandlingMiddleware::class,
                );
                $renderer = $container->get(
                    \Coretsia\Platform\ProblemDetails\Renderer\ProblemDetailsJsonRenderer::class,
                );
                $reporter = $container->get(
                    \Coretsia\Contracts\Observability\Errors\ErrorReporterPortInterface::class,
                );

                echo json_encode(
                    [
                        'errors_enabled' => $plan->hasEnabledModule('platform.errors'),
                        'problem_details_enabled' => $plan->hasEnabledModule('platform.problem-details'),
                        'error_handler' => $handler::class,
                        'problem_middleware' => $middleware::class,
                        'problem_renderer' => $renderer::class,
                        'reporter' => $reporter::class,
                        'reporting_enabled' => $config->get('errors.reporting.enabled'),
                    ],
                    JSON_THROW_ON_ERROR,
                );
            PHP,
        );

        self::assertSame(0, $runtimeProbe['exitCode'], $runtimeProbe['stdout'] . $runtimeProbe['stderr']);
        self::assertSame('', $runtimeProbe['stderr']);
        self::assertSame(
            [
                'errors_enabled' => true,
                'problem_details_enabled' => true,
                'error_handler' => 'Coretsia\\Platform\\Errors\\ErrorHandler',
                'problem_middleware' => 'Coretsia\\Platform\\ProblemDetails\\Http\\Middleware\\HttpErrorHandlingMiddleware',
                'problem_renderer' => 'Coretsia\\Platform\\ProblemDetails\\Renderer\\ProblemDetailsJsonRenderer',
                'reporter' => 'App\\Testing\\CanonicalErrorProbe',
                'reporting_enabled' => true,
            ],
            json_decode($runtimeProbe['stdout'], true, 512, JSON_THROW_ON_ERROR),
        );

        $apiArtifacts = $this->artifactSnapshot($root, 'api');
        $probeLog = $root . '/var/canonical-error-probe.log';

        self::write($probeLog, '');
        $throwable = $this->request($root, 'api', '/canonical-error');
        $this->assertCanonicalProblemResponse(
            $throwable,
            500,
            "{\"status\":500,\"title\":\"Internal Server Error\",\"type\":\"about:blank\"}\n",
        );
        $this->assertCanonicalErrorProbeEvents(
            $root,
            [
                'action' => 1,
                'mapper' => 1,
                'report:APP_TEST_THROWABLE' => 1,
                'before:http' => 1,
                'after:http:handled_error' => 1,
                'finalize:x-correlation-id' => 1,
                'finalize:x-request-id' => 1,
                'finalize:x-content-type-options' => 1,
                'finalize:x-frame-options' => 1,
                'finalize:referrer-policy' => 1,
            ],
        );

        self::write($probeLog, '');
        $notFound = $this->request($root, 'api', '/missing');
        $this->assertCanonicalProblemResponse(
            $notFound,
            404,
            "{\"status\":404,\"title\":\"Not Found\",\"type\":\"about:blank\"}\n",
        );
        $this->assertCanonicalErrorProbeEvents(
            $root,
            [
                'report:CORETSIA_HTTP_404' => 1,
                'before:http' => 1,
                'after:http:handled_error' => 1,
                'finalize:x-correlation-id' => 1,
                'finalize:x-request-id' => 1,
                'finalize:x-content-type-options' => 1,
                'finalize:x-frame-options' => 1,
                'finalize:referrer-policy' => 1,
            ],
        );

        self::write($probeLog, '');
        $methodNotAllowed = $this->request($root, 'api', '/', 'PUT');
        $this->assertCanonicalProblemResponse(
            $methodNotAllowed,
            405,
            "{\"status\":405,\"title\":\"Method Not Allowed\",\"type\":\"about:blank\"}\n",
            'GET',
        );
        $this->assertCanonicalErrorProbeEvents(
            $root,
            [
                'report:CORETSIA_HTTP_405' => 1,
                'before:http' => 1,
                'after:http:handled_error' => 1,
                'finalize:x-correlation-id' => 1,
                'finalize:x-request-id' => 1,
                'finalize:x-content-type-options' => 1,
                'finalize:x-frame-options' => 1,
                'finalize:referrer-policy' => 1,
            ],
        );

        self::write($probeLog, '');
        $infrastructureFailure = $this->request(
            $root,
            'api',
            '/canonical-error',
            'GET',
            ['X-Coretsia-Test-Response-Factory-Failure' => '1'],
        );
        $this->assertTransportInfrastructureFailure(
            $infrastructureFailure,
            'external',
            'response-factory-failure',
        );
        $this->assertCanonicalErrorProbeEvents(
            $root,
            [
                'action' => 1,
                'mapper' => 1,
                'report:APP_TEST_THROWABLE' => 1,
                'factory:failure' => 1,
                'before:http' => 1,
                'after:http:fatal_error' => 1,
            ],
        );

        self::assertSame($manifest, file_get_contents($root . '/composer.json'));
        self::assertSame($lock, file_get_contents($root . '/composer.lock'));
        self::assertSame($apiArtifacts, $this->artifactSnapshot($root, 'api'));
        $this->assertNoRecoveryResidue($root);
    }

    public function testPreparationWorkflowsFailFastAndPreserveCanonicalCliFailureSemantics(): void
    {
        $root = $this->createConsumer();
        $this->assertInitialDependencySync($root);
        $this->assertShippedComposition($root);
        $this->prepare($root, 'api');

        $shippedWorkflowConfiguration = file_get_contents($root . '/apps/console/config/cli.php');
        self::assertIsString($shippedWorkflowConfiguration);

        $artifactRoot = $this->artifactRoot($root, 'api');
        $generationBefore = trim((string) file_get_contents($artifactRoot . '/current'));
        $routesBefore = file_get_contents($artifactRoot . '/routes.php');
        self::assertIsString($routesBefore);
        $artifactsBefore = $this->artifactSnapshot($root, 'api');

        $apiConfigurationPath = $root . '/apps/api/config/http.php';
        $originalApiConfiguration = SkeletonHttpConsumerFixture::readPhpArray($apiConfigurationPath);
        self::assertSame('nyholm', $originalApiConfiguration['factory'] ?? null);

        $invalidApiConfiguration = $originalApiConfiguration;
        $invalidApiConfiguration['factory'] = 'unsupported';
        SkeletonHttpConsumerFixture::writePhpArray($apiConfigurationPath, $invalidApiConfiguration);

        $configurationFailure = $this->runLauncher(
            $root,
            ['workflow:run', 'prepare-api', '--format=json'],
        );
        $configurationWorkflow = $this->assertFailedWorkflowResult(
            $configurationFailure,
            'prepare-api',
            ['config:compile'],
            [1],
        );
        $configurationPayload = $this->workflowStepPayload($configurationWorkflow['steps'][0]);

        self::assertSame('api', $configurationPayload['app_target'] ?? null);
        self::assertSame('config.compile', $configurationPayload['operation'] ?? null);
        self::assertSame('handled_error', $configurationPayload['outcome'] ?? null);
        self::assertSame('config-validation-failed', $configurationPayload['reason'] ?? null);
        self::assertSame($generationBefore . "\n", file_get_contents($artifactRoot . '/current'));
        self::assertSame($routesBefore, file_get_contents($artifactRoot . '/routes.php'));
        self::assertSame($artifactsBefore, $this->artifactSnapshot($root, 'api'));

        $this->assertWorkflowCommandDiagnostics(
            $root,
            $configurationFailure['stderr'],
            ['config:compile', 'workflow:run'],
            [1, 1],
            ['failure', 'failure'],
            [true, false],
            ['config.compile'],
            ['handled_error'],
            'api',
        );

        $validChangedApiConfiguration = $originalApiConfiguration;
        $validChangedApiConfiguration['request'] = [
            'max_body_bytes' => 512,
            'json' => [
                'enabled' => true,
                'max_depth' => 4,
            ],
        ];
        SkeletonHttpConsumerFixture::writePhpArray($apiConfigurationPath, $validChangedApiConfiguration);

        $routeProviderPath = $root . '/src/Home/Routing/HomeRouteProvider.php';
        $routeProviderSource = file_get_contents($routeProviderPath);
        self::assertIsString($routeProviderSource);

        $invalidRouteProviderSource = str_replace(
            "pathTemplate: '/',",
            "pathTemplate: '/invalid/',",
            $routeProviderSource,
            $replacementCount,
        );
        self::assertSame(1, $replacementCount);
        self::write($routeProviderPath, $invalidRouteProviderSource);

        $routingFailure = $this->runLauncher(
            $root,
            ['workflow:run', 'prepare-api', '--format=json'],
        );
        $routingWorkflow = $this->assertFailedWorkflowResult(
            $routingFailure,
            'prepare-api',
            ['config:compile', 'routes:validate'],
            [0, 1],
        );
        $compilePayload = $this->workflowStepPayload($routingWorkflow['steps'][0]);

        self::assertSame('api', $compilePayload['app_target'] ?? null);
        self::assertSame('config.compile', $compilePayload['operation'] ?? null);
        self::assertSame('success', $compilePayload['outcome'] ?? null);

        $publishedGeneration = $compilePayload['data']['generation_id'] ?? null;
        self::assertIsString($publishedGeneration);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $publishedGeneration);
        self::assertNotSame($generationBefore, $publishedGeneration);
        self::assertSame($publishedGeneration . "\n", file_get_contents($artifactRoot . '/current'));
        self::assertDirectoryExists($artifactRoot . '/generations/' . $publishedGeneration);
        self::assertDirectoryExists($artifactRoot . '/generations/' . $generationBefore);

        foreach (
            ['config.php', 'container.php', 'generation-manifest.php', 'module-manifest.php'] as $basename
        ) {
            self::assertFileExists($artifactRoot . '/generations/' . $publishedGeneration . '/' . $basename);
        }

        $routingFailureRecord = $routingWorkflow['steps'][1]['records'][0] ?? null;
        self::assertIsArray($routingFailureRecord);
        self::assertSame('error', $routingFailureRecord['type'] ?? null);
        self::assertSame('CORETSIA_ROUTING_ROUTE_DEFINITION_INVALID', $routingFailureRecord['code'] ?? null);
        self::assertSame('routing-route-template-invalid', $routingFailureRecord['message'] ?? null);
        self::assertSame($routesBefore, file_get_contents($artifactRoot . '/routes.php'));

        $configArtifact = SkeletonHttpConsumerFixture::readPhpArray(
            $artifactRoot . '/generations/' . $publishedGeneration . '/config.php',
        );
        self::assertSame(
            512,
            $configArtifact['payload']['config']['http']['request']['max_body_bytes'] ?? null,
        );
        self::assertSame(
            $shippedWorkflowConfiguration,
            file_get_contents($root . '/apps/console/config/cli.php'),
        );

        $this->assertWorkflowCommandDiagnostics(
            $root,
            $routingFailure['stderr'],
            ['config:compile', 'routes:validate', 'workflow:run'],
            [0, 1, 1],
            ['success', 'failure', 'failure'],
            [true, true, false],
            ['config.compile'],
            ['success'],
            'api',
        );

        $this->installWorkflowFailureProbe($root);

        $completedFailure = $this->runLauncher(
            $root,
            ['workflow:run', 'test-completed-failure', '--format=json'],
        );
        self::assertSame(
            47,
            $completedFailure['exitCode'],
            $completedFailure['stdout'] . $completedFailure['stderr'],
        );

        $completedWorkflow = $this->assertFailedWorkflowResult(
            $completedFailure,
            'test-completed-failure',
            ['test:workflow-probe'],
            [47],
        );

        self::assertSame(['exit_code', 'outcome', 'steps', 'workflow'], array_keys($completedWorkflow));
        self::assertSame('test-completed-failure', $completedWorkflow['workflow'] ?? null);
        self::assertSame('failure', $completedWorkflow['outcome'] ?? null);
        self::assertSame(47, $completedWorkflow['exit_code'] ?? null);
        self::assertSame(['test:workflow-probe'], array_column($completedWorkflow['steps'] ?? [], 'command'));
        self::assertSame([47], array_column($completedWorkflow['steps'] ?? [], 'exit_code'));

        $completedStep = $completedWorkflow['steps'][0];
        self::assertSame(0, $completedStep['index'] ?? null);

        $completedRecords = $completedStep['records'] ?? null;
        self::assertIsArray($completedRecords);
        self::assertSame(['text', 'json', 'error'], array_column($completedRecords, 'type'));
        self::assertSame('probe-output-completed', $completedRecords[0]['text'] ?? null);
        self::assertSame('probe-notice-completed', $completedRecords[2]['message'] ?? null);

        $completedJson = $completedRecords[1];
        self::assertSame(['data', 'type'], array_keys($completedJson));
        self::assertSame('workflow-probe-visible', $completedJson['data']['safe'] ?? null);

        $redactedCredentials = $completedJson['data']['credentials'] ?? null;
        self::assertSame(
            [
                'hash' => null,
                'kind' => 'credential',
                'length' => null,
                'mode' => 'placeholder',
                'redacted' => true,
                'schemaVersion' => 1,
            ],
            $redactedCredentials,
        );
        self::assertStringNotContainsString('PRIVATE_WORKFLOW_PASSWORD', $completedFailure['stdout']);

        $this->assertWorkflowCommandDiagnostics(
            $root,
            $completedFailure['stderr'],
            ['test:workflow-probe', 'workflow:run'],
            [47, 47],
            ['failure', 'failure'],
            [true, false],
            [],
            [],
        );

        $propagatedFailure = $this->runLauncher(
            $root,
            ['workflow:run', 'test-propagated-failure', '--format=json'],
        );
        self::assertSame(
            1,
            $propagatedFailure['exitCode'],
            $propagatedFailure['stdout'] . $propagatedFailure['stderr'],
        );

        $propagatedDocument = json_decode($propagatedFailure['stdout'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($propagatedDocument);
        self::assertSame('coretsia.cli-output@1', $propagatedDocument['schema'] ?? null);
        self::assertSame(
            ['command' => 'workflow:run', 'exit_code' => 1, 'outcome' => 'failure'],
            $propagatedDocument['meta'] ?? null,
        );
        self::assertCount(1, $propagatedDocument['data']['records'] ?? []);

        $propagatedRecord = $propagatedDocument['data']['records'][0];
        self::assertSame('error', $propagatedRecord['type'] ?? null);
        self::assertSame('CORETSIA_KERNEL_OPS_FAILED', $propagatedRecord['code'] ?? null);
        self::assertSame('operation-failed', $propagatedRecord['message'] ?? null);
        self::assertArrayNotHasKey('payload', $propagatedRecord);
        self::assertStringNotContainsString('PRIVATE_WORKFLOW_PASSWORD', $propagatedFailure['stdout']);
        self::assertStringNotContainsString('workflow-probe-visible', $propagatedFailure['stdout']);
        self::assertStringNotContainsString('probe-output-throw', $propagatedFailure['stdout']);
        self::assertStringNotContainsString('probe-notice-throw', $propagatedFailure['stdout']);

        $this->assertWorkflowCommandDiagnostics(
            $root,
            $propagatedFailure['stderr'],
            ['test:workflow-probe', 'workflow:run'],
            [1, 1],
            ['failure', 'failure'],
            [true, false],
            [],
            [],
        );

        $this->assertNoRecoveryResidue($root);
    }

    public function testConfiguredArtifactCacheDirectoryRelocatesPreparationAndHttpStartupWithoutFallback(): void
    {
        $root = $this->createConsumer();
        $this->assertInitialDependencySync($root);
        $this->assertShippedComposition($root);

        foreach (['web', 'api'] as $target) {
            $this->prepare($root, $target);
        }

        $defaultArtifacts = [];
        foreach (['web', 'api'] as $target) {
            $defaultArtifacts[$target] = $this->artifactSnapshot($root, $target);
        }

        $composerManifest = file_get_contents($root . '/composer.json');
        $composerLock = file_get_contents($root . '/composer.lock');
        self::assertIsString($composerManifest);
        self::assertIsString($composerLock);

        $entrypointFiles = [
            'apps/web/public/index.php',
            'apps/web/public/.htaccess',
            'apps/api/public/index.php',
            'apps/api/public/.htaccess',
            'bootstrap/HttpFrontController.php',
            'bootstrap/SapiTransport.php',
            'bootstrap/SapiTransportException.php',
            'bootstrap/StartupFailureResponder.php',
        ];
        $entrypointSnapshot = $this->sourceFileSnapshot($root, $entrypointFiles);
        $binSnapshot = $this->fileTreeSnapshot($root . '/bin');

        $originalApplicationConfiguration = SkeletonHttpConsumerFixture::readPhpArray(
            $root . '/config/app.php',
        );
        self::assertSame('var/cache', $originalApplicationConfiguration['artifactsCacheDir'] ?? null);

        $customCacheDirectory = 'var/custom-artifacts';
        $customApplicationConfiguration = $originalApplicationConfiguration;
        $customApplicationConfiguration['artifactsCacheDir'] = $customCacheDirectory;
        SkeletonHttpConsumerFixture::writePhpArray(
            $root . '/config/app.php',
            $customApplicationConfiguration,
        );
        self::assertSame(
            $customApplicationConfiguration,
            SkeletonHttpConsumerFixture::readPhpArray($root . '/config/app.php'),
        );

        foreach (['web', 'api'] as $target) {
            self::assertDirectoryDoesNotExist($this->artifactRoot($root, $target, $customCacheDirectory));

            $missingPreparation = $this->request($root, $target);
            self::assertSame(503, $missingPreparation['status']);
            self::assertSame(
                $target === 'web' ? 'text/html; charset=utf-8' : 'application/json',
                $missingPreparation['headers']['content-type'] ?? null,
            );
            self::assertSame('no-store', $missingPreparation['headers']['cache-control'] ?? null);
            self::assertStringContainsString('HTTP runtime preparation required', $missingPreparation['body']);
            $this->assertNoRuntimeDiagnostics($missingPreparation);
            self::assertDirectoryDoesNotExist(
                $this->artifactRoot($root, $target, $customCacheDirectory),
            );
            self::assertSame($defaultArtifacts[$target], $this->artifactSnapshot($root, $target));
        }

        $customArtifacts = [];
        foreach (['web', 'api'] as $target) {
            $this->prepare($root, $target, 1, $customCacheDirectory);
            $customArtifacts[$target] = $this->artifactSnapshot($root, $target, $customCacheDirectory);
            self::assertSame($defaultArtifacts[$target], $this->artifactSnapshot($root, $target));
            self::assertFileExists($this->artifactRoot($root, $target, $customCacheDirectory) . '/routes.php');
        }

        foreach (['web', 'api'] as $target) {
            $response = $this->request($root, $target);
            self::assertSame(200, $response['status'], $target . ': ' . $response['body']);
            $this->assertNoRuntimeDiagnostics($response);

            if ($target === 'web') {
                self::assertSame('text/html; charset=utf-8', $response['headers']['content-type'] ?? null);
                self::assertStringContainsString('<h1>Hello <span>Coretsia</span>.</h1>', $response['body']);
            } else {
                self::assertSame('application/json', $response['headers']['content-type'] ?? null);
                self::assertSame("{\"message\":\"Hello Coretsia\"}\n", $response['body']);
            }
        }

        $dotenvCacheDirectory = 'var/dotenv-artifacts';
        self::write(
            $root . '/.env',
            'CORETSIA_BOOT_ARTIFACTS_CACHE_DIR=' . $dotenvCacheDirectory . "\n",
        );

        foreach (['web', 'api'] as $target) {
            self::assertDirectoryDoesNotExist($this->artifactRoot($root, $target, $dotenvCacheDirectory));

            $missingDotenvPreparation = $this->request($root, $target);
            self::assertSame(503, $missingDotenvPreparation['status']);
            self::assertStringContainsString('HTTP runtime preparation required', $missingDotenvPreparation['body']);
            $this->assertNoRuntimeDiagnostics($missingDotenvPreparation);
            self::assertDirectoryDoesNotExist(
                $this->artifactRoot($root, $target, $dotenvCacheDirectory),
            );
            self::assertSame(
                $customArtifacts[$target],
                $this->artifactSnapshot($root, $target, $customCacheDirectory),
            );
            self::assertSame($defaultArtifacts[$target], $this->artifactSnapshot($root, $target));
        }

        $dotenvArtifacts = [];
        foreach (['web', 'api'] as $target) {
            $this->prepare($root, $target, 1, $dotenvCacheDirectory);
            $dotenvArtifacts[$target] = $this->artifactSnapshot($root, $target, $dotenvCacheDirectory);
            self::assertSame(
                $customArtifacts[$target],
                $this->artifactSnapshot($root, $target, $customCacheDirectory),
            );
            self::assertSame($defaultArtifacts[$target], $this->artifactSnapshot($root, $target));
        }

        $runtimeInputProbe = $this->runConsumerPhp(
            $root,
            <<<'PHP'
                $root = getcwd();
                if (!is_string($root)) {
                    throw new \RuntimeException('dotenv-artifact-root-invalid');
                }

                $resolved = [];
                foreach (
                    [
                        'web' => \Coretsia\Kernel\Boot\AppTarget::Web,
                        'api' => \Coretsia\Kernel\Boot\AppTarget::Api,
                    ] as $target => $appTarget
                ) {
                    $input = new \Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver()->resolve(
                        new \Coretsia\Kernel\Boot\BootstrapInput($root, $appTarget),
                    );
                    $resolved[$target] = str_replace('\\', '/', $input->artifactRoot());
                }

                echo json_encode($resolved, JSON_THROW_ON_ERROR);
            PHP,
        );
        self::assertSame(
            0,
            $runtimeInputProbe['exitCode'],
            $runtimeInputProbe['stdout'] . $runtimeInputProbe['stderr'],
        );
        self::assertSame('', $runtimeInputProbe['stderr']);

        $resolvedRoots = json_decode($runtimeInputProbe['stdout'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($resolvedRoots);
        self::assertStringEndsWith('/var/dotenv-artifacts/web', $resolvedRoots['web'] ?? '');
        self::assertStringEndsWith('/var/dotenv-artifacts/api', $resolvedRoots['api'] ?? '');

        foreach (['web', 'api'] as $target) {
            $response = $this->request($root, $target);
            self::assertSame(200, $response['status'], $target . ': ' . $response['body']);
            $this->assertNoRuntimeDiagnostics($response);

            if ($target === 'web') {
                self::assertSame('text/html; charset=utf-8', $response['headers']['content-type'] ?? null);
                self::assertStringContainsString('<h1>Hello <span>Coretsia</span>.</h1>', $response['body']);
            } else {
                self::assertSame('application/json', $response['headers']['content-type'] ?? null);
                self::assertSame("{\"message\":\"Hello Coretsia\"}\n", $response['body']);
            }

            self::assertSame(
                $dotenvArtifacts[$target],
                $this->artifactSnapshot($root, $target, $dotenvCacheDirectory),
            );
        }

        self::assertSame(
            $customApplicationConfiguration,
            SkeletonHttpConsumerFixture::readPhpArray($root . '/config/app.php'),
        );
        self::assertSame(
            'CORETSIA_BOOT_ARTIFACTS_CACHE_DIR=' . $dotenvCacheDirectory . "\n",
            file_get_contents($root . '/.env'),
        );
        self::assertSame($composerManifest, file_get_contents($root . '/composer.json'));
        self::assertSame($composerLock, file_get_contents($root . '/composer.lock'));
        self::assertSame($entrypointSnapshot, $this->sourceFileSnapshot($root, $entrypointFiles));
        self::assertSame($binSnapshot, $this->fileTreeSnapshot($root . '/bin'));
        $this->assertNoRecoveryResidue($root);
    }

    public function testRepeatedPreparationIsDeterministicAndConsoleWorkflowChangesDoNotAffectHttpFingerprints(): void
    {
        $root = $this->createConsumer();
        $this->assertInitialDependencySync($root);
        $this->assertShippedComposition($root);

        $prepared = [];

        foreach (['web', 'api'] as $target) {
            $this->prepare($root, $target);

            $artifactRoot = $root . '/var/cache/' . $target;
            $generationId = $this->expectedGenerationId($root, $target);
            $routes = file_get_contents($artifactRoot . '/routes.php');
            self::assertIsString($routes);
            self::assertNotSame('', $routes);
            self::assertSame($generationId . "\n", file_get_contents($artifactRoot . '/current'));

            $prepared[$target] = [
                'generation_id' => $generationId,
                'routes' => $routes,
            ];
        }

        foreach (['web', 'api'] as $target) {
            $this->prepare($root, $target);

            $artifactRoot = $root . '/var/cache/' . $target;
            self::assertSame(
                $prepared[$target]['generation_id'] . "\n",
                file_get_contents($artifactRoot . '/current'),
            );
            self::assertSame($prepared[$target]['routes'], file_get_contents($artifactRoot . '/routes.php'));
            self::assertSame($prepared[$target]['generation_id'], $this->expectedGenerationId($root, $target));
        }

        $consolePath = $root . '/apps/console/config/cli.php';
        $configuration = SkeletonHttpConsumerFixture::readPhpArray($consolePath);
        $originalConfiguration = $configuration;
        $definitions = $configuration['workflows']['definitions'] ?? null;
        self::assertIsArray($definitions);

        foreach (['web', 'api'] as $target) {
            $name = 'prepare-' . $target;
            $definitions[$name]['summary'] = 'Verify and prepare the ' . $target . ' target.';
            array_unshift(
                $definitions[$name]['steps'],
                ['command' => 'config:hash', 'arguments' => [], 'options' => ['target' => $target]],
            );
        }

        $configuration['workflows']['definitions'] = $definitions;

        self::assertNotSame($originalConfiguration, $configuration);
        SkeletonHttpConsumerFixture::writePhpArray($consolePath, $configuration);

        $catalog = $this->runLauncher($root, ['workflow:list', '--format=json']);
        self::assertSame(0, $catalog['exitCode'], $catalog['stdout'] . $catalog['stderr']);

        $document = json_decode($catalog['stdout'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        self::assertSame('coretsia.cli-output@1', $document['schema'] ?? null);
        self::assertSame('workflow:list', $document['meta']['command'] ?? null);
        self::assertSame('success', $document['meta']['outcome'] ?? null);
        self::assertSame(0, $document['meta']['exit_code'] ?? null);
        self::assertCount(1, $document['data']['records'] ?? []);
        self::assertSame('json', $document['data']['records'][0]['type'] ?? null);
        self::assertSame(
            [
                ['name' => 'prepare-api', 'summary' => 'Verify and prepare the api target.'],
                ['name' => 'prepare-web', 'summary' => 'Verify and prepare the web target.'],
            ],
            $document['data']['records'][0]['payload']['workflows'] ?? null,
        );

        foreach (['web', 'api'] as $target) {
            $artifactRoot = $root . '/var/cache/' . $target;
            $generationId = $prepared[$target]['generation_id'];

            self::assertSame($generationId, $this->expectedGenerationId($root, $target));
            $this->assertCleanPreparedGeneration($root, $target, $generationId);
            self::assertSame($generationId . "\n", file_get_contents($artifactRoot . '/current'));
            self::assertSame($prepared[$target]['routes'], file_get_contents($artifactRoot . '/routes.php'));
        }

        $this->assertNoRecoveryResidue($root);
    }

    public function testKernelAndRoutingPreparationCommandsRemainIndependentlyExecutable(): void
    {
        $root = $this->createConsumer();
        $this->assertInitialDependencySync($root);
        $this->assertShippedComposition($root);

        foreach (['web', 'api'] as $target) {
            $artifactRoot = $root . '/var/cache/' . $target;
            self::assertDirectoryDoesNotExist($artifactRoot);

            $generationId = $this->expectedGenerationId($root, $target);
            self::assertDirectoryDoesNotExist($artifactRoot);

            $compile = $this->runJsonCommand(
                $root,
                ['config:compile', '--target=' . $target],
                'config:compile',
                $target,
            );
            self::assertSame('config.compile', $compile['operation'] ?? null);
            self::assertSame('success', $compile['outcome'] ?? null);
            self::assertSame($generationId, $compile['data']['generation_id'] ?? null);
            self::assertSame($generationId . "\n", file_get_contents($artifactRoot . '/current'));

            $generationDirectory = $artifactRoot . '/generations/' . $generationId;
            foreach (['config.php', 'container.php', 'generation-manifest.php', 'module-manifest.php'] as $file) {
                self::assertFileExists($generationDirectory . '/' . $file);
            }

            $routesPath = $artifactRoot . '/routes.php';
            self::assertFileDoesNotExist($routesPath);

            $this->assertCleanPreparedGeneration($root, $target, $generationId);
            self::assertFileDoesNotExist($routesPath);

            $beforeValidation = $this->artifactSnapshot($root, $target);
            $validation = $this->runJsonCommand(
                $root,
                ['routes:validate', '--app=' . $target],
                'routes:validate',
                $target,
            );
            self::assertSame(true, $validation['valid'] ?? null);
            self::assertSame(1, $validation['route_count'] ?? null);
            self::assertFileDoesNotExist($routesPath);
            self::assertSame($beforeValidation, $this->artifactSnapshot($root, $target));

            $routing = $this->runJsonCommand(
                $root,
                ['routes:compile', '--app=' . $target],
                'routes:compile',
                $target,
            );
            self::assertSame('routes.php', $routing['artifact'] ?? null);
            self::assertSame(1, $routing['route_count'] ?? null);
            self::assertFileExists($routesPath);

            $artifact = SkeletonHttpConsumerFixture::readPhpArray($routesPath);
            self::assertSame($target, $artifact['payload']['app'] ?? null);
            $routes = $artifact['payload']['routes'] ?? null;
            self::assertIsArray($routes);
            self::assertCount(1, $routes);
            self::assertSame('home', $routes[0]['name'] ?? null);
            self::assertSame(['GET'], $routes[0]['methods'] ?? null);
            self::assertSame('/', $routes[0]['pathTemplate'] ?? null);
            self::assertSame('home', $routes[0]['handler'] ?? null);

            $this->assertCleanPreparedGeneration($root, $target, $generationId);
            self::assertSame($generationId . "\n", file_get_contents($artifactRoot . '/current'));
        }

        $this->assertNoRecoveryResidue($root);
    }

    public function testTargetLocalHttpConfigurationAndRequestBodyPoliciesRemainIsolated(): void
    {
        $root = $this->createConsumer();
        $this->assertInitialDependencySync($root);
        $this->assertShippedComposition($root);
        $this->installTransportProbe($root);

        $apiConfigurationPath = $root . '/apps/api/config/http.php';
        $apiConfiguration = SkeletonHttpConsumerFixture::readPhpArray($apiConfigurationPath);
        self::assertSame('nyholm', $apiConfiguration['factory'] ?? null);
        $apiConfiguration['request'] = [
            'max_body_bytes' => 256,
            'json' => [
                'enabled' => true,
                'max_depth' => 4,
            ],
        ];
        SkeletonHttpConsumerFixture::writePhpArray($apiConfigurationPath, $apiConfiguration);

        $this->prepare($root, 'web');
        $webArtifactsBeforeApiPreparation = $this->artifactSnapshot($root, 'web');
        $this->prepare($root, 'api', 3);
        self::assertSame(
            $webArtifactsBeforeApiPreparation,
            $this->artifactSnapshot($root, 'web'),
        );

        $providerDeclaration = SkeletonHttpConsumerFixture::readPhpArray($root . '/apps/providers.php');
        self::assertSame(
            ['App\\Home\\Provider\\HomeServiceProvider'],
            $providerDeclaration['web'] ?? null,
        );
        self::assertSame(
            [
                'App\\Home\\Provider\\HomeServiceProvider',
                'App\\Testing\\TransportProbeProvider',
            ],
            $providerDeclaration['api'] ?? null,
        );

        $webGenerationId = trim((string) file_get_contents($root . '/var/cache/web/current'));
        $apiGenerationId = trim((string) file_get_contents($root . '/var/cache/api/current'));
        $webGenerationDirectory = $root . '/var/cache/web/generations/' . $webGenerationId;
        $apiGenerationDirectory = $root . '/var/cache/api/generations/' . $apiGenerationId;
        $webConfigArtifact = SkeletonHttpConsumerFixture::readPhpArray($webGenerationDirectory . '/config.php');
        $apiConfigArtifact = SkeletonHttpConsumerFixture::readPhpArray($apiGenerationDirectory . '/config.php');
        $webHttp = $webConfigArtifact['payload']['config']['http'] ?? null;
        $apiHttp = $apiConfigArtifact['payload']['config']['http'] ?? null;
        self::assertIsArray($webHttp);
        self::assertIsArray($apiHttp);
        self::assertSame(1_048_576, $webHttp['request']['max_body_bytes'] ?? null);
        self::assertSame(32, $webHttp['request']['json']['max_depth'] ?? null);
        self::assertSame(true, $webHttp['request']['form']['enabled'] ?? null);
        self::assertSame(1024, $webHttp['request']['form']['max_fields'] ?? null);
        self::assertSame(16, $webHttp['request']['form']['max_depth'] ?? null);
        self::assertSame(256, $apiHttp['request']['max_body_bytes'] ?? null);
        self::assertSame(true, $apiHttp['request']['json']['enabled'] ?? null);
        self::assertSame(4, $apiHttp['request']['json']['max_depth'] ?? null);
        self::assertSame(false, $apiHttp['request']['form']['enabled'] ?? null);
        self::assertSame(1024, $apiHttp['request']['form']['max_fields'] ?? null);
        self::assertSame(16, $apiHttp['request']['form']['max_depth'] ?? null);

        $webRoutesArtifact = SkeletonHttpConsumerFixture::readPhpArray(
            $root . '/var/cache/web/routes.php',
        );
        $apiRoutesArtifact = SkeletonHttpConsumerFixture::readPhpArray(
            $root . '/var/cache/api/routes.php',
        );
        $webRoutes = $webRoutesArtifact['payload']['routes'] ?? null;
        $apiRoutes = $apiRoutesArtifact['payload']['routes'] ?? null;
        self::assertIsArray($webRoutes);
        self::assertIsArray($apiRoutes);
        self::assertSame(['home'], array_column($webRoutes, 'name'));
        self::assertContains('home', array_column($apiRoutes, 'name'));
        self::assertContains('testing.transport-probe', array_column($apiRoutes, 'name'));
        self::assertContains('testing.transport-response', array_column($apiRoutes, 'name'));

        $sourceReadMarker = $root . '/var/http-source-read.marker';
        $sourceReadProbe = "<?php\nfile_put_contents("
            . var_export($sourceReadMarker, true)
            . ", 'read');\nthrow new \\RuntimeException('skeleton-http-e2e-source-must-not-be-loaded');\n";

        foreach (['web', 'api'] as $target) {
            self::write($root . '/apps/' . $target . '/config/http.php', $sourceReadProbe);
        }
        self::write($root . '/apps/providers.php', $sourceReadProbe);

        $dependencySyncMarker = $root . '/var/dependency-sync-invoked.marker';
        self::write(
            $root . '/bin/dependency-sync.php',
            "<?php\nfile_put_contents("
            . var_export($dependencySyncMarker, true)
            . ", 'invoked');\nthrow new \\RuntimeException('skeleton-http-e2e-dependency-sync-must-not-run');\n",
        );

        $composerManifest = file_get_contents($root . '/composer.json');
        $composerLock = file_get_contents($root . '/composer.lock');
        self::assertIsString($composerManifest);
        self::assertIsString($composerLock);
        $webArtifacts = $this->artifactSnapshot($root, 'web');
        $apiArtifacts = $this->artifactSnapshot($root, 'api');

        $webProbe = $this->request($root, 'web', '/transport/probe', 'POST');
        self::assertSame(404, $webProbe['status']);
        $this->assertNoRuntimeDiagnostics($webProbe);

        $validJson = '{"outer":{"inner":{"value":"accepted"}}}';
        $validJsonResponse = $this->request(
            $root,
            'api',
            '/transport/probe',
            'POST',
            [
                'Content-Type' => 'application/json',
                'Content-Length' => (string) strlen($validJson),
            ],
            $validJson,
        );
        $this->assertTransportBodyResponse(
            $validJsonResponse,
            $validJson,
            ['outer' => ['inner' => ['value' => 'accepted']]],
        );

        $formBody = 'name=Coretsia+Framework&path=%2Fapi%2Fv1&empty=';
        $formResponse = $this->request(
            $root,
            'api',
            '/transport/probe',
            'POST',
            [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Content-Length' => (string) strlen($formBody),
            ],
            $formBody,
        );
        $this->assertTransportBodyResponse($formResponse, $formBody, null);

        $multipartBody = "--CoretsiaBoundary\r\n"
            . "Content-Disposition: form-data; name=\"name\"\r\n\r\n"
            . "Coretsia\r\n"
            . "--CoretsiaBoundary\r\n"
            . "Content-Disposition: form-data; name=\"file\"; filename=\"payload.txt\"\r\n"
            . "Content-Type: text/plain\r\n\r\n"
            . "payload\r\n"
            . "--CoretsiaBoundary--\r\n";
        $multipartResponse = $this->request(
            $root,
            'api',
            '/transport/probe',
            'POST',
            [
                'Content-Type' => 'multipart/form-data; boundary=CoretsiaBoundary',
                'Content-Length' => (string) strlen($multipartBody),
            ],
            $multipartBody,
        );
        $this->assertTransportBodyResponse($multipartResponse, $multipartBody, null);

        $atLimitBody = str_repeat('b', 256);
        $atLimitResponse = $this->request(
            $root,
            'api',
            '/transport/probe',
            'POST',
            [
                'Content-Type' => 'text/plain',
                'Content-Length' => (string) strlen($atLimitBody),
            ],
            $atLimitBody,
        );
        $this->assertTransportBodyResponse($atLimitResponse, $atLimitBody, null);

        $malformedJson = '{"private-json-secret":';
        $malformedResponse = $this->request(
            $root,
            'api',
            '/transport/probe',
            'POST',
            [
                'Content-Type' => 'application/json',
                'Content-Length' => (string) strlen($malformedJson),
            ],
            $malformedJson,
        );
        $this->assertTransportProblemResponse($malformedResponse, 400, 'Bad Request', $malformedJson);

        $deepJson = '{"a":{"b":{"c":{"d":{"e":1}}}}}';
        $deepResponse = $this->request(
            $root,
            'api',
            '/transport/probe',
            'POST',
            [
                'Content-Type' => 'application/json',
                'Content-Length' => (string) strlen($deepJson),
            ],
            $deepJson,
        );
        $this->assertTransportProblemResponse($deepResponse, 400, 'Bad Request', $deepJson);

        $oversizedBody = 'private-oversized-secret-' . str_repeat('x', 257);
        $oversizedResponse = $this->request(
            $root,
            'api',
            '/transport/probe',
            'POST',
            [
                'Content-Type' => 'text/plain',
                'Content-Length' => (string) strlen($oversizedBody),
            ],
            $oversizedBody,
        );
        $this->assertTransportProblemResponse(
            $oversizedResponse,
            413,
            'Content Too Large',
            $oversizedBody,
        );

        self::assertSame($composerManifest, file_get_contents($root . '/composer.json'));
        self::assertSame($composerLock, file_get_contents($root . '/composer.lock'));
        self::assertSame($webArtifacts, $this->artifactSnapshot($root, 'web'));
        self::assertSame($apiArtifacts, $this->artifactSnapshot($root, 'api'));
        self::assertFileDoesNotExist($sourceReadMarker);
        self::assertFileDoesNotExist($dependencySyncMarker);
        $this->assertNoRecoveryResidue($root);
    }

    public function testWebUrlEncodedFormParsingUsesCanonicalHttpMiddleware(): void
    {
        $root = $this->createConsumer();
        $this->assertInitialDependencySync($root);
        $this->installTransportProbe($root, 'web');
        $this->prepare($root, 'web', 3);

        $configuration = SkeletonHttpConsumerFixture::readPhpArray(
            $root . '/apps/web/config/http.php',
        );
        self::assertSame(true, $configuration['request']['form']['enabled'] ?? null);

        $manifest = file_get_contents($root . '/composer.json');
        $lock = file_get_contents($root . '/composer.lock');
        self::assertIsString($manifest);
        self::assertIsString($lock);
        $preparedArtifacts = $this->artifactSnapshot($root, 'web');
        $httpConfigurationPath = $root . '/apps/web/config/http.php';
        $providerDeclarationPath = $root . '/apps/providers.php';
        $dependencySyncPath = $root . '/bin/dependency-sync.php';
        $httpConfigurationSource = file_get_contents($httpConfigurationPath);
        $providerDeclarationSource = file_get_contents($providerDeclarationPath);
        $dependencySyncSource = file_get_contents($dependencySyncPath);
        self::assertIsString($httpConfigurationSource);
        self::assertIsString($providerDeclarationSource);
        self::assertIsString($dependencySyncSource);

        $sourceReadMarker = $root . '/var/web-http-source-read.marker';
        $sourceReadProbe = "<?php\nfile_put_contents("
            . var_export($sourceReadMarker, true)
            . ", 'read');\nthrow new \\RuntimeException('skeleton-http-e2e-web-source-must-not-be-loaded');\n";
        $dependencySyncMarker = $root . '/var/web-dependency-sync-invoked.marker';
        $dependencySyncProbe = "<?php\nfile_put_contents("
            . var_export($dependencySyncMarker, true)
            . ", 'invoked');\nthrow new \\RuntimeException('skeleton-http-e2e-web-dependency-sync-must-not-run');\n";

        self::write($httpConfigurationPath, $sourceReadProbe);
        self::write($providerDeclarationPath, $sourceReadProbe);
        self::write($dependencySyncPath, $dependencySyncProbe);
        $body = 'name=Coretsia+Framework&path=%2Fapi%2Fv1&empty='
            . '&user%5Bname%5D=Coretsia'
            . '&tags%5B%5D=php&tags%5B%5D=http'
            . '&numeric=123&enabled=true';
        $plainBody = 'unparsed-body-after-form';
        $response = $this->request(
            $root,
            'web',
            '/transport/probe',
            'POST',
            [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Content-Length' => (string) strlen($body),
            ],
            $body,
            null,
            '0',
            [
                [
                    'path' => '/transport/probe',
                    'method' => 'POST',
                    'headers' => [
                        'Content-Type' => 'text/plain',
                        'Content-Length' => (string) strlen($plainBody),
                    ],
                    'body' => $plainBody,
                ],
            ],
        );
        $this->assertTransportBodyResponse(
            $response,
            $body,
            [
                'empty' => '',
                'enabled' => 'true',
                'name' => 'Coretsia Framework',
                'numeric' => '123',
                'path' => '/api/v1',
                'tags' => ['php', 'http'],
                'user' => ['name' => 'Coretsia'],
            ],
        );

        $followUpResponses = $response['follow_up_responses'] ?? null;
        self::assertIsArray($followUpResponses);
        self::assertCount(1, $followUpResponses);
        $this->assertTransportBodyResponse($followUpResponses[0], $plainBody, null);

        foreach (
            [
                'value=%GGprivate-malformed-form-value',
                'user=scalar&user%5Bname%5D=ambiguous-private-value',
            ] as $invalidBody
        ) {
            $invalid = $this->request(
                $root,
                'web',
                '/transport/probe',
                'POST',
                [
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'Content-Length' => (string) strlen($invalidBody),
                ],
                $invalidBody,
            );
            $this->assertTransportProblemResponse(
                $invalid,
                400,
                'Bad Request',
                $invalidBody,
            );
        }

        $oversizedBody = 'value=' . str_repeat('x', 1_048_571);
        self::assertSame(1_048_577, strlen($oversizedBody));
        $oversized = $this->request(
            $root,
            'web',
            '/transport/probe',
            'POST',
            [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Content-Length' => (string) strlen($oversizedBody),
            ],
            $oversizedBody,
        );
        $this->assertTransportProblemResponse(
            $oversized,
            413,
            'Content Too Large',
            $oversizedBody,
        );

        $jsonBody = '{"name":"Coretsia","version":8}';
        $json = $this->request(
            $root,
            'web',
            '/transport/probe',
            'POST',
            [
                'Content-Type' => 'application/json',
                'Content-Length' => (string) strlen($jsonBody),
            ],
            $jsonBody,
        );
        $this->assertTransportBodyResponse(
            $json,
            $jsonBody,
            ['name' => 'Coretsia', 'version' => 8],
        );

        $multipartBody = "--CoretsiaBoundary\r\n"
            . "Content-Disposition: form-data; name=\"name\"\r\n\r\n"
            . "Coretsia\r\n"
            . "--CoretsiaBoundary--\r\n";
        $multipart = $this->request(
            $root,
            'web',
            '/transport/probe',
            'POST',
            [
                'Content-Type' => 'multipart/form-data; boundary=CoretsiaBoundary',
                'Content-Length' => (string) strlen($multipartBody),
            ],
            $multipartBody,
        );
        $this->assertTransportBodyResponse($multipart, $multipartBody, null);

        self::assertSame($preparedArtifacts, $this->artifactSnapshot($root, 'web'));
        self::assertFileDoesNotExist($sourceReadMarker);
        self::assertFileDoesNotExist($dependencySyncMarker);

        self::write($httpConfigurationPath, $httpConfigurationSource);
        self::write($providerDeclarationPath, $providerDeclarationSource);
        self::write($dependencySyncPath, $dependencySyncSource);

        $configuration['request']['form']['enabled'] = false;
        SkeletonHttpConsumerFixture::writePhpArray(
            $root . '/apps/web/config/http.php',
            $configuration,
        );
        $this->prepare($root, 'web', 3);

        $disabledArtifacts = $this->artifactSnapshot($root, 'web');
        self::write($httpConfigurationPath, $sourceReadProbe);
        self::write($providerDeclarationPath, $sourceReadProbe);
        self::write($dependencySyncPath, $dependencySyncProbe);

        $disabled = $this->request(
            $root,
            'web',
            '/transport/probe',
            'POST',
            [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Content-Length' => (string) strlen($body),
            ],
            $body,
        );
        $this->assertTransportBodyResponse($disabled, $body, null);
        self::assertSame($disabledArtifacts, $this->artifactSnapshot($root, 'web'));

        self::assertSame($manifest, file_get_contents($root . '/composer.json'));
        self::assertSame($lock, file_get_contents($root . '/composer.lock'));
        self::assertFileDoesNotExist($sourceReadMarker);
        self::assertFileDoesNotExist($dependencySyncMarker);
        $this->assertNoRecoveryResidue($root);
    }

    private function assertInitialDependencySync(string $root): void
    {
        foreach (['plan', 'review', 'apply', 'apply'] as $operation) {
            $result = $this->runLauncher($root, [$operation]);
            self::assertSame(0, $result['exitCode'], $operation . ': ' . $result['stdout'] . $result['stderr']);
            self::assertSame('', $result['stderr']);
        }

        self::assertDirectoryDoesNotExist($root . '/var/cache/web');
        self::assertDirectoryDoesNotExist($root . '/var/cache/api');
    }

    private function assertConsumerCommands(string $root): void
    {
        foreach (['doctor', 'help', 'list'] as $command) {
            $result = $this->runLauncher($root, [$command]);
            self::assertSame(0, $result['exitCode'], $command . ': ' . $result['stderr']);
            self::assertNotSame('', $result['stdout']);
        }

        foreach (['web', 'api'] as $target) {
            foreach (
                [
                    ['config:validate', '--target=' . $target],
                    ['config:debug', '--target=' . $target],
                    ['config:hash', '--target=' . $target],
                    ['debug:modules', '--target=' . $target],
                ] as $arguments
            ) {
                $result = $this->runLauncher($root, $arguments);
                self::assertSame(0, $result['exitCode'], implode(' ', $arguments) . ': ' . $result['stderr']);
                self::assertNotSame('', $result['stdout']);
                $this->runJsonCommand($root, $arguments, $arguments[0], $target);
            }
        }

        $workflows = $this->runLauncher($root, ['workflow:list']);
        self::assertSame(0, $workflows['exitCode'], $workflows['stderr']);
        self::assertStringContainsString('prepare-api', $workflows['stdout']);
        self::assertStringContainsString('prepare-web', $workflows['stdout']);
        self::assertLessThan(
            strpos($workflows['stdout'], 'prepare-web'),
            strpos($workflows['stdout'], 'prepare-api'),
        );

        $consoleConfiguration = SkeletonHttpConsumerFixture::readPhpArray(
            $root . '/apps/console/config/cli.php',
        );
        $definitions = $consoleConfiguration['workflows']['definitions'] ?? null;

        self::assertIsArray($definitions);
        self::assertSame(['prepare-web', 'prepare-api'], array_keys($definitions));

        self::assertSame(
            [
                ['command' => 'config:compile', 'arguments' => [], 'options' => ['target' => 'web']],
                ['command' => 'routes:validate', 'arguments' => [], 'options' => ['app' => 'web']],
                ['command' => 'routes:compile', 'arguments' => [], 'options' => ['app' => 'web']],
                ['command' => 'cache:verify', 'arguments' => [], 'options' => ['target' => 'web']],
            ],
            $definitions['prepare-web']['steps'] ?? null,
        );

        self::assertSame(
            [
                ['command' => 'config:compile', 'arguments' => [], 'options' => ['target' => 'api']],
                ['command' => 'routes:validate', 'arguments' => [], 'options' => ['app' => 'api']],
                ['command' => 'routes:compile', 'arguments' => [], 'options' => ['app' => 'api']],
                ['command' => 'cache:verify', 'arguments' => [], 'options' => ['target' => 'api']],
            ],
            $definitions['prepare-api']['steps'] ?? null,
        );
    }

    private function assertApplicationProviderComposition(string $root): void
    {
        $result = $this->runConsumerPhp(
            $root,
            <<<'PHP'
                $root = getcwd();
                $providerClass = 'App\\Home\\Provider\\HomeServiceProvider';
                $consoleProviderAutoloaded = false;
                $watcher = static function (string $class) use (&$consoleProviderAutoloaded, $providerClass): void {
                    if ($class === $providerClass) {
                        $consoleProviderAutoloaded = true;
                    }
                };

                spl_autoload_register($watcher, true, true);
                try {
                    $console = new \Coretsia\Kernel\Ops\KernelOpsHostBooter()->bootForTarget(
                        new \Coretsia\Kernel\Ops\KernelOpsHostInput($root),
                        \Coretsia\Kernel\Boot\AppTarget::Console,
                    );
                } finally {
                    spl_autoload_unregister($watcher);
                }

                if (!$console instanceof \Coretsia\Foundation\Container\Container) {
                    throw new \RuntimeException('skeleton-http-console-source-container-invalid');
                }

                $tagEntries = static fn (array $entries): array => array_map(
                    static fn (\Coretsia\Foundation\Tag\TaggedService $entry): array => [
                        'id' => $entry->id(),
                        'priority' => $entry->priority(),
                        'meta' => $entry->meta(),
                    ],
                    $entries,
                );

                $consoleRouteProviderId = 'App\\Home\\Routing\\HomeRouteProvider';
                $consoleTags = $console->get(\Coretsia\Foundation\Tag\TagRegistry::class);

                $consoleState = [
                    'module_plan' => $console->get(\Coretsia\Kernel\Module\ModulePlan::class)->toArray(),
                    'provider_autoloaded' => $consoleProviderAutoloaded,
                    'service_ids' => array_values(array_intersect(
                        $console->serviceIds(),
                        ['home', $consoleRouteProviderId],
                    )),
                    'action_tags' => $tagEntries(
                        $consoleTags->all(\Coretsia\Foundation\Tag\ReservedTags::HTTP_APP_ACTION),
                    ),
                    'route_provider_tags' => array_values(array_filter(
                        $tagEntries(
                            $consoleTags->all(\Coretsia\Foundation\Tag\ReservedTags::ROUTING_ROUTE_PROVIDER),
                        ),
                        static fn (array $entry): bool => $entry['id'] === $consoleRouteProviderId,
                    )),
                ];

                $inspectTarget = static function (
                    \Coretsia\Kernel\Boot\AppTarget $target,
                ) use ($root, $tagEntries): array {
                    $host = new \Coretsia\Kernel\Ops\KernelOpsHostBooter()->bootForTarget(
                        new \Coretsia\Kernel\Ops\KernelOpsHostInput($root),
                        $target,
                    );

                    if (!$host instanceof \Coretsia\Foundation\Container\Container) {
                        throw new \RuntimeException('skeleton-http-target-source-container-invalid');
                    }

                    $actionId = \App\Home\Http\Action\HomeAction::ID;
                    $routeProviderId = \App\Home\Routing\HomeRouteProvider::class;

                    $tags = $host->get(\Coretsia\Foundation\Tag\TagRegistry::class);
                    $execution = $host->get(\Coretsia\Kernel\Ops\KernelOpsExecutionServices::class);

                    $resolution = $execution->moduleResolutionOrchestrator()->resolve(
                        $host->get(\Coretsia\Kernel\Boot\BootstrapConfig::class),
                    );

                    $graph = $execution->runtimeContainerGraphCompiler()->compile(
                        $resolution,
                        $host->get(\Coretsia\Contracts\Config\ConfigRepositoryInterface::class)->all(),
                        $root,
                    )->toArray();

                    $routeProvider = $host->get($routeProviderId);
                    $routes = $routeProvider->routes();

                    if (!is_array($routes) || count($routes) !== 1) {
                        throw new \RuntimeException('skeleton-http-home-routes-invalid');
                    }

                    $action = $host->get($actionId);
                    $actionResult = $action();

                    $actionTags = $tagEntries(
                        $tags->all(\Coretsia\Foundation\Tag\ReservedTags::HTTP_APP_ACTION),
                    );

                    $routeProviderTags = array_values(array_filter(
                        $tagEntries(
                            $tags->all(\Coretsia\Foundation\Tag\ReservedTags::ROUTING_ROUTE_PROVIDER),
                        ),
                        static fn (array $entry): bool => $entry['id'] === $routeProviderId,
                    ));

                    $sourceGraph = [
                        'services' => [
                            $actionId => $graph['services'][$actionId] ?? null,
                            $routeProviderId => $graph['services'][$routeProviderId] ?? null,
                        ],
                        'tags' => [
                            \Coretsia\Foundation\Tag\ReservedTags::HTTP_APP_ACTION =>
                                $graph['tags'][\Coretsia\Foundation\Tag\ReservedTags::HTTP_APP_ACTION] ?? [],
                            \Coretsia\Foundation\Tag\ReservedTags::ROUTING_ROUTE_PROVIDER => array_values(
                                array_filter(
                                    $graph['tags'][\Coretsia\Foundation\Tag\ReservedTags::ROUTING_ROUTE_PROVIDER] ?? [],
                                    static fn (array $entry): bool => ($entry['id'] ?? null) === $routeProviderId,
                                ),
                            ),
                        ],
                    ];

                    $runtimeInput = new \Coretsia\Kernel\Boot\ArtifactRuntimeInputResolver()->resolve(
                        new \Coretsia\Kernel\Boot\BootstrapInput($root, $target),
                    );

                    $runtime = new \Coretsia\Kernel\Boot\ArtifactRuntimeBooter()->boot($runtimeInput);

                    if (!$runtime instanceof \Coretsia\Foundation\Container\Container) {
                        throw new \RuntimeException('skeleton-http-target-runtime-container-invalid');
                    }

                    $runtimeTags = $runtime->get(\Coretsia\Foundation\Tag\TagRegistry::class);
                    $runtimeAction = $runtime->get($actionId);
                    $runtimeRouteProvider = $runtime->get($routeProviderId);

                    return [
                        'target' => $target->value,
                        'service_ids' => array_values(array_intersect(
                            $host->serviceIds(),
                            [$actionId, $routeProviderId],
                        )),
                        'action_id' => $actionId,
                        'action_class' => get_debug_type($action),
                        'route_handler' => $routes[0]->handler(),
                        'action_result_type' => is_string($actionResult)
                            ? 'string'
                            : (is_array($actionResult) ? 'array' : 'other'),
                        'action_tags' => $actionTags,
                        'route_provider_tags' => $routeProviderTags,
                        'module_manifest' => $resolution->manifest()->toArray(),
                        'module_plan' => $resolution->plan()->toArray(),
                        'source_graph' => $sourceGraph,
                        'runtime_service_ids' => array_values(array_intersect(
                            $runtime->serviceIds(),
                            [$actionId, $routeProviderId],
                        )),
                        'runtime_action_tags' => $tagEntries(
                            $runtimeTags->all(\Coretsia\Foundation\Tag\ReservedTags::HTTP_APP_ACTION),
                        ),
                        'runtime_route_provider_tags' => array_values(array_filter(
                            $tagEntries(
                                $runtimeTags->all(\Coretsia\Foundation\Tag\ReservedTags::ROUTING_ROUTE_PROVIDER),
                            ),
                            static fn (array $entry): bool => $entry['id'] === $routeProviderId,
                        )),
                        'runtime_action_invokable' => is_object($runtimeAction) && is_callable($runtimeAction),
                        'runtime_action_class' => get_debug_type($runtimeAction),
                        'runtime_route_provider_registered' =>
                            $runtimeRouteProvider instanceof \App\Home\Routing\HomeRouteProvider
                            && $runtimeRouteProvider instanceof \Coretsia\Contracts\Routing\RouteProviderInterface,
                        'runtime_module_plan' => $runtime->get(\Coretsia\Kernel\Module\ModulePlan::class)->toArray(),
                    ];
                };

                echo json_encode(
                    [
                        'console' => $consoleState,
                        'web' => $inspectTarget(\Coretsia\Kernel\Boot\AppTarget::Web),
                        'api' => $inspectTarget(\Coretsia\Kernel\Boot\AppTarget::Api),
                    ],
                    JSON_THROW_ON_ERROR,
                );
                PHP,
        );

        self::assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        self::assertStringEndsWith("\n", $result['stderr']);
        self::assertStringNotContainsString("\r", $result['stderr']);

        $compileTargets = [];

        foreach (explode("\n", substr($result['stderr'], 0, -1)) as $line) {
            self::assertNotSame('', $line);

            $record = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($record);
            self::assertSame($line . "\n", StableJsonEncoder::encodeStableMap($record));
            self::assertTrue(LogRecordPolicy::isValidCanonicalRecord($record));

            self::assertSame('kernel.container.compile', $record['message']);
            self::assertSame('info', $record['level']);
            self::assertSame('success', $record['context']['outcome'] ?? null);
            self::assertSame($record['app_target'], $record['service_name']);
            self::assertNull($record['correlation_id']);
            self::assertNull($record['uow_id']);
            self::assertNull($record['uow_type']);

            $compileTargets[] = $record['app_target'];
        }

        self::assertSame(['web', 'api'], $compileTargets);

        $states = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($states);

        $console = $states['console'] ?? null;
        self::assertIsArray($console);
        self::assertFalse($console['provider_autoloaded'] ?? true);
        self::assertSame([], $console['service_ids'] ?? null);
        self::assertSame([], $console['action_tags'] ?? null);
        self::assertSame([], $console['route_provider_tags'] ?? null);
        self::assertSame('console', $console['module_plan']['app'] ?? null);
        self::assertSame([], $console['module_plan']['excluded'] ?? null);

        $consoleModules = $console['module_plan']['enabled'] ?? null;
        self::assertIsArray($consoleModules);
        self::assertContains('platform.cli', $consoleModules);
        self::assertNotContains('platform.http', $consoleModules);
        self::assertNotContains('platform.http-app', $consoleModules);
        self::assertNotContains('platform.problem-details', $consoleModules);
        self::assertNotContains('platform.routing', $consoleModules);

        $routeProviderId = 'App\\Home\\Routing\\HomeRouteProvider';

        $expectedActionTag = [
            ['id' => 'home', 'priority' => 0, 'meta' => []],
        ];

        $expectedRouteProviderTag = [
            ['id' => $routeProviderId, 'priority' => 0, 'meta' => []],
        ];

        foreach (['web', 'api'] as $target) {
            $state = $states[$target] ?? null;
            self::assertIsArray($state);

            self::assertSame($target, $state['target'] ?? null);
            self::assertContains('home', $state['service_ids'] ?? []);
            self::assertContains($routeProviderId, $state['service_ids'] ?? []);

            self::assertSame('home', $state['action_id'] ?? null);
            self::assertSame(
                'App\\Home\\Http\\Action\\HomeAction',
                $state['action_class'] ?? null,
            );
            self::assertSame($state['action_id'], $state['route_handler'] ?? null);
            self::assertSame(
                'App\\Home\\Http\\Action\\HomeAction',
                $state['runtime_action_class'] ?? null,
            );

            self::assertSame($expectedActionTag, $state['action_tags'] ?? null);
            self::assertSame($expectedRouteProviderTag, $state['route_provider_tags'] ?? null);
            self::assertSame($expectedActionTag, $state['runtime_action_tags'] ?? null);
            self::assertSame($expectedRouteProviderTag, $state['runtime_route_provider_tags'] ?? null);

            self::assertContains('home', $state['runtime_service_ids'] ?? []);
            self::assertContains($routeProviderId, $state['runtime_service_ids'] ?? []);

            self::assertTrue($state['runtime_action_invokable'] ?? false);
            self::assertTrue($state['runtime_route_provider_registered'] ?? false);

            self::assertSame($target === 'web' ? 'string' : 'array', $state['action_result_type'] ?? null);
            self::assertSame($target, $state['module_plan']['app'] ?? null);
            self::assertSame($state['module_plan'] ?? null, $state['runtime_module_plan'] ?? null);

            $runtimeModules = $state['runtime_module_plan']['enabled'] ?? null;
            self::assertIsArray($runtimeModules);
            self::assertNotContains('platform.cli', $runtimeModules);
            self::assertContains('platform.http', $runtimeModules);
            self::assertContains('platform.http-app', $runtimeModules);
            self::assertContains('platform.problem-details', $runtimeModules);
            self::assertContains('platform.routing', $runtimeModules);

            $moduleState = json_encode(
                [
                    'manifest' => $state['module_manifest'] ?? null,
                    'plan' => $state['module_plan'] ?? null,
                ],
                JSON_THROW_ON_ERROR,
            );

            self::assertStringNotContainsString('App\\Home\\', $moduleState);
            self::assertStringNotContainsString('app.home', $moduleState);

            $generationId = trim(
                (string) file_get_contents(
                    $root . '/var/cache/' . $target . '/current',
                ),
            );

            $compiledArtifact = SkeletonHttpConsumerFixture::readPhpArray(
                $root . '/var/cache/' . $target . '/generations/' . $generationId . '/container.php',
            );

            $compiledPayload = $compiledArtifact['payload'] ?? null;
            self::assertIsArray($compiledPayload);

            $moduleManifestArtifact = SkeletonHttpConsumerFixture::readPhpArray(
                $root . '/var/cache/' . $target . '/generations/' . $generationId . '/module-manifest.php',
            );

            $moduleManifestState = json_encode(
                $moduleManifestArtifact['payload'] ?? null,
                JSON_THROW_ON_ERROR,
            );

            self::assertStringNotContainsString('App\\Home\\', $moduleManifestState);
            self::assertStringNotContainsString('app.home', $moduleManifestState);

            $sourceGraph = $state['source_graph'] ?? null;
            self::assertIsArray($sourceGraph);

            self::assertSame(
                $sourceGraph['services']['home'] ?? null,
                $compiledPayload['services']['home'] ?? null,
            );

            self::assertSame(
                $sourceGraph['services'][$routeProviderId] ?? null,
                $compiledPayload['services'][$routeProviderId] ?? null,
            );

            self::assertSame(
                $sourceGraph['tags']['http_app.action'] ?? null,
                $compiledPayload['tags']['http_app.action'] ?? null,
            );

            $compiledRouteProviderTags = array_values(
                array_filter(
                    $compiledPayload['tags']['routing.route_provider'] ?? [],
                    static fn (array $entry): bool => ($entry['id'] ?? null) === $routeProviderId,
                ),
            );

            self::assertSame(
                $sourceGraph['tags']['routing.route_provider'] ?? null,
                $compiledRouteProviderTags,
            );
        }
    }

    private function assertShippedComposition(string $root): void
    {
        $providers = file_get_contents($root . '/apps/providers.php');
        self::assertIsString($providers);
        self::assertStringContainsString('HomeServiceProvider', $providers);
        self::assertStringNotContainsString('HomeRouteProvider', $providers);
        self::assertSame(
            $providers,
            file_get_contents($root . '/apps/providers.php'),
            'Dependency operations must not rewrite the shipped provider declaration.',
        );

        self::assertSame(
            [
                'web' => ['App\\Home\\Provider\\HomeServiceProvider'],
                'api' => ['App\\Home\\Provider\\HomeServiceProvider'],
            ],
            SkeletonHttpConsumerFixture::readPhpArray($root . '/apps/providers.php'),
        );

        $manifestSource = file_get_contents($root . '/composer.json');
        self::assertIsString($manifestSource);
        self::assertStringNotContainsString('HomeRouteProvider', $manifestSource);

        $manifest = json_decode($manifestSource, true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('coretsia/skeleton', $manifest['require'] ?? []);
        self::assertSame('^1.8', $manifest['require']['nyholm/psr7'] ?? null);
        self::assertArrayNotHasKey('http_app', $manifest['extra']['coretsia'] ?? []);

        foreach (['web', 'api'] as $target) {
            $http = require $root . '/apps/' . $target . '/config/http.php';
            self::assertSame('nyholm', $http['factory'] ?? null);
        }

        $application = require $root . '/config/app.php';
        self::assertSame(['api', 'console', 'web'], $application['activeTargets']);

        $consoleOverrides = $application['moduleOverrides']['console'] ?? [];
        self::assertIsArray($consoleOverrides);
        self::assertSame([], $consoleOverrides['include'] ?? []);
        self::assertSame([], $consoleOverrides['exclude'] ?? []);

        $moduleOverrides = json_encode($application['moduleOverrides'] ?? [], JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('App\\Home\\', $moduleOverrides);
        self::assertStringNotContainsString('app.home', $moduleOverrides);

        self::assertFileDoesNotExist($root . '/config/http.php');
    }

    private function replaceImplementation(string $root, string $selection, string $package, string $version): void
    {
        $remove = $this->composer($root, ['remove', 'nyholm/psr7', '--no-interaction', '--no-scripts', '--no-plugins']);
        self::assertSame(0, $remove['exitCode'], $remove['stdout'] . $remove['stderr']);

        $install = $this->composer(
            $root,
            ['require', $package . ':' . $version, '--prefer-dist', '--no-interaction', '--no-scripts', '--no-plugins'],
        );
        self::assertSame(0, $install['exitCode'], $install['stdout'] . $install['stderr']);

        foreach (['web', 'api'] as $target) {
            $configuration = require $root . '/apps/' . $target . '/config/http.php';
            $configuration['factory'] = $selection;
            self::writePhpArray($root . '/apps/' . $target . '/config/http.php', $configuration);
        }

        $lock = file_get_contents($root . '/composer.lock');
        self::assertIsString($lock);
        self::assertStringNotContainsString('"name": "nyholm/psr7"', $lock);
    }

    private function installExternalFactoryProvider(string $root): void
    {
        self::write(
            $root . '/src/Testing/ExternalPsrFactoryProvider.php',
            <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Testing;

            use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
            use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
            use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
            use GuzzleHttp\Psr7\HttpFactory;
            use Psr\Http\Message\ResponseFactoryInterface;
            use Psr\Http\Message\ServerRequestFactoryInterface;
            use Psr\Http\Message\StreamFactoryInterface;
            use Psr\Http\Message\UriFactoryInterface;

            final class ExternalPsrFactoryProvider implements ContainerDefinitionProviderInterface
            {
                public function define(
                    ContainerDefinitionBuilder $definitions,
                    ContainerDefinitionContext $context,
                ): void {
                    $definitions
                        ->classService(HttpFactory::class, HttpFactory::class)
                        ->alias(ResponseFactoryInterface::class, HttpFactory::class)
                        ->alias(StreamFactoryInterface::class, HttpFactory::class)
                        ->alias(ServerRequestFactoryInterface::class, HttpFactory::class)
                        ->alias(UriFactoryInterface::class, HttpFactory::class);
                }
            }
            PHP,
        );

        $providers = SkeletonHttpConsumerFixture::readPhpArray($root . '/apps/providers.php');

        self::assertSame(
            ['App\\Home\\Provider\\HomeServiceProvider'],
            $providers['web'] ?? null,
        );
        self::assertSame(
            ['App\\Home\\Provider\\HomeServiceProvider'],
            $providers['api'] ?? null,
        );

        $providers['web'][] = 'App\\Testing\\ExternalPsrFactoryProvider';
        $providers['api'][] = 'App\\Testing\\ExternalPsrFactoryProvider';

        SkeletonHttpConsumerFixture::writePhpArray($root . '/apps/providers.php', $providers);
    }

    private function installFailingExternalFactoryProvider(string $root): void
    {
        self::writeFixtureClasses(
            $root . '/src/Testing',
            [
                'FailingExternalFactoryProvider',
                'FailingServerRequestFactory',
                'FailingStreamFactory',
            ],
            <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Testing;

            use App\Bootstrap\SapiTransportException;
            use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
            use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
            use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
            use GuzzleHttp\Psr7\HttpFactory;
            use Psr\Http\Message\ResponseFactoryInterface;
            use Psr\Http\Message\ServerRequestFactoryInterface;
            use Psr\Http\Message\ServerRequestInterface;
            use Psr\Http\Message\StreamFactoryInterface;
            use Psr\Http\Message\StreamInterface;
            use Psr\Http\Message\UriFactoryInterface;

            final class FailingExternalFactoryProvider implements ContainerDefinitionProviderInterface
            {
                public function define(
                    ContainerDefinitionBuilder $definitions,
                    ContainerDefinitionContext $context,
                ): void {
                    $definitions
                        ->classService(HttpFactory::class, HttpFactory::class)
                        ->alias(ResponseFactoryInterface::class, HttpFactory::class)
                        ->alias(UriFactoryInterface::class, HttpFactory::class)
                        ->classService(
                            FailingServerRequestFactory::class,
                            FailingServerRequestFactory::class,
                        )
                        ->alias(ServerRequestFactoryInterface::class, FailingServerRequestFactory::class)
                        ->classService(FailingStreamFactory::class, FailingStreamFactory::class)
                        ->alias(StreamFactoryInterface::class, FailingStreamFactory::class);
                }
            }

            final class FailingServerRequestFactory implements ServerRequestFactoryInterface
            {
                private HttpFactory $factory;

                public function __construct()
                {
                    $failure = $_SERVER['HTTP_X_CORETSIA_TEST_FACTORY_FAILURE'] ?? null;

                    if ($failure === 'construction-invalid-request') {
                        throw SapiTransportException::invalidRequest();
                    }

                    if ($failure === 'construction-not-ready') {
                        throw SapiTransportException::notReady();
                    }

                    $this->factory = new HttpFactory();
                }

                public function createServerRequest(
                    string $method,
                    $uri,
                    array $serverParams = [],
                ): ServerRequestInterface {
                    return $this->factory->createServerRequest($method, $uri, $serverParams);
                }
            }

            final class FailingStreamFactory implements StreamFactoryInterface
            {
                private HttpFactory $factory;

                public function __construct()
                {
                    $this->factory = new HttpFactory();
                }

                public function createStream(string $content = ''): StreamInterface
                {
                    return $this->factory->createStream($content);
                }

                public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
                {
                    return $this->factory->createStreamFromFile($filename, $mode);
                }

                public function createStreamFromResource($resource): StreamInterface
                {
                    if (($_SERVER['HTTP_X_CORETSIA_TEST_FACTORY_FAILURE'] ?? null) === 'stream-invalid-request') {
                        throw SapiTransportException::invalidRequest();
                    }

                    return $this->factory->createStreamFromResource($resource);
                }
            }
            PHP,
        );

        $providers = SkeletonHttpConsumerFixture::readPhpArray($root . '/apps/providers.php');
        self::assertSame(
            ['App\\Home\\Provider\\HomeServiceProvider'],
            $providers['web'] ?? null,
        );
        self::assertSame(
            ['App\\Home\\Provider\\HomeServiceProvider'],
            $providers['api'] ?? null,
        );

        $providers['api'][] = 'App\\Testing\\FailingExternalFactoryProvider';
        SkeletonHttpConsumerFixture::writePhpArray($root . '/apps/providers.php', $providers);
    }

    private function installCanonicalErrorProbeProvider(string $root): void
    {
        self::writeFixtureClasses(
            $root . '/src/Testing',
            [
                'CanonicalErrorProbe',
                'CanonicalErrorProbeException',
                'CountingResponse',
            ],
            <<<'PHP'
                <?php

                declare(strict_types=1);

                namespace App\Testing;

                use Coretsia\Contracts\Observability\Errors\ErrorDescriptor;
                use Coretsia\Contracts\Observability\Errors\ErrorHandlingContext;
                use Coretsia\Contracts\Observability\Errors\ErrorReporterPortInterface;
                use Coretsia\Contracts\Observability\Errors\ErrorSeverity;
                use Coretsia\Contracts\Observability\Errors\ExceptionMapperInterface;
                use Coretsia\Contracts\Routing\RouteDefinition;
                use Coretsia\Contracts\Routing\RouteProviderInterface;
                use Coretsia\Contracts\Runtime\Hook\AfterUowHookInterface;
                use Coretsia\Contracts\Runtime\Hook\BeforeUowHookInterface;
                use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
                use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
                use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
                use Coretsia\Foundation\Tag\ReservedTags;
                use GuzzleHttp\Psr7\HttpFactory;
                use Psr\Http\Message\ResponseFactoryInterface;
                use Psr\Http\Message\ResponseInterface;
                use Psr\Http\Message\ServerRequestFactoryInterface;
                use Psr\Http\Message\StreamFactoryInterface;
                use Psr\Http\Message\StreamInterface;
                use Psr\Http\Message\UriFactoryInterface;
                use Throwable;

                final class CanonicalErrorProbe implements
                    ContainerDefinitionProviderInterface,
                    RouteProviderInterface,
                    BeforeUowHookInterface,
                    AfterUowHookInterface,
                    ExceptionMapperInterface,
                    ErrorReporterPortInterface,
                    ResponseFactoryInterface
                {
                    private const string LOG_FILE = '/var/canonical-error-probe.log';

                    public function define(
                        ContainerDefinitionBuilder $definitions,
                        ContainerDefinitionContext $context,
                    ): void {
                        $definitions
                            ->classService('test.canonical-error.action', self::class)
                            ->tag(
                                ReservedTags::HTTP_APP_ACTION,
                                'test.canonical-error.action',
                                priority: 0,
                                meta: [],
                            )
                            ->tag(
                                ReservedTags::ERROR_MAPPER,
                                'test.canonical-error.action',
                                priority: 0,
                                meta: [],
                            )
                            ->tag(
                                ReservedTags::ROUTING_ROUTE_PROVIDER,
                                'test.canonical-error.action',
                                priority: 0,
                                meta: [],
                            )
                            ->tag(
                                ReservedTags::KERNEL_HOOK_BEFORE_UOW,
                                'test.canonical-error.action',
                                priority: 0,
                                meta: [],
                            )
                            ->tag(
                                ReservedTags::KERNEL_HOOK_AFTER_UOW,
                                'test.canonical-error.action',
                                priority: 0,
                                meta: [],
                            )
                            ->classService(ErrorReporterPortInterface::class, self::class)
                            ->alias(ResponseFactoryInterface::class, 'test.canonical-error.action')
                            ->classService(HttpFactory::class, HttpFactory::class)
                            ->alias(StreamFactoryInterface::class, HttpFactory::class)
                            ->alias(ServerRequestFactoryInterface::class, HttpFactory::class)
                            ->alias(UriFactoryInterface::class, HttpFactory::class);
                    }

                    public function id(): string
                    {
                        return 'app.testing.canonical-error.routes';
                    }

                    /** @return list<RouteDefinition> */
                    public function routes(): array
                    {
                        return [
                            new RouteDefinition(
                                name: 'testing.canonical-error',
                                methods: ['GET'],
                                pathTemplate: '/canonical-error',
                                handler: 'test.canonical-error.action',
                            ),
                        ];
                    }

                    public function __invoke(): never
                    {
                        self::record('action');
                        throw new CanonicalErrorProbeException('PRIVATE_CANONICAL_ERROR_MESSAGE');
                    }

                    public function map(
                        Throwable $throwable,
                        ?ErrorHandlingContext $context = null,
                    ): ?ErrorDescriptor {
                        if (!$throwable instanceof CanonicalErrorProbeException) {
                            return null;
                        }

                        self::record('mapper');

                        return new ErrorDescriptor(
                            code: 'APP_TEST_THROWABLE',
                            message: 'Private application error details.',
                            severity: ErrorSeverity::Error,
                            httpStatus: 500,
                            extensions: [],
                        );
                    }

                    public function report(
                        ErrorDescriptor $descriptor,
                        ?ErrorHandlingContext $context = null,
                    ): void {
                        self::record('report:' . $descriptor->code());
                    }

                    public function beforeUow(array $context): void
                    {
                        self::record('before:' . ($context['type'] ?? 'unknown'));
                    }

                    public function afterUow(array $context, array $result): void
                    {
                        self::record(
                            'after:' . ($context['type'] ?? 'unknown') . ':' . ($result['outcome'] ?? 'unknown'),
                        );
                    }

                    public function createResponse(int $code = 200, string $reasonPhrase = ''): ResponseInterface
                    {
                        if (($_SERVER['HTTP_X_CORETSIA_TEST_RESPONSE_FACTORY_FAILURE'] ?? null) === '1') {
                            self::record('factory:failure');
                            throw new \RuntimeException('PRIVATE_RESPONSE_FACTORY_FAILURE');
                        }

                        return new CountingResponse(new HttpFactory()->createResponse($code, $reasonPhrase));
                    }

                    public static function record(string $event): void
                    {
                        $path = dirname(__DIR__, 2) . self::LOG_FILE;
                        if (file_put_contents($path, $event . "\n", FILE_APPEND | LOCK_EX) === false) {
                            throw new \RuntimeException('canonical-error-probe-record-failed');
                        }
                    }
                }

                final class CanonicalErrorProbeException extends \RuntimeException
                {
                }

                final readonly class CountingResponse implements ResponseInterface
                {
                    public function __construct(private ResponseInterface $response)
                    {
                    }

                    public function getProtocolVersion(): string
                    {
                        return $this->response->getProtocolVersion();
                    }

                    public function withProtocolVersion(string $version): ResponseInterface
                    {
                        return new self($this->response->withProtocolVersion($version));
                    }

                    public function getHeaders(): array
                    {
                        return $this->response->getHeaders();
                    }

                    public function hasHeader(string $name): bool
                    {
                        return $this->response->hasHeader($name);
                    }

                    public function getHeader(string $name): array
                    {
                        return $this->response->getHeader($name);
                    }

                    public function getHeaderLine(string $name): string
                    {
                        return $this->response->getHeaderLine($name);
                    }

                    public function withHeader(string $name, $value): ResponseInterface
                    {
                        $normalized = strtolower($name);
                        if (in_array($normalized, [
                            'x-correlation-id',
                            'x-request-id',
                            'x-content-type-options',
                            'x-frame-options',
                            'referrer-policy',
                        ], true)) {
                            CanonicalErrorProbe::record('finalize:' . $normalized);
                        }

                        return new self($this->response->withHeader($name, $value));
                    }

                    public function withAddedHeader(string $name, $value): ResponseInterface
                    {
                        return new self($this->response->withAddedHeader($name, $value));
                    }

                    public function withoutHeader(string $name): ResponseInterface
                    {
                        return new self($this->response->withoutHeader($name));
                    }

                    public function getBody(): StreamInterface
                    {
                        return $this->response->getBody();
                    }

                    public function withBody(StreamInterface $body): ResponseInterface
                    {
                        return new self($this->response->withBody($body));
                    }

                    public function getStatusCode(): int
                    {
                        return $this->response->getStatusCode();
                    }

                    public function withStatus(int $code, string $reasonPhrase = ''): ResponseInterface
                    {
                        return new self($this->response->withStatus($code, $reasonPhrase));
                    }

                    public function getReasonPhrase(): string
                    {
                        return $this->response->getReasonPhrase();
                    }
                }
                PHP,
        );

        $providers = SkeletonHttpConsumerFixture::readPhpArray($root . '/apps/providers.php');
        self::assertSame(
            ['App\\Home\\Provider\\HomeServiceProvider'],
            $providers['web'] ?? null,
        );
        self::assertSame(
            ['App\\Home\\Provider\\HomeServiceProvider'],
            $providers['api'] ?? null,
        );

        $providers['api'][] = 'App\\Testing\\CanonicalErrorProbe';
        SkeletonHttpConsumerFixture::writePhpArray($root . '/apps/providers.php', $providers);
        SkeletonHttpConsumerFixture::writePhpArray(
            $root . '/apps/api/config/errors.php',
            [
                'reporting' => [
                    'enabled' => true,
                    'min_severity' => 'info',
                    'exclude_codes' => [],
                    'sample_rate' => 10000,
                    'mapper_failures' => ['enabled' => false],
                ],
            ],
        );
    }

    private function installWorkflowFailureProbe(string $root): void
    {
        self::write(
            $root . '/src/Testing/WorkflowFailureProbe.php',
            <<<'PHP'
                <?php

                declare(strict_types=1);

                namespace App\Testing;

                use Coretsia\Contracts\Cli\Command\CommandInterface;
                use Coretsia\Contracts\Cli\Input\InputInterface;
                use Coretsia\Contracts\Cli\Output\OutputInterface;
                use Coretsia\Contracts\Kernel\Ops\Exception\KernelOpsFailedException;
                use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
                use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
                use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
                use Coretsia\Foundation\Tag\ReservedTags;

                final class WorkflowFailureProbe implements
                    ContainerDefinitionProviderInterface,
                    CommandInterface
                {
                    public const string NAME = 'test:workflow-probe';
                    public const string SUMMARY = 'Probe installed-consumer workflow failure boundaries.';
                    public const string GROUP = 'test';
                    public const bool HIDDEN = true;
                    public const array ARGUMENTS = [
                        [
                            'name' => 'mode',
                            'summary' => 'Probe execution mode.',
                            'required' => true,
                            'variadic' => false,
                        ],
                    ];
                    public const array OPTIONS = [];
                    public const array SCOPE = ['kind' => 'console', 'targets' => [['app' => 'console']], 'selector' => null];

                    public function define(
                        ContainerDefinitionBuilder $definitions,
                        ContainerDefinitionContext $context,
                    ): void {
                        $definitions
                            ->classService(self::class, self::class)
                            ->tag(
                                ReservedTags::CLI_COMMAND,
                                self::class,
                                priority: 0,
                                meta: [
                                    'name' => self::NAME,
                                    'summary' => self::SUMMARY,
                                    'group' => self::GROUP,
                                    'hidden' => self::HIDDEN,
                                    'arguments' => self::ARGUMENTS,
                                    'options' => self::OPTIONS,
                                    'scope' => self::SCOPE,
                                ],
                            );
                    }

                    public function name(): string
                    {
                        return self::NAME;
                    }

                    public function run(InputInterface $input, OutputInterface $output): int
                    {
                        $mode = $input->arguments()[0] ?? '';

                        $output->text('probe-output-' . $mode);
                        $output->json([
                            'credentials' => [
                                'password' => 'PRIVATE_WORKFLOW_PASSWORD',
                            ],
                            'safe' => 'workflow-probe-visible',
                        ]);
                        $output->error('WORKFLOW_PROBE_NOTICE', 'probe-notice-' . $mode);

                        if ($mode === 'throw') {
                            throw new KernelOpsFailedException(
                                KernelOpsFailedException::REASON_OPERATION_FAILED,
                            );
                        }

                        return 47;
                    }
                }
                PHP,
        );

        $providers = SkeletonHttpConsumerFixture::readPhpArray($root . '/apps/providers.php');
        $providers['console'] = ['App\\Testing\\WorkflowFailureProbe'];
        SkeletonHttpConsumerFixture::writePhpArray($root . '/apps/providers.php', $providers);

        $consoleConfigurationPath = $root . '/apps/console/config/cli.php';
        $consoleConfiguration = SkeletonHttpConsumerFixture::readPhpArray($consoleConfigurationPath);
        $workflows = $consoleConfiguration['workflows'] ?? null;
        self::assertIsArray($workflows);
        $definitions = $workflows['definitions'] ?? null;
        self::assertIsArray($definitions);

        $definitions['test-completed-failure'] = [
            'summary' => 'Verify completed failed-step output aggregation.',
            'steps' => [
                [
                    'command' => 'test:workflow-probe',
                    'arguments' => ['completed'],
                    'options' => [],
                ],
                [
                    'command' => 'config:hash',
                    'arguments' => [],
                    'options' => ['target' => 'api'],
                ],
            ],
        ];
        $definitions['test-propagated-failure'] = [
            'summary' => 'Verify propagated workflow execution failure handling.',
            'steps' => [
                [
                    'command' => 'test:workflow-probe',
                    'arguments' => ['throw'],
                    'options' => [],
                ],
                [
                    'command' => 'config:hash',
                    'arguments' => [],
                    'options' => ['target' => 'api'],
                ],
            ],
        ];

        $workflows['definitions'] = $definitions;
        $consoleConfiguration['workflows'] = $workflows;
        SkeletonHttpConsumerFixture::writePhpArray($consoleConfigurationPath, $consoleConfiguration);
    }

    private function assertMonorepoProductionRequirementsRemainVendorIndependent(): void
    {
        $repositoryRoot = dirname(__DIR__, 3);
        $manifestPaths = [
            'composer.json',
            'packages/framework/composer.json',
            'packages/core/contracts/composer.json',
            'packages/core/foundation/composer.json',
            'packages/core/kernel/composer.json',
            'packages/platform/cli/composer.json',
            'packages/platform/errors/composer.json',
            'packages/platform/http/composer.json',
            'packages/platform/http-app/composer.json',
            'packages/platform/logging/composer.json',
            'packages/platform/problem-details/composer.json',
            'packages/platform/redaction/composer.json',
            'packages/platform/routing/composer.json',
        ];
        $implementationRequirements = [
            ...array_column(self::IMPLEMENTATIONS, 0),
            'psr/http-factory-implementation',
            'psr/http-message-implementation',
        ];

        foreach ($manifestPaths as $relativePath) {
            $manifest = json_decode(
                (string) file_get_contents($repositoryRoot . '/' . $relativePath),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            self::assertIsArray($manifest);
            self::assertIsArray($manifest['require'] ?? null);

            foreach ($implementationRequirements as $package) {
                self::assertArrayNotHasKey(
                    $package,
                    $manifest['require'],
                    $relativePath . ' must not require a concrete PSR-7/17 implementation.',
                );
            }
        }
    }

    private function assertNoAdditionalTransportLibraries(string $manifest, string $lock): void
    {
        $manifestDocument = json_decode($manifest, true, 512, JSON_THROW_ON_ERROR);
        $lockDocument = json_decode($lock, true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($manifestDocument);
        self::assertIsArray($lockDocument);
        self::assertIsArray($manifestDocument['require'] ?? null);
        self::assertIsArray($manifestDocument['require-dev'] ?? []);
        self::assertIsArray($lockDocument['packages'] ?? null);
        self::assertIsArray($lockDocument['packages-dev'] ?? []);

        $rootRequirements = [
            ...($manifestDocument['require'] ?? []),
            ...($manifestDocument['require-dev'] ?? []),
        ];
        $lockedPackages = [
            ...($lockDocument['packages'] ?? []),
            ...($lockDocument['packages-dev'] ?? []),
        ];
        $lockedPackageNames = array_column($lockedPackages, 'name');

        foreach (
            [
                'nyholm/psr7-server',
                'laminas/laminas-httphandlerrunner',
                'http-interop/http-factory-discovery',
                'php-http/discovery',
            ] as $transportLibrary
        ) {
            self::assertArrayNotHasKey($transportLibrary, $rootRequirements);
            self::assertNotContains($transportLibrary, $lockedPackageNames);
        }

        foreach ([...array_keys($rootRequirements), ...$lockedPackageNames] as $packageName) {
            self::assertIsString($packageName);
            self::assertDoesNotMatchRegularExpression(
                '/\Acoretsia\/psr-?7(?:-|$)/',
                $packageName,
            );
        }
    }

    private function installTransportProbe(
        string $root,
        string $target = 'api',
        bool $observeUnitOfWork = false,
    ): void {
        self::writeFixtureClasses(
            $root . '/src/Testing',
            [
                'TransportProbeProvider',
                'TransportUnitOfWorkProbeProvider',
                'TransportUnitOfWorkProbe',
                'TransportProbeAction',
                'TransportResponseAction',
                'NonSeekableResponseStream',
                'FaultyResponseStream',
                'TransportProbeRouteProvider',
            ],
            <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Testing;

            use Coretsia\Contracts\Routing\RouteDefinition;
            use Coretsia\Contracts\Routing\RouteProviderInterface;
            use Coretsia\Contracts\Runtime\Hook\BeforeUowHookInterface;
            use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
            use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
            use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
            use Coretsia\Foundation\Container\Definition\ContainerValueReference;
            use Coretsia\Foundation\Tag\ReservedTags;
            use Psr\Http\Message\ResponseFactoryInterface;
            use Psr\Http\Message\ResponseInterface;
            use Psr\Http\Message\ServerRequestInterface;
            use Psr\Http\Message\StreamFactoryInterface;
            use Psr\Http\Message\StreamInterface;

            final class TransportProbeProvider implements ContainerDefinitionProviderInterface
            {
                public function define(
                    ContainerDefinitionBuilder $definitions,
                    ContainerDefinitionContext $context,
                ): void {
                    $definitions
                        ->requireService(ResponseFactoryInterface::class)
                        ->requireService(StreamFactoryInterface::class)
                        ->classService('test.transport.probe', TransportProbeAction::class)
                        ->tag(
                            ReservedTags::HTTP_APP_ACTION,
                            'test.transport.probe',
                            priority: 0,
                            meta: [],
                        )
                        ->classService(
                            'test.transport.response',
                            TransportResponseAction::class,
                            arguments: [
                                ContainerValueReference::service(ResponseFactoryInterface::class),
                                ContainerValueReference::service(StreamFactoryInterface::class),
                            ],
                        )
                        ->tag(
                            ReservedTags::HTTP_APP_ACTION,
                            'test.transport.response',
                            priority: 0,
                            meta: [],
                        )
                        ->classService(TransportProbeRouteProvider::class, TransportProbeRouteProvider::class)
                        ->tag(
                            ReservedTags::ROUTING_ROUTE_PROVIDER,
                            TransportProbeRouteProvider::class,
                            priority: 0,
                            meta: [],
                        );
                }
            }

            final class TransportUnitOfWorkProbeProvider implements ContainerDefinitionProviderInterface
            {
                public function define(
                    ContainerDefinitionBuilder $definitions,
                    ContainerDefinitionContext $context,
                ): void {
                    $definitions
                        ->classService(TransportUnitOfWorkProbe::class, TransportUnitOfWorkProbe::class)
                        ->tag(
                            ReservedTags::KERNEL_HOOK_BEFORE_UOW,
                            TransportUnitOfWorkProbe::class,
                            priority: 0,
                            meta: [],
                        );
                }
            }

            final class TransportUnitOfWorkProbe implements BeforeUowHookInterface
            {
                /** @param array<string, mixed> $context */
                public function beforeUow(array $context): void
                {
                    $root = getcwd();

                    if (!is_string($root)) {
                        throw new \RuntimeException('transport-unit-of-work-probe-root-invalid');
                    }

                    if (file_put_contents($root . '/var/http-unit-of-work-started.marker', 'started') === false) {
                        throw new \RuntimeException('transport-unit-of-work-probe-write-failed');
                    }
                }
            }

            final class TransportProbeAction
            {
                /** @return array<string, mixed> */
                public function __invoke(ServerRequestInterface $request, string $segment): array
                {
                    $dispatchMarker = $request->getHeaderLine('X-Coretsia-Test-Dispatch-Marker');

                    if ($dispatchMarker !== '') {
                        file_put_contents($dispatchMarker, 'dispatched');
                    }

                    return [
                        'method' => $request->getMethod(),
                        'request_target' => $request->getRequestTarget(),
                        'uri_scheme' => $request->getUri()->getScheme(),
                        'uri_host' => $request->getUri()->getHost(),
                        'uri_port' => $request->getUri()->getPort(),
                        'uri_authority' => $request->getUri()->getAuthority(),
                        'uri_path' => $request->getUri()->getPath(),
                        'uri_query' => $request->getUri()->getQuery(),
                        'host_header' => $request->getHeader('host'),
                        'segment' => $segment,
                        'content_type' => $request->getHeader('content-type'),
                        'content_length' => $request->getHeader('content-length'),
                        'parsed_body' => $request->getParsedBody(),
                        'body_base64' => base64_encode($request->getBody()->getContents()),
                    ];
                }
            }

            final class TransportResponseAction
            {
                public function __construct(
                    private ResponseFactoryInterface $responses,
                    private StreamFactoryInterface $streams,
                ) {
                }

                public function __invoke(ServerRequestInterface $request, string $case): ResponseInterface
                {
                    return match ($case) {
                        'cookies' => $this->response(201, 'cookie-response-body')
                            ->withHeader('Set-Cookie', [
                                'session=first; Path=/; HttpOnly; SameSite=Lax',
                                'theme=dark; Path=/; SameSite=Lax',
                            ]),
                        'seekable' => $this->seekableResponse(),
                        'non-seekable' => $this->nonSeekableResponse(),
                        'redirect' => $this->response(307, 'redirect-response-body')
                            ->withHeader('Location', '/destination?encoded=%2F&plus=a+b'),
                        'head' => $this->bodylessCandidate(200, 'head-response-body'),
                        'no-content' => $this->response(204, 'body-must-not-be-emitted'),
                        'reset-content' => $this->bodylessCandidate(205, 'body-must-not-be-emitted')
                            ->withHeader('Content-Length', '0'),
                        'not-modified' => $this->bodylessCandidate(304, 'not-modified-representation'),
                        'informational-100' => $this->response(100, 'unsupported-informational-response'),
                        'informational-101' => $this->response(101, 'unsupported-protocol-upgrade-response')
                            ->withHeader('Connection', 'Upgrade')
                            ->withHeader('Upgrade', 'websocket'),
                        'informational-102' => $this->response(102, 'unsupported-informational-response'),
                        'informational-103' => $this->response(103, 'unsupported-informational-response'),
                        'connect' => $this->response(200, 'unsupported-connect-tunnel')
                            ->withHeader('Connection', 'Upgrade')
                            ->withHeader('Upgrade', 'websocket'),
                        'partial-output' => $this->partialOutputResponse(),
                        'buffered-output' => $this->bufferedOutputResponse(),
                        'zero-progress' => $this->faultyStreamResponse('zero-progress'),
                        'failed-read' => $this->faultyStreamResponse('failed-read'),
                        default => $this->response(404, 'unknown-response-case'),
                    };
                }

                private function seekableResponse(): ResponseInterface
                {
                    $body = str_repeat('seekable-stream-chunk-', 500);
                    $stream = $this->streams->createStream($body);

                    if (!$stream->isReadable() || !$stream->isSeekable()) {
                        throw new \RuntimeException('transport-response-seekable-stream-invalid');
                    }

                    $stream->read(7);

                    return $this->response(200, '', $stream)
                        ->withHeader('Content-Length', (string) strlen($body));
                }

                private function nonSeekableResponse(): ResponseInterface
                {
                    $body = str_repeat('non-seekable-stream-chunk-', 500);
                    $stream = new NonSeekableResponseStream($body);

                    if (!$stream->isReadable() || $stream->isSeekable()) {
                        throw new \RuntimeException('transport-response-non-seekable-stream-invalid');
                    }

                    return $this->response(200, '', $stream)
                        ->withHeader('Content-Length', (string) strlen($body));
                }

                private function partialOutputResponse(): ResponseInterface
                {
                    echo 'partial-output-before-response';

                    while (ob_get_level() > 0) {
                        if (!ob_end_flush()) {
                            throw new \RuntimeException('transport-response-partial-output-flush-failed');
                        }
                    }

                    flush();

                    return $this->response(200, 'response-must-not-be-emitted');
                }

                private function bufferedOutputResponse(): ResponseInterface
                {
                    if (!ob_start()) {
                        throw new \RuntimeException('transport-response-buffer-start-failed');
                    }

                    echo 'buffered-output-before-response';

                    return $this->response(200, 'response-must-not-be-emitted');
                }

                private function faultyStreamResponse(string $failure): ResponseInterface
                {
                    $length = $failure === 'failed-read' ? 2 : 1;

                    return $this->response(200, '', new FaultyResponseStream($failure))
                        ->withHeader('Content-Length', (string) $length);
                }

                private function bodylessCandidate(int $status, string $body): ResponseInterface
                {
                    return $this->response($status, $body)
                        ->withHeader('Content-Length', (string) strlen($body));
                }

                private function response(
                    int $status,
                    string $body,
                    ?StreamInterface $stream = null,
                ): ResponseInterface {
                    return $this->responses->createResponse($status)
                        ->withHeader('Content-Type', 'text/plain')
                        ->withHeader('X-Correlation-Id', 'application-owned-correlation')
                        ->withHeader('X-Request-Id', 'application-owned-request')
                        ->withHeader('X-Content-Type-Options', 'application-owned-content-type')
                        ->withHeader('X-Frame-Options', 'application-owned-frame')
                        ->withHeader('Referrer-Policy', 'application-owned-referrer')
                        ->withBody($stream ?? $this->streams->createStream($body));
                }
            }

            class NonSeekableResponseStream implements StreamInterface
            {
                private int $position = 0;
                private bool $closed = false;

                public function __construct(private string $contents)
                {
                }

                public function __toString(): string
                {
                    return $this->closed ? '' : $this->contents;
                }

                public function close(): void
                {
                    $this->closed = true;
                }

                public function detach(): mixed
                {
                    $this->close();

                    return null;
                }

                public function getSize(): ?int
                {
                    return $this->closed ? null : strlen($this->contents);
                }

                public function tell(): int
                {
                    if ($this->closed) {
                        throw new \RuntimeException('transport-response-stream-closed');
                    }

                    return $this->position;
                }

                public function eof(): bool
                {
                    return $this->closed || $this->position >= strlen($this->contents);
                }

                public function isSeekable(): bool
                {
                    return false;
                }

                public function seek(int $offset, int $whence = SEEK_SET): void
                {
                    throw new \RuntimeException('transport-response-stream-not-seekable');
                }

                public function rewind(): void
                {
                    throw new \RuntimeException('transport-response-stream-not-seekable');
                }

                public function isWritable(): bool
                {
                    return false;
                }

                public function write(string $string): int
                {
                    throw new \RuntimeException('transport-response-stream-not-writable');
                }

                public function isReadable(): bool
                {
                    return !$this->closed;
                }

                public function read(int $length): string
                {
                    if (!$this->isReadable() || $length < 1) {
                        throw new \RuntimeException('transport-response-stream-read-invalid');
                    }

                    $chunk = substr($this->contents, $this->position, min($length, 1024));
                    $this->position += strlen($chunk);

                    return $chunk;
                }

                public function getContents(): string
                {
                    if ($this->eof()) {
                        return '';
                    }

                    return $this->read(strlen($this->contents) - $this->position);
                }

                public function getMetadata(?string $key = null): mixed
                {
                    $metadata = ['seekable' => false];

                    return $key === null ? $metadata : ($metadata[$key] ?? null);
                }
            }

            final class FaultyResponseStream extends NonSeekableResponseStream
            {
                private int $readCount = 0;

                public function __construct(private string $failure)
                {
                    parent::__construct('x');
                }

                public function getSize(): ?int
                {
                    return $this->failure === 'failed-read' ? 2 : 1;
                }

                public function tell(): int
                {
                    return 0;
                }

                public function eof(): bool
                {
                    return false;
                }

                public function read(int $length): string
                {
                    if (!$this->isReadable() || $length < 1) {
                        throw new \RuntimeException('transport-response-faulty-stream-read-invalid');
                    }

                    if ($this->failure === 'zero-progress') {
                        return '';
                    }

                    if (++$this->readCount === 1) {
                        return 'x';
                    }

                    throw new \RuntimeException('transport-response-faulty-stream-read-failed');
                }
            }

            final class TransportProbeRouteProvider implements RouteProviderInterface
            {
                public function id(): string
                {
                    return 'app.testing.transport-probe.routes';
                }

                /** @return list<RouteDefinition> */
                public function routes(): array
                {
                    return [
                        new RouteDefinition(
                            name: 'testing.transport-probe',
                            methods: ['PATCH', 'POST'],
                            pathTemplate: '/transport/{segment}',
                            handler: 'test.transport.probe',
                        ),
                        new RouteDefinition(
                            name: 'testing.transport-response',
                            methods: ['GET', 'HEAD', 'CONNECT'],
                            pathTemplate: '/transport-response/{case}',
                            handler: 'test.transport.response',
                        ),
                    ];
                }
            }
            PHP,
        );

        self::assertContains($target, ['web', 'api']);

        $providers = SkeletonHttpConsumerFixture::readPhpArray($root . '/apps/providers.php');

        foreach (['web', 'api'] as $applicationTarget) {
            self::assertIsArray($providers[$applicationTarget] ?? null);
            self::assertContains(
                'App\\Home\\Provider\\HomeServiceProvider',
                $providers[$applicationTarget],
            );
        }

        if (!in_array('App\\Testing\\TransportProbeProvider', $providers[$target], true)) {
            $providers[$target][] = 'App\\Testing\\TransportProbeProvider';
        }

        if (
            $observeUnitOfWork
            && !in_array('App\\Testing\\TransportUnitOfWorkProbeProvider', $providers[$target], true)
        ) {
            $providers[$target][] = 'App\\Testing\\TransportUnitOfWorkProbeProvider';
        }

        SkeletonHttpConsumerFixture::writePhpArray($root . '/apps/providers.php', $providers);
    }

    private function configureResponseFinalization(string $root): void
    {
        $path = $root . '/apps/api/config/http.php';
        $configuration = SkeletonHttpConsumerFixture::readPhpArray($path);
        $configuration['correlation'] = [
            'enabled' => true,
            'header_name' => 'X-Correlation-Id',
        ];
        $configuration['request_id'] = [
            'enabled' => true,
            'header_name' => 'X-Request-Id',
            'accept_from_upstream' => false,
            'max_length' => 128,
        ];
        $configuration['security_headers'] = [
            'enabled' => true,
            'x_content_type_options' => 'nosniff',
            'x_frame_options' => 'deny',
            'referrer_policy' => 'no-referrer',
            'permissions_policy' => '',
            'csp' => '',
        ];

        SkeletonHttpConsumerFixture::writePhpArray($path, $configuration);
    }

    private function assertTransportResponseCoverage(string $root, string $selection): void
    {
        $manifest = file_get_contents($root . '/composer.json');
        $lock = file_get_contents($root . '/composer.lock');
        self::assertIsString($manifest);
        self::assertIsString($lock);

        $this->assertNoAdditionalTransportLibraries($manifest, $lock);

        $webArtifacts = $this->artifactSnapshot($root, 'web');
        $apiArtifacts = $this->artifactSnapshot($root, 'api');

        $cookies = $this->request($root, 'api', '/transport-response/cookies');
        self::assertSame(201, $cookies['status'], $selection . ': ' . $cookies['body']);
        self::assertSame('cookie-response-body', $cookies['body']);
        self::assertSame(
            [
                'session=first; Path=/; HttpOnly; SameSite=Lax',
                'theme=dark; Path=/; SameSite=Lax',
            ],
            $cookies['header_values']['set-cookie'] ?? null,
            $selection,
        );
        $this->assertHttpOwnedResponseFinalization($cookies, $selection);

        $seekableBody = str_repeat('seekable-stream-chunk-', 500);
        $seekable = $this->request($root, 'api', '/transport-response/seekable');
        self::assertSame(200, $seekable['status'], $selection . ': ' . $seekable['body']);
        self::assertSame((string) strlen($seekableBody), $seekable['headers']['content-length'] ?? null);
        self::assertSame($seekableBody, $seekable['body']);
        $this->assertHttpOwnedResponseFinalization($seekable, $selection);

        $nonSeekableBody = str_repeat('non-seekable-stream-chunk-', 500);
        $nonSeekable = $this->request($root, 'api', '/transport-response/non-seekable');
        self::assertSame(200, $nonSeekable['status'], $selection . ': ' . $nonSeekable['body']);
        self::assertSame((string) strlen($nonSeekableBody), $nonSeekable['headers']['content-length'] ?? null);
        self::assertSame($nonSeekableBody, $nonSeekable['body']);
        $this->assertHttpOwnedResponseFinalization($nonSeekable, $selection);

        $redirect = $this->request($root, 'api', '/transport-response/redirect');
        self::assertSame(307, $redirect['status'], $selection . ': ' . $redirect['body']);
        self::assertSame(
            '/destination?encoded=%2F&plus=a+b',
            $redirect['headers']['location'] ?? null,
        );
        self::assertSame('redirect-response-body', $redirect['body']);
        $this->assertHttpOwnedResponseFinalization($redirect, $selection);

        $headBody = 'head-response-body';
        $head = $this->request($root, 'api', '/transport-response/head', 'HEAD');
        self::assertSame(200, $head['status'], $selection . ': ' . $head['body']);
        self::assertSame((string) strlen($headBody), $head['headers']['content-length'] ?? null);
        self::assertSame('', $head['body']);
        $this->assertHttpOwnedResponseFinalization($head, $selection);

        $noContent = $this->request($root, 'api', '/transport-response/no-content');
        self::assertSame(204, $noContent['status'], $selection . ': ' . $noContent['body']);
        self::assertSame('', $noContent['body']);
        $this->assertHttpOwnedResponseFinalization($noContent, $selection);

        $resetContent = $this->request($root, 'api', '/transport-response/reset-content');
        self::assertSame(205, $resetContent['status'], $selection . ': ' . $resetContent['body']);
        self::assertSame('0', $resetContent['headers']['content-length'] ?? null);
        self::assertSame('', $resetContent['body']);
        $this->assertHttpOwnedResponseFinalization($resetContent, $selection);

        $notModifiedBody = 'not-modified-representation';
        $notModified = $this->request($root, 'api', '/transport-response/not-modified');
        self::assertSame(304, $notModified['status'], $selection . ': ' . $notModified['body']);
        self::assertSame((string) strlen($notModifiedBody), $notModified['headers']['content-length'] ?? null);
        self::assertSame('', $notModified['body']);
        $this->assertHttpOwnedResponseFinalization($notModified, $selection);

        foreach ([100, 101, 102, 103] as $status) {
            $case = 'informational-' . $status;
            $response = $this->request($root, 'api', '/transport-response/' . $case);
            $this->assertTransportInfrastructureFailure($response, $selection, $case);
        }

        $connect = $this->request(
            $root,
            'api',
            '/transport-response/connect',
            'CONNECT',
        );
        $this->assertTransportInfrastructureFailure($connect, $selection, 'connect');

        foreach (
            [
                'partial-output' => 'partial-output-before-response',
                'buffered-output' => 'buffered-output-before-response',
            ] as $case => $committedBody
        ) {
            $response = $this->request($root, 'api', '/transport-response/' . $case);
            self::assertSame(200, $response['status'], $selection . ':' . $case);
            self::assertSame($committedBody, $response['body'], $selection . ':' . $case);
            self::assertSame(1, $response['status_line_count'] ?? null, $selection . ':' . $case);
            self::assertArrayNotHasKey('x-correlation-id', $response['headers']);
            self::assertArrayNotHasKey('x-request-id', $response['headers']);
            self::assertStringNotContainsString('response-must-not-be-emitted', $response['body']);
            $this->assertNoRuntimeDiagnostics($response);
        }

        $zeroProgress = $this->request($root, 'api', '/transport-response/zero-progress');
        self::assertSame(200, $zeroProgress['status'], $selection . ': zero-progress');
        self::assertSame('1', $zeroProgress['headers']['content-length'] ?? null);
        self::assertSame('', $zeroProgress['body']);
        self::assertSame(1, $zeroProgress['status_line_count'] ?? null);
        $this->assertHttpOwnedResponseFinalization($zeroProgress, $selection);

        $failedRead = $this->request($root, 'api', '/transport-response/failed-read');
        self::assertSame(200, $failedRead['status'], $selection . ': failed-read');
        self::assertSame('2', $failedRead['headers']['content-length'] ?? null);
        self::assertSame('x', $failedRead['body']);
        self::assertSame(1, $failedRead['status_line_count'] ?? null);
        $this->assertHttpOwnedResponseFinalization($failedRead, $selection);

        self::assertSame($manifest, file_get_contents($root . '/composer.json'));
        self::assertSame($lock, file_get_contents($root . '/composer.lock'));
        self::assertSame($webArtifacts, $this->artifactSnapshot($root, 'web'));
        self::assertSame($apiArtifacts, $this->artifactSnapshot($root, 'api'));
    }

    private function assertHttpOwnedResponseFinalization(array $response, string $selection): void
    {
        foreach (['x-correlation-id', 'x-request-id'] as $header) {
            $value = $response['headers'][$header] ?? null;
            self::assertIsString($value, $selection . ': missing HTTP-owned ' . $header);
            self::assertMatchesRegularExpression('/\A[0-9A-HJKMNP-TV-Z]{26}\z/D', $value);
            self::assertSame([$value], $response['header_values'][$header] ?? null);
        }

        self::assertSame('nosniff', $response['headers']['x-content-type-options'] ?? null);
        self::assertSame('DENY', $response['headers']['x-frame-options'] ?? null);
        self::assertSame('no-referrer', $response['headers']['referrer-policy'] ?? null);
        $this->assertNoRuntimeDiagnostics($response);
    }

    private function assertTransportInfrastructureFailure(
        array $response,
        string $selection,
        string $case,
    ): void {
        self::assertSame(500, $response['status'], $selection . ':' . $case . ':' . $response['body']);
        self::assertSame('application/json', $response['headers']['content-type'] ?? null);
        self::assertSame('no-store', $response['headers']['cache-control'] ?? null);
        self::assertSame(1, $response['status_line_count'] ?? null);
        self::assertSame(
            "{\"status\":500,\"reason\":\"http-infrastructure-failure\","
            . "\"heading\":\"Application execution unavailable\","
            . "\"description\":\"The application could not return a usable response.\","
            . "\"selection\":null,\"guidance\":[]}\n",
            $response['body'],
            $selection . ':' . $case,
        );
        self::assertArrayNotHasKey('upgrade', $response['headers']);
        $this->assertNoRuntimeDiagnostics($response);
    }

    private function assertCanonicalProblemResponse(
        array $response,
        int $status,
        string $body,
        ?string $allow = null,
    ): void {
        self::assertSame($status, $response['status']);
        self::assertSame('application/problem+json', $response['headers']['content-type'] ?? null);
        self::assertSame('no-store', $response['headers']['cache-control'] ?? null);
        self::assertSame(['application/problem+json'], $response['header_values']['content-type'] ?? null);
        self::assertSame(['no-store'], $response['header_values']['cache-control'] ?? null);
        self::assertSame($body, $response['body']);
        self::assertSame(1, $response['status_line_count'] ?? null);

        if ($allow === null) {
            self::assertArrayNotHasKey('allow', $response['headers']);
        } else {
            self::assertSame($allow, $response['headers']['allow'] ?? null);
            self::assertSame([$allow], $response['header_values']['allow'] ?? null);
        }

        $this->assertHttpOwnedResponseFinalization($response, 'external');

        foreach (
            [
                'x-correlation-id',
                'x-request-id',
                'x-content-type-options',
                'x-frame-options',
                'referrer-policy',
            ] as $header
        ) {
            self::assertCount(1, $response['header_values'][$header] ?? [], $header);
        }

        self::assertStringNotContainsString('PRIVATE_CANONICAL_ERROR_MESSAGE', $response['body']);
        self::assertStringNotContainsString('Private application error details.', $response['body']);
    }

    /** @param array<string, int> $expected */
    private function assertCanonicalErrorProbeEvents(string $root, array $expected): void
    {
        $contents = file_get_contents($root . '/var/canonical-error-probe.log');
        self::assertIsString($contents);

        $events = $contents === '' ? [] : explode("\n", rtrim($contents, "\r\n"));
        $actual = $events === [] ? [] : array_count_values($events);
        ksort($actual);
        ksort($expected);

        self::assertSame($expected, $actual);
    }

    private function assertTransportRequestCoverage(string $root, string $selection): void
    {
        $manifest = file_get_contents($root . '/composer.json');
        $lock = file_get_contents($root . '/composer.lock');
        self::assertIsString($manifest);
        self::assertIsString($lock);

        $this->assertNoAdditionalTransportLibraries($manifest, $lock);

        $webArtifacts = $this->artifactSnapshot($root, 'web');
        $apiArtifacts = $this->artifactSnapshot($root, 'api');
        $autoPrependFile = $root . '/var/transport~sapi-overrides.php';

        self::write(
            $autoPrependFile,
            <<<'PHP'
            <?php

            declare(strict_types=1);

            $mode = $_SERVER['HTTP_X_CORETSIA_TEST_SAPI_MODE'] ?? null;

            if (!is_string($mode)) {
                return;
            }

            if ($mode === 'equivalent') {
                $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? null;
                if (is_string($contentType)) {
                    $_SERVER['CONTENT_TYPE'] = $contentType;
                    $_SERVER['HTTP_CONTENT_TYPE'] = $contentType;
                }

                $contentLength = $_SERVER['CONTENT_LENGTH'] ?? $_SERVER['HTTP_CONTENT_LENGTH'] ?? null;
                if (is_string($contentLength)) {
                    $_SERVER['CONTENT_LENGTH'] = $contentLength;
                    $_SERVER['HTTP_CONTENT_LENGTH'] = $contentLength;
                }

                return;
            }

            if ($mode === 'conflicting-content-type') {
                $contentType = $_SERVER['CONTENT_TYPE'] ?? 'application/json';
                $_SERVER['CONTENT_TYPE'] = $contentType;
                $_SERVER['HTTP_CONTENT_TYPE'] = $contentType === 'text/plain'
                    ? 'application/json'
                    : 'text/plain';

                return;
            }

            if ($mode === 'conflicting-content-length') {
                $contentLength = $_SERVER['CONTENT_LENGTH'] ?? '0';
                $_SERVER['CONTENT_LENGTH'] = $contentLength;
                $_SERVER['HTTP_CONTENT_LENGTH'] = $contentLength === '0' ? '1' : '0';

                return;
            }

            if ($mode === 'conflicting-custom-header') {
                $_SERVER['HTTP_X-CORETSIA-COLLISION'] = 'conflicting';
            }
            PHP,
        );

        $requestTarget = '/transport/%70robe?encoded=%2F&plus=a+b';
        $requestPath = '/transport/%70robe';
        $requestQuery = 'encoded=%2F&plus=a+b';

        self::assertSame(
            404,
            $this->request($root, 'web', $requestTarget, 'PATCH')['status'],
            $selection . ': the API-only probe route must not enter the Web target.',
        );

        $methodBody = 'patch-method-preservation';
        $methodResponse = $this->request(
            $root,
            'api',
            $requestTarget,
            'PATCH',
            [
                'Content-Type' => 'application/octet-stream',
                'Content-Length' => (string) strlen($methodBody),
            ],
            $methodBody,
        );
        $this->assertTransportProbeResponse(
            $methodResponse,
            $selection,
            'PATCH',
            $requestTarget,
            $requestPath,
            $requestQuery,
            'application/octet-stream',
            $methodBody,
        );

        $bodies = [
            [
                'contentType' => 'application/json',
                'body' => '{"nested":{"value":"Coretsia"},"path":"/api/v1"}',
            ],
            [
                'contentType' => 'application/x-www-form-urlencoded',
                'body' => 'name=Coretsia+Framework&path=%2Fapi%2Fv1&empty=',
            ],
            [
                'contentType' => 'multipart/form-data; boundary=CoretsiaBoundary',
                'body' => "--CoretsiaBoundary\r\n"
                    . "Content-Disposition: form-data; name=\"name\"\r\n\r\n"
                    . "Coretsia\r\n"
                    . "--CoretsiaBoundary\r\n"
                    . "Content-Disposition: form-data; name=\"file\"; filename=\"payload.txt\"\r\n"
                    . "Content-Type: text/plain\r\n\r\n"
                    . "payload\r\n"
                    . "--CoretsiaBoundary--\r\n",
            ],
        ];

        foreach ($bodies as $case) {
            $body = $case['body'];
            $contentType = $case['contentType'];
            $response = $this->request(
                $root,
                'api',
                $requestTarget,
                'POST',
                [
                    'Content-Type' => $contentType,
                    'Content-Length' => (string) strlen($body),
                ],
                $body,
            );

            $this->assertTransportProbeResponse(
                $response,
                $selection,
                'POST',
                $requestTarget,
                $requestPath,
                $requestQuery,
                $contentType,
                $body,
            );
        }

        $equivalentBody = '{"message":"equivalent SAPI representations"}';
        $equivalent = $this->request(
            $root,
            'api',
            $requestTarget,
            'POST',
            [
                'Content-Type' => 'application/json',
                'Content-Length' => (string) strlen($equivalentBody),
                'X-Coretsia-Test-Sapi-Mode' => 'equivalent',
            ],
            $equivalentBody,
            $autoPrependFile,
        );
        $this->assertTransportProbeResponse(
            $equivalent,
            $selection,
            'POST',
            $requestTarget,
            $requestPath,
            $requestQuery,
            'application/json',
            $equivalentBody,
        );

        $this->assertInvalidSapiRequest(
            $root,
            $selection,
            $requestTarget,
            $autoPrependFile,
            'conflicting-content-type',
        );
        $this->assertInvalidSapiRequest(
            $root,
            $selection,
            $requestTarget,
            $autoPrependFile,
            'conflicting-content-length',
        );
        $this->assertInvalidSapiRequest(
            $root,
            $selection,
            $requestTarget,
            $autoPrependFile,
            'conflicting-custom-header',
        );

        self::assertSame($manifest, file_get_contents($root . '/composer.json'));
        self::assertSame($lock, file_get_contents($root . '/composer.lock'));
        self::assertSame($webArtifacts, $this->artifactSnapshot($root, 'web'));
        self::assertSame($apiArtifacts, $this->artifactSnapshot($root, 'api'));
    }

    private function assertTransportProbeResponse(
        array $response,
        string $selection,
        string $method,
        string $requestTarget,
        string $path,
        string $query,
        string $contentType,
        string $body,
    ): void {
        self::assertSame(
            200,
            $response['status'],
            $selection . ': ' . $response['body'] . "\n" . $response['diagnostics'],
        );
        self::assertSame('application/json', $response['headers']['content-type'] ?? null);
        self::assertNoRuntimeDiagnostics($response);

        $payload = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame($method, $payload['method'] ?? null);
        self::assertSame($requestTarget, $payload['request_target'] ?? null);
        self::assertSame('http', $payload['uri_scheme'] ?? null);
        self::assertSame('127.0.0.1', $payload['uri_host'] ?? null);
        self::assertIsInt($payload['uri_port'] ?? null);
        self::assertGreaterThan(0, $payload['uri_port']);
        self::assertLessThanOrEqual(65535, $payload['uri_port']);
        self::assertSame('127.0.0.1:' . $payload['uri_port'], $payload['uri_authority'] ?? null);
        self::assertSame([$payload['uri_authority']], $payload['host_header'] ?? null);
        self::assertSame($path, $payload['uri_path'] ?? null);
        self::assertSame($query, $payload['uri_query'] ?? null);
        self::assertSame('%70robe', $payload['segment'] ?? null);
        self::assertSame([$contentType], $payload['content_type'] ?? null);
        self::assertSame([(string) strlen($body)], $payload['content_length'] ?? null);
        self::assertSame($body, base64_decode($payload['body_base64'] ?? '', true));
    }

    private function assertTransportBodyResponse(array $response, string $body, mixed $parsedBody): void
    {
        self::assertSame(200, $response['status'], $response['body']);
        self::assertSame('application/json', $response['headers']['content-type'] ?? null);
        self::assertNoRuntimeDiagnostics($response);

        $payload = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame($parsedBody, $payload['parsed_body'] ?? null);
        self::assertSame($body, base64_decode($payload['body_base64'] ?? '', true));
    }

    private function assertTransportProblemResponse(
        array $response,
        int $status,
        string $title,
        string $privateBody,
    ): void {
        self::assertSame($status, $response['status'], $response['body']);
        self::assertSame('application/problem+json', $response['headers']['content-type'] ?? null);
        self::assertNoRuntimeDiagnostics($response);

        $payload = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(
            [
                'status' => $status,
                'title' => $title,
                'type' => 'about:blank',
            ],
            $payload,
        );
        self::assertStringNotContainsString($privateBody, $response['body']);
    }

    private function assertInvalidSapiRequest(
        string $root,
        string $selection,
        string $requestTarget,
        string $autoPrependFile,
        string $mode,
    ): void {
        $body = '{"message":"must not reach the application action"}';
        $headers = [
            'Content-Type' => 'application/json',
            'Content-Length' => (string) strlen($body),
            'X-Coretsia-Test-Sapi-Mode' => $mode,
        ];

        if ($mode === 'conflicting-custom-header') {
            $headers['X-Coretsia-Collision'] = 'admitted';
        }

        $response = $this->request(
            $root,
            'api',
            $requestTarget,
            'POST',
            $headers,
            $body,
            $autoPrependFile,
        );

        self::assertSame(400, $response['status'], $selection . ':' . $mode . ':' . $response['body']);
        self::assertSame('application/json', $response['headers']['content-type'] ?? null);
        self::assertNoRuntimeDiagnostics($response);

        $payload = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame(400, $payload['status'] ?? null);
        self::assertSame('http-transport-request-invalid', $payload['reason'] ?? null);
        self::assertNull($payload['selection'] ?? null);
        self::assertStringNotContainsString($body, $response['body']);
    }

    private function expectedGenerationId(string $root, string $target): string
    {
        $payload = $this->runJsonCommand(
            $root,
            ['config:hash', '--target=' . $target],
            'config:hash',
            $target,
        );
        self::assertSame('config.hash', $payload['operation'] ?? null);
        self::assertSame('success', $payload['outcome'] ?? null);

        $generationId = $payload['data']['generation_id'] ?? null;
        self::assertIsString($generationId);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $generationId);

        return $generationId;
    }

    private function assertCleanPreparedGeneration(string $root, string $target, string $generationId): void
    {
        $payload = $this->runJsonCommand(
            $root,
            ['cache:verify', '--target=' . $target],
            'cache:verify',
            $target,
        );
        self::assertSame('cache.verify', $payload['operation'] ?? null);
        self::assertSame('success', $payload['outcome'] ?? null);

        $data = $payload['data'] ?? null;
        self::assertIsArray($data);
        self::assertSame('clean', $data['state'] ?? null);
        self::assertSame($generationId, $data['expected_generation_id'] ?? null);
        self::assertSame($generationId, $data['current_generation_id'] ?? null);
        self::assertCount(4, $data['artifacts'] ?? []);
        self::assertSame(['clean', 'clean', 'clean', 'clean'], array_column($data['artifacts'], 'status'));
    }

    private function prepare(
        string $root,
        string $target,
        int $expectedRouteCount = 1,
        string $artifactsCacheDir = 'var/cache',
    ): void {
        $result = $this->runLauncher(
            $root,
            ['workflow:run', 'prepare-' . $target, '--format=json'],
        );
        self::assertSame(0, $result['exitCode'], $target . ': ' . $result['stdout'] . $result['stderr']);

        self::assertSuccessfulCliDiagnostics(
            $root,
            $result['stderr'],
            $target,
            [
                'config:compile',
                'routes:validate',
                'routes:compile',
                'cache:verify',
                'workflow:run',
            ],
            [
                'config.compile',
                'cache.verify',
            ],
        );

        $document = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        self::assertSame('coretsia.cli-output@1', $document['schema'] ?? null);
        self::assertSame('workflow:run', $document['meta']['command'] ?? null);
        self::assertSame('success', $document['meta']['outcome'] ?? null);
        self::assertSame(0, $document['meta']['exit_code'] ?? null);
        self::assertCount(1, $document['data']['records'] ?? []);

        $workflowRecord = $document['data']['records'][0];
        self::assertSame('json', $workflowRecord['type'] ?? null);

        $workflow = $workflowRecord['payload'] ?? null;
        self::assertIsArray($workflow);
        self::assertSame(['exit_code', 'outcome', 'steps', 'workflow'], array_keys($workflow));
        self::assertSame('prepare-' . $target, $workflow['workflow']);
        self::assertSame('success', $workflow['outcome']);
        self::assertSame(0, $workflow['exit_code']);

        $steps = $workflow['steps'] ?? null;
        self::assertIsArray($steps);
        self::assertCount(4, $steps);
        self::assertSame(
            ['config:compile', 'routes:validate', 'routes:compile', 'cache:verify'],
            array_column($steps, 'command'),
        );
        self::assertSame([0, 1, 2, 3], array_column($steps, 'index'));
        self::assertSame([0, 0, 0, 0], array_column($steps, 'exit_code'));

        foreach ($steps as $index => $step) {
            self::assertSame($index, $step['index'] ?? null);
            self::assertSame(0, $step['exit_code'] ?? null);
            self::assertSame(['command', 'exit_code', 'index', 'records'], array_keys($step));
        }

        $compile = $this->workflowStepPayload($steps[0]);
        self::assertSame($target, $compile['app_target'] ?? null);
        self::assertSame('config.compile', $compile['operation'] ?? null);
        self::assertSame('success', $compile['outcome'] ?? null);

        $compileData = $compile['data'] ?? null;
        self::assertIsArray($compileData);

        $generationId = $compileData['generation_id'] ?? null;
        self::assertIsString($generationId);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $generationId);

        self::assertSame(
            [
                ['basename' => 'module-manifest.php', 'identity' => 'module-manifest@1'],
                ['basename' => 'config.php', 'identity' => 'config@1'],
                ['basename' => 'container.php', 'identity' => 'container@1'],
                ['basename' => 'generation-manifest.php', 'identity' => 'artifact-generation@1'],
            ],
            $compileData['artifacts'] ?? null,
        );

        $validation = $this->workflowStepPayload($steps[1]);
        self::assertSame($target, $validation['app'] ?? null);
        self::assertSame(true, $validation['valid'] ?? null);
        self::assertSame($expectedRouteCount, $validation['route_count'] ?? null);

        $routing = $this->workflowStepPayload($steps[2]);
        self::assertSame($target, $routing['app'] ?? null);
        self::assertSame('routes.php', $routing['artifact'] ?? null);
        self::assertSame($expectedRouteCount, $routing['route_count'] ?? null);

        $cache = $this->workflowStepPayload($steps[3]);
        self::assertSame($target, $cache['app_target'] ?? null);
        self::assertSame('cache.verify', $cache['operation'] ?? null);
        self::assertSame('success', $cache['outcome'] ?? null);

        $cacheData = $cache['data'] ?? null;
        self::assertIsArray($cacheData);
        self::assertSame('clean', $cacheData['state'] ?? null);
        self::assertSame($generationId, $cacheData['expected_generation_id'] ?? null);
        self::assertSame($generationId, $cacheData['current_generation_id'] ?? null);
        self::assertCount(4, $cacheData['artifacts'] ?? []);
        self::assertSame(
            ['clean', 'clean', 'clean', 'clean'],
            array_column($cacheData['artifacts'], 'status'),
        );

        $artifactRoot = $this->artifactRoot($root, $target, $artifactsCacheDir);
        self::assertDirectoryExists($artifactRoot);
        self::assertSame($generationId . "\n", file_get_contents($artifactRoot . '/current'));

        $generationDirectory = $artifactRoot . '/generations/' . $generationId;
        self::assertDirectoryExists($generationDirectory);

        $generationFiles = [];
        foreach (new \FilesystemIterator($generationDirectory) as $entry) {
            self::assertTrue($entry->isFile());
            $generationFiles[] = $entry->getFilename();
        }

        sort($generationFiles, SORT_STRING);

        self::assertSame(
            ['config.php', 'container.php', 'generation-manifest.php', 'module-manifest.php'],
            $generationFiles,
        );

        $configArtifact = SkeletonHttpConsumerFixture::readPhpArray(
            $generationDirectory . '/config.php',
        );

        self::assertSame(
            [],
            $configArtifact['payload']['config']['cli']['workflows']['definitions'] ?? [],
        );

        $effectiveHttpApp = $configArtifact['payload']['config']['http_app'] ?? null;
        self::assertIsArray($effectiveHttpApp);
        self::assertArrayNotHasKey('handlers', $effectiveHttpApp);

        $routesPath = $artifactRoot . '/routes.php';
        self::assertFileExists($routesPath);

        $routesArtifact = SkeletonHttpConsumerFixture::readPhpArray($routesPath);
        $routesPayload = $routesArtifact['payload'] ?? null;
        self::assertIsArray($routesPayload);
        self::assertSame($target, $routesPayload['app'] ?? null);

        $routes = $routesPayload['routes'] ?? null;
        self::assertIsArray($routes);
        self::assertCount($expectedRouteCount, $routes);

        $homeRoutes = array_values(
            array_filter(
                $routes,
                static fn (mixed $route): bool => is_array($route) && ($route['name'] ?? null) === 'home',
            ),
        );

        self::assertCount(1, $homeRoutes);

        $homeRoute = $homeRoutes[0];
        self::assertIsArray($homeRoute);
        self::assertSame('home', $homeRoute['name'] ?? null);
        self::assertSame(['GET'], $homeRoute['methods'] ?? null);
        self::assertSame('/', $homeRoute['pathTemplate'] ?? null);
        self::assertSame('home', $homeRoute['handler'] ?? null);
        self::assertSame(1, $homeRoute['schemaVersion'] ?? null);
        self::assertSame([], $homeRoute['defaults'] ?? null);
        self::assertSame([], $homeRoute['metadata'] ?? null);
        self::assertSame([], $homeRoute['requirements'] ?? null);
    }

    /**
     * @param array<string, mixed> $step
     * @return array<string, mixed>
     */
    private function workflowStepPayload(array $step): array
    {
        $records = $step['records'] ?? null;
        self::assertIsArray($records);
        self::assertCount(1, $records);
        self::assertSame('json', $records[0]['type'] ?? null);

        $payload = $records[0]['data'] ?? null;
        self::assertIsArray($payload);

        return $payload;
    }

    /**
     * @param array{exitCode:int,stdout:string,stderr:string} $result
     * @param list<string> $expectedCommands
     * @param list<int> $expectedExitCodes
     * @return array<string, mixed>
     */
    private function assertFailedWorkflowResult(
        array $result,
        string $workflowName,
        array $expectedCommands,
        array $expectedExitCodes,
    ): array {
        self::assertNotSame([], $expectedExitCodes);
        self::assertSame($expectedExitCodes[array_key_last($expectedExitCodes)], $result['exitCode']);

        $document = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        self::assertSame('coretsia.cli-output@1', $document['schema'] ?? null);
        self::assertSame(
            [
                'command' => 'workflow:run',
                'exit_code' => $result['exitCode'],
                'outcome' => 'failure',
            ],
            $document['meta'] ?? null,
        );
        self::assertCount(1, $document['data']['records'] ?? []);

        $record = $document['data']['records'][0];
        self::assertSame(['payload', 'type'], array_keys($record));
        self::assertSame('json', $record['type']);

        $workflow = $record['payload'] ?? null;
        self::assertIsArray($workflow);
        self::assertSame(['exit_code', 'outcome', 'steps', 'workflow'], array_keys($workflow));
        self::assertSame($workflowName, $workflow['workflow'] ?? null);
        self::assertSame('failure', $workflow['outcome'] ?? null);
        self::assertSame($result['exitCode'], $workflow['exit_code'] ?? null);

        $steps = $workflow['steps'] ?? null;
        self::assertIsArray($steps);
        self::assertSame($expectedCommands, array_column($steps, 'command'));
        self::assertSame($expectedExitCodes, array_column($steps, 'exit_code'));
        self::assertSame(range(0, count($steps) - 1), array_column($steps, 'index'));

        foreach ($steps as $index => $step) {
            self::assertSame(['command', 'exit_code', 'index', 'records'], array_keys($step));
            self::assertSame($index, $step['index']);
            self::assertIsArray($step['records']);
            self::assertNotSame([], $step['records']);
        }

        return $workflow;
    }

    /**
     * @param list<string> $expectedCommands
     * @param list<int> $expectedExitCodes
     * @param list<string> $expectedOutcomes
     * @param list<bool> $expectedUow
     * @param list<string> $expectedKernelOperations
     * @param list<string> $expectedKernelOutcomes
     */
    private function assertWorkflowCommandDiagnostics(
        string $root,
        string $stderr,
        array $expectedCommands,
        array $expectedExitCodes,
        array $expectedOutcomes,
        array $expectedUow,
        array $expectedKernelOperations = [],
        array $expectedKernelOutcomes = [],
        ?string $kernelTarget = null,
    ): void {
        self::assertNotSame('', $stderr);
        self::assertStringEndsWith("\n", $stderr);
        self::assertStringNotContainsString("\r", $stderr);
        self::assertCount(count($expectedCommands), $expectedExitCodes);
        self::assertCount(count($expectedCommands), $expectedOutcomes);
        self::assertCount(count($expectedCommands), $expectedUow);
        self::assertCount(count($expectedKernelOperations), $expectedKernelOutcomes);

        $commandContexts = [];
        $commandLevels = [];
        $kernelContexts = [];
        $kernelLevels = [];

        foreach (explode("\n", substr($stderr, 0, -1)) as $line) {
            self::assertNotSame('', $line);
            $record = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($record);
            self::assertSame($line . "\n", StableJsonEncoder::encodeStableMap($record));
            self::assertTrue(LogRecordPolicy::isValidCanonicalRecord($record));
            self::assertSame('console', $record['app_target'] ?? null);
            self::assertSame('console', $record['service_name'] ?? null);

            $context = $record['context'] ?? null;
            self::assertIsArray($context);

            if (($record['message'] ?? null) === 'cli.command') {
                $commandContexts[] = $context;
                $commandLevels[] = $record['level'] ?? null;
            }

            if (($record['message'] ?? null) === 'coretsia.kernel.operation') {
                $kernelContexts[] = $context;
                $kernelLevels[] = $record['level'] ?? null;
            }
        }

        self::assertSame($expectedCommands, array_column($commandContexts, 'operation'));
        self::assertSame($expectedExitCodes, array_column($commandContexts, 'exit_code'));
        self::assertSame($expectedOutcomes, array_column($commandContexts, 'outcome'));

        $expectedCommandLevels = array_map(
            static fn (string $outcome): string => $outcome === 'success' ? 'info' : 'error',
            $expectedOutcomes,
        );
        self::assertSame($expectedCommandLevels, $commandLevels);
        self::assertSame(array_fill(0, count($expectedKernelOperations), 'info'), $kernelLevels);

        $uowIds = [];
        foreach ($commandContexts as $index => $context) {
            if ($expectedUow[$index]) {
                $uowId = $context['uow_id'] ?? null;
                self::assertIsString($uowId);
                self::assertNotSame('', $uowId);
                $uowIds[] = $uowId;
                continue;
            }

            self::assertArrayNotHasKey('uow_id', $context);
        }
        self::assertCount(count($uowIds), array_unique($uowIds));

        self::assertSame($expectedKernelOperations, array_column($kernelContexts, 'operation'));
        self::assertSame($expectedKernelOutcomes, array_column($kernelContexts, 'outcome'));

        if ($kernelTarget !== null) {
            foreach ($kernelContexts as $context) {
                self::assertSame($kernelTarget, $context['app_target'] ?? null);
            }
        }

        self::assertStringNotContainsString(
            str_replace('\\', '/', $root),
            str_replace(['\\\\', '\\'], '/', $stderr),
        );

        foreach (['PRIVATE_WORKFLOW_PASSWORD', 'Stack trace', 'Fatal error', 'RuntimeException'] as $needle) {
            self::assertStringNotContainsString($needle, $stderr);
        }
    }

    /**
     * @param array<string, string> $headers
     * @param list<array{
     *     path:string,
     *     method:string,
     *     headers:array<string,string>,
     *     body:string,
     * }> $followUpRequests
     * @return array{
     *     status:int,
     *     headers:array<string,string>,
     *     header_values:array<string,list<string>>,
     *     body:string,
     *     status_line_count:int,
     *     diagnostics:string,
     *     follow_up_responses?:list<array{
     *         status:int,
     *         headers:array<string,string>,
     *         header_values:array<string,list<string>>,
     *         body:string,
     *         status_line_count:int,
     *         diagnostics:string,
     *     }>,
     * }
     */
    private function request(
        string $root,
        string $target,
        string $path = '/',
        string $method = 'GET',
        array $headers = [],
        string $body = '',
        ?string $autoPrependFile = null,
        string $enablePostDataReading = '0',
        array $followUpRequests = [],
    ): array {
        $port = self::freePort();
        $capture = $root . '/var/http-' . $target . '-' . bin2hex(random_bytes(4));
        self::mkdir($capture);
        $documentRoot = $root . '/apps/' . $target . '/public';
        $command = [
            PHP_BINARY,
            '-d',
            'enable_post_data_reading=' . $enablePostDataReading,
            '-d',
            'expose_php=0',
            '-d',
            'display_errors=0',
            '-d',
            'html_errors=0',
            '-d',
            sprintf('auto_prepend_file="%s"', addcslashes($autoPrependFile ?? '', "\\\"\$")),
            '-d',
            'auto_append_file=',
            '-d',
            'log_errors=1',
            '-d',
            sprintf('error_log="%s"', addcslashes($capture . '/errors', "\\\"\$")),
            '-d',
            'error_reporting=-1',
        ];

        $environment = getenv();

        foreach (array_keys($environment) as $name) {
            if (strtoupper((string) $name) === 'PHP_CLI_SERVER_WORKERS') {
                unset($environment[$name]);
            }
        }

        $process = proc_open(
            [
                ...$command,
                '-S',
                '127.0.0.1:' . $port,
                '-t',
                $documentRoot,
                $documentRoot . '/index.php',
            ],
            [
                0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
                1 => ['file', $capture . '/stdout', 'w'],
                2 => ['file', $capture . '/stderr', 'w'],
            ],
            $pipes,
            $root,
            $environment,
            ['bypass_shell' => true],
        );
        self::assertIsResource($process);

        $response = [];

        try {
            $response = $this->exchange($process, $port, $method, $path, $headers, $body);
            $followUpResponses = [];

            foreach ($followUpRequests as $followUpRequest) {
                $followUpResponses[] = $this->exchange(
                    $process,
                    $port,
                    $followUpRequest['method'],
                    $followUpRequest['path'],
                    $followUpRequest['headers'],
                    $followUpRequest['body'],
                );
            }

            if ($followUpResponses !== []) {
                $response['follow_up_responses'] = $followUpResponses;
            }

            $diagnostics = (string) @file_get_contents($capture . '/errors');
            $response['diagnostics'] = $diagnostics;

            foreach ($response['follow_up_responses'] ?? [] as $index => $followUpResponse) {
                $response['follow_up_responses'][$index]['diagnostics'] = $diagnostics;
            }
        } finally {
            try {
                if (is_resource($process)) {
                    $status = proc_get_status($process);

                    if ($status['running']) {
                        proc_terminate($process, 15);
                        $deadline = hrtime(true) + 1_000_000_000;

                        do {
                            $status = proc_get_status($process);

                            if (!$status['running']) {
                                break;
                            }

                            usleep(20_000);
                        } while (hrtime(true) < $deadline);
                    }

                    if ($status['running']) {
                        proc_terminate($process, 9);
                        $deadline = hrtime(true) + 1_000_000_000;

                        do {
                            $status = proc_get_status($process);

                            if (!$status['running']) {
                                break;
                            }

                            usleep(20_000);
                        } while (hrtime(true) < $deadline);
                    }

                    if ($status['running']) {
                        throw new RuntimeException('skeleton-http-e2e-server-cleanup-failed');
                    }

                    proc_close($process);
                }
            } finally {
                self::removeTree($capture);
            }
        }

        return $response;
    }

    /**
     * @param array<string, string> $headers
     * @return array{
     *     status:int,
     *     headers:array<string,string>,
     *     header_values:array<string,list<string>>,
     *     body:string,
     *     status_line_count:int,
     * }
     */
    private function exchange(
        mixed $process,
        int $port,
        string $method,
        string $path,
        array $headers,
        string $body,
    ): array {
        $socket = $this->connect($process, $port);

        try {
            $request = $method . ' ' . $path . " HTTP/1.1\r\n"
                . 'Host: 127.0.0.1:' . $port . "\r\n"
                . "Connection: close\r\n";

            foreach ($headers as $name => $value) {
                $request .= $name . ': ' . $value . "\r\n";
            }

            $request .= "\r\n" . $body;
            self::assertSame(strlen($request), fwrite($socket, $request));
            $raw = stream_get_contents($socket);
            $socketMetadata = stream_get_meta_data($socket);
            self::assertIsString($raw);
            self::assertFalse(
                $socketMetadata['timed_out'] ?? false,
                'The consumer HTTP response did not terminate within the bounded socket timeout.',
            );
        } finally {
            fclose($socket);
        }

        $separator = strpos($raw, "\r\n\r\n");
        self::assertNotFalse($separator);
        $head = substr($raw, 0, $separator);
        $responseBody = substr($raw, $separator + 4);
        self::assertMatchesRegularExpression('/\AHTTP\/1\.[01] ([0-9]{3}) /', $head);
        preg_match('/\AHTTP\/1\.[01] ([0-9]{3}) /', $head, $status);
        preg_match_all('/(?:\A|\r\n)HTTP\/1\.[01] [0-9]{3} /', $raw, $statusLines);
        $responseHeaders = [];
        $headerValues = [];

        foreach (array_slice(explode("\r\n", $head), 1) as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $name = strtolower($name);
                $value = trim($value);
                $headerValues[$name][] = $value;
                $responseHeaders[$name] = $value;
            }
        }

        return [
            'status' => (int) $status[1],
            'headers' => $responseHeaders,
            'header_values' => $headerValues,
            'body' => $responseBody,
            'status_line_count' => count($statusLines[0]),
        ];
    }

    private function connect(mixed $process, int $port): mixed
    {
        $deadline = hrtime(true) + 10_000_000_000;
        do {
            if (!proc_get_status($process)['running']) {
                self::fail('The consumer PHP server exited before accepting requests.');
            }

            $socket = @stream_socket_client('tcp://127.0.0.1:' . $port, $errorCode, $errorMessage, 0.2);
            if (is_resource($socket)) {
                stream_set_timeout($socket, 5);
                return $socket;
            }

            usleep(20_000);
        } while (hrtime(true) < $deadline);

        self::fail('The consumer PHP server did not become ready.');
    }

    private function createConsumer(): string
    {
        $root = SkeletonHttpConsumerFixture::createUninstalled();
        $this->fixtures[] = $root;

        $lockPath = $root . '/composer.lock';
        $lock = file_get_contents($lockPath);
        self::assertIsString($lock);

        if (self::$initialFixtureLock === null) {
            self::$initialFixtureLock = $lock;
        }

        self::assertSame(
            self::$initialFixtureLock,
            $lock,
            'Every isolated consumer must start from the same deterministic fixture lock state.',
        );

        self::assertDirectoryDoesNotExist($root . '/vendor');

        $install = $this->composer(
            $root,
            [
                'install',
                '--prefer-dist',
                '--no-interaction',
                '--no-scripts',
                '--no-plugins',
                '--no-ansi',
                '--no-progress',
            ],
        );
        self::assertSame(0, $install['exitCode'], $install['stdout'] . $install['stderr']);
        self::assertSame(
            $lock,
            file_get_contents($lockPath),
            'Consumer installation must preserve its fixture lock state.',
        );
        self::assertDirectoryExists($root . '/vendor');
        self::assertDirectoryDoesNotExist($root . '/var/cache/web');
        self::assertDirectoryDoesNotExist($root . '/var/cache/api');

        $this->assertLockedPackageVersion(
            $root,
            self::IMPLEMENTATIONS['nyholm'][0],
            self::IMPLEMENTATIONS['nyholm'][1],
        );

        return $root;
    }

    private function assertLockedPackageVersion(string $root, string $package, string $version): void
    {
        $lock = json_decode(
            (string) file_get_contents($root . '/composer.lock'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($lock);

        $packages = [
            ...($lock['packages'] ?? []),
            ...($lock['packages-dev'] ?? []),
        ];

        foreach ($packages as $lockedPackage) {
            if (($lockedPackage['name'] ?? null) === $package) {
                self::assertSame($version, $lockedPackage['version'] ?? null, $package);
                self::assertNotSame(
                    'path',
                    $lockedPackage['dist']['type'] ?? null,
                    $package . ' must be installed from a Composer distribution, not a local path repository.',
                );

                return;
            }
        }

        self::fail('The expected Composer package is absent from the consumer lock file: ' . $package);
    }

    /** @return array{exitCode:int,stdout:string,stderr:string} */
    private function runLauncher(string $root, array $arguments): array
    {
        return $this->runProcess([PHP_BINARY, $root . '/coretsia', ...$arguments], $root, 300);
    }

    /** @return array<string, mixed> */
    private function runJsonCommand(
        string $root,
        array $arguments,
        string $command,
        string $target,
    ): array {
        $result = $this->runLauncher($root, [...$arguments, '--format=json']);

        self::assertSame(
            0,
            $result['exitCode'],
            $command . ': ' . $result['stdout'] . $result['stderr'],
        );
        $operations = match ($command) {
            'config:validate' => ['config.validate'],
            'config:debug' => ['config.debug'],
            'config:hash' => ['config.hash'],
            'debug:modules' => ['modules.debug'],
            'config:compile' => ['config.compile'],
            'cache:verify' => ['cache.verify'],
            'routes:validate', 'routes:compile' => [],
        };

        self::assertSuccessfulCliDiagnostics(
            $root,
            $result['stderr'],
            $target,
            [$command],
            $operations,
        );

        $document = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($document);
        self::assertSame('coretsia.cli-output@1', $document['schema'] ?? null);
        self::assertSame($command, $document['meta']['command'] ?? null);
        self::assertSame('success', $document['meta']['outcome'] ?? null);
        self::assertSame(0, $document['meta']['exit_code'] ?? null);
        self::assertCount(1, $document['data']['records'] ?? []);

        $record = $document['data']['records'][0];
        self::assertSame('json', $record['type'] ?? null);

        $payload = $record['payload'] ?? null;
        self::assertIsArray($payload);
        self::assertSame($target, $payload['app_target'] ?? $payload['app'] ?? null);

        return $payload;
    }

    /** @return array{exitCode:int,stdout:string,stderr:string} */
    private function composer(string $root, array $arguments): array
    {
        return new DependencySyncProcessRunner()->runComposer($root, $arguments, 600);
    }

    /** @return array{exitCode:int,stdout:string,stderr:string} */
    private function runConsumerPhp(string $root, string $body, array $arguments = []): array
    {
        $script = $root . '/var/consumer-probe-' . bin2hex(random_bytes(4)) . '.php';
        self::write($script, "<?php\nrequire dirname(__DIR__) . '/vendor/autoload.php';\n" . $body . "\n");
        return $this->runProcess([PHP_BINARY, $script, ...$arguments], $root, 30);
    }

    /** @return array{exitCode:int,stdout:string,stderr:string} */
    private function runProcess(array $command, string $cwd, int $timeout): array
    {
        $capture = $cwd . '/var/process-' . bin2hex(random_bytes(4));
        self::mkdir($capture);
        $process = proc_open(
            $command,
            [
                0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
                1 => ['file', $capture . '/stdout', 'w'],
                2 => ['file', $capture . '/stderr', 'w'],
            ],
            $pipes,
            $cwd,
            null,
            ['bypass_shell' => true],
        );
        if (!is_resource($process)) {
            throw new RuntimeException('skeleton-http-e2e-process-start-failed');
        }

        try {
            $deadline = hrtime(true) + $timeout * 1_000_000_000;
            do {
                $status = proc_get_status($process);
                if (!$status['running']) {
                    break;
                }
                if (hrtime(true) >= $deadline) {
                    throw new RuntimeException('skeleton-http-e2e-process-timeout');
                }
                usleep(10_000);
            } while (true);

            $closed = proc_close($process);
            $process = null;
            return [
                'exitCode' => $status['exitcode'] >= 0 ? $status['exitcode'] : $closed,
                'stdout' => (string) file_get_contents($capture . '/stdout'),
                'stderr' => (string) file_get_contents($capture . '/stderr'),
            ];
        } finally {
            if (is_resource($process)) {
                if (proc_get_status($process)['running']) {
                    proc_terminate($process, 9);
                }
                proc_close($process);
            }
            self::removeTree($capture);
        }
    }

    /**
     * @param list<string> $expectedCommands
     * @param list<string> $expectedKernelOperations
     */
    private static function assertSuccessfulCliDiagnostics(
        string $root,
        string $stderr,
        string $target,
        array $expectedCommands,
        array $expectedKernelOperations,
    ): void {
        self::assertNotSame('', $stderr);
        self::assertStringEndsWith("\n", $stderr);
        self::assertStringNotContainsString("\r", $stderr);

        $commands = [];
        $kernelOperations = [];

        foreach (explode("\n", substr($stderr, 0, -1)) as $line) {
            self::assertNotSame('', $line);

            $record = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($record);
            self::assertSame($line . "\n", StableJsonEncoder::encodeStableMap($record));
            self::assertTrue(LogRecordPolicy::isValidCanonicalRecord($record));

            self::assertSame('console', $record['app_target']);
            self::assertSame('console', $record['service_name']);
            self::assertNotContains(
                $record['level'],
                ['error', 'critical', 'alert', 'emergency'],
            );

            if ($record['message'] === 'cli.command') {
                $context = $record['context'];

                self::assertIsArray($context);
                self::assertSame('info', $record['level']);
                self::assertSame('success', $context['outcome'] ?? null);
                self::assertSame(0, $context['exit_code'] ?? null);
                self::assertIsString($context['operation'] ?? null);

                $commands[] = $context['operation'];
            }

            if ($record['message'] === 'coretsia.kernel.operation') {
                $context = $record['context'];

                self::assertIsArray($context);
                self::assertSame('info', $record['level']);
                self::assertSame('success', $context['outcome'] ?? null);
                self::assertSame($target, $context['app_target'] ?? null);
                self::assertIsString($context['operation'] ?? null);

                $kernelOperations[] = $context['operation'];
            }
        }

        self::assertSame($expectedCommands, $commands);
        self::assertSame($expectedKernelOperations, $kernelOperations);

        self::assertStringNotContainsString(
            str_replace('\\', '/', $root),
            str_replace(['\\\\', '\\'], '/', $stderr),
        );

        foreach (['Stack trace', 'Fatal error', 'RuntimeException'] as $needle) {
            self::assertStringNotContainsString($needle, $stderr);
        }
    }

    private static function assertNoRuntimeDiagnostics(array $response): void
    {
        self::assertSame('', $response['diagnostics']);
        foreach (['/var/', 'vendor/', 'RuntimeException', 'Stack trace', 'Fatal error'] as $needle) {
            self::assertStringNotContainsString($needle, $response['body']);
        }
    }

    private static function assertNoRecoveryResidue(string $root): void
    {
        self::assertDirectoryDoesNotExist($root . '/var/dependency-sync/recovery');
        self::assertDirectoryDoesNotExist($root . '/var/dependency-sync');
    }

    private function artifactRoot(
        string $root,
        string $target,
        string $artifactsCacheDir = 'var/cache',
    ): string {
        return rtrim($root, '/\\') . '/' . trim($artifactsCacheDir, '/\\') . '/' . $target;
    }

    /** @return array<string, array<string, int|string>> */
    private function artifactSnapshot(
        string $root,
        string $target,
        string $artifactsCacheDir = 'var/cache',
    ): array {
        $artifactRoot = $this->artifactRoot($root, $target, $artifactsCacheDir);
        self::assertDirectoryExists($artifactRoot);

        $snapshot = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($artifactRoot, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $entry) {
            $relative = str_replace(
                '\\',
                '/',
                substr($entry->getPathname(), strlen(rtrim($artifactRoot, '/\\')) + 1),
            );

            if ($entry->isDir()) {
                $snapshot[$relative] = [
                    'type' => 'directory',
                    'mtime' => (int) filemtime($entry->getPathname()),
                ];
                continue;
            }

            self::assertTrue($entry->isFile());

            $hash = hash_file('sha256', $entry->getPathname());
            self::assertIsString($hash);

            $snapshot[$relative] = [
                'type' => 'file',
                'sha256' => $hash,
                'size' => (int) filesize($entry->getPathname()),
                'mtime' => (int) filemtime($entry->getPathname()),
            ];
        }

        ksort($snapshot, SORT_STRING);

        return $snapshot;
    }

    /**
     * @param list<string> $relativePaths
     * @return array<string, string>
     */
    private function sourceFileSnapshot(string $root, array $relativePaths): array
    {
        $snapshot = [];

        foreach ($relativePaths as $relativePath) {
            $contents = file_get_contents($root . '/' . $relativePath);
            self::assertIsString($contents);
            $snapshot[$relativePath] = hash('sha256', $contents);
        }

        ksort($snapshot, SORT_STRING);

        return $snapshot;
    }

    /** @return array<string, string> */
    private function fileTreeSnapshot(string $directory): array
    {
        self::assertDirectoryExists($directory);
        $snapshot = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY,
        );

        foreach ($iterator as $entry) {
            self::assertTrue($entry->isFile());
            $relativePath = str_replace(
                '\\',
                '/',
                substr($entry->getPathname(), strlen(rtrim($directory, '/\\')) + 1),
            );
            $hash = hash_file('sha256', $entry->getPathname());
            self::assertIsString($hash);
            $snapshot[$relativePath] = $hash;
        }

        ksort($snapshot, SORT_STRING);

        return $snapshot;
    }

    private static function freePort(): int
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        self::assertIsResource($server);
        $address = stream_socket_get_name($server, false);
        fclose($server);
        self::assertIsString($address);
        preg_match('/:(\d+)\z/', $address, $matches);
        return (int) $matches[1];
    }

    private static function writePhpArray(string $path, array $value): void
    {
        self::write($path, "<?php\n\nreturn " . var_export($value, true) . ";\n");
    }

    /** @param list<string> $classes */
    private static function writeFixtureClasses(string $directory, array $classes, string $source): void
    {
        $count = preg_match_all(
            '/^(?:(?:final|readonly) )*class ([A-Za-z_][A-Za-z0-9_]*)\b/m',
            $source,
            $matches,
            PREG_OFFSET_CAPTURE,
        );
        self::assertSame(count($classes), $count);
        self::assertSame($classes, array_column($matches[1], 0));

        $header = substr($source, 0, $matches[0][0][1]);

        foreach ($classes as $index => $class) {
            $start = $matches[0][$index][1];
            $end = $matches[0][$index + 1][1] ?? strlen($source);

            self::write(
                $directory . '/' . $class . '.php',
                $header . rtrim(substr($source, $start, $end - $start)) . "\n",
            );
        }
    }

    private static function write(string $path, string $content): void
    {
        self::mkdir(dirname($path));
        if (file_put_contents($path, $content) !== strlen($content)) {
            throw new RuntimeException('skeleton-http-e2e-write-failed');
        }
    }

    private static function mkdir(string $path): void
    {
        if (!is_dir($path) && !mkdir($path, 0777, true) && !is_dir($path)) {
            throw new RuntimeException('skeleton-http-e2e-directory-create-failed');
        }
    }

    private static function removeTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (new \FilesystemIterator($path) as $entry) {
            self::removeTree($entry->getPathname());
        }
        rmdir($path);
    }
}
