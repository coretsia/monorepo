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

namespace Coretsia\Kernel\Tests\Integration;

use Coretsia\Contracts\Module\ModuleDescriptor;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlanResolver;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanEntry;
use Coretsia\Kernel\Module\ModuleResolution;
use PHPUnit\Framework\TestCase;

final class ContainerProviderPlanIncludesApplicationProvidersTest extends TestCase
{
    private string $applicationRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->applicationRoot = ArtifactPipelineTestSupport::temporaryRoot('application-provider-plan');
        ApplicationPlanModuleAlphaFixture::$constructed = 0;
        ApplicationPlanModuleBetaFixture::$constructed = 0;
        ApplicationPlanCompositionRootFixture::$constructed = 0;
        ApplicationPlanCompositionRootFixture::$defined = 0;
        ApplicationPlanAlphaProviderFixture::$constructed = 0;
        ApplicationPlanAlphaProviderFixture::$defined = 0;
    }

    protected function tearDown(): void
    {
        ArtifactPipelineTestSupport::removeTree($this->applicationRoot);
        parent::tearDown();
    }

    public function testAppendsOnlySelectedProvidersInDeclaredOrderAfterEveryEnabledModule(): void
    {
        $resolver = new ContainerProviderPlanResolver();
        $resolution = self::resolution('web');
        $manifest = $resolution->manifest()->toArray();
        $modulePlan = $resolution->plan()->toArray();
        $declaration = $this->applicationRoot . '/apps/providers.php';

        self::assertFileDoesNotExist($declaration);
        $moduleOnly = $resolver->resolve($resolution, $this->applicationRoot);
        $moduleEntries = self::nativeEntries('web');
        self::assertSame($moduleEntries, $moduleOnly->entries());
        self::assertSame(3, \count($resolution->plan()->topologicalOrder()));

        $applicationProviders = [
            ApplicationPlanCompositionRootFixture::class,
            ApplicationPlanAlphaProviderFixture::class,
        ];
        foreach ([$applicationProviders, \array_reverse($applicationProviders)] as $providers) {
            ArtifactPipelineTestSupport::writePhpReturn($declaration, [
                'api' => [ApplicationPlanCompositionRootFixture::class],
                'web' => $providers,
                'console' => [ApplicationPlanModuleAlphaFixture::class],
                'worker' => [ApplicationPlanAlphaProviderFixture::class, ApplicationPlanAlphaProviderFixture::class],
            ]);

            $plan = $resolver->resolve($resolution, $this->applicationRoot);
            self::assertSame(
                [
                    ...$moduleEntries,
                    self::applicationEntry('web', $providers[0], 0),
                    self::applicationEntry('web', $providers[1], 1),
                ],
                $plan->entries(),
            );
            self::assertSame([...$moduleOnly->providerClasses(), ...$providers], $plan->providerClasses());
            self::assertSame($manifest, $resolution->manifest()->toArray());
            self::assertSame($modulePlan, $resolution->plan()->toArray());
            self::assertSame(0, ApplicationPlanModuleAlphaFixture::$constructed);
            self::assertSame(0, ApplicationPlanModuleBetaFixture::$constructed);
            self::assertSame(0, ApplicationPlanCompositionRootFixture::$constructed);
            self::assertSame(0, ApplicationPlanCompositionRootFixture::$defined);
            self::assertSame(0, ApplicationPlanAlphaProviderFixture::$constructed);
            self::assertSame(0, ApplicationPlanAlphaProviderFixture::$defined);
        }

        $api = self::resolution('api');
        $apiManifest = $api->manifest()->toArray();
        $apiPlan = $api->plan()->toArray();
        self::assertSame(
            [
                ...self::nativeEntries('api'),
                self::applicationEntry('api', ApplicationPlanCompositionRootFixture::class, 0),
            ],
            $resolver->resolve($api, $this->applicationRoot)->entries(),
        );
        self::assertSame($apiManifest, $api->manifest()->toArray());
        self::assertSame($apiPlan, $api->plan()->toArray());

        foreach (['console', 'worker'] as $target) {
            self::assertRejected($resolver, self::resolution($target), $this->applicationRoot);
        }

        self::assertTrue(\unlink($declaration));
        self::assertSame($moduleEntries, $resolver->resolve($resolution, $this->applicationRoot)->entries());
        self::assertSame(0, ApplicationPlanModuleAlphaFixture::$constructed);
        self::assertSame(0, ApplicationPlanModuleBetaFixture::$constructed);
        self::assertSame(0, ApplicationPlanCompositionRootFixture::$constructed);
        self::assertSame(0, ApplicationPlanAlphaProviderFixture::$constructed);
    }

    public function testConsoleApplicationProvidersRemainTerminalAfterImportedProviders(): void
    {
        $base = self::resolution('console');
        $foreignId = ModuleId::fromString('platform.imported');
        $manifest = new ModuleManifest([
            ...$base->manifest()->modules(),
            new ModuleDescriptor(
                id: $foreignId,
                composerName: 'coretsia/platform-imported',
                packageKind: 'runtime',
                moduleClass: null,
                capabilities: [],
                metadata: [
                    'consoleProviders' => [
                        [
                            'providerClass' => ApplicationPlanAlphaProviderFixture::class,
                            'availability' => 'enabled',
                        ],
                    ],
                ],
            ),
        ]);
        $webPlan = new ModulePlan(
            app: 'web',
            enabled: [$foreignId],
            excluded: [],
            topologicalOrder: [$foreignId],
            modules: [
                new ModulePlanEntry(
                    moduleId: $foreignId,
                    composerName: 'coretsia/platform-imported',
                ),
            ],
        );
        $resolution = new ModuleResolution(
            manifest: $manifest,
            plan: $base->plan(),
            projectTargets: ['web', 'console'],
            projectModulePlans: [
                'web' => $webPlan,
                'console' => $base->plan(),
            ],
        );

        ArtifactPipelineTestSupport::writePhpReturn(
            $this->applicationRoot . '/apps/providers.php',
            [
                'web' => [ApplicationPlanModuleBetaFixture::class],
                'api' => [ApplicationPlanModuleAlphaFixture::class],
                'console' => [ApplicationPlanCompositionRootFixture::class],
            ],
        );

        $plan = new ContainerProviderPlanResolver()->resolve(
            $resolution,
            $this->applicationRoot,
        );

        self::assertSame(
            [
                ...self::nativeEntries('console'),
                [
                    'moduleId' => 'platform.imported',
                    'providerClass' => ApplicationPlanAlphaProviderFixture::class,
                    'moduleOrder' => 3,
                    'providerOrder' => 0,
                    'kind' => 'contribution',
                    'enabledTargets' => ['web'],
                ],
                self::applicationEntry(
                    'console',
                    ApplicationPlanCompositionRootFixture::class,
                    0,
                    4,
                ),
            ],
            $plan->entries(),
        );
        self::assertSame(
            [
                ApplicationPlanModuleBetaFixture::class,
                ApplicationPlanModuleAlphaFixture::class,
                ApplicationPlanAlphaProviderFixture::class,
                ApplicationPlanCompositionRootFixture::class,
            ],
            $plan->providerClasses(),
        );
        self::assertSame(3, \count($resolution->plan()->topologicalOrder()));
        self::assertFalse($resolution->plan()->hasEnabledModule($foreignId));
        self::assertSame(0, ApplicationPlanModuleAlphaFixture::$constructed);
        self::assertSame(0, ApplicationPlanModuleBetaFixture::$constructed);
        self::assertSame(0, ApplicationPlanAlphaProviderFixture::$constructed);
        self::assertSame(0, ApplicationPlanAlphaProviderFixture::$defined);
        self::assertSame(0, ApplicationPlanCompositionRootFixture::$constructed);
        self::assertSame(0, ApplicationPlanCompositionRootFixture::$defined);
    }

    public function testRejectsDuplicateAndNonDefinitionProvidersWithinSelectedPlan(): void
    {
        $resolver = new ContainerProviderPlanResolver();
        $resolution = self::resolution('web');
        $declaration = $this->applicationRoot . '/apps/providers.php';

        foreach (
            [
                [ApplicationPlanModuleBetaFixture::class],
                [ApplicationPlanCompositionRootFixture::class, ApplicationPlanCompositionRootFixture::class],
                [ApplicationPlanOrdinaryServiceFixture::class],
            ] as $providers
        ) {
            ArtifactPipelineTestSupport::writePhpReturn($declaration, ['web' => $providers]);
            self::assertRejected($resolver, $resolution, $this->applicationRoot);
        }

        self::assertSame(0, ApplicationPlanCompositionRootFixture::$constructed);
        self::assertSame(0, ApplicationPlanCompositionRootFixture::$defined);
    }

    public function testDefinitionOnlyCompositionRootContributesServicesThroughOneOrderingGroup(): void
    {
        $resolution = self::resolution('web');
        $resolver = new ContainerProviderPlanResolver();
        $compiler = ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this);
        $declaration = $this->applicationRoot . '/apps/providers.php';

        foreach (
            [
                [ApplicationPlanCompositionRootFixture::class, ApplicationPlanAlphaProviderFixture::class],
                [ApplicationPlanAlphaProviderFixture::class, ApplicationPlanCompositionRootFixture::class],
            ] as $index => $providers
        ) {
            ArtifactPipelineTestSupport::writePhpReturn($declaration, ['web' => $providers]);
            $plan = $resolver->resolve($resolution, $this->applicationRoot);
            self::assertSame(
                [self::applicationEntry('web', $providers[0], 0), self::applicationEntry('web', $providers[1], 1)],
                \array_slice($plan->entries(), 2),
            );
            self::assertSame($index, ApplicationPlanCompositionRootFixture::$constructed);
            self::assertSame($index, ApplicationPlanAlphaProviderFixture::$constructed);

            $graph = $compiler->compile(
                moduleResolution: $resolution,
                compiledConfig: [],
                applicationRoot: $this->applicationRoot,
            )->toArray();

            self::assertSame(
                ['fixture.application.first', 'fixture.application.second'],
                \array_keys($graph['services']),
            );
            self::assertSame(
                ApplicationPlanOrdinaryServiceFixture::class,
                $graph['services']['fixture.application.first']['construction']['class'],
            );
            self::assertSame(
                ApplicationPlanDelegatedServiceFixture::class,
                $graph['services']['fixture.application.second']['construction']['class'],
            );
            self::assertSame(
                [['id' => 'fixture.application.first', 'type' => 'service']],
                $graph['services']['fixture.application.second']['arguments'],
            );
            self::assertSame($index === 0 ? 'alpha' : 'delegate', $graph['parameters']['fixture.application.order']);
            self::assertSame($index + 1, ApplicationPlanCompositionRootFixture::$constructed);
            self::assertSame($index + 1, ApplicationPlanCompositionRootFixture::$defined);
            self::assertSame($index + 1, ApplicationPlanAlphaProviderFixture::$constructed);
            self::assertSame($index + 1, ApplicationPlanAlphaProviderFixture::$defined);
        }
    }

    private static function assertRejected(
        ContainerProviderPlanResolver $resolver,
        ModuleResolution $resolution,
        string $applicationRoot,
    ): void {
        try {
            $resolver->resolve($resolution, $applicationRoot);
            self::fail('Expected invalid provider rejection.');
        } catch (ContainerDefinitionInvalidException $exception) {
            self::assertSame(ContainerDefinitionInvalidException::REASON_PROVIDER_INVALID, $exception->reason());
        }
    }

    /**
     * @return list<array{
     *     moduleId: string,
     *     providerClass: string,
     *     moduleOrder: int,
     *     providerOrder: int,
     *     kind: 'native',
     *     enabledTargets: list<string>
     * }>
     */
    private static function nativeEntries(string $target): array
    {
        return [
            [
                'moduleId' => 'platform.beta',
                'providerClass' => ApplicationPlanModuleBetaFixture::class,
                'moduleOrder' => 0,
                'providerOrder' => 0,
                'kind' => 'native',
                'enabledTargets' => [$target],
            ],
            [
                'moduleId' => 'platform.alpha',
                'providerClass' => ApplicationPlanModuleAlphaFixture::class,
                'moduleOrder' => 1,
                'providerOrder' => 0,
                'kind' => 'native',
                'enabledTargets' => [$target],
            ],
        ];
    }

    /**
     * @return array{
     *     moduleId: null,
     *     providerClass: string,
     *     moduleOrder: int,
     *     providerOrder: int,
     *     kind: 'application',
     *     enabledTargets: list<string>
     * }
     */
    private static function applicationEntry(
        string $target,
        string $provider,
        int $order,
        int $moduleOrder = 3,
    ): array {
        return [
            'moduleId' => null,
            'providerClass' => $provider,
            'moduleOrder' => $moduleOrder,
            'providerOrder' => $order,
            'kind' => 'application',
            'enabledTargets' => [$target],
        ];
    }

    private static function resolution(string $target): ModuleResolution
    {
        $descriptors = [];
        $entries = [];
        $ids = [];

        foreach (
            [
                'platform.alpha' => [ApplicationPlanModuleAlphaFixture::class],
                'platform.beta' => [ApplicationPlanModuleBetaFixture::class],
                'platform.empty' => [],
            ] as $name => $providers
        ) {
            $id = ModuleId::fromString($name);
            $composerName = 'coretsia/' . \str_replace('.', '-', $name);
            $ids[$name] = $id;
            $descriptors[] = new ModuleDescriptor(
                id: $id,
                composerName: $composerName,
                packageKind: 'runtime',
                moduleClass: null,
                capabilities: [],
                metadata: ['providers' => $providers],
            );
            $entries[] = new ModulePlanEntry(moduleId: $id, composerName: $composerName);
        }

        $plan = new ModulePlan(
            app: $target,
            enabled: \array_values($ids),
            excluded: [],
            topologicalOrder: [$ids['platform.beta'], $ids['platform.alpha'], $ids['platform.empty']],
            modules: $entries,
        );

        return new ModuleResolution(
            manifest: new ModuleManifest($descriptors),
            plan: $plan,
            projectTargets: $target === 'console' ? ['console'] : [],
            projectModulePlans: $target === 'console' ? ['console' => $plan] : [],
        );
    }
}

final class ApplicationPlanModuleBetaFixture implements ContainerDefinitionProviderInterface
{
    public static int $constructed = 0;

    public function __construct()
    {
        ++self::$constructed;
    }

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions->parameter('fixture.application.order', 'module-beta');
    }
}

final class ApplicationPlanModuleAlphaFixture implements ContainerDefinitionProviderInterface
{
    public static int $constructed = 0;

    public function __construct()
    {
        ++self::$constructed;
    }

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions->parameter('fixture.application.order', 'module-alpha');
    }
}

final class ApplicationPlanCompositionRootFixture implements ContainerDefinitionProviderInterface
{
    public static int $constructed = 0;
    public static int $defined = 0;

    public function __construct()
    {
        ++self::$constructed;
    }

    /** @return list<string> */
    public static function requiredModules(): array
    {
        // Deliberately not part of the provider SPI or module selection input.
        throw new \LogicException('application-provider-module-prerequisites-must-not-be-read');
    }

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        ++self::$defined;
        $definitions->classService('fixture.application.first', ApplicationPlanOrdinaryServiceFixture::class);
        new ApplicationPlanDefinitionDelegateFixture()->contribute($definitions);
    }
}

final class ApplicationPlanAlphaProviderFixture implements ContainerDefinitionProviderInterface
{
    public static int $constructed = 0;
    public static int $defined = 0;

    public function __construct()
    {
        ++self::$constructed;
    }

    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        ++self::$defined;
        $definitions->parameter('fixture.application.order', 'alpha');
    }
}

final class ApplicationPlanDefinitionDelegateFixture
{
    public function contribute(ContainerDefinitionBuilder $definitions): void
    {
        $definitions
            ->classService(
                id: 'fixture.application.second',
                class: ApplicationPlanDelegatedServiceFixture::class,
                arguments: [ContainerValueReference::service('fixture.application.first')],
            )
            ->parameter('fixture.application.order', 'delegate');
    }
}

final class ApplicationPlanOrdinaryServiceFixture
{
}

final readonly class ApplicationPlanDelegatedServiceFixture
{
    public function __construct(public ApplicationPlanOrdinaryServiceFixture $dependency)
    {
    }
}
