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
use Coretsia\Contracts\Kernel\Ops\Exception\KernelOpsFailedException;
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Cli\Application\CliApplication;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Command\ListCommand;
use Coretsia\Platform\Cli\Provider\CliServiceProvider;
use Coretsia\Platform\Cli\Tests\Integration\Support\CliIntegrationTestCase;
use Coretsia\Platform\Errors\ErrorHandler;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Coretsia\Platform\Routing\Provider\RoutingConsoleServiceProvider;

final class NormalCommandsBootKernelOperationsHostTest extends CliIntegrationTestCase
{
    public function testCanonicalHostReturnsConsolePlanAndResolvesCliOnlyAfterModuleSelection(): void
    {
        $root = self::consumer();
        try {
            self::write(
                $root . '/config/app.php',
                "<?php return ['activeTargets' => ['web']];\n",
            );

            self::write(
                $root . '/apps/web/config/roots.php',
                '<?php throw new \RuntimeException("PRIVATE_WEB_BOOT_SENTINEL");',
            );
            $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
            $plan = $host->get(ModulePlan::class);
            self::assertInstanceOf(ModulePlan::class, $plan);
            self::assertSame('console', $plan->app());
            self::assertTrue($plan->hasEnabledModule('platform.cli'));
            self::assertTrue($plan->hasEnabledModule('platform.errors'));
            self::assertTrue($plan->hasEnabledModule('platform.redaction'));
            self::assertSame(
                [
                    'core.foundation',
                    'core.kernel',
                    'platform.cli',
                    'platform.errors',
                    'platform.logging',
                    'platform.redaction',
                ],
                \array_map(static fn ($id): string => $id->value(), $plan->enabled()),
            );

            self::assertSame([], $plan->excluded());

            $availability = $host->get(CommandAvailabilityContextInterface::class);

            self::assertInstanceOf(CommandAvailabilityContextInterface::class, $availability);
            self::assertSame(['console', 'web'], $availability->projectTargets());

            self::assertSame([
                'kind' => 'native',
                'moduleId' => 'platform.cli',
                'providerClass' => CliServiceProvider::class,
                'enabledTargets' => ['console'],
            ], $availability->originForService(ListCommand::class));

            self::assertSame([
                'kind' => 'contribution',
                'moduleId' => 'platform.routing',
                'providerClass' => RoutingConsoleServiceProvider::class,
                'enabledTargets' => ['web'],
            ], $availability->originForService(RoutesCompileCommand::class));

            $catalog = $host->get(CommandCatalog::class);
            $routes = $catalog->require('routes:compile');

            self::assertSame('platform.routing', $routes->owner());
            self::assertSame('target', $routes->scope()->kind());
            self::assertSame('app', $routes->scope()->selector());
            self::assertSame(['web'], $routes->effectiveTargets());
            self::assertInstanceOf(KernelOpsInterface::class, $host->get(KernelOpsInterface::class));
            $handler = $host->get(ErrorHandlerInterface::class);
            self::assertInstanceOf(ErrorHandler::class, $handler);
            self::assertSame($handler, $host->get(ErrorHandler::class));
            self::assertInstanceOf(CliApplication::class, $host->get(CliApplication::class));
            $result = self::execute(
                $root . '/vendor/bin/coretsia',
                ['list', '--format=json'],
            );

            self::assertSame(0, $result['exit'], $result['stderr']);

            $groups = self::jsonRecord($result['stdout'])['data']['records'][0]['payload']['groups'];

            self::assertContains('routes:compile', \array_column($groups['routes'], 'name'));
            self::assertStringNotContainsString('PRIVATE_WEB_BOOT_SENTINEL', $result['stderr']);

            self::assertNoArtifacts($root);
            self::assertDirectoryDoesNotExist($root . '/var/cache/web');
            self::assertDirectoryDoesNotExist($root . '/var/cache/api');
            self::assertDirectoryDoesNotExist($root . '/var/cache/worker');
        } finally {
            self::removeTree($root);
        }
    }

    public function testExcludedModuleCannotBeResurrectedByConcreteClassAutowiring(): void
    {
        $root = self::consumer();
        try {
            self::excludeCli($root);

            try {
                new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));

                self::fail('The mandatory Console CLI module exclusion must prevent source-host boot.');
            } catch (KernelOpsFailedException $exception) {
                self::assertSame(
                    KernelOpsFailedException::REASON_HOST_BOOT_FAILED,
                    $exception->reason(),
                );
            }
            $result = self::execute($root . '/vendor/bin/coretsia', ['list']);
            self::assertSafeFailure($result, 'CORETSIA_CLI_HOST_BOOT_FAILED: host-boot-failed');
            $source = (string) \file_get_contents(self::packageRoot() . '/src/Bootstrap/CliHostBootstrap.php');
            $check = \strpos($source, '!$plan->hasEnabledModule(\'platform.cli\')');
            $application = \strpos($source, '$container->get(CliApplication::class)');
            self::assertIsInt($check);
            self::assertIsInt($application);
            self::assertLessThan($application, $check);

            self::assertSame(1, \substr_count($source, 'new KernelOpsHostBooter()'));
            self::assertSame(1, \substr_count($source, '->boot('));
            self::assertNoArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }
}
