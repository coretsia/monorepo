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
use Coretsia\Contracts\Module\ModuleDescriptor;
use Coretsia\Contracts\Module\ModuleId;
use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Kernel\Module\Exception\ModuleConflictException;
use Coretsia\Kernel\Module\Exception\ModuleRequiredMissingException;
use Coretsia\Kernel\Module\ModuleGraphResolver;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModuleSelection;
use Coretsia\Kernel\Module\TopologicalSorter;
use Coretsia\Kernel\Ops\KernelOpsExecutionServices;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Platform\Cli\Tests\Integration\Support\CliIntegrationTestCase;

final class CliUsesMandatoryConsoleModuleSelectionTest extends CliIntegrationTestCase
{
    public function testMandatoryConsoleSelectionDoesNotRequireExplicitConfiguredMembership(): void
    {
        foreach ([null, ['web']] as $configuredTargets) {
            $root = self::consumer();

            try {
                if ($configuredTargets !== null) {
                    self::write(
                        $root . '/config/app.php',
                        '<?php return ' . \var_export([
                            'activeTargets' => $configuredTargets,
                        ], true) . ';',
                    );
                }

                $host = new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));
                $plan = $host->get(ModulePlan::class);

                self::assertInstanceOf(ModulePlan::class, $plan);
                self::assertSame('console', $plan->app());
                self::assertTrue($plan->hasEnabledModule('platform.cli'));
                self::assertTrue($plan->hasEnabledModule('platform.errors'));
                self::assertTrue($plan->hasEnabledModule('platform.redaction'));

                $services = $host->get(KernelOpsExecutionServices::class);
                self::assertInstanceOf(KernelOpsExecutionServices::class, $services);

                $snapshot = $services->bootstrapSourceResolver()->resolveApplicationRoot(
                    $root,
                    $services->kernelConfig(),
                );

                self::assertSame($configuredTargets, $snapshot->activeTargets());
                self::assertSame(['console', 'web'], $snapshot->effectiveProjectTargets());

                $availability = $host->get(CommandAvailabilityContextInterface::class);
                self::assertSame(['console', 'web'], $availability->projectTargets());

                foreach (
                    [$root . '/vendor/bin/coretsia', $root . '/coretsia'] as $executable
                ) {
                    $result = self::execute($executable, ['list', '--format=json']);

                    self::assertSame(0, $result['exit'], $result['stderr']);

                    $groups = self::jsonRecord($result['stdout'])['data']['records'][0]['payload']['groups'];

                    self::assertContains('list', \array_column($groups['core'], 'name'));
                }

                if ($configuredTargets === null) {
                    self::assertFileDoesNotExist($root . '/config/app.php');
                } else {
                    self::assertSame(
                        ['activeTargets' => ['web']],
                        require $root . '/config/app.php',
                    );
                }

                self::assertNoArtifacts($root);
            } finally {
                self::removeTree($root);
            }
        }
    }

    public function testExplicitExclusionOfMandatoryConsoleCliFailsClosed(): void
    {
        $root = self::consumer();

        try {
            self::excludeCli($root);

            try {
                new KernelOpsHostBooter()->boot(new KernelOpsHostInput($root));

                self::fail('The role-required Console CLI module must not be excluded.');
            } catch (KernelOpsFailedException $exception) {
                self::assertSame(
                    KernelOpsFailedException::REASON_HOST_BOOT_FAILED,
                    $exception->reason(),
                );
            }

            self::assertSafeFailure(
                self::execute($root . '/vendor/bin/coretsia', ['list']),
                'CORETSIA_CLI_HOST_BOOT_FAILED: host-boot-failed',
            );

            self::assertNoArtifacts($root);
        } finally {
            self::removeTree($root);
        }
    }

    public function testGraphResolverDoesNotInferCliSelectionFromInstalledMetadata(): void
    {
        $manifest = self::manifest(true);
        $resolver = new ModuleGraphResolver(new TopologicalSorter());
        $selected = $resolver->resolve(
            'console',
            $manifest,
            new ModuleSelection(
                [ModuleId::fromString('core.foundation'), ModuleId::fromString('core.kernel')],
                [],
            ),
        );
        self::assertFalse($selected->hasEnabledModule('platform.cli'));
        self::assertFalse($selected->hasEnabledModule('platform.errors'));
        self::assertFalse($selected->hasEnabledModule('platform.redaction'));
    }

    public function testSelectingCliClosesOverInstalledRedactionAndMissingRedactionFails(): void
    {
        $resolver = new ModuleGraphResolver(new TopologicalSorter());
        $roots = [
            ModuleId::fromString('core.foundation'),
            ModuleId::fromString('core.kernel'),
            ModuleId::fromString('platform.cli'),
        ];
        $plan = $resolver->resolve('console', self::manifest(true), new ModuleSelection($roots, []));
        self::assertTrue($plan->hasEnabledModule('platform.cli'));
        self::assertTrue($plan->hasEnabledModule('platform.errors'));
        self::assertTrue($plan->hasEnabledModule('platform.redaction'));
        self::assertLessThan(
            \array_search(
                'platform.cli',
                \array_map(static fn ($id): string => $id->value(), $plan->topologicalOrder()),
                true,
            ),
            \array_search(
                'platform.redaction',
                \array_map(static fn ($id): string => $id->value(), $plan->topologicalOrder()),
                true,
            ),
        );
        $order = \array_map(static fn ($id): string => $id->value(), $plan->topologicalOrder());
        self::assertLessThan(
            \array_search('platform.cli', $order, true),
            \array_search('platform.errors', $order, true),
        );
        self::assertLessThan(
            \array_search('platform.errors', $order, true),
            \array_search('platform.redaction', $order, true),
        );

        $this->expectException(ModuleRequiredMissingException::class);
        $resolver->resolve('console', self::manifest(false), new ModuleSelection($roots, []));
    }

    public function testSelectingCliFailsWhenErrorsPackageIsMissing(): void
    {
        $resolver = new ModuleGraphResolver(new TopologicalSorter());
        $roots = [
            ModuleId::fromString('core.foundation'),
            ModuleId::fromString('core.kernel'),
            ModuleId::fromString('platform.cli'),
        ];

        $this->expectException(ModuleRequiredMissingException::class);
        $resolver->resolve('console', self::manifest(true, false), new ModuleSelection($roots, []));
    }

    public function testSelectingCliFailsWhenErrorsModuleIsExplicitlyExcluded(): void
    {
        $resolver = new ModuleGraphResolver(new TopologicalSorter());
        $roots = [
            ModuleId::fromString('core.foundation'),
            ModuleId::fromString('core.kernel'),
            ModuleId::fromString('platform.cli'),
        ];

        $this->expectException(ModuleConflictException::class);
        $resolver->resolve(
            'console',
            self::manifest(true),
            new ModuleSelection($roots, [ModuleId::fromString('platform.errors')]),
        );
    }

    private static function manifest(bool $withRedaction, bool $withErrors = true): ModuleManifest
    {
        $composer = \json_decode(
            (string) \file_get_contents(self::packageRoot() . '/composer.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($composer);

        $requires = $composer['extra']['coretsia']['requires'] ?? null;
        self::assertSame(['core.kernel', 'platform.errors', 'platform.redaction'], $requires);

        $descriptors = [
            self::module('core.foundation'),
            self::module('core.kernel', ['core.foundation']),
            self::module('platform.cli', $requires),
        ];
        if ($withErrors) {
            $descriptors[] = self::module('platform.errors', ['core.foundation', 'platform.redaction']);
        }
        if ($withRedaction) {
            $descriptors[] = self::module('platform.redaction');
        }
        return new ModuleManifest($descriptors);
    }

    /** @param list<string> $requires */
    private static function module(string $id, array $requires = []): ModuleDescriptor
    {
        return new ModuleDescriptor(
            id: ModuleId::fromString($id),
            composerName: 'coretsia/' . \str_replace('.', '-', $id),
            packageKind: 'runtime',
            metadata: ['requires' => $requires, 'conflicts' => []],
        );
    }
}
