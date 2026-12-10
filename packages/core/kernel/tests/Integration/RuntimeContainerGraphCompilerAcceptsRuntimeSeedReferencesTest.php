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

use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Runtime\AppTargetProviderInterface;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Provider\KernelServiceFactory;
use Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class RuntimeContainerGraphCompilerAcceptsRuntimeSeedReferencesTest extends TestCase
{
    private string $applicationRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->applicationRoot = ArtifactPipelineTestSupport::temporaryRoot('graph-runtime-seed-references');
        self::assertFileDoesNotExist($this->applicationRoot . '/apps/providers.php');
    }

    protected function tearDown(): void
    {
        ArtifactPipelineTestSupport::removeTree($this->applicationRoot);

        parent::tearDown();
    }

    public function testAcceptsCanonicalRuntimeSeedsAsExternalReferences(): void
    {
        $payload = ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this)->compile(
            moduleResolution: ArtifactPipelineTestSupport::moduleResolution([
                RuntimeContainerGraphCompilerRuntimeSeedReferencesProvider::class,
            ]),
            compiledConfig: ArtifactPipelineTestSupport::defaultConfig(),
            applicationRoot: $this->applicationRoot,
        )->toArray();

        self::assertArrayHasKey(
            RuntimeContainerGraphCompilerRuntimeSeedReferencesSubject::class,
            $payload['services'],
        );

        self::assertSame(
            [
                Container::class,
                ContainerInterface::class,
                TagRegistry::class,
                ConfigRepositoryInterface::class,
                ModulePlan::class,
                RuntimePathContext::class,
                RuntimeDiagnosticsInput::class,
            ],
            \array_column(
                $payload['services'][RuntimeContainerGraphCompilerRuntimeSeedReferencesSubject::class]['arguments'],
                'id',
            ),
        );
        self::assertSame(
            [
                'arguments' => [
                    ['id' => ModulePlan::class, 'type' => 'service'],
                ],
                'construction' => [
                    'factory' => [
                        'class' => KernelServiceFactory::class,
                        'kind' => 'class-method',
                        'method' => 'appTargetProvider',
                    ],
                ],
                'id' => AppTargetProviderInterface::class,
                'shared' => true,
                'type' => 'factory',
            ],
            $payload['services'][AppTargetProviderInterface::class],
        );
        self::assertArrayNotHasKey(AppTargetProviderInterface::class, $payload['aliases']);
        self::assertArrayNotHasKey(ModulePlan::class, $payload['services']);
        self::assertArrayNotHasKey(ModulePlan::class, $payload['aliases']);
        self::assertArrayNotHasKey(RuntimeDiagnosticsInput::class, $payload['services']);
        self::assertArrayNotHasKey(RuntimeDiagnosticsInput::class, $payload['aliases']);
    }
}

final class RuntimeContainerGraphCompilerRuntimeSeedReferencesProvider implements ContainerDefinitionProviderInterface
{
    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        $runtimeSeedIds = [
            Container::class,
            ContainerInterface::class,
            TagRegistry::class,
            ConfigRepositoryInterface::class,
            ModulePlan::class,
            RuntimePathContext::class,
            RuntimeDiagnosticsInput::class,
        ];

        $definitions->classService(
            id: RuntimeContainerGraphCompilerRuntimeSeedReferencesSubject::class,
            class: RuntimeContainerGraphCompilerRuntimeSeedReferencesSubject::class,
            arguments: \array_map(
                static fn (
                    string $serviceId,
                ): ContainerValueReference => ContainerValueReference::service(
                    $serviceId,
                ),
                $runtimeSeedIds,
            ),
        );

        $definitions->classMethodFactory(
            id: AppTargetProviderInterface::class,
            factoryClass: KernelServiceFactory::class,
            method: 'appTargetProvider',
            arguments: [
                ContainerValueReference::service(ModulePlan::class),
            ],
        );

        foreach ($runtimeSeedIds as $serviceId) {
            $definitions->requireService($serviceId);
        }
    }
}

final class RuntimeContainerGraphCompilerRuntimeSeedReferencesSubject
{
}
