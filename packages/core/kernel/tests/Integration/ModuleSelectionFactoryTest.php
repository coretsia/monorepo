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

use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Module\Exception\InvalidModuleSelectionException;
use Coretsia\Kernel\Module\ModePreset;
use Coretsia\Kernel\Module\ModePresetSchemaValidator;
use Coretsia\Kernel\Module\ModuleGraphResolver;
use Coretsia\Kernel\Module\ModuleIdSetNormalizer;
use Coretsia\Kernel\Module\ModuleSelectionFactory;
use Coretsia\Kernel\Module\ResolvedModuleOverrides;
use Coretsia\Kernel\Module\TopologicalSorter;
use Coretsia\Kernel\Tests\Support\ModeInfrastructureTestSupport;
use PHPUnit\Framework\TestCase;

final class ModuleSelectionFactoryTest extends TestCase
{
    public function testCanonicalPresetsSelectLoggingAndPermitTargetLocalExclusion(): void
    {
        $validator = new ModePresetSchemaValidator();
        $factory = new ModuleSelectionFactory(new ModuleIdSetNormalizer());
        $manifest = ModeInfrastructureTestSupport::manifest([
            ModeInfrastructureTestSupport::descriptor('core.foundation'),
            ModeInfrastructureTestSupport::descriptor('core.kernel', ['core.foundation']),
            ModeInfrastructureTestSupport::descriptor('platform.cli', [
                'core.kernel',
                'platform.errors',
                'platform.redaction',
            ]),
            ModeInfrastructureTestSupport::descriptor('platform.errors', [
                'core.foundation',
                'platform.redaction',
            ]),
            ModeInfrastructureTestSupport::descriptor('platform.http', [
                'core.foundation',
                'core.kernel',
            ]),
            ModeInfrastructureTestSupport::descriptor('platform.http-app', [
                'core.foundation',
                'platform.errors',
                'platform.http',
                'platform.problem-details',
                'platform.routing',
            ]),
            ModeInfrastructureTestSupport::descriptor('platform.logging', [
                'core.foundation',
                'core.kernel',
                'platform.redaction',
            ]),
            ModeInfrastructureTestSupport::descriptor('platform.metrics', ['core.foundation']),
            ModeInfrastructureTestSupport::descriptor('platform.problem-details', [
                'core.foundation',
                'platform.errors',
            ]),
            ModeInfrastructureTestSupport::descriptor('platform.redaction', ['core.foundation']),
            ModeInfrastructureTestSupport::descriptor('platform.routing', [
                'core.foundation',
                'core.kernel',
                'platform.redaction',
            ]),
            ModeInfrastructureTestSupport::descriptor('platform.tracing', ['core.foundation']),
            ModeInfrastructureTestSupport::descriptor('platform.worker', ['core.kernel']),
        ]);

        foreach (['micro', 'express', 'hybrid', 'enterprise'] as $name) {
            $preset = $validator->validate(
                $name,
                require \dirname(__DIR__, 2) . '/resources/modes/' . $name . '.php',
            );
            foreach (
                [
                    AppTarget::Api,
                    AppTarget::Console,
                    AppTarget::Web,
                    AppTarget::Worker,
                ] as $target
            ) {
                $hasHttp = $target === AppTarget::Web || $target === AppTarget::Api;
                $hasWorker = $target === AppTarget::Worker
                    && \in_array($name, ['hybrid', 'enterprise'], true);

                $selection = $factory->create(
                    $preset,
                    new ResolvedModuleOverrides([], []),
                    $target,
                );

                $expectedRoots = [
                    'core.foundation',
                    'core.kernel',
                    ...($target === AppTarget::Console ? ['platform.cli'] : []),
                    ...($hasHttp ? ['platform.http', 'platform.http-app'] : []),
                    'platform.logging',
                    ...($name === 'enterprise' ? ['platform.metrics'] : []),
                    ...($hasHttp ? ['platform.problem-details', 'platform.routing'] : []),
                    ...($name === 'enterprise' ? ['platform.tracing'] : []),
                    ...($hasWorker ? ['platform.worker'] : []),
                ];

                self::assertSame(
                    $expectedRoots,
                    self::values($selection->roots()),
                    $name . ':' . $target->value,
                );
                self::assertSame([], $selection->excluded());

                $excluded = $factory->create(
                    $preset,
                    new ResolvedModuleOverrides(
                        include: [],
                        exclude: [ModuleId::fromString('platform.logging')],
                    ),
                    $target,
                );

                self::assertSame(['platform.logging'], self::values($excluded->excluded()));
                self::assertSame(
                    \array_values(\array_diff($expectedRoots, ['platform.logging'])),
                    self::values($excluded->roots()),
                );

                $plan = new ModuleGraphResolver(new TopologicalSorter())->resolve(
                    app: $target->value,
                    installed: $manifest,
                    selection: $excluded,
                );

                $enabled = self::values($plan->enabled());

                self::assertSame($target->value, $plan->app());
                self::assertNotContains('platform.logging', $enabled);
                self::assertContains('core.foundation', $enabled);
                self::assertContains('core.kernel', $enabled);
                self::assertSame(
                    $target === AppTarget::Console,
                    \in_array('platform.cli', $enabled, true),
                );
                self::assertSame(
                    $hasHttp || $target === AppTarget::Console,
                    \in_array('platform.redaction', $enabled, true),
                );

                $included = $factory->create(
                    $preset,
                    new ResolvedModuleOverrides(
                        include: [
                            ModuleId::fromString('platform.http'),
                            ModuleId::fromString('platform.worker'),
                        ],
                        exclude: [],
                    ),
                    $target,
                );

                $expectedIncludedRoots = \array_values(\array_unique([
                    ...$expectedRoots,
                    'platform.http',
                    'platform.worker',
                ]));
                \sort($expectedIncludedRoots, \SORT_STRING);

                self::assertSame(
                    $expectedIncludedRoots,
                    self::values($included->roots()),
                    $name . ':' . $target->value,
                );
            }
        }
    }

    public function testIncludesAddsAndExcludesNonRequiredPresetModule(): void
    {
        $preset = new ModePreset(
            1,
            'custom-mode',
            null,
            required: [ModuleId::fromString('core.foundation')],
            modules: [ModuleId::fromString('core.kernel')],
            targetModules: [
                'api' => [ModuleId::fromString('platform.metrics')],
                'console' => [ModuleId::fromString('platform.worker')],
                'web' => [ModuleId::fromString('platform.routing')],
                'worker' => [ModuleId::fromString('platform.http')],
            ],
        );

        $factory = new ModuleSelectionFactory(new ModuleIdSetNormalizer());

        $selection = $factory->create(
            $preset,
            new ResolvedModuleOverrides(
                include: [ModuleId::fromString('platform.worker')],
                exclude: [ModuleId::fromString('platform.http')],
            ),
            AppTarget::Worker,
        );

        self::assertSame(
            ['core.foundation', 'core.kernel', 'platform.worker'],
            self::values($selection->roots()),
        );
        self::assertSame(
            ['platform.http'],
            self::values($selection->excluded()),
        );

        foreach (
            [
                [AppTarget::Api, ['core.foundation', 'core.kernel', 'platform.metrics']],
                [AppTarget::Console, ['core.foundation', 'core.kernel', 'platform.cli', 'platform.worker']],
                [AppTarget::Web, ['core.foundation', 'core.kernel', 'platform.routing']],
                [AppTarget::Worker, ['core.foundation', 'core.kernel', 'platform.http']],
            ] as [$target, $expectedRoots]
        ) {
            $targetSelection = $factory->create(
                $preset,
                new ResolvedModuleOverrides([], []),
                $target,
            );

            self::assertSame($expectedRoots, self::values($targetSelection->roots()), $target->value);
            self::assertSame([], $targetSelection->excluded());
        }
    }

    public function testPresetIncludeUnionDoesNotTreatSameModuleAsSourceDuplicate(): void
    {
        $preset = new ModePreset(
            1,
            'micro',
            null,
            required: [ModuleId::fromString('core.kernel')],
            modules: [ModuleId::fromString('platform.logging')],
            targetModules: [
                'api' => [],
                'console' => [],
                'web' => [ModuleId::fromString('platform.http')],
                'worker' => [],
            ],
        );

        $selection = new ModuleSelectionFactory(new ModuleIdSetNormalizer())->create(
            $preset,
            new ResolvedModuleOverrides(
                include: [
                    ModuleId::fromString('core.kernel'),
                    ModuleId::fromString('platform.http'),
                    ModuleId::fromString('platform.logging'),
                ],
                exclude: [],
            ),
            AppTarget::Web,
        );

        self::assertSame(
            ['core.kernel', 'platform.http', 'platform.logging'],
            self::values($selection->roots()),
        );
        self::assertSame([], $selection->excluded());
    }

    public function testRequiredPresetModuleCannotBeExcluded(): void
    {
        $preset = new ModePreset(
            1,
            'micro',
            null,
            required: [ModuleId::fromString('core.kernel')],
            modules: [],
            targetModules: [
                'api' => [],
                'console' => [],
                'web' => [],
                'worker' => [],
            ],
        );
        try {
            new ModuleSelectionFactory(new ModuleIdSetNormalizer())->create(
                $preset,
                new ResolvedModuleOverrides(include: [], exclude: [ModuleId::fromString('core.kernel')]),
                AppTarget::Web,
            );
            self::fail('Expected required/excluded conflict.');
        } catch (InvalidModuleSelectionException $exception) {
            self::assertSame(InvalidModuleSelectionException::REASON_REQUIRED_EXCLUDED, $exception->reason());
            self::assertSame(['moduleId' => 'core.kernel'], $exception->context());
        }
    }

    public function testConsoleRoleRequiredCliModuleCannotBeExcluded(): void
    {
        $preset = new ModePresetSchemaValidator()->validate(
            'micro',
            require \dirname(__DIR__, 2) . '/resources/modes/micro.php',
        );

        try {
            new ModuleSelectionFactory(new ModuleIdSetNormalizer())->create(
                $preset,
                new ResolvedModuleOverrides(
                    include: [],
                    exclude: [ModuleId::fromString('platform.cli')],
                ),
                AppTarget::Console,
            );

            self::fail('Expected Console role-required module exclusion to be rejected.');
        } catch (InvalidModuleSelectionException $exception) {
            self::assertSame(InvalidModuleSelectionException::REASON_REQUIRED_EXCLUDED, $exception->reason());
            self::assertSame(['moduleId' => 'platform.cli'], $exception->context());
        }
    }

    public function testCliModuleCannotBeExplicitlySelectedOutsideConsole(): void
    {
        $preset = new ModePresetSchemaValidator()->validate(
            'micro',
            require \dirname(__DIR__, 2) . '/resources/modes/micro.php',
        );
        $factory = new ModuleSelectionFactory(new ModuleIdSetNormalizer());

        foreach ([AppTarget::Api, AppTarget::Web, AppTarget::Worker] as $target) {
            try {
                $factory->create(
                    $preset,
                    new ResolvedModuleOverrides(
                        include: [ModuleId::fromString('platform.cli')],
                        exclude: [],
                    ),
                    $target,
                );

                self::fail('Expected CLI module selection outside Console to be rejected.');
            } catch (InvalidModuleSelectionException $exception) {
                self::assertSame(InvalidModuleSelectionException::REASON_ROOTS_INVALID, $exception->reason());
                self::assertSame(['moduleId' => 'platform.cli'], $exception->context());
            }
        }
    }

    public function testFactoryOwnsNoManifestOrGraphDependency(): void
    {
        $source = \file_get_contents(new \ReflectionClass(ModuleSelectionFactory::class)->getFileName());
        self::assertIsString($source);
        foreach (
            [
                'ModuleManifest',
                'ModuleGraphResolver',
                'ManifestReaderInterface',
                'ComposerInstalled',
            ] as $forbidden
        ) {
            self::assertStringNotContainsString($forbidden, $source);
        }
    }

    /**
     * @param list<ModuleId> $moduleIds
     *
     * @return list<string>
     */
    private static function values(array $moduleIds): array
    {
        return \array_map(static fn (ModuleId $id): string => $id->value(), $moduleIds);
    }
}
