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
use Coretsia\Foundation\Provider\FoundationServiceProvider;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlanResolver;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanEntry;
use Coretsia\Kernel\Module\ModuleResolution;
use Coretsia\Kernel\Provider\KernelServiceProvider;
use PHPUnit\Framework\TestCase;

final class ContainerProviderPlanPreservesDeclaredProviderOrderTest extends TestCase
{
    public function testPreservesDeclaredProviderOrderWithoutFqcnSorting(): void
    {
        $moduleId = ModuleId::fromString('core.kernel');
        $manifest = new ModuleManifest([
            new ModuleDescriptor(
                id: $moduleId,
                composerName: 'coretsia/core-kernel',
                packageKind: 'runtime',
                moduleClass: null,
                capabilities: [],
                metadata: [
                    'providers' => [
                        KernelServiceProvider::class,
                        FoundationServiceProvider::class,
                    ],
                ],
            ),
        ]);
        $resolution = new ModuleResolution(
            manifest: $manifest,
            plan: new ModulePlan(
                app: 'api',
                enabled: [
                    $moduleId,
                ],
                excluded: [],
                topologicalOrder: [
                    $moduleId,
                ],
                modules: [
                    new ModulePlanEntry(
                        moduleId: $moduleId,
                        composerName: 'coretsia/core-kernel',
                    ),
                ],
            ),
            projectTargets: [],
            projectModulePlans: [],
        );

        $applicationRoot = ArtifactPipelineTestSupport::temporaryRoot('provider-plan-declared-order');

        try {
            self::assertFileDoesNotExist($applicationRoot . '/apps/providers.php');
            $plan = new ContainerProviderPlanResolver()->resolve(
                resolution: $resolution,
                applicationRoot: $applicationRoot,
            );
        } finally {
            ArtifactPipelineTestSupport::removeTree($applicationRoot);
        }

        self::assertSame(
            [
                KernelServiceProvider::class,
                FoundationServiceProvider::class,
            ],
            $plan->providerClasses(),
        );
        self::assertSame(
            [
                [
                    'moduleId' => 'core.kernel',
                    'providerClass' => KernelServiceProvider::class,
                    'moduleOrder' => 0,
                    'providerOrder' => 0,
                    'kind' => 'native',
                    'enabledTargets' => ['api'],
                ],
                [
                    'moduleId' => 'core.kernel',
                    'providerClass' => FoundationServiceProvider::class,
                    'moduleOrder' => 0,
                    'providerOrder' => 1,
                    'kind' => 'native',
                    'enabledTargets' => ['api'],
                ],
            ],
            $plan->entries(),
        );
    }

    public function testConsoleCompositionPreservesProviderOrderIndependentOfProjectMembershipOrder(): void
    {
        $descriptors = [];
        $entries = [];

        foreach (
            [
                'platform.zulu' => [
                    'providers' => [
                        KernelServiceProvider::class,
                        FoundationServiceProvider::class,
                    ],
                ],
                'platform.delta' => [
                    'consoleProviders' => [
                        [
                            'providerClass' => DeclaredOrderProjectContributionFixture::class,
                            'availability' => 'installed-project',
                        ],
                    ],
                ],
                'platform.alpha' => [
                    'providers' => [DeclaredOrderNativeProviderFixture::class],
                ],
                'platform.beta' => [
                    'consoleProviders' => [
                        [
                            'providerClass' => DeclaredOrderZuluContributionFixture::class,
                            'availability' => 'installed-project',
                        ],
                        [
                            'providerClass' => DeclaredOrderAlphaContributionFixture::class,
                            'availability' => 'enabled',
                        ],
                    ],
                ],
            ] as $moduleId => $metadata
        ) {
            $id = ModuleId::fromString($moduleId);
            $composerName = 'coretsia/' . \str_replace('.', '-', $moduleId);

            $descriptors[] = new ModuleDescriptor(
                id: $id,
                composerName: $composerName,
                packageKind: 'runtime',
                moduleClass: null,
                capabilities: [],
                metadata: $metadata,
            );
            $entries[$moduleId] = new ModulePlanEntry(
                moduleId: $id,
                composerName: $composerName,
            );
        }

        $console = self::modulePlan('console', [
            $entries['platform.zulu'],
            $entries['platform.alpha'],
        ]);
        $web = self::modulePlan('web', [
            $entries['platform.alpha'],
            $entries['platform.beta'],
        ]);
        $worker = self::modulePlan('worker', [
            $entries['platform.beta'],
        ]);
        $projectPlans = [
            'worker' => $worker,
            'console' => $console,
            'web' => $web,
        ];

        $expectedEntries = [
            self::entry(
                'platform.zulu',
                KernelServiceProvider::class,
                0,
                0,
                'native',
                ['console'],
            ),
            self::entry(
                'platform.zulu',
                FoundationServiceProvider::class,
                0,
                1,
                'native',
                ['console'],
            ),
            self::entry(
                'platform.alpha',
                DeclaredOrderNativeProviderFixture::class,
                1,
                0,
                'native',
                ['console', 'web'],
            ),
            self::entry(
                'platform.beta',
                DeclaredOrderZuluContributionFixture::class,
                2,
                0,
                'project-contribution',
                ['web', 'worker'],
            ),
            self::entry(
                'platform.beta',
                DeclaredOrderAlphaContributionFixture::class,
                2,
                1,
                'contribution',
                ['web', 'worker'],
            ),
            self::entry(
                'platform.delta',
                DeclaredOrderProjectContributionFixture::class,
                3,
                0,
                'project-contribution',
                [],
            ),
            self::entry(
                null,
                DeclaredOrderZuluApplicationFixture::class,
                4,
                0,
                'application',
                ['console'],
            ),
            self::entry(
                null,
                DeclaredOrderAlphaApplicationFixture::class,
                4,
                1,
                'application',
                ['console'],
            ),
        ];

        $applicationRoot = ArtifactPipelineTestSupport::temporaryRoot('provider-plan-console-declared-order');

        try {
            ArtifactPipelineTestSupport::writePhpReturn(
                $applicationRoot . '/apps/providers.php',
                [
                    'web' => [KernelServiceProvider::class],
                    'console' => [
                        DeclaredOrderZuluApplicationFixture::class,
                        DeclaredOrderAlphaApplicationFixture::class,
                    ],
                ],
            );

            $resolver = new ContainerProviderPlanResolver();

            foreach ([$descriptors, \array_reverse($descriptors)] as $installedDescriptors) {
                foreach ([$projectPlans, \array_reverse($projectPlans, true)] as $plans) {
                    $resolution = new ModuleResolution(
                        manifest: new ModuleManifest($installedDescriptors),
                        plan: $console,
                        projectTargets: \array_keys($plans),
                        projectModulePlans: $plans,
                    );

                    $plan = $resolver->resolve($resolution, $applicationRoot);

                    self::assertSame($expectedEntries, $plan->entries());
                    self::assertSame(
                        \array_column($expectedEntries, 'providerClass'),
                        $plan->providerClasses(),
                    );
                }
            }
        } finally {
            ArtifactPipelineTestSupport::removeTree($applicationRoot);
        }
    }

    /**
     * @param list<ModulePlanEntry> $entries
     */
    private static function modulePlan(string $target, array $entries): ModulePlan
    {
        $ids = \array_map(
            static fn (ModulePlanEntry $entry): ModuleId => $entry->moduleId(),
            $entries,
        );

        return new ModulePlan(
            app: $target,
            enabled: $ids,
            excluded: [],
            topologicalOrder: $ids,
            modules: $entries,
        );
    }

    /**
     * @param list<string> $enabledTargets
     *
     * @return array{
     *     moduleId: string|null,
     *     providerClass: string,
     *     moduleOrder: int,
     *     providerOrder: int,
     *     kind: string,
     *     enabledTargets: list<string>
     * }
     */
    private static function entry(
        ?string $moduleId,
        string $providerClass,
        int $moduleOrder,
        int $providerOrder,
        string $kind,
        array $enabledTargets,
    ): array {
        return [
            'moduleId' => $moduleId,
            'providerClass' => $providerClass,
            'moduleOrder' => $moduleOrder,
            'providerOrder' => $providerOrder,
            'kind' => $kind,
            'enabledTargets' => $enabledTargets,
        ];
    }
}

abstract class DeclaredOrderProviderFixture implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
    }
}

final class DeclaredOrderNativeProviderFixture extends DeclaredOrderProviderFixture
{
}

final class DeclaredOrderProjectContributionFixture extends DeclaredOrderProviderFixture
{
}

final class DeclaredOrderZuluContributionFixture extends DeclaredOrderProviderFixture
{
}

final class DeclaredOrderAlphaContributionFixture extends DeclaredOrderProviderFixture
{
}

final class DeclaredOrderZuluApplicationFixture extends DeclaredOrderProviderFixture
{
}

final class DeclaredOrderAlphaApplicationFixture extends DeclaredOrderProviderFixture
{
}
