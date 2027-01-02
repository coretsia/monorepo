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

namespace Coretsia\Platform\Cli\Tests\Integration;

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Routing\RouteDefinition;
use Coretsia\Contracts\Routing\RouteProviderInterface;
use Coretsia\Contracts\Security\SensitiveDataRedactorInterface;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalOwnerCommand;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalOwnerService;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalOwnerServiceProvider;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalPackageCliFixture;
use Coretsia\Platform\Cli\Tests\Integration\Support\TaggedCommandApplicationFixture;
use Coretsia\Platform\Cli\Tests\Integration\Support\WorkerComposedTestCase;
use Coretsia\Platform\Routing\Console\RoutesValidateCommand;
use Coretsia\Platform\Routing\Provider\RoutingConsoleServiceProvider;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Internal\WorkerCommandTargetResolverInterface;
use Coretsia\Platform\Worker\Provider\WorkerServiceFactory;

final class ExternalPackageCommandWithOwnerServiceDispatchTest extends WorkerComposedTestCase
{
    public function testProviderTaggedCommandResolvesOwnerServiceOnlyOnGenericDispatch(): void
    {
        $fixture = new ExternalPackageCliFixture();
        $descriptor = $fixture->catalog->require(ExternalOwnerCommand::NAME);
        self::assertSame(ExternalOwnerCommand::class, $descriptor->serviceId());
        self::assertSame('console', $descriptor->scope()->kind());
        self::assertSame(['console'], $descriptor->effectiveTargets());
        self::assertSame('platform.test-cli-external', $descriptor->owner());

        $availability = $fixture->container->get(CommandAvailabilityContextInterface::class);

        self::assertSame([
            'kind' => 'contribution',
            'moduleId' => 'platform.test-cli-external',
            'providerClass' => ExternalOwnerServiceProvider::class,
            'enabledTargets' => ['console'],
        ], $availability->originForService(ExternalOwnerCommand::class));
        self::assertSame(0, ExternalOwnerCommand::$constructed);
        self::assertSame(0, ExternalOwnerCommand::$executed);
        $result = $fixture->cli->run([
            ExternalOwnerCommand::NAME,
            '--mode=domain-value',
            '--format=json',
        ]);
        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('', $result['stderr']);
        self::assertSame(1, ExternalOwnerCommand::$constructed);
        self::assertSame(1, ExternalOwnerCommand::$executed);
        self::assertSame(1, $fixture->cli->runtime->calls);
        self::assertSame(
            ['mode' => 'domain-value', 'owner_service' => 'called'],
            TaggedCommandApplicationFixture::document($result)['data']['records'][0]['payload'],
        );
        self::assertSame(1, $fixture->container->get(ExternalOwnerService::class)->calls);
        self::assertNoOwnerImportsInProduction();
    }

    public function testEnabledWorkerModuleContributesAndResolvesOwnerServices(): void
    {
        $root = self::workerConsumer();
        try {
            [$plan, $catalog, $registry, $host] = self::composedWorkerHost($root);
            self::assertFalse($plan->hasEnabledModule('platform.worker'));
            self::assertWorkerTags($catalog, $registry);

            $descriptor = $catalog->require(WorkerStartCommand::NAME);

            self::assertSame('target', $descriptor->scope()->kind());
            self::assertSame(['worker'], $descriptor->effectiveTargets());
            self::assertSame('platform.worker', $descriptor->owner());

            $command = $host->get(WorkerStartCommand::class);
            $resolver = $host->get(WorkerCommandTargetResolverInterface::class);

            self::assertInstanceOf(WorkerStartCommand::class, $command);
            self::assertInstanceOf(WorkerCommandTargetResolverInterface::class, $resolver);
            self::assertSame(
                $resolver,
                new \ReflectionProperty(WorkerStartCommand::class, 'targetResolver')->getValue($command),
            );

            $workerHost = $resolver->resolve();
            $workerPlan = $workerHost->get(ModulePlan::class);
            $workerPaths = $workerHost->get(RuntimePathContext::class);
            $workerConfig = $workerHost->get(ConfigRepositoryInterface::class);
            $workerFactory = $workerHost->get(WorkerServiceFactory::class);

            self::assertNotSame($host, $workerHost);
            self::assertSame('worker', $workerPlan->app());
            self::assertTrue($workerPlan->hasEnabledModule('platform.worker'));
            self::assertFalse($workerPlan->hasEnabledModule('platform.cli'));
            self::assertFalse($plan->hasEnabledModule('platform.worker'));

            self::assertSame(
                \str_replace('\\', '/', $root) . '/' . self::ARTIFACTS_CACHE_DIR . '/worker',
                $workerPaths->artifactRoot(),
            );

            self::assertInstanceOf(WorkerServiceFactory::class, $workerFactory);
            self::assertSame(2, $workerConfig->get('worker.workers'));

            $spec = $workerFactory->workerPoolSpec(
                config: $workerConfig,
                pcntlDriverAvailable: false,
                unixDomainSocketsSupported: false,
                procDriverAvailable: true,
            );

            self::assertSame(2, $spec->workers());

            self::assertNoWorkerImportsInCli();
            self::assertNoArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    public function testTargetScopedRoutingCommandDispatchesAgainstSelectedOwnerSourceHost(): void
    {
        ExternalDispatchWebDefinitions::$defined = 0;
        ExternalDispatchWebRouteProvider::$constructed = 0;
        ExternalDispatchWebRouteProvider::$calls = 0;

        $root = self::consumer();

        try {
            self::write(
                $root . '/config/app.php',
                "<?php return ['activeTargets' => ['web'], 'preset' => 'micro'];\n",
            );
            self::write(
                $root . '/apps/providers.php',
                '<?php return ' . \var_export([
                    'web' => [ExternalDispatchWebDefinitions::class],
                ], true) . ';' . "\n",
            );

            $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
            $plan = $host->get(ModulePlan::class);
            $catalog = $host->get(CommandCatalog::class);
            $registry = $host->get(TagRegistry::class);
            $availability = $host->get(CommandAvailabilityContextInterface::class);

            self::assertSame('console', $plan->app());
            self::assertTrue($plan->hasEnabledModule('platform.cli'));
            self::assertFalse($plan->hasEnabledModule('platform.routing'));
            self::assertFalse($plan->hasEnabledModule('platform.http'));
            self::assertFalse($plan->hasEnabledModule('platform.http-app'));
            self::assertSame([], $registry->all(ReservedTags::ROUTING_ROUTE_PROVIDER));

            $descriptor = $catalog->require(RoutesValidateCommand::NAME);

            self::assertSame(RoutesValidateCommand::class, $descriptor->serviceId());
            self::assertSame('target', $descriptor->scope()->kind());
            self::assertSame('app', $descriptor->scope()->selector());
            self::assertSame(['web'], $descriptor->effectiveTargets());
            self::assertSame('platform.routing', $descriptor->owner());
            self::assertSame([
                'kind' => 'contribution',
                'moduleId' => 'platform.routing',
                'providerClass' => RoutingConsoleServiceProvider::class,
                'enabledTargets' => ['web'],
            ], $availability->originForService(RoutesValidateCommand::class));

            self::assertSame(0, ExternalDispatchWebDefinitions::$defined);
            self::assertSame(0, ExternalDispatchWebRouteProvider::$constructed);
            self::assertSame(0, ExternalDispatchWebRouteProvider::$calls);

            $fixture = new TaggedCommandApplicationFixture(
                $catalog,
                $host,
                $host->get(SensitiveDataRedactorInterface::class),
                $availability,
            );

            $result = $fixture->run([
                RoutesValidateCommand::NAME,
                '--app=web',
                '--format=json',
            ]);

            self::assertSame(0, $result['exit'], $result['stderr']);
            self::assertSame([
                'app' => 'web',
                'route_count' => 1,
                'valid' => true,
            ], TaggedCommandApplicationFixture::document($result)['data']['records'][0]['payload']);

            self::assertSame(1, ExternalDispatchWebDefinitions::$defined);
            self::assertSame(1, ExternalDispatchWebRouteProvider::$constructed);
            self::assertSame(1, ExternalDispatchWebRouteProvider::$calls);
            self::assertSame(1, $fixture->runtime->calls);

            self::assertFalse($plan->hasEnabledModule('platform.routing'));
            self::assertSame([], $registry->all(ReservedTags::ROUTING_ROUTE_PROVIDER));
            self::assertNoArtifacts($root);
            self::assertDirectoryDoesNotExist($root . '/var/cache/web');
        } finally {
            ExternalDispatchWebDefinitions::$defined = 0;
            ExternalDispatchWebRouteProvider::$constructed = 0;
            ExternalDispatchWebRouteProvider::$calls = 0;

            self::removeTree($root);
        }
    }

    private static function assertNoOwnerImportsInProduction(): void
    {
        $source = self::packageRoot() . '/src';
        foreach (
            new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            ) as $file
        ) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            self::assertStringNotContainsString(
                'Tests\\Integration\\Support\\ExternalOwner',
                (string) \file_get_contents($file->getPathname()),
            );
        }
    }
}

final class ExternalDispatchWebDefinitions implements ContainerDefinitionProviderInterface
{
    public static int $defined = 0;

    public function define(
        ContainerDefinitionBuilder $definitions,
        ContainerDefinitionContext $context,
    ): void {
        ++self::$defined;

        $definitions
            ->classService(
                ExternalDispatchWebRouteProvider::class,
                ExternalDispatchWebRouteProvider::class,
            )
            ->tag(
                ReservedTags::ROUTING_ROUTE_PROVIDER,
                ExternalDispatchWebRouteProvider::class,
            );
    }
}

final class ExternalDispatchWebRouteProvider implements RouteProviderInterface
{
    public static int $constructed = 0;
    public static int $calls = 0;

    public function __construct()
    {
        ++self::$constructed;
    }

    public function id(): string
    {
        return 'fixture.external-dispatch';
    }

    public function routes(): array
    {
        ++self::$calls;

        return [
            new RouteDefinition(
                name: 'fixture.external-dispatch',
                methods: ['GET'],
                pathTemplate: '/external-dispatch',
                handler: 'FixtureHandler::show',
            ),
        ];
    }
}
