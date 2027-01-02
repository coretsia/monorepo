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

namespace Coretsia\Kernel\Tests\Contract;

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TaggedService;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Artifacts\ArtifactEnvelopeFactory;
use Coretsia\Kernel\Artifacts\Builders\ModuleManifestBuilder;
use Coretsia\Kernel\Artifacts\Php\StablePhpArrayDumper;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Tests\Support\ModeInfrastructureTestSupport;
use PHPUnit\Framework\TestCase;

final class ConsoleContributionDoesNotChangeModulePlanContractTest extends TestCase
{
    public function testAdmittedRoutingCommandsDoNotChangeConsoleModulePlanOrArtifactPayload(): void
    {
        $root = ModeInfrastructureTestSupport::root();

        try {
            ModeInfrastructureTestSupport::write(
                $root . '/config/logging.php',
                "<?php return ['driver' => 'null'];",
            );
            self::writeActiveTargets($root, ['console']);

            $booter = new KernelOpsHostBooter();
            $input = new KernelOpsHostInput($root);
            $before = $booter->boot($input);

            $beforePlan = $before->get(ModulePlan::class);
            $beforeConfig = $before->get(ConfigRepositoryInterface::class);
            $beforeAvailability = $before->get(CommandAvailabilityContextInterface::class);
            $beforeTags = $before->get(TagRegistry::class);

            self::assertInstanceOf(ModulePlan::class, $beforePlan);
            self::assertInstanceOf(ConfigRepositoryInterface::class, $beforeConfig);
            self::assertInstanceOf(CommandAvailabilityContextInterface::class, $beforeAvailability);
            self::assertInstanceOf(TagRegistry::class, $beforeTags);
            self::assertSame(['console'], $beforeAvailability->projectTargets());

            $beforePayload = $beforePlan->toArray();
            $beforeTagIds = self::commandServiceIds($beforeTags);
            $beforeConfigRoots = \array_keys($beforeConfig->all());

            $builder = new ModuleManifestBuilder(new ArtifactEnvelopeFactory());
            // Isolate the module-manifest payload from container graph fingerprint changes.
            $fingerprint = \hash('sha256', 'console-module-plan-contract');
            $beforeManifest = $builder->build($beforePlan, $fingerprint);
            $beforeBytes = StablePhpArrayDumper::dumpStableEnvelope($beforeManifest);

            $routingCommandIds = [
                'Coretsia\\Platform\\Routing\\Console\\RoutesCompileCommand',
                'Coretsia\\Platform\\Routing\\Console\\RoutesValidateCommand',
            ];

            foreach ($routingCommandIds as $serviceId) {
                self::assertNotContains($serviceId, $beforeTagIds);
                self::assertNull($beforeAvailability->originForService($serviceId));
            }

            // Web admission enables Routing's declared Console contribution, but not its
            // runtime module in Console. The mandatory Console role is derived implicitly.
            self::writeActiveTargets($root, ['web']);
            $after = $booter->boot($input);

            $afterPlan = $after->get(ModulePlan::class);
            $afterConfig = $after->get(ConfigRepositoryInterface::class);
            $afterAvailability = $after->get(CommandAvailabilityContextInterface::class);
            $afterTags = $after->get(TagRegistry::class);

            self::assertInstanceOf(ModulePlan::class, $afterPlan);
            self::assertInstanceOf(ConfigRepositoryInterface::class, $afterConfig);
            self::assertInstanceOf(CommandAvailabilityContextInterface::class, $afterAvailability);
            self::assertInstanceOf(TagRegistry::class, $afterTags);
            self::assertSame(['console', 'web'], $afterAvailability->projectTargets());

            $afterTagIds = self::commandServiceIds($afterTags);
            self::assertSame($routingCommandIds, \array_values(\array_diff($afterTagIds, $beforeTagIds)));
            self::assertSame([], \array_values(\array_diff($beforeTagIds, $afterTagIds)));

            foreach ($routingCommandIds as $serviceId) {
                self::assertContains($serviceId, $afterTagIds);
                self::assertSame(
                    [
                        'kind' => 'contribution',
                        'moduleId' => 'platform.routing',
                        'providerClass' => 'Coretsia\\Platform\\Routing\\Provider\\RoutingConsoleServiceProvider',
                        'enabledTargets' => ['web'],
                    ],
                    $afterAvailability->originForService($serviceId),
                );
            }

            $expectedEnabled = [
                'core.foundation',
                'core.kernel',
                'platform.cli',
                'platform.errors',
                'platform.logging',
                'platform.redaction',
            ];

            foreach ([$beforePlan, $afterPlan] as $plan) {
                self::assertSame('console', $plan->app());
                self::assertSame(1, $plan->schemaVersion());
                self::assertSame($expectedEnabled, ModeInfrastructureTestSupport::values($plan->enabled()));
                self::assertSame($expectedEnabled, \array_keys($plan->modules()));
                self::assertSame([], $plan->excluded());
                self::assertFalse($plan->hasEnabledModule('platform.routing'));
                self::assertSame(
                    ['core.kernel', 'platform.errors', 'platform.redaction'],
                    ModeInfrastructureTestSupport::values($plan->modules()['platform.cli']->requires()),
                );
            }

            self::assertEquals($beforePlan, $afterPlan);
            self::assertSame($beforePayload, $beforePlan->toArray());
            self::assertSame($beforePayload, $afterPlan->toArray());
            self::assertSame(
                ['app', 'enabled', 'excluded', 'modules', 'schemaVersion', 'topologicalOrder'],
                \array_keys($beforePayload),
            );
            foreach ($beforePayload['modules'] as $entry) {
                self::assertSame(['composerName', 'conflicts', 'moduleId', 'requires'], \array_keys($entry));
            }

            $afterManifest = $builder->build($afterPlan, $fingerprint);
            self::assertSame(['_meta', 'payload'], \array_keys($afterManifest));
            self::assertSame(
                ['fingerprint', 'generator', 'name', 'schemaVersion'],
                \array_keys($afterManifest['_meta']),
            );
            self::assertSame('module-manifest', $afterManifest['_meta']['name']);
            self::assertSame(1, $afterManifest['_meta']['schemaVersion']);
            self::assertSame($beforePayload, $afterManifest['payload']);
            self::assertSame($beforeManifest, $afterManifest);
            self::assertSame($beforeBytes, StablePhpArrayDumper::dumpStableEnvelope($afterManifest));

            // No contribution, provider identity or cross-target module projection is
            // part of the exact module-manifest schema.
            self::assertStringNotContainsString('RoutesCompileCommand', $beforeBytes);
            self::assertStringNotContainsString('RoutesValidateCommand', $beforeBytes);
            self::assertStringNotContainsString('platform.routing', $beforeBytes);
            self::assertStringNotContainsString('consoleProviders', $beforeBytes);
            self::assertStringNotContainsString('providerClass', $beforeBytes);
            self::assertStringNotContainsString('projectModulePlans', $beforeBytes);
            self::assertStringNotContainsString('enabledTargets', $beforeBytes);

            self::assertSame($beforeConfigRoots, \array_keys($afterConfig->all()));
            foreach ([$beforeConfig, $afterConfig] as $config) {
                foreach (['foundation', 'kernel', 'cli', 'errors', 'logging'] as $localRoot) {
                    self::assertTrue($config->has($localRoot));
                }
                foreach (['http', 'http_app', 'problem_details', 'routing', 'worker'] as $foreignRoot) {
                    self::assertFalse($config->has($foreignRoot));
                }
            }

            self::assertDirectoryDoesNotExist($root . '/var/cache');
        } finally {
            ModeInfrastructureTestSupport::remove($root);
        }
    }

    /**
     * @param list<string> $targets
     */
    private static function writeActiveTargets(string $root, array $targets): void
    {
        ModeInfrastructureTestSupport::write(
            $root . '/config/app.php',
            '<?php return ' . \var_export([
                'preset' => 'micro',
                'activeTargets' => $targets,
            ], true) . ';',
        );
    }

    /**
     * @return list<string>
     */
    private static function commandServiceIds(TagRegistry $registry): array
    {
        return \array_map(
            static fn (TaggedService $service): string => $service->id,
            $registry->all(ReservedTags::CLI_COMMAND),
        );
    }
}
