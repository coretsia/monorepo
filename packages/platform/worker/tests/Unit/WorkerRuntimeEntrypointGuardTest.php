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

namespace Coretsia\Platform\Worker\Tests\Unit;

use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Kernel\Config\ArrayConfigRepository;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanEntry;
use Coretsia\Kernel\Runtime\Driver\RuntimeDriverResolver;
use Coretsia\Kernel\Runtime\Exception\RuntimeDriverConflictException;
use Coretsia\Platform\Worker\Exception\WorkerStartFailedException;
use Coretsia\Platform\Worker\Module\WorkerModule;
use Coretsia\Platform\Worker\Runtime\WorkerRuntimeEntrypointGuard;
use Coretsia\Platform\Worker\Tests\Support\PackageTestCase;
use Coretsia\Platform\Worker\Tests\Support\WorkerSpecFactory;
use PHPUnit\Framework\Attributes\DataProvider;

final class WorkerRuntimeEntrypointGuardTest extends PackageTestCase
{
    public function testMissingWorkerModuleFailsBeforeKernelRuntimeDriverResolution(): void
    {
        $guard = new WorkerRuntimeEntrypointGuard(
            new RuntimeDriverResolver(),
        );

        $spec = WorkerSpecFactory::create([
            'task_type' => 'queue',
        ]);

        try {
            $guard->assertEntrypointAllowed(
                config: new ArrayConfigRepository([
                    'kernel' => [
                        'runtime' => [],
                    ],
                ], []),
                modulePlan: self::modulePlan(false),
                spec: $spec,
            );
        } catch (WorkerStartFailedException $exception) {
            self::assertSame(
                WorkerStartFailedException::ERROR_CODE,
                $exception->errorCode(),
            );
            self::assertSame(
                WorkerStartFailedException::REASON_MODULE_NOT_ENABLED,
                $exception->reason(),
            );

            return;
        }

        self::fail('Missing Worker module must fail before Kernel runtime-driver resolution.');
    }

    public function testWorkerTargetWithEnabledModulePassesTargetOnlyGuard(): void
    {
        new WorkerRuntimeEntrypointGuard(
            new RuntimeDriverResolver(),
        )->assertWorkerTargetAllowed(self::modulePlan(true));

        self::assertTrue(true);
    }

    #[DataProvider('deniedPlans')]
    public function testTargetOnlyGuardRejectsIneligiblePlans(
        string $app,
        bool $withWorker,
        string $reason,
    ): void {
        $guard = new WorkerRuntimeEntrypointGuard(new RuntimeDriverResolver());

        try {
            $guard->assertWorkerTargetAllowed(self::modulePlan($withWorker, $app));

            self::fail('Expected Worker target admission to fail.');
        } catch (WorkerStartFailedException $exception) {
            self::assertSame('CORETSIA_WORKER_START_FAILED', $exception->errorCode());
            self::assertSame($reason, $exception->reason());
        }
    }

    #[DataProvider('deniedPlans')]
    public function testFullGuardRejectsIneligiblePlansBeforeDriverResolution(
        string $app,
        bool $withWorker,
        string $reason,
    ): void {
        $guard = new WorkerRuntimeEntrypointGuard(new RuntimeDriverResolver());

        try {
            $guard->assertEntrypointAllowed(
                config: self::kernelConfig('invalid-http-driver'),
                modulePlan: self::modulePlan($withWorker, $app),
                spec: WorkerSpecFactory::create(['task_type' => 'http']),
            );

            self::fail('Expected Worker target admission to fail before driver resolution.');
        } catch (WorkerStartFailedException $exception) {
            self::assertSame('CORETSIA_WORKER_START_FAILED', $exception->errorCode());
            self::assertSame($reason, $exception->reason());
        }
    }

    /** @return iterable<string, array{string, bool, string}> */
    public static function deniedPlans(): iterable
    {
        foreach (['console', 'web', 'api'] as $app) {
            yield $app . '-enabled' => [$app, true, 'worker-target-invalid'];
            yield $app . '-disabled' => [$app, false, 'worker-target-invalid'];
        }

        yield 'worker-disabled' => ['worker', false, 'worker-module-not-enabled'];
    }

    public function testFullGuardDelegatesToTargetOnlyGuard(): void
    {
        $source = self::source('src/Runtime/WorkerRuntimeEntrypointGuard.php');

        self::assertMatchesRegularExpression(
            '/public function assertEntrypointAllowed\([^{}]*\): void\s*\{\s*'
            . '\$this->assertWorkerTargetAllowed\(\$modulePlan\);/',
            $source,
        );
    }

    public function testQueueWorkerContributionPassesWithClassicKernelHttp(): void
    {
        new WorkerRuntimeEntrypointGuard(
            new RuntimeDriverResolver(),
        )->assertEntrypointAllowed(
            config: self::kernelConfig('http.classic'),
            modulePlan: self::modulePlan(true),
            spec: WorkerSpecFactory::create([
                'task_type' => 'queue',
            ]),
        );

        self::assertTrue(true);
    }

    public function testHttpWorkerContributionDoesNotRequirePlatformHttpModule(): void
    {
        $plan = self::modulePlan(true);

        self::assertTrue($plan->hasEnabledModule(WorkerModule::MODULE_ID));
        self::assertFalse($plan->hasEnabledModule('platform.http'));

        new WorkerRuntimeEntrypointGuard(
            new RuntimeDriverResolver(),
        )->assertEntrypointAllowed(
            config: self::kernelConfig('http.classic'),
            modulePlan: $plan,
            spec: WorkerSpecFactory::create([
                'task_type' => 'http',
            ]),
        );

        self::assertTrue(true);
    }

    public function testHttpWorkerPreservesKernelRuntimeDriverConflictTaxonomy(): void
    {
        try {
            new WorkerRuntimeEntrypointGuard(
                new RuntimeDriverResolver(),
            )->assertEntrypointAllowed(
                config: self::kernelConfig('http.roadrunner'),
                modulePlan: self::modulePlan(true),
                spec: WorkerSpecFactory::create([
                    'task_type' => 'http',
                ]),
            );
        } catch (RuntimeDriverConflictException $exception) {
            self::assertSame(
                RuntimeDriverConflictException::ERROR_CODE,
                $exception->errorCode(),
            );
            self::assertSame(
                RuntimeDriverConflictException::REASON_WORKER_HTTP_CONFLICTS_WITH_HTTP_DRIVER,
                $exception->reason(),
            );
            self::assertSame(
                [
                    'http.roadrunner',
                    'http.worker',
                ],
                $exception->activeDriverIds(),
            );

            return;
        }

        self::fail('Worker guard must preserve the Kernel runtime-driver conflict.');
    }

    private static function kernelConfig(string $httpDriver): ArrayConfigRepository
    {
        return new ArrayConfigRepository([
            'kernel' => [
                'runtime' => [
                    'http_driver' => $httpDriver,
                ],
            ],
        ], []);
    }

    private static function modulePlan(bool $withWorker, string $app = 'worker'): ModulePlan
    {
        $ids = $withWorker
            ? [ModuleId::fromString(WorkerModule::MODULE_ID)]
            : [ModuleId::fromString('core.kernel')];

        return new ModulePlan(
            app: $app,
            enabled: $ids,
            excluded: [],
            topologicalOrder: $ids,
            modules: \array_map(
                static fn (ModuleId $id): ModulePlanEntry => new ModulePlanEntry(
                    moduleId: $id,
                    composerName: $id->value() === WorkerModule::MODULE_ID
                        ? 'coretsia/platform-worker'
                        : 'coretsia/core-kernel',
                ),
                $ids,
            ),
        );
    }
}
