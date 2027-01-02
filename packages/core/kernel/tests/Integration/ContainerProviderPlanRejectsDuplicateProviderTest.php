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
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlanResolver;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanEntry;
use Coretsia\Kernel\Module\ModuleResolution;
use Coretsia\Kernel\Provider\KernelServiceProvider;
use PHPUnit\Framework\TestCase;

final class ContainerProviderPlanRejectsDuplicateProviderTest extends TestCase
{
    public function testRejectsProviderDeclaredByMoreThanOneEnabledModule(): void
    {
        $alpha = ModuleId::fromString('platform.alpha');
        $beta = ModuleId::fromString('platform.beta');
        $manifest = new ModuleManifest([
            self::descriptor($alpha),
            self::descriptor($beta),
        ]);
        $resolution = new ModuleResolution(
            manifest: $manifest,
            plan: new ModulePlan(
                app: 'api',
                enabled: [
                    $alpha,
                    $beta,
                ],
                excluded: [],
                topologicalOrder: [
                    $alpha,
                    $beta,
                ],
                modules: [
                    self::entry($alpha),
                    self::entry($beta),
                ],
            ),
            projectTargets: [],
            projectModulePlans: [],
        );

        $applicationRoot = ArtifactPipelineTestSupport::temporaryRoot('provider-plan-duplicate-provider');

        try {
            self::assertFileDoesNotExist($applicationRoot . '/apps/providers.php');
            new ContainerProviderPlanResolver()->resolve(
                resolution: $resolution,
                applicationRoot: $applicationRoot,
            );

            self::fail('Expected duplicate provider class to be rejected.');
        } catch (ContainerDefinitionInvalidException $exception) {
            self::assertSame(
                ContainerDefinitionInvalidException::REASON_PROVIDER_INVALID,
                $exception->reason(),
            );
            self::assertSame(
                'CORETSIA_CONTAINER_DEFINITION_INVALID: container-definition-invalid',
                $exception->getMessage(),
            );
        } finally {
            ArtifactPipelineTestSupport::removeTree($applicationRoot);
        }
    }

    public function testRejectsDuplicateProviderIdentitiesAcrossCompositionGroupsBeforeExecution(): void
    {
        $applicationRoot = ArtifactPipelineTestSupport::temporaryRoot('provider-plan-duplicate-composition');
        $provider = ProviderPlanDuplicateProbeFixture::class;
        $slots = [
            'native',
            'native-other',
            'enabled',
            'enabled-other',
            'project',
            'application',
        ];
        ProviderPlanDuplicateProbeFixture::$constructed = 0;
        ProviderPlanDuplicateProbeFixture::$defined = 0;

        try {
            $resolver = new ContainerProviderPlanResolver();
            $compiler = ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this);

            foreach ($slots as $index => $first) {
                foreach (\array_slice($slots, $index + 1) as $second) {
                    foreach ([KernelServiceProvider::class, $provider, \strtolower($provider)] as $candidate) {
                        $providers = [
                            $first => $provider,
                            $second => $candidate,
                        ];
                        $resolution = self::consoleResolution($providers);

                        ArtifactPipelineTestSupport::writePhpReturn(
                            $applicationRoot . '/apps/providers.php',
                            [
                                'console' => isset($providers['application'])
                                    ? [$providers['application']]
                                    : [],
                            ],
                        );

                        if ($candidate === KernelServiceProvider::class) {
                            // The same composition with distinct provider identities must be valid.
                            $plan = $resolver->resolve($resolution, $applicationRoot);
                            self::assertSame([$provider, $candidate], $plan->providerClasses());
                        } else {
                            try {
                                $compiler->compile(
                                    moduleResolution: $resolution,
                                    compiledConfig: [],
                                    applicationRoot: $applicationRoot,
                                );

                                self::fail('Expected duplicate provider identity to be rejected before execution.');
                            } catch (ContainerDefinitionInvalidException $exception) {
                                self::assertSame(
                                    ContainerDefinitionInvalidException::REASON_PROVIDER_INVALID,
                                    $exception->reason(),
                                );
                                self::assertSame(
                                    'CORETSIA_CONTAINER_DEFINITION_INVALID: container-definition-invalid',
                                    $exception->getMessage(),
                                );
                            }
                        }

                        self::assertSame(0, ProviderPlanDuplicateProbeFixture::$constructed);
                        self::assertSame(0, ProviderPlanDuplicateProbeFixture::$defined);
                    }
                }
            }
        } finally {
            ArtifactPipelineTestSupport::removeTree($applicationRoot);
        }
    }

    /**
     * @param array<string, string> $providers
     */
    private static function consoleResolution(array $providers): ModuleResolution
    {
        $descriptors = [];
        $ids = [];
        $entries = [];

        foreach (
            [
                'native' => 'platform.alpha',
                'native-other' => 'platform.beta',
                'enabled' => 'platform.delta',
                'enabled-other' => 'platform.epsilon',
                'project' => 'platform.gamma',
            ] as $slot => $moduleId
        ) {
            $id = ModuleId::fromString($moduleId);
            $metadata = [];

            if (isset($providers[$slot])) {
                $metadata = match ($slot) {
                    'native', 'native-other' => [
                        'providers' => [$providers[$slot]],
                    ],
                    default => [
                        'consoleProviders' => [
                            [
                                'providerClass' => $providers[$slot],
                                'availability' => $slot === 'project' ? 'installed-project' : 'enabled',
                            ],
                        ],
                    ],
                };
            }

            $descriptors[] = new ModuleDescriptor(
                id: $id,
                composerName: self::composerName($id),
                packageKind: 'runtime',
                moduleClass: null,
                capabilities: [],
                metadata: $metadata,
            );
            $ids[$slot] = $id;
            $entries[$slot] = self::entry($id);
        }

        $console = new ModulePlan(
            app: 'console',
            enabled: [$ids['native'], $ids['native-other']],
            excluded: [],
            topologicalOrder: [$ids['native'], $ids['native-other']],
            modules: [$entries['native'], $entries['native-other']],
        );
        $web = new ModulePlan(
            app: 'web',
            enabled: [$ids['enabled'], $ids['enabled-other']],
            excluded: [],
            topologicalOrder: [$ids['enabled'], $ids['enabled-other']],
            modules: [$entries['enabled'], $entries['enabled-other']],
        );

        return new ModuleResolution(
            manifest: new ModuleManifest($descriptors),
            plan: $console,
            projectTargets: ['web', 'console'],
            projectModulePlans: [
                'web' => $web,
                'console' => $console,
            ],
        );
    }

    private static function descriptor(ModuleId $moduleId): ModuleDescriptor
    {
        return new ModuleDescriptor(
            id: $moduleId,
            composerName: self::composerName($moduleId),
            packageKind: 'runtime',
            moduleClass: null,
            capabilities: [],
            metadata: [
                'providers' => [
                    KernelServiceProvider::class,
                ],
            ],
        );
    }

    private static function entry(ModuleId $moduleId): ModulePlanEntry
    {
        return new ModulePlanEntry(
            moduleId: $moduleId,
            composerName: self::composerName($moduleId),
        );
    }

    private static function composerName(ModuleId $moduleId): string
    {
        return 'coretsia/' . \str_replace('.', '-', $moduleId->value());
    }
}

final class ProviderPlanDuplicateProbeFixture implements ContainerDefinitionProviderInterface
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
    }
}
