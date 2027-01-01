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

use Coretsia\Contracts\Cli\Discovery\CommandAvailabilityContextInterface;
use Coretsia\Contracts\Config\ConfigRepositoryInterface;
use Coretsia\Contracts\Kernel\Ops\Exception\KernelOpsFailedException;
use Coretsia\Contracts\Kernel\Ops\KernelOpsInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsRequest;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Metrics\MetricsRendererInterface;
use Coretsia\Contracts\Observability\Tracing\ContextPropagationInterface;
use Coretsia\Contracts\Security\SensitiveDataRedactorInterface;
use Coretsia\Foundation\Container\Container;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionBuilder;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionContext;
use Coretsia\Foundation\Container\Definition\ContainerDefinitionProviderInterface;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Observability\Tracing\NoopContextPropagation;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Artifacts\Paths\ArtifactPathResolver;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\BootstrapConfig;
use Coretsia\Kernel\Boot\Exception\BootstrapException;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Ops\KernelOpsExecutionServices;
use Coretsia\Kernel\Ops\KernelOpsFacade;
use Coretsia\Kernel\Ops\KernelOpsHostBooter;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Runtime\RuntimeDiagnosticsInput;
use Coretsia\Kernel\Runtime\RuntimePathContext;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Metrics\Default\DefaultMeter;
use Coretsia\Platform\Metrics\Noop\NullMetricsRenderer;
use Coretsia\Platform\Redaction\Redaction\DefaultSensitiveDataRedactor;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Coretsia\Platform\Routing\Provider\RoutingConsoleServiceProvider;
use Coretsia\Platform\Tracing\W3c\W3cTraceContextPropagation;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class KernelOpsHostBootsExplicitTargetTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = ArtifactPipelineTestSupport::temporaryRoot('kernel-ops-explicit-target');
        $excluded = [
            'platform.cli',
            'platform.http',
            'platform.http-app',
            'platform.logging',
            'platform.problem-details',
            'platform.routing',
        ];
        $targetModules = [
            'web' => 'platform.metrics',
            'api' => 'platform.tracing',
            'console' => 'platform.redaction',
        ];
        $overrides = [];
        foreach ($targetModules as $target => $module) {
            $targetExcluded = $target === AppTarget::Console->value
                ? \array_values(\array_diff($excluded, ['platform.cli']))
                : $excluded;

            $overrides[$target] = [
                'include' => [$module],
                'exclude' => [...$targetExcluded, ...\array_values(\array_diff($targetModules, [$module]))],
            ];
        }
        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/config/app.php', [
            'appEnv' => 'local',
            'activeTargets' => ['web'],
            'preset' => 'micro',
            'artifactsCacheDir' => 'var/explicit-target-cache',
            'moduleOverrides' => $overrides,
        ]);
        ArtifactPipelineTestSupport::writeRootConfig($this->root, ['fixture' => ['shared' => 'base']]);

        foreach (
            [
                'web' => 'http.classic',
                'api' => 'http.swoole',
                'console' => 'http.roadrunner',
            ] as $target => $driver
        ) {
            ArtifactPipelineTestSupport::writePhpReturn($this->root . '/apps/' . $target . '/config/roots.php', [
                'fixture' => ['target' => $target, $target . '_only' => true],
                'kernel' => ['runtime' => ['http_driver' => $driver]],
            ]);
            ArtifactPipelineTestSupport::writePhpReturn(
                $this->root . '/apps/' . $target . '/config/environments/local/roots.php',
                [
                    'fixture' => ['environment' => $target . '-local'],
                ],
            );
        }
    }

    protected function tearDown(): void
    {
        ArtifactPipelineTestSupport::removeTree($this->root);
        parent::tearDown();
    }

    public function testExplicitTargetsComposeTheirOwnConfigPlanProvidersAndPaths(): void
    {
        $booter = new KernelOpsHostBooter();
        $input = new KernelOpsHostInput($this->root);
        $before = self::tree($this->root);
        $web = $booter->bootForTarget($input, AppTarget::Web);
        $api = $booter->bootForTarget($input, AppTarget::Api);
        self::assertTarget($web, $input, AppTarget::Web, 'platform.metrics', 'http.classic');
        self::assertTarget($api, $input, AppTarget::Api, 'platform.tracing', 'http.swoole');

        foreach ([$web, $api] as $container) {
            $execution = $container->get(KernelOpsExecutionServices::class);

            self::assertInstanceOf(KernelOpsExecutionServices::class, $execution);
            self::assertFalse($execution->requiresProjectTarget());

            $ops = $container->get(KernelOpsInterface::class);

            self::assertInstanceOf(KernelOpsInterface::class, $ops);

            $result = $ops->debugModules(new KernelOpsRequest('api'));

            self::assertSame('success', $result->outcome());
            self::assertSame('api', $result->appTarget());
            self::assertSame(
                ['core.foundation', 'core.kernel', 'platform.tracing'],
                $result->data()['enabled'],
            );
        }

        self::assertSame($before, self::tree($this->root));
        self::assertFalse(\file_exists($this->root . '/var/explicit-target-cache'));
    }

    public function testConsoleBootMatchesExplicitConsoleTargetThroughSharedPipeline(): void
    {
        $config = require $this->root . '/config/app.php';

        $config['moduleOverrides']['web']['exclude'] = \array_values(
            \array_diff(
                $config['moduleOverrides']['web']['exclude'],
                ['platform.redaction', 'platform.routing'],
            ),
        );
        $config['moduleOverrides']['console']['exclude'] = \array_values(
            \array_diff(
                $config['moduleOverrides']['console']['exclude'],
                ['platform.routing'],
            ),
        );

        ArtifactPipelineTestSupport::writePhpReturn(
            $this->root . '/config/app.php',
            $config,
        );

        $booter = new KernelOpsHostBooter();
        $input = new KernelOpsHostInput($this->root);
        $before = self::tree($this->root);
        $defaultConsole = $booter->boot($input);
        $explicit = $booter->bootForTarget($input, AppTarget::Console);
        foreach ([$defaultConsole, $explicit] as $container) {
            self::assertTarget($container, $input, AppTarget::Console, 'platform.redaction', 'http.roadrunner');
        }
        self::assertSame(
            $defaultConsole->get(ConfigRepositoryInterface::class)->all(),
            $explicit->get(ConfigRepositoryInterface::class)->all(),
        );
        self::assertSame(
            $defaultConsole->get(ModulePlan::class)->toArray(),
            $explicit->get(ModulePlan::class)->toArray(),
        );
        self::assertInstanceOf(Container::class, $defaultConsole);
        self::assertInstanceOf(Container::class, $explicit);
        self::assertSame($defaultConsole->serviceIds(), $explicit->serviceIds());

        $defaultRegistry = $defaultConsole->get(TagRegistry::class);
        $explicitRegistry = $explicit->get(TagRegistry::class);

        self::assertInstanceOf(TagRegistry::class, $defaultRegistry);
        self::assertInstanceOf(TagRegistry::class, $explicitRegistry);
        self::assertSame($defaultRegistry->tagNames(), $explicitRegistry->tagNames());

        foreach ($defaultRegistry->tagNames() as $tag) {
            self::assertEquals($defaultRegistry->all($tag), $explicitRegistry->all($tag));
        }

        $defaultAvailability = $defaultConsole->get(CommandAvailabilityContextInterface::class);
        $explicitAvailability = $explicit->get(CommandAvailabilityContextInterface::class);

        self::assertInstanceOf(CommandAvailabilityContextInterface::class, $defaultAvailability);
        self::assertInstanceOf(CommandAvailabilityContextInterface::class, $explicitAvailability);
        self::assertSame(['console', 'web'], $defaultAvailability->projectTargets());
        self::assertSame(
            $defaultAvailability->projectTargets(),
            $explicitAvailability->projectTargets(),
        );

        foreach ([$defaultAvailability, $explicitAvailability] as $availability) {
            self::assertSame(
                [
                    'kind' => 'contribution',
                    'moduleId' => 'platform.routing',
                    'providerClass' => RoutingConsoleServiceProvider::class,
                    'enabledTargets' => ['web'],
                ],
                $availability->originForService(RoutesCompileCommand::class),
            );
        }

        $taggedCommands = $defaultRegistry->all(ReservedTags::CLI_COMMAND);

        self::assertNotEmpty($taggedCommands);

        foreach ($taggedCommands as $tagged) {
            $origin = $defaultAvailability->originForService($tagged->id());

            self::assertNotNull($origin);
            self::assertSame($origin, $explicitAvailability->originForService($tagged->id()));
        }

        $defaultCatalog = $defaultConsole->get(CommandCatalog::class);
        $explicitCatalog = $explicit->get(CommandCatalog::class);

        self::assertInstanceOf(CommandCatalog::class, $defaultCatalog);
        self::assertInstanceOf(CommandCatalog::class, $explicitCatalog);
        self::assertEquals($defaultCatalog->descriptors(), $explicitCatalog->descriptors());
        self::assertSame(['console', 'web'], $defaultCatalog->require('config:compile')->effectiveTargets());
        self::assertSame(['console', 'web'], $explicitCatalog->require('config:compile')->effectiveTargets());
        self::assertSame(['web'], $defaultCatalog->require(RoutesCompileCommand::NAME)->effectiveTargets());
        self::assertSame(['web'], $explicitCatalog->require(RoutesCompileCommand::NAME)->effectiveTargets());

        $defaultExecution = $defaultConsole->get(KernelOpsExecutionServices::class);
        $explicitExecution = $explicit->get(KernelOpsExecutionServices::class);

        self::assertInstanceOf(KernelOpsExecutionServices::class, $defaultExecution);
        self::assertInstanceOf(KernelOpsExecutionServices::class, $explicitExecution);
        self::assertTrue($defaultExecution->requiresProjectTarget());
        self::assertFalse($explicitExecution->requiresProjectTarget());
        self::assertSame($before, self::tree($this->root));
        self::assertFalse(\file_exists($this->root . '/var/explicit-target-cache'));

        foreach (
            [
                'boot' => ['AppTarget::Console', 'true', 'null'],
                'bootForTarget' => ['$target', 'false', 'null'],
                'bootForCommandTarget' => ['$target', 'false', '$ownerModuleId'],
            ] as $methodName => [$target, $requireProjectTarget, $ownerModuleId]
        ) {
            $code = self::methodSource($methodName);

            self::assertSame(1, \substr_count($code, '$this->bootSourceHost('));
            self::assertMatchesRegularExpression(
                '/\{\s*return\s+\$this->bootSourceHost\(\s*' .
                'input:\s*\$input,\s*' .
                'target:\s*' . \preg_quote($target, '/') . ',\s*' .
                'requireProjectTarget:\s*' . $requireProjectTarget . ',\s*' .
                'ownerModuleId:\s*' . \preg_quote($ownerModuleId, '/') . ',\s*' .
                '\);\s*}\s*\z/',
                $code,
            );
        }
    }

    public function testCommandTargetAdmissionPrecedesPhaseBAndDestinationProviderExecution(): void
    {
        KernelOpsCommandTargetAdmissionProbeProvider::$instances = 0;
        KernelOpsCommandTargetAdmissionProbeProvider::$defines = 0;
        KernelOpsCommandTargetAdmissionProbeService::$instances = 0;

        $booter = new KernelOpsHostBooter();
        $input = new KernelOpsHostInput($this->root);
        $config = require $this->root . '/config/app.php';

        $config['moduleOverrides']['console']['exclude'] = \array_values(
            \array_diff(
                $config['moduleOverrides']['console']['exclude'],
                ['platform.metrics', 'platform.tracing'],
            ),
        );

        ArtifactPipelineTestSupport::writePhpReturn(
            $this->root . '/apps/providers.php',
            [
                'web' => [KernelOpsCommandTargetAdmissionProbeProvider::class],
                'api' => [KernelOpsCommandTargetAdmissionProbeProvider::class],
            ],
        );

        $phaseBMarker = $this->root . '/destination-phase-b-read';

        foreach ([AppTarget::Web, AppTarget::Api] as $target) {
            self::assertIsInt(
                \file_put_contents(
                    $this->root . '/apps/' . $target->value . '/config/kernel.php',
                    '<?php \file_put_contents(' . \var_export($phaseBMarker, true) . ', "read"); return '
                    . \var_export(['runtime' => ['http_driver' => 'raw-private-invalid-value']], true) . ';',
                ),
            );
        }

        foreach (
            [
                [
                    AppTarget::Api,
                    'platform.tracing',
                    false,
                    KernelOpsFailedException::REASON_COMMAND_TARGET_INELIGIBLE,
                ],
                [
                    AppTarget::Web,
                    'platform.metrics',
                    true,
                    KernelOpsFailedException::REASON_COMMAND_TARGET_INELIGIBLE,
                ],
                [
                    AppTarget::Web,
                    'platform.tracing',
                    false,
                    KernelOpsFailedException::REASON_COMMAND_OWNER_NOT_ENABLED,
                ],
            ] as [$target, $ownerModuleId, $excludeOwnerFromConsole, $reason]
        ) {
            $caseConfig = $config;

            if ($excludeOwnerFromConsole) {
                $caseConfig['moduleOverrides']['console']['exclude'][] = $ownerModuleId;
            }

            ArtifactPipelineTestSupport::writePhpReturn(
                $this->root . '/config/app.php',
                $caseConfig,
            );

            try {
                $booter->bootForCommandTarget($input, $target, $ownerModuleId);

                self::fail('Expected command target admission to fail.');
            } catch (KernelOpsFailedException $exception) {
                self::assertSame($reason, $exception->reason());
                self::assertSame('CORETSIA_KERNEL_OPS_FAILED: ' . $reason, $exception->getMessage());
                self::assertNull($exception->getPrevious());
            }

            self::assertFileDoesNotExist($phaseBMarker);
            self::assertSame(0, KernelOpsCommandTargetAdmissionProbeProvider::$instances);
            self::assertSame(0, KernelOpsCommandTargetAdmissionProbeProvider::$defines);
            self::assertSame(0, KernelOpsCommandTargetAdmissionProbeService::$instances);
            self::assertDirectoryDoesNotExist($this->root . '/var/explicit-target-cache');
        }

        // Positive control: the same destination reaches Phase B and provider
        // composition only when membership and owner admission both succeed.
        ArtifactPipelineTestSupport::writePhpReturn(
            $this->root . '/config/app.php',
            $config,
        );

        self::assertTrue(\unlink($this->root . '/apps/api/config/kernel.php'));
        self::assertIsInt(
            \file_put_contents(
                $this->root . '/apps/web/config/kernel.php',
                '<?php \file_put_contents(' . \var_export($phaseBMarker, true) . ', "read"); return '
                . \var_export(['runtime' => ['http_driver' => 'http.classic']], true) . ';',
            ),
        );

        $container = $booter->bootForCommandTarget(
            $input,
            AppTarget::Web,
            'platform.metrics',
        );

        self::assertTarget($container, $input, AppTarget::Web, 'platform.metrics', 'http.classic');
        self::assertSame('read', \file_get_contents($phaseBMarker));
        self::assertSame(1, KernelOpsCommandTargetAdmissionProbeProvider::$instances);
        self::assertSame(1, KernelOpsCommandTargetAdmissionProbeProvider::$defines);
        self::assertSame(0, KernelOpsCommandTargetAdmissionProbeService::$instances);

        self::assertInstanceOf(
            KernelOpsCommandTargetAdmissionProbeService::class,
            $container->get(KernelOpsCommandTargetAdmissionProbeService::class),
        );
        self::assertSame(1, KernelOpsCommandTargetAdmissionProbeService::$instances);

        $execution = $container->get(KernelOpsExecutionServices::class);

        self::assertInstanceOf(KernelOpsExecutionServices::class, $execution);
        self::assertFalse($execution->requiresProjectTarget());

        $ops = $container->get(KernelOpsInterface::class);

        self::assertInstanceOf(KernelOpsInterface::class, $ops);
        self::assertSame('success', $ops->debugModules(new KernelOpsRequest('api'))->outcome());
        self::assertDirectoryDoesNotExist($this->root . '/var/explicit-target-cache');
    }

    public function testOnlyNormalConsoleOperationsRequireCurrentProjectMembership(): void
    {
        $config = require $this->root . '/config/app.php';
        $config['activeTargets'] = ['api', 'web'];

        ArtifactPipelineTestSupport::writePhpReturn(
            $this->root . '/config/app.php',
            $config,
        );

        $booter = new KernelOpsHostBooter();
        $input = new KernelOpsHostInput($this->root);
        $normal = $booter->boot($input);
        $explicit = $booter->bootForTarget($input, AppTarget::Console);
        $destination = $booter->bootForCommandTarget($input, AppTarget::Api, 'core.kernel');

        foreach (
            [
                [$normal, true],
                [$explicit, false],
                [$destination, false],
            ] as [$container, $requireProjectTarget]
        ) {
            $execution = $container->get(KernelOpsExecutionServices::class);

            self::assertInstanceOf(KernelOpsExecutionServices::class, $execution);
            self::assertSame($requireProjectTarget, $execution->requiresProjectTarget());
        }

        $request = new KernelOpsRequest('api');
        $normalOps = $normal->get(KernelOpsInterface::class);

        self::assertInstanceOf(KernelOpsInterface::class, $normalOps);
        self::assertSame('success', $normalOps->debugModules($request)->outcome());

        $config['activeTargets'] = ['web'];
        $GLOBALS['kernelOpsExplicitTargetPhaseAReads'] = 0;

        try {
            self::assertIsInt(
                \file_put_contents(
                    $this->root . '/config/app.php',
                    '<?php ++$GLOBALS["kernelOpsExplicitTargetPhaseAReads"]; return '
                    . \var_export($config, true) . ';',
                ),
            );

            $operations = [
                'debugModules',
                'validateConfig',
                'debugConfig',
                'hashConfig',
                'compileConfig',
                'verifyCache',
            ];

            foreach ($operations as $operation) {
                $before = $GLOBALS['kernelOpsExplicitTargetPhaseAReads'];
                $result = $normalOps->{$operation}($request);

                self::assertSame('handled_error', $result->outcome(), $operation);
                self::assertSame(BootstrapException::REASON_INVALID_APP_TARGET, $result->reason(), $operation);
                self::assertSame('api', $result->appTarget());
                self::assertNull($result->preset());
                self::assertSame([], $result->data());
                self::assertSame($before + 1, $GLOBALS['kernelOpsExplicitTargetPhaseAReads'], $operation);
                self::assertDirectoryDoesNotExist($this->root . '/var/explicit-target-cache');
            }

            foreach ([$explicit, $destination] as $container) {
                $ops = $container->get(KernelOpsInterface::class);

                self::assertInstanceOf(KernelOpsInterface::class, $ops);

                foreach ($operations as $operation) {
                    $before = $GLOBALS['kernelOpsExplicitTargetPhaseAReads'];
                    $result = $ops->{$operation}($request);

                    self::assertSame('success', $result->outcome(), $operation);
                    self::assertSame('api', $result->appTarget());
                    self::assertSame('micro', $result->preset());
                    self::assertSame($before + 1, $GLOBALS['kernelOpsExplicitTargetPhaseAReads'], $operation);

                    if ($operation === 'verifyCache') {
                        self::assertSame('clean', $result->data()['state']);
                    }
                }
            }

            self::assertFileExists($this->root . '/var/explicit-target-cache/api/current');
            self::assertDirectoryDoesNotExist($this->root . '/var/explicit-target-cache/console');
            self::assertDirectoryDoesNotExist($this->root . '/var/explicit-target-cache/web');
        } finally {
            unset($GLOBALS['kernelOpsExplicitTargetPhaseAReads']);
        }
    }

    public function testDiagnosticsAndPathsRemainFrozenWhenBootstrapSourceChanges(): void
    {
        $input = new KernelOpsHostInput($this->root);
        $booter = new KernelOpsHostBooter();
        $web = $booter->bootForTarget($input, AppTarget::Web);
        $api = $booter->bootForTarget($input, AppTarget::Api);
        // Resolve these lazy host-owned factories only after changing Phase A input.
        $config = require $this->root . '/config/app.php';
        $config['appEnv'] = 'dev';
        $config['artifactsCacheDir'] = 'var/changed-cache';
        ArtifactPipelineTestSupport::writePhpReturn($this->root . '/config/app.php', $config);
        self::assertTarget($web, $input, AppTarget::Web, 'platform.metrics', 'http.classic');
        self::assertTarget($api, $input, AppTarget::Api, 'platform.tracing', 'http.swoole');
        self::assertFalse(\file_exists($this->root . '/var/changed-cache'));
    }

    public function testExplicitTargetBootFailuresUseTheCanonicalSafeBoundary(): void
    {
        $booter = new KernelOpsHostBooter();
        $input = new KernelOpsHostInput($this->root);
        foreach ([AppTarget::Web, AppTarget::Api] as $target) {
            $path = $this->root . '/apps/' . $target->value . '/config/kernel.php';
            ArtifactPipelineTestSupport::writePhpReturn(
                $path,
                ['runtime' => ['http_driver' => 'raw-private-invalid-value']],
            );
            \ob_start();
            try {
                try {
                    $booter->bootForTarget($input, $target);
                    self::fail('Expected explicit source-host boot failure.');
                } catch (KernelOpsFailedException $exception) {
                    self::assertSame(KernelOpsFailedException::REASON_HOST_BOOT_FAILED, $exception->reason());
                    self::assertSame('CORETSIA_KERNEL_OPS_FAILED: host-boot-failed', $exception->getMessage());
                    self::assertNull($exception->getPrevious());
                }
            } finally {
                $output = \ob_get_clean();
                \unlink($path);
            }
            self::assertSame('', $output);
        }
        self::assertTarget($booter->boot($input), $input, AppTarget::Console, 'platform.redaction', 'http.roadrunner');
        self::assertFalse(\file_exists($this->root . '/var/explicit-target-cache'));
    }

    private static function assertTarget(
        ContainerInterface $container,
        KernelOpsHostInput $input,
        AppTarget $target,
        string $module,
        string $driver,
    ): void {
        $bootstrap = $container->get(BootstrapConfig::class);
        $plan = $container->get(ModulePlan::class);
        $config = $container->get(ConfigRepositoryInterface::class);
        $paths = $container->get(RuntimePathContext::class);
        $diagnostics = $container->get(RuntimeDiagnosticsInput::class);

        self::assertInstanceOf(BootstrapConfig::class, $bootstrap);
        self::assertInstanceOf(ModulePlan::class, $plan);
        self::assertInstanceOf(ConfigRepositoryInterface::class, $config);
        self::assertInstanceOf(RuntimePathContext::class, $paths);
        self::assertInstanceOf(RuntimeDiagnosticsInput::class, $diagnostics);
        self::assertSame($input, $container->get(KernelOpsHostInput::class));
        self::assertSame($target, $bootstrap->appTarget());
        self::assertSame('local', $bootstrap->appEnv());
        self::assertSame('micro', $bootstrap->preset());
        self::assertSame('var/explicit-target-cache', $bootstrap->artifactsCacheDir());
        self::assertSame($input->applicationRoot(), $bootstrap->applicationRoot());
        self::assertSame($target->value, $plan->app());
        self::assertSame(
            $target === AppTarget::Console
                ? [
                'core.foundation',
                'core.kernel',
                'platform.cli',
                'platform.errors',
                'platform.redaction',
            ]
                : ['core.foundation', 'core.kernel', $module],
            $plan->toArray()['enabled'],
        );

        if ($target !== AppTarget::Console) {
            self::assertFalse($container->has(CommandAvailabilityContextInterface::class));

            $registry = $container->get(TagRegistry::class);

            self::assertInstanceOf(TagRegistry::class, $registry);
            self::assertSame([], $registry->all(ReservedTags::CLI_COMMAND));
        }
        self::assertSame('base', $config->get('fixture.shared'));
        self::assertSame($target->value, $config->get('fixture.target'));
        self::assertSame($target->value . '-local', $config->get('fixture.environment'));
        self::assertSame($driver, $config->get('kernel.runtime.http_driver'));
        foreach (['web', 'api', 'console'] as $other) {
            self::assertSame($other === $target->value, $config->has('fixture.' . $other . '_only'));
        }
        foreach (['platform.metrics', 'platform.tracing', 'platform.redaction'] as $candidate) {
            self::assertSame($candidate === $module, $plan->hasEnabledModule($candidate));
            self::assertSame($candidate !== $module, $plan->hasExcludedModule($candidate));
        }
        self::assertSame($module === 'platform.metrics', $container->has(MetricsRendererInterface::class));
        self::assertSame($module === 'platform.redaction', $container->has(SensitiveDataRedactorInterface::class));
        self::assertInstanceOf(
            $module === 'platform.metrics' ? DefaultMeter::class : NoopMeter::class,
            $container->get(MeterPortInterface::class),
        );
        self::assertInstanceOf(
            $module === 'platform.tracing' ? W3cTraceContextPropagation::class : NoopContextPropagation::class,
            $container->get(ContextPropagationInterface::class),
        );
        if ($module === 'platform.metrics') {
            self::assertInstanceOf(NullMetricsRenderer::class, $container->get(MetricsRendererInterface::class));
        }
        if ($module === 'platform.redaction') {
            self::assertInstanceOf(
                DefaultSensitiveDataRedactor::class,
                $container->get(SensitiveDataRedactorInterface::class),
            );
        }
        $root = \rtrim(\str_replace('\\', '/', $input->applicationRoot()), '/');
        self::assertSame($root, $paths->applicationRoot());
        self::assertSame($root . '/var/explicit-target-cache/' . $target->value, $paths->artifactRoot());
        self::assertSame(new ArtifactPathResolver()->artifactRoot($bootstrap), $paths->artifactRoot());
        self::assertSame($bootstrap->appEnv(), $diagnostics->appEnv());
        self::assertFalse($diagnostics->artifactGenerationLoaded());
        self::assertSame($paths, $container->get(RuntimePathContext::class));
        self::assertSame($diagnostics, $container->get(RuntimeDiagnosticsInput::class));
        self::assertInstanceOf(KernelOpsInterface::class, $container->get(KernelOpsInterface::class));
        self::assertSame($container->get(KernelOpsFacade::class), $container->get(KernelOpsInterface::class));
    }

    private static function methodSource(string $methodName): string
    {
        $method = new \ReflectionMethod(KernelOpsHostBooter::class, $methodName);
        $fileName = $method->getFileName();
        self::assertIsString($fileName);
        $source = \file($fileName);
        self::assertIsArray($source);
        $start = $method->getStartLine();
        $end = $method->getEndLine();
        self::assertIsInt($start);
        self::assertIsInt($end);
        $body = \implode('', \array_slice($source, $start - 1, $end - $start + 1));
        $code = '';

        foreach (\token_get_all("<?php\n" . $body) as $token) {
            if (\is_array($token)) {
                if (\in_array($token[0], [\T_OPEN_TAG, \T_COMMENT, \T_DOC_COMMENT], true)) {
                    continue;
                }
                $code .= $token[1];
            } else {
                $code .= $token;
            }
        }

        return $code;
    }

    /** @return list<string> */
    private static function tree(string $root): array
    {
        $paths = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($iterator as $entry) {
            $paths[] = \str_replace('\\', '/', \substr($entry->getPathname(), \strlen($root) + 1));
        }
        \sort($paths, \SORT_STRING);

        return $paths;
    }
}

final class KernelOpsCommandTargetAdmissionProbeProvider implements ContainerDefinitionProviderInterface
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

        $definitions->classService(
            KernelOpsCommandTargetAdmissionProbeService::class,
            KernelOpsCommandTargetAdmissionProbeService::class,
        );
    }
}

final class KernelOpsCommandTargetAdmissionProbeService
{
    public static int $instances = 0;

    public function __construct()
    {
        ++self::$instances;
    }
}
