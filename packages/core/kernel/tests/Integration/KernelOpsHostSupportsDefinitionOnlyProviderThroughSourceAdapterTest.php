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

use Coretsia\Foundation\Container\ContainerBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Container\Definition\ContainerValueReference;
use Coretsia\Foundation\Container\Exception\ContainerDefinitionInvalidException;
use Coretsia\Foundation\Container\ServiceProviderInterface;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Boot\BootstrapConfig;
use Coretsia\Kernel\Container\ContainerGraphCompletenessValidator;
use Coretsia\Kernel\Container\Provider\ContainerProviderPlan;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsSourceDefinitionProviderAdapter;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class KernelOpsHostSupportsDefinitionOnlyProviderThroughSourceAdapterTest extends TestCase
{
    public function testDefinitionOnlyProviderIsAdaptedOnceAndDefinitionsRemainCanonical(): void
    {
        KernelOpsDefinitionOnlyProviderFixture::$instances = 0;
        KernelOpsDefinitionOnlyProviderFixture::$defines = 0;
        KernelOpsDualProviderFixture::$instances = 0;
        KernelOpsDualProviderFixture::$defines = 0;
        KernelOpsDualProviderFixture::$registers = 0;

        $plan = new ContainerProviderPlan([
            [
                'moduleId' => 'core.fixture',
                'providerClass' => KernelOpsDefinitionOnlyProviderFixture::class,
                'moduleOrder' => 0,
                'providerOrder' => 0,
                'kind' => 'native',
                'enabledTargets' => ['web'],
            ],
            [
                'moduleId' => 'core.fixture',
                'providerClass' => KernelOpsDualProviderFixture::class,
                'moduleOrder' => 0,
                'providerOrder' => 1,
                'kind' => 'native',
                'enabledTargets' => ['web'],
            ],
        ]);

        $method = new ReflectionMethod(KernelOpsHostBooter::class, 'sourceProviders');
        $providers = $method->invoke(
            null,
            $plan,
            new ContainerGraphCompletenessValidator(),
        );

        self::assertCount(2, $providers);
        self::assertInstanceOf(KernelOpsSourceDefinitionProviderAdapter::class, $providers[0]);
        self::assertInstanceOf(KernelOpsDualProviderFixture::class, $providers[1]);
        self::assertSame(1, KernelOpsDefinitionOnlyProviderFixture::$instances);
        self::assertSame(1, KernelOpsDualProviderFixture::$instances);

        foreach ($providers as $provider) {
            self::assertInstanceOf(ServiceProviderInterface::class, $provider);
            self::assertInstanceOf(ContainerDefinitionProviderInterface::class, $provider);
        }

        $builder = new ContainerBuilder(config: ['fixture' => true]);
        $builder->registerProviders(
            providers: $providers,
            admitRegistrations: static function (array $registrations) use ($plan): void {
                self::assertCount(2, $registrations);
                self::assertSame([], $registrations[0]['imperativeOperations']);
                self::assertSame([], $registrations[1]['imperativeOperations']);
                self::assertSame(
                    ['parameter', 'service.class', 'alias', 'tag'],
                    \array_column($registrations[0]['definitions']->toDescriptorStream(), 'kind'),
                );
                self::assertSame(
                    ['service.class'],
                    \array_column($registrations[1]['definitions']->toDescriptorStream(), 'kind'),
                );
                self::assertSame(
                    [],
                    new ContainerGraphCompletenessValidator()->validateProviderRegistrations(
                        providerPlan: $plan,
                        registrations: $registrations,
                        console: false,
                    ),
                );
            },
        );
        $container = $builder->build();
        $tagRegistry = $container->get(TagRegistry::class);

        self::assertInstanceOf(TagRegistry::class, $tagRegistry);
        self::assertSame(1, KernelOpsDefinitionOnlyProviderFixture::$defines);
        self::assertSame(1, KernelOpsDualProviderFixture::$defines);
        self::assertSame(1, KernelOpsDualProviderFixture::$registers);
        self::assertTrue($container->has(KernelOpsDefinitionOnlyService::class));
        self::assertTrue($container->has('fixture.alias'));
        self::assertSame(
            'fixture-value',
            $container->get(KernelOpsDefinitionOnlyService::class)->parameter,
        );
        self::assertSame(
            KernelOpsDefinitionOnlyService::class,
            $container->get('fixture.alias')::class,
        );
        self::assertSame(
            'fixture-value',
            $container->get('fixture.alias')->parameter,
        );
        self::assertSame(
            [KernelOpsDefinitionOnlyService::class],
            \array_map(
                static fn ($tagged): string => $tagged->id(),
                $tagRegistry->all('fixture.tag'),
            ),
        );
    }

    public function testApplicationOwnedDualProviderUsesOnlyDefinitionAdapter(): void
    {
        KernelOpsDualProviderFixture::$instances = 0;
        KernelOpsDualProviderFixture::$defines = 0;
        KernelOpsDualProviderFixture::$registers = 0;
        $plan = new ContainerProviderPlan([
            [
                'moduleId' => null,
                'providerClass' => KernelOpsDualProviderFixture::class,
                'moduleOrder' => 0,
                'providerOrder' => 0,
                'kind' => 'application',
                'enabledTargets' => ['web'],
            ],
        ]);
        $method = new ReflectionMethod(KernelOpsHostBooter::class, 'sourceProviders');
        $providers = $method->invoke(
            null,
            $plan,
            new ContainerGraphCompletenessValidator(),
        );

        self::assertCount(1, $providers);
        self::assertInstanceOf(KernelOpsSourceDefinitionProviderAdapter::class, $providers[0]);
        self::assertSame(1, KernelOpsDualProviderFixture::$instances);
        self::assertSame(0, KernelOpsDualProviderFixture::$defines);
        self::assertSame(0, KernelOpsDualProviderFixture::$registers);

        $builder = new ContainerBuilder();
        $builder->registerProviders(
            providers: $providers,
            admitRegistrations: static function (array $registrations) use ($plan): void {
                self::assertCount(1, $registrations);
                self::assertSame([], $registrations[0]['imperativeOperations']);
                self::assertSame(
                    ['service.class'],
                    \array_column($registrations[0]['definitions']->toDescriptorStream(), 'kind'),
                );
                self::assertSame(
                    [],
                    new ContainerGraphCompletenessValidator()->validateProviderRegistrations(
                        providerPlan: $plan,
                        registrations: $registrations,
                        console: false,
                    ),
                );
            },
        );
        $container = $builder->build();

        self::assertSame(1, KernelOpsDualProviderFixture::$defines);
        self::assertSame(0, KernelOpsDualProviderFixture::$registers);
        self::assertContains('fixture.dual-service', $container->serviceIds());
        self::assertSame('dual-value', $container->get('fixture.dual-service')->parameter);
    }

    public function testProtectedApplicationContributionRejectsTheEntireSharedDefinitionBatch(): void
    {
        KernelOpsDefinitionOnlyProviderFixture::$defines = 0;
        $plan = new ContainerProviderPlan([
            [
                'moduleId' => 'core.fixture',
                'providerClass' => KernelOpsDefinitionOnlyProviderFixture::class,
                'moduleOrder' => 0,
                'providerOrder' => 0,
                'kind' => 'native',
                'enabledTargets' => ['web'],
            ],
            [
                'moduleId' => null,
                'providerClass' => KernelOpsProtectedApplicationProviderFixture::class,
                'moduleOrder' => 1,
                'providerOrder' => 0,
                'kind' => 'application',
                'enabledTargets' => ['web'],
            ],
        ]);
        $method = new ReflectionMethod(KernelOpsHostBooter::class, 'sourceProviders');
        $providers = $method->invoke(
            null,
            $plan,
            new ContainerGraphCompletenessValidator(),
        );
        $builder = new ContainerBuilder();
        $serviceIds = $builder->serviceIds();
        $tagNames = $builder->tagRegistry()->tagNames();

        try {
            $builder->registerProviders($providers);

            self::fail('Expected the protected application contribution to be rejected.');
        } catch (ContainerDefinitionInvalidException $exception) {
            self::assertSame(ContainerDefinitionInvalidException::REASON_DEFINITION_INVALID, $exception->reason());
        }

        self::assertSame(1, KernelOpsDefinitionOnlyProviderFixture::$defines);
        self::assertSame($serviceIds, $builder->serviceIds());
        self::assertSame($tagNames, $builder->tagRegistry()->tagNames());
    }
}

final class KernelOpsDefinitionOnlyProviderFixture implements ContainerDefinitionProviderInterface
{
    public static int $instances = 0;
    public static int $defines = 0;

    public function __construct()
    {
        ++self::$instances;
    }

    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        ++self::$defines;
        $definitions
            ->parameter('fixture.parameter', 'fixture-value')
            ->classService(
                KernelOpsDefinitionOnlyService::class,
                KernelOpsDefinitionOnlyService::class,
                [
                    ContainerValueReference::parameter('fixture.parameter'),
                ],
            )
            ->alias('fixture.alias', KernelOpsDefinitionOnlyService::class)
            ->tag('fixture.tag', KernelOpsDefinitionOnlyService::class);
    }
}

final class KernelOpsDualProviderFixture implements ServiceProviderInterface, ContainerDefinitionProviderInterface
{
    public static int $instances = 0;
    public static int $defines = 0;
    public static int $registers = 0;

    public function __construct()
    {
        ++self::$instances;
    }

    public function register(ContainerBuilder $builder): void
    {
        ++self::$registers;
        $builder->registerDefinitionProvider($this);
    }

    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        ++self::$defines;
        $definitions->classService('fixture.dual-service', KernelOpsDefinitionOnlyService::class, ['dual-value']);
    }
}

final class KernelOpsProtectedApplicationProviderFixture implements ContainerDefinitionProviderInterface
{
    public function define(ContainerDefinitionBuilder $definitions, ContainerDefinitionContext $context): void
    {
        $definitions
            ->classService('fixture.application-service', KernelOpsDefinitionOnlyService::class, ['application-value'])
            ->classService(BootstrapConfig::class, KernelOpsDefinitionOnlyService::class, ['invalid-value']);
    }
}

final readonly class KernelOpsDefinitionOnlyService
{
    public function __construct(
        public string $parameter,
    ) {
    }
}
