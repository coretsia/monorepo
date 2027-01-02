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

namespace Coretsia\Kernel\Tests\Unit;

use Coretsia\Contracts\Context\ContextAccessorInterface;
use Coretsia\Contracts\Kernel\Ops\KernelOpsRequest;
use Coretsia\Contracts\Module\ManifestReaderInterface;
use Coretsia\Contracts\Module\ModuleManifest;
use Coretsia\Contracts\Observability\CorrelationIdProviderInterface;
use Coretsia\Contracts\Observability\Metrics\MeterPortInterface;
use Coretsia\Contracts\Observability\Tracing\SpanInterface;
use Coretsia\Contracts\Observability\Tracing\TracerPortInterface;
use Coretsia\Foundation\Observability\Metrics\NoopMeter;
use Coretsia\Foundation\Observability\Tracing\NoopTracer;
use Coretsia\Foundation\Time\Stopwatch;
use Coretsia\Kernel\Artifacts\Fingerprint\ConfigFingerprintInputBuilder;
use Coretsia\Kernel\Artifacts\Fingerprint\FingerprintCalculator;
use Coretsia\Kernel\Artifacts\Operation\KernelArtifactOperation;
use Coretsia\Kernel\Boot\AppTarget;
use Coretsia\Kernel\Boot\BootstrapConfig;
use Coretsia\Kernel\Boot\BootstrapConfigResolver;
use Coretsia\Kernel\Boot\BootstrapInput;
use Coretsia\Kernel\Boot\BootstrapSourceSnapshot;
use Coretsia\Kernel\Boot\Exception\BootstrapException;
use Coretsia\Kernel\Config\ConfigKernel;
use Coretsia\Kernel\Config\Source\ConfigSourceLocationBuilder;
use Coretsia\Kernel\Container\RuntimeContainerGraphCompiler;
use Coretsia\Kernel\Module\Exception\CanonicalPresetOverrideException;
use Coretsia\Kernel\Module\Exception\InvalidModuleSelectionException;
use Coretsia\Kernel\Module\Exception\ModePresetNotFoundException;
use Coretsia\Kernel\Module\Exception\ModuleConflictException;
use Coretsia\Kernel\Module\Exception\ModuleErrorCodes;
use Coretsia\Kernel\Module\Exception\ModuleManifestInvalidException;
use Coretsia\Kernel\Module\Exception\ModuleRequiredMissingException;
use Coretsia\Kernel\Module\ModuleGraphResolver;
use Coretsia\Kernel\Module\ModuleIdSetNormalizer;
use Coretsia\Kernel\Module\ModulePlan;
use Coretsia\Kernel\Module\ModulePlanResolver;
use Coretsia\Kernel\Module\ModuleResolution;
use Coretsia\Kernel\Module\ModuleResolutionOrchestrator;
use Coretsia\Kernel\Module\ModuleSelectionFactory;
use Coretsia\Kernel\Module\Preset\PresetNamespaceResolver;
use Coretsia\Kernel\Module\TopologicalSorter;
use Coretsia\Kernel\Ops\KernelOpsFacade;
use Coretsia\Kernel\Ops\KernelOpsHostInput;
use Coretsia\Kernel\Tests\Support\ModeInfrastructureTestSupport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class ModuleResolutionOrchestratorProjectPlansTest extends TestCase
{
    private string $root;
    private BootstrapConfigResolver $bootstrapResolver;

    /** @var array<string, mixed> */
    private array $kernelConfig;

    /** @var list<array<mixed>> */
    private array $events = [];

    protected function setUp(): void
    {
        $this->root = ModeInfrastructureTestSupport::root();
        $this->bootstrapResolver = ModeInfrastructureTestSupport::bootstrapConfigResolver();
        $this->kernelConfig = require \dirname(__DIR__, 2) . '/config/kernel.php';

        $this->writePreset('project-base', [
            'api' => ['platform.api'],
            'console' => [],
            'web' => ['platform.web', 'platform.optional'],
            'worker' => [],
        ]);
        $this->writePreset('project-worker', [
            'api' => [],
            'console' => [],
            'web' => [],
            'worker' => ['platform.worker'],
        ]);
        $this->writePreset('project-api', [
            'api' => ['platform.api-special'],
            'console' => [],
            'web' => [],
            'worker' => [],
        ]);

        // Neither destination Phase B configuration nor application DI is needed.
        foreach (['config/roots.php', 'apps/providers.php', 'apps/web/config/roots.php'] as $path) {
            ModeInfrastructureTestSupport::write(
                $this->root . '/' . $path,
                '<?php file_put_contents(' . \var_export($this->root . '/unexpected-read', true)
                . ', "phase-b"); throw new \\LogicException("unexpected-phase-b-read");',
            );
        }
    }

    protected function tearDown(): void
    {
        ModeInfrastructureTestSupport::remove($this->root);
    }

    public function testConsoleCompositionUsesOneSnapshotAndManifestForExactTargetLocalClosures(): void
    {
        $snapshot = $this->snapshot([
            'activeTargets' => ['worker', 'web', 'api'],
            'presets' => [
                'api' => 'project-api',
                'console' => 'not-installed-preset',
                'worker' => 'project-worker',
            ],
            'moduleOverrides' => [
                'web' => ['include' => ['platform.extra'], 'exclude' => ['platform.optional']],
            ],
        ]);
        $manifest = self::manifest();
        $resolver = $this->orchestrator($manifest);
        $console = $this->bootstrapResolver->resolve(
            new BootstrapInput($this->root, AppTarget::Console, preset: 'project-base'),
            $this->kernelConfig,
            $snapshot,
        );

        // Re-reading application-owned bootstrap source must not be necessary.
        ModeInfrastructureTestSupport::write(
            $this->root . '/config/app.php',
            '<?php throw new \\LogicException("unexpected-bootstrap-source-read");',
        );

        $resolution = $this->compose($resolver, $console, $snapshot);

        self::assertSame($manifest, $resolution->manifest());
        self::assertSame(['api', 'web', 'worker'], $snapshot->activeTargets());
        self::assertSame(['api', 'console', 'web', 'worker'], $resolution->projectTargets());
        $plans = $resolution->projectModulePlans();
        self::assertSame(['api', 'console', 'web', 'worker'], \array_keys($plans));
        self::assertSame($resolution->plan(), $plans['console']);

        self::assertPlan($plans['console'], 'console', ['core.foundation', 'core.kernel', 'platform.cli']);
        self::assertPlan($plans['api'], 'api', [
            'core.foundation',
            'core.kernel',
            'platform.api-special',
            'platform.shared',
        ]);
        self::assertPlan($plans['web'], 'web', [
            'core.foundation',
            'core.kernel',
            'platform.extra',
            'platform.shared',
            'platform.web',
        ], ['platform.optional']);
        self::assertPlan($plans['worker'], 'worker', [
            'core.foundation',
            'core.kernel',
            'platform.shared',
            'platform.worker',
        ]);
        self::assertSame(
            ['platform.shared'],
            ModeInfrastructureTestSupport::values(
                $plans['worker']->modules()['platform.worker']->requires(),
            )
        );
        self::assertSame(
            ['core.kernel'],
            ModeInfrastructureTestSupport::values(
                $plans['web']->modules()['platform.shared']->requires(),
            )
        );

        self::assertSame('project-base', $console->preset());
        self::assertSame('project-api', $this->bootstrap($snapshot, AppTarget::Api)->preset());
        self::assertSame('project-worker', $this->bootstrap($snapshot, AppTarget::Worker)->preset());
        self::assertSame(['project-base', 'project-api', 'project-base', 'project-worker'], $this->presetReads());
        self::assertSame('1', \file_get_contents($this->root . '/source-reads'));
        $this->assertObservability('success');

        // Inspect the independently selected roots only after verifying the one
        // composition run. Shared dependencies are not selected preset roots.
        $this->events = [];
        foreach (
            [
                [AppTarget::Api, ['core.kernel', 'platform.api-special'], []],
                [AppTarget::Console, ['core.kernel', 'platform.cli'], []],
                [AppTarget::Web, ['core.kernel', 'platform.extra', 'platform.web'], ['platform.optional']],
                [AppTarget::Worker, ['core.kernel', 'platform.worker'], []],
            ] as [$target, $roots, $excluded]
        ) {
            $selection = $resolver->resolveSelection(
                $target === AppTarget::Console ? $console : $this->bootstrap($snapshot, $target),
            );
            self::assertSame($roots, ModeInfrastructureTestSupport::values($selection->roots()));
            self::assertSame($excluded, ModeInfrastructureTestSupport::values($selection->excluded()));
        }
        self::assertSame([], $this->events);
        self::assertSame('1', \file_get_contents($this->root . '/source-reads'));
        $this->assertNoRuntimeBoot();
    }

    public function testAbsentConfiguredMembershipFallsBackToWebAndDerivesConsole(): void
    {
        $snapshot = $this->snapshot(['presets' => ['worker' => 'not-installed-preset']]);
        $resolution = $this->compose(
            $this->orchestrator(self::manifest()),
            $this->bootstrap($snapshot, AppTarget::Console),
            $snapshot,
        );

        self::assertNull($snapshot->activeTargets());
        self::assertSame(['web'], $snapshot->effectiveActiveTargets());
        self::assertSame(['console', 'web'], $resolution->projectTargets());
        self::assertSame(['console', 'web'], \array_keys($resolution->projectModulePlans()));
        self::assertSame($resolution->plan(), $resolution->projectModulePlans()['console']);
        self::assertPlan($resolution->projectModulePlans()['web'], 'web', [
            'core.foundation',
            'core.kernel',
            'platform.optional',
            'platform.shared',
            'platform.web',
        ]);
        self::assertSame(['project-base', 'project-base'], $this->presetReads());
        $this->assertObservability('success');
        $this->assertNoRuntimeBoot();
    }

    public function testExplicitConsoleOnlyMembershipDoesNotProjectWebFallback(): void
    {
        $snapshot = $this->snapshot(['activeTargets' => ['console']]);
        $resolution = $this->compose(
            $this->orchestrator(self::manifest()),
            $this->bootstrap($snapshot, AppTarget::Console),
            $snapshot,
        );

        self::assertSame(['console'], $snapshot->activeTargets());
        self::assertSame(['console'], $resolution->projectTargets());
        self::assertSame(['console'], \array_keys($resolution->projectModulePlans()));
        self::assertSame($resolution->plan(), $resolution->projectModulePlans()['console']);
        self::assertPlan($resolution->plan(), 'console', ['core.foundation', 'core.kernel', 'platform.cli']);
        self::assertSame(['project-base'], $this->presetReads());
        $this->assertObservability('success');
        $this->assertNoRuntimeBoot();
    }

    public function testInvalidApiGraphDoesNotAffectConsoleAndRemainsDiagnosable(): void
    {
        $snapshot = $this->snapshot([
            'activeTargets' => ['api', 'web'],
            'presets' => ['api' => 'project-api'],
            'moduleOverrides' => ['api' => ['include' => ['platform.missing']]],
        ]);
        $manifest = self::manifest();
        $resolver = $this->orchestrator($manifest);
        $console = $this->bootstrap($snapshot, AppTarget::Console);

        $resolution = $this->compose($resolver, $console, $snapshot);

        self::assertSame(['api', 'console', 'web'], $resolution->projectTargets());
        self::assertSame(['console', 'web'], \array_keys($resolution->projectModulePlans()));
        self::assertSame($resolution->plan(), $resolution->projectModulePlans()['console']);
        self::assertPlan($resolution->plan(), 'console', ['core.foundation', 'core.kernel', 'platform.cli']);
        self::assertPlan($resolution->projectModulePlans()['web'], 'web', [
            'core.foundation',
            'core.kernel',
            'platform.optional',
            'platform.shared',
            'platform.web',
        ]);
        self::assertSame(['project-base', 'project-api', 'project-base'], $this->presetReads());

        $warning = self::warning(
            ModuleErrorCodes::CORETSIA_MODULE_REQUIRED_MISSING,
            ModuleRequiredMissingException::REASON_SELECTED_ROOT_MODULE_MISSING,
            'project-api',
            ['platform.missing'],
        );
        $this->assertObservability('success', [$warning]);

        $this->events = [];
        try {
            $resolver->resolve($this->bootstrap($snapshot, AppTarget::Api));
            self::fail('Direct target resolution must reproduce the isolated graph failure.');
        } catch (ModuleRequiredMissingException $exception) {
            self::assertSame(ModuleErrorCodes::CORETSIA_MODULE_REQUIRED_MISSING, $exception->errorCode());
            self::assertSame(ModuleRequiredMissingException::REASON_SELECTED_ROOT_MODULE_MISSING, $exception->reason());
            self::assertSame(['missingModuleId' => 'platform.missing'], $exception->context());
        }
        $this->assertObservability('required_missing', [$warning], warningBeforeCompletion: true);

        // Exercise the same public diagnostic path without constructing a target host.
        $this->events = [];
        $result = $this->diagnostics($resolver)->debugModules(new KernelOpsRequest('api'));
        self::assertSame('modules.debug', $result->operation());
        self::assertSame('api', $result->appTarget());
        self::assertSame('handled_error', $result->outcome());
        self::assertSame(ModuleRequiredMissingException::REASON_SELECTED_ROOT_MODULE_MISSING, $result->reason());
        self::assertSame([], $result->data());
        $this->assertObservability('required_missing', [$warning], warningBeforeCompletion: true);
        $this->assertNoRuntimeBoot();
    }

    public function testInvalidApiOverridesDoNotAffectConsoleAndRemainDiagnosable(): void
    {
        $snapshot = $this->snapshot([
            'activeTargets' => ['api', 'web'],
            'presets' => ['api' => 'project-api'],
            'moduleOverrides' => [
                'api' => [
                    'include' => ['platform.api-special'],
                    'exclude' => ['platform.api-special'],
                ],
            ],
        ]);
        $resolver = $this->orchestrator(self::manifest());
        $console = $this->bootstrap($snapshot, AppTarget::Console);

        $resolution = $this->compose($resolver, $console, $snapshot);

        self::assertSame(['api', 'console', 'web'], $resolution->projectTargets());
        self::assertSame(['console', 'web'], \array_keys($resolution->projectModulePlans()));
        self::assertSame($resolution->plan(), $resolution->projectModulePlans()['console']);
        self::assertPlan($resolution->plan(), 'console', ['core.foundation', 'core.kernel', 'platform.cli']);
        self::assertPlan($resolution->projectModulePlans()['web'], 'web', [
            'core.foundation',
            'core.kernel',
            'platform.optional',
            'platform.shared',
            'platform.web',
        ]);
        self::assertSame(['project-base', 'project-base'], $this->presetReads());
        self::assertSame('1', \file_get_contents($this->root . '/source-reads'));
        $this->assertObservability('success');

        $this->events = [];
        try {
            $this->bootstrap($snapshot, AppTarget::Api);
            self::fail('Direct target bootstrap must reproduce the isolated override failure.');
        } catch (BootstrapException $exception) {
            self::assertSame(BootstrapException::REASON_OVERRIDES_INVALID, $exception->reason());
        }
        self::assertSame([], $this->events);

        $result = $this->diagnostics($resolver)->debugModules(new KernelOpsRequest('api'));
        self::assertSame('modules.debug', $result->operation());
        self::assertSame('api', $result->appTarget());
        self::assertSame('handled_error', $result->outcome());
        self::assertSame(BootstrapException::REASON_OVERRIDES_INVALID, $result->reason());
        self::assertSame([], $result->data());
        self::assertSame([], $this->events);
        self::assertSame(['project-base', 'project-base'], $this->presetReads());
        $this->assertNoRuntimeBoot();
    }

    public function testOrdinaryConsoleResolutionNeverLoadsUnrelatedInvalidTargetPreset(): void
    {
        $snapshot = $this->snapshot([
            'activeTargets' => ['api', 'web'],
            'presets' => ['api' => 'project-api'],
            'moduleOverrides' => ['api' => ['include' => ['platform.missing']]],
        ]);
        $resolution = $this->orchestrator(self::manifest())->resolve(
            $this->bootstrap($snapshot, AppTarget::Console),
        );

        self::assertSame([], $resolution->projectTargets());
        self::assertSame([], $resolution->projectModulePlans());
        self::assertPlan($resolution->plan(), 'console', ['core.foundation', 'core.kernel', 'platform.cli']);
        self::assertSame(['project-base'], $this->presetReads());
        $this->assertObservability('success');
        $this->assertNoRuntimeBoot();
    }

    #[DataProvider('targets')]
    public function testOrdinaryResolutionHasNoCrossTargetInputs(AppTarget $target, array $enabled): void
    {
        $snapshot = $this->snapshot(['activeTargets' => ['api', 'console', 'web', 'worker']]);
        $resolver = $this->orchestrator(self::manifest());
        $bootstrap = $this->bootstrap($snapshot, $target);
        $resolution = $resolver->resolve($bootstrap);

        self::assertSame([], $resolution->projectTargets());
        self::assertSame([], $resolution->projectModulePlans());
        self::assertPlan($resolution->plan(), $target->value, $enabled);
        $this->assertObservability('success');

        if ($target !== AppTarget::Console) {
            $this->events = [];
            $composition = $this->compose($resolver, $bootstrap, $snapshot);
            self::assertSame($resolution->plan()->toArray(), $composition->plan()->toArray());
            self::assertSame([], $composition->projectTargets());
            self::assertSame([], $composition->projectModulePlans());
            $this->assertObservability('success');
        }
        $this->assertNoRuntimeBoot();
    }

    public static function targets(): iterable
    {
        yield 'api' => [AppTarget::Api, ['core.foundation', 'core.kernel', 'platform.api', 'platform.shared']];
        yield 'console' => [AppTarget::Console, ['core.foundation', 'core.kernel', 'platform.cli']];
        yield 'web' => [
            AppTarget::Web,
            [
                'core.foundation',
                'core.kernel',
                'platform.optional',
                'platform.shared',
                'platform.web',
            ],
        ];
        yield 'worker' => [AppTarget::Worker, ['core.foundation', 'core.kernel']];
    }

    #[DataProvider('forbiddenCliRoots')]
    public function testNonConsoleCliRootsAndTransitiveClosureAreRejectedByTheSameRolePolicy(
        string $root,
        int $directReads,
    ): void {
        $snapshot = $this->snapshot([
            'activeTargets' => ['worker'],
            'moduleOverrides' => ['worker' => ['include' => [$root]]],
        ]);
        $resolver = $this->orchestrator(self::manifest());
        $resolution = $this->compose($resolver, $this->bootstrap($snapshot, AppTarget::Console), $snapshot);

        self::assertSame(['console', 'worker'], $resolution->projectTargets());
        self::assertSame(['console'], \array_keys($resolution->projectModulePlans()));
        $warning = self::warning(
            ModuleErrorCodes::CORETSIA_MODULE_SELECTION_INVALID,
            InvalidModuleSelectionException::REASON_ROOTS_INVALID,
            'project-base',
            ['platform.cli'],
        );
        $this->assertObservability('success', [$warning]);

        $this->events = [];
        try {
            $resolver->resolve($this->bootstrap($snapshot, AppTarget::Worker));
            self::fail('Expected role policy to reject CLI outside Console.');
        } catch (InvalidModuleSelectionException $exception) {
            self::assertSame(InvalidModuleSelectionException::REASON_ROOTS_INVALID, $exception->reason());
            self::assertSame(['moduleId' => 'platform.cli'], $exception->context());
        }
        $this->assertObservability('selection_invalid', [$warning], reads: $directReads, warningBeforeCompletion: true);
        $this->assertNoRuntimeBoot();
    }

    public static function forbiddenCliRoots(): iterable
    {
        yield 'explicit CLI root' => ['platform.cli', 0];
        yield 'transitive CLI dependency' => ['platform.cli-dependent', 1];
    }

    public function testRequestedConsoleSelectionFailsBeforeManifestReadAndForeignPlans(): void
    {
        $snapshot = $this->snapshot([
            'activeTargets' => ['api'],
            'moduleOverrides' => ['console' => ['exclude' => ['platform.cli']]],
        ]);
        $resolver = $this->orchestrator(ModuleManifestInvalidException::installedMetadataInvalid());

        try {
            $this->compose($resolver, $this->bootstrap($snapshot, AppTarget::Console), $snapshot);
            self::fail('Mandatory Console CLI exclusion must fail before manifest discovery.');
        } catch (InvalidModuleSelectionException $exception) {
            self::assertSame(InvalidModuleSelectionException::REASON_REQUIRED_EXCLUDED, $exception->reason());
            self::assertSame(['moduleId' => 'platform.cli'], $exception->context());
        }

        self::assertSame(['project-base'], $this->presetReads());
        $this->assertObservability('selection_invalid', [
            self::warning(
                ModuleErrorCodes::CORETSIA_MODULE_SELECTION_INVALID,
                InvalidModuleSelectionException::REASON_REQUIRED_EXCLUDED,
                'project-base',
                ['platform.cli'],
            ),
        ], reads: 0, warningBeforeCompletion: true);
    }

    public function testMissingRequestedPresetPrecedesSharedManifestFailure(): void
    {
        $snapshot = $this->snapshot([
            'activeTargets' => ['api'],
            'presets' => ['console' => 'missing-console'],
        ]);
        $resolver = $this->orchestrator(ModuleManifestInvalidException::installedMetadataInvalid());

        try {
            $this->compose($resolver, $this->bootstrap($snapshot, AppTarget::Console), $snapshot);
            self::fail('Expected requested preset resolution to precede manifest discovery.');
        } catch (ModePresetNotFoundException $exception) {
            self::assertSame(ModePresetNotFoundException::REASON_PRESET_NOT_FOUND, $exception->reason());
            self::assertSame(['preset' => 'missing-console'], $exception->context());
        }

        self::assertSame([], $this->presetReads());
        $this->assertObservability('preset_not_found', [
            self::warning(
                ModuleErrorCodes::CORETSIA_MODE_PRESET_NOT_FOUND,
                ModePresetNotFoundException::REASON_PRESET_NOT_FOUND,
                'missing-console',
            ),
        ], reads: 0, warningBeforeCompletion: true);
    }

    public function testSharedManifestFailurePrecedesRequestedGraphFailure(): void
    {
        $snapshot = $this->snapshot([
            'activeTargets' => ['api'],
            'moduleOverrides' => ['console' => ['include' => ['platform.missing']]],
        ]);
        $failure = ModuleManifestInvalidException::installedMetadataInvalid();
        $resolver = $this->orchestrator($failure);

        try {
            $this->compose($resolver, $this->bootstrap($snapshot, AppTarget::Console), $snapshot);
            self::fail('Shared installed manifest failure must not be isolated.');
        } catch (ModuleManifestInvalidException $exception) {
            self::assertSame($failure, $exception);
        }

        self::assertSame(['project-base'], $this->presetReads());
        $this->assertObservability('manifest_invalid', [
            self::warning(
                ModuleErrorCodes::CORETSIA_MODULE_MANIFEST_INVALID,
                ModuleManifestInvalidException::REASON_INSTALLED_METADATA_INVALID,
                'project-base',
            ),
        ], warningBeforeCompletion: true);
    }

    public function testInvalidRequestedConsoleGraphFailsWithoutProjectProjection(): void
    {
        $snapshot = $this->snapshot([
            'activeTargets' => ['api'],
            'moduleOverrides' => ['console' => ['include' => ['platform.missing']]],
        ]);
        $resolver = $this->orchestrator(self::manifest());

        try {
            $this->compose($resolver, $this->bootstrap($snapshot, AppTarget::Console), $snapshot);
            self::fail('Invalid Console graph must fail closed.');
        } catch (ModuleRequiredMissingException $exception) {
            self::assertSame(ModuleRequiredMissingException::REASON_SELECTED_ROOT_MODULE_MISSING, $exception->reason());
            self::assertSame(['missingModuleId' => 'platform.missing'], $exception->context());
        }

        self::assertSame(['project-base'], $this->presetReads());
        $this->assertObservability('required_missing', [
            self::warning(
                ModuleErrorCodes::CORETSIA_MODULE_REQUIRED_MISSING,
                ModuleRequiredMissingException::REASON_SELECTED_ROOT_MODULE_MISSING,
                'project-base',
                ['platform.missing'],
            ),
        ], warningBeforeCompletion: true);
    }

    public function testRequestedConsoleConflictPrecedesMissingModuleAndProjection(): void
    {
        $snapshot = $this->snapshot([
            'activeTargets' => ['api'],
            'moduleOverrides' => ['console' => ['include' => ['platform.conflicting', 'platform.missing']]],
        ]);
        $resolver = $this->orchestrator(self::manifest());

        try {
            $this->compose($resolver, $this->bootstrap($snapshot, AppTarget::Console), $snapshot);
            self::fail('Expected requested graph conflict to precede missing root failure.');
        } catch (ModuleConflictException $exception) {
            self::assertSame(ModuleConflictException::REASON_MODULE_CONFLICT, $exception->reason());
            self::assertSame([
                'higherModuleId' => 'platform.conflicting',
                'lowerModuleId' => 'core.kernel',
            ], $exception->context());
        }

        self::assertSame(['project-base'], $this->presetReads());
        $this->assertObservability('conflict', [
            self::warning(
                ModuleErrorCodes::CORETSIA_MODULE_CONFLICT,
                ModuleConflictException::REASON_MODULE_CONFLICT,
                'project-base',
                ['core.kernel', 'platform.conflicting'],
            ),
        ], warningBeforeCompletion: true);
        $this->assertNoRuntimeBoot();
    }

    public function testUnexpectedRequestedResolutionFailureIsNotConvertedToAnUnavailablePlan(): void
    {
        $snapshot = $this->snapshot(['activeTargets' => ['api']]);
        $failure = new \LogicException('unexpected-manifest-reader-failure');

        try {
            $this->compose(
                $this->orchestrator($failure),
                $this->bootstrap($snapshot, AppTarget::Console),
                $snapshot,
            );
            self::fail('Unexpected implementation failure must propagate.');
        } catch (\LogicException $exception) {
            self::assertSame($failure, $exception);
        }

        self::assertSame(['project-base'], $this->presetReads());
        $this->assertObservability('unexpected_failure');
    }

    public function testUnexpectedTargetLocalProjectionFailureIsNotSilentlyIsolated(): void
    {
        $snapshot = $this->snapshot(['activeTargets' => ['api']]);
        $console = $this->bootstrap($snapshot, AppTarget::Console);
        $packageRoot = $this->root . '/kernel-package';
        self::assertTrue(\mkdir($packageRoot));

        $resolver = $this->orchestrator(
            self::manifest(),
            packageRoot: $packageRoot,
            afterRead: static function () use ($packageRoot): void {
                self::assertTrue(\rmdir($packageRoot));
                \clearstatcache(true);
            },
        );

        try {
            $this->compose($resolver, $console, $snapshot);
            self::fail('Unexpected target-local resolution failure must propagate.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('mode-preset-kernel-root-invalid', $exception->getMessage());
        }

        self::assertSame(['project-base'], $this->presetReads());
        $this->assertObservability('success');
        $this->assertNoRuntimeBoot();
    }

    public function testSharedPresetNamespaceFailureIsNotSilentlyIsolated(): void
    {
        $snapshot = $this->snapshot(['activeTargets' => ['api']]);
        $console = $this->bootstrap($snapshot, AppTarget::Console);
        $resolver = $this->orchestrator(
            self::manifest(),
            afterRead: function (): void {
                ModeInfrastructureTestSupport::write(
                    $this->root . '/config/modes/micro.php',
                    '<?php return [];',
                );
            },
        );

        try {
            $this->compose($resolver, $console, $snapshot);
            self::fail('Shared preset namespace failure must propagate.');
        } catch (CanonicalPresetOverrideException $exception) {
            self::assertSame(ModuleErrorCodes::CORETSIA_MODE_PRESET_INVALID, $exception->errorCode());
            self::assertSame('canonical-preset-override-forbidden', $exception->reason());
            self::assertSame(['preset' => 'micro'], $exception->context());
        }

        self::assertSame(['project-base'], $this->presetReads());
        $this->assertObservability('success');
        $this->assertNoRuntimeBoot();
    }

    public function testUnexpectedProjectionFailureIsNotSilentlyIsolated(): void
    {
        $snapshot = $this->snapshot(['activeTargets' => ['api']]);
        $console = $this->bootstrap($snapshot, AppTarget::Console);
        $resolver = $this->orchestrator(self::manifest());
        // Only the projected target receives this invalid shared configuration.
        unset($this->kernelConfig['boot']['default_debug']);

        try {
            $this->compose($resolver, $console, $snapshot);
            self::fail('Unexpected projection failure must propagate.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('bootstrap-config-default-debug-invalid', $exception->getMessage());
        }

        self::assertSame(['project-base'], $this->presetReads());
        // The requested Console resolution succeeded; projection owns no spans.
        $this->assertObservability('success');
    }

    /** @param array<string, mixed> $overrides */
    private function snapshot(array $overrides): BootstrapSourceSnapshot
    {
        ModeInfrastructureTestSupport::write(
            $this->root . '/config/app.php',
            '<?php file_put_contents(' . \var_export($this->root . '/source-reads', true)
            . ', "1", FILE_APPEND); return '
            . \var_export(['appEnv' => 'local', 'preset' => 'project-base', ...$overrides], true) . ';',
        );

        return $this->bootstrapResolver->sourceResolver()->resolveApplicationRoot(
            $this->root,
            $this->kernelConfig,
        );
    }

    private function bootstrap(BootstrapSourceSnapshot $snapshot, AppTarget $target): BootstrapConfig
    {
        return $this->bootstrapResolver->resolve(
            new BootstrapInput($this->root, $target),
            $this->kernelConfig,
            $snapshot,
        );
    }

    private function compose(
        ModuleResolutionOrchestrator $resolver,
        BootstrapConfig $bootstrap,
        BootstrapSourceSnapshot $snapshot,
    ): ModuleResolution {
        return $resolver->resolveForContainerComposition(
            $bootstrap,
            $snapshot,
            $this->bootstrapResolver,
            $this->kernelConfig,
        );
    }

    /** @param array<string, list<string>> $targetModules */
    private function writePreset(string $name, array $targetModules): void
    {
        ModeInfrastructureTestSupport::write(
            $this->root . '/config/modes/' . $name . '.php',
            '<?php file_put_contents(' . \var_export($this->root . '/preset-reads', true)
            . ', ' . \var_export($name . "\n", true) . ', FILE_APPEND); return '
            . \var_export(ModeInfrastructureTestSupport::payload($name, targetModules: $targetModules), true) . ';',
        );
    }

    /** @return list<string> */
    private function presetReads(): array
    {
        if (!\is_file($this->root . '/preset-reads')) {
            return [];
        }

        $reads = \file($this->root . '/preset-reads', \FILE_IGNORE_NEW_LINES);
        self::assertIsArray($reads);

        return $reads;
    }

    private static function manifest(): ModuleManifest
    {
        return ModeInfrastructureTestSupport::manifest([
            ModeInfrastructureTestSupport::descriptor('core.foundation'),
            ModeInfrastructureTestSupport::descriptor('core.kernel', ['core.foundation']),
            ModeInfrastructureTestSupport::descriptor('platform.cli', ['core.kernel']),
            ModeInfrastructureTestSupport::descriptor('platform.shared', ['core.kernel']),
            ModeInfrastructureTestSupport::descriptor('platform.api', ['platform.shared']),
            ModeInfrastructureTestSupport::descriptor('platform.api-special', ['platform.shared']),
            ModeInfrastructureTestSupport::descriptor('platform.web', ['platform.shared']),
            ModeInfrastructureTestSupport::descriptor('platform.worker', ['platform.shared']),
            ModeInfrastructureTestSupport::descriptor('platform.extra', ['platform.shared']),
            ModeInfrastructureTestSupport::descriptor('platform.optional'),
            ModeInfrastructureTestSupport::descriptor('platform.cli-dependent', ['platform.cli']),
            ModeInfrastructureTestSupport::descriptor('platform.conflicting', conflicts: ['core.kernel']),
        ]);
    }

    /**
     * @param list<string> $enabled
     * @param list<string> $excluded
     */
    private static function assertPlan(ModulePlan $plan, string $app, array $enabled, array $excluded = []): void
    {
        self::assertSame($app, $plan->app());
        self::assertSame($enabled, ModeInfrastructureTestSupport::values($plan->enabled()));
        self::assertSame($enabled, \array_keys($plan->modules()));
        self::assertSame($excluded, ModeInfrastructureTestSupport::values($plan->excluded()));
    }

    private function orchestrator(
        ModuleManifest|\Throwable $manifest,
        ?string $packageRoot = null,
        ?\Closure $afterRead = null,
    ): ModuleResolutionOrchestrator {
        $reader = $this->createStub(ManifestReaderInterface::class);
        $reader->method('read')->willReturnCallback(function () use ($manifest, $afterRead): ModuleManifest {
            $this->events[] = ['manifest'];

            if ($manifest instanceof \Throwable) {
                throw $manifest;
            }

            if ($afterRead !== null) {
                $afterRead();
            }

            return $manifest;
        });

        // Record outside the swallowed telemetry failure boundary before asserting.
        $span = $this->createStub(SpanInterface::class);
        $span->method('setAttributes')->willReturnCallback(function (array $attributes): void {
            $this->events[] = ['span.attributes', $attributes];
        });
        $span->method('end')->willReturnCallback(function (): void {
            $this->events[] = ['span.end'];
        });
        $tracer = $this->createStub(TracerPortInterface::class);
        $tracer->method('startSpan')->willReturnCallback(
            function (string $name, array $attributes) use ($span): SpanInterface {
                $this->events[] = ['span.start', $name, $attributes];

                return $span;
            },
        );
        $meter = $this->createStub(MeterPortInterface::class);
        $meter->method('increment')->willReturnCallback(function (string $name, int $delta, array $labels): void {
            $this->events[] = ['counter', $name, $delta, $labels];
        });
        $meter->method('observe')->willReturnCallback(function (string $name, int $value, array $labels): void {
            $this->events[] = ['duration', $name, $value, $labels];
        });
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(function (string|\Stringable $message, array $context): void {
            $this->events[] = ['warning', $message, $context];
        });

        return new ModuleResolutionOrchestrator(
            presetLoaderFactory: ModeInfrastructureTestSupport::factory($packageRoot ?? \dirname(__DIR__, 2)),
            presetNamespaceResolver: new PresetNamespaceResolver(),
            moduleSelectionFactory: new ModuleSelectionFactory(new ModuleIdSetNormalizer()),
            manifestReader: $reader,
            modulePlanResolver: new ModulePlanResolver(new ModuleGraphResolver(new TopologicalSorter())),
            tracer: $tracer,
            meter: $meter,
            stopwatch: new Stopwatch(),
            logger: $logger,
            modulesConfig: $this->kernelConfig['modules'],
        );
    }

    /**
     * @param list<string> $moduleIds
     * @return array<mixed>
     */
    private static function warning(string $code, string $reason, string $preset, array $moduleIds = []): array
    {
        $context = ['code' => $code, 'reason' => $reason, 'presetName' => $preset];

        if ($moduleIds !== []) {
            $context['moduleIds'] = $moduleIds;
        }

        return ['warning', 'coretsia.kernel.modules.resolve_failed', $context];
    }

    /** @param list<array<mixed>> $warnings */
    private function assertObservability(
        string $outcome,
        array $warnings = [],
        int $reads = 1,
        bool $warningBeforeCompletion = false,
    ): void {
        $labels = ['operation' => 'resolve', 'outcome' => $outcome];
        $expected = [
            ['span.start', 'kernel.modules_resolve', ['operation' => 'resolve']],
            ...\array_fill(0, $reads, ['manifest']),
            ...($warningBeforeCompletion ? $warnings : []),
            ['span.attributes', $labels],
            ['span.end'],
            ['counter', 'kernel.modules_resolve_total', 1, $labels],
            ['duration', 'kernel.modules_resolve_duration_ms', 0, $labels],
            ...($warningBeforeCompletion ? [] : $warnings),
        ];
        $events = $this->events;

        foreach ($events as &$event) {
            if ($event[0] === 'duration') {
                self::assertIsInt($event[2]);
                self::assertGreaterThanOrEqual(0, $event[2]);
                $event[2] = 0;
            }
        }
        unset($event);

        self::assertSame($expected, $events);
    }

    private function assertNoRuntimeBoot(): void
    {
        self::assertFileDoesNotExist($this->root . '/unexpected-read');
        self::assertDirectoryDoesNotExist($this->root . '/var/cache');
    }

    private function diagnostics(ModuleResolutionOrchestrator $resolver): KernelOpsFacade
    {
        // These unrelated Phase B services intentionally have no initialized state.
        return new KernelOpsFacade(
            hostInput: new KernelOpsHostInput($this->root),
            bootstrapConfigResolver: $this->bootstrapResolver,
            moduleResolutionOrchestrator: $resolver,
            configKernel: self::uninitialized(ConfigKernel::class),
            runtimeContainerGraphCompiler: self::uninitialized(RuntimeContainerGraphCompiler::class),
            configFingerprintInputBuilder: self::uninitialized(ConfigFingerprintInputBuilder::class),
            fingerprintCalculator: self::uninitialized(FingerprintCalculator::class),
            configSourceLocationBuilder: self::uninitialized(ConfigSourceLocationBuilder::class),
            kernelArtifactOperation: self::uninitialized(KernelArtifactOperation::class),
            kernelConfig: $this->kernelConfig,
            contextAccessor: $this->createStub(ContextAccessorInterface::class),
            correlationIdProvider: $this->createStub(CorrelationIdProviderInterface::class),
            tracer: new NoopTracer(),
            meter: new NoopMeter(),
            logger: new NullLogger(),
            stopwatch: new Stopwatch(),
            bootstrapSourceResolver: $this->bootstrapResolver->sourceResolver(),
            requireProjectTarget: true,
        );
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private static function uninitialized(string $class): object
    {
        return new \ReflectionClass($class)->newInstanceWithoutConstructor();
    }
}
