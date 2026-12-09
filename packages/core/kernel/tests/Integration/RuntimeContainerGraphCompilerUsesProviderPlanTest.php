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

use Coretsia\Foundation\Clock\SystemClock;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Provider\FoundationServiceProvider;
use Coretsia\Kernel\Tests\Fixtures\ContainerDefinitionFixtureClock;
use Coretsia\Kernel\Tests\Fixtures\ContainerDefinitionFixtureService;
use Coretsia\Kernel\Tests\Fixtures\ContainerDefinitionProviderFixture;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

final class RuntimeContainerGraphCompilerUsesProviderPlanTest extends TestCase
{
    private string $applicationRoot;

    protected function setUp(): void
    {
        $this->applicationRoot = ArtifactPipelineTestSupport::temporaryRoot('runtime-graph-provider-plan');
    }

    protected function tearDown(): void
    {
        ArtifactPipelineTestSupport::removeTree($this->applicationRoot);
    }

    public function testUsesDeclaredProviderPlanOrderWithoutResortingProviders(): void
    {
        $compiler = ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this);
        $compiledConfig = ArtifactPipelineTestSupport::defaultConfig();

        self::assertFileDoesNotExist($this->applicationRoot . '/apps/providers.php');

        $foundationThenFixture = $compiler->compile(
            moduleResolution: ArtifactPipelineTestSupport::moduleResolution([
                FoundationServiceProvider::class,
                ContainerDefinitionProviderFixture::class,
            ]),
            compiledConfig: $compiledConfig,
            applicationRoot: $this->applicationRoot,
        )->toArray();

        self::assertArrayHasKey(
            ContainerDefinitionFixtureService::class,
            $foundationThenFixture['services'],
        );
        self::assertSame(
            ContainerDefinitionFixtureClock::class,
            $foundationThenFixture['aliases'][ClockInterface::class] ?? null,
            'The later fixture provider must override the earlier Foundation alias.',
        );

        $fixtureThenFoundation = $compiler->compile(
            moduleResolution: ArtifactPipelineTestSupport::moduleResolution([
                ContainerDefinitionProviderFixture::class,
                FoundationServiceProvider::class,
            ]),
            compiledConfig: $compiledConfig,
            applicationRoot: $this->applicationRoot,
        )->toArray();

        self::assertSame(
            SystemClock::class,
            $fixtureThenFoundation['aliases'][ClockInterface::class] ?? null,
            'The later Foundation provider must override the earlier fixture alias.',
        );
    }

    public function testUsesOnlyAuthoritativeApplicationProviderDeclarationsAndCompiledConfig(): void
    {
        $compiler = ArtifactPipelineTestSupport::runtimeContainerGraphCompiler($this);
        $resolution = ArtifactPipelineTestSupport::moduleResolution([
            FoundationServiceProvider::class,
        ]);
        $compiledConfig = ArtifactPipelineTestSupport::defaultConfig();
        $compiledConfig['custom']['container_fixture']['value'] = 'effective-config-value';

        self::assertFileDoesNotExist($this->applicationRoot . '/apps/providers.php');
        $moduleOnly = $compiler->compile(
            moduleResolution: $resolution,
            compiledConfig: $compiledConfig,
            applicationRoot: $this->applicationRoot,
        )->toArray();

        // Configuration data cannot introduce application provider declarations.
        $compiledConfig['apps'] = ['providers' => ['web' => [ContainerDefinitionProviderFixture::class]]];
        self::assertSame(
            $moduleOnly,
            $compiler->compile(
                moduleResolution: $resolution,
                compiledConfig: $compiledConfig,
                applicationRoot: $this->applicationRoot,
            )->toArray(),
        );
        self::assertArrayNotHasKey(ContainerDefinitionFixtureService::class, $moduleOnly['services']);
        self::assertSame(SystemClock::class, $moduleOnly['aliases'][ClockInterface::class]);

        foreach (['config/app.php', 'config/roots.php', 'apps/web/config/roots.php'] as $relativePath) {
            $path = $this->applicationRoot . '/' . $relativePath;
            if (!\is_dir(\dirname($path))) {
                \mkdir(\dirname($path), 0777, true);
            }
            self::assertIsInt(\file_put_contents($path, '<?php throw new \LogicException("unexpected-config-read");'));
        }

        ArtifactPipelineTestSupport::writePhpReturn(
            $this->applicationRoot . '/apps/providers.php',
            [
                'web' => [
                    ContainerDefinitionProviderFixture::class,
                    RuntimeGraphApplicationProviderFixture::class,
                ],
            ],
        );

        $graph = $compiler->compile(
            moduleResolution: $resolution,
            compiledConfig: $compiledConfig,
            applicationRoot: $this->applicationRoot,
        )->toArray();

        self::assertArrayHasKey(SystemClock::class, $graph['services']);
        self::assertArrayHasKey(ContainerDefinitionFixtureService::class, $graph['services']);
        self::assertSame(ContainerDefinitionFixtureClock::class, $graph['aliases'][ClockInterface::class]);
        self::assertSame(SystemClock::class, $graph['aliases']['fixture.module-clock']);
        self::assertSame(ContainerDefinitionFixtureService::class, $graph['aliases']['fixture.application-service']);
        self::assertSame(
            'effective-config-value',
            $graph['parameters'][ContainerDefinitionProviderFixture::PARAMETER_NAME],
        );
    }
}

final class RuntimeGraphApplicationProviderFixture implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions
            ->alias('fixture.module-clock', SystemClock::class)
            ->alias('fixture.application-service', ContainerDefinitionFixtureService::class)
            ->requireService(SystemClock::class)
            ->requireService(ContainerDefinitionFixtureService::class);
    }
}
